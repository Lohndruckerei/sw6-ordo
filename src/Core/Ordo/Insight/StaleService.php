<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Insight;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Core\Ordo\Calendar\WorkCalendar;
use Lohndruckerei\Ordo\Core\Ordo\Service6\ReturnRules;
use Lohndruckerei\Ordo\Service\ComplaintRules;
use Lohndruckerei\Ordo\Service\PositionNumber;
use Lohndruckerei\Ordo\Service\PositionState;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Chef-Liste „Hängt seit mehr als 2 Arbeitstagen“ (B1, Vertrag 1.40, admin-api.md 5.16.7): offene Positionen, Reklamationen und
 * Retouren ohne Bewegung im Protokoll, älteste zuerst, je Eintrag der Weg in die Akte. Regeln in StaleRules.
 */
class StaleService
{
    public function __construct(
        private readonly Connection $connection,
        private readonly WorkCalendar $calendar,
        private readonly ?PositionNumber $positionNumber = null,
    ) {
    }

    /**
     * @return array{count: int, days: int, items: list<array<string, mixed>>}
     */
    public function list(\DateTimeZone $zone, ?\DateTimeImmutable $now = null, int $limit = StaleRules::LIMIT): array
    {
        $now ??= new \DateTimeImmutable();
        $cutoff = StaleRules::sqlCutoff($now, $zone);
        $items = [...$this->positions($cutoff), ...$this->complaints($cutoff), ...$this->returns($cutoff)];
        $today = $now->setTimezone($zone)->format('Y-m-d');
        $items = StaleRules::select($items, $today, $zone, fn (string $from, string $to): int => $this->calendar->countDays($from, $to, 'work'));
        $count = \count($items);
        $items = \array_slice($items, 0, max(1, $limit));
        $this->withLastEvent($items);

        return ['count' => $count, 'days' => StaleRules::DAYS, 'items' => array_map(static function (array $item): array {
            $item['lastAt'] = (new \DateTimeImmutable((string) $item['lastAt'], new \DateTimeZone('UTC')))->format(\DATE_ATOM);
            unset($item['ordoOrderId']);

            return $item;
        }, $items)];
    }

    /** @return list<array<string, mixed>> */
    private function positions(string $cutoff): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT * FROM (
                SELECT LOWER(HEX(p.`id`)) AS id, LOWER(HEX(p.`ordo_order_id`)) AS ordoOrderId, LOWER(HEX(oo.`order_id`)) AS orderId,
                       o.`order_number` AS orderNumber, li.`label`, s.`technical_name` AS state, st.`name` AS stateName,
                       GREATEST(p.`created_at`,
                           COALESCE((SELECT MAX(e.`created_at`) FROM `ld_ordo_event` e WHERE e.`position_id` = p.`id`), p.`created_at`),
                           COALESCE((SELECT MAX(e2.`created_at`) FROM `ld_ordo_event` e2 WHERE e2.`ordo_order_id` = p.`ordo_order_id` AND e2.`position_id` IS NULL), p.`created_at`)
                       ) AS lastAt
                FROM `ld_ordo_position` p
                JOIN `ld_ordo_order` oo ON oo.`id` = p.`ordo_order_id`
                JOIN `order` o ON o.`id` = oo.`order_id` AND o.`version_id` = :live
                JOIN `state_machine_state` s ON s.`id` = p.`state_id`
                LEFT JOIN `state_machine_state_translation` st ON st.`state_machine_state_id` = s.`id` AND st.`language_id` = :language
                LEFT JOIN `order_line_item` li ON li.`id` = p.`order_line_item_id` AND li.`version_id` = :live
                WHERE s.`technical_name` NOT IN (:finished)
             ) x WHERE x.lastAt < :cutoff ORDER BY x.lastAt LIMIT 1000',
            ['live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION), 'language' => Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM),
                'finished' => PositionState::FINISHED, 'cutoff' => $cutoff],
            ['finished' => ArrayParameterType::STRING],
        );
        $numbers = $this->positionNumber?->forPositions(array_column($rows, 'id')) ?? [];

        return array_map(static fn (array $r): array => [
            'kind' => StaleRules::KIND_POSITION, 'id' => $r['id'], 'ordoOrderId' => $r['ordoOrderId'], 'orderId' => $r['orderId'],
            'orderNumber' => $r['orderNumber'], 'number' => $numbers[$r['id']]['positionNumber'] ?? $r['orderNumber'],
            'label' => $r['label'], 'state' => $r['state'], 'stateName' => $r['stateName'] ?? $r['state'], 'lastAt' => $r['lastAt'],
        ], $rows);
    }

    /** @return list<array<string, mixed>> */
    private function complaints(string $cutoff): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(c.`id`)) AS id, LOWER(HEX(c.`ordo_order_id`)) AS ordoOrderId, LOWER(HEX(c.`order_id`)) AS orderId, c.`number`, c.`state`,
                    o.`order_number` AS orderNumber,
                    GREATEST(c.`created_at`, COALESCE(c.`updated_at`, c.`created_at`), COALESCE(c.`state_changed_at`, c.`created_at`)) AS lastAt
             FROM `ld_ordo_complaint` c
             LEFT JOIN `order` o ON o.`id` = c.`order_id` AND o.`version_id` = :live
             WHERE c.`state` <> :resolved
             HAVING lastAt < :cutoff ORDER BY lastAt LIMIT 500',
            ['live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION), 'resolved' => ComplaintRules::RESOLVED, 'cutoff' => $cutoff],
        );

        return array_map(static fn (array $r): array => [
            'kind' => StaleRules::KIND_COMPLAINT, 'id' => $r['id'], 'ordoOrderId' => $r['ordoOrderId'], 'orderId' => $r['orderId'],
            'orderNumber' => $r['orderNumber'], 'number' => $r['number'], 'label' => null, 'state' => $r['state'], 'stateName' => null, 'lastAt' => $r['lastAt'],
        ], $rows);
    }

    /** @return list<array<string, mixed>> */
    private function returns(string $cutoff): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(r.`id`)) AS id, LOWER(HEX(r.`ordo_order_id`)) AS ordoOrderId, LOWER(HEX(r.`order_id`)) AS orderId, r.`number`, r.`state`,
                    o.`order_number` AS orderNumber, GREATEST(r.`created_at`, COALESCE(r.`updated_at`, r.`created_at`)) AS lastAt
             FROM `ld_ordo_return` r
             LEFT JOIN `order` o ON o.`id` = r.`order_id` AND o.`version_id` = :live
             WHERE r.`state` NOT IN (:closed)
             HAVING lastAt < :cutoff ORDER BY lastAt LIMIT 500',
            ['live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION), 'closed' => [ReturnRules::RESOLVED, ReturnRules::REJECTED, ReturnRules::CANCELLED], 'cutoff' => $cutoff],
            ['closed' => ArrayParameterType::STRING],
        );

        return array_map(static fn (array $r): array => [
            'kind' => StaleRules::KIND_RETURN, 'id' => $r['id'], 'ordoOrderId' => $r['ordoOrderId'], 'orderId' => $r['orderId'],
            'orderNumber' => $r['orderNumber'], 'number' => $r['number'], 'label' => null, 'state' => $r['state'], 'stateName' => null, 'lastAt' => $r['lastAt'],
        ], $rows);
    }

    /**
     * Letzter Protokolleintrag je Position (Text), damit der Chef sieht, wo es steht. Reklamationen und Retouren: letzter Eintrag der Akte.
     *
     * @param list<array<string, mixed>> $items
     */
    private function withLastEvent(array &$items): void
    {
        $positionIds = array_column(array_filter($items, static fn (array $i): bool => $i['kind'] === StaleRules::KIND_POSITION), 'id');
        $last = [];
        if ($positionIds !== []) {
            foreach ($this->connection->fetchAllAssociative(
                'SELECT LOWER(HEX(e.`position_id`)) AS id, e.`type`, e.`message` FROM `ld_ordo_event` e
                 WHERE e.`position_id` IN (:ids) ORDER BY e.`created_at` DESC LIMIT 5000',
                ['ids' => Uuid::fromHexToBytesList($positionIds)],
                ['ids' => ArrayParameterType::BINARY],
            ) as $row) {
                $last[$row['id']] ??= $row;
            }
        }
        foreach ($items as &$item) {
            $event = $item['kind'] === StaleRules::KIND_POSITION ? ($last[$item['id']] ?? null) : null;
            $item['lastType'] = $event['type'] ?? null;
            $item['lastText'] = isset($event['message']) && \is_string($event['message']) ? mb_substr($event['message'], 0, 200) : null;
        }
        unset($item);
    }
}
