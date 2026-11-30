<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Service\ArtworkGate;
use Lohndruckerei\Ordo\Service\PositionState;
use PHPUnit\Framework\TestCase;

/**
 * Regel des Freigabe-Tors (Schritt 6a): Proba-Status und Zahlung → Ordo-Positionsstatus.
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
