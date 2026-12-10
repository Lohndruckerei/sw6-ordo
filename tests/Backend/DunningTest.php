<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Service\DunningRules;
use PHPUnit\Framework\TestCase;

/**
 * Mahnwesen von Pecunia in der Akte (Vertrag 1.17, 5.10) mit nachgebauten Pecunia-Ereignissen (Pecunia 0.9.0 main d825a80,
 * `AbstractSettlementEvent::getValues()` = `['orderId' => …] + Werte`).
 */
class DunningTest extends TestCase
{
    private const ORDER = '0190b1c2d3e4f5061728394a5b6cd001';
    private const DUNNING = '0190b1c2d3e4f5061728394a5b6cd002';
    private const BLOCK = '0190b1c2d3e4f5061728394a5b6cd003';
    private const CUSTOMER = '0190b1c2d3e4f5061728394a5b6cd004';

    private static function event(string $name, array $values): object
    {
        return new class($name, ['orderId' => strtoupper(self::ORDER)] + $values) {
            public function __construct(private readonly string $name, private readonly array $values)
            {
            }

            public function getName(): string
            {
                return $this->name;
            }

            public function getValues(): array
            {
                return $this->values;
            }
        };
    }

    private static function sent(int $level = 1, array $overrides = []): array
    {
        return DunningRules::entry(DunningRules::EVENT_SENT, DunningRules::values(self::event(DunningRules::EVENT_SENT, $overrides + [
            'dunningId' => self::DUNNING, 'documentId' => '0190b1c2d3e4f5061728394a5b6cd0aa', 'documentNumber' => 'MA-10023',
            'level' => $level, 'levelName' => $level . '. Mahnung', 'feeTotal' => 2.5, 'openAmount' => 123.45,
        ])));
    }

    public function testDunningSent(): void
    {
        $entry = self::sent();
        static::assertSame(self::ORDER, $entry['orderId']);
        static::assertSame('dunning_sent', $entry['type']);
        static::assertSame('1. Mahnung MA-10023 versendet, offen 123,45 €, Gebühr 2,50 €', $entry['message']);
        static::assertSame('dunning_sent:' . self::DUNNING . ':1', $entry['key']);
        static::assertSame('MA-10023', $entry['payload']['documentNumber']);
        static::assertSame($entry['key'], $entry['payload']['key']);
    }

    public function testDunningSentWithoutFeeAndNumber(): void
    {
        $entry = self::sent(0, ['levelName' => 'Zahlungserinnerung', 'documentNumber' => null, 'feeTotal' => 0.0, 'openAmount' => 1234.5]);
        static::assertSame('Zahlungserinnerung versendet, offen 1.234,50 €', $entry['message']);
        $entry = self::sent(3, ['levelName' => '']);
        static::assertSame('Mahnstufe 3 MA-10023 versendet, offen 123,45 €, Gebühr 2,50 €', $entry['message']);
    }

    public function testEachLevelHasOwnKey(): void
    {
        static::assertSame(self::sent(1)['key'], self::sent(1)['key']);
        static::assertTrue(self::sent(1)['key'] !== self::sent(2)['key'], 'jede Mahnstufe ein eigener Eintrag');
    }

    public function testCollection(): void
    {
        $entry = DunningRules::entry(DunningRules::EVENT_COLLECTION, ['orderId' => self::ORDER, 'dunningId' => strtoupper(self::DUNNING), 'customerId' => self::CUSTOMER, 'openAmount' => 99.9]);
        static::assertSame('dunning_collection', $entry['type']);
        static::assertSame('An Inkasso übergeben, offen 99,90 €', $entry['message']);
        static::assertSame('dunning_collection:' . self::DUNNING, $entry['key']);
    }

    public function testBlockedAndUnblocked(): void
    {
        $blocked = DunningRules::entry(DunningRules::EVENT_BLOCKED, ['orderId' => self::ORDER, 'blockId' => self::BLOCK, 'customerId' => self::CUSTOMER, 'reason' => '2. Mahnung offen']);
        static::assertSame('invoice_blocked', $blocked['type']);
        static::assertSame('Rechnungskauf gesperrt: 2. Mahnung offen', $blocked['message']);
        static::assertSame('invoice_blocked:' . self::BLOCK, $blocked['key']);

        $noReason = DunningRules::entry(DunningRules::EVENT_BLOCKED, ['orderId' => self::ORDER, 'blockId' => self::BLOCK, 'reason' => ' ']);
        static::assertSame('Rechnungskauf gesperrt', $noReason['message']);

        $unblocked = DunningRules::entry(DunningRules::EVENT_UNBLOCKED, ['orderId' => self::ORDER, 'blockId' => self::BLOCK, 'customerId' => self::CUSTOMER]);
        static::assertSame('invoice_unblocked', $unblocked['type']);
        static::assertSame('Rechnungskauf freigegeben', $unblocked['message']);
        static::assertSame('invoice_unblocked:' . self::BLOCK, $unblocked['key']);
        static::assertSame(null, $unblocked['payload']['reason']);
    }

    public function testIgnoredWithoutOrderOrForeignName(): void
    {
        static::assertSame(null, DunningRules::entry(DunningRules::EVENT_SENT, ['dunningId' => self::DUNNING]));
        static::assertSame(null, DunningRules::entry('pecunia.dunning.other', ['orderId' => self::ORDER]));
    }

    public function testNoKeyWithoutIds(): void
    {
        $entry = DunningRules::entry(DunningRules::EVENT_BLOCKED, ['orderId' => self::ORDER]);
        static::assertSame(null, $entry['key']);
    }

    public function testNonScalarValuesDropped(): void
    {
        $entry = DunningRules::entry(DunningRules::EVENT_BLOCKED, ['orderId' => self::ORDER, 'blockId' => self::BLOCK, 'reason' => ['x']]);
        static::assertSame(null, $entry['payload']['reason']);
    }

    public function testInvoiceBlocked(): void
    {
        $none = ['blocked' => false, 'reason' => null, 'since' => null, 'orderNumber' => null, 'ordoOrderId' => null];
        static::assertSame($none, DunningRules::invoiceBlocked(null));
        static::assertSame($none, DunningRules::invoiceBlocked(['type' => 'invoice_unblocked', 'payload' => ['reason' => null], 'createdAt' => '2026-12-10 09:00:00.000', 'orderNumber' => '10077', 'ordoOrderId' => self::ORDER]));
        static::assertSame(
            ['blocked' => true, 'reason' => '2. Mahnung offen', 'since' => '2026-12-10T09:00:00+00:00', 'orderNumber' => '10023', 'ordoOrderId' => self::ORDER],
            DunningRules::invoiceBlocked(['type' => 'invoice_blocked', 'payload' => ['reason' => '2. Mahnung offen'], 'createdAt' => '2026-12-10 09:00:00.000', 'orderNumber' => '10023', 'ordoOrderId' => self::ORDER])
        );
        static::assertSame(
            ['blocked' => true, 'reason' => null, 'since' => null, 'orderNumber' => null, 'ordoOrderId' => null],
            DunningRules::invoiceBlocked(['type' => 'invoice_blocked', 'payload' => null, 'createdAt' => null])
        );
    }

    public function testSubscribedEvents(): void
    {
        if (!interface_exists(\Symfony\Component\EventDispatcher\EventSubscriberInterface::class)) {
            static::markTestSkipped('Symfony fehlt');
        }
        $events = \Lohndruckerei\Ordo\Subscriber\DunningSubscriber::getSubscribedEvents();
        foreach (array_keys(DunningRules::TYPES) as $name) {
            static::assertSame('onPecunia', $events[$name] ?? null, $name);
        }
        static::assertSame('onLoaded', $events['ld_ordo_order.loaded'] ?? null);
    }
}
