<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Service\ArtworkGate;
use Lohndruckerei\Ordo\Service\PositionState;
use PHPUnit\Framework\TestCase;

/**
 * Regel des Freigabe-Tors (Schritt 6a): Proba-Status und Zahlung → Ordo-Positionsstatus; Zahlarten ohne Zahlungseingang
 * am Tor (KONZEPT E29).
 */
class ArtworkGateTest extends TestCase
{
    /**
     * @return iterable<string, array{0: ?string, 1: ?string, 2: ?string, 3: ?string}>
     */
    public static function cases(): iterable
    {
        // aktueller Status, Proba, Zahlung => Ziel
        yield 'neu, Daten fehlen' => [PositionState::NEW, 'missing', 'open', PositionState::AWAITING_ARTWORK];
        yield 'Daten kommen extern' => [PositionState::NEW, 'external_pending', 'open', PositionState::AWAITING_ARTWORK];
        yield 'Upload, Prüfung läuft' => [PositionState::AWAITING_ARTWORK, 'checking', 'open', PositionState::ARTWORK_CHECK];
        yield 'manuelle Sichtung' => [PositionState::ARTWORK_CHECK, 'manual_review', 'open', null];
        yield 'Fehlermeldung' => [PositionState::ARTWORK_CHECK, 'customer_action', 'open', PositionState::ARTWORK_REJECTED];
        yield 'Rückfrage' => [PositionState::ARTWORK_CHECK, 'question', 'open', PositionState::AWAITING_INFO];
        yield 'Korrekturabzug' => [PositionState::ARTWORK_CHECK, 'awaiting_approval', 'open', PositionState::AWAITING_APPROVAL];
        yield 'druckfertig, bezahlt' => [PositionState::AWAITING_APPROVAL, 'approved', 'paid', PositionState::RELEASED];
        yield 'druckfertig, autorisiert' => [PositionState::ARTWORK_CHECK, 'approved', 'authorized', PositionState::RELEASED];
        yield 'druckfertig, Zahlung offen' => [PositionState::ARTWORK_CHECK, 'approved', 'open', PositionState::AWAITING_PAYMENT];
        yield 'druckfertig, keine Zahlung' => [PositionState::ARTWORK_CHECK, 'released', null, PositionState::AWAITING_PAYMENT];
        yield 'wartet schon auf Zahlung' => [PositionState::AWAITING_PAYMENT, 'approved', 'open', null];
        yield 'Zahlung kam inzwischen' => [PositionState::AWAITING_PAYMENT, 'approved', 'paid', PositionState::RELEASED];
        yield 'ohne Proba-Eintrag' => [PositionState::NEW, null, 'paid', null];
        yield 'unbekannter Proba-Status' => [PositionState::ARTWORK_CHECK, 'exchange_requested', 'paid', null];
        yield 'angehalten bleibt angehalten' => [PositionState::ON_HOLD, 'approved', 'paid', null];
        yield 'nach dem Tor nichts ändern' => [PositionState::SUPPLIER_ORDERED, 'customer_action', 'paid', null];
        yield 'schon freigegeben' => [PositionState::RELEASED, 'approved', 'paid', null];
        yield 'storniert' => [PositionState::CANCELLED, 'missing', 'open', null];
    }

    /**
     * @dataProvider cases
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('cases')]
    public function testTarget(?string $current, ?string $artwork, ?string $payment, ?string $expected): void
    {
        static::assertSame($expected, ArtworkGate::target($current, $artwork, $payment));
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2: ?string, 3: ?string}>
     */
    public static function deferredCases(): iterable
    {
        // aktueller Status, Proba, Zahlung (Zahlart ohne Zahlungseingang) => Ziel
        yield 'Rechnung offen, 10303' => [PositionState::AWAITING_PAYMENT, 'approved', 'open', PositionState::RELEASED];
        yield 'Rechnung offen, direkt aus der Prüfung' => [PositionState::ARTWORK_CHECK, 'released', 'open', PositionState::RELEASED];
        yield 'Rechnung in Bearbeitung' => [PositionState::AWAITING_APPROVAL, 'approved', 'in_progress', PositionState::RELEASED];
        yield 'Rechnung gemahnt' => [PositionState::AWAITING_PAYMENT, 'approved', 'reminded', PositionState::RELEASED];
        yield 'Rechnung unbestätigt' => [PositionState::AWAITING_PAYMENT, 'approved', 'unconfirmed', PositionState::RELEASED];
        yield 'Rechnung teilbezahlt' => [PositionState::AWAITING_PAYMENT, 'approved', 'paid_partially', PositionState::RELEASED];
        yield 'Rechnung bezahlt' => [PositionState::AWAITING_PAYMENT, 'approved', 'paid', PositionState::RELEASED];
        yield 'Zahlung gescheitert' => [PositionState::ARTWORK_CHECK, 'approved', 'failed', PositionState::AWAITING_PAYMENT];
        yield 'Zahlung storniert' => [PositionState::AWAITING_PAYMENT, 'approved', 'cancelled', null];
        yield 'Zahlung erstattet' => [PositionState::AWAITING_PAYMENT, 'approved', 'refunded', null];
        yield 'Zahlung teilerstattet' => [PositionState::AWAITING_PAYMENT, 'approved', 'refunded_partially', null];
        yield 'Rücklastschrift' => [PositionState::AWAITING_PAYMENT, 'approved', 'chargeback', null];
        yield 'keine Zahlung' => [PositionState::ARTWORK_CHECK, 'approved', null, PositionState::AWAITING_PAYMENT];
        yield 'Druckdaten noch nicht fertig' => [PositionState::ARTWORK_CHECK, 'awaiting_approval', 'open', PositionState::AWAITING_APPROVAL];
        yield 'angehalten bleibt angehalten' => [PositionState::ON_HOLD, 'approved', 'open', null];
    }

    /**
     * @dataProvider deferredCases
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('deferredCases')]
    public function testTargetDeferred(string $current, string $artwork, ?string $payment, ?string $expected): void
    {
        static::assertSame($expected, ArtworkGate::target($current, $artwork, $payment, true));
    }

    public function testOtherPaymentMethodsStillWait(): void
    {
        // Vorkasse, PayPal usw.: ohne E29 weiter nur bezahlt oder autorisiert
        foreach (['open', 'in_progress', 'reminded', 'unconfirmed', 'paid_partially'] as $payment) {
            static::assertSame(PositionState::AWAITING_PAYMENT, ArtworkGate::target(PositionState::ARTWORK_CHECK, 'approved', $payment), $payment);
            static::assertSame(null, ArtworkGate::target(PositionState::AWAITING_PAYMENT, 'approved', $payment), $payment);
        }
        static::assertSame(false, ArtworkGate::paymentDone('open'));
        static::assertSame(true, ArtworkGate::paymentDone('open', true));
        static::assertSame(false, ArtworkGate::paymentDone(null, true));
    }

    public function testDeferredMethod(): void
    {
        $invoice = '0196000000007000800000000000a1f0';
        // nie gespeichert: Vorgabe nach technischem Namen (Rechnung, Lastschrift)
        static::assertSame(true, ArtworkGate::deferredMethod(null, $invoice, 'payment_invoicepayment'));
        static::assertSame(true, ArtworkGate::deferredMethod(null, null, 'payment_debitpayment'));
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
