<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

/**
 * Freigabe-Tor (KONZEPT 4.2): Eine Position geht erst an Lieferant oder Produktion, wenn die Druckdaten freigegeben
 * sind und die Zahlung erfüllt ist. Hier steht nur die Regel, ohne Datenbank; den Abgleich macht ArtworkSync.
 *
 * Druckdaten: Status aus Proba (`ArtworkStatusProvider`, Schlüssel wie Proba `ArtworkStatus`, nur als Strings, damit
 * Ordo ohne Proba lauffähig bleibt). Zahlung (Schritt 6a): letzte Shopware-Zahlung bezahlt oder autorisiert;
 * Rechnungskauf/SEPA (E1) folgen mit Schritt 6b.
 */
final class ArtworkGate
{
    /** Proba-Status => Ordo-Positionsstatus. Fehlt ein Status hier, ändert Ordo nichts. */
    public const ARTWORK_STATES = [
        'missing' => PositionState::AWAITING_ARTWORK,
        'external_pending' => PositionState::AWAITING_ARTWORK,
        'in_work' => PositionState::ARTWORK_CHECK,
        'checking' => PositionState::ARTWORK_CHECK,
        'manual_review' => PositionState::ARTWORK_CHECK,
        'customer_action' => PositionState::ARTWORK_REJECTED,
        'question' => PositionState::AWAITING_INFO,
        'awaiting_approval' => PositionState::AWAITING_APPROVAL,
    ];

    /** Proba-Status, in denen die Druckdaten druckfertig sind (Druckdaten-Hälfte des Tors offen). */
    public const ARTWORK_READY = ['approved', 'released'];

    /** Shopware-Zahlungsstatus (`order_transaction.state`), die als erfüllt gelten. */
    public const PAYMENT_DONE = ['paid', 'authorized'];

    /** Aus diesen Ordo-Status darf die Automatik schalten: vor dem Tor, aber nie aus „Angehalten“. */
    public const AUTOMATIC_FROM = [
        PositionState::NEW, PositionState::AWAITING_INFO, PositionState::AWAITING_ARTWORK, PositionState::ARTWORK_CHECK,
        PositionState::ARTWORK_REJECTED, PositionState::AWAITING_APPROVAL, PositionState::AWAITING_PAYMENT,
    ];

    /** Zielstatus => Aktion der Status-Maschine (PositionState::ACTIONS). */
    public const ACTIONS = [
        PositionState::AWAITING_INFO => 'request_info',
        PositionState::AWAITING_ARTWORK => 'request_artwork',
        PositionState::ARTWORK_CHECK => 'check_artwork',
        PositionState::ARTWORK_REJECTED => 'reject_artwork',
        PositionState::AWAITING_APPROVAL => 'request_approval',
        PositionState::AWAITING_PAYMENT => 'request_payment',
        PositionState::RELEASED => 'release',
    ];

    private function __construct()
    {
    }

    public static function artworkReady(?string $artworkStatus): bool
    {
        return \in_array($artworkStatus, self::ARTWORK_READY, true);
    }

    public static function paymentDone(?string $paymentState): bool
    {
        return \in_array($paymentState, self::PAYMENT_DONE, true);
    }

    /**
     * Zielstatus der Position nach Proba und Zahlung, oder null (nichts zu tun: kein Proba-Status, unbekannter
     * Status, Position schon hinter dem Tor oder angehalten, oder schon im Ziel).
     */
    public static function target(?string $currentState, ?string $artworkStatus, ?string $paymentState): ?string
    {
        if ($artworkStatus === null || !\in_array($currentState, self::AUTOMATIC_FROM, true)) {
            return null;
        }

        if (self::artworkReady($artworkStatus)) {
            $target = self::paymentDone($paymentState) ? PositionState::RELEASED : PositionState::AWAITING_PAYMENT;
        } else {
            $target = self::ARTWORK_STATES[$artworkStatus] ?? null;
        }

        return $target === $currentState ? null : $target;
    }
}
