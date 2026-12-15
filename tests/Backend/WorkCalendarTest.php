<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Core\Ordo\Calendar\CalendarRules;
use Lohndruckerei\Ordo\Core\Ordo\Calendar\CalendarStore;
use Lohndruckerei\Ordo\Core\Ordo\Calendar\WorkCalendar;
use Lohndruckerei\Ordo\Core\Ordo\Service6\InquiryRules;
use Lohndruckerei\Ordo\Service\ComplaintRules;
use PHPUnit\Framework\TestCase;

/** Zentraler Arbeitstage-Kalender (Vertrag 1.29, admin-api.md 5.19): Tagesarten, Feiertage, Einträge, Lesedienst. */
class WorkCalendarTest extends TestCase
{
    /**
     * @param list<array<string, mixed>> $entries
     * @param array<string, list<int>>|null $weekend
     */
    private static function calendar(string $region = 'BY', array $entries = [], ?array $weekend = null): WorkCalendar
    {
        $store = new class($region, $entries, $weekend) extends CalendarStore {
            /** @param list<array<string, mixed>> $list */
            public function __construct(private string $r, private array $list, private ?array $w)
            {
            }

            public function region(): string
            {
                return $this->r;
            }

            public function weekend(): array
            {
                return CalendarRules::weekend($this->w);
            }

            public function entries(): array
            {
                return $this->list;
            }
        };

        return new WorkCalendar($store);
    }

    /** @param list<string> $kinds */
    private static function entry(string $name, string $from, ?string $to, array $kinds, bool $yearly = false, ?string $carrier = null): array
    {
        return ['id' => md5($name . $from), 'name' => $name, 'from' => $from, 'to' => $to ?? $from, 'yearly' => $yearly, 'kinds' => $kinds, 'carrier' => $carrier];
    }

    public function testWeekendAndHolidays(): void
    {
        $calendar = self::calendar();
        self::assertSame('1.0', $calendar->version());
        self::assertTrue($calendar->isDay('2026-12-15'));                         // Dienstag
        self::assertSame(false, $calendar->isDay('2026-12-19'));                  // Samstag
        self::assertSame(false, $calendar->isDay('2026-12-25', 'delivery'));      // 1. Weihnachtstag, alle Arten
        self::assertSame(false, $calendar->isDay('2026-01-06', 'orders'));        // Heilige Drei Könige in Bayern
        self::assertTrue(self::calendar('NW')->isDay('2026-01-06'));              // nicht in NRW
        self::assertSame(false, self::calendar('NW')->isDay('2026-11-01', 'production')); // Sonntag ohnehin
        self::assertSame(false, $calendar->isDay('2026-06-04', 'production'));    // Fronleichnam BY
    }

    public function testEntriesBlockTheirTypes(): void
    {
        $calendar = self::calendar('DE', [
            self::entry('Heiligabend', '2026-12-24', null, ['no_production', 'no_shipping', 'no_orders'], true),
            self::entry('Betriebsurlaub', '2026-08-03', '2026-08-14', ['closed']),
            self::entry('DHL Inventur', '2026-12-22', null, ['no_delivery'], false, 'dhl'),
        ]);
        self::assertTrue($calendar->isDay('2026-12-24', 'work'));
        self::assertTrue($calendar->isDay('2026-12-24', 'delivery'));
        self::assertSame(false, $calendar->isDay('2026-12-24', 'production'));
        self::assertSame(false, $calendar->isDay('2027-12-24', 'orders'));       // jährlich
        self::assertSame(false, $calendar->isDay('2026-08-10', 'work'));         // Zeitraum, closed sperrt alles
        self::assertSame(false, $calendar->isDay('2026-08-10', 'delivery'));
        self::assertTrue($calendar->isDay('2026-08-17', 'work'));
        self::assertTrue($calendar->isDay('2026-12-22', 'delivery'));            // ohne Dienstleister gilt der DHL-Eintrag nicht
        self::assertSame(false, $calendar->isDay('2026-12-22', 'delivery', 'DHL'));
        self::assertTrue($calendar->isDay('2026-12-22', 'delivery', 'gls'));
    }

    public function testYearlyAcrossNewYear(): void
    {
        $calendar = self::calendar('DE', [self::entry('Weihnachtspause', '2026-12-28', '2027-01-04', ['no_production'], true)]);
        self::assertSame(false, $calendar->isDay('2030-12-30', 'production'));
        self::assertSame(false, $calendar->isDay('2031-01-02', 'production'));
        self::assertTrue($calendar->isDay('2031-01-06', 'production'));
        self::assertTrue($calendar->isDay('2030-12-27', 'production'));
    }

    public function testNextAddCount(): void
    {
        $calendar = self::calendar('BY', [self::entry('Brückentag', '2026-12-28', '2026-12-31', ['closed'])]);
        // Do 24.12. → Fr? 25./26. Feiertag, 27. So, 28.–31. Brücke, 1.1. Neujahr, 2./3. Wochenende, 4.1. Mo, 6.1. Hl. Drei Könige
        self::assertSame('2027-01-04', $calendar->nextDay('2026-12-25'));
        self::assertSame('2026-12-24', $calendar->nextDay('2026-12-24'));
        self::assertSame('2027-01-04', $calendar->nextDay('2026-12-24', 'work', null, false));
        self::assertSame('2027-01-07', $calendar->addDays('2026-12-24', 3));     // 4., 5., 7.
        self::assertSame('2027-01-04', $calendar->addDays('2026-12-26', 0));
        self::assertSame(3, $calendar->countDays('2026-12-24', '2027-01-07'));
        self::assertSame(-3, $calendar->countDays('2027-01-07', '2026-12-24'));
        self::assertSame(0, $calendar->countDays('2026-12-15', '2026-12-15'));
        self::assertSame('2026-12-15', $calendar->nextDay(new \DateTimeImmutable('2026-12-14 23:30:00', new \DateTimeZone('UTC')))); // 15.12. 00:30 in Berlin
    }

    public function testWeekendPerType(): void
    {
        $calendar = self::calendar('DE', [], ['delivery' => [7], 'production' => [6, 7]]);
        self::assertTrue($calendar->isDay('2026-12-19', 'delivery'));             // Samstag zugestellt
        self::assertSame(false, $calendar->isDay('2026-12-19', 'production'));
        self::assertSame(false, $calendar->isDay('2026-12-19', 'work'));          // nicht angegeben → Sa/So
    }

    public function testDaysList(): void
    {
        $days = self::calendar('BY', [self::entry('Heiligabend', '2026-12-24', null, ['no_shipping'], true)])->days('2026-12-24', '2026-12-27', null, 'en-GB');
        self::assertSame(4, \count($days));
        self::assertSame(['2026-12-24', 4, 52], [$days[0]['date'], $days[0]['weekday'], $days[0]['week']]);
        self::assertSame('Heiligabend', $days[0]['label']);
        self::assertSame(['work' => false, 'production' => false, 'shipping' => true, 'delivery' => false, 'orders' => false], $days[0]['off']);
        self::assertSame('christmas', $days[1]['holiday']['key']);
        self::assertSame('Christmas Day', $days[1]['holiday']['name']);
        self::assertSame('1. Weihnachtstag', $days[1]['holiday']['names']['de-DE']);
        self::assertTrue($days[3]['weekend']);
        self::assertSame(null, $days[3]['label']);
    }

    public function testInvalidInput(): void
    {
        $calendar = self::calendar();
        foreach ([fn () => $calendar->isDay('15.12.2026'), fn () => $calendar->isDay('2026-12-15', 'holiday'), fn () => $calendar->days('2026-01-01', '2027-03-01')] as $call) {
            try {
                $call();
                self::assertTrue(false, 'Ausnahme erwartet');
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
        try {
            self::calendar('DE', [], ['work' => [1, 2, 3, 4, 5, 6]] + ['x' => []])->nextDay('2026-12-15', 'work', null, false);
            self::assertTrue(true);
        } catch (\RangeException) {
            self::assertTrue(false, 'Sonntag ist offen');
        }
    }

    public function testValidateEntry(): void
    {
        $entry = CalendarRules::validateEntry(['name' => ' Betriebsurlaub ', 'from' => '2026-08-03', 'to' => '2026-08-14', 'kinds' => ['closed', 'no_orders']]);
        self::assertSame(['Betriebsurlaub', ['closed'], '2026-08-14', false], [$entry['name'], $entry['kinds'], $entry['to'], $entry['yearly']]);
        self::assertSame('2026-12-24', CalendarRules::validateEntry(['name' => 'x', 'from' => '2026-12-24', 'kinds' => ['no_delivery'], 'carrier' => 'DHL'])['to']);
        $invalid = [
            ['from' => '2026-08-03', 'kinds' => ['closed']],
            ['name' => 'x', 'from' => '2026-08-03', 'to' => '2026-08-01', 'kinds' => ['closed']],
            ['name' => 'x', 'from' => '2026-08-03', 'kinds' => []],
            ['name' => 'x', 'from' => '2026-08-03', 'kinds' => ['free']],
            ['name' => 'x', 'from' => '2026-08-03', 'kinds' => ['no_production'], 'carrier' => 'dhl'],
            ['name' => 'x', 'from' => '2026-01-01', 'to' => '2027-06-01', 'kinds' => ['closed']],
        ];
        foreach ($invalid as $input) {
            try {
                CalendarRules::validateEntry($input);
                self::assertTrue(false, 'ungültig: ' . json_encode($input));
            } catch (\DomainException) {
                self::assertTrue(true);
            }
        }
        self::assertSame([6, 7], CalendarRules::weekend('kaputt')['orders']);
    }

    public function testOrdoUsesCalendar(): void
    {
        $calendar = self::calendar('DE', [self::entry('Betriebsurlaub', '2026-12-28', '2026-12-31', ['closed'])]);
        $isWorkday = static fn (\DateTimeImmutable $date): bool => $calendar->isDay($date->format('Y-m-d'), 'work');
        // Reklamationsfrist: erhalten Mi 23.12., 2 Arbeitstage → 24.12., dann erst Fr? 1.1. Neujahr → Mo 4.1.
        self::assertSame('2027-01-04', ComplaintRules::deadline('print_error', '2026-12-23', 2, 2, 'DE', [], $isWorkday));
        // Anfrage: Mi 23.12. 10:00 + 24 h → nächster Arbeitstag zur selben Zeit (24.12., kein Eintrag) …
        self::assertSame('2026-12-24 10:00', InquiryRules::dueAt(new \DateTimeImmutable('2026-12-23 10:00'), 24, fn ($at) => $calendar->isDay($at, 'work'))->format('Y-m-d H:i'));
        // … und ab Do 24.12. 10:00 → Mo 4.1. 10:00
        self::assertSame('2027-01-04 10:00', InquiryRules::dueAt(new \DateTimeImmutable('2026-12-24 10:00'), 24, fn ($at) => $calendar->isDay($at, 'work'))->format('Y-m-d H:i'));
    }
}
