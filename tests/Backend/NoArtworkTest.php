<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Service\ArtworkGate;
use Lohndruckerei\Ordo\Service\ArtworkSync;
use Lohndruckerei\Ordo\Service\PositionState;
use PHPUnit\Framework\TestCase;

/**
 * Positionen ohne Druck (SW10501, Probedurchlauf 09.12., Benutzer „Ordo behebt bis 14.12.“): ohne Proba-Akte nur das
 * Zahlungstor, danach „Für Produktion frei“.
 */
class NoArtworkTest extends TestCase
{
    public function testRequiresArtwork(): void
    {
        static::assertSame(true, ArtworkGate::requiresArtwork(['ldMensura' => ['configuration' => ['schema' => 1]]]));
        static::assertSame(true, ArtworkGate::requiresArtwork(['ldProba' => ['required' => true]]));
        static::assertSame(false, ArtworkGate::requiresArtwork(['productNumber' => 'SW10501']), 'Zubehör ohne Druck');
        static::assertSame(false, ArtworkGate::requiresArtwork(['ldProba' => ['required' => false]]));
        static::assertSame(false, ArtworkGate::requiresArtwork(null));
    }

    public function testStatusFor(): void
    {
        static::assertSame('approved', ArtworkGate::statusFor('approved', null), 'Proba hat Vorrang');
        static::assertSame(ArtworkGate::NOT_REQUIRED, ArtworkGate::statusFor(null, ['productNumber' => 'SW10501']));
        static::assertSame(null, ArtworkGate::statusFor(null, ['ldMensura' => ['configuration' => []]]), 'Proba legt die Akte noch an');
    }

    public function testGate(): void
    {
        $n = ArtworkGate::NOT_REQUIRED;
        static::assertSame(PositionState::AWAITING_PAYMENT, ArtworkGate::target(PositionState::NEW, $n, false), 'Vorkasse offen');
        static::assertSame(PositionState::RELEASED, ArtworkGate::target(PositionState::NEW, $n, true), 'bezahlt bzw. Rechnung');
        static::assertSame(PositionState::RELEASED, ArtworkGate::target(PositionState::AWAITING_PAYMENT, $n, true), 'nach der Zahlung');
        static::assertSame(null, ArtworkGate::target(PositionState::ON_HOLD, $n, true), 'angehalten bleibt');
        static::assertSame(null, ArtworkGate::target(PositionState::RELEASED, $n, true));
    }

    public function testReason(): void
    {
        $text = ArtworkSync::reason(ArtworkGate::NOT_REQUIRED, PositionState::NEW, PositionState::AWAITING_PAYMENT, 'order_placed', ['cleared' => false, 'reason' => null, 'payment' => null]);
        static::assertSame(true, str_starts_with($text, 'Keine Druckdaten nötig (order_placed); Zahlung nicht geklärt'), $text);
    }
}
