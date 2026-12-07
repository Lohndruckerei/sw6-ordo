<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Service\NumberRangeYearRules as R;
use Lohndruckerei\Ordo\Service\TaskRules;
use PHPUnit\Framework\TestCase;

/**
 * umg-nummernkreis a (Vertrag 1.9, 5.6): Bestellnummer mit Jahr JJnnnn. Datenbank, Shopware-Vergabe (IncrementSqlStorage) und
 * Aufgabe prüft der MySQL-Test (Wegwerf-Container).
 */
class NumberRangeYearTest extends TestCase
{
    public function testTarget(): void
    {
        static::assertSame(260001, R::target(2026));
        static::assertSame(270001, R::target(2027));
        static::assertSame(90001, R::target(2109), 'zweistellig: 09 → 090001');
        static::assertSame(2027, R::year(new \DateTimeImmutable('2026-12-31 23:30:00', new \DateTimeZone('UTC'))), 'Jahreswechsel nach deutscher Zeit');
        static::assertSame(2026, R::year(new \DateTimeImmutable('2026-12-31 22:30:00', new \DateTimeZone('UTC'))));
    }

    public function testRaise(): void
    {
        static::assertSame(270001, R::raise(10000, 2027));
        static::assertSame(270001, R::raise(260001, 2027));
        static::assertSame(null, R::raise(270001, 2027), 'schon da');
        static::assertSame(null, R::raise(300000, 2027), 'nie senken');
        static::assertTrue(R::applies('{n}') && R::applies(' {n} '));
        static::assertTrue(!R::applies('AB-{n}') && !R::applies('{n}-{date_Y}') && !R::applies(null));
        static::assertTrue(R::active(true) && R::active('1') && !R::active(null) && !R::active(false) && !R::active('0'));
    }

    public function testNext(): void
    {
        static::assertSame(261743, R::next(261742, 260001), 'läuft normal weiter');
        static::assertSame(270001, R::next(261742, 270001), 'neues Jahr: Start');
        static::assertSame(270001, R::next(null, 270001));
    }

    public function testAlmostFull(): void
    {
        static::assertTrue(R::almostFull(269900, 2026));
        static::assertTrue(R::almostFull(269999, 2026));
        static::assertTrue(!R::almostFull(269899, 2026));
        static::assertTrue(!R::almostFull(null, 2026));
        static::assertTrue(!R::almostFull(270005, 2026), 'schon übergelaufen: anderes Jahr');
        static::assertTrue(!R::almostFull(10369, 2026), 'Altbestand ohne Jahr');
        static::assertSame('number_range:abc:2026', R::dedupeKey('ABC', 2026));
    }

    public function testHistory(): void
    {
        $history = null;
        for ($i = 1; $i <= 25; ++$i) {
            $history = R::history($history, ['to' => $i]);
        }
        static::assertSame(20, \count($history));
        static::assertSame(['to' => 25], $history[0], 'neueste zuerst');
        static::assertSame([['to' => 1]], R::history('kaputt', ['to' => 1]));
    }

    public function testTaskAndConfig(): void
    {
        static::assertSame('chef', TaskRules::area(TaskRules::NUMBER_RANGE_FULL));
        $root = \dirname(__DIR__, 2);
        $config = (string) file_get_contents($root . '/src/Resources/config/config.xml');
        static::assertTrue(str_contains($config, '<name>orderNumberYear</name>') && str_contains($config, 'Beispiel: letzte Bestellung 2026 ist 261742'));
        foreach (['de-DE', 'en-GB'] as $locale) {
            $admin = json_decode((string) file_get_contents($root . "/src/Resources/app/administration/src/snippet/$locale.json"), true);
            static::assertTrue(\is_string($admin['ld-ordo']['tasks']['types'][TaskRules::NUMBER_RANGE_FULL] ?? null), $locale . ' Aufgabentyp');
        }
        $services = (string) file_get_contents($root . '/src/Resources/config/services.xml');
        static::assertTrue(str_contains($services, 'OrderNumberYearTask"') && str_contains($services, 'shopware.scheduled.task'));
    }
}
