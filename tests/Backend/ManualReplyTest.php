<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Core\Ordo\SupplierReply\ManualReplyRules;
use PHPUnit\Framework\TestCase;

/** Testtag B18 (Vertrag 1.38): Eingabe „Antwort erfassen“ für LieferLotse ManualSupplierReply. */
class ManualReplyTest extends TestCase
{
    private const ORDER = ['supplierOrderNumber' => '2610000-COMDATEK', 'orderNumber' => '2610000'];
    private const ITEMS = ['aa' => ['positionReference' => '2610000 - 1', 'productNumber' => 'SW1'], 'bb' => ['positionReference' => '2610000 - 2', 'productNumber' => null]];

    public function testShipment(): void
    {
        $r = ManualReplyRules::input(['kind' => 'shipment', 'carrier' => ' DHL ', 'trackingCodes' => "123, 456\n123",
            'positions' => [['lineItemId' => 'AA', 'quantity' => 50], ['lineItemId' => 'bb', 'quantity' => 0]]], self::ORDER, self::ITEMS);
        static::assertSame('shipment', $r['kind']);
        static::assertSame(['supplierOrderNumber' => '2610000-COMDATEK', 'orderNumber' => '2610000', 'carrier' => 'DHL',
            'trackingCodes' => ['123', '456'], 'positions' => [['positionReference' => '2610000 - 1', 'quantity' => 50, 'productNumber' => 'SW1']]], $r['input']);
        // ohne Positionen: ganze Bestellung
        static::assertTrue(!isset(ManualReplyRules::input(['kind' => 'shipment', 'carrier' => 'UPS'], self::ORDER, self::ITEMS)['input']['positions']));
    }

    public function testRejects(): void
    {
        foreach ([
            ['kind' => 'x'],
            ['kind' => 'problem'],
            ['kind' => 'delivery_date'],
            ['kind' => 'confirmation', 'deliveryDate' => '16.12.2026'],
            ['kind' => 'shipment', 'carrier' => 'DHL', 'positions' => [['lineItemId' => 'cc', 'quantity' => 1]]],
            ['kind' => 'shipment', 'trackingCodes' => '00340434161234567890'], // G-10: Paketdienst Pflicht
            ['kind' => 'shipment', 'carrier' => '  '],
        ] as $body) {
            try {
                ManualReplyRules::input($body, self::ORDER, self::ITEMS);
                static::fail('erwartet abgelehnt: ' . json_encode($body));
            } catch (\InvalidArgumentException) {
                static::assertTrue(true);
            }
        }
        static::assertSame('2026-12-18', ManualReplyRules::input(['kind' => 'delivery_date', 'deliveryDate' => '2026-12-18'], self::ORDER, self::ITEMS)['input']['deliveryDate']);
        static::assertSame('Farbe?', ManualReplyRules::input(['kind' => 'problem', 'errorText' => 'Farbe?'], self::ORDER, self::ITEMS)['input']['errorText']);
    }
}
