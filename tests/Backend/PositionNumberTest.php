<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Migration\Migration1795001400PaymentReminder as M14;
use Lohndruckerei\Ordo\Migration\Migration1795002000Numbers as M20;
use Lohndruckerei\Ordo\Service\PositionNumber;
use PHPUnit\Framework\TestCase;

/**
 * F27 a (Vertrag 1.9, 5.6): „Best.-Nr. - Pos.“, Suchbegriffe und Positionsliste in den Zahlungsmails. Datenbank, Suche und
 * Migration prüft der MySQL-Test (Wegwerf-Container).
 */
class PositionNumberTest extends TestCase
{
    public function testFormat(): void
    {
        static::assertSame('269453 - 1', PositionNumber::format('269453', 1));
        static::assertSame('269453', PositionNumber::format('269453', null), 'ohne Pos. nur die Bestellnummer');
        static::assertSame(null, PositionNumber::format(null, 1));
        static::assertSame(null, PositionNumber::format('  ', 1));
        static::assertSame(3, PositionNumber::index('3'));
        static::assertSame(null, PositionNumber::index(0));
        static::assertSame(null, PositionNumber::index(null));
        static::assertSame(null, PositionNumber::index(-1));
    }

    public function testPrefix(): void
    {
        static::assertSame('269453 - 1: Versand gemeldet', PositionNumber::prefix('269453 - 1', 'Versand gemeldet'));
        static::assertSame('269453 - 1: Versand gemeldet', PositionNumber::prefix('269453 - 1', '269453 - 1: Versand gemeldet'), 'nicht doppelt');
        static::assertSame('Versand gemeldet', PositionNumber::prefix(null, 'Versand gemeldet'));
        static::assertSame(null, PositionNumber::prefix('269453 - 1', null));
    }

    public function testParse(): void
    {
        foreach (['269453 - 1', '269453-1', '269453 -1', '269453- 1', ' 269453 - 1 ', '269453 – 1', '269453–1'] as $term) {
            static::assertSame([[trim($term), null], ['269453', 1]], PositionNumber::parse($term), $term);
        }
        static::assertSame([['269453', null]], PositionNumber::parse('269453'));
        static::assertSame([['AB-2026-17', null], ['AB-2026', 17]], PositionNumber::parse('AB-2026-17'), 'erst ganze Nummer');
        static::assertSame([], PositionNumber::parse('  '));
    }

    public function testMailTemplates(): void
    {
        if (!class_exists(\Shopware\Core\Framework\Migration\MigrationStep::class)) {
            static::markTestSkipped('braucht Shopware (MigrationStep)');
        }
        foreach ([M14::reminderTexts(), M14::infoTexts()] as $texts) {
            foreach (['de', 'en'] as $lang) {
                $new = M20::withPositions($texts[$lang], $lang);
                static::assertSame(1, substr_count($new['html'], 'reminder.positions|length'), $lang . ' HTML');
                static::assertSame(1, substr_count($new['plain'], 'reminder.positions|length'), $lang . ' Text');
                static::assertTrue(strpos($new['html'], '</table>') < strpos($new['html'], 'reminder.positions'), $lang . ' HTML nach der Tabelle');
                static::assertTrue(strpos($new['plain'], 'translated.description }}') < strpos($new['plain'], 'reminder.positions'), $lang . ' Text nach dem Zahlungsblock');
                static::assertSame(substr_count($texts[$lang]['plain'], '{% if'), substr_count($new['plain'], '{% if') - 1, $lang . ' if-Blöcke');
                static::assertSame(substr_count($new['plain'], '{% if'), substr_count($new['plain'], '{% endif'), $lang . ' Text: if/endif');
                static::assertSame(substr_count($new['html'], '{% if'), substr_count($new['html'], '{% endif'), $lang . ' HTML: if/endif');
            }
        }
    }
}
