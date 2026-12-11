<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Service\ArtworkGate;
use Lohndruckerei\Ordo\Service\PositionState;
use PHPUnit\Framework\TestCase;

/**
 * Regel des Freigabe-Tors (Schritt 6a): Proba-Status und Zahlung → Ordo-Positionsstatus; Zahlarten ohne Zahlungseingang
 * am Tor (KONZEPT E29), Zahlungstor bei Vorkasse (E30). Ob die Zahlung geklärt ist: PaymentClearanceTest.
 */
class ArtworkGateTest extends TestCase
{
    /**
     * @return iterable<string, array{0: ?string, 1: ?string, 2: bool, 3: ?string}>
     */
    public static function cases(): iterable
    {
        // aktueller Status, Proba, Zahlung geklärt => Ziel
        yield 'neu, Daten fehlen' => [PositionState::NEW, 'missing', true, PositionState::AWAITING_ARTWORK];
        yield 'Daten kommen extern' => [PositionState::NEW, 'external_pending', true, PositionState::AWAITING_ARTWORK];
        yield 'Upload, Prüfung läuft' => [PositionState::AWAITING_ARTWORK, 'checking', true, PositionState::ARTWORK_CHECK];
        yield 'manuelle Sichtung' => [PositionState::ARTWORK_CHECK, 'manual_review', true, null];
        yield 'Fehlermeldung' => [PositionState::ARTWORK_CHECK, 'customer_action', true, PositionState::ARTWORK_REJECTED];
        yield 'Rückfrage' => [PositionState::ARTWORK_CHECK, 'question', true, PositionState::AWAITING_INFO];
        yield 'Korrekturabzug' => [PositionState::ARTWORK_CHECK, 'awaiting_approval', true, PositionState::AWAITING_APPROVAL];
        yield 'druckfertig, geklärt' => [PositionState::AWAITING_APPROVAL, 'approved', true, PositionState::RELEASED];
        yield 'druckfertig (released), geklärt' => [PositionState::ARTWORK_CHECK, 'released', true, PositionState::RELEASED];
        yield 'Zahlung kam inzwischen' => [PositionState::AWAITING_PAYMENT, 'approved', true, PositionState::RELEASED];
        yield 'nach Klärung zurück zu den Druckdaten' => [PositionState::AWAITING_PAYMENT, 'checking', true, PositionState::ARTWORK_CHECK];
        yield 'nach Klärung Daten fehlen' => [PositionState::AWAITING_PAYMENT, 'missing', true, PositionState::AWAITING_ARTWORK];
        yield 'ohne Proba-Eintrag' => [PositionState::NEW, null, true, null];
        yield 'unbekannter Proba-Status' => [PositionState::ARTWORK_CHECK, 'exchange_requested', true, null];
        yield 'angehalten bleibt angehalten' => [PositionState::ON_HOLD, 'approved', true, null];
        yield 'nach dem Tor nichts ändern' => [PositionState::SUPPLIER_ORDERED, 'customer_action', true, null];
        yield 'schon freigegeben' => [PositionState::RELEASED, 'approved', true, null];
        yield 'storniert' => [PositionState::CANCELLED, 'missing', true, null];

        // E30: nicht geklärt → vor dem Tor immer „Warten auf Zahlung“, egal welcher Druckdaten-Status
        yield 'E30 neu, Daten fehlen' => [PositionState::NEW, 'missing', false, PositionState::AWAITING_PAYMENT];
        yield 'E30 Prüfung läuft' => [PositionState::ARTWORK_CHECK, 'checking', false, PositionState::AWAITING_PAYMENT];
        yield 'E30 Korrekturabzug' => [PositionState::AWAITING_APPROVAL, 'awaiting_approval', false, PositionState::AWAITING_PAYMENT];
        yield 'E30 druckfertig' => [PositionState::ARTWORK_CHECK, 'approved', false, PositionState::AWAITING_PAYMENT];
        yield 'E30 unbekannter Status' => [PositionState::ARTWORK_CHECK, 'exchange_requested', false, PositionState::AWAITING_PAYMENT];
        yield 'E30 wartet schon' => [PositionState::AWAITING_PAYMENT, 'approved', false, null];
        yield 'E30 wartet schon, Prüfung' => [PositionState::AWAITING_PAYMENT, 'checking', false, null];
        yield 'E30 ohne Proba-Eintrag' => [PositionState::NEW, null, false, null];
        yield 'E30 angehalten' => [PositionState::ON_HOLD, 'missing', false, null];
        yield 'E30 hinter dem Tor' => [PositionState::RELEASED, 'approved', false, null];
        yield 'E30 in Produktion' => [PositionState::IN_PRODUCTION, 'released', false, null];
        yield 'E30 storniert' => [PositionState::CANCELLED, 'missing', false, null];
    }

    /**
     * @dataProvider cases
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('cases')]
    public function testTarget(?string $current, ?string $artwork, bool $cleared, ?string $expected): void
    {
        static::assertSame($expected, ArtworkGate::target($current, $artwork, $cleared));
    }

    public function testPaymentDone(): void
    {
        // Vorkasse, PayPal usw.: ohne E29 nur bezahlt oder autorisiert
        foreach (['open', 'in_progress', 'reminded', 'unconfirmed', 'paid_partially', 'failed'] as $payment) {
            static::assertSame(false, ArtworkGate::paymentDone($payment), $payment);
        }
        static::assertSame(true, ArtworkGate::paymentDone('paid'));
        static::assertSame(true, ArtworkGate::paymentDone('authorized'));
        static::assertSame(true, ArtworkGate::paymentDone('refunded_partially'));
        static::assertSame(false, ArtworkGate::paymentDone('refunded'));
        static::assertSame(true, ArtworkGate::paymentDone('open', true));
        static::assertSame(true, ArtworkGate::paymentDone('reminded', true));
        static::assertSame(false, ArtworkGate::paymentDone(null, true));
        foreach (ArtworkGate::PAYMENT_BLOCKED as $blocked) {
            static::assertSame(false, ArtworkGate::paymentDone($blocked, true), $blocked);
        }
    }

    public function testDeferredMethod(): void
    {
        $invoice = '0196000000007000800000000000a1f0';
        // nie gespeichert: Vorgabe nach technischem Namen (Rechnung, Lastschrift, Nachnahme, Rechnung 30 Tage aus Pecunia)
        static::assertSame(true, ArtworkGate::deferredMethod(null, $invoice, 'payment_invoicepayment'));
        static::assertSame(true, ArtworkGate::deferredMethod(null, null, 'payment_debitpayment'));
        static::assertSame(true, ArtworkGate::deferredMethod(null, null, 'payment_cashpayment'));
        static::assertSame(true, ArtworkGate::deferredMethod(null, null, 'ld_pecunia_invoice_30'));
        static::assertSame(['payment_invoicepayment', 'payment_debitpayment', 'payment_cashpayment', 'ld_pecunia_invoice_30'], ArtworkGate::DEFERRED_DEFAULT);
        static::assertSame(false, ArtworkGate::deferredMethod(null, $invoice, 'payment_prepayment'));
        static::assertSame(false, ArtworkGate::deferredMethod(null, $invoice, null));
        // gespeichert: nur die gewählten IDs, Groß-/Kleinschreibung egal
        static::assertSame(true, ArtworkGate::deferredMethod([strtoupper($invoice)], $invoice, 'payment_invoicepayment'));
        static::assertSame(false, ArtworkGate::deferredMethod(['0196000000007000800000000000a1f1'], $invoice, 'payment_invoicepayment'));
        static::assertSame(true, ArtworkGate::deferredMethod(['0196000000007000800000000000a1f1'], '0196000000007000800000000000a1f1', 'payment_prepayment'));
        // leer gespeichert: keine Zahlart, alle warten
        static::assertSame(false, ArtworkGate::deferredMethod([], $invoice, 'payment_invoicepayment'));
        static::assertSame(false, ArtworkGate::deferredMethod([$invoice], null, null));
    }

    public function testDeferredReason(): void
    {
        static::assertSame('Rechnung: Zahlung bei Fälligkeit (Zahlung „open“)', ArtworkGate::deferredReason('open', true, 'Rechnung'));
        static::assertSame('Lastschrift: Zahlung bei Fälligkeit (Zahlung „reminded“)', ArtworkGate::deferredReason('reminded', true, ' Lastschrift '));
        static::assertSame('Zahlart ohne Zahlungseingang: Zahlung bei Fälligkeit (Zahlung „open“)', ArtworkGate::deferredReason('open', true, null));
        // bezahlt, gesperrt oder andere Zahlart: kein eigener Grund
        static::assertSame(null, ArtworkGate::deferredReason('paid', true, 'Rechnung'));
        static::assertSame(null, ArtworkGate::deferredReason('failed', true, 'Rechnung'));
        static::assertSame(null, ArtworkGate::deferredReason(null, true, 'Rechnung'));
        static::assertSame(null, ArtworkGate::deferredReason('open', false, 'Vorkasse'));
    }

    public function testEveryTargetHasAnAllowedAction(): void
    {
        $transitions = PositionState::transitions();
        foreach (ArtworkGate::ACTIONS as $target => $action) {
            static::assertSame($target, PositionState::ACTIONS[$action] ?? null, $action);
            foreach (ArtworkGate::AUTOMATIC_FROM as $from) {
                if ($from === $target) {
                    continue;
                }
                static::assertContains([$action, $from, $target], $transitions, \sprintf('%s: %s → %s', $action, $from, $target));
            }
        }
    }

    public function testMappedStatesAreKnown(): void
    {
        foreach (ArtworkGate::ARTWORK_STATES as $state) {
            static::assertArrayHasKey($state, PositionState::STATES);
        }
    }
}
