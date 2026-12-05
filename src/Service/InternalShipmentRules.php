<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

/**
 * Interne Positionen automatisch auf „Versendet“ (KONZEPT E33), ohne Shopware testbar: was eine Vectura-Meldung
 * `ld_vectura.shipment.shipped` mit einer internen Position macht.
 *
 * Regel für Mengen: Ordo zählt die gemeldeten Mengen je Position über alle Sendungen zusammen (jede Meldung einmal,
 * erkannt am `eventId`). Erst wenn die Summe die Menge der Position erreicht, schaltet Ordo um; vorher steht die Teilmenge
 * nur im Protokoll. Fehlt `quantity`, gilt wie bei Vectura „die ganze offene Menge“.
 */
final class InternalShipmentRules
{
    public const TYPE = 'shipment_reported';

    public const SHIP = 'ship';
    public const PARTIAL = 'partial';
    public const FINISHED = 'finished';
    public const NOT_SWITCHABLE = 'not_switchable';

    /** Aus diesen Status schaltet Ordo automatisch auf „Versendet“ (nach der Freigabe, intern unterwegs). */
    public const SWITCHABLE = [PositionState::RELEASED, PositionState::IN_PRODUCTION, PositionState::READY_TO_SHIP];

    /** Intern = Ziel `internal` und keine Lieferantenbestellung. */
    public static function isInternal(?string $target, bool $hasSupplierOrder): bool
    {
        return $target === AssignmentService::TARGET_INTERNAL && !$hasSupplierOrder;
    }

    /** Gemeldete Menge dieser Meldung; null = ganze offene Menge (nie negativ). */
    public static function quantity(mixed $reported, int $positionQuantity, int $before): int
    {
        if (is_numeric($reported)) {
            return max(0, (int) $reported);
        }

        return max(0, $positionQuantity - $before);
    }

    /**
     * Entscheidung je Position: SHIP (umschalten), PARTIAL (Teilmenge, nur Protokoll), FINISHED (schon versendet,
     * zugestellt oder storniert, nur Protokoll) oder NOT_SWITCHABLE (z. B. angehalten oder noch vor der Freigabe, nur
     * Protokoll – ein Mitarbeiter entscheidet).
     */
    public static function decide(string $state, int $total, int $positionQuantity): string
    {
        if (\in_array($state, PositionState::FINISHED, true)) {
            return self::FINISHED;
        }
        if ($total < max(1, $positionQuantity)) {
            return self::PARTIAL;
        }

        return \in_array($state, self::SWITCHABLE, true) ? self::SHIP : self::NOT_SWITCHABLE;
    }

    /** Aktion der Status-Maschine für SHIP: aus „Versandbereit“ der normale Schritt, sonst Weiterleiten. */
    public static function action(string $state): string
    {
        return $state === PositionState::READY_TO_SHIP ? 'ship' : PositionState::MOVE_PREFIX . PositionState::SHIPPED;
    }

    public static function message(string $decision, int $quantity, int $total, int $positionQuantity, string $state, ?string $source): string
    {
        $from = $source !== null && $source !== '' ? ' (' . $source . ')' : '';
        $amount = \sprintf('%d Stück, insgesamt %d von %d', $quantity, $total, $positionQuantity);

        return match ($decision) {
            self::SHIP => \sprintf('Versand gemeldet%s: %s – Position auf „Versendet“', $from, $amount),
            self::PARTIAL => \sprintf('Teilmenge versendet%s: %s – Position bleibt, bis die ganze Menge versendet ist', $from, $amount),
            self::FINISHED => \sprintf('Versand gemeldet%s: %s – Position ist schon „%s“', $from, $amount, PositionState::STATES[$state][0] ?? $state),
            default => \sprintf('Versand gemeldet%s: %s – Position steht auf „%s“, nicht automatisch umgeschaltet', $from, $amount, PositionState::STATES[$state][0] ?? $state),
        };
    }

    /** Grund des Statuswechsels im Protokoll, z. B. „Vectura: versendet (opus:4711), 2 von 2 Stück“. */
    public static function reason(?string $source, int $total, int $positionQuantity): string
    {
        return \sprintf('Vectura: versendet%s, %d von %d Stück', $source !== null && $source !== '' ? ' (' . $source . ')' : '', $total, $positionQuantity);
    }
}
