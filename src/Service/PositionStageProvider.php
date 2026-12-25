<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Core\Ordo\Move\FreezeRules;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Stand je Position lesen (KONZEPT E25, Vertrag admin-api.md 5.2) – für Partnerportal, Proba, Opus und die Kundensicht.
 * Lose einbinden: `<argument type="service" id="Lohndruckerei\Ordo\Service\PositionStageProvider" on-invalid="null"/>`.
 *
 * Ein Stand ist immer `{id, key, name, customerText, area, sort, colorKey, icon, visibility, since, source, trackingCodes}`;
 * `trackingCodes` nur in den Bereichen Versand und Abgeschlossen, sonst leer. Texte in der
 * Sprache des Kontexts mit Rückfall auf die Systemsprache. `visibility` `customer` (Vorgabe) liefert nur kundensichtbare
 * Stände (den letzten sichtbaren), `internal` alle (den aktuellen).
 */
class PositionStageProvider
{
    public const VISIBILITY_CUSTOMER = StageCatalog::CUSTOMER;
    public const VISIBILITY_INTERNAL = StageCatalog::INTERNAL;
    public const MAX_ORDERS = 25;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return array<string, mixed>|null Stand der Position; null ohne Stand oder ohne Ordo-Position
     */
    public function forLineItem(string $lineItemId, Context $context, string $visibility = self::VISIBILITY_CUSTOMER): ?array
    {
        if (!Uuid::isValid($lineItemId)) {
            return null;
        }
        $rows = $this->load('p.order_line_item_id IN (:ids)', [strtolower($lineItemId)], $context->getLanguageIdChain(), self::visibility($visibility));

        return $rows[0]['stage'] ?? null;
    }

    /**
     * @return array<string, array<string, mixed>|null> Bestellpositions-ID => Stand oder null; ohne Akte leer
     */
    public function forOrder(string $orderId, Context $context, string $visibility = self::VISIBILITY_CUSTOMER): array
    {
        if (!Uuid::isValid($orderId)) {
            return [];
        }

        return array_column($this->load('o.order_id IN (:ids)', [strtolower($orderId)], $context->getLanguageIdChain(), self::visibility($visibility)), 'stage', 'lineItemId');
    }

    /**
     * @param list<string> $lineItemIds
     *
     * @return array<string, array<string, mixed>|null> Bestellpositions-ID => Stand oder null
     */
    public function forLineItems(array $lineItemIds, Context $context, string $visibility = self::VISIBILITY_CUSTOMER): array
    {
        $lineItemIds = self::ids($lineItemIds);

        return $lineItemIds === [] ? [] : array_column($this->load('p.order_line_item_id IN (:ids)', $lineItemIds, $context->getLanguageIdChain(), self::visibility($visibility)), 'stage', 'lineItemId');
    }

    /**
     * Bis zu 25 Bestellungen auf einmal (Partnerportal-Liste).
     *
     * @param list<string> $orderIds
     *
     * @return array<string, array{orderStage: array<string, mixed>|null, positions: array<string, array<string, mixed>|null>}> Bestellungen ohne Akte fehlen
     */
    public function forOrders(array $orderIds, string $visibility = self::VISIBILITY_CUSTOMER, ?Context $context = null): array
    {
        $visibility = self::visibility($visibility);
        $orderIds = self::ids($orderIds);
        if (\count($orderIds) > self::MAX_ORDERS) {
            throw new \InvalidArgumentException(\sprintf('Höchstens %d Bestellungen auf einmal.', self::MAX_ORDERS));
        }
        if ($orderIds === []) {
            return [];
        }

        $result = [];
        $cancelled = [];
        foreach ($this->load('o.order_id IN (:ids)', $orderIds, $context?->getLanguageIdChain() ?? [], $visibility) as $row) {
            $result[$row['orderId']]['positions'][$row['lineItemId']] = $row['stage'];
            $cancelled[$row['orderId']][$row['lineItemId']] = $row['cancelled'];
        }
        foreach ($result as $orderId => $order) {
            $counted = array_filter($order['positions'], static fn (?array $stage, string $lineItemId): bool => !$cancelled[$orderId][$lineItemId], \ARRAY_FILTER_USE_BOTH);
            $result[$orderId] = ['orderStage' => self::orderStage(array_values($counted)), 'positions' => $order['positions']];
        }

        return $result;
    }

    /**
     * Verlauf aus dem Protokoll `stage_changed`, älteste zuerst.
     *
     * @return array<string, list<array<string, mixed>>> Bestellpositions-ID => Stände
     */
    public function historyForOrder(string $orderId, string $visibility = self::VISIBILITY_CUSTOMER, ?Context $context = null): array
    {
        $visibility = self::visibility($visibility);
        if (!Uuid::isValid($orderId)) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(p.order_line_item_id)) AS lineItemId, e.payload, e.created_at
             FROM ld_ordo_event e
             JOIN ld_ordo_position p ON p.id = e.position_id
             JOIN ld_ordo_order o ON o.id = e.ordo_order_id
             WHERE o.order_id = :orderId AND e.type = :type
             ORDER BY e.created_at, e.id',
            ['orderId' => Uuid::fromHexToBytes(strtolower($orderId)), 'type' => StageService::EVENT_TYPE]
        );
        $entries = [];
        foreach ($rows as $row) {
            $payload = json_decode((string) $row['payload'], true);
            if (!\is_array($payload) || !\is_string($payload['stageId'] ?? null)) {
                continue;
            }
            if ($visibility === self::VISIBILITY_CUSTOMER && (($payload['visibility'] ?? null) !== StageCatalog::CUSTOMER || !empty($payload['customerFrozen']))) {
                // ab 1.52 (5.34.14): Stände, die während des Einfrierens nur intern gesetzt wurden, sieht der Kunde nicht
                continue;
            }
            $entries[] = [$row['lineItemId'], $payload, (string) $row['created_at']];
        }
        $stages = $this->stages(array_map(static fn (array $e): string => $e[1]['stageId'], $entries), $context?->getLanguageIdChain() ?? []);

        $result = [];
        foreach ($entries as [$lineItemId, $payload, $createdAt]) {
            $stage = $stages[$payload['stageId']] ?? [
                // inzwischen gelöschter Stand: aus dem Protokoll
                'id' => $payload['stageId'],
                'key' => (string) ($payload['technicalName'] ?? ''),
                'name' => (string) ($payload['technicalName'] ?? ''),
                'customerText' => null,
                'area' => (string) ($payload['area'] ?? ''),
                'sort' => 0,
                'colorKey' => StageCatalog::COLOR_DEFAULT,
                'icon' => null,
                'visibility' => (string) ($payload['visibility'] ?? StageCatalog::CUSTOMER),
            ];
            $since = \is_string($payload['setAt'] ?? null) ? $payload['setAt'] : self::atom($createdAt);
            $codes = self::hasTracking($stage['area']) ? StageEvents::trackingCodes($payload['trackingCodes'] ?? null) : [];
            $result[$lineItemId][] = self::present($stage, $since, self::source($payload['eventName'] ?? null), $codes);
        }

        return $result;
    }

    /**
     * Bestellstand: die Position, die am weitesten zurück ist – kleinster Bereich, dann kleinstes `sort`.
     *
     * @param list<array<string, mixed>|null> $stages
     *
     * @return array<string, mixed>|null
     */
    public static function orderStage(array $stages): ?array
    {
        $best = null;
        foreach ($stages as $stage) {
            if ($stage === null) {
                continue;
            }
            if ($best === null || [StageCatalog::areaIndex($stage['area']), $stage['sort']] < [StageCatalog::areaIndex($best['area']), $best['sort']]) {
                $best = $stage;
            }
        }

        return $best;
    }

    /**
     * Stände aus dem Katalog mit Texten in der ersten Sprache der Kette, die einen Text hat (intern, mit `technicalName`
     * und `active`; nach außen über present()).
     *
     * @param list<string> $stageIds
     * @param list<string> $languageChain
     *
     * @return array<string, array<string, mixed>>
     */
    public function stages(array $stageIds, array $languageChain): array
    {
        $stageIds = self::ids($stageIds);
        if ($stageIds === []) {
            return [];
        }
        $chain = self::chain($languageChain);
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(s.id)) AS id, s.technical_name, s.area, s.position, s.visibility, s.color_key, s.icon, s.active,
                    LOWER(HEX(t.language_id)) AS languageId, t.name, t.customer_text
             FROM ld_ordo_stage s
             LEFT JOIN ld_ordo_stage_translation t ON t.ld_ordo_stage_id = s.id AND t.language_id IN (:languages)
             WHERE s.id IN (:ids)',
            ['ids' => Uuid::fromHexToBytesList($stageIds), 'languages' => Uuid::fromHexToBytesList($chain)],
            ['ids' => ArrayParameterType::BINARY, 'languages' => ArrayParameterType::BINARY]
        );

        $texts = [];
        $result = [];
        foreach ($rows as $row) {
            $result[$row['id']] ??= [
                'id' => $row['id'],
                'key' => (string) $row['technical_name'],
                'technicalName' => (string) $row['technical_name'],
                'name' => (string) $row['technical_name'],
                'customerText' => null,
                'area' => (string) $row['area'],
                'sort' => (int) $row['position'],
                'colorKey' => StageCatalog::isColorKey($row['color_key']) ? (string) $row['color_key'] : StageCatalog::COLOR_DEFAULT,
                'icon' => $row['icon'] !== null && $row['icon'] !== '' ? (string) $row['icon'] : null,
                'visibility' => (string) $row['visibility'],
                'active' => (bool) $row['active'],
            ];
            if ($row['languageId'] !== null) {
                $texts[$row['id']][$row['languageId']] = [$row['name'], $row['customer_text']];
            }
        }
        foreach ($result as $id => $stage) {
            $result[$id]['name'] = self::pick($texts[$id] ?? [], $chain, 0) ?? $stage['key'];
            $result[$id]['customerText'] = self::pick($texts[$id] ?? [], $chain, 1);
        }

        return $result;
    }

    /**
     * Stand nach außen (Vertrag 5.2).
     *
     * @param array<string, mixed> $stage
     *
     * @param list<string>         $trackingCodes
     *
     * @return array{id: string, key: string, name: string, customerText: ?string, area: string, sort: int, colorKey: string, icon: ?string, visibility: string, since: ?string, source: string, trackingCodes: list<string>}
     */
    public static function present(array $stage, ?string $since, string $source, array $trackingCodes = []): array
    {
        return [
            'id' => (string) $stage['id'],
            'key' => (string) $stage['key'],
            'name' => (string) $stage['name'],
            'customerText' => \is_string($stage['customerText'] ?? null) && trim($stage['customerText']) !== '' ? $stage['customerText'] : null,
            'area' => (string) $stage['area'],
            'sort' => (int) $stage['sort'],
            'colorKey' => (string) $stage['colorKey'],
            'icon' => $stage['icon'] ?? null,
            'visibility' => (string) $stage['visibility'],
            'since' => $since,
            'source' => $source,
            'trackingCodes' => self::hasTracking((string) $stage['area']) ? array_values($trackingCodes) : [],
        ];
    }

    /** Sendungsnummern gehören nur an Stände in Versand und Abgeschlossen. */
    public static function hasTracking(string $area): bool
    {
        return $area === StageCatalog::AREA_SHIPPING || $area === StageCatalog::AREA_DONE;
    }

    /**
     * Sendungsnummern je Position: aus den Ereignissen, die den Stand gesetzt haben (Protokoll `stage_changed`), sonst aus der
     * Lieferung (`order_delivery.tracking_codes`, über `order_delivery_position`, ohne Zuordnung für alle Positionen) und den
     * Versandmeldungen der Lieferanten (`supplier_order_shipped`: ab 0.8 je Position aus `lineItemTracking`, ältere
     * Meldungen ohne dieses Feld je Bestellung). Reihenfolge: Ereignisse, dann `lineItemTracking` allein (ohne Lieferungs-
     * und Bestellnummern), sonst Lieferung und Bestellnummern zusammen.
     *
     * @param array<string, string>       $lineItems         Bestellpositions-ID => Bestell-ID
     * @param array<string, list<string>> $fromEvents        Bestellpositions-ID => Nummern
     * @param array<string, list<string>> $fromDeliveries    Bestellpositions-ID => Nummern
     * @param array<string, list<string>> $fromSuppliers     Bestell-ID => Nummern (Meldungen ohne `lineItemTracking`)
     * @param array<string, list<string>> $fromSupplierLines Bestellpositions-ID => Nummern (`lineItemTracking`)
     *
     * @return array<string, list<string>>
     */
    public static function mergeTracking(array $lineItems, array $fromEvents, array $fromDeliveries, array $fromSuppliers, array $fromSupplierLines = []): array
    {
        $result = [];
        foreach ($lineItems as $lineItemId => $orderId) {
            $codes = $fromEvents[$lineItemId] ?? [];
            if ($codes === []) {
                // Nummern je Position aus der Versandmeldung gehen vor: Vectura schreibt alle Nummern in die Lieferung,
                // die meist alle Positionen umfasst (sonst stünden an jeder Position alle Nummern).
                $codes = $fromSupplierLines[$lineItemId] ?? [];
            }
            if ($codes === []) {
                $codes = [...($fromDeliveries[$lineItemId] ?? []), ...($fromSuppliers[$orderId] ?? [])];
            }
            $result[$lineItemId] = StageEvents::trackingCodes($codes);
        }

        return $result;
    }

    /**
     * @param array<string, string> $lineItems Bestellpositions-ID => Bestell-ID
     *
     * @return array<string, list<string>>
     */
    private function tracking(array $lineItems): array
    {
        if ($lineItems === []) {
            return [];
        }
        $lineIds = Uuid::fromHexToBytesList(array_keys($lineItems));
        $orderIds = Uuid::fromHexToBytesList(array_values(array_unique($lineItems)));

        $fromEvents = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(p.order_line_item_id)) AS lineItemId, JSON_EXTRACT(e.payload, \'$.trackingCodes\') AS codes
             FROM ld_ordo_event e JOIN ld_ordo_position p ON p.id = e.position_id
             WHERE p.order_line_item_id IN (:lines) AND e.type = :type AND JSON_EXTRACT(e.payload, \'$.trackingCodes\') IS NOT NULL
             ORDER BY e.created_at, e.id',
            ['lines' => $lineIds, 'type' => StageService::EVENT_TYPE],
            ['lines' => ArrayParameterType::BINARY]
        ) as $row) {
            $fromEvents[$row['lineItemId']] = [...($fromEvents[$row['lineItemId']] ?? []), ...StageEvents::trackingCodes($row['codes'])];
        }

        $fromDeliveries = [];
        $deliveries = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(d.id)) AS id, LOWER(HEX(d.order_id)) AS orderId, d.tracking_codes AS codes,
                    LOWER(HEX(dp.order_line_item_id)) AS lineItemId
             FROM order_delivery d
             LEFT JOIN order_delivery_position dp ON dp.order_delivery_id = d.id AND dp.version_id = d.version_id
             WHERE d.order_id IN (:orders) AND d.version_id = :live',
            ['orders' => $orderIds, 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
            ['orders' => ArrayParameterType::BINARY]
        );
        $assigned = [];
        foreach ($deliveries as $row) {
            if ($row['lineItemId'] !== null) {
                $assigned[$row['id']][$row['lineItemId']] = true;
            }
        }
        foreach ($deliveries as $row) {
            $codes = StageEvents::trackingCodes($row['codes']);
            foreach ($lineItems as $lineItemId => $orderId) {
                if ($codes !== [] && $orderId === $row['orderId'] && (!isset($assigned[$row['id']]) || isset($assigned[$row['id']][$lineItemId]))) {
                    $fromDeliveries[$lineItemId] = [...($fromDeliveries[$lineItemId] ?? []), ...$codes];
                }
            }
        }

        $fromSuppliers = [];
        $fromSupplierLines = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(o.order_id)) AS orderId, JSON_EXTRACT(e.payload, \'$.trackingCodes\') AS codes,
                    JSON_EXTRACT(e.payload, \'$.lineItemTracking\') AS byLine
             FROM ld_ordo_event e JOIN ld_ordo_order o ON o.id = e.ordo_order_id
             WHERE o.order_id IN (:orders) AND e.type = :type
             ORDER BY e.created_at, e.id',
            ['orders' => $orderIds, 'type' => 'supplier_order_shipped'],
            ['orders' => ArrayParameterType::BINARY]
        ) as $row) {
            $byLine = \is_string($row['byLine'] ?? null) ? json_decode($row['byLine'], true) : null;
            if (\is_array($byLine) && $byLine !== []) {
                foreach ($byLine as $lineItemId => $codes) {
                    $lineItemId = strtolower((string) $lineItemId);
                    $fromSupplierLines[$lineItemId] = [...($fromSupplierLines[$lineItemId] ?? []), ...StageEvents::trackingCodes($codes)];
                }
                continue;
            }
            $fromSuppliers[$row['orderId']] = [...($fromSuppliers[$row['orderId']] ?? []), ...StageEvents::trackingCodes($row['codes'])];
        }

        return self::mergeTracking($lineItems, $fromEvents, $fromDeliveries, $fromSuppliers, $fromSupplierLines);
    }

    public static function visibility(string $visibility): string
    {
        if (!\in_array($visibility, [self::VISIBILITY_CUSTOMER, self::VISIBILITY_INTERNAL], true)) {
            throw new \InvalidArgumentException('visibility: customer oder internal.');
        }

        return $visibility;
    }

    public static function source(mixed $eventName): string
    {
        return \is_string($eventName) && $eventName !== '' ? $eventName : StageService::SOURCE_MANUAL;
    }

    /**
     * @param list<string> $ids
     * @param list<string> $languageChain
     *
     * @return list<array{orderId: string, lineItemId: string, cancelled: bool, stage: array<string, mixed>|null}>
     */
    private function load(string $where, array $ids, array $languageChain, string $visibility): array
    {
        $customer = $visibility === self::VISIBILITY_CUSTOMER;
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(o.order_id)) AS orderId, LOWER(HEX(p.order_line_item_id)) AS lineItemId, st.technical_name AS state,
                    LOWER(HEX(' . ($customer ? 'p.customer_stage_id' : 'p.stage_id') . ')) AS stageId,
                    ' . ($customer ? 'p.customer_stage_set_at' : 'p.stage_set_at') . ' AS setAt,
                    ' . ($customer ? 'p.customer_stage_source' : 'p.stage_source') . ' AS source,
                    ' . ($customer ? 'p.customer_freeze' : 'NULL') . ' AS customerFreeze
             FROM ld_ordo_position p
             JOIN ld_ordo_order o ON o.id = p.ordo_order_id
             LEFT JOIN state_machine_state st ON st.id = p.state_id
             WHERE ' . $where,
            ['ids' => Uuid::fromHexToBytesList($ids)],
            ['ids' => ArrayParameterType::BINARY]
        );
        // ab 1.52 (5.34.14): Kundensicht eingefrorener Positionen aus `customerFreeze` (Stand vor der Verschiebung)
        foreach ($rows as &$row) {
            $freeze = FreezeRules::decode($row['customerFreeze'] ?? null);
            if ($freeze !== null) {
                $view = FreezeRules::customerView(['state' => (string) $row['state'], 'changedAt' => null, 'customerStageId' => $row['stageId'] ?: null,
                    'customerStageSetAt' => $row['setAt']], $freeze);
                $row['state'] = $view['state'];
                $row['stageId'] = $view['customerStageId'];
                $row['setAt'] = $view['customerStageSetAt'];
            }
        }
        unset($row);
        $stages = $this->stages(array_values(array_filter(array_column($rows, 'stageId'))), $languageChain);
        $shipping = [];
        foreach ($rows as $row) {
            if (self::hasTracking($stages[$row['stageId'] ?? '']['area'] ?? '')) {
                $shipping[(string) $row['lineItemId']] = (string) $row['orderId'];
            }
        }
        $tracking = $this->tracking($shipping);

        $result = [];
        foreach ($rows as $row) {
            $stage = $stages[$row['stageId'] ?? ''] ?? null;
            if ($stage !== null && $customer && $stage['visibility'] !== StageCatalog::CUSTOMER) {
                $stage = null; // inzwischen auf intern gestellt: nie an den Kunden
            }
            $result[] = [
                'orderId' => $row['orderId'],
                'lineItemId' => $row['lineItemId'],
                'cancelled' => $row['state'] === PositionState::CANCELLED,
                'stage' => $stage !== null ? self::present($stage, \is_string($row['setAt']) ? self::atom($row['setAt']) : null, self::source($row['source']), $tracking[$row['lineItemId']] ?? []) : null,
            ];
        }

        return $result;
    }

    /**
     * @param list<mixed> $ids
     *
     * @return list<string>
     */
    private static function ids(array $ids): array
    {
        return array_values(array_unique(array_filter(array_map(static fn ($id) => \is_string($id) ? strtolower($id) : '', $ids), [Uuid::class, 'isValid'])));
    }

    public static function atom(string $dateTime): string
    {
        return (new \DateTimeImmutable($dateTime, new \DateTimeZone('UTC')))->format(\DATE_ATOM);
    }

    /**
     * @param list<string> $languageChain
     *
     * @return list<string>
     */
    public static function chain(array $languageChain): array
    {
        $chain = array_values(array_filter(array_map(static fn ($id) => \is_string($id) ? strtolower($id) : null, $languageChain), static fn ($id): bool => $id !== null && Uuid::isValid($id)));
        $chain[] = Defaults::LANGUAGE_SYSTEM;

        return array_values(array_unique($chain));
    }

    /**
     * Erster nicht leerer Text in der Reihenfolge der Sprachkette.
     *
     * @param array<string, array{0: ?string, 1: ?string}> $texts Sprach-ID => [Name, Kundentext]
     * @param list<string>                                  $chain
     */
    public static function pick(array $texts, array $chain, int $field): ?string
    {
        foreach ($chain as $languageId) {
            $value = $texts[$languageId][$field] ?? null;
            if (\is_string($value) && trim($value) !== '') {
                return $value;
            }
        }

        return null;
    }
}
