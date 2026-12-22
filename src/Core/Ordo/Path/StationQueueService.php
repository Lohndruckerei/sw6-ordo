<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Path;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Core\Ordo\Shipping\ShippingRules;
use Lohndruckerei\Ordo\Core\Ordo\Station\OrdoStationTypesSubscriber;
use Lohndruckerei\Ordo\Core\Ordo\Station\StationService;
use Lohndruckerei\Ordo\Core\Ordo\Station\StationTypeRegistry;
use Lohndruckerei\Ordo\Service\PositionNumber;
use Lohndruckerei\Ordo\Service\PositionState;
use Lohndruckerei\Ordo\Service\TaskRules;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Was an Ordos Stationen liegt (Vertrag 1.22, admin-api.md 5.13.8): Zähler für alle Ordo-Stationen in einer Abfrage
 * (`POST /stations/counts`), Positionen einer Station (`GET /station/{id}/positions`) und das Protokoll über alle Stationen
 * (`GET /order/{id}/history`, E19). Fremde Stationstypen zählt jedes Plugin selbst (`counts(stations)` im Browser).
 */
class StationQueueService
{
    public const MAX_LIMIT = 100;

    /** Protokolltypen → Abschnitt, wenn der Eintrag keinen mitbringt. */
    private const TYPE_SECTIONS = [
        'goods_in_set' => 'sourcing', 'goods_received' => 'sourcing', 'stock_checked' => 'service',
        'artwork_request' => 'artwork', 'artwork_request_decided' => 'artwork', 'supplier_order_sent' => 'sourcing',
        'supplier_order_shipped' => 'shipping', 'payment_cleared' => 'service',
    ];

    public function __construct(
        private readonly Connection $connection,
        private readonly StationService $stationService,
        private readonly StationTypeRegistry $types,
        private readonly PositionNumber $positionNumber,
        // E-4c (Vertrag 1.48, 5.31.4): Lieferantennamen über LieferLotses Lesedienst
        private readonly ?object $supplierReader = null,
    ) {
    }

    /**
     * Zähler je Station (nur Ordo-Typen und Ordo-Listen); fremde IDs fehlen in der Antwort.
     *
     * @param list<string> $stationIds
     *
     * @return array<string, array{count: int|null, warn: int, todo: int|null, info: int}>
     */
    /**
     * Stufe 6 (Vertrag 1.26, 5.17): Stationen mit eigener Seite (keine Positionen); [Anzahl, Warnung] als SQL.
     */
    public const SERVICE6_COUNTS = [
        'ordo.offers_open' => [
            "SELECT COUNT(*) FROM ld_ordo_offer o WHERE o.status IN ('created', 'sent', 'opened') AND o.email IS NOT NULL AND o.valid_until >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)",
            "SELECT COUNT(DISTINCT t.offer_id) FROM ld_ordo_task t WHERE t.type = 'follow_up' AND t.status = 'open' AND t.offer_id IS NOT NULL AND t.due_at <= UTC_TIMESTAMP(3)",
        ],
        'ordo.returns' => [
            "SELECT COUNT(*) FROM ld_ordo_return WHERE state IN ('requested', 'approved', 'label_sent', 'received', 'decided')",
            "SELECT COUNT(*) FROM ld_ordo_return WHERE state IN ('requested', 'received')",
        ],
        'ordo.inquiries' => [
            "SELECT COUNT(*) FROM ld_ordo_inquiry WHERE status IN ('open', 'in_progress')",
            "SELECT COUNT(*) FROM ld_ordo_inquiry WHERE status = 'open' AND callback_requested = 1",
        ],
        // F16 (Vertrag 1.43.5): Station „Reklamationen“, alle offenen zu tun, Warnung = neu eingegangen
        'ordo.complaints' => [
            "SELECT COUNT(*) FROM ld_ordo_complaint WHERE state <> 'resolved'",
            "SELECT COUNT(*) FROM ld_ordo_complaint WHERE state = 'submitted'",
        ],
    ];

    /**
     * Zählvertrag 1.44 (5.27.4): Angebote „zu tun“ = fällige Nachfass-Aufgabe (Rest Info), Retouren „zu tun“ = angemeldet/eingegangen
     * (Rest Info), Anfragen alle „zu tun“ (Warnung: Rückruf gewünscht), Reklamationen alle offenen „zu tun“ (Warnung: neu, F16).
     *
     * @return array{count: int|null, warn: int, todo: int|null, info: int}
     */
    private function service6Count(string $typeKey): array
    {
        try {
            $all = (int) $this->connection->fetchOne(self::SERVICE6_COUNTS[$typeKey][0]);
            $second = (int) $this->connection->fetchOne(self::SERVICE6_COUNTS[$typeKey][1]);
        } catch (\Throwable) {
            return self::numbers(null, 0, 0);
        }

        return match ($typeKey) {
            'ordo.offers_open' => self::numbers(min($all, $second), max(0, $all - $second), min($all, $second)),
            'ordo.returns' => self::numbers(min($all, $second), max(0, $all - $second), 0),
            default => self::numbers($all, 0, $second),
        };
    }

    /**
     * Zählvertrag 1.44: `todo`, `info`, `warn` (nur unter `todo`) und `count` (= `todo`, für ältere Aufrufer).
     *
     * @return array{count: int|null, warn: int, todo: int|null, info: int}
     */
    public static function numbers(?int $todo, int $info, int $warn): array
    {
        return ['count' => $todo, 'warn' => $todo === null ? 0 : min($todo, max(0, $warn)), 'todo' => $todo, 'info' => max(0, $info)];
    }

    public function counts(array $stationIds): array
    {
        $result = [];
        $batch = [];
        foreach ($this->ordoStations($stationIds) as $station) {
            if ($station['typeKey'] === 'ordo.tasks') {
                $result[$station['id']] = $this->taskCount($station);
                continue;
            }
            if (isset(self::SERVICE6_COUNTS[$station['typeKey']])) {
                $result[$station['id']] = $this->service6Count($station['typeKey']);
                continue;
            }
            $where = $this->where($station);
            if ($where !== null) {
                $batch[$station['id']] = $where;
            }
        }

        return $result + $this->countBatch($batch);
    }

    /**
     * Welle 1 O14 (Code-Prüfung 4.5): alle Positions-Stationen in EINER Abfrage zählen (je Station zwei SUM über CASE) statt einer
     * COUNT-Abfrage je Station. Die Parameter jeder Station bekommen ein eigenes Präfix.
     *
     * @param array<string, array{0: string, 1: array<string, mixed>, 2: array<string, mixed>}> $batch Station-ID => where()
     *
     * @return array<string, array{count: int|null, warn: int, todo: int|null, info: int}>
     */
    private function countBatch(array $batch): array
    {
        if ($batch === []) {
            return [];
        }
        $select = [];
        $params = ['hold' => PositionState::ON_HOLD, 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)];
        $types = [];
        $index = 0;
        $aliases = [];
        foreach ($batch as $stationId => $where) {
            [$sql, $stationParams, $stationTypes] = $where;
            // Zählvertrag 1.44 (5.27.4): Index 3 = Bedingung für „zu tun“ (null = alles zu tun, false = alles Info)
            $todoSql = \array_key_exists(3, $where) ? $where[3] : null;
            $todoSql = $todoSql === null ? '1 = 1' : ($todoSql === false ? '1 = 0' : $todoSql);
            $prefix = 's' . $index . '_';
            $sql = (string) preg_replace_callback('/(?<![:\w]):([a-zA-Z_][a-zA-Z0-9_]*)/', static fn (array $m): string => ':' . $prefix . $m[1], $sql);
            foreach ($stationParams as $name => $value) {
                $params[$prefix . $name] = $value;
                if (isset($stationTypes[$name])) {
                    $types[$prefix . $name] = $stationTypes[$name];
                }
            }
            $todoSql = (string) preg_replace_callback('/(?<![:\w]):([a-zA-Z_][a-zA-Z0-9_]*)/', static fn (array $m): string => ':' . $prefix . $m[1], $todoSql);
            $select[] = \sprintf('COALESCE(SUM(CASE WHEN %1$s THEN 1 ELSE 0 END), 0) AS `c%2$d`, COALESCE(SUM(CASE WHEN (%1$s) AND (%3$s) THEN 1 ELSE 0 END), 0) AS `t%2$d`, COALESCE(SUM(CASE WHEN (%1$s) AND (%3$s) AND (p.`off_path` = 1 OR s.`technical_name` = :hold) THEN 1 ELSE 0 END), 0) AS `w%2$d`', $sql, $index, $todoSql);
            $aliases[$index] = $stationId;
            ++$index;
        }
        try {
            $row = $this->connection->fetchAssociative('SELECT ' . implode(', ', $select) . ' ' . $this->from(), $params, $types) ?: [];
        } catch (\Throwable) {
            return array_map(static fn (): array => self::numbers(null, 0, 0), $batch);
        }
        $result = [];
        foreach ($aliases as $i => $stationId) {
            $all = (int) ($row['c' . $i] ?? 0);
            $todo = (int) ($row['t' . $i] ?? 0);
            $result[$stationId] = self::numbers($todo, $all - $todo, (int) ($row['w' . $i] ?? 0));
        }

        return $result;
    }

    /**
     * Positionen einer Ordo-Station, Seite für Seite (älteste Bestellung zuerst). Null, wenn die Station kein Ordo-Typ ist.
     *
     * @return array{total: int, positions: list<array<string, mixed>>}|null
     */
    public function positions(string $stationId, int $page, int $limit, ?string $term, ?string $sort = null): ?array
    {
        $station = $this->ordoStations([$stationId])[0] ?? null;
        if ($station === null) {
            return null;
        }
        $where = $station['typeKey'] === 'ordo.tasks' ? $this->taskWhere($station) : $this->where($station);
        if ($where === null) {
            return ['total' => 0, 'positions' => []];
        }
        [$sql, $params, $types] = $where;
        // Zählvertrag 1.44 (5.27.1): Liste und Zahlen aus derselben Abfrage; jede Zeile ist „zu tun“ oder Info
        $todoSql = \array_key_exists(3, $where) ? $where[3] : null;
        $todoSql = $todoSql === null ? '1 = 1' : ($todoSql === false ? '1 = 0' : $todoSql);
        if ($term !== null && trim($term) !== '') {
            $sql .= ' AND (o.`order_number` LIKE :term OR li.`label` LIKE :term OR oc.`last_name` LIKE :term OR oc.`company` LIKE :term)';
            $params['term'] = '%' . addcslashes(trim($term), '%_') . '%';
        }
        $params += ['live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION), 'hold' => PositionState::ON_HOLD];
        $sums = $this->connection->fetchAssociative('SELECT COUNT(*) AS `total`, COALESCE(SUM(CASE WHEN ' . $todoSql . ' THEN 1 ELSE 0 END), 0) AS `todo` '
            . $this->from() . ' WHERE ' . $sql, $params, $types) ?: ['total' => 0, 'todo' => 0];
        $total = (int) $sums['total'];
        $limit = max(1, min(self::MAX_LIMIT, $limit));
        $offset = max(0, $page - 1) * $limit;
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(p.`id`)) AS `positionId`, LOWER(HEX(p.`ordo_order_id`)) AS `ordoOrderId`, LOWER(HEX(oo.`order_id`)) AS `orderId`,
                    LOWER(HEX(p.`order_line_item_id`)) AS `lineItemId`, li.`label`, s.`technical_name` AS `state`, p.`off_path` AS `offPath`, LOWER(HEX(p.`supplier_id`)) AS `supplierId`,
                    TRIM(CONCAT_WS(\' \', NULLIF(oc.`company`, \'\'), CONCAT_WS(\' \', oc.`first_name`, oc.`last_name`))) AS `customer`,
                    o.`order_date_time` AS `orderDate`,
                    JSON_UNQUOTE(JSON_EXTRACT(li.`payload`, \'$.ldDeliveryDate\')) AS `lineDate`,
                    JSON_UNQUOTE(JSON_EXTRACT(o.`custom_fields`, \'$.ld_delivery_date\')) AS `orderDueDate`,
                    CASE WHEN ' . $todoSql . ' THEN 1 ELSE 0 END AS `todo` '
            . $this->from() . ' WHERE ' . $sql . ' ORDER BY ' . ($sort === 'dueDate'
                ? 'COALESCE(JSON_UNQUOTE(JSON_EXTRACT(li.`payload`, \'$.ldDeliveryDate\')), JSON_UNQUOTE(JSON_EXTRACT(o.`custom_fields`, \'$.ld_delivery_date\'))) IS NULL, COALESCE(JSON_UNQUOTE(JSON_EXTRACT(li.`payload`, \'$.ldDeliveryDate\')), JSON_UNQUOTE(JSON_EXTRACT(o.`custom_fields`, \'$.ld_delivery_date\'))), '
                : '') . 'o.`order_date_time`, li.`position` LIMIT ' . $limit . ' OFFSET ' . $offset,
            $params,
            $types,
        );
        $numbers = $this->positionNumber->forPositions(array_column($rows, 'positionId'));
        $suppliers = $this->supplierNames(array_values(array_filter(array_column($rows, 'supplierId'))));

        return ['total' => $total, 'todo' => (int) $sums['todo'], 'info' => $total - (int) $sums['todo'], 'positions' => array_map(static fn (array $row): array => [
            'todo' => (bool) $row['todo'],
            'positionId' => $row['positionId'],
            'ordoOrderId' => $row['ordoOrderId'],
            'orderId' => $row['orderId'],
            'orderLineItemId' => $row['lineItemId'],
            'positionNumber' => $numbers[$row['positionId']]['positionNumber'] ?? null,
            'label' => $row['label'],
            'customer' => $row['customer'] ?: null,
            'state' => $row['state'],
            'dueDate' => ShippingRules::dueDay($row['lineDate'] ?? null, $row['orderDueDate'] ?? null),
            'orderDate' => $row['orderDate'],
            'offPath' => (bool) $row['offPath'],
            'supplierName' => $row['supplierId'] ? ($suppliers[$row['supplierId']] ?? null) : null,
        ], $rows)];
    }

    /**
     * Protokoll einer Akte über alle Stationen (E19), neueste zuerst; optional nur eine Position bzw. ein Abschnitt.
     *
     * @return list<array<string, mixed>>
     */
    public function history(string $ordoOrderId, ?string $positionId, ?string $section): array
    {
        $params = ['order' => Uuid::fromHexToBytes($ordoOrderId)];
        $sql = 'SELECT LOWER(HEX(e.`id`)) AS `id`, e.`created_at` AS `at`, e.`type`, LOWER(HEX(e.`position_id`)) AS `positionId`, e.`message`,
                       e.`payload`, e.`user_name` AS `userName` FROM `ld_ordo_event` e WHERE e.`ordo_order_id` = :order';
        if ($positionId !== null && Uuid::isValid($positionId)) {
            $sql .= ' AND (e.`position_id` = :position OR e.`position_id` IS NULL)';
            $params['position'] = Uuid::fromHexToBytes($positionId);
        }
        $rows = $this->connection->fetchAllAssociative($sql . ' ORDER BY e.`created_at` DESC LIMIT 500', $params);
        $stations = [];
        foreach ($this->stationService->stations() as $station) {
            $stations[$station['id']] = $station['name'];
        }
        $numbers = $this->positionNumber->forPositions(array_values(array_filter(array_column($rows, 'positionId'))));
        $entries = [];
        foreach ($rows as $index => $row) {
            $rows[$index]['payload'] = \is_string($row['payload']) ? (json_decode($row['payload'], true) ?: []) : [];
        }
        foreach (self::onePerEvent($rows) as $row) {
            $payload = $row['payload'];
            $entrySection = self::section($row['type'], $payload);
            if ($section !== null && $section !== '' && $entrySection !== $section) {
                continue;
            }
            $stationName = null;
            foreach ((array) ($payload['stationIds'] ?? []) as $stationId) {
                $stationName ??= $stations[$stationId] ?? null;
            }
            $entries[] = [
                'id' => $row['id'],
                'at' => (new \DateTimeImmutable((string) $row['at'], new \DateTimeZone('UTC')))->format(\DATE_ATOM),
                'type' => $row['type'],
                'positionId' => $row['positionId'],
                'positionLabel' => $row['positionId'] !== null ? ($numbers[$row['positionId']]['positionNumber'] ?? null) : null,
                'section' => $entrySection,
                'stationName' => $stationName,
                'plugin' => self::plugin($row['type'], $payload),
                'actor' => $row['userName'] ?: 'Automatik',
                'message' => $row['message'],
                'reason' => \is_string($payload['reason'] ?? null) ? $payload['reason'] : null,
                'offPath' => (bool) ($payload['offPath'] ?? false),
                'payload' => $payload,
            ];
        }

        return $entries;
    }

    /**
     * Ein Eintrag je Vorgang (5.13.9): Einträge mit derselben `eventId` an derselben Position (Ordos `path_*` und das Ereignis des
     * Eigentümers, z. B. `opus.step.skipped` mit Ordos eventId, dazu `path_left`) werden einer. Es bleibt Ordos `path_*`-Eintrag
     * (ohne `path_left`), sonst der erste; Reihenfolge der übrigen unverändert.
     *
     * @param list<array<string, mixed>> $rows Zeilen mit `type`, `positionId` und dekodiertem `payload`
     *
     * @return list<array<string, mixed>>
     */
    public static function onePerEvent(array $rows): array
    {
        $keep = [];
        foreach ($rows as $index => $row) {
            $key = self::eventKey($row);
            if ($key === null) {
                continue;
            }
            $own = str_starts_with((string) $row['type'], 'path_') && $row['type'] !== 'path_left';
            if (!isset($keep[$key]) || ($own && !$keep[$key]['own'])) {
                $keep[$key] = ['index' => $index, 'own' => $own];
            }
        }
        $result = [];
        foreach ($rows as $index => $row) {
            $key = self::eventKey($row);
            if ($key === null || $keep[$key]['index'] === $index) {
                $result[] = $row;
            }
        }

        return $result;
    }

    private static function eventKey(array $row): ?string
    {
        $eventId = $row['payload']['eventId'] ?? null;

        return \is_string($eventId) && $eventId !== '' ? $eventId . '|' . ($row['positionId'] ?? '') : null;
    }

    /** Abschnitt eines Protokolleintrags: mitgebracht, aus dem Zielstatus oder aus dem Typ. */
    public static function section(string $type, array $payload): ?string
    {
        if (\is_string($payload['section'] ?? null) && \in_array($payload['section'], PathRules::SECTIONS, true)) {
            return $payload['section'];
        }
        if ($type === 'state_changed' && \is_string($payload['to'] ?? null)) {
            foreach (['artwork', 'production', 'shipping'] as $area) {
                if (\in_array($payload['to'], PositionState::AREAS[$area], true) && $payload['to'] !== PositionState::RELEASED) {
                    return $area;
                }
            }
            if (\in_array($payload['to'], [PositionState::SHIPPED, PositionState::DELIVERED], true)) {
                return 'shipping';
            }

            return $payload['to'] === PositionState::SUPPLIER_ORDERED ? 'sourcing' : 'service';
        }
        if (str_starts_with($type, 'opus_')) {
            return 'production';
        }

        return self::TYPE_SECTIONS[$type] ?? null;
    }

    public static function plugin(string $type, array $payload): string
    {
        if (\is_string($payload['plugin'] ?? null) && $payload['plugin'] !== '') {
            return $payload['plugin'];
        }
        foreach (['opus', 'proba', 'pecunia', 'vectura'] as $plugin) {
            if (str_starts_with($type, $plugin . '_') || str_starts_with((string) ($payload['source'] ?? ''), $plugin . '.')) {
                return $plugin;
            }
        }

        return str_starts_with($type, 'supplier_') ? 'lieferlotse' : 'ordo';
    }

    /**
     * Interne Lagerware, die noch auf die Lagerprüfung wartet (Artikel ohne Konfiguration und ohne Druckdaten). Steht nur in der Station
     * Lagerprüfung, INTERN zeigt sie erst nach der Prüfung (Welle 1 O14).
     */
    private const STOCK_PENDING = 'p.`target` = \'internal\' AND p.`stock_check` IS NULL AND COALESCE(li.`type`, \'\') = \'product\'
                    AND JSON_EXTRACT(li.`payload`, \'$.ldMensura.configuration\') IS NULL
                    AND COALESCE(JSON_EXTRACT(li.`payload`, \'$.ldProba.required\'), CAST(\'false\' AS JSON)) <> CAST(\'true\' AS JSON)';

    /**
     * Bedingung je Ordo-Stationstyp: [SQL, Parameter, Typen] oder null.
     *
     * @param array<string, mixed> $station
     *
     * @return array{0: string, 1: array<string, mixed>, 2: array<string, mixed>, 3?: string|false|null}|null
     */
    private function where(array $station): ?array
    {
        $config = $station['config'];
        $open = 's.`technical_name` NOT IN (:finished)';
        $params = ['finished' => PositionState::FINISHED];
        $types = ['finished' => ArrayParameterType::STRING];
        $listPrefix = StationTypeRegistry::LIST_PREFIX . OrdoStationTypesSubscriber::ORDO_ROUTE . '/';

        switch ($station['typeKey']) {
            case 'ordo.supplier':
                if (!empty($config['internal'])) {
                    // Welle 1 O14: was noch in die Lagerprüfung gehört, steht dort und nicht zusätzlich in INTERN
                    // Zählvertrag 1.44 (F15/A-3): INTERN ist nur Info, die Arbeit liegt bei der Produktion
                    return [$open . ' AND p.`target` = \'internal\' AND NOT (' . self::STOCK_PENDING . ')', $params, $types, false];
                }
                if (!\is_string($config['supplierId'] ?? null) || !Uuid::isValid($config['supplierId'])) {
                    return null;
                }

                // Zählvertrag 1.44 (F15/A-3): „zu tun“ nur, was noch zu bestellen ist; was beim Lieferanten läuft, ist Info
                return [$open . ' AND p.`target` = \'supplier\' AND p.`supplier_id` = :supplier',
                    $params + ['supplier' => Uuid::fromHexToBytes($config['supplierId']), 'releasedTodo' => PositionState::RELEASED], $types,
                    's.`technical_name` = :releasedTodo'];
            case 'ordo.order_supplier':
                $sql = 'p.`target` = \'supplier\' AND s.`technical_name` = :released';
                $params = ['released' => PositionState::RELEASED];
                if (\is_string($config['supplierId'] ?? null) && Uuid::isValid($config['supplierId'])) {
                    $sql .= ' AND p.`supplier_id` = :supplier';
                    $params['supplier'] = Uuid::fromHexToBytes($config['supplierId']);
                }

                return [$sql, $params, []];
            case 'ordo.goods_in':
                return ['p.`goods_in` IS NOT NULL AND JSON_EXTRACT(p.`goods_in`, \'$.receivedAt\') IS NULL AND s.`technical_name` IN (:waiting)',
                    ['waiting' => [PositionState::SUPPLIER_ORDERED, PositionState::ON_HOLD]], ['waiting' => ArrayParameterType::STRING]];
            case 'ordo.stock_check':
                return [$open . ' AND ' . self::STOCK_PENDING, $params, $types];
            case 'ordo.off_path':
                return [$open . ' AND p.`off_path` = 1', $params, $types];
            // Stationen Stufe 4 (Vertrag 1.24, 5.15.9): je Auftrag, gezeigt werden seine offenen Positionen
            case 'ordo.payment_proof':
                return [$open . ' AND JSON_UNQUOTE(JSON_EXTRACT(oo.`payment_proof`, \'$.status\')) = \'unconfirmed\'', $params, $types];
            case 'ordo.handover':
                return [$open . ' AND oo.`id` IN (SELECT t.`ordo_order_id` FROM `ld_ordo_task` t WHERE t.`type` = :handover AND t.`status` = :taskOpen)',
                    $params + ['handover' => TaskRules::ACCOUNTING_HANDOVER, 'taskOpen' => TaskRules::STATUS_OPEN], $types];
            case 'ordo.partial_delivery':
                return [$open . ' AND (JSON_SEARCH(oo.`partial_deliveries`, \'one\', \'released\', NULL, \'$[*].status\') IS NOT NULL
                    OR oo.`id` IN (SELECT t.`ordo_order_id` FROM `ld_ordo_task` t WHERE t.`type` = :partialRequest AND t.`status` = :taskOpen))',
                    $params + ['partialRequest' => TaskRules::PARTIAL_DELIVERY_REQUEST, 'taskOpen' => TaskRules::STATUS_OPEN], $types];
        }
        if (str_starts_with($station['typeKey'], $listPrefix)) {
            $area = substr($station['typeKey'], \strlen($listPrefix));
            $states = $area === 'chef' ? array_values(array_diff(array_keys(PositionState::STATES), PositionState::FINISHED)) : (PositionState::AREAS[$area] ?? []);

            if ($states === []) {
                return null;
            }
            // Zählvertrag 1.44: der Leitstand ist eine Übersicht (Info), die Bereichslisten sind Arbeit – außer ihren Wartezuständen
            // (Volltest 3 W-4, gleiche Regel wie PositionState::isAreaTodo())
            if ($area === 'chef') {
                return ['s.`technical_name` IN (:states)', ['states' => $states], ['states' => ArrayParameterType::STRING], false];
            }
            $waiting = PositionState::AREA_WAITING[$area] ?? [];
            $releasedWaits = \in_array($area, PositionState::AREA_RELEASED_WAITS_UNLESS_SUPPLIER, true);
            if ($waiting === [] && !$releasedWaits) {
                return ['s.`technical_name` IN (:states)', ['states' => $states], ['states' => ArrayParameterType::STRING], null];
            }
            $params = ['states' => $states, 'waiting' => $waiting === [] ? ['-'] : $waiting, 'waitReleased' => PositionState::RELEASED,
                'supplierTarget' => PositionState::TARGET_SUPPLIER];
            $todo = 'NOT (s.`technical_name` IN (:waiting)' . ($releasedWaits
                ? ' OR (s.`technical_name` = :waitReleased AND COALESCE(p.`target`, \'\') <> :supplierTarget)' : '') . ')';
            if (!$releasedWaits) {
                unset($params['waitReleased'], $params['supplierTarget']);
            }

            return ['s.`technical_name` IN (:states)', $params, ['states' => ArrayParameterType::STRING, 'waiting' => ArrayParameterType::STRING], $todo];
        }

        return null;
    }

    /** @return array{0: string, 1: array<string, mixed>, 2: array<string, mixed>} Positionen mit offener Aufgabe des Arbeitsplatzes */
    private function taskWhere(array $station): array
    {
        [$sql, $params] = $this->taskFilter($station);

        return ['p.`id` IN (SELECT t.`position_id` FROM `ld_ordo_task` t WHERE ' . $sql . ')', $params, []];
    }

    /** @return array{count: int|null, warn: int, todo: int|null, info: int} offene Aufgaben (Warnung: überfällig) */
    private function taskCount(array $station): array
    {
        [$sql, $params] = $this->taskFilter($station);
        $row = $this->connection->fetchAssociative(
            'SELECT COUNT(*) AS `count`, COALESCE(SUM(t.`due_at` < UTC_TIMESTAMP(3)), 0) AS `warn` FROM `ld_ordo_task` t WHERE ' . $sql, $params,
        ) ?: ['count' => 0, 'warn' => 0];

        return self::numbers((int) $row['count'], 0, (int) $row['warn']);
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function taskFilter(array $station): array
    {
        $sql = 't.`status` = :open AND (t.`snoozed_until` IS NULL OR t.`snoozed_until` <= UTC_TIMESTAMP(3))';
        $params = ['open' => TaskRules::STATUS_OPEN];
        $workspaceId = $station['config']['workspaceId'] ?? null;
        if (\is_string($workspaceId) && Uuid::isValid($workspaceId)) {
            $sql .= ' AND t.`workspace_id` = :workspace';
            $params['workspace'] = Uuid::fromHexToBytes($workspaceId);
        }

        return [$sql, $params];
    }

    private function from(): string
    {
        return 'FROM `ld_ordo_position` p
                INNER JOIN `state_machine_state` s ON s.`id` = p.`state_id`
                INNER JOIN `ld_ordo_order` oo ON oo.`id` = p.`ordo_order_id`
                LEFT JOIN `order_line_item` li ON li.`id` = p.`order_line_item_id` AND li.`version_id` = :live
                LEFT JOIN `order` o ON o.`id` = oo.`order_id` AND o.`version_id` = :live
                LEFT JOIN `order_customer` oc ON oc.`order_id` = o.`id` AND oc.`order_version_id` = :live';
    }

    /**
     * Ordo-Stationen unter den IDs (aktiv, eigener Typ bzw. Ordo-Liste).
     *
     * @param list<string> $ids
     *
     * @return list<array<string, mixed>>
     */
    private function ordoStations(array $ids): array
    {
        $ids = array_map('strtolower', array_filter($ids, static fn ($id): bool => \is_string($id) && Uuid::isValid($id)));
        $listPrefix = StationTypeRegistry::LIST_PREFIX . OrdoStationTypesSubscriber::ORDO_ROUTE . '/';

        return array_values(array_filter($this->stationService->stations(), static fn (array $station): bool => \in_array($station['id'], $ids, true)
            && (str_starts_with($station['typeKey'], 'ordo.') || str_starts_with($station['typeKey'], $listPrefix))));
    }

    /** @return array<string, string> */
    private function supplierNames(array $ids): array
    {
        if ($ids === [] || $this->supplierReader === null || !method_exists($this->supplierReader, 'byIds')) {
            return [];
        }
        try {
            $rows = (array) $this->supplierReader->byIds(array_values(array_unique($ids)));
        } catch (\Throwable) {
            return [];
        }
        $names = [];
        foreach ($rows as $id => $row) {
            if (\is_array($row) && isset($row['name'])) {
                $names[strtolower((string) $id)] = (string) $row['name'];
            }
        }

        return $names;
    }
}
