<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Core\Ordo\Insight\StaleRules;
use Lohndruckerei\Ordo\Service\ComplaintProgressService;
use Lohndruckerei\Ordo\Service\MailProtocolRules;
use Lohndruckerei\Ordo\Service\PositionState;
use Lohndruckerei\Ordo\Service\TaskRules;
use PHPUnit\Framework\TestCase;

/** B1 Keine Sackgassen und B2 Mail-Übersicht (Testtag 20.12., Vertrag 1.40). */
class NoDeadEndsTest extends TestCase
{
    private const LINE = '0123456789abcdef0123456789abcdef';

    public function testNewTaskTypesHaveAreas(): void
    {
        foreach ([TaskRules::SUPPLIER_CANCEL, TaskRules::SHIPMENT_PROBLEM, TaskRules::RETURN_REPLACEMENT] as $type) {
            static::assertSame('service', TaskRules::area($type), $type);
            static::assertArrayHasKey($type, TaskRules::AREAS);
        }
        static::assertSame('shipment:abc', TaskRules::shipmentProblemKey('ABC'));
    }

    public function testNeedsSupplierCancel(): void
    {
        static::assertTrue(TaskRules::needsSupplierCancel(PositionState::SUPPLIER_ORDERED, 'sent', self::LINE, []));
        static::assertTrue(TaskRules::needsSupplierCancel(PositionState::SUPPLIER_ORDERED, 'confirmed', self::LINE, ['ffffffffffffffffffffffffffffffff']));
        static::assertSame(false, TaskRules::needsSupplierCancel(PositionState::SUPPLIER_ORDERED, 'sent', self::LINE, [strtoupper(self::LINE)]), 'dort schon storniert');
        static::assertSame(false, TaskRules::needsSupplierCancel(PositionState::SUPPLIER_ORDERED, 'failed', self::LINE, []), 'nie angekommen');
        static::assertSame(false, TaskRules::needsSupplierCancel(PositionState::SUPPLIER_ORDERED, 'cancelled', self::LINE, []));
        static::assertSame(false, TaskRules::needsSupplierCancel(PositionState::RELEASED, 'sent', self::LINE, []), 'noch nicht bestellt');
        static::assertSame(false, TaskRules::needsSupplierCancel(null, 'sent', self::LINE, []));
    }

    public function testStaleSelectCountsWorkingDaysAndSortsOldestFirst(): void
    {
        $zone = new \DateTimeZone('Europe/Berlin');
        // einfacher Kalender: Mo–Fr Arbeitstage, Tage nach `from` bis einschließlich `to`
        $count = static function (string $from, string $to): int {
            $n = 0;
            for ($d = (new \DateTimeImmutable($from))->modify('+1 day'); $d <= new \DateTimeImmutable($to); $d = $d->modify('+1 day')) {
                $n += (int) ((int) $d->format('N') <= 5);
            }

            return $n;
        };
        $items = [
            ['id' => 'fri', 'lastAt' => '2026-12-18 10:00:00'],   // Fr → Mo, Di, Mi = 3
            ['id' => 'mon', 'lastAt' => '2026-12-21 09:00:00'],   // Mo → Di, Mi = 2 (hängt nicht)
            ['id' => 'old', 'lastAt' => '2026-12-14 08:00:00'],   // Mo davor → 7
            ['id' => 'late', 'lastAt' => '2026-12-17 23:30:00'],  // Do 23:30 UTC = Fr 00:30 Berlin → 3
            ['id' => 'none', 'lastAt' => ''],
        ];
        $result = StaleRules::select($items, '2026-12-23', $zone, $count);
        static::assertSame(['old', 'late', 'fri'], array_column($result, 'id'));
        static::assertSame([7, 3, 3], array_column($result, 'days'));
        static::assertSame('2026-12-18', StaleRules::localDay('2026-12-17 23:30:00', $zone));
        static::assertSame('2026-12-20 23:00:00', StaleRules::sqlCutoff(new \DateTimeImmutable('2026-12-23 12:00:00', $zone), $zone));
    }

    public function testStaleRowTargets(): void
    {
        $t = static fn (string $de, string $en): string => $de;
        $row = StaleRules::row(['kind' => 'position', 'id' => 'p1', 'orderId' => 'o1', 'number' => '2610014 - 2', 'days' => 5, 'stateName' => 'Beim Lieferanten bestellt'], $t);
        static::assertSame('2610014 - 2', $row['label']);
        static::assertSame('5 Arbeitstage', $row['value']);
        static::assertSame('Beim Lieferanten bestellt', $row['hint']);
        static::assertSame(['name' => 'sw.order.detail', 'params' => ['id' => 'o1'], 'query' => ['ordoPosition' => 'p1']], $row['to']);
        static::assertSame(['name' => 'ld.ordo.complaint', 'params' => ['id' => 'c1']], StaleRules::target(['kind' => 'complaint', 'id' => 'c1', 'orderId' => 'o1']));
        static::assertSame(['name' => 'sw.order.detail', 'params' => ['id' => 'o1']], StaleRules::target(['kind' => 'return', 'id' => 'r1', 'orderId' => 'o1']));
        static::assertSame(null, StaleRules::target(['kind' => 'return', 'id' => 'r1', 'orderId' => null]));
    }

    public function testMailOrderId(): void
    {
        $id = 'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA';
        $entity = new class() {
            public function getId(): string
            {
                return 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';
            }
        };
        static::assertSame('bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb', MailProtocolRules::orderId(['order' => $entity], []));
        static::assertSame(strtolower($id), MailProtocolRules::orderId(['order' => ['id' => $id]], []));
        static::assertSame(strtolower($id), MailProtocolRules::orderId(['orderId' => $id], []));
        static::assertSame(strtolower($id), MailProtocolRules::orderId([], ['orderId' => $id]));
        static::assertSame(null, MailProtocolRules::orderId(['order' => ['id' => 'kaputt']], []));
        static::assertSame(null, MailProtocolRules::orderId([], []));
    }

    public function testMailEntry(): void
    {
        $entry = MailProtocolRules::entry(' Zahlung eingegangen – Bestellung 2610021 ', ['Kunde@Example.org' => 'Max Kunde'], 'kunde@example.org',
            'state_enter.order_transaction.state.paid', 'order_transaction.state.paid', 'Eintritt Zahlungsstatus: Bezahlt');
        static::assertSame('Mail an den Kunden: Zahlung eingegangen – Bestellung 2610021', $entry['message']);
        static::assertTrue($entry['payload']['toCustomer']);
        static::assertSame(['kunde@example.org'], $entry['payload']['recipients']);
        static::assertSame('Eintritt Zahlungsstatus: Bezahlt', $entry['payload']['templateName']);
        static::assertTrue(!\array_key_exists('contents', $entry['payload']), 'kein Inhalt im Protokoll');

        $supplier = MailProtocolRules::entry('Bestellung 4711', ['einkauf@lieferant.de' => 'Einkauf'], 'kunde@example.org', null, null, null);
        static::assertSame(false, $supplier['payload']['toCustomer']);
        static::assertSame('Mail an einkauf@lieferant.de: Bestellung 4711', $supplier['message']);
        static::assertSame(false, MailProtocolRules::entry('x', ['a@b.de' => 'A'], null, null, null, null)['payload']['toCustomer']);
    }

    public function testOpusProblemText(): void
    {
        static::assertSame('Folie zerkratzt', ComplaintProgressService::problemText(['opus' => ['text' => ' Folie zerkratzt ']]));
        static::assertSame('Maschine steht', ComplaintProgressService::problemText(['blockReason' => 'Maschine steht']));
        static::assertSame(null, ComplaintProgressService::problemText(['complaintId' => 'x']));
        // rekla-grund: Abbruchgrund eines Ersatz-Jobs (opus.job.cancelled)
        static::assertSame('Kunde storniert', ComplaintProgressService::problemText(['opus' => ['cancelReason' => 'Kunde storniert', 'text' => null]]));
    }
}
