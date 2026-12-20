<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Insight;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Service\ComplaintRules;
use Lohndruckerei\Ordo\Service\PositionNumber;
use Lohndruckerei\Ordo\Service\PositionState;
use Lohndruckerei\Ordo\Service\StageService;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Chef-Statistik (Vertrag 1.25, 5.16.5): Umsatz, Durchlauf- und Liegezeiten je Stand, „Weg verlassen“, Reklamationen.
 * Nur lesend. Umsatz = `order.amount_net` / `currency_factor` der Bestellungen in der Live-Version ohne Storno.
 */
class StatisticsService
{
    public const BY = ['total', 'customer', 'product'];

    public function __construct(
        private readonly Connection $connection,
        private readonly ?PositionNumber $positionNumber = null,
        private readonly ?StaleService $stale = null,
    ) {
    }

    /**
     * „Hängt seit mehr als 2 Arbeitstagen“ (B1, 1.40, 5.16.7).
     *
     * @return array{count: int, days: int, items: list<array<string, mixed>>}
     */
    public function stale(\DateTimeZone $zone, int $limit = StaleRules::LIMIT): array
    {
        return $this->stale?->list($zone, null, $limit) ?? ['count' => 0, 'days' => StaleRules::DAYS, 'items' => []];
    }

    /** Zeitzone des Admin-Benutzers, sonst Europe/Berlin. */
    public function zone(Context $context): \DateTimeZone
    {
        $source = $context->getSource();
        if ($source instanceof AdminApiSource && $source->getUserId() !== null && Uuid::isValid($source->getUserId())) {
            $zone = $this->connection->fetchOne('SELECT `time_zone` FROM `user` WHERE `id` = :id', ['id' => Uuid::fromHexToBytes($source->getUserId())]);
            if (\is_string($zone) && $zone !== '' && \in_array($zone, \DateTimeZone::listIdentifiers(), true)) {
                return new \DateTimeZone($zone);
            }
        }

        return new \DateTimeZone(StatisticsRules::DEFAULT_TIMEZONE);
    }

    /** Locale-Code des Admin-Benutzers („de-DE“), sonst null. */
    public function userLocale(Context $context): ?string
    {
        $source = $context->getSource();
        if (!$source instanceof AdminApiSource || $source->getUserId() === null || !Uuid::isValid($source->getUserId())) {
            return null;
        }
        $code = $this->connection->fetchOne('SELECT l.`code` FROM `user` u JOIN `locale` l ON l.`id` = u.`locale_id` WHERE u.`id` = :id',
            ['id' => Uuid::fromHexToBytes($source->getUserId())]);

        return \is_string($code) ? $code : null;
    }

    /** @return array<string, mixed> */
    public function revenue(\DateTimeImmutable $from, \DateTimeImmutable $to, string $group, string $by, \DateTimeZone $zone): array
    {
        if (!\in_array($group, StatisticsRules::GROUPS, true) || !\in_array($by, self::BY, true)) {
            throw new \DomainException('Unbekannte Gruppierung.');
        }
        $rows = $this->orderRows($from, $to);
        $series = array_fill_keys(StatisticsRules::periods($from, $to, $group, $zone), ['net' => 0.0, 'count' => 0]);
        $total = 0.0;
        $top = [];
        foreach ($rows as $row) {
            $net = (float) $row['net'];
            $total += $net;
            $period = StatisticsRules::period(new \DateTimeImmutable((string) $row['at'], new \DateTimeZone('UTC')), $group, $zone);
            $series[$period] ??= ['net' => 0.0, 'count' => 0];
            $series[$period]['net'] += $net;
            ++$series[$period]['count'];
            if ($by === 'customer') {
                $key = (string) ($row['customerId'] ?: $row['email']);
                $top[$key] ??= ['key' => $key, 'label' => self::customerName($row), 'net' => 0.0, 'count' => 0];
                $top[$key]['net'] += $net;
                ++$top[$key]['count'];
            }
        }
        if ($by === 'product') {
            $top = $this->productTop($from, $to);
        }
        usort($top, static fn (array $a, array $b): int => $b['net'] <=> $a['net']);

        return [
            'currency' => $this->currency(),
            'total' => round($total, 2),
            'count' => \count($rows),
            'series' => array_map(static fn (string $period, array $v): array => ['period' => $period, 'net' => round($v['net'], 2), 'count' => $v['count']],
                array_keys($series), array_values($series)),
            'top' => array_map(static fn (array $t): array => ['key' => $t['key'], 'label' => $t['label'], 'net' => round($t['net'], 2), 'count' => $t['count']],
                \array_slice(array_values($top), 0, 10)),
        ];
    }

    /** Summe und Anzahl der Bestellungen in einem Zeitraum (für Kacheln). @return array{net: float, count: int} */
    public function revenueBetween(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $rows = $this->orderRows($from, $to);

        return ['net' => round(array_sum(array_map(static fn (array $r): float => (float) $r['net'], $rows)), 2), 'count' => \count($rows)];
    }

    /**
     * Letzte Bestellungen im Zeitraum (für „wer hat bestellt“).
     *
     * @return list<array<string, mixed>>
     */
    public function latestOrders(\DateTimeImmutable $from, \DateTimeImmutable $to, int $limit = 5): array
    {
        return \array_slice(array_reverse($this->orderRows($from, $to)), 0, $limit);
    }

    /** @return array<string, mixed> */
    public function flow(\DateTimeImmutable $from, \DateTimeImmutable $to, Context $context): array
    {
        // Bestellung → komplett versendet (Protokoll `order_fully_shipped` im Zeitraum)
        $orders = $this->connection->fetchAllAssociative(
            'SELECT o.`order_date_time` AS ordered, MIN(e.`created_at`) AS shipped
             FROM `ld_ordo_event` e JOIN `ld_ordo_order` oo ON oo.`id` = e.`ordo_order_id`
             JOIN `order` o ON o.`id` = oo.`order_id` AND o.`version_id` = :live
             WHERE e.`type` = :type AND e.`created_at` >= :from AND e.`created_at` < :to GROUP BY oo.`id`, o.`order_date_time`',
            ['type' => 'order_fully_shipped', 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)] + self::bounds($from, $to)
        );
        $durations = [];
        foreach ($orders as $row) {
            $durations[] = max(0, strtotime((string) $row['shipped'] . ' UTC') - strtotime((string) $row['ordered'] . ' UTC'));
        }

        // Liegezeit je Stand: alle Stand-Wechsel der Positionen, die im Zeitraum einen Stand verlassen haben
        $events = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(e.`position_id`)) AS positionId, JSON_UNQUOTE(JSON_EXTRACT(e.`payload`, \'$.stageId\')) AS stageId, e.`created_at` AS at
             FROM `ld_ordo_event` e
             WHERE e.`type` = :type AND e.`position_id` IN (
                 SELECT DISTINCT x.`position_id` FROM `ld_ordo_event` x WHERE x.`type` = :type AND x.`created_at` >= :from AND x.`created_at` < :to
             )
             ORDER BY e.`position_id`, e.`created_at`, e.`id`',
            ['type' => StageService::EVENT_TYPE] + self::bounds($from, $to)
        );
        $byPosition = [];
        foreach ($events as $event) {
            if (\is_string($event['stageId']) && $event['stageId'] !== '' && $event['stageId'] !== 'null') {
                $byPosition[(string) $event['positionId']][] = ['stageId' => strtolower($event['stageId']),
                    'at' => new \DateTimeImmutable((string) $event['at'], new \DateTimeZone('UTC'))];
            }
        }
        $perStage = [];
        foreach ($byPosition as $changes) {
            foreach (StatisticsRules::dwell($changes, $from, $to) as $dwell) {
                $perStage[$dwell['stageId']][] = $dwell['seconds'];
            }
        }

        $stages = $this->stages($context);
        $current = $this->currentStages();
        $now = time();
        $result = [];
        foreach ($stages as $stageId => $stage) {
            $values = $perStage[$stageId] ?? [];
            $now_ = $current[$stageId] ?? null;
            if ($values === [] && $now_ === null) {
                continue;
            }
            $result[] = ['key' => $stage['technicalName'], 'stageId' => $stageId, 'label' => $stage['label'], 'section' => $stage['area']]
                + StatisticsRules::summary($values)
                + ['currentCount' => (int) ($now_['count'] ?? 0),
                    'currentOldestSeconds' => $now_ !== null ? max(0, $now - strtotime((string) $now_['oldest'] . ' UTC')) : null,
                    'position' => $stage['position']];
        }
        usort($result, static fn (array $a, array $b): int => [$a['position'], $a['label']] <=> [$b['position'], $b['label']]);

        return ['orders' => StatisticsRules::summary($durations), 'stations' => $result];
    }

    /** @return array<string, mixed> */
    public function offPath(\DateTimeImmutable $from, \DateTimeImmutable $to, bool $openOnly): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(e.`position_id`)) AS positionId, LOWER(HEX(oo.`order_id`)) AS orderId, e.`message` AS reason, e.`created_at` AS at,
                    e.`user_name` AS userName, JSON_UNQUOTE(JSON_EXTRACT(e.`payload`, \'$.action\')) AS action, p.`off_path` AS open, li.`label`
             FROM `ld_ordo_event` e
             JOIN `ld_ordo_order` oo ON oo.`id` = e.`ordo_order_id`
             LEFT JOIN `ld_ordo_position` p ON p.`id` = e.`position_id`
             LEFT JOIN `order_line_item` li ON li.`id` = p.`order_line_item_id` AND li.`version_id` = :live
             WHERE e.`type` = :type AND e.`created_at` >= :from AND e.`created_at` < :to
             ORDER BY e.`created_at` DESC LIMIT 1000',
            ['type' => 'path_left', 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)] + self::bounds($from, $to)
        );
        if ($openOnly) {
            $rows = array_values(array_filter($rows, static fn (array $r): bool => (bool) $r['open']));
        }
        $numbers = $this->positionNumber?->forPositions(array_values(array_filter(array_column($rows, 'positionId')))) ?? [];
        $items = array_map(static fn (array $r): array => [
            'positionId' => $r['positionId'], 'orderId' => $r['orderId'],
            'orderNumber' => $numbers[$r['positionId']]['orderNumber'] ?? null, 'positionNumber' => $numbers[$r['positionId']]['positionNumber'] ?? null,
            'label' => $r['label'], 'action' => $r['action'], 'reason' => $r['reason'],
            'at' => (new \DateTimeImmutable((string) $r['at'], new \DateTimeZone('UTC')))->format(\DATE_ATOM),
            'userName' => $r['userName'], 'open' => (bool) $r['open'],
        ], $rows);

        return ['count' => \count($items), 'openCount' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM `ld_ordo_position` WHERE `off_path` = 1'),
            'items' => \array_slice($items, 0, 200)];
    }

    /** @return array<string, mixed> */
    public function complaints(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT `problem_type` AS problem, `resolution`, `state` FROM `ld_ordo_complaint` WHERE `created_at` >= :from AND `created_at` < :to',
            self::bounds($from, $to)
        );
        $orders = \count($this->orderRows($from, $to));
        $byReason = [];
        $byDecision = [];
        $open = 0;
        foreach ($rows as $row) {
            $byReason[(string) $row['problem']] = ($byReason[(string) $row['problem']] ?? 0) + 1;
            if ($row['resolution'] !== null && $row['resolution'] !== '') {
                $byDecision[(string) $row['resolution']] = ($byDecision[(string) $row['resolution']] ?? 0) + 1;
            }
            if ($row['state'] !== ComplaintRules::RESOLVED) {
                ++$open;
            }
        }
        arsort($byReason);
        arsort($byDecision);
        $list = static fn (array $values): array => array_map(static fn (string $key, int $count): array => ['key' => $key, 'count' => $count],
            array_keys($values), array_values($values));

        return [
            'count' => \count($rows),
            'open' => $open,
            'openTotal' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM `ld_ordo_complaint` WHERE `state` <> :resolved', ['resolved' => ComplaintRules::RESOLVED]),
            'orders' => $orders,
            'rate' => $orders > 0 ? round(\count($rows) * 100 / $orders, 2) : null,
            'byReason' => $list($byReason),
            'byDecision' => $list($byDecision),
        ];
    }

    /**
     * Bestellungen im Zeitraum (Live, ohne Storno), älteste zuerst.
     *
     * @return list<array<string, mixed>>
     */
    private function orderRows(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(o.`id`)) AS orderId, o.`order_number` AS orderNumber, o.`order_date_time` AS at,
                    o.`amount_net` / IF(o.`currency_factor` > 0, o.`currency_factor`, 1) AS net,
                    LOWER(HEX(oc.`customer_id`)) AS customerId, oc.`email`, oc.`company`, oc.`first_name` AS firstName, oc.`last_name` AS lastName
             FROM `order` o
             LEFT JOIN `order_customer` oc ON oc.`order_id` = o.`id` AND oc.`order_version_id` = o.`version_id`
             LEFT JOIN `state_machine_state` s ON s.`id` = o.`state_id`
             WHERE o.`version_id` = :live AND o.`order_date_time` >= :from AND o.`order_date_time` < :to
               AND (s.`technical_name` IS NULL OR s.`technical_name` <> :cancelled)
             ORDER BY o.`order_date_time`',
            ['live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION), 'cancelled' => 'cancelled'] + self::bounds($from, $to)
        );
    }

    /** @return list<array{key: string, label: string, net: float, count: int}> */
    private function productTop(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT COALESCE(LOWER(HEX(li.`product_id`)), li.`label`) AS `key`, MIN(li.`label`) AS label, li.`price`, o.`tax_status` AS taxStatus,
                    IF(o.`currency_factor` > 0, o.`currency_factor`, 1) AS factor
             FROM `order_line_item` li
             JOIN `order` o ON o.`id` = li.`order_id` AND o.`version_id` = li.`version_id`
             LEFT JOIN `state_machine_state` s ON s.`id` = o.`state_id`
             WHERE li.`version_id` = :live AND li.`parent_id` IS NULL AND li.`type` IN (:types)
               AND o.`order_date_time` >= :from AND o.`order_date_time` < :to AND (s.`technical_name` IS NULL OR s.`technical_name` <> :cancelled)
             GROUP BY li.`id`',
            ['live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION), 'cancelled' => 'cancelled', 'types' => ['product', 'custom']] + self::bounds($from, $to),
            ['types' => ArrayParameterType::STRING]
        );
        $top = [];
        foreach ($rows as $row) {
            $key = (string) $row['key'];
            $top[$key] ??= ['key' => $key, 'label' => (string) $row['label'], 'net' => 0.0, 'count' => 0];
            $top[$key]['net'] += CostingService::net($row['price'], (string) $row['taxStatus']) / (float) $row['factor'];
            ++$top[$key]['count'];
        }

        return array_values($top);
    }

    /** @return array<string, array{technicalName: string, label: string, area: ?string, position: int}> */
    private function stages(Context $context): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(s.`id`)) AS id, s.`technical_name` AS technicalName, s.`area`, s.`position`,
                    COALESCE(tu.`name`, ts.`name`, s.`technical_name`) AS label
             FROM `ld_ordo_stage` s
             LEFT JOIN `ld_ordo_stage_translation` tu ON tu.`ld_ordo_stage_id` = s.`id` AND tu.`language_id` = :lang
             LEFT JOIN `ld_ordo_stage_translation` ts ON ts.`ld_ordo_stage_id` = s.`id` AND ts.`language_id` = :system',
            ['lang' => Uuid::fromHexToBytes($context->getLanguageId()), 'system' => Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM)]
        );
        $result = [];
        foreach ($rows as $row) {
            $result[(string) $row['id']] = ['technicalName' => (string) $row['technicalName'], 'label' => (string) $row['label'],
                'area' => $row['area'] !== null ? (string) $row['area'] : null, 'position' => (int) $row['position']];
        }

        return $result;
    }

    /** Positionen, die gerade in einem Stand liegen (nicht versendet/storniert): Anzahl und ältester Beginn. */
    private function currentStages(): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(p.`stage_id`)) AS stageId, COUNT(*) AS `count`, MIN(p.`stage_set_at`) AS oldest
             FROM `ld_ordo_position` p JOIN `state_machine_state` s ON s.`id` = p.`state_id`
             WHERE p.`stage_id` IS NOT NULL AND s.`technical_name` NOT IN (:done) GROUP BY p.`stage_id`',
            ['done' => [PositionState::SHIPPED, PositionState::DELIVERED, PositionState::CANCELLED]], ['done' => ArrayParameterType::STRING]
        );

        return array_column($rows, null, 'stageId');
    }

    /** @return array{from: string, to: string} */
    private static function bounds(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        return ['from' => $from->format(Defaults::STORAGE_DATE_TIME_FORMAT), 'to' => $to->format(Defaults::STORAGE_DATE_TIME_FORMAT)];
    }

    /** @param array<string, mixed> $row */
    public static function customerName(array $row): string
    {
        $name = ContactRules::name($row['company'] ?? null, $row['firstName'] ?? null, $row['lastName'] ?? null);

        return $name !== '' ? $name : (string) ($row['email'] ?? '–');
    }

    private function currency(): string
    {
        $iso = $this->connection->fetchOne('SELECT `iso_code` FROM `currency` WHERE `id` = :id', ['id' => Uuid::fromHexToBytes(Defaults::CURRENCY)]);

        return \is_string($iso) && $iso !== '' ? $iso : 'EUR';
    }
}
