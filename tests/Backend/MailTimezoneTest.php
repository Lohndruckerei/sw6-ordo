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

    /** Umgebung 21.12.: Rücksendeschein nennt den Anzeigenamen des Paketdiensts, sonst „beim Paketdienst“. */
    public function testReturnCarrierName(): void
    {
        $new = \Lohndruckerei\Ordo\Migration\Migration1795004400ReturnCarrierName::carrierName('geben Sie es{% if return.carrier %} bei {{ return.carrier }}{% endif %} ab.');
        static::assertSame('geben Sie es {% if return.carrierName %}bei {{ return.carrierName }}{% else %}beim Paketdienst{% endif %} ab.', $new);
        static::assertSame($new, \Lohndruckerei\Ordo\Migration\Migration1795004400ReturnCarrierName::carrierName($new), 'zweimal ausführbar');
        static::assertSame('hand it in {% if return.carrierName %}at {{ return.carrierName }}{% else %}at the parcel service{% endif %}.',
            \Lohndruckerei\Ordo\Migration\Migration1795004400ReturnCarrierName::carrierName('hand it in{% if return.carrier %} at {{ return.carrier }}{% endif %}.'));
        static::assertSame('von Hand', \Lohndruckerei\Ordo\Migration\Migration1795004400ReturnCarrierName::carrierName('von Hand'));
    }
}
