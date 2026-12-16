<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

/**
 * Freigabe-Tor (KONZEPT 4.2): Eine Position geht erst an Lieferant oder Produktion, wenn die Druckdaten freigegeben
 * sind und die Zahlung erfüllt ist. Hier steht nur die Regel, ohne Datenbank; den Abgleich macht ArtworkSync.
 *
 * Druckdaten: Status aus Proba (`ArtworkStatusProvider`, Schlüssel wie Proba `ArtworkStatus`, nur als Strings, damit
 * Ordo ohne Proba lauffähig bleibt). Zahlung (Schritt 6a): letzte Shopware-Zahlung bezahlt oder autorisiert.
 * Zahlarten ohne Zahlungseingang am Tor (KONZEPT E29, Einstellung `gateDeferredPaymentMethods`, Vorgabe Rechnung,
 * Lastschrift und Nachnahme): dort gilt die Zahlung als erfüllt, solange sie nicht gescheitert, storniert, erstattet oder
 * zurückgebucht ist. Ob die Zahlung geklärt ist, entscheidet PaymentClearance (E30, auch Freigabe von Hand); bei jedem
 * Wechsel gleicht PaymentGateService die Bestellung neu ab.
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

    /** Deutsche Namen der Proba-Status fürs Protokoll (Befund Testtag 15.12.: „manual_review“ stand englisch in der Akte). */
    public const ARTWORK_LABELS = [
        'missing' => 'Fehlen', 'external_pending' => 'Kommen extern', 'in_work' => 'In Arbeit', 'checking' => 'Wird geprüft',
        'manual_review' => 'Manuelle Prüfung', 'customer_action' => 'Neue Daten nötig', 'question' => 'Rückfrage',
        'awaiting_approval' => 'Warten auf Kundenfreigabe', 'approved' => 'Freigegeben', 'released' => 'Übergeben',
        'exchange_requested' => 'Austausch angefragt', 'cancelled' => 'Storniert',
    ];

    /**
     * Position ohne Druck (Zubehör, z. B. Abstandshalter SW10501; Probedurchlauf 09.12., Benutzer „Ordo behebt bis 14.12.“):
     * keine Druckdaten nötig, die Druckdaten-Hälfte des Tors ist offen, nur die Zahlung zählt. Begriff wie Proba
     * (`state: not_required`).
     */
    public const NOT_REQUIRED = 'not_required';

    /** Proba-Status, in denen die Druckdaten druckfertig sind (Druckdaten-Hälfte des Tors offen). */
    public const ARTWORK_READY = ['approved', 'released', self::NOT_REQUIRED];

    /**
     * Shopware-Zahlungsstatus (`order_transaction.state`), die als erfüllt gelten. `refunded_partially` (Vertrag 1.18):
     * Das Geld ist eingegangen, ein Teil wurde erstattet (z. B. Preisnachlass aus einer Reklamation); das Tor bleibt offen.
     */
    public const PAYMENT_DONE = ['paid', 'authorized', 'refunded_partially'];

    /** Teilzahlung (z. B. aus Pecunias OP-Liste): Tor bleibt zu, Anzeige „teilweise bezahlt“, Erinnerung läuft weiter (ab 1.27). */
    public const PAYMENT_PARTIAL = ['paid_partially'];

    /**
     * Eine Zuordnung „Zahlstatus“ für alle Plugins (ab Vertrag 1.27, admin-api.md 5.3.1, Welle 1 O7): Shopware-Zustand von
     * `order_transaction` → `paid` (bezahlt, öffnet das Tor), `partial`, `refunded`, `failed` oder `open`. Pecunia und Partnerportal
     * lesen dieselbe Tabelle. „Nachweis, unbestätigt“ ist kein Shopware-Zustand, sondern ein Ordo-Kennzeichen (5.15.2).
     */
    public static function paymentGroup(?string $state): string
    {
        return match (true) {
            \in_array($state, self::PAYMENT_DONE, true) => 'paid',
            \in_array($state, self::PAYMENT_PARTIAL, true) => 'partial',
            $state === 'refunded' => 'refunded',
            \in_array($state, self::PAYMENT_BLOCKED, true) => 'failed',
            default => 'open',
        };
    }

    /**
     * Zahlungsstatus, die auch bei Zahlarten ohne Zahlungseingang (E29) das Tor schließen: gescheitert, storniert,
     * voll erstattet, zurückgebucht (z. B. Rücklastschrift). Teilerstattet gilt als bezahlt (PAYMENT_DONE, Vertrag 1.18).
     */
    public const PAYMENT_BLOCKED = ['failed', 'cancelled', 'refunded', 'chargeback'];

    /**
     * Vorgabe der Einstellung `gateDeferredPaymentMethods`, solange sie nie gespeichert wurde (technische Namen): Rechnung,
     * Lastschrift, Nachnahme und „Rechnung 30 Tage“ aus Pecunia (nur der Name, ohne Pecunia passt er auf nichts).
     */
    public const DEFERRED_DEFAULT = ['payment_invoicepayment', 'payment_debitpayment', 'payment_cashpayment', 'ld_pecunia_invoice_30'];

    /** Systemkonfiguration: Shopware-Zahlarten (IDs), bei denen das Tor nicht auf den Zahlungseingang wartet. */
    public const CONFIG_DEFERRED = 'LdOrdo.config.gateDeferredPaymentMethods';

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

    /**
     * Braucht die Bestellposition Druckdaten? Dieselbe Regel wie Proba (`OrderArtworkService::requiresArtwork`), nur über
     * den Payload: Mensura-Konfiguration (`ldMensura.configuration`) oder Proba-Kennzeichen `ldProba.required`.
     *
     * @param array<string, mixed>|null $payload
     */
    public static function requiresArtwork(?array $payload): bool
    {
        if (\is_array($payload['ldMensura']['configuration'] ?? null)) {
            return true;
        }

        return ($payload['ldProba']['required'] ?? false) === true;
    }

    /**
     * Druckdaten-Status einer Position: der von Proba, sonst `not_required` bei Positionen ohne Druck, sonst null
     * (Proba hat die Position noch nicht angelegt – nichts tun).
     *
     * @param array<string, mixed>|null $payload
     */
    public static function statusFor(?string $probaStatus, ?array $payload): ?string
    {
        if ($probaStatus !== null) {
            return $probaStatus;
        }

        return self::requiresArtwork($payload) ? null : self::NOT_REQUIRED;
    }

    public static function artworkReady(?string $artworkStatus): bool
    {
        return \in_array($artworkStatus, self::ARTWORK_READY, true);
    }

    /**
     * @param bool $deferred Zahlart ohne Zahlungseingang am Tor (E29): erfüllt, solange es eine Zahlung gibt und sie
     *                       nicht in PAYMENT_BLOCKED steht
     */
    public static function paymentDone(?string $paymentState, bool $deferred = false): bool
    {
        if (\in_array($paymentState, self::PAYMENT_DONE, true)) {
            return true;
        }

        return $deferred && $paymentState !== null && !\in_array($paymentState, self::PAYMENT_BLOCKED, true);
    }

    /**
     * Gehört die Zahlart zu denen ohne Zahlungseingang am Tor? `$configured` ist der Wert der Einstellung (IDs) oder
     * null, solange sie nie gespeichert wurde – dann gilt DEFERRED_DEFAULT nach technischem Namen. Eine leere Liste
     * heißt: keine Zahlart, alle warten auf den Zahlungseingang.
     *
     * @param list<string>|null $configured
     */
    public static function deferredMethod(?array $configured, ?string $paymentMethodId, ?string $technicalName): bool
    {
        if ($configured === null) {
            return $technicalName !== null && \in_array($technicalName, self::DEFERRED_DEFAULT, true);
        }

        return $paymentMethodId !== null && \in_array(strtolower($paymentMethodId), array_map(static fn ($id): string => strtolower((string) $id), $configured), true);
    }

    /**
     * Lesbarer Grund fürs Protokoll, wenn die Zahlungs-Hälfte nach E29 erfüllt ist, z. B. „Rechnung: Zahlung bei
     * Fälligkeit (Zahlung „open“)“. Bei bezahlt oder autorisiert null (dann reicht der Zahlungsstatus).
     */
    public static function deferredReason(?string $paymentState, bool $deferred, ?string $paymentMethodName): ?string
    {
        if (!$deferred || \in_array($paymentState, self::PAYMENT_DONE, true) || !self::paymentDone($paymentState, true)) {
            return null;
        }
        $name = trim((string) $paymentMethodName);

        return \sprintf('%s: Zahlung bei Fälligkeit (Zahlung „%s“)', $name !== '' ? $name : 'Zahlart ohne Zahlungseingang', (string) $paymentState);
    }

    /**
     * Zielstatus der Position nach Proba und Zahlung, oder null (nichts zu tun: kein Proba-Status, unbekannter
     * Status, Position schon hinter dem Tor oder angehalten, oder schon im Ziel).
     *
     * Zahlungstor E30 (admin-api.md 1.1, 5.3): Ist die Zahlung der Bestellung nicht geklärt (PaymentClearance), steht jede
     * Position vor dem Tor mit Proba-Eintrag auf „Warten auf Zahlung“, egal welcher Druckdaten-Status – Proba prüft dann
     * noch nicht. Erst nach der Klärung folgt der Status wieder den Druckdaten.
     *
     * @param bool $paymentCleared Zahlung der Bestellung geklärt (bezahlt, E29, von Hand freigegeben, als bezahlt markiert)
     */
    public static function target(?string $currentState, ?string $artworkStatus, bool $paymentCleared): ?string
    {
        if ($artworkStatus === null || !\in_array($currentState, self::AUTOMATIC_FROM, true)) {
            return null;
        }

        if (!$paymentCleared) {
            $target = PositionState::AWAITING_PAYMENT;
        } elseif (self::artworkReady($artworkStatus)) {
            $target = PositionState::RELEASED;
        } else {
            $target = self::ARTWORK_STATES[$artworkStatus] ?? null;
        }

        return $target === $currentState ? null : $target;
    }
}
