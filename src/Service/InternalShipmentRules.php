<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

/**
 * Interne Positionen automatisch auf „Komplett versendet“ (KONZEPT E33), ohne Shopware testbar: was eine Vectura-Meldung
 * `ld_vectura.shipment.shipped` mit einer internen Position macht.
 *
 * Regel für Mengen: Ordo zählt die gemeldeten Mengen je Position über alle Sendungen zusammen (jede Meldung einmal,
 * erkannt am `eventId`). Erst wenn die Summe die Menge der Position erreicht, schaltet Ordo um; vorher steht die Teilmenge
 * nur im Protokoll. Fehlt `quantity`, gilt wie bei Vectura „die ganze offene Menge“.
 *
 * Teilversand (KONZEPT E34, Vertrag 1.5): Die Summe gilt für jede gemeldete Position (auch Lieferant), umgeschaltet werden
 * nur interne. Angezeigt wird sie höchstens bis zur Positionsmenge, eine Mehrmenge steht als Hinweis im Text. Den Stand
 * setzt Ordo je Position: unter der Menge „Teilweise versendet“ (Schlüssel `partial`), sonst „Komplett versendet“.
 *
 * V3 (2026-12-08): Auch **Lieferanten-Positionen** (mit Lieferantenbestellung), die in einer Vectura-Sendung stecken, gehen
 * auf „Komplett versendet“ – z. B. Ware kam vom Lieferanten in die Lohndruckerei und geht mit eigener Sendung zum Kunden.
 * Nur aus `supplier_ordered` und `ready_to_ship` (wie Versandmeldungen der Lieferanten), Aktion `ship`. Ausgenommen bleiben
 * die eigenen Übergaben (`ordo:…`) und Ersatzsendungen von Reklamationen (schon vorher aussortiert). Hat LieferLotse die
 * Position schon versendet (`supplier_order_shipped`), ist sie fertig (FINISHED) und wird nur protokolliert – und umgekehrt.
 */
final class InternalShipmentRules
{
    public const TYPE = 'shipment_reported';

    public const SHIP = 'ship';
    public const PARTIAL = 'partial';
    public const FINISHED = 'finished';
    public const NOT_SWITCHABLE = 'not_switchable';
    public const NOT_INTERNAL = 'not_internal';

    /** Aus diesen Status schaltet Ordo automatisch auf „Komplett versendet“ (nach der Freigabe, intern unterwegs). */
    public const SWITCHABLE = [PositionState::RELEASED, PositionState::IN_PRODUCTION, PositionState::READY_TO_SHIP];

    /** V3: Lieferanten-Positionen in einer Vectura-Sendung (wie SupplierReplyRules::SHIPPABLE). */
    public const SUPPLIER_SWITCHABLE = [PositionState::SUPPLIER_ORDERED, PositionState::READY_TO_SHIP];

    /** Intern = Ziel `internal` und keine Lieferantenbestellung. */
    public static function isInternal(?string $target, bool $hasSupplierOrder): bool
    {
        return $target === AssignmentService::TARGET_INTERNAL && !$hasSupplierOrder;
    }

    /** V3: Lieferanten-Position = es gibt eine Lieferantenbestellung (Ziel egal). */
    public static function isSupplier(bool $hasSupplierOrder): bool
    {
        return $hasSupplierOrder;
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
     * Mengen einer Meldung je Position (Vertrag 1.5–1.7): `quantity` = diese Meldung, `sum` = ungekürzte Summe,
     * `total` = Summe begrenzt auf die Positionsmenge, `excess` = Mehrmenge.
     * - F25 a: Ohne Stückzahl gilt die ganze offene Menge („komplett versendet“) – ist die Position aber schon fertig, ist
     *   es ein weiteres Paket: Menge 0, nur Sendungsnummer ins Protokoll (`parcel`).
     * - Nach „Auf Teilweise versendet zurücksetzen“ (Summe schon voll, Position nicht mehr fertig) schließt die nächste
     *   Meldung ab, ohne Mehrmenge (`resumed`).
     *
     * @return array{quantity: int, sum: int, total: int, excess: int, parcel: bool, resumed: bool}
     */
    public static function count(mixed $reported, int $positionQuantity, int $before, ?string $state): array
    {
        $positionQuantity = max(1, $positionQuantity);
        $before = max(0, $before);
        $finished = $state !== null && \in_array($state, PositionState::FINISHED, true);
        if ($finished && !is_numeric($reported)) {
            return ['quantity' => 0, 'sum' => $before, 'total' => self::capped($before, $positionQuantity), 'excess' => 0, 'parcel' => true, 'resumed' => false];
        }
        $quantity = self::quantity($reported, $positionQuantity, $before);
        $sum = $before + $quantity;
        if (!$finished && $before >= $positionQuantity) {
            return ['quantity' => $quantity, 'sum' => $sum, 'total' => $positionQuantity, 'excess' => 0, 'parcel' => false, 'resumed' => true];
        }

        return ['quantity' => $quantity, 'sum' => $sum, 'total' => self::capped($sum, $positionQuantity),
            'excess' => self::excess($sum, $positionQuantity), 'parcel' => false, 'resumed' => false];
    }

    /**
     * Entscheidung je Position: SHIP (umschalten), PARTIAL (Teilmenge, nur Protokoll), FINISHED (schon versendet,
     * zugestellt oder storniert, nur Protokoll), NOT_INTERNAL (ganze Menge, aber weder interne Position noch
     * Lieferantenbestellung: Status bleibt, ab 1.5; Lieferanten-Positionen seit V3 wie interne) oder NOT_SWITCHABLE (z. B. angehalten oder noch vor der Freigabe, nur Protokoll – ein Mitarbeiter entscheidet).
     */
    public static function decide(string $state, int $total, int $positionQuantity, bool $internal = true, bool $supplier = false): string
    {
        if (\in_array($state, PositionState::FINISHED, true)) {
            return self::FINISHED;
        }
        if ($total < max(1, $positionQuantity)) {
            return self::PARTIAL;
        }
        if ($internal) {
            return \in_array($state, self::SWITCHABLE, true) ? self::SHIP : self::NOT_SWITCHABLE;
        }
        if ($supplier) {
            return \in_array($state, self::SUPPLIER_SWITCHABLE, true) ? self::SHIP : self::NOT_SWITCHABLE;
        }

        return self::NOT_INTERNAL;
    }

    /** Angezeigte Summe: höchstens die Positionsmenge (keine „2 von 1“). */
    public static function capped(int $total, int $positionQuantity): int
    {
        return min($total, max(1, $positionQuantity));
    }

    /** Mehrmenge über der Positionsmenge, sonst 0. */
    public static function excess(int $total, int $positionQuantity): int
    {
        return max(0, $total - max(1, $positionQuantity));
    }

    /** Schlüssel für den Stand zu `ld_vectura.shipment.shipped`: `partial` unter der Menge, sonst null („Komplett versendet“). */
    public static function stageKey(int $total, int $positionQuantity): ?string
    {
        return $total < max(1, $positionQuantity) ? StageCatalog::KEY_PARTIAL : null;
    }

    /** Aktion der Status-Maschine für SHIP: aus „Versandbereit“ der normale Schritt, sonst Weiterleiten. */
    public static function action(string $state): string
    {
        return \in_array($state, [PositionState::READY_TO_SHIP, PositionState::SUPPLIER_ORDERED], true) ? 'ship' : PositionState::MOVE_PREFIX . PositionState::SHIPPED;
    }

    public static function message(string $decision, int $quantity, int $total, int $positionQuantity, string $state, ?string $source, ?int $excess = null, bool $quantityUnknown = false): string
    {
        $from = self::from($source, $quantityUnknown);
        $amount = \sprintf('%d Stück, insgesamt %d von %d', $quantity, self::capped($total, $positionQuantity), $positionQuantity);
        $excess ??= self::excess($total, $positionQuantity);
        $note = $excess > 0 ? \sprintf('; Mehrmenge gemeldet (%d statt %d)', $total, max(1, $positionQuantity)) : '';

        return match ($decision) {
            self::SHIP => \sprintf('Versand gemeldet%s: %s – Position auf „%s“', $from, $amount, PositionState::STATES[PositionState::SHIPPED][0]),
            self::PARTIAL => \sprintf('Teilmenge versendet%s: %s – Position bleibt, bis die ganze Menge versendet ist', $from, $amount),
            self::FINISHED => \sprintf('Versand gemeldet%s: %s – Position ist schon „%s“', $from, $amount, PositionState::STATES[$state][0] ?? $state),
            self::NOT_INTERNAL => \sprintf('Versand gemeldet%s: %s – weder interne Position noch Lieferantenbestellung, Status bleibt „%s“', $from, $amount, PositionState::STATES[$state][0] ?? $state),
            default => \sprintf('Versand gemeldet%s: %s – Position steht auf „%s“, nicht automatisch umgeschaltet', $from, $amount, PositionState::STATES[$state][0] ?? $state),
        } . $note;
    }

    /**
     * Weiteres Paket ohne Stückzahl zu einer fertigen Position (F25 a), z. B. „Weiteres Paket gemeldet (opus:4711):
     * 00340434 – Position ist schon „Komplett versendet“, Menge unverändert“.
     *
     * @param list<mixed> $trackingCodes
     */
    public static function parcelMessage(?string $source, array $trackingCodes, string $state, bool $quantityUnknown = false): string
    {
        $codes = implode(', ', array_filter(array_map(static fn (mixed $code): string => \is_scalar($code) ? trim((string) $code) : '', $trackingCodes)));

        return \sprintf('Weiteres Paket gemeldet%s: %s – Position ist schon „%s“, Menge unverändert',
            self::from($source, $quantityUnknown), $codes !== '' ? $codes : 'ohne Sendungsnummer', PositionState::STATES[$state][0] ?? $state);
    }

    /** Herkunft in Klammern, z. B. „ (opus:4711)“, mit Vectura `quantityUnknown` (vec-22-1 b) „ (opus:4711, Menge unbekannt)“. */
    private static function from(?string $source, bool $quantityUnknown): string
    {
        $parts = array_filter([$source !== null && $source !== '' ? $source : null, $quantityUnknown ? 'Menge unbekannt' : null]);

        return $parts !== [] ? ' (' . implode(', ', $parts) . ')' : '';
    }

    /** Grund des Statuswechsels im Protokoll, z. B. „Vectura: versendet (opus:4711), 2 von 2 Stück“. */
    public static function reason(?string $source, int $total, int $positionQuantity): string
    {
        return \sprintf('Vectura: versendet%s, %d von %d Stück', $source !== null && $source !== '' ? ' (' . $source . ')' : '', self::capped($total, $positionQuantity), $positionQuantity);
    }

    /** Grund am Stand „Teilweise versendet“, z. B. „Teilmenge versendet (opus:4711): 1 von 3 Stück“. */
    public static function partialReason(?string $source, int $total, int $positionQuantity): string
    {
        return \sprintf('Teilmenge versendet%s: %d von %d Stück', $source !== null && $source !== '' ? ' (' . $source . ')' : '', self::capped($total, $positionQuantity), $positionQuantity);
    }
}
