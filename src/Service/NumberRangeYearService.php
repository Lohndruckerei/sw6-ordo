<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * Bestellnummer mit Jahr JJnnnn (umg-nummernkreis a, Vertrag admin-api.md 1.9, 5.6). Der geplante Task
 * `ld_ordo.order_number_year` ruft run() stündlich: Ist die Einstellung an, hebt Ordo `start` jedes Nummernkreises „order“ mit
 * Muster `{n}` auf JJ0001 des laufenden Jahres, wenn das höher ist (nie senken), und legt ab JJ9900 einmal je Jahr die
 * Aufgabe „Nummernkreis fast voll“ an. Den Startwert im Testshop setzt die Umgebung, nicht Ordo. Wirft nie.
 */
class NumberRangeYearService
{
    public function __construct(
        private readonly Connection $connection,
        private readonly SystemConfigService $systemConfig,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** @return array{active: bool, raised: int, tasks: int} */
    public function run(?\DateTimeImmutable $now = null): array
    {
        $result = ['active' => false, 'raised' => 0, 'tasks' => 0];
        try {
            if (!NumberRangeYearRules::active($this->systemConfig->get(NumberRangeYearRules::CONFIG_ACTIVE))) {
                return $result;
            }
            $result['active'] = true;
            $now ??= new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
            $year = NumberRangeYearRules::year($now);
            foreach ($this->ranges() as $range) {
                if (!NumberRangeYearRules::applies($range['pattern'])) {
                    continue;
                }
                $to = NumberRangeYearRules::raise($range['start'], $year);
                if ($to !== null && $this->raiseStart($range, $to, $year, $now)) {
                    ++$result['raised'];
                }
                if (NumberRangeYearRules::almostFull($range['lastValue'], $year) && $this->raiseTask($range, $year)) {
                    ++$result['tasks'];
                }
            }
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Bestellnummer mit Jahr nicht geprüft', ['exception' => $e->getMessage()]);
        }

        return $result;
    }

    /**
     * `GET /order-number-year`.
     *
     * @return array{active: bool, year: int, target: int, ranges: list<array<string, mixed>>, history: list<array<string, mixed>>}
     */
    public function view(?\DateTimeImmutable $now = null): array
    {
        $year = NumberRangeYearRules::year($now ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
        $target = NumberRangeYearRules::target($year);
        $ranges = array_map(static fn (array $r): array => [
            'id' => $r['id'],
            'salesChannelIds' => $r['salesChannelIds'],
            'pattern' => $r['pattern'],
            'start' => $r['start'],
            'lastValue' => $r['lastValue'],
            'next' => NumberRangeYearRules::next($r['lastValue'], $r['start']),
            'raised' => NumberRangeYearRules::applies($r['pattern']) && $r['start'] >= $target,
        ], $this->ranges());
        $history = $this->systemConfig->get(NumberRangeYearRules::CONFIG_HISTORY);

        return [
            'active' => NumberRangeYearRules::active($this->systemConfig->get(NumberRangeYearRules::CONFIG_ACTIVE)),
            'year' => $year,
            'target' => $target,
            'ranges' => $ranges,
            'history' => \is_array($history) ? array_values($history) : [],
        ];
    }

    /** @return list<array{id: string, pattern: string, start: int, lastValue: ?int, salesChannelIds: list<string>}> */
    private function ranges(): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(nr.`id`)) AS id, nr.`pattern`, nr.`start`,
                    (SELECT MAX(s.`last_value`) FROM `number_range_state` s WHERE s.`number_range_id` = nr.`id`) AS lastValue,
                    (SELECT GROUP_CONCAT(LOWER(HEX(sc.`sales_channel_id`))) FROM `number_range_sales_channel` sc
                     WHERE sc.`number_range_id` = nr.`id` AND sc.`sales_channel_id` IS NOT NULL) AS salesChannelIds
             FROM `number_range` nr JOIN `number_range_type` t ON t.`id` = nr.`type_id`
             WHERE t.`technical_name` = :type
             ORDER BY nr.`global` DESC, nr.`created_at`',
            ['type' => NumberRangeYearRules::TYPE]
        );

        return array_map(static fn (array $r): array => [
            'id' => (string) $r['id'],
            'pattern' => (string) $r['pattern'],
            'start' => (int) $r['start'],
            'lastValue' => $r['lastValue'] !== null ? (int) $r['lastValue'] : null,
            'salesChannelIds' => $r['salesChannelIds'] !== null && $r['salesChannelIds'] !== '' ? explode(',', (string) $r['salesChannelIds']) : [],
        ], $rows);
    }

    /** @param array{id: string, start: int} $range */
    private function raiseStart(array $range, int $to, int $year, \DateTimeImmutable $now): bool
    {
        // nur anheben, auch wenn jemand gleichzeitig ändert
        $changed = $this->connection->executeStatement(
            'UPDATE `number_range` SET `start` = :to, `updated_at` = NOW(3) WHERE `id` = :id AND `start` < :to',
            ['to' => $to, 'id' => Uuid::fromHexToBytes($range['id'])]
        );
        if ($changed < 1) {
            return false;
        }
        $entry = ['at' => $now->format(\DATE_ATOM), 'year' => $year, 'numberRangeId' => $range['id'], 'from' => $range['start'], 'to' => $to];
        $this->logger->notice(\sprintf('Ordo: Nummernkreis „order“ auf %d angehoben (vorher Start %d), Bestellnummer mit Jahr %d', $to, $range['start'], $year), $entry);
        $this->systemConfig->set(NumberRangeYearRules::CONFIG_HISTORY,
            NumberRangeYearRules::history($this->systemConfig->get(NumberRangeYearRules::CONFIG_HISTORY), $entry));

        return true;
    }

    /** @param array{id: string, lastValue: ?int} $range */
    private function raiseTask(array $range, int $year): bool
    {
        $key = NumberRangeYearRules::dedupeKey($range['id'], $year);
        // einmal je Jahr: auch eine erledigte Aufgabe zählt
        if ($this->connection->fetchOne('SELECT 1 FROM `ld_ordo_task` WHERE `type` = :type AND `dedupe_key` = :key LIMIT 1',
            ['type' => TaskRules::NUMBER_RANGE_FULL, 'key' => $key]) !== false) {
            return false;
        }
        $this->connection->executeStatement(
            'INSERT IGNORE INTO `ld_ordo_task` (`id`, `type`, `area`, `ordo_order_id`, `position_id`, `source`, `status`, `dedupe_key`, `data`, `created_at`)
             VALUES (:id, :type, :area, NULL, NULL, :source, :status, :key, :data, NOW(3))',
            ['id' => Uuid::randomBytes(), 'type' => TaskRules::NUMBER_RANGE_FULL, 'area' => TaskRules::area(TaskRules::NUMBER_RANGE_FULL),
                'source' => 'ordo', 'status' => TaskRules::STATUS_OPEN, 'key' => $key,
                'data' => json_encode(['year' => $year, 'lastValue' => $range['lastValue'], 'numberRangeId' => $range['id']], \JSON_THROW_ON_ERROR)]
        );
        $this->logger->warning(\sprintf('Ordo: Nummernkreis „order“ fast voll (letzte Nummer %d, Jahr %d) – Aufgabe angelegt', (int) $range['lastValue'], $year));

        return true;
    }
}
