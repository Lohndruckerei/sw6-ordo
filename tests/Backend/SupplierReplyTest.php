<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Service\PositionState;
use Lohndruckerei\Ordo\Service\SupplierOrderManager;
use Lohndruckerei\Ordo\Service\SupplierReplyRules;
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
}
