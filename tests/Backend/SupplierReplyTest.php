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
        static::assertSame([['position' => 2, 'productNumber' => null, 'quantity' => 100, 'trackingCodes' => [], 'supplierReference' => null, 'positionReference' => null, 'orderLineItemId' => null]], $reply['items'], 'ohne eigene Nummern: leere Liste, ohne Auftragsnummer null');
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
        static::assertSame(1, preg_match("/TABLES = \\[[^\\]]*'ld_ordo_supplier_reply'[^\\]]*'ld_ordo_supplier_order'/", (string) file_get_contents($root . '/src/LdOrdo.php')), 'ld_ordo_supplier_reply vor ld_ordo_supplier_order');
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
            'carrierName' => 'DHL Paket',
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
        // Vectura-Vertrag 1.1: carrierName immer, wenn gemeldet (getrimmt, leer → null, höchstens 100 Zeichen)
        static::assertSame('Spedition Müller', $spedition['carrierName'], 'unbekannter Spediteur als Text');
        static::assertSame('dhl', $input['carrierKey'], 'neben erkanntem carrierKey');
        static::assertSame('DHL Paket', $input['carrierName'], 'carrierName auch neben carrierKey');
        $name = static fn (mixed $carrier): mixed => SupplierReplyRules::handoverInput(self::shipmentReply(['carrier' => $carrier]), $whole, self::REPLY_ID, new \DateTimeImmutable())['carrierName'];
        static::assertSame('Spedition Müller', $name('  Spedition Müller  '), 'getrimmt');
        static::assertSame(null, $name('   '), 'leer → null');
        static::assertSame(null, $name(''), 'leer → null');
        static::assertSame(null, $name(null), 'ohne carrier');
        static::assertSame(str_repeat('ä', 100), $name(str_repeat('ä', 120)), 'über 100 Zeichen gekürzt (Zeichen, nicht Bytes)');
        static::assertSame(str_repeat('x', 100), $name(str_repeat('x', 100)), 'genau 100 bleibt');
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
        static::assertSame('Wiederholte Versandmeldung: Sendung schon vorhanden (Sendungsnummer 00340434), keine neue Sendung und keine Mail.', SupplierReplyRules::warningText([
            ['code' => 'duplicate_tracking', 'shipmentId' => 'x', 'externalId' => 'ordo:1', 'trackingCodes' => ['00340434'], 'addedLineItems' => []],
        ]), 'Wiederholung ohne Nachtrag');
        static::assertSame('Wiederholte Versandmeldung: Sendung schon vorhanden (Sendungsnummern A1, B2), keine neue Sendung und keine Mail. 2 Positionen ergänzt.', SupplierReplyRules::warningText([
            ['code' => 'duplicate_tracking', 'shipmentId' => 'x', 'externalId' => null, 'trackingCodes' => ['A1', 'B2'],
                'addedLineItems' => [['orderLineItemId' => self::A, 'quantity' => null], ['orderLineItemId' => self::B, 'quantity' => 5]]],
        ]), 'Wiederholung mit Nachtrag');
        static::assertSame('Wiederholte Versandmeldung: Sendung schon vorhanden, keine neue Sendung und keine Mail.', SupplierReplyRules::warningText([['code' => 'duplicate_tracking']]), 'Felder fehlen: kein Fehler');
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

            public function raise(string $type, string $ordoOrderId, ?string $positionId, string $source, ?string $sourceRef, array $data = [], ?string $supplierId = null, ?string $message = null, ?string $dedupeKey = null): ?string
            {
                $this->entries[] = ['raise', $type, $sourceRef, $supplierId, $data];

                return 'task';
            }

            public function resolve(string $type, string $ordoOrderId, ?string $positionId, string $reason, ?string $supplierId = null, ?string $dedupeKey = null): int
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
            ['ordoOrderId' => self::ORDER, 'id' => self::C, 'number' => '10006-D-100', 'supplierName' => 'Druckerei D', 'matchedBy' => 'number'], $reply, $matched,
            SupplierReplyRules::shipmentGroups($reply, $matched), self::REPLY_ID);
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
            'shipmentIds' => ['abcdef00000000000000000000000001'], 'trackingUrls' => ['https://dhl.test/00340434'], 'created' => true,
            'warnings' => $vectura->answer['warnings']], array_diff_key($result, ['shipments' => true]));
        static::assertSame(1, \count($result['shipments']), 'ohne eigene Nummern: eine Sendung (Regel 1)');
        static::assertSame(null, $result['shipments'][0]['n']);
        static::assertSame('vectura_shipment_warnings', $files->entries[0]['type'], 'Warnungen ins Protokoll');
        static::assertSame('Vectura zu 10006-D-100: Mehrmenge: 550 statt 500', $files->entries[0]['message']);
        static::assertSame(['resolve', TaskRules::SHIPMENT_HANDOVER_FAILED, self::SUPPLIER], $taskService->entries[0]);

        $files->entries = [];
        $taskService->entries = [];
        $vectura->answer = ['shipmentId' => 'abcdef00000000000000000000000001', 'trackingUrls' => [], 'created' => false, 'warnings' => []];
        $again = $handOver($make($vectura), $reply, $matched);
        static::assertSame(false, $again['created'], 'gleiche externalId: dieselbe Sendung');
        static::assertSame([], $files->entries, 'ohne Warnungen kein Eintrag');

        // Vectura sendungen.md 5.3 Fall 2: dieselben Nummern schon in einer Sendung (andere externalId), Positionen nachgetragen
        $files->entries = [];
        $taskService->entries = [];
        $duplicate = ['code' => 'duplicate_tracking', 'shipmentId' => 'abcdef00000000000000000000000001', 'externalId' => 'manual:1',
            'trackingCodes' => ['00340434'], 'addedLineItems' => [['orderLineItemId' => self::B, 'quantity' => 250]]];
        $vectura->answer = ['shipmentId' => 'abcdef00000000000000000000000001', 'trackingUrls' => ['https://dhl.test/00340434'], 'created' => false, 'warnings' => [$duplicate]];
        $repeated = $handOver($make($vectura), $reply, $matched);
        static::assertSame('registered', $repeated['status'], 'Wiederholung: Übergabe gilt als übergeben');
        static::assertSame(false, $repeated['created']);
        static::assertSame(['abcdef00000000000000000000000001'], $repeated['shipmentIds']);
        static::assertSame([$duplicate], $repeated['warnings']);
        static::assertSame(['resolve', TaskRules::SHIPMENT_HANDOVER_FAILED, self::SUPPLIER], $taskService->entries[0], 'keine Aufgabe, nur erledigen');
        static::assertSame(1, \count($taskService->entries));
        static::assertSame('vectura_shipment_warnings', $files->entries[0]['type']);
        static::assertSame('Vectura zu 10006-D-100: Wiederholte Versandmeldung: Sendung schon vorhanden (Sendungsnummer 00340434), keine neue Sendung und keine Mail. 1 Position ergänzt.',
            $files->entries[0]['message']);
        static::assertSame(false, \array_key_exists('notifyCustomer', $vectura->calls[\count($vectura->calls) - 1]), 'notifyCustomer setzt Ordo nicht (Vorgabe bei supplier)');

        $files->entries = [];
        $taskService->entries = [];
        $vectura->fail = new class('Die Bestellung hat keine Lieferung.') extends \RuntimeException {
            public function getErrorCode(): string
            {
                return 'delivery_not_found';
            }
        };
        $failed = $handOver($make($vectura), $reply, $matched);
        static::assertSame(['status' => 'failed', 'externalId' => 'ordo:' . self::REPLY_ID, 'errorCode' => 'delivery_not_found', 'error' => 'Die Bestellung hat keine Lieferung.'],
            array_diff_key($failed, ['shipments' => true]));
        static::assertSame('vectura_shipment_failed', $files->entries[0]['type']);
        static::assertSame('delivery_not_found', $files->entries[0]['payload']['errorCode']);
        static::assertSame(['raise', TaskRules::SHIPMENT_HANDOVER_FAILED, self::REPLY_ID, self::SUPPLIER], \array_slice($taskService->entries[0], 0, 4), 'Aufgabe für den Kundenservice');
        static::assertSame('delivery_not_found', $taskService->entries[0][4]['errorCode']);

        $files->entries = [];
        $vectura->fail = new \LogicException('kaputt');
        static::assertSame('error', $handOver($make($vectura), $reply, $matched)['errorCode'], 'fremde Ausnahme: Code error');
    }

    /** Admin-API 0.8 (LieferLotse 0.20.2): Sendungen je Position aus `items[].trackingCodes`. */
    public function testShipmentGroupsPerPosition(): void
    {
        $reply = self::shipmentReply([
            'trackingCodes' => ['P1', 'P2', 'P3', 'X9'],
            'items' => [
                ['position' => 1, 'quantity' => 500, 'trackingCodes' => ['P1', 'P2']],
                ['position' => 2, 'quantity' => 100, 'trackingCodes' => []],
                ['position' => 3, 'quantity' => 1, 'trackingCodes' => ['P2', 'P1']],
                ['position' => 9, 'quantity' => 1, 'trackingCodes' => ['P3']],
            ],
        ]);
        static::assertSame(['P1', 'P2'], $reply['items'][0]['trackingCodes']);
        $matched = SupplierReplyRules::matchItems($reply['items'], self::PAYLOAD, []);
        static::assertSame([self::A => ['P1', 'P2'], self::B => [], self::C => ['P2', 'P1']], $matched['codes']);

        $groups = SupplierReplyRules::shipmentGroups($reply, $matched);
        static::assertSame([
            ['n' => 1, 'lineItemIds' => [self::A, self::C], 'trackingCodes' => ['P1', 'P2']],
            // Rest: Nummern der Meldung ohne alle items[].trackingCodes (auch Position 9, nicht zugeordnet)
            ['n' => 2, 'lineItemIds' => [self::B], 'trackingCodes' => ['X9']],
        ], $groups, 'gleiche Nummernliste = eine Sendung, Rest als weitere');
        static::assertSame($groups, SupplierReplyRules::shipmentGroups($reply, SupplierReplyRules::matchItems($reply['items'], self::PAYLOAD, [])), 'stabil');
        static::assertSame([self::A => ['P1', 'P2'], self::C => ['P1', 'P2'], self::B => ['X9']], SupplierReplyRules::lineItemTracking($groups));

        $now = new \DateTimeImmutable('2026-12-04T10:00:00+00:00');
        $first = SupplierReplyRules::handoverInput($reply, $matched, self::REPLY_ID, $now, $groups[0]);
        static::assertSame('ordo:' . self::REPLY_ID . ':1', $first['externalId']);
        static::assertSame([['orderLineItemId' => self::A, 'quantity' => 500], ['orderLineItemId' => self::C, 'quantity' => 1]], $first['lineItems']);
        static::assertSame(['P1', 'P2'], $first['trackingCodes']);
        static::assertSame('ordo:' . self::REPLY_ID . ':2', SupplierReplyRules::handoverInput($reply, $matched, self::REPLY_ID, $now, $groups[1])['externalId']);

        // Rest ohne übrige Nummer: Sendung ohne Nummer
        $noRest = self::shipmentReply(['trackingCodes' => ['P1'], 'items' => [['position' => 1, 'trackingCodes' => ['P1']], ['position' => 2, 'trackingCodes' => []]]]);
        $groups = SupplierReplyRules::shipmentGroups($noRest, SupplierReplyRules::matchItems($noRest['items'], self::PAYLOAD, []));
        static::assertSame([['n' => 1, 'lineItemIds' => [self::A], 'trackingCodes' => ['P1']], ['n' => 2, 'lineItemIds' => [self::B], 'trackingCodes' => []]], $groups);

        // jede Position eigene Nummern: n in der Reihenfolge der items, kein Rest
        $each = self::shipmentReply(['trackingCodes' => ['P1', 'P2'], 'items' => [['position' => 2, 'trackingCodes' => ['P2']], ['position' => 1, 'trackingCodes' => ['P1']]]]);
        $groups = SupplierReplyRules::shipmentGroups($each, SupplierReplyRules::matchItems($each['items'], self::PAYLOAD, []));
        static::assertSame([['n' => 1, 'lineItemIds' => [self::B], 'trackingCodes' => ['P2']], ['n' => 2, 'lineItemIds' => [self::A], 'trackingCodes' => ['P1']]], $groups);

        // keine eigenen Nummern (auch ohne items): wie bisher eine Sendung mit allen Nummern, externalId ohne :n
        $plain = self::shipmentReply();
        $groups = SupplierReplyRules::shipmentGroups($plain, SupplierReplyRules::matchItems($plain['items'], self::PAYLOAD, []));
        static::assertSame([['n' => null, 'lineItemIds' => [self::A, self::B], 'trackingCodes' => ['00340434']]], $groups);
        static::assertSame('ordo:' . self::REPLY_ID, SupplierReplyRules::handoverInput($plain, SupplierReplyRules::matchItems($plain['items'], self::PAYLOAD, []), self::REPLY_ID, $now, $groups[0])['externalId']);
        $whole = self::shipmentReply(['items' => []]);
        static::assertSame([['n' => null, 'lineItemIds' => [self::A, self::B, self::C], 'trackingCodes' => ['00340434']]],
            SupplierReplyRules::shipmentGroups($whole, SupplierReplyRules::matchItems([], self::PAYLOAD, [])));
        static::assertSame([], SupplierReplyRules::shipmentGroups($plain, ['lineItemIds' => [], 'codes' => []]), 'nichts zugeordnet');
    }

    /** Mehrere Sendungen: je Sendung ein Aufruf, Aufgabe erledigt sich erst, wenn alle übergeben sind. */
    public function testHandoverPerShipment(): void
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
                $this->entries[] = ['type' => $type, 'payload' => $payload];
            }
        };
        $taskService = new class extends \Lohndruckerei\Ordo\Service\TaskService {
            public array $entries = [];

            public function __construct()
            {
            }

            public function raise(string $type, string $ordoOrderId, ?string $positionId, string $source, ?string $sourceRef, array $data = [], ?string $supplierId = null, ?string $message = null, ?string $dedupeKey = null): ?string
            {
                $this->entries[] = ['raise', $data];

                return 'task';
            }

            public function resolve(string $type, string $ordoOrderId, ?string $positionId, string $reason, ?string $supplierId = null, ?string $dedupeKey = null): int
            {
                $this->entries[] = ['resolve'];

                return 0;
            }
        };
        $vectura = new class {
            public array $calls = [];
            /** externalIds, die scheitern */
            public array $fail = [];

            public function registerExternal(array $input, \Shopware\Core\Framework\Context $context): array
            {
                $this->calls[] = $input['externalId'];
                if (\in_array($input['externalId'], $this->fail, true)) {
                    throw new \RuntimeException('Lieferung fehlt');
                }
                $n = \count($this->calls);

                return ['shipmentId' => str_repeat((string) $n, 32), 'trackingUrls' => array_map(static fn (string $c): string => 'https://t.test/' . $c, $input['trackingCodes']),
                    'created' => true, 'warnings' => []];
            }
        };
        $service = (new \ReflectionClass(\Lohndruckerei\Ordo\Service\SupplierReplyService::class))->newInstanceWithoutConstructor();
        (function () use ($files, $taskService, $vectura): void {
            $this->orderFileService = $files;
            $this->tasks = $taskService;
            $this->logger = new \Psr\Log\NullLogger();
            $this->vecturaShipments = $vectura;
        })->call($service);
        $reply = self::shipmentReply(['trackingCodes' => ['P1', 'P2', 'R1'], 'items' => [
            ['position' => 1, 'trackingCodes' => ['P1']], ['position' => 2, 'trackingCodes' => ['P2']], ['position' => 3, 'trackingCodes' => []],
        ]]);
        $matched = SupplierReplyRules::matchItems($reply['items'], self::PAYLOAD, []);
        $run = static fn () => (new \ReflectionMethod($service, 'handOver'))->invoke($service,
            ['ordoOrderId' => self::ORDER, 'id' => self::C, 'number' => '10006-D-100', 'supplierName' => 'Druckerei D', 'matchedBy' => 'number'], $reply, $matched,
            SupplierReplyRules::shipmentGroups($reply, $matched), self::REPLY_ID);

        $result = $run();
        $id = 'ordo:' . self::REPLY_ID;
        static::assertSame([$id . ':1', $id . ':2', $id . ':3'], $vectura->calls);
        static::assertSame('registered', $result['status']);
        static::assertSame([str_repeat('1', 32), str_repeat('2', 32), str_repeat('3', 32)], $result['shipmentIds'], 'alle shipmentIds');
        static::assertSame(['https://t.test/P1', 'https://t.test/P2', 'https://t.test/R1'], $result['trackingUrls'], 'alle trackingUrls');
        static::assertSame([['resolve']], $taskService->entries, 'alle übergeben: Aufgabe erledigt');

        // eine Sendung scheitert: Fehler ins Protokoll, Aufgabe offen (nicht erledigt), Rest übergeben
        $vectura->calls = [];
        $vectura->fail = [$id . ':2'];
        $taskService->entries = [];
        $files->entries = [];
        $result = $run();
        static::assertSame('partial', $result['status']);
        static::assertSame([$id . ':1', $id . ':3'], array_column(array_filter($result['shipments'], static fn (array $s): bool => $s['status'] === 'registered'), 'externalId'));
        static::assertSame(['vectura_shipment_failed'], array_column($files->entries, 'type'));
        static::assertSame($id . ':2', $files->entries[0]['payload']['externalId']);
        static::assertSame([self::B], $files->entries[0]['payload']['lineItemIds']);
        static::assertSame(1, \count($taskService->entries));
        static::assertSame('raise', $taskService->entries[0][0], 'nicht erledigt, solange eine Sendung fehlt');
        static::assertSame([$id . ':2'], $taskService->entries[0][1]['externalIds']);

        // alle scheitern
        $vectura->fail = [$id . ':1', $id . ':2', $id . ':3'];
        $taskService->entries = [];
        static::assertSame('failed', $run()['status']);
        static::assertSame('raise', $taskService->entries[0][0]);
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

    /** 24 a (KONZEPT E34): Teilmengen über alle Versandmeldungen zusammenzählen. */
    public function testShipQuantityAcrossMessages(): void
    {
        $ordered = PositionState::SUPPLIER_ORDERED;
        // 250 + 250 von 500 → Versendet
        $first = SupplierReplyRules::shipQuantity($ordered, 250, 500, 0);
        static::assertSame(['quantity' => 250, 'total' => 250, 'reported' => 250, 'excess' => 0, 'positionQuantity' => 500, 'decision' => SupplierReplyRules::SHIP_PARTIAL, 'parcel' => false, 'resumed' => false], $first);
        static::assertSame(SupplierReplyRules::SHIP, SupplierReplyRules::shipQuantity($ordered, 250, 500, 250)['decision']);
        // 250 + 300 von 500 → Versendet, Mehrmenge
        $over = SupplierReplyRules::shipQuantity($ordered, 300, 500, 250);
        static::assertSame(['quantity' => 300, 'total' => 500, 'reported' => 550, 'excess' => 50, 'positionQuantity' => 500, 'decision' => SupplierReplyRules::SHIP, 'parcel' => false, 'resumed' => false], $over);
        static::assertSame('Mehrmenge gemeldet (550 statt 500)', SupplierReplyRules::excessNote($over));
        static::assertSame(null, SupplierReplyRules::excessNote($first));
        // Teilmenge, danach ohne Menge → ganze offene Menge
        static::assertSame(['quantity' => 250, 'total' => 500, 'reported' => 500, 'excess' => 0, 'positionQuantity' => 500, 'decision' => SupplierReplyRules::SHIP, 'parcel' => false, 'resumed' => false],
            SupplierReplyRules::shipQuantity($ordered, null, 500, 250));
        // ohne Menge, erste Meldung: ganze Position (unverändert)
        static::assertSame(SupplierReplyRules::SHIP, SupplierReplyRules::shipQuantity(PositionState::READY_TO_SHIP, null, 500, 0)['decision']);
        // schon versendet: nur Protokoll, auch mit Teilmenge
        static::assertSame(SupplierReplyRules::SHIP_ALREADY, SupplierReplyRules::shipQuantity(PositionState::SHIPPED, 10, 500, 0)['decision']);
        static::assertSame(SupplierReplyRules::SHIP_ALREADY, SupplierReplyRules::shipQuantity(PositionState::DELIVERED, null, 500, 0)['decision']);
        // ganze Menge, aber Status passt nicht (z. B. angehalten)
        static::assertSame(SupplierReplyRules::SHIP_SKIPPED, SupplierReplyRules::shipQuantity(PositionState::ON_HOLD, 500, 500, 0)['decision']);

        // frühere Meldungen: dieselbe messageId nur einmal, die laufende zählt nicht, alte Einträge ohne Mengen = 0
        $a = strtoupper(self::A);
        $payloads = [
            ['messageId' => 'm1', 'lineItemQuantities' => [$a => ['quantity' => 250], self::B => ['quantity' => 40]]],
            ['messageId' => 'm1', 'lineItemQuantities' => [self::A => ['quantity' => 250]]],
            ['messageId' => 'm2', 'lineItemQuantities' => [self::A => ['quantity' => 100]]],
            ['messageId' => 'alt', 'positions' => 1],
            ['messageId' => 'm3', 'lineItemQuantities' => [self::A => ['quantity' => 999]]],
        ];
        static::assertSame([self::A => 350, self::B => 40], SupplierReplyRules::earlierQuantities($payloads, 'm3'));
        static::assertSame([self::A => 1349, self::B => 40], SupplierReplyRules::earlierQuantities($payloads, null));

        // bestellte Menge je Bestellposition aus dem payload
        static::assertSame([self::A => 500, self::B => 100, self::C => 1], SupplierReplyRules::matchItems([], self::PAYLOAD, [])['ordered']);
        static::assertSame([self::A => 500, self::B => 100, self::C => 1], SupplierReplyRules::matchItems(self::shipmentReply()['items'], self::PAYLOAD, [])['ordered']);
    }

    /** F25 a (Vertrag 1.7): weiteres Paket ohne Menge nur ins Protokoll; nach dem Zurücksetzen schließt die nächste Meldung ab. */
    public function testFurtherParcelAndResume(): void
    {
        // versendet (500 von 500), weiteres Paket ohne Menge: 0, keine Mehrmenge, nur Protokoll
        static::assertSame(['quantity' => 0, 'total' => 500, 'reported' => 500, 'excess' => 0, 'positionQuantity' => 500,
            'decision' => SupplierReplyRules::SHIP_ALREADY, 'parcel' => true, 'resumed' => false],
            SupplierReplyRules::shipQuantity(PositionState::SHIPPED, null, 500, 500));
        // auch von Hand versendet ohne frühere Mengen: zählt nichts dazu
        static::assertSame([0, 0, true], array_values(array_intersect_key(SupplierReplyRules::shipQuantity(PositionState::SHIPPED, null, 500, 0), ['quantity' => 1, 'reported' => 1, 'parcel' => 1])));
        static::assertSame([0, true], [SupplierReplyRules::shipQuantity(PositionState::DELIVERED, null, 500, 500)['quantity'], SupplierReplyRules::shipQuantity(PositionState::DELIVERED, null, 500, 500)['parcel']]);
        // mit Stückzahl wie bisher (nur Protokoll, Mehrmenge)
        static::assertSame([5, 5, false], array_values(array_intersect_key(SupplierReplyRules::shipQuantity(PositionState::SHIPPED, 5, 500, 500), ['quantity' => 1, 'excess' => 1, 'parcel' => 1])));
        // ohne Menge, noch nicht versendet: ganze offene Menge (unverändert)
        static::assertSame([250, false], [SupplierReplyRules::shipQuantity(PositionState::SUPPLIER_ORDERED, null, 500, 250)['quantity'], SupplierReplyRules::shipQuantity(PositionState::SUPPLIER_ORDERED, null, 500, 250)['parcel']]);

        // zurückgesetzt (supplier_ordered, Summe schon 500): nächste Meldung schaltet um – ohne Menge …
        static::assertSame(['quantity' => 0, 'total' => 500, 'reported' => 500, 'excess' => 0, 'positionQuantity' => 500,
            'decision' => SupplierReplyRules::SHIP, 'parcel' => false, 'resumed' => true],
            SupplierReplyRules::shipQuantity(PositionState::SUPPLIER_ORDERED, null, 500, 500));
        // … und mit Menge, ohne Mehrmenge
        $resumed = SupplierReplyRules::shipQuantity(PositionState::SUPPLIER_ORDERED, 120, 500, 500);
        static::assertSame([120, 500, 620, 0, SupplierReplyRules::SHIP, true], [$resumed['quantity'], $resumed['total'], $resumed['reported'], $resumed['excess'], $resumed['decision'], $resumed['resumed']]);
        static::assertSame(null, SupplierReplyRules::excessNote($resumed));
    }
}
