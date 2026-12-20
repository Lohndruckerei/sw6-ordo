<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Core\Ordo\Calendar\CalendarRules;
use Lohndruckerei\Ordo\Core\Ordo\Calendar\CalendarStore;
use Lohndruckerei\Ordo\Core\Ordo\Calendar\WorkCalendar;
use Lohndruckerei\Ordo\Core\Ordo\Deadline\DeadlineRules;
use Lohndruckerei\Ordo\Service\SearchService;
use PHPUnit\Framework\TestCase;

/** W3 Liefertermin-Ampel und W1 Laufzettel-Code (Vertrag 1.41, admin-api.md 5.24.2 und 5.6.1). */
class DeadlineRulesTest extends TestCase
{
    /** Montag, 11.01.2027, 10:00 in Berlin; die Woche hat in Bayern keinen Feiertag. */
    private const NOW = '2027-01-11T10:00:00+01:00';

    /** @param list<array<string, mixed>> $entries */
    private static function calendar(array $entries = []): WorkCalendar
    {
        $store = new class($entries) extends CalendarStore {
            /** @param list<array<string, mixed>> $list */
            public function __construct(private array $list)
            {
            }

            public function region(): string
            {
                return 'BY';
            }

            public function weekend(): array
            {
                return CalendarRules::weekend(null);
            }

            public function entries(): array
            {
                return $this->list;
            }
        };

        return new WorkCalendar($store);
    }

    /** @param array<string, mixed> $position */
    private static function evaluate(array $position, array $entries = []): ?array
    {
        return DeadlineRules::evaluate($position, self::calendar($entries), new \DateTimeImmutable(self::NOW));
    }

    public function testState(): void
    {
        self::assertSame('red', DeadlineRules::state(-1));
        self::assertSame('yellow', DeadlineRules::state(0));
        self::assertSame('yellow', DeadlineRules::state(1));
        self::assertSame('green', DeadlineRules::state(2));
    }

    public function testNoStatement(): void
    {
        self::assertSame(null, self::evaluate(['state' => 'shipped', 'dueDate' => '2027-01-15']));
        self::assertSame(null, self::evaluate(['state' => 'cancelled', 'dueDate' => '2027-01-15']));
        self::assertSame(null, self::evaluate(['state' => 'in_production', 'dueDate' => null]));
        self::assertSame(null, self::evaluate(['state' => 'in_production', 'dueDate' => 'kein Datum']));
    }

    public function testReadyToShip(): void
    {
        $result = self::evaluate(['state' => 'ready_to_ship', 'dueDate' => '2027-01-15']);
        self::assertSame(['state' => 'green', 'basis' => 'ready', 'dueDate' => '2027-01-15', 'finishDate' => '2027-01-11', 'bufferDays' => 3, 'transitDays' => 1], $result);
    }

    public function testSupplierDate(): void
    {
        $tight = self::evaluate(['state' => 'supplier_ordered', 'target' => 'supplier', 'dueDate' => '2027-01-15', 'supplierDate' => '2027-01-14 00:00:00.000']);
        self::assertSame('yellow', $tight['state']);
        self::assertSame('supplier', $tight['basis']);
        self::assertSame(1, $tight['bufferDays']);
        self::assertSame(0, $tight['transitDays']);

        // Lieferant liefert erst am Montag nach dem Termin: schafft es nicht
        $late = self::evaluate(['state' => 'supplier_ordered', 'target' => 'supplier', 'dueDate' => '2027-01-15', 'supplierDate' => '2027-01-18']);
        self::assertSame('red', $late['state']);
        self::assertSame(-1, $late['bufferDays']);
    }

    public function testOpusRemaining(): void
    {
        // 2 Tage Kalenderzeit ab Montag 10 Uhr → Mittwoch; bis Montag 18.01. 3 Arbeitstage, minus 1 Tag Laufzeit
        $result = self::evaluate(['state' => 'in_production', 'target' => 'internal', 'dueDate' => '2027-01-18', 'throughSeconds' => 172800]);
        self::assertSame('opus', $result['basis']);
        self::assertSame('2027-01-13', $result['finishDate']);
        self::assertSame(2, $result['bufferDays']);
        self::assertSame('green', $result['state']);

        // Betriebsferien am Dienstag (nur Produktion): kein normales Wochenende → einen Tag später fertig
        $closed = [['id' => 'x', 'name' => 'Betriebsferien', 'from' => '2027-01-12', 'to' => '2027-01-12', 'yearly' => false, 'kinds' => ['no_production'], 'carrier' => null]];
        $shifted = self::evaluate(['state' => 'in_production', 'target' => 'internal', 'dueDate' => '2027-01-18', 'throughSeconds' => 172800], $closed);
        self::assertSame('2027-01-14', $shifted['finishDate']);
        self::assertSame(1, $shifted['bufferDays']);
        self::assertSame('yellow', $shifted['state']);

        // über das Wochenende: Samstag 12 Uhr fertig → Montag (Wochenende wird nicht zusätzlich verschoben)
        $weekend = self::evaluate(['state' => 'in_production', 'target' => 'internal', 'dueDate' => '2027-01-20', 'throughSeconds' => 5 * 86400 + 2 * 3600]);
        self::assertSame('2027-01-18', $weekend['finishDate']);
        self::assertSame(1, $weekend['bufferDays']);
    }

    public function testDueOnly(): void
    {
        // ohne Schätzung: frühestens heute fertig, 1 Tag Laufzeit
        $tomorrow = self::evaluate(['state' => 'released', 'target' => 'internal', 'dueDate' => '2027-01-12']);
        self::assertSame('due', $tomorrow['basis']);
        self::assertSame(0, $tomorrow['bufferDays']);
        self::assertSame('yellow', $tomorrow['state']);
        self::assertSame('red', self::evaluate(['state' => 'released', 'dueDate' => '2027-01-11'])['state']);
        self::assertSame('green', self::evaluate(['state' => 'awaiting_payment', 'dueDate' => '2027-01-20'])['state']);
        // Lieferant ohne zugesagten Termin: keine Laufzeit
        self::assertSame(1, self::evaluate(['state' => 'supplier_ordered', 'target' => 'supplier', 'dueDate' => '2027-01-12'])['bufferDays']);
        // Zeitpunkt als Termin (UTC am Vorabend) zählt als Berliner Tag
        self::assertSame('2027-01-15', self::evaluate(['state' => 'released', 'dueDate' => '2027-01-14T23:30:00+00:00'])['dueDate']);
    }

    public function testRunSheetCode(): void
    {
        self::assertSame('270001 - 1', SearchService::normalize('LD:270001:1'));
        self::assertSame('270001 - 12', SearchService::normalize(' ld : 270001 : 12 '));
        self::assertSame('270001', SearchService::normalize('LD:270001'));
        self::assertSame('270001 - 2', SearchService::normalize('LDÖ270001Ö2'));
        self::assertSame('2026-270001 - 3', SearchService::normalize('LD:2026-270001:3'));
        self::assertSame('270001 - 1', SearchService::normalize('270001 - 1'));
        self::assertSame('LDX', SearchService::normalize('LDX'));
        self::assertSame('1Z999AA10123456784', SearchService::matchingCode('["00340434", "1Z999AA10123456784"]', '1z999aa1'));
        self::assertSame('abc', SearchService::matchingCode('kein json', 'abc'));
    }
}
