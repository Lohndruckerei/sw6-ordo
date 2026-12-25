<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Core\Ordo\Shipping\ShippingRules;
use Lohndruckerei\Ordo\Service\InternalShipmentRules;
use Lohndruckerei\Ordo\Service\PositionState;
use Lohndruckerei\Ordo\Service\ShipmentCancelRules;
use PHPUnit\Framework\TestCase;

/**
 * Paketschein storniert (`ld_vectura.shipment.cancelled`, Befund Vectura 25.12., Bestellung 2610111): Positionen zurück auf
 * „Versandbereit“, Teillieferung mit zweiter gültiger Sendung, keine zweite Rechnung, doppelte Meldungen, keine Mail.
 */
class ShipmentCancelTest extends TestCase
{
    private const LINE = 'aa000000000000000000000000000001';
    private const POSITION = 'bb000000000000000000000000000001';
    private const ORDER = 'cc000000000000000000000000000001';
    private const S1 = '01a2ae10ff167076a95afa50a987a326';
    private const S2 = '01a2ae10ff167076a95afa50a987a327';

    public function testDecide(): void
    {
        static::assertSame(ShipmentCancelRules::REVERT, ShipmentCancelRules::decide(PositionState::SHIPPED, 0, 2));
        static::assertSame(ShipmentCancelRules::REVERT, ShipmentCancelRules::decide(PositionState::SHIPPED, 1, 2), 'Rest reicht nicht');
        static::assertSame(ShipmentCancelRules::KEEP_SHIPPED, ShipmentCancelRules::decide(PositionState::SHIPPED, 2, 2), 'andere Sendung trägt alles');
        static::assertSame(ShipmentCancelRules::STAGE_ONLY, ShipmentCancelRules::decide(PositionState::READY_TO_SHIP, 0, 2));
        static::assertSame(ShipmentCancelRules::FINISHED, ShipmentCancelRules::decide(PositionState::DELIVERED, 0, 2));
        static::assertSame(ShipmentCancelRules::FINISHED, ShipmentCancelRules::decide(PositionState::CANCELLED, 0, 2));

        static::assertSame(ShipmentCancelRules::STAGE_OPEN, ShipmentCancelRules::stage(ShipmentCancelRules::REVERT, 0));
        static::assertSame(ShipmentCancelRules::STAGE_PARTIAL, ShipmentCancelRules::stage(ShipmentCancelRules::REVERT, 1));
        static::assertSame(ShipmentCancelRules::STAGE_OPEN, ShipmentCancelRules::stage(ShipmentCancelRules::STAGE_ONLY, 0));
        static::assertSame(null, ShipmentCancelRules::stage(ShipmentCancelRules::KEEP_SHIPPED, 2));
        static::assertSame(null, ShipmentCancelRules::stage(ShipmentCancelRules::FINISHED, 0));

        // der Rückweg ist ein erlaubter Übergang, und die nächste Sendung schaltet von dort wieder um
        $allowed = array_map(static fn (array $t): string => $t[0] . ':' . $t[1], PositionState::transitions());
        static::assertContains(ShipmentCancelRules::ACTION . ':' . PositionState::SHIPPED, $allowed);
        static::assertSame('ship', InternalShipmentRules::action(ShipmentCancelRules::TARGET_STATE));
    }

    public function testTexts(): void
    {
        static::assertSame('Lisa Versand', ShipmentCancelRules::actorName(['type' => 'user', 'name' => 'Lisa Versand']));
        static::assertSame('Automatik', ShipmentCancelRules::actorName(['type' => 'system', 'name' => null]));
        static::assertSame('Automatik', ShipmentCancelRules::actorName(null));
        static::assertSame('Paketschein storniert (TEST-261225-2YLLPN, von Lisa Versand): 2 Stück nicht mehr versendet, noch 0 von 2 in gültigen Sendungen – Position zurück auf „Versandbereit“',
            ShipmentCancelRules::message(ShipmentCancelRules::REVERT, ['TEST-261225-2YLLPN'], 'Lisa Versand', 2, 0, 2, PositionState::SHIPPED));
        static::assertSame('Paketschein storniert (ohne Sendungsnummer, Automatik): 1 Stück nicht mehr versendet, noch 2 von 2 in gültigen Sendungen – Position bleibt „Komplett versendet“',
            ShipmentCancelRules::message(ShipmentCancelRules::KEEP_SHIPPED, [], 'Automatik', 1, 2, 2, PositionState::SHIPPED));
        static::assertSame('Paketschein storniert (A, B)', ShipmentCancelRules::reason(['A', 'B']));
        static::assertSame('Paketschein storniert', ShipmentCancelRules::reason([]));
    }

    /** Einfacher Storno, doppelte Meldung, erneuter Versand (Datenbank und Akte als Attrappen). */
    public function testSimpleCancelAndIdempotent(): void
    {
        [$db, $files, $service] = $this->service();
        $db->positions = [$this->position(PositionState::SHIPPED, 2)];
        $db->events = [json_encode(['eventId' => 'ship1', 'shipmentId' => self::S1, 'quantity' => 2])];

        $result = $service->onCancelled(ShipmentCancelRules::EVENT, $this->payload(self::S1, 2, ['actor' => ['type' => 'user', 'name' => 'Lisa Versand']]));
        static::assertSame(1, $result['reverted']);
        static::assertSame(1, $result['logged']);
        // ohne Flow (keine Kundenmail): Zusatzwert `silent`
        static::assertSame([[self::POSITION, 'move_ready_to_ship', 'Paketschein storniert (TEST-1)', ['silent' => true]]], $files->transitions);
        $log = end($files->logs);
        static::assertSame(ShipmentCancelRules::TYPE, $log['type']);
        static::assertSame(self::S1, $log['payload']['cancelledShipmentId']);
        static::assertSame(2, $log['payload']['cancelledQuantity']);
        static::assertSame(0, $log['payload']['remaining']);
        static::assertSame('Lisa Versand', $log['payload']['actor']);
        static::assertSame(['TEST-1'], $log['payload']['trackingCodes']);
        static::assertSame(self::POSITION, $log['positionId']);

        // dieselbe Meldung noch einmal (auch mit anderer eventId, z. B. aus dem Befehl): nichts
        $db->positions = [$this->position(PositionState::READY_TO_SHIP, 2)];
        $files->transitions = [];
        $again = $service->onCancelled(ShipmentCancelRules::EVENT, $this->payload(self::S1, 2, ['eventId' => 'other']));
        static::assertSame(['reverted' => 0, 'logged' => 0, 'staged' => 0, 'positions' => []], $again);
        static::assertSame([], $files->transitions);

        // erneuter Versand mit neuem Paketschein: die stornierte Menge zählt nicht mehr, also wieder „Komplett versendet“
        $shipped = $service->onShipped('ld_vectura.shipment.shipped', $this->payload(self::S2, 2, ['eventId' => 'ship2']));
        static::assertSame(1, $shipped['switched']);
        static::assertSame([self::POSITION, 'ship', 'Vectura: versendet (label), 2 von 2 Stück'], $files->transitions[0]);
        static::assertSame(false, end($files->logs)['payload']['resumed']);

        // Sendung, in der die Position nie gemeldet war: nichts
        $db->positions = [$this->position(PositionState::SHIPPED, 2)];
        $files->transitions = [];
        static::assertSame(0, $service->onCancelled(ShipmentCancelRules::EVENT, $this->payload('01a2ae10ff167076a95afa50a987a399', 2))['logged']);
        static::assertSame([], $files->transitions);

        // Ausnahmen: eigene Übergabe, Ersatzsendung, anderes Ereignis
        static::assertSame([], $service->onCancelled(ShipmentCancelRules::EVENT, $this->payload(self::S2, 2, ['externalId' => 'ordo:0196:1']))['positions']);
        static::assertSame([], $service->onCancelled(ShipmentCancelRules::EVENT, $this->payload(self::S2, 2, ['complaintId' => '0196000000007000800000000000c0c0']))['positions']);
        static::assertSame([], $service->onCancelled('ld_vectura.shipment.shipped', $this->payload(self::S2, 2))['positions']);
    }

    /** Teillieferung: 3 Stück in zwei Sendungen (1 + 2); wird die zweite storniert, bleibt die Position teilversendet. */
    public function testPartialWithSecondShipment(): void
    {
        [$db, $files, $service] = $this->service();
        $db->positions = [$this->position(PositionState::SHIPPED, 3)];
        $db->events = [
            json_encode(['eventId' => 'a', 'shipmentId' => self::S1, 'quantity' => 1]),
            json_encode(['eventId' => 'b', 'shipmentId' => self::S2, 'quantity' => 2]),
        ];
        $result = $service->onCancelled(ShipmentCancelRules::EVENT, $this->payload(self::S2, 2));
        static::assertSame(1, $result['reverted']);
        static::assertSame(['positionId' => self::POSITION, 'ordoOrderId' => self::ORDER, 'decision' => ShipmentCancelRules::REVERT, 'state' => PositionState::SHIPPED,
            'cancelled' => 2, 'remaining' => 1, 'quantity' => 3, 'stage' => ShipmentCancelRules::STAGE_PARTIAL], $result['positions'][0]);
        static::assertSame('Paketschein storniert (TEST-1, Automatik): 2 Stück nicht mehr versendet, noch 1 von 3 in gültigen Sendungen – Position zurück auf „Versandbereit“',
            end($files->logs)['message']);

        // Mehrmenge: 2 Stück bestellt, je 2 in zwei Sendungen; Storno einer Sendung → andere trägt alles, Status bleibt
        [$db, $files, $service] = $this->service();
        $db->positions = [$this->position(PositionState::SHIPPED, 2)];
        $db->events = [
            json_encode(['eventId' => 'a', 'shipmentId' => self::S1, 'quantity' => 2]),
            json_encode(['eventId' => 'b', 'shipmentId' => self::S2, 'quantity' => 2]),
        ];
        $result = $service->onCancelled(ShipmentCancelRules::EVENT, $this->payload(self::S1, 2));
        static::assertSame(0, $result['reverted']);
        static::assertSame(ShipmentCancelRules::KEEP_SHIPPED, $result['positions'][0]['decision']);
        static::assertSame([], $files->transitions);
        static::assertSame(1, $result['logged'], 'Protokoll trotzdem');

        // Probe (Befehl --dry-run): nichts geschrieben
        [$db, $files, $service] = $this->service();
        $db->positions = [$this->position(PositionState::SHIPPED, 2)];
        $db->events = [json_encode(['eventId' => 'a', 'shipmentId' => self::S1, 'quantity' => 2])];
        $probe = $service->onCancelled(ShipmentCancelRules::EVENT, $this->payload(self::S1, 2), true);
        static::assertSame(ShipmentCancelRules::REVERT, $probe['positions'][0]['decision']);
        static::assertSame([[], []], [$files->transitions, $files->logs]);
    }

    /** Beim erneuten Versand keine zweite Rechnung und keine zweite Rechnungsmail. */
    public function testNoSecondInvoice(): void
    {
        $shipped = [PositionState::SHIPPED, PositionState::SHIPPED];
        static::assertSame(true, ShippingRules::fireFullyShipped($shipped, false), 'erster Versand: Rechnung');
        static::assertSame(false, ShippingRules::fireFullyShipped($shipped, true), 'nach Storno erneut versendet: `order_fully_shipped` steht schon');
        static::assertSame(false, ShippingRules::fireFullyShipped([PositionState::READY_TO_SHIP, PositionState::SHIPPED], false), 'nach Storno: nicht komplett');

        $root = \dirname(__DIR__, 2);
        $shipping = (string) file_get_contents($root . '/src/Core/Ordo/Shipping/ShippingService.php');
        static::assertSame(1, substr_count($shipping, "\$this->hasEvent(\$ordoOrderId, 'order_fully_shipped')"), 'nur einmal je Akte');
        static::assertSame(1, substr_count($shipping, "'Rechnung war schon vorhanden, keine zweite erstellt'"), 'vorhandene Rechnung wird erkannt');
        // Lieferstatus: mit Vectura setzt Ordo ihn nicht (Vectura zieht ihn beim Storno selbst zurück)
        static::assertSame(1, substr_count($shipping, "if (!isset(\$this->bundles['LdVectura'])) {"));
    }

    /** Ohne Mail: Statuswechsel mit `silent` und Stand ohne Flow-Builder-Schnittstelle; Verdrahtung. */
    public function testSilentAndWiring(): void
    {
        $root = \dirname(__DIR__, 2);
        $file = (string) file_get_contents($root . '/src/Service/OrderFileService.php');
        static::assertSame(1, substr_count($file, '$internal = $fromMove || $freeze !== null || $silent;'));
        static::assertSame(1, substr_count($file, '$internal = $silent || !FreezeRules::flowAfterEnd($freeze, $to);'));
        $stage = (string) file_get_contents($root . '/src/Service/StageService.php');
        static::assertSame(1, substr_count($stage, '$flow ? new PositionStageChangedEvent($values, $context) : new PositionStageInternalEvent($values, $context)'));
        if (class_exists(\Shopware\Core\Framework\Event\FlowEventAware::class)) {
            static::assertSame(false, is_subclass_of(\Lohndruckerei\Ordo\Event\PositionStageInternalEvent::class, \Shopware\Core\Framework\Event\FlowEventAware::class));
            static::assertSame(false, is_subclass_of(\Lohndruckerei\Ordo\Event\PositionStateInternalEvent::class, \Shopware\Core\Framework\Event\FlowEventAware::class));
        }
        $subscriber = (string) file_get_contents($root . '/src/Subscriber/InternalShipmentSubscriber.php');
        static::assertSame(1, substr_count($subscriber, '$this->service->onCancelled($key, StageEvents::data($event));'));
        $services = (string) file_get_contents($root . '/src/Resources/config/services.xml');
        static::assertSame(1, substr_count($services, '<service id="Lohndruckerei\\Ordo\\Command\\ShipmentResyncCommand">'));
        $command = (string) file_get_contents($root . '/src/Command/ShipmentResyncCommand.php');
        static::assertSame(1, substr_count($command, "#[AsCommand(name: 'ordo:shipment:resync'"));
        foreach (['de-DE', 'en-GB'] as $locale) {
            $admin = json_decode((string) file_get_contents($root . "/src/Resources/app/administration/src/snippet/$locale.json"), true);
            static::assertSame('string', \gettype($admin['ld-ordo']['events'][ShipmentCancelRules::TYPE] ?? null), $locale);
        }
    }

    /** @return array<string, mixed> */
    private function position(string $state, int $quantity): array
    {
        return ['id' => self::POSITION, 'ordoOrderId' => self::ORDER, 'target' => 'internal', 'hasSupplierOrder' => 0, 'state' => $state, 'quantity' => $quantity, 'stageId' => null];
    }

    /** @return array<string, mixed> */
    private function payload(string $shipmentId, int $quantity, array $extra = []): array
    {
        return $extra + ['eventId' => 'cancel-' . $shipmentId, 'shipmentId' => $shipmentId, 'origin' => 'label', 'externalId' => null,
            'trackingCodes' => ['TEST-1'], 'reasonCode' => 'label_cancelled', 'actor' => ['type' => 'system', 'userId' => null, 'name' => null],
            'lineItems' => [['orderLineItemId' => self::LINE, 'quantity' => $quantity]]];
    }

    /** @return array{0: object, 1: object, 2: \Lohndruckerei\Ordo\Service\InternalShipmentService} */
    private function service(): array
    {
        if (!class_exists(\Doctrine\DBAL\Connection::class) || !class_exists(\Shopware\Core\Framework\Context::class)) {
            static::markTestSkipped('braucht Shopware (DBAL, Context)');
        }
        $db = new class() extends \Doctrine\DBAL\Connection {
            /** @var list<array<string, mixed>> */
            public array $positions = [];
            /** @var list<string> Protokoll `shipment_reported`/`shipment_cancelled` (payload), älteste zuerst */
            public array $events = [];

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
                return false;
            }
        };
        $files = new class($db) extends \Lohndruckerei\Ordo\Service\OrderFileService {
            /** @var list<array<string, mixed>> */
            public array $logs = [];
            /** @var list<array<int, mixed>> */
            public array $transitions = [];

            public function __construct(private readonly object $db)
            {
            }

            public function log(string $ordoOrderId, string $type, ?string $message, ?array $payload, \Shopware\Core\Framework\Context $context, ?string $positionId = null): void
            {
                $this->logs[] = ['type' => $type, 'message' => $message, 'payload' => $payload, 'positionId' => $positionId];
                if (\in_array($type, [InternalShipmentRules::TYPE, ShipmentCancelRules::TYPE], true)) {
                    $this->db->events[] = (string) json_encode($payload);
                }
            }

            public function transitionWithValues(string $positionId, string $action, ?string $reason, \Shopware\Core\Framework\Context $context, array $extra): \Lohndruckerei\Ordo\Core\Ordo\Position\OrdoPositionEntity
            {
                $this->transitions[] = [$positionId, $action, $reason, $extra];

                return new \Lohndruckerei\Ordo\Core\Ordo\Position\OrdoPositionEntity();
            }

            public function transition(string $positionId, string $action, ?string $reason, \Shopware\Core\Framework\Context $context): \Lohndruckerei\Ordo\Core\Ordo\Position\OrdoPositionEntity
            {
                $this->transitions[] = [$positionId, $action, $reason];

                return new \Lohndruckerei\Ordo\Core\Ordo\Position\OrdoPositionEntity();
            }
        };
        $logger = new \Psr\Log\NullLogger();

        return [$db, $files, new \Lohndruckerei\Ordo\Service\InternalShipmentService($db, $files, $logger)];
    }
}
