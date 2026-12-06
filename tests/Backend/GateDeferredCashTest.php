<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Migration\Migration1795001300GateDeferredCash;
use Lohndruckerei\Ordo\Service\ArtworkGate;
use PHPUnit\Framework\TestCase;

/**
 * Migration 1795001300: Nachnahme kommt nur in die Einstellung „Zahlarten ohne Zahlungseingang am Tor“, wenn sie noch
 * genau die alte Vorgabe (Rechnung + Lastschrift) ist.
 */
class GateDeferredCashTest extends TestCase
{
    private const INVOICE = '0196000000007000800000000000a1f0';
    private const DEBIT = '0196000000007000800000000000a1f1';
    private const CASH = '0196000000007000800000000000a1f2';
    private const PREPAY = '0196000000007000800000000000a1f3';

    public function testWithCash(): void
    {
        if (!class_exists(\Shopware\Core\Framework\Migration\MigrationStep::class)) {
            static::markTestSkipped('braucht Shopware (MigrationStep)');
        }
        $old = [self::INVOICE, self::DEBIT];
        $m = Migration1795001300GateDeferredCash::class;

        // alte Vorgabe, auch andere Reihenfolge und Großschreibung → Nachnahme anhängen
        static::assertSame([self::INVOICE, self::DEBIT, self::CASH], $m::withCash($old, $old, self::CASH));
        static::assertSame([strtoupper(self::DEBIT), self::INVOICE, self::CASH], $m::withCash([strtoupper(self::DEBIT), self::INVOICE], $old, strtoupper(self::CASH)));
        // idempotent: zweiter Lauf ändert nichts
        static::assertSame(null, $m::withCash([self::INVOICE, self::DEBIT, self::CASH], $old, self::CASH));
        // geändert, leer oder nur teilweise → bleibt
        static::assertSame(null, $m::withCash([self::INVOICE], $old, self::CASH));
        static::assertSame(null, $m::withCash([self::INVOICE, self::DEBIT, self::PREPAY], $old, self::CASH));
        static::assertSame(null, $m::withCash([], $old, self::CASH));
        static::assertSame(null, $m::withCash(null, $old, self::CASH));
        // keine Nachnahme-Zahlart oder keine alte Vorgabe im Shop → nichts
        static::assertSame(null, $m::withCash($old, $old, null));
        static::assertSame(null, $m::withCash([], [], self::CASH));
    }

    public function testKeysMatchGate(): void
    {
        if (!class_exists(\Shopware\Core\Framework\Migration\MigrationStep::class)) {
            static::markTestSkipped('braucht Shopware (MigrationStep)');
        }
        static::assertSame(ArtworkGate::CONFIG_DEFERRED, Migration1795001300GateDeferredCash::CONFIG_KEY);
        static::assertSame(
            \Lohndruckerei\Ordo\Migration\Migration1795001700GateDeferredInvoice30::OLD_DEFAULT,
            [...Migration1795001300GateDeferredCash::OLD_DEFAULT, Migration1795001300GateDeferredCash::CASH],
            'Vorgabe nach 1300 = alte Vorgabe + Nachnahme (Ausgangspunkt von 1700)'
        );
    }
}
