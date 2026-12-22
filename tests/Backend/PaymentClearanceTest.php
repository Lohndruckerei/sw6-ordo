<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Service\ArtworkSync;
use Lohndruckerei\Ordo\Service\PaymentClearance;
use Lohndruckerei\Ordo\Service\PaymentGateService;
use Lohndruckerei\Ordo\Service\PositionState;
use Lohndruckerei\Ordo\Service\StageCatalog;
use PHPUnit\Framework\TestCase;

/**
 * Zahlungstor bei Vorkasse (KONZEPT E30, admin-api.md 1.1, 5.3): Regel „geklärt“, Texte, Rücknahme-Sperre. Datenbank,
 * Aktionen und Ereignisse prüft der MySQL-Test (Wegwerf-Container).
 */
class PaymentClearanceTest extends TestCase
{
    private const TX = '0196000000007000800000000000e030';
    private const AT = '2026-12-05T10:00:00+00:00';
    private const ORDER_DATE = '2026-12-01T09:00:00+00:00';

    /**
     * @return iterable<string, array{0: ?string, 1: bool, 2: bool, 3: bool, 4: bool, 5: ?string}>
     */
    public static function cases(): iterable
    {
        // Zahlungsstatus (null = keine Zahlung), E29-Zahlart, Freigabe von Hand, markiert (diese Zahlung) => geklärt, reason
        yield 'keine Zahlung' => [null, false, false, false, true, null];
        yield 'Vorkasse offen' => ['open', false, false, false, false, null];
        yield 'Vorkasse bezahlt' => ['paid', false, false, false, true, PaymentClearance::REASON_PAID];
        yield 'autorisiert' => ['authorized', false, false, false, true, PaymentClearance::REASON_PAID];
        yield 'teilbezahlt wartet' => ['paid_partially', false, false, false, false, null];
        yield 'als bezahlt markiert' => ['paid', false, false, true, true, PaymentClearance::REASON_MARKED_PAID];
        yield 'autorisiert trotz Markierung' => ['authorized', false, false, true, true, PaymentClearance::REASON_PAID];
        yield 'Rechnung offen (E29)' => ['open', true, false, false, true, PaymentClearance::REASON_DEFERRED];
        yield 'Rechnung gemahnt' => ['reminded', true, false, false, true, PaymentClearance::REASON_DEFERRED];
        yield 'Rechnung gescheitert' => ['failed', true, false, false, false, null];
        yield 'Rechnung erstattet' => ['refunded', true, false, false, false, null];
        yield 'Rücklastschrift' => ['chargeback', true, false, false, false, null];
        yield 'Rechnung bezahlt' => ['paid', true, false, false, true, PaymentClearance::REASON_PAID];
        yield 'Vorkasse von Hand freigegeben' => ['open', false, true, false, true, PaymentClearance::REASON_MANUAL];
        yield 'Freigabe von Hand auch bei gescheitert' => ['failed', true, true, false, true, PaymentClearance::REASON_MANUAL];
        yield 'bezahlt schlägt Freigabe von Hand' => ['paid', false, true, false, true, PaymentClearance::REASON_PAID];
        yield 'E29 schlägt Freigabe von Hand' => ['open', true, true, false, true, PaymentClearance::REASON_DEFERRED];
        yield 'bezahlt, dann erstattet' => ['refunded', false, false, true, false, null];
        yield 'Vorkasse teilerstattet (Reklamation)' => ['refunded_partially', false, false, false, true, PaymentClearance::REASON_PAID];
        yield 'markiert, dann teilerstattet' => ['refunded_partially', false, false, true, true, PaymentClearance::REASON_MARKED_PAID];
        yield 'Rechnung teilerstattet (Gutschrift)' => ['refunded_partially', true, false, false, true, PaymentClearance::REASON_PAID];
    }

    /**
     * @dataProvider cases
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('cases')]
    public function testDecide(?string $state, bool $deferred, bool $released, bool $marked, bool $cleared, ?string $reason): void
    {
        $payment = $state === null ? null : ['transactionId' => self::TX, 'state' => $state, 'deferred' => $deferred];
        $release = $released ? ['at' => '2026-12-05T08:00:00+00:00', 'userName' => 'Anna', 'reason' => 'Beleg per Mail'] : null;
        $markedPaid = $marked ? ['at' => '2026-12-05T09:00:00+00:00', 'transactionId' => strtoupper(self::TX), 'reason' => 'Kontoauszug'] : null;

        $result = PaymentClearance::decide($payment, $release, $markedPaid, self::AT, self::ORDER_DATE);

        static::assertSame($cleared, $result['cleared'], 'cleared');
        static::assertSame($reason, $result['reason'], 'reason');
        $expectedAt = match ($reason) {
            PaymentClearance::REASON_PAID => self::AT,
            PaymentClearance::REASON_MARKED_PAID => '2026-12-05T09:00:00+00:00',
            PaymentClearance::REASON_DEFERRED => self::ORDER_DATE,
            PaymentClearance::REASON_MANUAL => '2026-12-05T08:00:00+00:00',
            default => null,
        };
        static::assertSame($expectedAt, $result['at'], 'at');
        static::assertSame(['cleared', 'reason', 'at'], array_keys($result));
    }

    public function testMarkedPaidOnlyForThatTransaction(): void
    {
        $result = PaymentClearance::decide(['transactionId' => self::TX, 'state' => 'paid', 'deferred' => false], null,
            ['at' => self::AT, 'transactionId' => '0196000000007000800000000000e031'], '2026-12-05T11:00:00+00:00', self::ORDER_DATE);
        static::assertSame(PaymentClearance::REASON_PAID, $result['reason'], 'Markierung einer älteren Zahlung zählt nicht');
    }

    public function testTexts(): void
    {
        $invoice = ['state' => 'open', 'methodName' => 'Rechnung'];
        static::assertSame('Freigabe von Hand', PaymentClearance::clearedText(PaymentClearance::REASON_MANUAL, $invoice));
        static::assertSame('als bezahlt markiert', PaymentClearance::clearedText(PaymentClearance::REASON_MARKED_PAID, ['state' => 'paid']));
        static::assertSame('Zahlung „paid“', PaymentClearance::clearedText(PaymentClearance::REASON_PAID, ['state' => 'paid']));
        static::assertSame('Rechnung: Zahlung bei Fälligkeit (Zahlung „open“)', PaymentClearance::clearedText(PaymentClearance::REASON_DEFERRED, $invoice));
        static::assertSame('ohne Zahlung', PaymentClearance::clearedText(null, null));
        static::assertSame('Vorkasse, Zahlung „open“', PaymentClearance::openText(['state' => 'open', 'methodName' => 'Vorkasse']));
        static::assertSame('Zahlung „keine“', PaymentClearance::openText(null));
    }

    /** Zahlart-Name: Admin-API in der Sprache des Requests, Protokoll und Automatik in der Sprache der Bestellung. */
    public function testMethodNameLanguage(): void
    {
        if (!class_exists(\Shopware\Core\Defaults::class)) {
            static::markTestSkipped('braucht Shopware (Defaults, Uuid)');
        }
        $system = \Shopware\Core\Defaults::LANGUAGE_SYSTEM;
        $german = '01994d239970718a8f44e92089b804dd';
        static::assertSame([$german, $system], PaymentClearance::languageChain(null, $german), 'ohne Kette: Bestellung, dann System');
        static::assertSame([$system], PaymentClearance::languageChain(null, null));
        static::assertSame([$system], PaymentClearance::languageChain(null, $system));
        static::assertSame([$system, $german], PaymentClearance::languageChain([strtoupper($german)], $system), 'Bestellsprache zuerst, dann Aufrufer');
        static::assertSame([$german, $system], PaymentClearance::languageChain([$system], $german), 'deutsche Bestellung im englischen Admin: Deutsch');
        static::assertSame([$system, $german], PaymentClearance::languageChain([$system, $german], null), 'ohne Bestellsprache: Kette des Aufrufers');
        static::assertSame([$german, $system], PaymentClearance::languageChain(['kaputt', null], $german), 'ungültige IDs fallen weg');

        $names = [$system => 'Paid in advance', strtoupper($german) => 'Vorkasse'];
        static::assertSame('Vorkasse', PaymentClearance::pickName($names, [$german, $system]));
        static::assertSame('Paid in advance', PaymentClearance::pickName($names, [$system, $german]));
        static::assertSame('Paid in advance', PaymentClearance::pickName([$system => 'Paid in advance', $german => '  '], [$german, $system]), 'leerer Name zählt nicht');
        static::assertSame(null, PaymentClearance::pickName([], [$german, $system]));
    }

    public function testReasonTexts(): void
    {
        $open = ['cleared' => false, 'reason' => null, 'payment' => ['state' => 'open', 'methodName' => 'Vorkasse']];
        static::assertSame('Proba: Druckdaten „Wird geprüft“ (sync); Zahlung nicht geklärt (Vorkasse, Zahlung „open“)',
            ArtworkSync::reason('checking', PositionState::ARTWORK_CHECK, PositionState::AWAITING_PAYMENT, 'sync', $open));

        $manual = ['cleared' => true, 'reason' => PaymentClearance::REASON_MANUAL, 'payment' => ['state' => 'open', 'methodName' => 'Vorkasse']];
        static::assertSame('Proba: Druckdaten „Wird geprüft“ (ordo.order.payment_cleared); Zahlung geklärt: Freigabe von Hand',
            ArtworkSync::reason('checking', PositionState::AWAITING_PAYMENT, PositionState::ARTWORK_CHECK, 'ordo.order.payment_cleared', $manual));
        static::assertSame('Proba: Druckdaten „Freigegeben“ (sync); Zahlung geklärt: Freigabe von Hand – Freigabe-Tor offen',
            ArtworkSync::reason('approved', PositionState::AWAITING_PAYMENT, PositionState::RELEASED, 'sync', $manual));

        $invoice = ['cleared' => true, 'reason' => PaymentClearance::REASON_DEFERRED, 'payment' => ['state' => 'open', 'methodName' => 'Rechnung']];
        static::assertSame('Proba: Druckdaten „Freigegeben“ (sync); Rechnung: Zahlung bei Fälligkeit (Zahlung „open“) – Freigabe-Tor offen',
            ArtworkSync::reason('approved', PositionState::ARTWORK_CHECK, PositionState::RELEASED, 'sync', $invoice));
        $paid = ['cleared' => true, 'reason' => PaymentClearance::REASON_PAID, 'payment' => ['state' => 'paid']];
        static::assertSame('Proba: Druckdaten „Freigegeben“ (sync); Zahlung „paid“ – Freigabe-Tor offen',
            ArtworkSync::reason('approved', PositionState::ARTWORK_CHECK, PositionState::RELEASED, 'sync', $paid));
        // ohne Bezug zur Zahlung: nur Druckdaten
        static::assertSame('Proba: Druckdaten „Rückfrage“ (sync)',
            ArtworkSync::reason('question', PositionState::ARTWORK_CHECK, PositionState::AWAITING_INFO, 'sync', $paid));
    }

    public function testBehindGate(): void
    {
        foreach ([PositionState::RELEASED, PositionState::SUPPLIER_ORDERED, PositionState::IN_PRODUCTION, PositionState::SHIPPED] as $state) {
            static::assertSame(true, PaymentGateService::behindGate($state), $state);
        }
        foreach ([PositionState::NEW, PositionState::ARTWORK_CHECK, PositionState::AWAITING_PAYMENT, PositionState::ON_HOLD, PositionState::CANCELLED] as $state) {
            static::assertSame(false, PaymentGateService::behindGate($state), $state);
        }
    }

    public function testReasonRequired(): void
    {
        static::assertSame('Beleg', PaymentGateService::requireReason('  Beleg '));
        foreach ([null, '', '   '] as $empty) {
            $message = null;
            try {
                PaymentGateService::requireReason($empty);
            } catch (\InvalidArgumentException $e) {
                $message = $e->getMessage();
            }
            static::assertSame('Bitte einen Grund angeben.', $message);
        }
    }

    public function testAwaitingPaymentStage(): void
    {
        $stage = StageCatalog::STAGES[StageCatalog::AWAITING_PAYMENT_STAGE];
        static::assertSame([StageCatalog::AREA_ORDER, StageCatalog::CUSTOMER, 'Wartet auf Zahlung', 'Awaiting payment'], \array_slice($stage, 0, 4));
        static::assertSame('warning', $stage[7]);
        static::assertSame('order_received', array_keys(StageCatalog::STAGES)[0], 'Eingang bleibt vorn');
        static::assertSame(StageCatalog::AWAITING_PAYMENT_STAGE, array_keys(StageCatalog::STAGES)[1]);
        static::assertContains(['ordo.position.state_changed', PositionState::AWAITING_PAYMENT, StageCatalog::AWAITING_PAYMENT_STAGE], StageCatalog::TRIGGERS);
    }

    /** E-3 (Vertrag 1.45, 5.28): mit Pecunias `settled` entscheidet Pecunia; Nachweis und Freigabe von Hand bleiben bei Ordo. */
    public function testSettledFromPecunia(): void
    {
        $open = ['transactionId' => self::TX, 'state' => 'open', 'deferred' => false, 'settled' => false];
        static::assertSame(['cleared' => false, 'reason' => null, 'at' => null], PaymentClearance::decide($open, null, null, null, self::ORDER_DATE));
        static::assertSame('paid', PaymentClearance::decide(['settled' => true] + $open, null, null, null, self::ORDER_DATE)['reason']);
        static::assertSame(self::ORDER_DATE, PaymentClearance::decide(['settled' => true] + $open, null, null, null, self::ORDER_DATE)['at'], 'ohne Zahlzeitpunkt das Bestelldatum');
        static::assertSame('deferred_method', PaymentClearance::decide(['settled' => true, 'deferred' => true] + $open, null, null, null, self::ORDER_DATE)['reason']);
        // Shopware sagt „bezahlt“, Pecunia aber nicht: Pecunia gilt
        static::assertSame(false, PaymentClearance::decide(['state' => 'paid'] + $open, null, null, self::AT, self::ORDER_DATE)['cleared']);
        static::assertSame('proof_release', PaymentClearance::decide($open, null, null, null, null, ['status' => 'unconfirmed', 'at' => self::AT])['reason']);
        static::assertSame('manual_release', PaymentClearance::decide($open, ['at' => self::AT], null, null, null)['reason']);
    }

    /** V-25 (22.12.): Pecunias `settled`-Override ohne Zahlung darf nicht abbrechen und ändert den Status nicht. */
    public function testOverrideStateWithoutTransaction(): void
    {
        static::assertSame('paid', PaymentClearance::overrideState(['settled' => false], self::TX, 'paid'));
        static::assertSame('paid', PaymentClearance::overrideState(null, self::TX, 'paid'));
        static::assertSame('open', PaymentClearance::overrideState(['transactionId' => strtoupper(self::TX), 'state' => 'open'], self::TX, 'paid'));
        static::assertSame('paid', PaymentClearance::overrideState(['transactionId' => str_repeat('a', 32), 'state' => 'open'], self::TX, 'paid'));
    }
}
