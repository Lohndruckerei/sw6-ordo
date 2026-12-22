<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Core\Ordo\Shipping\ShippingRules;
use Lohndruckerei\Ordo\Service\ArtworkGate;
use Lohndruckerei\Ordo\Service\PaymentClearance;
use Lohndruckerei\Ordo\Service\TaskRules;
use PHPUnit\Framework\TestCase;

/**
 * Stationen Stufe 4 (Vertrag 1.24, admin-api.md 5.15): Teillieferung, komplett versendet (eine Rechnung am Ende), Lieferstatus ohne
 * Vectura, Freigabe auf Nachweis (Tor und Zahlstatus), Frist und Bereich Buchhaltung.
 */
class ShippingRulesTest extends TestCase
{
    private const A = '000000000000000000000000000000a1';
    private const B = '000000000000000000000000000000b2';
    private const C = '000000000000000000000000000000c3';
    private const D = '000000000000000000000000000000d4';

    /** Shop-Test-Fall: 4 Positionen, 3 fertig, eine noch in Produktion. */
    private function fourPositions(): array
    {
        return [
            ['positionId' => self::A, 'state' => 'ready_to_ship'],
            ['positionId' => self::B, 'state' => 'ready_to_ship'],
            ['positionId' => self::C, 'state' => 'ready_to_ship'],
            ['positionId' => self::D, 'state' => 'in_production'],
        ];
    }

    public function testPartialOfThreeReadyIsAllowed(): void
    {
        static::assertSame(null, ShippingRules::partialError($this->fourPositions(), [self::A, self::B, self::C], []));
    }

    public function testPartialErrors(): void
    {
        static::assertSame('Bitte mindestens eine Position auswählen.', ShippingRules::partialError($this->fourPositions(), [], []));
        static::assertSame('Nur versandbereite Positionen können in eine Teillieferung.', ShippingRules::partialError($this->fourPositions(), [self::D], []));
        static::assertSame('Die Position gehört nicht zu diesem Auftrag.', ShippingRules::partialError($this->fourPositions(), [str_repeat('e', 32)], []));
        $open = [['id' => 'p1', 'status' => 'released', 'lineItems' => [['positionId' => self::A]]]];
        static::assertSame('Die Position steckt schon in einer offenen Teillieferung.', ShippingRules::partialError($this->fourPositions(), [self::A], $open));
        // abgeschlossene Teillieferung blockiert nicht mehr
        $done = [['id' => 'p1', 'status' => 'shipped', 'lineItems' => [['positionId' => self::A]]]];
        static::assertSame(null, ShippingRules::partialError($this->fourPositions(), [self::B], $done));
        // alles Offene gewählt → normaler Versand
        $all = [['positionId' => self::A, 'state' => 'ready_to_ship'], ['positionId' => self::B, 'state' => 'shipped'], ['positionId' => self::C, 'state' => 'cancelled']];
        static::assertTrue(str_starts_with((string) ShippingRules::partialError($all, [self::A], []), 'Damit wäre alles versendet'));
    }

    public function testShippingCost(): void
    {
        static::assertSame(['mode' => 'none', 'amountGross' => null, 'note' => null], ShippingRules::shippingCost(null));
        static::assertSame(['mode' => 'customer', 'amountGross' => 5.9, 'note' => 'DHL'], ShippingRules::shippingCost(['mode' => 'customer', 'amountGross' => '5.90', 'note' => ' DHL ']));
        foreach ([['mode' => 'customer'], ['mode' => 'customer', 'amountGross' => 0], ['mode' => 'half']] as $bad) {
            try {
                ShippingRules::shippingCost($bad);
                static::assertTrue(false, 'Fehler erwartet: ' . json_encode($bad));
            } catch (\InvalidArgumentException) {
                static::assertTrue(true);
            }
        }
    }

    public function testFullyShippedAndDeliveryState(): void
    {
        static::assertSame(false, ShippingRules::fullyShipped(['shipped', 'shipped', 'shipped', 'in_production']));
        static::assertSame(true, ShippingRules::fullyShipped(['shipped', 'delivered', 'cancelled']));
        static::assertSame(false, ShippingRules::fullyShipped(['cancelled', 'cancelled']));
        static::assertSame(false, ShippingRules::fullyShipped([]));

        static::assertSame(null, ShippingRules::deliveryTarget(['ready_to_ship', 'in_production']));
        static::assertSame('shipped_partially', ShippingRules::deliveryTarget(['shipped', 'shipped', 'shipped', 'in_production']));
        static::assertSame('shipped', ShippingRules::deliveryTarget(['shipped', 'delivered', 'cancelled']));

        static::assertSame('ship_partially', ShippingRules::deliveryTransition('open', 'shipped_partially'));
        static::assertSame('ship', ShippingRules::deliveryTransition('shipped_partially', 'shipped'));
        static::assertSame('ship', ShippingRules::deliveryTransition('open', 'shipped'));
        static::assertSame(null, ShippingRules::deliveryTransition('shipped_partially', 'shipped_partially'));
        static::assertSame(null, ShippingRules::deliveryTransition('shipped', 'shipped'));
        static::assertSame(null, ShippingRules::deliveryTransition('open', null));
    }

    public function testShippedPartials(): void
    {
        $partials = [
            ['id' => 'p1', 'status' => 'released', 'lineItems' => [['positionId' => self::A], ['positionId' => self::B]]],
            ['id' => 'p2', 'status' => 'released', 'lineItems' => [['positionId' => self::C]]],
            ['id' => 'p3', 'status' => 'shipped', 'lineItems' => [['positionId' => self::A]]],
        ];
        static::assertSame([], ShippingRules::shippedPartials($partials, [self::A => 'shipped', self::B => 'ready_to_ship', self::C => 'ready_to_ship']));
        static::assertSame(['p1'], ShippingRules::shippedPartials($partials, [self::A => 'shipped', self::B => 'shipped', self::C => 'ready_to_ship']));
        // storniert zählt als erledigt
        static::assertSame(['p1', 'p2'], ShippingRules::shippedPartials($partials, [self::A => 'shipped', self::B => 'cancelled', self::C => 'delivered']));
    }

    public function testProofOpensGateAndStatus(): void
    {
        $open = ['transactionId' => 't', 'state' => 'open', 'deferred' => false];
        $proof = ['status' => 'unconfirmed', 'at' => '2026-12-13T10:00:00+00:00'];
        static::assertSame(['cleared' => false, 'reason' => null, 'at' => null], PaymentClearance::decide($open, null, null, null, '2026-12-13T09:00:00+00:00'));
        static::assertSame(['cleared' => true, 'reason' => 'proof_release', 'at' => '2026-12-13T10:00:00+00:00'],
            PaymentClearance::decide($open, null, null, null, '2026-12-13T09:00:00+00:00', $proof));
        // abgelehnt öffnet nicht
        static::assertSame(false, PaymentClearance::decide($open, null, null, null, null, ['status' => 'rejected'] + $proof)['cleared']);
        // Rechnung (E29) geht vor dem Nachweis, bezahlt geht vor allem
        static::assertSame('deferred_method', PaymentClearance::decide(['deferred' => true] + $open, null, null, null, null, $proof)['reason']);
        static::assertSame('paid', PaymentClearance::decide(['state' => 'paid'] + $open, null, null, '2026-12-14T00:00:00+00:00', null, $proof)['reason']);

        $status = static fn (array $payment, ?array $proof, ?array $release = null): string => ShippingRules::paymentStatus(
            PaymentClearance::decide($payment, $release, null, null, null, $proof) + ['payment' => $payment], $proof);
        static::assertSame('awaiting', $status($open, null));
        static::assertSame('proof_unconfirmed', $status($open, $proof));
        static::assertSame('paid', $status(['state' => 'paid'] + $open, ['status' => 'confirmed'] + $proof));
        static::assertSame('invoice_open', $status(['deferred' => true] + $open, null));
        static::assertSame('released_manual', $status($open, null, ['at' => 'x']));
        // Welle 1 O7: Teilzahlung öffnet das Tor nicht, Anzeige „teilweise bezahlt“
        static::assertSame('paid_partially', $status(['state' => 'paid_partially'] + $open, null));
        static::assertSame('proof_unconfirmed', $status(['state' => 'paid_partially'] + $open, $proof));
    }

    public function testPaymentGroup(): void
    {
        // Welle 1 O7 (Vertrag 1.27, 5.3.1): eine Zuordnung für alle Plugins
        foreach (['paid' => 'paid', 'authorized' => 'paid', 'refunded_partially' => 'paid', 'paid_partially' => 'partial', 'refunded' => 'refunded',
            'failed' => 'failed', 'cancelled' => 'failed', 'chargeback' => 'failed', 'open' => 'open', 'in_progress' => 'open', 'reminded' => 'open',
            'unconfirmed' => 'open'] as $state => $group) {
            static::assertSame($group, ArtworkGate::paymentGroup($state), $state);
        }
        static::assertSame('open', ArtworkGate::paymentGroup(null));
    }

    public function testProofOverdue(): void
    {
        $proof = ['status' => 'unconfirmed', 'at' => '2026-12-01T10:00:00+00:00', 'overdueNotifiedAt' => null];
        $now = new \DateTimeImmutable('2026-12-08T10:00:00+00:00');
        static::assertSame(true, ShippingRules::proofOverdue($proof, 7, $now));
        static::assertSame(false, ShippingRules::proofOverdue($proof, 8, $now));
        static::assertSame(false, ShippingRules::proofOverdue($proof, 0, $now));
        static::assertSame(false, ShippingRules::proofOverdue(['overdueNotifiedAt' => '2026-12-08'] + $proof, 7, $now));
        static::assertSame(false, ShippingRules::proofOverdue(['status' => 'confirmed'] + $proof, 7, $now));
    }

    public function testDueDay(): void
    {
        static::assertSame('2026-12-20', ShippingRules::dueDay('2026-12-20', '2026-12-30'));
        static::assertSame('2026-12-30', ShippingRules::dueDay(null, '2026-12-30T00:00:00+01:00'));
        static::assertSame('2026-12-21', ShippingRules::dueDay('2026-12-20T23:30:00.000Z', null));
        static::assertSame(null, ShippingRules::dueDay('null', ''));
    }

    public function testAccountingArea(): void
    {
        $has = static fn (array $privileges): \Closure => static fn (string $p): bool => \in_array($p, $privileges, true);
        static::assertSame('accounting', TaskRules::area(TaskRules::ACCOUNTING_HANDOVER));
        static::assertSame(true, TaskRules::mayHandle('accounting', $has(['ld_pecunia.refund'])));
        static::assertSame(true, TaskRules::mayHandle('accounting', $has(['ld_ordo.chef'])));
        // Kundenservice mit ld_ordo.editor darf eine Übergabe nicht selbst erledigen …
        static::assertSame(false, TaskRules::mayHandle('accounting', $has(['ld_ordo.editor', 'ld_pecunia.handover'])));
        // U-2 (5.32.2): kein Rückfall „ohne Pecunia“ mehr
        static::assertSame(false, TaskRules::mayHandle('accounting', $has(['ld_ordo.editor'])));
        static::assertSame(true, TaskRules::mayHandle('service', $has(['ld_ordo.editor'])));
    }
}
