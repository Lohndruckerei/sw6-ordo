<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Read;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Core\Ordo\Service6\ReturnRules;
use Lohndruckerei\Ordo\Service\PositionState;
use Psr\Log\LoggerInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Lesedienst `ordo.order_read` (Vertrag 1.48, admin-api.md 5.31, E-4c): Positionen und Retouren für andere Plugins, statt direkt in
 * `ld_ordo_position` und `ld_ordo_return` zu lesen (Partnerportal, Vectura). Wirft nie (Fehler → leere Antwort und Log), höchstens
 * MAX_IDS IDs je Aufruf. Öffentliche Felder ohne Notiz, Etikett, Verlauf und Ersteller; interne Felder nur in den `*InStates`- und
 * `internal`-Varianten für Arbeitsplätze (Vectura).
 */
class OrderReadService
{
    public const VERSION = '1.0';
    public const MAX_IDS = 500;
    public const MAX_ROWS = 500;

    public function __construct(
        private readonly Connection $connection,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function version(): string
    {
        return self::VERSION;
    }

    /**
     * @param list<string> $orderIds
     * @param array{internal?: bool, languageId?: ?string} $options
     *
     * @return array<string, list<array<string, mixed>>> orderId => Positionen (Reihenfolge der Bestellung)
     */
    public function positionsForOrders(array $orderIds, ?Context $context = null, array $options = []): array
    {
        $ids = self::ids($orderIds);
        if ($ids === []) {
            return [];
        }
        $result = [];
        foreach ($this->positions('oli.`order_id` IN (:ids)', ['ids' => $ids], ['ids' => ArrayParameterType::BINARY], $options, $context) as $row) {
            $result[$row['orderId']][] = $row;
        }

        return $result;
    }

    /**
     * @param list<string> $lineItemIds
     * @param array{internal?: bool, languageId?: ?string} $options
     *
     * @return array<string, array<string, mixed>> orderLineItemId => Position
     */
    public function positionsForLineItems(array $lineItemIds, ?Context $context = null, array $options = []): array
    {
        $ids = self::ids($lineItemIds);
        if ($ids === []) {
            return [];
        }
        $result = [];
        foreach ($this->positions('p.`order_line_item_id` IN (:ids)', ['ids' => $ids], ['ids' => ArrayParameterType::BINARY], $options, $context) as $row) {
            $result[$row['orderLineItemId']] = $row;
        }

        return $result;
    }

    /**
     * Bestellungen mit mindestens einer Position in einem dieser Zustände (z. B. `ready_to_ship` für Vecturas „Zu versenden“),
     * älteste zuerst, höchstens `$limit` (≤ MAX_ROWS).
     *
     * @param list<string> $states
     *
     * @return list<string> orderIds
     */
    public function orderIdsWithPositionsInStates(array $states, int $limit = self::MAX_ROWS): array
    {
        $states = self::states($states, array_keys(PositionState::STATES));
        if ($states === []) {
            return [];
        }
        try {
            return array_map('strval', $this->connection->fetchFirstColumn(
                'SELECT LOWER(HEX(oli.`order_id`)) FROM `ld_ordo_position` p
                 INNER JOIN `state_machine_state` s ON s.`id` = p.`state_id`
                 INNER JOIN `order_line_item` oli ON oli.`id` = p.`order_line_item_id` AND oli.`version_id` = p.`order_line_item_version_id`
                 WHERE s.`technical_name` IN (:states) AND p.`order_line_item_version_id` = :live
                 GROUP BY oli.`order_id` ORDER BY MIN(p.`created_at`) LIMIT ' . max(1, min($limit, self::MAX_ROWS)),
                ['states' => $states, 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
                ['states' => ArrayParameterType::STRING],
            ));
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: order_read orderIdsWithPositionsInStates', ['exception' => $e->getMessage()]);

            return [];
        }
    }

    /** Hat die Bestellung Positionen in Ordo? (Vectura: Sperre nur für Bestellungen mit Ordo-Akte) */
    public function hasPositions(string $orderId): bool
    {
        return $this->positionsForOrders([$orderId]) !== [];
    }

    /**
     * @param list<string> $orderIds
     *
     * @return array<string, list<array<string, mixed>>> orderId => Retouren, neueste zuerst
     */
    public function returnsForOrders(array $orderIds, ?Context $context = null): array
    {
        $ids = self::ids($orderIds);
        if ($ids === []) {
            return [];
        }
        $result = [];
        foreach ($this->returns('r.`order_id` IN (:ids)', ['ids' => $ids], ['ids' => ArrayParameterType::BINARY], false, 'r.`created_at` DESC', self::MAX_ROWS) as $row) {
            $result[$row['orderId']][] = $row;
        }

        return $result;
    }

    /**
     * Retouren in diesen Zuständen für Arbeitsplätze (Vectura „Retouren-Eingang“), mit internen Feldern `note`, `label`, `receipt`,
     * `orderNumber`, `customerName`; älteste Änderung zuerst, höchstens `$limit` (≤ MAX_ROWS).
     *
     * @param list<string> $states
     *
     * @return list<array<string, mixed>>
     */
    public function returnsInStates(array $states, int $limit = 200): array
    {
        $states = self::states($states, ReturnRules::STATES);

        return $states === [] ? [] : $this->returns('r.`state` IN (:states)', ['states' => $states], ['states' => ArrayParameterType::STRING], true,
            'COALESCE(r.`updated_at`, r.`created_at`) ASC', max(1, min($limit, self::MAX_ROWS)));
    }

    /** @param list<string> $returnIds @return array<string, array<string, mixed>> id => Retoure mit internen Feldern */
    public function returnsByIds(array $returnIds): array
    {
        $ids = self::ids($returnIds);
        if ($ids === []) {
            return [];
        }
        $result = [];
        foreach ($this->returns('r.`id` IN (:ids)', ['ids' => $ids], ['ids' => ArrayParameterType::BINARY], true, 'r.`created_at` DESC', self::MAX_ROWS) as $row) {
            $result[$row['id']] = $row;
        }

        return $result;
    }

    /** @param list<string> $states */
    public function countReturns(array $states): int
    {
        $states = self::states($states, ReturnRules::STATES);
        if ($states === []) {
            return 0;
        }
        try {
            return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM `ld_ordo_return` WHERE `state` IN (:states)', ['states' => $states], ['states' => ArrayParameterType::STRING]);
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: order_read countReturns', ['exception' => $e->getMessage()]);

            return 0;
        }
    }

    /**
     * @param array<string, mixed> $params
     * @param array<string, mixed> $types
     * @param array{internal?: bool, languageId?: ?string} $options
     *
     * @return list<array<string, mixed>>
     */
    private function positions(string $where, array $params, array $types, array $options, ?Context $context): array
    {
        $internal = (bool) ($options['internal'] ?? false);
        $languageId = $options['languageId'] ?? ($context?->getLanguageId());
        $languageId = \is_string($languageId) && Uuid::isValid($languageId) ? $languageId : Defaults::LANGUAGE_SYSTEM;
        try {
            $rows = $this->connection->fetchAllAssociative(
                'SELECT LOWER(HEX(p.`id`)) AS positionId, LOWER(HEX(p.`ordo_order_id`)) AS ordoOrderId, LOWER(HEX(oli.`order_id`)) AS orderId,
                        LOWER(HEX(p.`order_line_item_id`)) AS orderLineItemId, s.`technical_name` AS state,
                        COALESCE(p.`updated_at`, p.`created_at`) AS since, p.`target`, p.`hold_reason` AS holdReason,
                        p.`goods_in` IS NOT NULL AS goodsIn, st.`technical_name` AS stageKey,
                        (SELECT t.`name` FROM `ld_ordo_stage_translation` t WHERE t.`ld_ordo_stage_id` = p.`stage_id` AND t.`name` IS NOT NULL
                            ORDER BY t.`language_id` = :lang DESC, t.`language_id` = :system DESC LIMIT 1) AS stageLabel
                 FROM `ld_ordo_position` p
                 INNER JOIN `state_machine_state` s ON s.`id` = p.`state_id`
                 INNER JOIN `order_line_item` oli ON oli.`id` = p.`order_line_item_id` AND oli.`version_id` = p.`order_line_item_version_id`
                 LEFT JOIN `ld_ordo_stage` st ON st.`id` = p.`stage_id`
                 WHERE p.`order_line_item_version_id` = :live AND ' . $where . '
                 ORDER BY oli.`order_id`, oli.`position`',
                $params + ['live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION), 'lang' => Uuid::fromHexToBytes($languageId), 'system' => Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM)],
                $types,
            );
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: order_read positions', ['exception' => $e->getMessage()]);

            return [];
        }

        return array_map(static function (array $row) use ($internal): array {
            $position = [
                'positionId' => (string) $row['positionId'],
                'orderId' => (string) $row['orderId'],
                'orderLineItemId' => (string) $row['orderLineItemId'],
                'state' => (string) $row['state'],
                'since' => self::iso($row['since']),
                'target' => $row['target'] !== null ? (string) $row['target'] : null,
                'onHold' => $row['state'] === PositionState::ON_HOLD,
            ];
            if ($internal) {
                $position += [
                    'ordoOrderId' => (string) $row['ordoOrderId'],
                    'holdReason' => $row['holdReason'] !== null ? (string) $row['holdReason'] : null,
                    'goodsIn' => (bool) $row['goodsIn'],
                    'stage' => $row['stageKey'] !== null ? ['key' => (string) $row['stageKey'], 'label' => $row['stageLabel'] !== null ? (string) $row['stageLabel'] : null] : null,
                ];
            }

            return $position;
        }, $rows);
    }

    /**
     * @param array<string, mixed> $params
     * @param array<string, mixed> $types
     *
     * @return list<array<string, mixed>>
     */
    private function returns(string $where, array $params, array $types, bool $internal, string $order, int $limit): array
    {
        try {
            $rows = $this->connection->fetchAllAssociative(
                "SELECT LOWER(HEX(r.`id`)) AS id, r.`number`, LOWER(HEX(r.`order_id`)) AS orderId, r.`positions`, r.`reason`, r.`note`, r.`state`,
                        r.`label`, r.`receipt`, r.`resolution`, r.`amount`, r.`settlement`, r.`created_at` AS createdAt, r.`updated_at` AS updatedAt,
                        o.`order_number` AS orderNumber, cur.`iso_code` AS currency,
                        TRIM(CONCAT(COALESCE(oc.`company`, ''), IF(oc.`company` IS NULL OR oc.`company` = '', '', ' · '),
                             COALESCE(oc.`first_name`, ''), ' ', COALESCE(oc.`last_name`, ''))) AS customerName
                 FROM `ld_ordo_return` r
                 LEFT JOIN `order` o ON o.`id` = r.`order_id` AND o.`version_id` = :live
                 LEFT JOIN `currency` cur ON cur.`id` = o.`currency_id`
                 LEFT JOIN `order_customer` oc ON oc.`order_id` = o.`id` AND oc.`order_version_id` = o.`version_id`
                 WHERE " . $where . ' ORDER BY ' . $order . ' LIMIT ' . $limit,
                $params + ['live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
                $types,
            );
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: order_read returns', ['exception' => $e->getMessage()]);

            return [];
        }

        return array_map(static fn (array $row): array => self::returnRow($row, $internal), $rows);
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    public static function returnRow(array $row, bool $internal): array
    {
        $json = static fn (mixed $value): mixed => \is_string($value) && $value !== '' ? json_decode($value, true) : null;
        $positions = array_values(array_map(static fn (array $p): array => [
            'orderLineItemId' => (string) ($p['orderLineItemId'] ?? ''),
            'quantity' => (int) ($p['quantity'] ?? 0),
            'label' => (string) ($p['label'] ?? ''),
        ], array_filter((array) ($json($row['positions'] ?? null) ?: []), 'is_array')));
        $resolution = $row['resolution'] !== null ? (string) $row['resolution'] : null;
        $refund = null;
        if ($row['state'] === ReturnRules::RESOLVED && $resolution !== null && str_starts_with($resolution, 'refund_')) {
            $settlement = $json($row['settlement'] ?? null);
            $amount = $json($row['amount'] ?? null);
            $settlement = \is_array($settlement) ? $settlement : [];
            $amount = \is_array($amount) ? $amount : [];
            $refund = [
                'gross' => self::number($settlement['amountGross'] ?? $amount['gross'] ?? null),
                'net' => self::number($settlement['amountNet'] ?? $amount['net'] ?? null),
                'currency' => \is_string($settlement['currencyIsoCode'] ?? null) ? $settlement['currencyIsoCode'] : ($row['currency'] ?? null),
            ];
        }
        $result = [
            'id' => (string) $row['id'],
            'number' => (string) $row['number'],
            'orderId' => $row['orderId'] !== null ? (string) $row['orderId'] : null,
            'state' => (string) $row['state'],
            'createdAt' => self::iso($row['createdAt']),
            'updatedAt' => self::iso($row['updatedAt'] ?? null),
            'positions' => $positions,
            'reason' => $row['reason'] !== null ? (string) $row['reason'] : null,
            'resolution' => $resolution,
            'refund' => $refund,
        ];
        if ($internal) {
            $result += [
                'orderNumber' => $row['orderNumber'] ?? null,
                'customerName' => isset($row['customerName']) ? trim((string) $row['customerName'], ' ·') : null,
                'note' => $row['note'] ?? null,
                'label' => $json($row['label'] ?? null),
                'receipt' => $json($row['receipt'] ?? null),
            ];
        }

        return $result;
    }

    /** @param list<mixed> $ids @return list<string> Binär-IDs, gültig, eindeutig, höchstens MAX_IDS */
    private static function ids(array $ids): array
    {
        $result = [];
        foreach ($ids as $id) {
            $id = \is_string($id) ? strtolower(trim($id)) : '';
            if (Uuid::isValid($id)) {
                $result[$id] = Uuid::fromHexToBytes($id);
            }
            if (\count($result) >= self::MAX_IDS) {
                break;
            }
        }

        return array_values($result);
    }

    /** @param list<mixed> $states @param list<string> $known @return list<string> */
    private static function states(array $states, array $known): array
    {
        return array_values(array_intersect(array_map('strval', $states), $known));
    }

    private static function number(mixed $value): ?float
    {
        return is_numeric($value) ? round((float) $value, 2) : null;
    }

    private static function iso(mixed $value): ?string
    {
        if (!\is_string($value) || $value === '') {
            return null;
        }
        try {
            return (new \DateTimeImmutable($value, new \DateTimeZone('UTC')))->format(\DATE_ATOM);
        } catch (\Throwable) {
            return null;
        }
    }
}
