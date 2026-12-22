<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Core\Ordo\Read\OrderReadService;
use PHPUnit\Framework\TestCase;

/**
 * Lesedienst `ordo.order_read` (Vertrag 1.48, admin-api.md 5.31, E-4c): öffentliche Form der Retoure ohne interne Felder,
 * Erstattung nur bei erledigter Retoure mit `refund_*`; Lieferanten nur über LieferLotses Lesedienst.
 */
class OrderReadTest extends TestCase
{
    private const ROW = [
        'id' => 'aa', 'number' => 'RT-7', 'orderId' => 'bb', 'state' => 'resolved', 'createdAt' => '2026-12-20 10:00:00.000', 'updatedAt' => null,
        'positions' => '[{"orderLineItemId":"cc","quantity":2,"label":"Aufkleber","positionNumber":"1001 - 1","custom":false}]',
        'reason' => 'damaged', 'resolution' => 'refund_partial', 'note' => 'intern', 'label' => '{"carrier":"DHL"}', 'receipt' => null,
        'amount' => '{"net":10,"gross":11.9}', 'settlement' => '{"amountGross":11.9,"amountNet":10,"currencyIsoCode":"EUR"}',
        'orderNumber' => '1001', 'customerName' => 'Muster GmbH · Max Muster', 'currency' => 'EUR',
    ];

    public function testPublicReturn(): void
    {
        $r = OrderReadService::returnRow(self::ROW, false);
        static::assertSame(['id', 'number', 'orderId', 'state', 'createdAt', 'updatedAt', 'positions', 'reason', 'resolution', 'refund'], array_keys($r));
        static::assertSame([['orderLineItemId' => 'cc', 'quantity' => 2, 'label' => 'Aufkleber']], $r['positions']);
        static::assertSame(['gross' => 11.9, 'net' => 10.0, 'currency' => 'EUR'], $r['refund']);
        static::assertSame('2026-12-20T10:00:00+00:00', $r['createdAt']);
    }

    public function testRefundOnlyWhenResolved(): void
    {
        static::assertSame(null, OrderReadService::returnRow(['state' => 'decided'] + self::ROW, false)['refund']);
        static::assertSame(null, OrderReadService::returnRow(['resolution' => 'replacement'] + self::ROW, false)['refund']);
    }

    public function testInternalFields(): void
    {
        $r = OrderReadService::returnRow(self::ROW, true);
        static::assertSame('intern', $r['note']);
        static::assertSame(['carrier' => 'DHL'], $r['label']);
        static::assertSame('1001', $r['orderNumber']);
    }

    public function testNoDirectSupplierReads(): void
    {
        $root = \dirname(__DIR__, 2);
        foreach (['src/Service/AssignmentService.php', 'src/Core/Ordo/Path/StationQueueService.php', 'src/Core/Ordo/Station/OrdoStationTypesSubscriber.php'] as $file) {
            $source = (string) file_get_contents($root . '/' . $file);
            static::assertSame(0, preg_match('/FROM\s+`?ld_supplier`?\s/i', $source), $file);
        }
        $services = (string) file_get_contents($root . '/src/Resources/config/services.xml');
        static::assertSame(3, substr_count($services, 'Lohndruckerei\LieferLotse\Service\Read\SupplierReader" on-invalid="null"'));
        static::assertTrue(str_contains($services, '<service id="ordo.order_read"'), 'Dienst öffentlich');
    }
}
