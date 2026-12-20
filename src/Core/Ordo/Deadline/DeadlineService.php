<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Deadline;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Core\Ordo\Calendar\WorkCalendar;
use Psr\Log\LoggerInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Liefertermin-Ampel je Position (W3, Vertrag 1.41, 5.24.2): liest Termin, Ziel, Lieferantenbestellung und – wenn Opus 0.29
 * installiert ist – die Restzeit (`remaining.throughSeconds`) und rechnet mit `DeadlineRules`. Wirft nie; fehlt etwas,
 * fehlt die Position im Ergebnis.
 */
class DeadlineService
{
    public const MAX_IDS = 200;

    public function __construct(
        private readonly Connection $connection,
        private readonly WorkCalendar $calendar,
        private readonly ?object $jobStatus = null,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * @param list<string> $positionIds
     *
     * @return array<string, array<string, mixed>> positionId → Ampel (DeadlineRules::evaluate)
     */
    public function forPositions(array $positionIds, Context $context, ?\DateTimeImmutable $now = null): array
    {
        $ids = array_values(array_unique(array_filter(array_map(static fn ($id): string => strtolower((string) $id), $positionIds), Uuid::isValid(...))));
        if ($ids === []) {
            return [];
        }
        $ids = \array_slice($ids, 0, self::MAX_IDS);
        try {
            $rows = $this->connection->fetchAllAssociative(
                'SELECT LOWER(HEX(p.`id`)) AS `positionId`, LOWER(HEX(p.`order_line_item_id`)) AS `lineItemId`, p.`target`, s.`technical_name` AS `state`,
                        JSON_UNQUOTE(JSON_EXTRACT(li.`payload`, \'$.ldDeliveryDate\')) AS `lineDate`,
                        JSON_UNQUOTE(JSON_EXTRACT(o.`custom_fields`, \'$.ld_delivery_date\')) AS `orderDueDate`,
                        COALESCE(so.`confirmed_delivery_date`, so.`delivery_date`) AS `supplierDate`
                 FROM `ld_ordo_position` p
                 INNER JOIN `state_machine_state` s ON s.`id` = p.`state_id`
                 INNER JOIN `ld_ordo_order` oo ON oo.`id` = p.`ordo_order_id`
                 LEFT JOIN `order_line_item` li ON li.`id` = p.`order_line_item_id` AND li.`version_id` = :live
                 LEFT JOIN `order` o ON o.`id` = oo.`order_id` AND o.`version_id` = :live
                 LEFT JOIN `ld_ordo_supplier_order` so ON so.`id` = p.`supplier_order_id`
                 WHERE p.`id` IN (:ids)',
                ['ids' => Uuid::fromHexToBytesList($ids), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
                ['ids' => ArrayParameterType::BINARY],
            );
        } catch (\Throwable $e) {
            $this->logger?->warning('Ordo: Liefertermin-Ampel nicht lesbar', ['error' => $e->getMessage()]);

            return [];
        }
        $through = $this->remaining(array_values(array_filter(array_column($rows, 'lineItemId'))), $context);
        $now ??= new \DateTimeImmutable();
        $result = [];
        foreach ($rows as $row) {
            $deadline = DeadlineRules::evaluate([
                'state' => (string) $row['state'],
                'target' => $row['target'] !== null ? (string) $row['target'] : null,
                'dueDate' => DeadlineRules::day($row['lineDate'] ?? null) ?? DeadlineRules::day($row['orderDueDate'] ?? null),
                'supplierDate' => $row['supplierDate'] ?? null,
                'throughSeconds' => $through[(string) $row['lineItemId']] ?? null,
            ], $this->calendar, $now);
            if ($deadline !== null) {
                $result[(string) $row['positionId']] = $deadline;
            }
        }

        return $result;
    }

    /**
     * Restzeit aus Opus (0.29): `forLineItems` → `remaining.throughSeconds`; ohne Opus oder ohne `remaining` leer.
     *
     * @param list<string> $lineItemIds
     *
     * @return array<string, int> lineItemId → Sekunden
     */
    private function remaining(array $lineItemIds, Context $context): array
    {
        if ($lineItemIds === [] || $this->jobStatus === null || !method_exists($this->jobStatus, 'forLineItems')) {
            return [];
        }
        try {
            $entries = $this->jobStatus->forLineItems($lineItemIds, $context);
        } catch (\Throwable $e) {
            $this->logger?->warning('Ordo: Restzeit aus Opus nicht lesbar', ['error' => $e->getMessage()]);

            return [];
        }
        $result = [];
        foreach (\is_array($entries) ? $entries : [] as $lineItemId => $entry) {
            $seconds = \is_array($entry) && \is_array($entry['remaining'] ?? null) ? ($entry['remaining']['throughSeconds'] ?? null) : null;
            if (is_numeric($seconds)) {
                $result[strtolower((string) $lineItemId)] = (int) $seconds;
            }
        }

        return $result;
    }
}
