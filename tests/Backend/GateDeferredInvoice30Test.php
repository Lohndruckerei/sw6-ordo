<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Migration\Migration1795001700GateDeferredInvoice30;
use Lohndruckerei\Ordo\Service\ArtworkGate;
use PHPUnit\Framework\TestCase;

/**
 * Migration 1795001700: „Rechnung 30 Tage“ (Pecunia) kommt nur in die Einstellung „Zahlarten ohne Zahlungseingang am Tor“,
 * wenn sie noch genau die bisherige Vorgabe (Rechnung + Lastschrift + Nachnahme) ist und die Zahlart existiert.
 */
class GateDeferredInvoice30Test extends TestCase
{
    private const INVOICE = '0196000000007000800000000000a1f0';
    private const DEBIT = '0196000000007000800000000000a1f1';
    private const CASH = '0196000000007000800000000000a1f2';
    private const PREPAY = '0196000000007000800000000000a1f3';
    private const INVOICE_30 = '0196000000007000800000000000a1f4';

    public function testWithInvoice30(): void
    {
        if (!class_exists(\Shopware\Core\Framework\Migration\MigrationStep::class)) {
            static::markTestSkipped('braucht Shopware (MigrationStep)');
        }
        $old = [self::INVOICE, self::DEBIT, self::CASH];
        $m = Migration1795001700GateDeferredInvoice30::class;

        // bisherige Vorgabe, auch andere Reihenfolge und Großschreibung → Rechnung 30 Tage anhängen
        static::assertSame([self::INVOICE, self::DEBIT, self::CASH, self::INVOICE_30], $m::withInvoice30($old, $old, self::INVOICE_30));
        static::assertSame([strtoupper(self::CASH), self::INVOICE, self::DEBIT, self::INVOICE_30], $m::withInvoice30([strtoupper(self::CASH), self::INVOICE, self::DEBIT], $old, strtoupper(self::INVOICE_30)));
        // Shop ohne Nachnahme: Vorgabe = vorhandene Rechnung + Lastschrift
        static::assertSame([self::INVOICE, self::DEBIT, self::INVOICE_30], $m::withInvoice30([self::INVOICE, self::DEBIT], [self::INVOICE, self::DEBIT], self::INVOICE_30));
        // idempotent: zweiter Lauf ändert nichts
        static::assertSame(null, $m::withInvoice30([self::INVOICE, self::DEBIT, self::CASH, self::INVOICE_30], $old, self::INVOICE_30));
        // geändert, leer, nur teilweise oder noch die Vorgabe vor 1300 → bleibt
        static::assertSame(null, $m::withInvoice30([self::INVOICE, self::DEBIT], $old, self::INVOICE_30), 'ohne Nachnahme = geändert');
        static::assertSame(null, $m::withInvoice30([self::INVOICE, self::DEBIT, self::CASH, self::PREPAY], $old, self::INVOICE_30));
        static::assertSame(null, $m::withInvoice30([], $old, self::INVOICE_30));
        static::assertSame(null, $m::withInvoice30(null, $old, self::INVOICE_30), 'nie gespeichert: Vorgabe im Code gilt');
        // Pecunia nicht installiert oder keine Vorgabe-Zahlarten im Shop → nichts
        static::assertSame(null, $m::withInvoice30($old, $old, null));
        static::assertSame(null, $m::withInvoice30([], [], self::INVOICE_30));
    }

    public function testKeysMatchGate(): void
    {
        if (!class_exists(\Shopware\Core\Framework\Migration\MigrationStep::class)) {
            static::markTestSkipped('braucht Shopware (MigrationStep)');
        }
        static::assertSame(ArtworkGate::CONFIG_DEFERRED, Migration1795001700GateDeferredInvoice30::CONFIG_KEY);
        static::assertSame(
            ArtworkGate::DEFERRED_DEFAULT,
            [...Migration1795001700GateDeferredInvoice30::OLD_DEFAULT, Migration1795001700GateDeferredInvoice30::INVOICE_30],
            'neue Vorgabe = bisherige Vorgabe + Rechnung 30 Tage'
        );
    }
}
