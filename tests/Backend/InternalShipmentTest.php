<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Service\InternalShipmentRules;
use Lohndruckerei\Ordo\Service\PositionState;
use Lohndruckerei\Ordo\Service\StageCatalog;
use PHPUnit\Framework\TestCase;

/**
 * Interne Positionen automatisch auf „Versendet“ (KONZEPT E33). Datenbank, Protokoll und Statuswechsel prüft der
 * MySQL-Test (Wegwerf-Container).
 */
class InternalShipmentTest extends TestCase
{
    public function testInternalOnly(): void
    {
        static::assertSame(true, InternalShipmentRules::isInternal('internal', false));
        static::assertSame(false, InternalShipmentRules::isInternal('internal', true), 'mit Lieferantenbestellung');
        static::assertSame(false, InternalShipmentRules::isInternal('supplier', false));
        static::assertSame(false, InternalShipmentRules::isInternal(null, false), 'ohne Ziel: von Hand');
    }

    public function testQuantity(): void
    {
        static::assertSame(2, InternalShipmentRules::quantity(2, 5, 0));
        static::assertSame(0, InternalShipmentRules::quantity(-1, 5, 0));
        static::assertSame(3, InternalShipmentRules::quantity(null, 5, 2), 'ohne Menge: die ganze offene Menge');
        static::assertSame(0, InternalShipmentRules::quantity(null, 5, 7));
    }

    /**
     * @return iterable<string, array{0: string, 1: int, 2: int, 3: string}>
     */
    public static function decisions(): iterable
    {
        yield 'ganze Menge aus Produktion' => [PositionState::IN_PRODUCTION, 2, 2, InternalShipmentRules::SHIP];
        yield 'ganze Menge aus Versandbereit' => [PositionState::READY_TO_SHIP, 2, 2, InternalShipmentRules::SHIP];
        yield 'ganze Menge aus Freigegeben' => [PositionState::RELEASED, 1, 1, InternalShipmentRules::SHIP];
        yield 'mehr als bestellt' => [PositionState::IN_PRODUCTION, 3, 2, InternalShipmentRules::SHIP];
        yield 'Teilmenge' => [PositionState::IN_PRODUCTION, 1, 2, InternalShipmentRules::PARTIAL];
        yield 'nichts' => [PositionState::IN_PRODUCTION, 0, 1, InternalShipmentRules::PARTIAL];
        yield 'schon versendet' => [PositionState::SHIPPED, 2, 2, InternalShipmentRules::FINISHED];
        yield 'zugestellt' => [PositionState::DELIVERED, 2, 2, InternalShipmentRules::FINISHED];
        yield 'storniert' => [PositionState::CANCELLED, 2, 2, InternalShipmentRules::FINISHED];
        yield 'angehalten' => [PositionState::ON_HOLD, 2, 2, InternalShipmentRules::NOT_SWITCHABLE];
        yield 'vor der Freigabe' => [PositionState::ARTWORK_CHECK, 2, 2, InternalShipmentRules::NOT_SWITCHABLE];
        yield 'beim Lieferanten' => [PositionState::SUPPLIER_ORDERED, 2, 2, InternalShipmentRules::NOT_SWITCHABLE];
    }

    /**
     * @dataProvider decisions
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('decisions')]
    public function testDecide(string $state, int $total, int $quantity, string $expected): void
    {
        static::assertSame($expected, InternalShipmentRules::decide($state, $total, $quantity));
    }

    /** V3: Lieferanten-Positionen in einer Vectura-Sendung schalten aus „Beim Lieferanten bestellt“ und „Versandbereit“. */
    public function testSupplierDecide(): void
    {
        $d = static fn (string $state, int $total = 2): string => InternalShipmentRules::decide($state, $total, 2, false, true);
        static::assertSame(InternalShipmentRules::SHIP, $d(PositionState::SUPPLIER_ORDERED));
        static::assertSame(InternalShipmentRules::SHIP, $d(PositionState::READY_TO_SHIP));
        static::assertSame(InternalShipmentRules::PARTIAL, $d(PositionState::SUPPLIER_ORDERED, 1), 'Teilmenge bleibt');
        static::assertSame(InternalShipmentRules::FINISHED, $d(PositionState::SHIPPED), 'LieferLotse war schneller: nur Protokoll');
        static::assertSame(InternalShipmentRules::FINISHED, $d(PositionState::DELIVERED));
        static::assertSame(InternalShipmentRules::NOT_SWITCHABLE, $d(PositionState::ON_HOLD));
        static::assertSame(InternalShipmentRules::NOT_SWITCHABLE, $d(PositionState::IN_PRODUCTION), 'nicht wie intern');
        static::assertSame(InternalShipmentRules::NOT_INTERNAL, InternalShipmentRules::decide(PositionState::SUPPLIER_ORDERED, 2, 2, false, false), 'ohne Lieferantenbestellung');
        static::assertSame('ship', InternalShipmentRules::action(PositionState::SUPPLIER_ORDERED));
        static::assertSame('ship', InternalShipmentRules::action(PositionState::READY_TO_SHIP));
        static::assertSame('move_shipped', InternalShipmentRules::action(PositionState::IN_PRODUCTION));
        static::assertTrue(InternalShipmentRules::isSupplier(true));
        static::assertSame(false, InternalShipmentRules::isSupplier(false));
    }

    /** V3 mit dem Dienst (Datenbank und Akte als Attrappen): Umschalten, Ausnahmen, Wiederholung, Kreuzen mit LieferLotse. */
    public function testSupplierService(): void
    {
        if (!class_exists(\Doctrine\DBAL\Connection::class) || !class_exists(\Shopware\Core\Framework\Context::class)) {
            static::markTestSkipped('braucht Shopware (DBAL, Context)');
        }
        $line = 'aa000000000000000000000000000001';
        $db = new class() extends \Doctrine\DBAL\Connection {
            /** @var list<array<string, mixed>> */
            public array $positions = [];
            /** @var list<string> */
            public array $events = [];
            public ?string $state = null;

            public function __construct()
            {
            }

            public function fetchAllAssociative(string $query, array $params = [], array $types = []): array
            {
                return $this->positions;
            }

            public function fetchFirstColumn(string $query, array $params = [], array $types = []): array
            {
                return $this->events;
            }

            public function fetchOne(string $query, array $params = [], array $types = []): mixed
            {
                return $this->state ?? false;
            }
        };
        $files = new class() extends \Lohndruckerei\Ordo\Service\OrderFileService {
            /** @var list<array<string, mixed>> */
            public array $logs = [];
            /** @var list<array{0: string, 1: string, 2: ?string}> */
            public array $transitions = [];
            public ?\Throwable $fail = null;

            public function __construct()
            {
            }

            public function log(string $ordoOrderId, string $type, ?string $message, ?array $payload, \Shopware\Core\Framework\Context $context, ?string $positionId = null): void
            {
                $this->logs[] = ['type' => $type, 'message' => $message, 'payload' => $payload, 'positionId' => $positionId];
            }

            public function transition(string $positionId, string $action, ?string $reason, \Shopware\Core\Framework\Context $context): \Lohndruckerei\Ordo\Core\Ordo\Position\OrdoPositionEntity
            {
                if ($this->fail !== null) {
                    throw $this->fail;
                }
                $this->transitions[] = [$positionId, $action, $reason];

                return new \Lohndruckerei\Ordo\Core\Ordo\Position\OrdoPositionEntity();
            }
        };
        $logger = new class() extends \Psr\Log\AbstractLogger {
            /** @var list<string> */
            public array $lines = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->lines[] = $level . ': ' . $message;
            }
        };
        $service = new \Lohndruckerei\Ordo\Service\InternalShipmentService($db, $files, $logger);
        $supplierPosition = ['id' => 'bb000000000000000000000000000001', 'ordoOrderId' => 'cc000000000000000000000000000001',
            'target' => 'supplier', 'hasSupplierOrder' => 1, 'state' => PositionState::SUPPLIER_ORDERED, 'quantity' => 2];
        $db->positions = [$supplierPosition];
        $payload = static fn (array $extra = []): array => $extra + ['eventId' => 'ev1', 'shipmentId' => 's1', 'origin' => 'manual',
            'externalId' => null, 'trackingCodes' => ['00340434'], 'lineItems' => [['orderLineItemId' => $line, 'quantity' => 2]]];

        // Umschalten: Lieferanten-Position in der Sendung → „Komplett versendet“, mit Protokoll
        $result = $service->onShipped('ld_vectura.shipment.shipped', $payload());
        static::assertSame(['switched' => 1, 'logged' => 1, 'staged' => 0], $result);
        static::assertSame([['bb000000000000000000000000000001', 'ship', 'Vectura: versendet (manual), 2 von 2 Stück']], $files->transitions);
        static::assertSame(InternalShipmentRules::TYPE, $files->logs[0]['type']);
        static::assertSame(true, $files->logs[0]['payload']['supplier']);
        static::assertSame(InternalShipmentRules::SHIP, $files->logs[0]['payload']['decision']);

        // Wiederholung derselben Meldung (eventId schon im Protokoll): nichts
        $db->events = [json_encode(['eventId' => 'ev1', 'quantity' => 2])];
        static::assertSame(['switched' => 0, 'logged' => 0, 'staged' => 0], $service->onShipped('ld_vectura.shipment.shipped', $payload()));
        $db->events = [];

        // Ausnahmen: eigene Übergabe `ordo:…` und Ersatzsendung einer Reklamation
        static::assertSame(['switched' => 0, 'logged' => 0, 'staged' => 0], $service->onShipped('ld_vectura.shipment.shipped', $payload(['externalId' => 'ordo:0196:1'])));
        static::assertSame(['switched' => 0, 'logged' => 0, 'staged' => 0], $service->onShipped('ld_vectura.shipment.shipped', $payload(['complaintId' => '0196000000007000800000000000c0c0'])), 'Ersatzlieferung');

        // LieferLotse war schon da: Position fertig → nur Protokoll
        $db->positions = [['state' => PositionState::SHIPPED] + $supplierPosition];
        $files->transitions = [];
        $result = $service->onShipped('ld_vectura.shipment.shipped', $payload(['eventId' => 'ev2']));
        static::assertSame(['switched' => 0, 'logged' => 1, 'staged' => 0], $result);
        static::assertSame([], $files->transitions);
        static::assertSame(InternalShipmentRules::FINISHED, end($files->logs)['payload']['decision']);

        // Kreuzen: Statuswechsel scheitert, weil LieferLotse gerade umgeschaltet hat → kein Fehler, nur Log info
        $db->positions = [$supplierPosition];
        $db->state = PositionState::SHIPPED;
        $files->fail = new \RuntimeException('Illegal transition');
        $logger->lines = [];
        $result = $service->onShipped('ld_vectura.shipment.shipped', $payload(['eventId' => 'ev3']));
        static::assertSame(0, $result['switched']);
        static::assertTrue(str_starts_with($logger->lines[0] ?? '', 'info: Ordo: Position schon versendet'), 'info statt error');

        // Anderer Fehler (Position nicht fertig) bleibt ein Fehler im Log
        $db->state = PositionState::SUPPLIER_ORDERED;
        $logger->lines = [];
        $service->onShipped('ld_vectura.shipment.shipped', $payload(['eventId' => 'ev4']));
        static::assertTrue(str_starts_with($logger->lines[0] ?? '', 'error: '), 'echter Fehler');
        $files->fail = null;

        // Position ohne Lieferantenbestellung und ohne Ziel „intern“: Status bleibt
        $db->positions = [['target' => 'supplier', 'hasSupplierOrder' => 0] + $supplierPosition];
        $files->transitions = [];
        $service->onShipped('ld_vectura.shipment.shipped', $payload(['eventId' => 'ev5']));
        static::assertSame([], $files->transitions);
        static::assertSame(InternalShipmentRules::NOT_INTERNAL, end($files->logs)['payload']['decision']);
    }

    public function testLooseVectura(): void
    {
        $root = \dirname(__DIR__, 2);
        foreach (['src/Service/InternalShipmentService.php', 'src/Service/InternalShipmentRules.php', 'src/Subscriber/InternalShipmentSubscriber.php'] as $file) {
            static::assertSame(0, preg_match('/^use Lohndruckerei\\\\Vectura/m', (string) file_get_contents($root . '/' . $file)), $file . ': keine Vectura-Klasse');
        }
    }

    /** Teilversand (E34): alle Positionen, Mehrmenge begrenzt, Stand-Schlüssel. */
    public function testPartialShipping(): void
    {
        static::assertSame(InternalShipmentRules::NOT_INTERNAL, InternalShipmentRules::decide(PositionState::SUPPLIER_ORDERED, 2, 2, false));
        static::assertSame(InternalShipmentRules::PARTIAL, InternalShipmentRules::decide(PositionState::SUPPLIER_ORDERED, 1, 2, false));
        static::assertSame(InternalShipmentRules::FINISHED, InternalShipmentRules::decide(PositionState::SHIPPED, 2, 2, false));
        static::assertSame(InternalShipmentRules::SHIP, InternalShipmentRules::decide(PositionState::IN_PRODUCTION, 2, 2), 'Vorgabe intern');

        static::assertSame([1, 1], [InternalShipmentRules::capped(2, 1), InternalShipmentRules::excess(2, 1)]);
        static::assertSame([2, 0], [InternalShipmentRules::capped(2, 3), InternalShipmentRules::excess(2, 3)]);
        static::assertSame([3, 0], [InternalShipmentRules::capped(3, 3), InternalShipmentRules::excess(3, 3)]);
        static::assertSame(StageCatalog::KEY_PARTIAL, InternalShipmentRules::stageKey(1, 3));
        static::assertSame(null, InternalShipmentRules::stageKey(3, 3));
        static::assertSame(null, InternalShipmentRules::stageKey(5, 3), 'Mehrmenge = ganz versendet');

        static::assertSame('Versand gemeldet (opus:4711): 2 Stück, insgesamt 1 von 1 – Position auf „Komplett versendet“; Mehrmenge gemeldet (2 statt 1)',
            InternalShipmentRules::message(InternalShipmentRules::SHIP, 2, 2, 1, PositionState::IN_PRODUCTION, 'opus:4711'));
        static::assertSame('Versand gemeldet (manual): 1 Stück, insgesamt 1 von 1 – weder interne Position noch Lieferantenbestellung, Status bleibt „Beim Lieferanten bestellt“',
            InternalShipmentRules::message(InternalShipmentRules::NOT_INTERNAL, 1, 1, 1, PositionState::SUPPLIER_ORDERED, 'manual'));
        static::assertSame('Vectura: versendet (opus:4711), 1 von 1 Stück', InternalShipmentRules::reason('opus:4711', 3, 1));
        static::assertSame('Teilmenge versendet (opus:4711): 1 von 3 Stück', InternalShipmentRules::partialReason('opus:4711', 1, 3));
    }

    public function testActionIsAllowedTransition(): void
    {
        $allowed = array_map(static fn (array $t): string => $t[0] . ':' . $t[1], PositionState::transitions());
        foreach (InternalShipmentRules::SWITCHABLE as $state) {
            $action = InternalShipmentRules::action($state);
            static::assertContains($action . ':' . $state, $allowed, $state);
            static::assertSame(PositionState::SHIPPED, $action === 'ship' ? PositionState::ACTIONS['ship'] : substr($action, \strlen(PositionState::MOVE_PREFIX)));
        }
        static::assertSame('ship', InternalShipmentRules::action(PositionState::READY_TO_SHIP));
        static::assertSame('move_shipped', InternalShipmentRules::action(PositionState::IN_PRODUCTION));
    }

    public function testTexts(): void
    {
        static::assertSame('Versand gemeldet (opus:4711): 2 Stück, insgesamt 2 von 2 – Position auf „Komplett versendet“',
            InternalShipmentRules::message(InternalShipmentRules::SHIP, 2, 2, 2, PositionState::IN_PRODUCTION, 'opus:4711'));
        static::assertSame('Teilmenge versendet (opus:4711): 1 Stück, insgesamt 1 von 3 – Position bleibt, bis die ganze Menge versendet ist',
            InternalShipmentRules::message(InternalShipmentRules::PARTIAL, 1, 1, 3, PositionState::IN_PRODUCTION, 'opus:4711'));
        static::assertSame('Versand gemeldet (manual): 1 Stück, insgesamt 1 von 1 – Position steht auf „Angehalten“, nicht automatisch umgeschaltet',
            InternalShipmentRules::message(InternalShipmentRules::NOT_SWITCHABLE, 1, 1, 1, PositionState::ON_HOLD, 'manual'));
        static::assertSame('Versand gemeldet: 1 Stück, insgesamt 1 von 1 – Position ist schon „Komplett versendet“',
            InternalShipmentRules::message(InternalShipmentRules::FINISHED, 1, 1, 1, PositionState::SHIPPED, null));
        static::assertSame('Vectura: versendet (opus:4711), 2 von 2 Stück', InternalShipmentRules::reason('opus:4711', 2, 2));
    }

    /** F25 a (Vertrag 1.7): Meldung ohne Stückzahl, weitere Pakete, nach dem Zurücksetzen. */
    public function testCount(): void
    {
        $keys = static fn (array $c): array => [$c['quantity'], $c['sum'], $c['total'], $c['excess'], $c['parcel'], $c['resumed']];
        // ohne Stückzahl = ganze offene Menge (komplett versendet)
        static::assertSame([3, 3, 3, 0, false, false], $keys(InternalShipmentRules::count(null, 3, 0, PositionState::IN_PRODUCTION)));
        static::assertSame([2, 3, 3, 0, false, false], $keys(InternalShipmentRules::count(null, 3, 1, PositionState::READY_TO_SHIP)));
        static::assertSame([3, 3, 3, 0, false, false], $keys(InternalShipmentRules::count(null, 3, 0, null)), 'Status unbekannt');
        // fertig: weiteres Paket ohne Stückzahl zählt 0, keine Mehrmenge – auch nach früherer Mehrmenge
        static::assertSame([0, 3, 3, 0, true, false], $keys(InternalShipmentRules::count(null, 3, 3, PositionState::SHIPPED)));
        static::assertSame([0, 5, 3, 0, true, false], $keys(InternalShipmentRules::count(null, 3, 5, PositionState::SHIPPED)));
        static::assertSame([0, 0, 0, 0, true, false], $keys(InternalShipmentRules::count(null, 3, 0, PositionState::DELIVERED)), 'von Hand versendet');
        static::assertSame([0, 0, 0, 0, true, false], $keys(InternalShipmentRules::count('', 3, 0, PositionState::CANCELLED)));
        // fertig mit Stückzahl: wie bisher
        static::assertSame([2, 5, 3, 2, false, false], $keys(InternalShipmentRules::count(2, 3, 3, PositionState::SHIPPED)));
        // zurückgesetzt (Summe schon voll, Status vor dem Versand): nächste Meldung schließt ab, ohne Mehrmenge
        static::assertSame([0, 3, 3, 0, false, true], $keys(InternalShipmentRules::count(null, 3, 3, PositionState::READY_TO_SHIP)));
        static::assertSame([1, 4, 3, 0, false, true], $keys(InternalShipmentRules::count(1, 3, 3, PositionState::READY_TO_SHIP)));
        static::assertSame(InternalShipmentRules::SHIP, InternalShipmentRules::decide(PositionState::READY_TO_SHIP, 3, 3));
        static::assertSame(null, InternalShipmentRules::stageKey(3, 3));

        static::assertSame('Weiteres Paket gemeldet (opus:4711): 00340434, 00340435 – Position ist schon „Komplett versendet“, Menge unverändert',
            InternalShipmentRules::parcelMessage('opus:4711', ['00340434', ' 00340435 ', ['x']], PositionState::SHIPPED));
        static::assertSame('Weiteres Paket gemeldet: ohne Sendungsnummer – Position ist schon „Zugestellt“, Menge unverändert',
            InternalShipmentRules::parcelMessage(null, [], PositionState::DELIVERED));
        static::assertSame('Versand gemeldet: 1 Stück, insgesamt 3 von 3 – Position auf „Komplett versendet“',
            InternalShipmentRules::message(InternalShipmentRules::SHIP, 1, 3, 3, PositionState::READY_TO_SHIP, null, 0), 'Mehrmenge unterdrückt');
    }

    /** Vectura vec-22-1 b: weiteres Paket `{quantity: null, quantityUnknown: true}` – Hinweis „Menge unbekannt“, zählt 0. */
    public function testQuantityUnknown(): void
    {
        $count = InternalShipmentRules::count(null, 3, 3, PositionState::SHIPPED);
        static::assertSame([0, 3, 0, true], [$count['quantity'], $count['sum'], $count['excess'], $count['parcel']]);
        static::assertSame('Weiteres Paket gemeldet (opus:4711, Menge unbekannt): 00340434 – Position ist schon „Komplett versendet“, Menge unverändert',
            InternalShipmentRules::parcelMessage('opus:4711', ['00340434'], PositionState::SHIPPED, true));
        static::assertSame('Weiteres Paket gemeldet (Menge unbekannt): ohne Sendungsnummer – Position ist schon „Komplett versendet“, Menge unverändert',
            InternalShipmentRules::parcelMessage(null, [], PositionState::SHIPPED, true));
        static::assertSame('Versand gemeldet (opus:4711, Menge unbekannt): 3 Stück, insgesamt 3 von 3 – Position auf „Komplett versendet“',
            InternalShipmentRules::message(InternalShipmentRules::SHIP, 3, 3, 3, PositionState::IN_PRODUCTION, 'opus:4711', null, true));
        // ohne Kennzeichen unverändert
        static::assertSame('Versand gemeldet (opus:4711): 3 Stück, insgesamt 3 von 3 – Position auf „Komplett versendet“',
            InternalShipmentRules::message(InternalShipmentRules::SHIP, 3, 3, 3, PositionState::IN_PRODUCTION, 'opus:4711'));
    }

    /** F25 a: zurückgesetzt (Versandbereit, Summe schon voll), dann Meldung ohne Menge → wieder „Komplett versendet“. */
    public function testResetThenReportWithoutQuantity(): void
    {
        // 3 von 3 gemeldet und versendet, dann zurückgesetzt auf ready_to_ship (bzw. Lieferant supplier_ordered)
        foreach ([null, ''] as $reported) {
            $count = InternalShipmentRules::count($reported, 3, 3, PositionState::READY_TO_SHIP);
            static::assertSame([0, 3, 3, 0, false, true], [$count['quantity'], $count['sum'], $count['total'], $count['excess'], $count['parcel'], $count['resumed']]);
            $decision = InternalShipmentRules::decide(PositionState::READY_TO_SHIP, $count['sum'], 3);
            static::assertSame(InternalShipmentRules::SHIP, $decision, 'schaltet wieder um');
            static::assertSame('ship', InternalShipmentRules::action(PositionState::READY_TO_SHIP));
            static::assertSame(null, InternalShipmentRules::stageKey($count['sum'], 3), 'Stand „Komplett versendet“, nicht Teilweise');
        }
        static::assertSame('Versand gemeldet (opus:4711, Menge unbekannt): 0 Stück, insgesamt 3 von 3 – Position auf „Komplett versendet“',
            InternalShipmentRules::message(InternalShipmentRules::SHIP, 0, 3, 3, PositionState::READY_TO_SHIP, 'opus:4711', 0, true));
        // Lieferant ebenso
        $supplier = \Lohndruckerei\Ordo\Service\SupplierReplyRules::shipQuantity(PositionState::SUPPLIER_ORDERED, null, 500, 500);
        static::assertSame([\Lohndruckerei\Ordo\Service\SupplierReplyRules::SHIP, true, 0], [$supplier['decision'], $supplier['resumed'], $supplier['excess']]);
    }
}
