<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Suche nach Nummern (Vertrag admin-api.md 1.9, 5.6): „269453 - 1“/„269453-1“ → Position und Auftrag, „269453“ → Auftrag
 * mit allen Positionen, sonst Teiltreffer in der Auftragsnummer des Lieferanten (Position und Lieferantenbestellung).
 * Eine Bestellnummer mit Bindestrich wird zuerst als ganze Nummer gesucht.
 */
class SearchService
{
    public const MIN_LENGTH = 2;
    public const LIMIT = 200;

    public function __construct(private readonly Connection $connection)
    {
    }

    /** @return array{ordoOrderIds: list<string>, positionIds: list<string>} */
    public function search(string $term): array
    {
        $term = trim($term);
        $orders = [];
        $positions = [];
        if (mb_strlen($term) < self::MIN_LENGTH) {
            return ['ordoOrderIds' => [], 'positionIds' => []];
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
                    if ($row['positionId'] !== null) {
                        $positions[$row['positionId']] = true;
                    }
                } elseif ($row['positionId'] !== null) {
                    if ((bool) $row['child']) {
                        $childIds[] = (string) $row['positionId'];
                    } elseif (PositionNumber::index($row['position']) === $index) {
                        $orders[$row['ordoOrderId']] = true;
                        $positions[$row['positionId']] = true;
                    }
                }
            }
            if ($childIds !== []) {
                // Kindpositionen (heute keine): Nummer über den obersten Elternteil
                foreach ((new PositionNumber($this->connection))->forPositions($childIds) as $id => $number) {
                    if ($number['positionIndex'] === $index) {
                        $positions[$id] = true;
                        $orders[$rows[0]['ordoOrderId']] = true;
                    }
                }
            }
            if ($orders !== []) {
                return self::result($orders, $positions);
            }
        }

        $like = '%' . addcslashes(mb_strtolower($term), '%_\\') . '%';
        foreach ($this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`ordo_order_id`)) AS `ordoOrderId`, LOWER(HEX(`id`)) AS `positionId`
             FROM `ld_ordo_position` WHERE LOWER(`supplier_reference`) LIKE :like LIMIT ' . self::LIMIT,
            ['like' => $like]
        ) as $row) {
            $orders[$row['ordoOrderId']] = true;
            $positions[$row['positionId']] = true;
        }
        foreach ($this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(so.`ordo_order_id`)) AS `ordoOrderId`, LOWER(HEX(p.`id`)) AS `positionId`
             FROM `ld_ordo_supplier_order` so
             LEFT JOIN `ld_ordo_position` p ON p.`supplier_order_id` = so.`id`
             WHERE LOWER(so.`supplier_reference`) LIKE :like LIMIT ' . (self::LIMIT * 5),
            ['like' => $like]
        ) as $row) {
            $orders[$row['ordoOrderId']] = true;
            if ($row['positionId'] !== null) {
                $positions[$row['positionId']] = true;
            }
        }

        return self::result($orders, $positions);
    }

    /**
     * @param array<string, true> $orders
     * @param array<string, true> $positions
     *
     * @return array{ordoOrderIds: list<string>, positionIds: list<string>}
     */
    private static function result(array $orders, array $positions): array
    {
        return [
            'ordoOrderIds' => \array_slice(array_map('strval', array_keys($orders)), 0, self::LIMIT),
            'positionIds' => \array_slice(array_map('strval', array_keys($positions)), 0, self::LIMIT),
        ];
    }
}
