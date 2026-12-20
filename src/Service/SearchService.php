<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Suche nach Nummern (Vertrag admin-api.md 1.9, 5.6): „269453 - 1“/„269453-1“ → Position und Auftrag, „269453“ → Auftrag
 * mit allen Positionen, sonst Teiltreffer in der Auftragsnummer des Lieferanten (Position und Lieferantenbestellung).
 * Eine Bestellnummer mit Bindestrich wird zuerst als ganze Nummer gesucht.
 *
 * Ab 1.41 (W1 „Eine Suche für alles“, 5.6.1): Laufzettel-Code `LD:<Bestellnummer>[:<Pos.>]`, Kunde (Kundennummer genau, Mail genau,
 * Name/Firma als Teiltreffer ab 3 Zeichen), Sendungsnummer (`order_delivery.tracking_codes`, dort spiegelt Vectura seine
 * Sendungen) und – mit Opus 0.29 – `JobStatusProvider::findByCode` (QR = Job-ID, Strichcode = Jobnummer). Dazu `hits`: höchstens
 * 20 Bestellungen mit Nummer, Kunde und Fundstelle für die Trefferliste in der Leiste.
 */
class SearchService
{
    public const MIN_LENGTH = 2;
    public const LIMIT = 200;
    public const HITS = 20;

    /** Teiltreffer im Kundennamen erst ab so vielen Zeichen. */
    public const CUSTOMER_MIN_LENGTH = 3;

    /** Teiltreffer in Sendungsnummern erst ab so vielen Zeichen (sonst trifft „12“ fast jede Sendung). */
    public const TRACKING_MIN_LENGTH = 5;

    /** @var array<string, array{kind: string, text: string, positionIds: array<string, true>, opusJobId?: string}> */
    private array $match = [];

    public function __construct(
        private readonly Connection $connection,
        private readonly ?object $jobStatus = null,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * „LD:270001:1“ bzw. „LD:270001“ (Laufzettel, Auftragsblatt; Scanner tippen wie eine Tastatur) → „270001 - 1“ bzw. „270001“.
     * Groß/klein und Leerzeichen um die Doppelpunkte egal; ein US-Scanner an einem deutschen PC tippt „:“ als „Ö“.
     */
    public static function normalize(string $term): string
    {
        $term = trim($term);
        if (preg_match('/^LD\s*[:Ö]\s*([^:Ö]+?)\s*(?:[:Ö]\s*(\d+))?\s*$/iu', $term, $m) === 1) {
            return isset($m[2]) && $m[2] !== '' ? $m[1] . ' - ' . $m[2] : $m[1];
        }

        return $term;
    }

    /**
     * @return array{ordoOrderIds: list<string>, positionIds: list<string>, hits: list<array<string, mixed>>}
     */
    public function search(string $term, ?Context $context = null): array
    {
        $term = self::normalize($term);
        $orders = [];
        $positions = [];
        $this->match = [];
        if (mb_strlen($term) < self::MIN_LENGTH) {
            return ['ordoOrderIds' => [], 'positionIds' => [], 'hits' => []];
        }
        $live = Uuid::fromHexToBytes(Defaults::LIVE_VERSION);

        foreach (PositionNumber::parse($term) as [$orderNumber, $index]) {
            $rows = $this->connection->fetchAllAssociative(
                'SELECT LOWER(HEX(oo.`id`)) AS `ordoOrderId`, LOWER(HEX(p.`id`)) AS `positionId`, li.`position` AS `position`, li.`parent_id` IS NOT NULL AS `child`
                 FROM `order` o
                 JOIN `ld_ordo_order` oo ON oo.`order_id` = o.`id`
                 LEFT JOIN `ld_ordo_position` p ON p.`ordo_order_id` = oo.`id`
                 LEFT JOIN `order_line_item` li ON li.`id` = p.`order_line_item_id` AND li.`version_id` = :live
                 WHERE o.`version_id` = :live AND o.`order_number` = :number
                 LIMIT ' . (self::LIMIT * 5),
                ['number' => $orderNumber, 'live' => $live]
            );
            if ($rows === []) {
                continue;
            }
            $childIds = [];
            foreach ($rows as $row) {
                if ($index === null) {
                    $orders[$row['ordoOrderId']] = true;
                    $this->note($row['ordoOrderId'], 'order', $orderNumber);
                    if ($row['positionId'] !== null) {
                        $positions[$row['positionId']] = true;
                    }
                } elseif ($row['positionId'] !== null) {
                    if ((bool) $row['child']) {
                        $childIds[] = (string) $row['positionId'];
                    } elseif (PositionNumber::index($row['position']) === $index) {
                        $orders[$row['ordoOrderId']] = true;
                        $positions[$row['positionId']] = true;
                        $this->note($row['ordoOrderId'], 'position', $orderNumber . ' - ' . $index, $row['positionId']);
                    }
                }
            }
            if ($childIds !== []) {
                // Kindpositionen (heute keine): Nummer über den obersten Elternteil
                foreach ((new PositionNumber($this->connection))->forPositions($childIds) as $id => $number) {
                    if ($number['positionIndex'] === $index) {
                        $positions[$id] = true;
                        $orders[$rows[0]['ordoOrderId']] = true;
                        $this->note($rows[0]['ordoOrderId'], 'position', $orderNumber . ' - ' . $index, (string) $id);
                    }
                }
            }
            if ($orders !== []) {
                return $this->result($orders, $positions);
            }
        }

        $like = '%' . addcslashes(mb_strtolower($term), '%_\\') . '%';
        foreach ($this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`ordo_order_id`)) AS `ordoOrderId`, LOWER(HEX(`id`)) AS `positionId`, `supplier_reference` AS `text`
             FROM `ld_ordo_position` WHERE LOWER(`supplier_reference`) LIKE :like LIMIT ' . self::LIMIT,
            ['like' => $like]
        ) as $row) {
            $orders[$row['ordoOrderId']] = true;
            $positions[$row['positionId']] = true;
            $this->note($row['ordoOrderId'], 'supplier', (string) $row['text'], $row['positionId']);
        }
        foreach ($this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(so.`ordo_order_id`)) AS `ordoOrderId`, LOWER(HEX(p.`id`)) AS `positionId`, so.`supplier_reference` AS `text`
             FROM `ld_ordo_supplier_order` so
             LEFT JOIN `ld_ordo_position` p ON p.`supplier_order_id` = so.`id`
             WHERE LOWER(so.`supplier_reference`) LIKE :like LIMIT ' . (self::LIMIT * 5),
            ['like' => $like]
        ) as $row) {
            $orders[$row['ordoOrderId']] = true;
            $this->note($row['ordoOrderId'], 'supplier', (string) $row['text'], $row['positionId']);
            if ($row['positionId'] !== null) {
                $positions[$row['positionId']] = true;
            }
        }

        $whole = [];
        if (mb_strlen($term) >= self::TRACKING_MIN_LENGTH) {
            foreach ($this->connection->fetchAllAssociative(
                'SELECT DISTINCT LOWER(HEX(oo.`id`)) AS `ordoOrderId`, od.`tracking_codes` AS `codes`
                 FROM `order_delivery` od
                 INNER JOIN `ld_ordo_order` oo ON oo.`order_id` = od.`order_id`
                 WHERE od.`version_id` = :live AND od.`order_version_id` = :live AND LOWER(od.`tracking_codes`) LIKE :like
                 LIMIT ' . self::LIMIT,
                ['like' => $like, 'live' => $live]
            ) as $row) {
                $whole[$row['ordoOrderId']] = true;
                $this->note($row['ordoOrderId'], 'tracking', self::matchingCode((string) $row['codes'], $term));
            }
        }

        $lower = mb_strtolower($term);
        $nameMatch = mb_strlen($term) >= self::CUSTOMER_MIN_LENGTH;
        foreach ($this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(oo.`id`)) AS `ordoOrderId`, oc.`customer_number` AS `customerNumber`,
                    TRIM(CONCAT_WS(\' \', NULLIF(oc.`company`, \'\'), CONCAT_WS(\' \', oc.`first_name`, oc.`last_name`))) AS `text`
             FROM `ld_ordo_order` oo
             INNER JOIN `order` o ON o.`id` = oo.`order_id` AND o.`version_id` = :live
             INNER JOIN `order_customer` oc ON oc.`order_id` = o.`id` AND oc.`order_version_id` = :live
             WHERE oc.`customer_number` = :exact OR LOWER(oc.`email`) = :lower'
            . ($nameMatch ? ' OR LOWER(oc.`company`) LIKE :like OR LOWER(CONCAT_WS(\' \', oc.`first_name`, oc.`last_name`)) LIKE :like
                OR LOWER(CONCAT_WS(\' \', oc.`last_name`, oc.`first_name`)) LIKE :like' : '')
            . ' ORDER BY o.`order_date_time` DESC LIMIT ' . self::LIMIT,
            ['exact' => $term, 'lower' => $lower, 'like' => $like, 'live' => $live]
        ) as $row) {
            $whole[$row['ordoOrderId']] = true;
            $this->note($row['ordoOrderId'], 'customer', trim(((string) $row['text']) . ($row['customerNumber'] ? ' · ' . $row['customerNumber'] : '')));
        }

        if ($orders === [] && $whole === []) {
            foreach ($this->opus($term, $context) as $row) {
                $orders[$row['ordoOrderId']] = true;
                $positions[$row['positionId']] = true;
                $this->note($row['ordoOrderId'], 'opus', $row['jobNumber'], $row['positionId'], $row['jobId']);
            }
        }

        if ($whole !== []) {
            // Treffer über die Bestellung (Kunde, Sendung): alle ihre Positionen, damit Listen danach filtern können
            $ids = \array_slice(array_keys($whole), 0, self::LIMIT);
            foreach ($this->connection->fetchAllAssociative(
                'SELECT LOWER(HEX(`ordo_order_id`)) AS `ordoOrderId`, LOWER(HEX(`id`)) AS `positionId` FROM `ld_ordo_position`
                 WHERE `ordo_order_id` IN (:ids) LIMIT ' . (self::LIMIT * 5),
                ['ids' => Uuid::fromHexToBytesList($ids)],
                ['ids' => ArrayParameterType::BINARY]
            ) as $row) {
                $positions[$row['positionId']] = true;
            }
            foreach ($ids as $id) {
                $orders[$id] = true;
            }
        }

        return $this->result($orders, $positions);
    }

    /**
     * Opus 0.29 `JobStatusProvider::findByCode` (lose): Einträge mit `lineItemId` → Position und Akte. Ohne Opus leer.
     *
     * @return list<array{ordoOrderId: string, positionId: string, jobId: string, jobNumber: string}>
     */
    private function opus(string $term, ?Context $context): array
    {
        if ($context === null || $this->jobStatus === null || !method_exists($this->jobStatus, 'findByCode')) {
            return [];
        }
        try {
            $entries = $this->jobStatus->findByCode($term, $context);
        } catch (\Throwable $e) {
            $this->logger?->warning('Ordo: Opus-Suche fehlgeschlagen', ['error' => $e->getMessage()]);

            return [];
        }
        $jobs = [];
        foreach (\is_array($entries) ? \array_slice($entries, 0, self::HITS) : [] as $entry) {
            $lineItemId = \is_array($entry) ? strtolower((string) ($entry['lineItemId'] ?? '')) : '';
            if (Uuid::isValid($lineItemId) && !isset($jobs[$lineItemId])) {
                $jobs[$lineItemId] = ['jobId' => (string) ($entry['jobId'] ?? ''), 'jobNumber' => (string) ($entry['jobNumber'] ?? $term)];
            }
        }
        if ($jobs === []) {
            return [];
        }
        $result = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`ordo_order_id`)) AS `ordoOrderId`, LOWER(HEX(`id`)) AS `positionId`, LOWER(HEX(`order_line_item_id`)) AS `lineItemId`
             FROM `ld_ordo_position` WHERE `order_line_item_id` IN (:ids)',
            ['ids' => Uuid::fromHexToBytesList(array_keys($jobs))],
            ['ids' => ArrayParameterType::BINARY]
        ) as $row) {
            $job = $jobs[$row['lineItemId']] ?? null;
            if ($job !== null) {
                $result[] = ['ordoOrderId' => $row['ordoOrderId'], 'positionId' => $row['positionId']] + $job;
            }
        }

        return $result;
    }

    /** Erster Sendungscode, der den Begriff enthält (für die Trefferliste). */
    public static function matchingCode(string $json, string $term): string
    {
        $codes = json_decode($json, true);
        foreach (\is_array($codes) ? $codes : [] as $code) {
            if (\is_string($code) && mb_stripos($code, $term) !== false) {
                return $code;
            }
        }

        return $term;
    }

    /** Fundstelle je Akte merken: die erste zählt, Positionen sammeln sich. */
    private function note(string $ordoOrderId, string $kind, string $text, ?string $positionId = null, ?string $opusJobId = null): void
    {
        $this->match[$ordoOrderId] ??= ['kind' => $kind, 'text' => $text, 'positionIds' => []] + ($opusJobId ? ['opusJobId' => $opusJobId] : []);
        if ($positionId !== null) {
            $this->match[$ordoOrderId]['positionIds'][$positionId] = true;
        }
    }

    /**
     * @param array<string, true> $orders
     * @param array<string, true> $positions
     *
     * @return array{ordoOrderIds: list<string>, positionIds: list<string>, hits: list<array<string, mixed>>}
     */
    private function result(array $orders, array $positions): array
    {
        $orderIds = \array_slice(array_map('strval', array_keys($orders)), 0, self::LIMIT);

        return [
            'ordoOrderIds' => $orderIds,
            'positionIds' => \array_slice(array_map('strval', array_keys($positions)), 0, self::LIMIT),
            'hits' => $this->hits(\array_slice($orderIds, 0, self::HITS)),
        ];
    }

    /**
     * Trefferliste (5.6.1): je Akte Nummer, Datum, Kunde und Fundstelle; neueste Bestellung zuerst, Nummerntreffer vorn.
     *
     * @param list<string> $ordoOrderIds
     *
     * @return list<array<string, mixed>>
     */
    private function hits(array $ordoOrderIds): array
    {
        if ($ordoOrderIds === []) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(oo.`id`)) AS `ordoOrderId`, LOWER(HEX(o.`id`)) AS `orderId`, o.`order_number` AS `orderNumber`,
                    o.`order_date_time` AS `orderDate`, oc.`customer_number` AS `customerNumber`,
                    TRIM(CONCAT_WS(\' \', NULLIF(oc.`company`, \'\'), CONCAT_WS(\' \', oc.`first_name`, oc.`last_name`))) AS `customer`
             FROM `ld_ordo_order` oo
             INNER JOIN `order` o ON o.`id` = oo.`order_id` AND o.`version_id` = :live
             LEFT JOIN `order_customer` oc ON oc.`order_id` = o.`id` AND oc.`order_version_id` = :live
             WHERE oo.`id` IN (:ids)
             ORDER BY o.`order_date_time` DESC',
            ['ids' => Uuid::fromHexToBytesList($ordoOrderIds), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
            ['ids' => ArrayParameterType::BINARY]
        );
        $rank = ['order' => 0, 'position' => 0, 'opus' => 1, 'tracking' => 2, 'supplier' => 3, 'customer' => 4];
        $hits = array_map(function (array $row) use ($rank): array {
            $match = $this->match[$row['ordoOrderId']] ?? ['kind' => 'order', 'text' => (string) $row['orderNumber'], 'positionIds' => []];
            $positionIds = array_keys($match['positionIds']);

            return [
                'ordoOrderId' => $row['ordoOrderId'],
                'orderId' => $row['orderId'],
                'orderNumber' => $row['orderNumber'],
                'orderDate' => $row['orderDate'],
                'customer' => $row['customer'] ?: null,
                'customerNumber' => $row['customerNumber'] ?: null,
                'match' => $match['kind'],
                'matchText' => $match['text'],
                'positionId' => \count($positionIds) === 1 ? (string) $positionIds[0] : null,
                'opusJobId' => $match['opusJobId'] ?? null,
                '_rank' => $rank[$match['kind']] ?? 9,
            ];
        }, $rows);
        usort($hits, static fn (array $a, array $b): int => $a['_rank'] <=> $b['_rank']);

        return array_map(static function (array $hit): array {
            unset($hit['_rank']);

            return $hit;
        }, $hits);
    }
}
