<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Core\Ordo\Insight\StatisticsRules;
use PHPUnit\Framework\TestCase;

/** Stationen Stufe 5 (Vertrag 1.25, admin-api.md 5.16.4/5.16.5): Zeiträume, Perioden, Liegezeiten, Rollengruppen, Kacheln. */
class StatisticsRulesTest extends TestCase
{
    private static function zone(): \DateTimeZone
    {
        return new \DateTimeZone('Europe/Berlin');
    }

    public function testRange(): void
    {
        $now = new \DateTimeImmutable('2026-12-13 10:00:00', self::zone());
        [$start, $end] = StatisticsRules::range(null, null, self::zone(), $now);
        self::assertSame('2026-11-13T23:00:00+00:00', $start->format(\DATE_ATOM));
        self::assertSame('2026-12-13T23:00:00+00:00', $end->format(\DATE_ATOM));
        [$start, $end] = StatisticsRules::range('2026-07-01', '2026-07-01', self::zone());
        self::assertSame('2026-06-30T22:00:00+00:00', $start->format(\DATE_ATOM));
        self::assertSame('2026-07-01T22:00:00+00:00', $end->format(\DATE_ATOM));
        foreach ([['2026-12-02', '2026-12-01'], ['2025-01-01', '2026-12-31'], ['2026-13-01', null]] as [$from, $to]) {
            $failed = false;
            try {
                StatisticsRules::range($from, $to, self::zone(), $now);
            } catch (\DomainException) {
                $failed = true;
            }
            self::assertTrue($failed, $from . '…' . $to);
        }
    }

    public function testPeriods(): void
    {
        $utc = new \DateTimeZone('UTC');
        // 23:30 UTC am 31.12. ist in Berlin schon das neue Jahr.
        self::assertSame('2027-01-01', StatisticsRules::period(new \DateTimeImmutable('2026-12-31 23:30:00', $utc), 'day', self::zone()));
        self::assertSame('2027', StatisticsRules::period(new \DateTimeImmutable('2026-12-31 23:30:00', $utc), 'year', self::zone()));
        [$start, $end] = StatisticsRules::range('2026-11-15', '2027-01-10', self::zone());
        self::assertSame(['2026-11', '2026-12', '2027-01'], StatisticsRules::periods($start, $end, 'month', self::zone()));
        self::assertSame(57, \count(StatisticsRules::periods($start, $end, 'day', self::zone())));
    }

    public function testDwellAndSummary(): void
    {
        $at = static fn (string $time): \DateTimeImmutable => new \DateTimeImmutable($time);
        $changes = [
            ['stageId' => 'a', 'at' => $at('2026-12-01 08:00')],
            ['stageId' => 'b', 'at' => $at('2026-12-01 10:00')],
            ['stageId' => 'c', 'at' => $at('2026-12-05 10:00')],
        ];
        self::assertSame([['stageId' => 'a', 'seconds' => 7200], ['stageId' => 'b', 'seconds' => 345600]], StatisticsRules::dwell($changes, $at('2026-12-01'), $at('2026-12-10')));
        // Nur Stände, die im Zeitraum verlassen wurden.
        self::assertSame([['stageId' => 'b', 'seconds' => 345600]], StatisticsRules::dwell($changes, $at('2026-12-02'), $at('2026-12-10')));
        self::assertSame(['count' => 0, 'medianSeconds' => null, 'avgSeconds' => null, 'p90Seconds' => null], StatisticsRules::summary([]));
        self::assertSame(['count' => 4, 'medianSeconds' => 25, 'avgSeconds' => 40, 'p90Seconds' => 79], StatisticsRules::summary([100, 10, 20, 30]));
        self::assertSame(['value' => 5.0, 'label' => 'Vortag', 'trend' => 'up'], StatisticsRules::compare(7, 5, 'Vortag'));
        self::assertSame('flat', StatisticsRules::compare(5, 5.001, 'x')['trend']);
    }

    public function testRoleGroups(): void
    {
        self::assertSame(['chef'], StatisticsRules::roleGroups([], true));
        self::assertSame([], StatisticsRules::roleGroups([], false));
        // Welle 1 O11: Wareneingang = Logistik, nicht Kundenservice
        self::assertSame(['artwork', 'logistics', 'accounting'], StatisticsRules::roleGroups([
            ['typeKey' => 'ordo.goods_in'],
            ['typeKey' => 'proba.check', 'plugin' => 'proba'],
            ['typeKey' => 'ordo.payment_proof'],
        ], false));
        self::assertSame(['logistics'], StatisticsRules::roleGroups([['typeKey' => 'ordo.partial_delivery']], false));
        self::assertSame(['service'], StatisticsRules::roleGroups([['typeKey' => 'ordo.stock_check'], ['typeKey' => 'ordo.order_supplier']], false));
        self::assertSame(['chef', 'production'], StatisticsRules::roleGroups([
            ['typeKey' => 'list:ld.ordo.workspace/production'], ['typeKey' => 'ordo.statistics'],
        ], false));
    }

    public function testTile(): void
    {
        self::assertSame(null, StatisticsRules::tile(['key' => 'x', 'label' => 'X']));
        self::assertSame(null, StatisticsRules::tile(['key' => '', 'label' => 'X', 'value' => 1]));
        self::assertSame(null, StatisticsRules::tile(['key' => 'x', 'label' => 'X', 'value' => ['a']]));
        $tile = StatisticsRules::tile([
            'key' => 'umsatz', 'label' => 'Umsatz', 'value' => 12.5, 'format' => 'currency', 'state' => 'komisch',
            'rows' => array_fill(0, 7, ['label' => 'Zeile', 'value' => 1]), 'series' => [['label' => 'a', 'value' => '3'], ['label' => 'b']],
        ]);
        self::assertSame('EUR', $tile['currency']);
        self::assertSame('ok', $tile['state']);
        self::assertSame(5, \count($tile['rows']));
        self::assertSame([['label' => 'a', 'value' => 3.0]], $tile['series']);
        self::assertSame(100, $tile['order']);
    }
}
