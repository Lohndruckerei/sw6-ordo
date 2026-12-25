<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

/**
 * Paketschein bzw. Sendung storniert (`ld_vectura.shipment.cancelled`, Befund Vectura-Browserprüfung 25.12., Bestellung 2610111),
 * ohne Shopware testbar: was mit einer Position passiert, deren Menge (ganz oder teilweise) in der stornierten Sendung steckte.
 *
 * Mengen wie beim Versand (InternalShipmentRules): Ordo zählt die gemeldeten Mengen je Position aus dem eigenen Protokoll
 * `shipment_reported` je `shipmentId`. Eine stornierte Sendung zählt danach nicht mehr mit (Protokoll `shipment_cancelled`
 * mit `cancelledShipmentId`). Was übrig bleibt (`remaining`), steckt noch in gültigen, nicht stornierten Sendungen.
 *
 * - REVERT: Position steht auf „Komplett versendet“, die übrige Menge reicht nicht mehr → zurück auf „Versandbereit“
 *   (`move_ready_to_ship`, auch bei Lieferanten-Positionen: die Ware liegt ja schon im Haus, sonst gäbe es keine eigene Sendung).
 * - KEEP_SHIPPED: andere gültige Sendungen tragen die ganze Menge → Status bleibt, nur Protokoll.
 * - STAGE_ONLY: Position war nicht (mehr) „Komplett versendet“ (z. B. Teilmenge) → Status bleibt, nur der Stand folgt der Menge.
 * - FINISHED: zugestellt oder storniert → nichts außer Protokoll.
 */
final class ShipmentCancelRules
{
    public const TYPE = 'shipment_cancelled';
    public const EVENT = 'ld_vectura.shipment.cancelled';

    public const REVERT = 'revert';
    public const KEEP_SHIPPED = 'keep_shipped';
    public const STAGE_ONLY = 'stage_only';
    public const FINISHED = 'finished';

    /** Zielstatus nach dem Storno und die Aktion dorthin (Weiterleiten, erlaubt aus `shipped`). */
    public const TARGET_STATE = PositionState::READY_TO_SHIP;
    public const ACTION = PositionState::MOVE_PREFIX . PositionState::READY_TO_SHIP;

    /** Stände danach: noch Menge in gültigen Sendungen → „Teilweise versendet“, sonst „Übergabe an Versand“. */
    public const STAGE_PARTIAL = 'shipping_partially_shipped';
    public const STAGE_OPEN = 'shipping_handover';
    public const STAGE_SHIPPED = 'shipping_shipped';

    private function __construct()
    {
    }

    public static function decide(?string $state, int $remaining, int $positionQuantity): string
    {
        if ($state === PositionState::DELIVERED || $state === PositionState::CANCELLED) {
            return self::FINISHED;
        }
        if ($state !== PositionState::SHIPPED) {
            return self::STAGE_ONLY;
        }

        return $remaining >= max(1, $positionQuantity) ? self::KEEP_SHIPPED : self::REVERT;
    }

    /** Stand nach dem Storno; null = Stand bleibt (andere Sendungen tragen die ganze Menge, oder Position ist fertig). */
    public static function stage(string $decision, int $remaining): ?string
    {
        if (!\in_array($decision, [self::REVERT, self::STAGE_ONLY], true)) {
            return null;
        }

        return $remaining > 0 ? self::STAGE_PARTIAL : self::STAGE_OPEN;
    }

    /**
     * Wer storniert hat: Name aus Vecturas `actor` (Benutzer) oder „Automatik“.
     *
     * @param mixed $actor Vectura `actor` {type, userId, name}
     */
    public static function actorName(mixed $actor): string
    {
        $name = \is_array($actor) && \is_string($actor['name'] ?? null) ? trim($actor['name']) : '';

        return $name !== '' ? $name : 'Automatik';
    }

    /**
     * Protokolltext, z. B. „Paketschein storniert (TEST-261225-2YLLPN, von Lisa Versand): 2 Stück nicht mehr versendet, noch 0 von 2
     * in gültigen Sendungen – Position zurück auf „Versandbereit““.
     *
     * @param list<mixed> $trackingCodes
     */
    public static function message(string $decision, array $trackingCodes, string $actor, int $cancelled, int $remaining, int $positionQuantity, ?string $state): string
    {
        $codes = implode(', ', array_filter(array_map(static fn (mixed $c): string => \is_scalar($c) ? trim((string) $c) : '', $trackingCodes)));
        $label = static fn (?string $s): string => PositionState::STATES[$s][0] ?? (string) $s;
        $head = \sprintf('Paketschein storniert (%s, %s): %d Stück nicht mehr versendet, noch %d von %d in gültigen Sendungen',
            $codes !== '' ? $codes : 'ohne Sendungsnummer', $actor === 'Automatik' ? 'Automatik' : 'von ' . $actor, $cancelled, min($remaining, max(1, $positionQuantity)), max(1, $positionQuantity));

        return $head . match ($decision) {
            self::REVERT => \sprintf(' – Position zurück auf „%s“', $label(self::TARGET_STATE)),
            self::KEEP_SHIPPED => \sprintf(' – Position bleibt „%s“', $label($state)),
            default => \sprintf(' – Status bleibt „%s“', $label($state)),
        };
    }

    /** Grund des Statuswechsels, z. B. „Paketschein storniert (TEST-261225-2YLLPN)“. */
    public static function reason(array $trackingCodes): string
    {
        $codes = implode(', ', array_filter(array_map(static fn (mixed $c): string => \is_scalar($c) ? trim((string) $c) : '', $trackingCodes)));

        return 'Paketschein storniert' . ($codes !== '' ? ' (' . $codes . ')' : '');
    }

    /** Grund für andere Positionen, deren „Abgeschlossen“ zurückgenommen wird. */
    public static function reopenReason(array $trackingCodes): string
    {
        return 'Abschluss zurückgenommen: ' . self::reason($trackingCodes) . ' bei einer anderen Position';
    }
}
