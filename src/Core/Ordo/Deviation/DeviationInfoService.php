<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Deviation;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Service\PositionNumber;
use Psr\Log\LoggerInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Abweichungen lesen, ohne zu schreiben (Vertrag 1.53, admin-api.md 5.35):
 * - Lesedienst **`ordo.deviation_info`** für Pecunia (5.35.4, lose wie 5.31): `forOrder()` liefert die zu druckenden Hinweise.
 * - Kennzeichen `deviation` je Position für Stationslisten und Weg (5.35.3).
 * Wirft nie (Fehler → leere Antwort, Log).
 */
class DeviationInfoService
{
    private const HEX = '/^[0-9a-f]{32}$/';

    public function __construct(
        private readonly Connection $connection,
        private readonly LoggerInterface $logger,
        private readonly ?PositionNumber $positionNumber = null,
    ) {
    }

    /**
     * Hinweise, die auf Rechnung und Lieferschein gedruckt werden sollen, in der Reihenfolge der Positionen (5.35.4):
     * `[{deviationId, lineItemId, positionNumber, customerText, decision, chargeId}]`. `lineItemId` ist die Bestellposition
     * oberster Ebene. Ohne `silent`, ohne zurückgezogene; `surcharge` nur, wenn die Bezeichnung der Nachberechnung den Text nicht
     * mehr enthält.
     *
     * @return list<array{deviationId: string, lineItemId: ?string, positionNumber: ?string, customerText: string, decision: ?string, chargeId: ?string}>
     */
    public function forOrder(string $orderId): array
    {
        try {
            $orderId = strtolower(trim($orderId));
            if (preg_match(self::HEX, $orderId) !== 1) {
                return [];
            }
            $rows = $this->connection->fetchAllAssociative(
                "SELECT LOWER(HEX(d.`id`)) AS deviationId, LOWER(HEX(d.`line_item_id`)) AS lineItemId, LOWER(HEX(d.`position_id`)) AS positionId,
                    d.`customer_text` AS customerText, d.`decision`, LOWER(HEX(d.`charge_id`)) AS chargeId, d.`state`,
                    d.`reported_at` AS reportedAt, li.`position` AS sort
                 FROM `ld_ordo_deviation` d
                 LEFT JOIN `order_line_item` li ON li.`id` = d.`line_item_id` AND li.`version_id` = :live
                 WHERE d.`order_id` = :id AND d.`state` <> 'withdrawn' AND (d.`decision` IS NULL OR d.`decision` <> 'silent')",
                ['id' => Uuid::fromHexToBytes($orderId), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
            );
            if ($rows === []) {
                return [];
            }
            $numbers = $this->positionNumber?->forPositions(array_values(array_filter(array_column($rows, 'positionId')))) ?? [];
            $rows = array_map(static fn (array $row): array => [
                'deviationId' => (string) $row['deviationId'],
                'lineItemId' => $row['lineItemId'] !== null ? (string) $row['lineItemId'] : null,
                'positionNumber' => $row['positionId'] !== null ? ($numbers[$row['positionId']]['positionNumber'] ?? null) : null,
                'customerText' => (string) $row['customerText'],
                'decision' => $row['decision'] !== null ? (string) $row['decision'] : null,
                'chargeId' => $row['chargeId'] !== null ? (string) $row['chargeId'] : null,
                'state' => (string) $row['state'],
                'sort' => $row['sort'] !== null ? (int) $row['sort'] : \PHP_INT_MAX,
                'reportedAt' => $row['reportedAt'] !== null ? (string) $row['reportedAt'] : null,
            ], $rows);

            return DeviationRules::printable($rows, $this->chargeLabels(array_values(array_filter(array_column($rows, 'chargeId')))));
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: ordo.deviation_info forOrder fehlgeschlagen', ['exception' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * Kennzeichen „Abweichung“ je Position (5.35.3): `{<positionId>: {count, open}}` nur für Positionen mit nicht zurückgezogenen
     * Abweichungen; `open` = noch nicht entschieden.
     *
     * @param list<mixed> $positionIds
     *
     * @return array<string, array{count: int, open: int}>
     */
    public function flags(array $positionIds): array
    {
        try {
            $ids = array_values(array_unique(array_filter(array_map(
                static fn (mixed $id): ?string => \is_string($id) && preg_match(self::HEX, strtolower($id)) === 1 ? strtolower($id) : null,
                $positionIds,
            ))));
            if ($ids === []) {
                return [];
            }
            $result = [];
            foreach ($this->connection->fetchAllAssociative(
                "SELECT LOWER(HEX(`position_id`)) AS positionId, COUNT(*) AS cnt, SUM(`state` = 'open') AS openCount
                 FROM `ld_ordo_deviation` WHERE `position_id` IN (:ids) AND `state` <> 'withdrawn' GROUP BY `position_id`",
                ['ids' => Uuid::fromHexToBytesList($ids)],
                ['ids' => ArrayParameterType::BINARY],
            ) as $row) {
                $result[(string) $row['positionId']] = ['count' => (int) $row['cnt'], 'open' => (int) $row['openCount']];
            }

            return $result;
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Kennzeichen „Abweichung“ nicht gelesen', ['exception' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * Bezeichnung der Nachberechnung: die der gebuchten Bestellposition (falls dort geändert), sonst die gespeicherte.
     *
     * @param list<string> $chargeIds
     *
     * @return array<string, string>
     */
    public function chargeLabels(array $chargeIds): array
    {
        $chargeIds = array_values(array_unique(array_filter($chargeIds, static fn (string $id): bool => preg_match(self::HEX, $id) === 1)));
        if ($chargeIds === []) {
            return [];
        }

        return array_map('strval', $this->connection->fetchAllKeyValue(
            'SELECT LOWER(HEX(c.`id`)), COALESCE(li.`label`, c.`label`) FROM `ld_ordo_charge` c
             LEFT JOIN `order_line_item` li ON li.`id` = c.`charge_line_item_id` AND li.`version_id` = :live
             WHERE c.`id` IN (:ids)',
            ['ids' => Uuid::fromHexToBytesList($chargeIds), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
            ['ids' => ArrayParameterType::BINARY],
        ));
    }
}
