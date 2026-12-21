<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Migration\Migration1795004300MailTimezone as M;
use PHPUnit\Framework\TestCase;

/** G-3: Datumsangaben in Ordos Mailvorlagen in Berliner Zeit. */
class MailTimezoneTest extends TestCase
{
    protected function setUp(): void
    {
        if (!class_exists(\Shopware\Core\Framework\Migration\MigrationStep::class)) {
            static::markTestSkipped('braucht Shopware');
        }
    }

    public function testBerlin(): void
    {
        static::assertSame("bis {{ complaint.deadlineAt|date('d.m.Y', 'Europe/Berlin') }}", M::berlin("bis {{ complaint.deadlineAt|date('d.m.Y') }}"));
        static::assertSame('{{ offer.date | date("d/m/Y", \'Europe/Berlin\') }}', M::berlin('{{ offer.date | date("d/m/Y") }}'));
        $done = "{{ order.orderDateTime|format_datetime('medium', 'none', locale='de-DE', timezone='Europe/Berlin') }}";
        static::assertSame($done, M::berlin($done), 'schon mit Zeitzone');
        static::assertSame($done, M::berlin("{{ order.orderDateTime|format_datetime('medium', 'none', locale='de-DE') }}"));
        static::assertSame("{{ x|format_date(timezone='Europe/Berlin') }}", M::berlin('{{ x|format_date() }}'));
        static::assertSame("{{ x|date('d.m.Y', 'UTC') }}", M::berlin("{{ x|date('d.m.Y', 'UTC') }}"), 'eigene Zeitzone bleibt');
        static::assertSame(M::berlin(M::berlin("{{ a|date('d.m.Y') }}")), M::berlin("{{ a|date('d.m.Y') }}"), 'zweimal ausführbar');
    }
}
