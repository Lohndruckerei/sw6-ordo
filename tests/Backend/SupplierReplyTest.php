<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Service\PositionState;
use Lohndruckerei\Ordo\Service\SupplierOrderManager;
use Lohndruckerei\Ordo\Service\StageEvents;
use Lohndruckerei\Ordo\Service\SupplierReplyRules;
use Lohndruckerei\Ordo\Service\TaskRules;
use PHPUnit\Framework\TestCase;

/**
 * Antworten der Lieferanten aus LieferLotse 0.19.0 (README „Eingang auswerten“, `SupplierMessageReceivedEvent`).
 */
class SupplierReplyTest extends TestCase
{
    private const SUPPLIER = '0190a1b2c3d4e5f60718293a4b5c6d70';
    private const ORDER = '0190a1b2c3d4e5f60718293a4b5c6d7e';
    private const A = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private const B = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';
    private const C = 'cccccccccccccccccccccccccccccccc';

    /** gespeicherte payload.items der Bestellung 10006-D-100 (Reihenfolge = Position 1, 2, 3) */
    private const PAYLOAD = [
        ['orderLineItemId' => self::A, 'quantity' => 500, 'productNumber' => 'FLY-A5', 'supplierProductNumber' => '124-29.1'],
        ['orderLineItemId' => self::B, 'quantity' => 100, 'productNumber' => 'PLK-A1', 'supplierProductNumber' => null],
        ['orderLineItemId' => self::C, 'quantity' => 1, 'productNumber' => 'BAN-3M', 'supplierProductNumber' => 'B300'],
    ];

    private static function event(array $message, array $overrides = []): object
    {
        $msg = new class($message) {
            public function __construct(private readonly array $data)
            {
            }

            public function toArray(): array
            {
                return $this->data;
            }
        };

        return (object) ($overrides + [
            'messageId' => '0190ffffffffffffffffffffffffffff',
            'supplierId' => strtoupper(self::SUPPLIER),
            'supplierNumber' => 'D-100',
            'orderId' => self::ORDER,
            'orderNumber' => '10006',
            'supplierOrderNumber' => '10006-D-100',
            'interfaceId' => null,
            'fileName' => 'antwort.xml',
            'message' => $msg,
        ]);
    }

    public function testEventIsNormalized(): void
    {
        $reply = SupplierReplyRules::fromEvent(self::event([
            'type' => 'shipment', 'supplierOrderNumber' => '10006-D-100', 'reference' => ' AB-77 ', 'deliveryDate' => '2026-12-10',
            'carrier' => 'DHL', 'trackingCodes' => ['00340434', '00340434', ' ', '00340435'],
            'items' => [['position' => '2', 'productNumber' => null, 'quantity' => '100'], 'kaputt'],
            'errorCode' => null, 'errorText' => null, 'note' => 'Teillieferung', 'price' => 99.5,
        ]));
        static::assertTrue($reply !== null);
        static::assertSame('shipment', $reply['type']);
        static::assertSame(self::SUPPLIER, $reply['supplierId']);
        static::assertSame('10006-D-100', $reply['supplierOrderNumber']);
        static::assertSame('AB-77', $reply['reference']);
        static::assertSame('2026-12-10', $reply['deliveryDate']);
        static::assertSame(['00340434', '00340435'], $reply['trackingCodes']);
        static::assertSame([['position' => 2, 'productNumber' => null, 'quantity' => 100]], $reply['items']);
        static::assertSame(false, \array_key_exists('price', $reply));
    }

    public function testIncompleteEventsAreIgnored(): void
    {
        static::assertSame(null, SupplierReplyRules::fromEvent(self::event(['type' => 'something'])));
        static::assertSame(null, SupplierReplyRules::fromEvent(self::event(['type' => 'confirmation'], ['messageId' => ''])));
        static::assertSame(null, SupplierReplyRules::fromEvent(self::event(['type' => 'confirmation'], ['orderId' => 'kein-uuid'])));
        static::assertSame(null, SupplierReplyRules::fromEvent((object) ['messageId' => 'x']));
        // ohne Nummer am Ereignis gilt die aus der Meldung
        $reply = SupplierReplyRules::fromEvent(self::event(['type' => 'confirmation', 'supplierOrderNumber' => '10006-D-100-2'], ['supplierOrderNumber' => '']));
        static::assertSame('10006-D-100-2', $reply['supplierOrderNumber'] ?? null);
    }

    public function testDeliveryDateOnlyValidDates(): void
    {
        static::assertSame('2026-12-10', SupplierReplyRules::date('2026-12-10'));
        static::assertSame(null, SupplierReplyRules::date('10.12.2026'));
        static::assertSame(null, SupplierReplyRules::date('2026-02-30'));
        static::assertSame(null, SupplierReplyRules::date(null));
    }

    public function testWholeOrderWithoutItems(): void
    {
        static::assertSame(['lineItemIds' => [self::A, self::B, self::C], 'partial' => [], 'unknown' => []],
            SupplierReplyRules::affected([], self::PAYLOAD, []));
        // ohne payload: gespeicherte lineItemIds
        static::assertSame(['lineItemIds' => [self::A, self::B], 'partial' => [], 'unknown' => []],
            SupplierReplyRules::affected([], [], [strtoupper(self::A), self::B]));
    }

    public function testPartialShipmentByPositionAndNumber(): void
    {
        $result = SupplierReplyRules::affected([
            ['position' => 2, 'productNumber' => null, 'quantity' => 100],
            ['position' => null, 'productNumber' => 'b300', 'quantity' => null],
            ['position' => null, 'productNumber' => 'FLY-A5', 'quantity' => 200],
            ['position' => 9, 'productNumber' => null, 'quantity' => 1],
            ['position' => null, 'productNumber' => 'GIBTSNICHT', 'quantity' => 1],
            ['position' => 2, 'productNumber' => null, 'quantity' => 100],
        ], self::PAYLOAD, []);
        static::assertSame([self::B, self::C, self::A], $result['lineItemIds']);
        static::assertSame([self::A], $result['partial'], '200 von 500 = Teilmenge');
        static::assertSame(['Position 9', 'GIBTSNICHT'], $result['unknown']);
    }

    public function testShippableStatesUseExistingTransition(): void
    {
        $ship = array_values(array_filter(PositionState::transitions(), static fn (array $t): bool => $t[0] === 'ship'));
        $from = array_map(static fn (array $t): string => $t[1], $ship);
        foreach (SupplierReplyRules::SHIPPABLE as $state) {
            static::assertContains($state, $from, $state);
        }
        static::assertSame('DHL: 1, 2', SupplierReplyRules::shipmentText('DHL', ['1', '2']));
        static::assertSame('1', SupplierReplyRules::shipmentText(null, ['1']));
        static::assertSame('DHL', SupplierReplyRules::shipmentText('DHL', []));
    }

    public function testConfirmedOrderStaysCancelable(): void
    {
        static::assertTrue(SupplierOrderManager::isCancelable(PositionState::SUPPLIER_ORDERED, 'confirmed', self::A, []));
        static::assertTrue(SupplierOrderManager::isCancelable(PositionState::SUPPLIER_ORDERED, 'sent', self::A, []));
        static::assertSame(false, SupplierOrderManager::isCancelable(PositionState::SUPPLIER_ORDERED, 'failed', self::A, []));
    }

    public function testWiring(): void
    {
        $root = \dirname(__DIR__, 2);
        static::assertSame('Lohndruckerei\LieferLotse\Event\SupplierMessageReceivedEvent', SupplierReplyRules::EVENT);
        $subscriber = (string) file_get_contents($root . '/src/Subscriber/SupplierReplySubscriber.php');
        static::assertSame(0, preg_match('/^use Lohndruckerei\\\\LieferLotse/m', $subscriber), 'keine LieferLotse-Klasse importieren');
        static::assertTrue(str_contains($subscriber, '[SupplierReplyRules::EVENT => \'onReply\']'));

        $definition = (string) file_get_contents($root . '/src/Core/Ordo/SupplierOrder/OrdoSupplierOrderDefinition.php');
        static::assertTrue(str_contains($definition, "public const ACTIVE = [self::STATUS_SENT, self::STATUS_CONFIRMED];"));
        $manager = (string) file_get_contents($root . '/src/Service/SupplierOrderManager.php');
        static::assertSame(0, preg_match('/getStatus\(\) === SupplierOrderDefinition::STATUS_SENT/', $manager), 'bestätigt zählt wie gesendet');

        $migration = (string) file_get_contents($root . '/src/Migration/Migration1795000600SupplierReply.php');
        static::assertTrue(str_contains($migration, 'UNIQUE KEY `uniq.ld_ordo_supplier_reply.message` (`message_id`)'));
        static::assertTrue(str_contains((string) file_get_contents($root . '/src/LdOrdo.php'), "TABLES = ['ld_ordo_supplier_reply', "));
        $service = (string) file_get_contents($root . '/src/Service/SupplierReplyService.php');
        static::assertTrue(str_contains($service, 'INSERT IGNORE INTO `ld_ordo_supplier_reply`'));

        // Ersatzweg kenntlich, schon versendet nur Protokoll, Sendungsnummern nur in Ordo (order_delivery ist Vectura-Sache)
        static::assertTrue(str_contains($service, '$matchedBy = SupplierReplyRules::MATCHED_BY_FALLBACK;'));
        static::assertTrue(str_contains($service, "'matchedBy' => \$order['matchedBy'],"));
        static::assertTrue(str_contains($service, '$already[] = $position[\'id\']; // schon versendet'));
        static::assertSame(0, preg_match('/order_delivery/', (string) preg_replace('~/\*.*?\*/~s', '', $service)), 'keine Shopware-Lieferungen anfassen');
        static::assertSame('Zugeordnet über letzte Bestellung des Lieferanten', SupplierReplyRules::FALLBACK_NOTE);

        $services = (string) file_get_contents($root . '/src/Resources/config/services.xml');
        static::assertTrue(str_contains($services, 'Lohndruckerei\\Ordo\\Subscriber\\SupplierReplySubscriber'));

        foreach (['de-DE', 'en-GB'] as $locale) {
            $snippets = json_decode((string) file_get_contents($root . "/src/Resources/app/administration/src/snippet/$locale.json"), true);
            foreach (['supplier_order_confirmed', 'supplier_order_shipped', 'supplier_order_rejected'] as $key) {
                static::assertArrayHasKey($key, $snippets['ld-ordo']['events'], $locale);
            }
            static::assertArrayHasKey('confirmed', $snippets['ld-ordo']['supplierOrders']['status'], $locale);
        }
    }

    // ------------------------------------------------------------------ Übergabe an Vectura (KONZEPT E27, sendungen.md schema 1)

    private const REPLY_ID = '0190eeeeeeeeeeeeeeeeeeeeeeeeeeee';

    private static function shipmentReply(array $message = []): array
    {
        return SupplierReplyRules::fromEvent(self::event($message + [
            'type' => 'shipment', 'supplierOrderNumber' => '10006-D-100', 'carrier' => 'DHL Paket', 'trackingCodes' => ['00340434'],
            'items' => [['position' => 1, 'quantity' => 200], ['position' => 2]],
        ]));
    }

    public function testHandoverInputFromContract(): void
    {
        $reply = self::shipmentReply();
        $matched = SupplierReplyRules::matchItems($reply['items'], self::PAYLOAD, []);
        static::assertSame([self::A => 200, self::B => null], $matched['quantities']);
        static::assertSame([self::A], $matched['partial']);
        static::assertSame(['lineItemIds' => [self::A, self::B], 'partial' => [self::A], 'unknown' => []], SupplierReplyRules::affected($reply['items'], self::PAYLOAD, []), 'affected() unverändert');

        $input = SupplierReplyRules::handoverInput($reply, $matched, strtoupper(self::REPLY_ID), new \DateTimeImmutable('2026-12-03T15:00:00+00:00'));
        static::assertSame([
            'orderId' => self::ORDER,
            'lineItems' => [['orderLineItemId' => self::A, 'quantity' => 200], ['orderLineItemId' => self::B, 'quantity' => null]],
            'carrierKey' => 'dhl',
            'trackingCodes' => ['00340434'],
            'source' => 'supplier',
            'sourceKey' => self::SUPPLIER,
            'externalId' => 'ordo:' . self::REPLY_ID,
            'occurredAt' => '2026-12-03T15:00:00+00:00',
            'actor' => ['type' => 'integration', 'name' => 'Ordo'],
        ], $input, 'Felder laut Vertrag 1.');

        $whole = SupplierReplyRules::matchItems([], self::PAYLOAD, []);
        static::assertSame([self::A => null, self::B => null, self::C => null], $whole['quantities'], 'ohne items: ganze offene Menge');
        $spedition = SupplierReplyRules::handoverInput(self::shipmentReply(['carrier' => 'Spedition Müller', 'trackingCodes' => []]), $whole, self::REPLY_ID, new \DateTimeImmutable());
        static::assertSame([], $spedition['trackingCodes'], 'trackingCodes darf leer sein');
        static::assertSame(null, $spedition['carrierKey'], 'unbekannt → null, Vectura erkennt an der Nummer');
        static::assertSame(null, SupplierReplyRules::handoverInput($reply, ['lineItemIds' => [], 'quantities' => []], self::REPLY_ID, new \DateTimeImmutable()), 'nichts zugeordnet: keine Übergabe');

        foreach (['DHL' => 'dhl', 'Deutsche Post' => 'dhl', 'dpd' => 'dpd', 'GLS Germany' => 'gls', 'UPS Standard' => 'ups', 'Hermes' => 'hermes', 'FedEx' => 'fedex', 'TNT' => 'tnt', 'Groups' => null, null => null] as $text => $key) {
            static::assertSame($key, SupplierReplyRules::carrierKey($text === '' ? null : (string) $text), 'Spediteur ' . $text);
        }
        static::assertSame('Mehrmenge: 550 statt 500; Sendungsnummer X1 ungültig, übersprungen; Versanddienst zu 123 nicht erkannt; neu', SupplierReplyRules::warningText([
            ['code' => 'quantity_exceeded', 'orderLineItemId' => self::A, 'ordered' => 500, 'reported' => 550],
            ['code' => 'tracking_code_invalid', 'trackingCode' => 'X1'],
            ['code' => 'carrier_unknown', 'trackingCode' => '123'],
            ['code' => 'neu'], 'kaputt',
        ]));
        static::assertSame(TaskRules::SHIPMENT_HANDOVER_FAILED, 'shipment_handover_failed');
        static::assertSame('service', TaskRules::area(TaskRules::SHIPMENT_HANDOVER_FAILED));
    }

    /** `ld_vectura.shipment.shipped` mit `externalId` `ordo:…`: kein zweiter Stand (Status setzt Ordo bei Vectura-Ereignissen nie). */
    public function testOwnHandoverSetsNoSecondStage(): void
    {
        $payload = ['schema' => 1, 'eventId' => '0196000000007000800000000000aa09', 'key' => 'ld_vectura.shipment.shipped', 'orderId' => self::ORDER,
            'lineItems' => [['orderLineItemId' => self::A, 'quantity' => 200]], 'trackingCodes' => ['00340434'], 'trackingUrls' => ['https://dhl.test/00340434'],
            'occurredAt' => '2026-12-03T15:00:00+00:00', 'origin' => 'supplier_message', 'externalId' => 'ordo:' . self::REPLY_ID,
            'actorType' => 'integration', 'actorUserId' => null, 'actorName' => 'Ordo', 'reasonCode' => null, 'reason' => null, 'customerActionRequired' => null];
        $event = static fn (array $p): object => new class($p) {
            public function __construct(private readonly array $p)
            {
            }

            public function getKey(): string
            {
                return $this->p['key'];
            }

            public function getPayload(): array
            {
                return $this->p;
            }
        };
        static::assertSame(null, StageEvents::read(StageEvents::VECTURA_EVENT_CLASS, $event($payload)), 'eigene Übergabe');
        static::assertSame(null, StageEvents::read('ld_vectura.shipment.shipped', $event($payload)), 'auch das Flow-Ereignis');
        static::assertTrue(SupplierReplyRules::isOwnHandover('ordo:x'));
        static::assertSame(false, SupplierReplyRules::isOwnHandover('opus:label'));
        static::assertSame(false, SupplierReplyRules::isOwnHandover(null));
        $label = StageEvents::read(StageEvents::VECTURA_EVENT_CLASS, $event(['externalId' => null, 'origin' => 'label'] + $payload));
        static::assertSame('ld_vectura.shipment.shipped', $label['eventName'], 'Paketschein über Opus: Stand wie bisher');
        static::assertSame(['00340434'], $label['meta']['trackingCodes']);
    }

    /** Dienst mit nachgebautem Vectura: Antwort, Warnungen, ShipmentException; ohne Vectura nichts. */
    public function testHandoverWithFakeVectura(): void
    {
        if (!class_exists(\Shopware\Core\Framework\Context::class)) {
            static::markTestSkipped('braucht Shopware (Context)');
        }
        $files = new class extends \Lohndruckerei\Ordo\Service\OrderFileService {
            public array $entries = [];

            public function __construct()
            {
            }

            public function log(string $ordoOrderId, string $type, ?string $message, ?array $payload, \Shopware\Core\Framework\Context $context, ?string $positionId = null): void
            {
                $this->entries[] = ['type' => $type, 'message' => $message, 'payload' => $payload];
            }
        };
        $taskService = new class extends \Lohndruckerei\Ordo\Service\TaskService {
            public array $entries = [];

            public function __construct()
            {
            }

            public function raise(string $type, string $ordoOrderId, ?string $positionId, string $source, ?string $sourceRef, array $data = [], ?string $supplierId = null, ?string $message = null): ?string
            {
                $this->entries[] = ['raise', $type, $sourceRef, $supplierId, $data];

                return 'task';
            }

            public function resolve(string $type, string $ordoOrderId, ?string $positionId, string $reason, ?string $supplierId = null): int
            {
                $this->entries[] = ['resolve', $type, $supplierId];

                return 0;
            }
        };
        $vectura = new class {
            public array $calls = [];
            public ?\Throwable $fail = null;
            public array $answer = [];

            public function registerExternal(array $input, \Shopware\Core\Framework\Context $context): array
            {
                $this->calls[] = $input;
                if ($this->fail !== null) {
                    throw $this->fail;
                }

                return $this->answer;
            }
        };
        $make = static function (?object $vectura) use ($files, $taskService): object {
            $service = (new \ReflectionClass(\Lohndruckerei\Ordo\Service\SupplierReplyService::class))->newInstanceWithoutConstructor();
            (function () use ($files, $taskService, $vectura): void {
                $this->orderFileService = $files;
                $this->tasks = $taskService;
                $this->logger = new \Psr\Log\NullLogger();
                $this->vecturaShipments = $vectura;
            })->call($service);

            return $service;
        };
        $handOver = static fn (object $service, array $reply, array $matched) => (new \ReflectionMethod($service, 'handOver'))->invoke($service,
            ['ordoOrderId' => self::ORDER, 'id' => self::C, 'number' => '10006-D-100', 'supplierName' => 'Druckerei D', 'matchedBy' => 'number'], $reply, $matched, self::REPLY_ID);
        $reply = self::shipmentReply();
        $matched = SupplierReplyRules::matchItems($reply['items'], self::PAYLOAD, []);

        static::assertSame(null, $handOver($make(null), $reply, $matched), 'ohne Vectura: nichts');
        static::assertSame([], $files->entries);

        $vectura->answer = ['shipmentId' => 'ABCDEF00000000000000000000000001', 'orderDeliveryId' => 'x', 'groupKey' => 'supplier', 'carrierKey' => 'dhl',
            'trackingCodes' => ['00340434'], 'trackingUrls' => ['https://dhl.test/00340434'], 'created' => true,
            'warnings' => [['code' => 'quantity_exceeded', 'orderLineItemId' => self::A, 'ordered' => 500, 'reported' => 550]]];
        $result = $handOver($make($vectura), $reply, $matched);
        static::assertSame('ordo:' . self::REPLY_ID, $vectura->calls[0]['externalId']);
        static::assertSame(['status' => 'registered', 'externalId' => 'ordo:' . self::REPLY_ID, 'shipmentId' => 'abcdef00000000000000000000000001',
            'trackingUrls' => ['https://dhl.test/00340434'], 'created' => true, 'warnings' => $vectura->answer['warnings']], $result);
        static::assertSame('vectura_shipment_warnings', $files->entries[0]['type'], 'Warnungen ins Protokoll');
        static::assertSame('Vectura zu 10006-D-100: Mehrmenge: 550 statt 500', $files->entries[0]['message']);
        static::assertSame(['resolve', TaskRules::SHIPMENT_HANDOVER_FAILED, self::SUPPLIER], $taskService->entries[0]);

        $files->entries = [];
        $taskService->entries = [];
        $vectura->answer = ['shipmentId' => 'abcdef00000000000000000000000001', 'trackingUrls' => [], 'created' => false, 'warnings' => []];
        $again = $handOver($make($vectura), $reply, $matched);
        static::assertSame(false, $again['created'], 'gleiche externalId: dieselbe Sendung');
        static::assertSame([], $files->entries, 'ohne Warnungen kein Eintrag');

        $files->entries = [];
        $taskService->entries = [];
        $vectura->fail = new class('Die Bestellung hat keine Lieferung.') extends \RuntimeException {
            public function getErrorCode(): string
            {
                return 'delivery_not_found';
            }
        };
        $failed = $handOver($make($vectura), $reply, $matched);
        static::assertSame(['status' => 'failed', 'externalId' => 'ordo:' . self::REPLY_ID, 'errorCode' => 'delivery_not_found', 'error' => 'Die Bestellung hat keine Lieferung.'], $failed);
        static::assertSame('vectura_shipment_failed', $files->entries[0]['type']);
        static::assertSame('delivery_not_found', $files->entries[0]['payload']['errorCode']);
        static::assertSame(['raise', TaskRules::SHIPMENT_HANDOVER_FAILED, self::REPLY_ID, self::SUPPLIER], \array_slice($taskService->entries[0], 0, 4), 'Aufgabe für den Kundenservice');
        static::assertSame('delivery_not_found', $taskService->entries[0][4]['errorCode']);

        $files->entries = [];
        $vectura->fail = new \LogicException('kaputt');
        static::assertSame('error', $handOver($make($vectura), $reply, $matched)['errorCode'], 'fremde Ausnahme: Code error');
    }

    public function testHandoverWiring(): void
    {
        $root = \dirname(__DIR__, 2);
        $services = (string) file_get_contents($root . '/src/Resources/config/services.xml');
        static::assertTrue(str_contains($services, '<argument type="service" id="Lohndruckerei\\Vectura\\Service\\ShipmentService" on-invalid="null"/>'), 'Vectura lose');
        $service = (string) file_get_contents($root . '/src/Service/SupplierReplyService.php');
        static::assertSame(0, preg_match('/^use Lohndruckerei\\\\Vectura/m', $service), 'keine Vectura-Klasse importieren');
        static::assertTrue(strpos($service, '$handover = $this->handOver(') > strpos($service, "->transition(\$position['id'], 'ship'"), 'erst Ordos Übernahme, dann Vectura');
        foreach (['de-DE', 'en-GB'] as $locale) {
            $snippets = json_decode((string) file_get_contents($root . "/src/Resources/app/administration/src/snippet/$locale.json"), true);
            static::assertArrayHasKey('shipment_handover_failed', $snippets['ld-ordo']['tasks']['types'], $locale);
            static::assertArrayHasKey('vectura_shipment_failed', $snippets['ld-ordo']['events'], $locale);
            static::assertArrayHasKey('vectura_shipment_warnings', $snippets['ld-ordo']['events'], $locale);
        }
    }
}
