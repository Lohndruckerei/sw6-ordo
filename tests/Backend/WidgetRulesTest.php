<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Core\Ordo\Insight\OrdoWidgetCatalog;
use Lohndruckerei\Ordo\Core\Ordo\Insight\WidgetRules;
use PHPUnit\Framework\TestCase;

/** Startseite aus Widgets (Vertrag 1.32, admin-api.md 5.20; KONZEPT-STATIONEN §11.11): Definitionen, Layout, Vorgabe, Countdown, Wetter. */
class WidgetRulesTest extends TestCase
{
    /** @return array<string, array<string, mixed>> */
    private static function ordo(): array
    {
        $result = [];
        foreach (OrdoWidgetCatalog::definitions(true) as $raw) {
            $definition = WidgetRules::definition($raw);
            self::assertTrue($definition !== null, 'Definition ' . $raw['key']);
            $result[$definition['key']] = $definition;
        }

        return $result;
    }

    public function testDefinitionNormalised(): void
    {
        $d = WidgetRules::definition(['key' => 'to_check', 'plugin' => 'Proba', 'label' => 'Zu prüfen', 'size' => 'x', 'sizes' => ['m', 'L', 'Z'],
            'settings' => ['period', ['key' => 'mine', 'default' => true], 'unknown', 'period'], 'standard' => true]);
        self::assertSame('proba.to_check', $d['key']);
        self::assertSame('artwork', $d['area']);       // Bereich aus dem Plugin
        self::assertSame(['M', 'L'], $d['sizes']);
        self::assertSame('M', $d['size']);
        self::assertSame(['artwork'], $d['standard']);
        self::assertSame(['period', 'mine'], array_column($d['settings'], 'type'));
        self::assertSame(['period', 'mine'], array_column($d['settings'], 'name'));
        self::assertSame(['value' => 'today', 'label' => 'ld-ordo.widgets.period.today'], $d['settings'][0]['options'][0]);
        self::assertSame('stationId', WidgetRules::definition(['key' => 'a', 'plugin' => 'p', 'label' => 'x', 'settings' => [['type' => 'station']]])['settings'][0]['name']);
        self::assertSame('today', $d['settings'][0]['default']);
        self::assertSame(true, $d['settings'][1]['default']);
        self::assertSame(false, $d['required']);
        self::assertSame(null, WidgetRules::definition(['key' => 'x', 'plugin' => 'p']));
        self::assertSame(null, WidgetRules::definition(['key' => 'a b', 'plugin' => 'p', 'label' => 'x']));
        self::assertSame('ordo.now', WidgetRules::definition(['key' => 'ordo.now', 'plugin' => 'ordo', 'label' => 'x'])['key']);
        self::assertSame(true, WidgetRules::definition(['key' => 'now', 'plugin' => 'ordo', 'label' => 'x'])['required']);
    }

    public function testTileWithoutDefinitionBecomesWidget(): void
    {
        $base = ['key' => 'late', 'plugin' => 'vectura', 'label' => 'Abholung wartet', 'hint' => 'seit gestern', 'rows' => [], 'series' => [], 'to' => null,
            'privilege' => null, 'order' => 7];
        self::assertSame('S', WidgetRules::fromTile($base)['size']);
        self::assertSame('M', WidgetRules::fromTile(['rows' => [['label' => 'a']]] + $base)['size']);
        self::assertSame('L', WidgetRules::fromTile(['series' => [['label' => 'a', 'value' => 1]]] + $base)['size']);
        self::assertSame('logistics', WidgetRules::fromTile($base)['area']);
        self::assertSame('vectura.late', WidgetRules::tileKey($base));
        self::assertSame('seit gestern', WidgetRules::fromTile($base)['description']);
    }

    public function testOrdoCatalogComplete(): void
    {
        $ordo = self::ordo();
        // ★ je Bereich, soweit die Daten bei Ordo liegen (§11.11)
        foreach (['ordo.now', 'ordo.follow_ups_today', 'ordo.orders_today', 'ordo.inquiries_open', 'ordo.complaints_open', 'ordo.ready_to_ship',
            'ordo.handover_open', 'ordo.proofs_unconfirmed', 'ordo.revenue_month', 'ordo.overdue'] as $key) {
            self::assertTrue(isset($ordo[$key]) && $ordo[$key]['standard'] !== [], $key . ' ist ★');
        }
        foreach (['clock', 'countdown', 'holidays', 'note', 'weather'] as $kind) {
            self::assertContains($kind, array_column($ordo, 'kind'));
        }
        self::assertSame(['chef'], $ordo['ordo.overdue']['standard']);
        self::assertSame(['service', 'chef'], $ordo['ordo.complaints_open']['standard']);
        // Jedes Kachel-Widget führt irgendwohin: Station oder feste Route (Ausnahme: Warenkörbe, „Jetzt zu tun“ mit Zeilen)
        foreach ($ordo as $key => $definition) {
            if ($definition['kind'] !== 'tile' || \in_array($key, ['ordo.now', 'ordo.carts_today', 'ordo.handover_open', 'ordo.proofs_unconfirmed'], true)) {
                continue;
            }
            self::assertTrue($definition['to'] !== null || OrdoWidgetCatalog::stationType($key) !== null, $key . ' hat ein Ziel');
        }
        self::assertSame('ordo.tasks', OrdoWidgetCatalog::stationType('ordo.follow_ups_today'));
        self::assertSame('Jetzt zu tun', $ordo['ordo.now']['label']);
        self::assertSame('To do now', WidgetRules::definition(OrdoWidgetCatalog::definitions(false)[0])['label']);
    }

    public function testLayoutKeepsNowOnTopAndDropsUnknown(): void
    {
        $ordo = self::ordo();
        $layout = WidgetRules::layout([
            ['key' => 'ordo.clock', 'size' => 'M'],
            ['key' => 'ordo.now', 'size' => 'L'],
            ['key' => 'gone.widget'],
            ['key' => 'ordo.clock'],                                   // doppelt
            ['key' => 'ordo.orders_today', 'size' => 'L', 'settings' => ['period' => 'week', 'foo' => 1]],
            ['key' => 'ordo.station', 'settings' => ['stationId' => 'AA']],
            ['key' => 'ordo.station', 'settings' => ['stationId' => 'bb']],
            ['key' => 'ordo.station', 'settings' => ['stationId' => 'aa']], // gleiche Station
            ['key' => 'ordo.note', 'settings' => ['text' => str_repeat('x', 3000)]],
        ], $ordo, ['aa']);
        // A5 (1.39): „Meine Aufgaben“ steht wie „Jetzt zu tun“ immer oben
        self::assertSame(['ordo.now', 'ordo.my_day', 'ordo.clock', 'ordo.orders_today', 'ordo.station', 'ordo.note'], array_column($layout, 'key'));
        self::assertSame('L', $layout[0]['size']);
        self::assertSame('L', $layout[1]['size']);                   // „Meine Aufgaben“ Vorgabe L
        self::assertSame('M', $layout[2]['size']);
        self::assertSame('S', $layout[3]['size']);                   // L nicht erlaubt
        self::assertSame(['period' => 'week'], $layout[3]['settings']);
        self::assertSame(['stationId' => 'aa'], $layout[4]['settings']);
        self::assertSame(2000, mb_strlen($layout[5]['settings']['text']));
        // ohne „Jetzt zu tun“ im Layout kommt es trotzdem nach vorn
        self::assertSame('ordo.now', WidgetRules::layout([['key' => 'ordo.clock']], $ordo, [])[0]['key']);
        self::assertSame('ordo.now', WidgetRules::layout('kaputt', $ordo, [])[0]['key']);
        self::assertSame(true, \count(WidgetRules::layout(array_fill(0, 100, ['key' => 'ordo.station', 'settings' => ['stationId' => 'aa']]), $ordo, ['aa'])) === 3);
    }

    public function testArrangementAndMovableMyTasks(): void
    {
        $ordo = self::ordo();
        // Anordnung: nur „free“ gilt, alles andere (fehlt, alt, kaputt) ist „grouped“
        self::assertSame('free', WidgetRules::arrangement('free'));
        self::assertSame('grouped', WidgetRules::arrangement(null));
        self::assertSame('grouped', WidgetRules::arrangement('FREE'));
        self::assertSame('grouped', WidgetRules::arrangement(['free']));
        // „Meine Aufgaben“ bleibt Pflicht, ist aber verschiebbar; „Jetzt zu tun“ bleibt fest
        self::assertSame(true, $ordo['ordo.my_day']['required']);
        self::assertSame(true, $ordo['ordo.my_day']['movable']);
        self::assertSame(false, $ordo['ordo.now']['movable']);
        self::assertSame(false, $ordo['ordo.clock']['movable']);

        // verschoben: „Meine Aufgaben“ behält seinen Platz (beide Anordnungen), „Jetzt zu tun“ kommt trotzdem nach vorn
        $moved = [['key' => 'ordo.clock'], ['key' => 'ordo.now'], ['key' => 'ordo.note'], ['key' => 'ordo.my_day', 'size' => 'M'], ['key' => 'ordo.weather']];
        self::assertSame(['ordo.now', 'ordo.clock', 'ordo.note', 'ordo.my_day', 'ordo.weather'], array_column(WidgetRules::layout($moved, $ordo, [], 'free'), 'key'));
        self::assertSame(['ordo.now', 'ordo.clock', 'ordo.note', 'ordo.my_day', 'ordo.weather'], array_column(WidgetRules::layout($moved, $ordo, []), 'key'));
        self::assertSame('M', WidgetRules::layout($moved, $ordo, [], 'free')[3]['size']);

        // fehlt es (neu dazugekommen, z. B. über eine neue Rolle): gruppiert oben, frei am Ende
        $old = [['key' => 'ordo.clock'], ['key' => 'ordo.note']];
        self::assertSame(['ordo.now', 'ordo.my_day', 'ordo.clock', 'ordo.note'], array_column(WidgetRules::layout($old, $ordo, []), 'key'));
        self::assertSame(['ordo.now', 'ordo.clock', 'ordo.note', 'ordo.my_day'], array_column(WidgetRules::layout($old, $ordo, [], 'free'), 'key'));
        self::assertSame(['ordo.now', 'ordo.my_day', 'ordo.clock', 'ordo.note'], array_column(WidgetRules::layout($old, $ordo, [], 'kaputt'), 'key'));

        // beim Abschneiden auf MAX_WIDGETS geht „Meine Aufgaben“ nicht verloren
        $stations = array_map(static fn (int $i): string => 's' . $i, range(1, 60));
        $many = array_map(static fn (string $id): array => ['key' => 'ordo.station', 'settings' => ['stationId' => $id]], $stations);
        $free = WidgetRules::layout($many, $ordo, $stations, 'free');
        self::assertSame(WidgetRules::MAX_WIDGETS, \count($free));
        self::assertSame('ordo.my_day', $free[WidgetRules::MAX_WIDGETS - 1]['key']);
        self::assertSame('ordo.now', $free[0]['key']);
        $grouped = WidgetRules::layout($many, $ordo, $stations);
        self::assertSame(['ordo.now', 'ordo.my_day'], array_column(\array_slice($grouped, 0, 2), 'key'));
        self::assertSame(WidgetRules::MAX_WIDGETS, \count($grouped));
    }

    public function testDefaultLayoutByArea(): void
    {
        $ordo = self::ordo();
        $service = array_column(WidgetRules::defaultLayout($ordo, ['service']), 'key');
        self::assertSame(['ordo.now', 'ordo.my_day', 'ordo.follow_ups_today', 'ordo.orders_today', 'ordo.inquiries_open', 'ordo.complaints_open'], $service);
        $chef = array_column(WidgetRules::defaultLayout($ordo, ['chef']), 'key');
        self::assertSame(['ordo.now', 'ordo.my_day', 'ordo.follow_ups_today', 'ordo.overdue', 'ordo.weather', 'ordo.complaints_open', 'ordo.revenue_month', 'ordo.contradictions', 'ordo.stale'], $chef);
        $accounting = array_column(WidgetRules::defaultLayout($ordo, ['accounting']), 'key');
        self::assertSame(['ordo.now', 'ordo.my_day', 'ordo.follow_ups_today', 'ordo.handover_open', 'ordo.proofs_unconfirmed'], $accounting);
        self::assertSame(['ordo.now', 'ordo.my_day', 'ordo.follow_ups_today'], array_column(WidgetRules::defaultLayout($ordo, []), 'key'));
    }

    public function testSettings(): void
    {
        self::assertSame(['period' => 'month'], WidgetRules::settings(null, self::ordo()['ordo.revenue_month'], []));
        self::assertSame(['month', 'week', 'today'], array_column(self::ordo()['ordo.revenue_month']['settings'][0]['options'], 'value'));
        $definition = self::ordo()['ordo.follow_ups_today'];
        self::assertSame(['period' => 'today', 'mine' => true], WidgetRules::settings(null, $definition, []));
        self::assertSame(['period' => 'week', 'mine' => false], WidgetRules::settings(['period' => 'week', 'mine' => 0], $definition, []));
        self::assertSame(['period' => 'today', 'mine' => true], WidgetRules::settings(['period' => 'year'], $definition, []));
        self::assertSame(['stationId' => null], WidgetRules::settings(['stationId' => 'fremd'], self::ordo()['ordo.station'], ['aa']));
    }

    public function testPeriod(): void
    {
        $now = new \DateTimeImmutable('2026-12-16 10:30', new \DateTimeZone('Europe/Berlin')); // Mittwoch
        self::assertSame(['2026-12-16', '2026-12-17'], array_map(static fn ($d) => $d->format('Y-m-d'), WidgetRules::period('today', $now)));
        self::assertSame(['2026-12-17', '2026-12-18'], array_map(static fn ($d) => $d->format('Y-m-d'), WidgetRules::period('tomorrow', $now)));
        self::assertSame(['2026-12-14', '2026-12-21'], array_map(static fn ($d) => $d->format('Y-m-d'), WidgetRules::period('week', $now)));
        self::assertSame(['2026-12-01', '2027-01-01'], array_map(static fn ($d) => $d->format('Y-m-d'), WidgetRules::period('month', $now)));
    }

    public function testCountdown(): void
    {
        $zone = new \DateTimeZone('Europe/Berlin');
        $workday = static fn (string $day): bool => (int) (new \DateTimeImmutable($day))->format('N') <= 5 && $day !== '2026-12-25';
        // Mittwoch 10:30 → Feierabend heute 17:00, Wochenende Freitag 17:00
        $c = WidgetRules::countdown(new \DateTimeImmutable('2026-12-16 10:30', $zone), '17:00', $workday);
        self::assertSame('2026-12-16T17:00:00+01:00', $c['end']);
        self::assertSame('2026-12-18T17:00:00+01:00', $c['weekend']);
        self::assertSame(true, $c['workday']);
        // Donnerstag 24.12. nach Feierabend → nächster Arbeitstag Montag 28.12. (25.12. frei), Wochenende ab Donnerstag-Feierabend gilt schon
        $c = WidgetRules::countdown(new \DateTimeImmutable('2026-12-24 18:00', $zone), '16:30', $workday);
        self::assertSame('2026-12-28T16:30:00+01:00', $c['end']);
        // Samstag
        $c = WidgetRules::countdown(new \DateTimeImmutable('2026-12-19 09:00', $zone), 'kaputt', $workday);
        self::assertSame(false, $c['workday']);
        self::assertSame('2026-12-21T17:00:00+01:00', $c['end']);
        self::assertSame(null, WidgetRules::countdown(new \DateTimeImmutable('2026-12-19 09:00', $zone), '17:00', static fn () => false)['end']);
    }

    public function testWeather(): void
    {
        $json = ['current' => ['temperature_2m' => 3.24, 'weather_code' => 61, 'wind_speed_10m' => 12.6],
            'daily' => ['time' => ['2026-12-16', '2026-12-17'], 'weather_code' => [3, 71], 'temperature_2m_max' => [5.4, 1.2],
                'temperature_2m_min' => [-1.1, -3.6], 'precipitation_probability_max' => [40, 80]]];
        $w = WidgetRules::weather($json, true);
        self::assertSame(3.2, $w['temperature']);
        self::assertSame('leichter Regen', $w['label']);
        self::assertSame('regular-cloud', $w['icon']);
        self::assertSame(2, \count($w['days']));
        self::assertSame('Schneefall', $w['days'][1]['label'] === 'leichter Schneefall' ? 'Schneefall' : $w['days'][1]['label']);
        self::assertSame(80, $w['days'][1]['rain']);
        self::assertSame(null, WidgetRules::weather(['error' => true], true));
        self::assertSame(null, WidgetRules::weather(null, true));
        self::assertSame('clear', WidgetRules::weatherLabel(0, false));
    }

    public function testCoordinates(): void
    {
        self::assertSame([48.78, 9.18], WidgetRules::coordinates('48,7758', '9.1829'));
        self::assertSame(null, WidgetRules::coordinates('', '9'));
        self::assertSame(null, WidgetRules::coordinates('95', '9'));
        self::assertSame(null, WidgetRules::coordinates('0', '0'));
    }
}
