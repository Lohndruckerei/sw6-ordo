<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Move;

use Lohndruckerei\Ordo\Service\PositionState;

/**
 * „Der Kunde merkt nichts“ (Vertrag 1.52, admin-api.md 5.34.14), ohne Datenbank: wann eine Verschiebung den Kundenstand einfriert,
 * wann das Einfrieren endet und was der Kunde solange sieht.
 *
 * `customerFreeze` (JSON an `ld_ordo_position`): `{state, customerStageId, customerStageSetAt, changedAt, moveId, at}`, dazu intern
 * `rankState` (Status vor der Verschiebung ohne Halt, für den Vergleich „eingefrorener oder späterer Status erreicht“).
 */
final class FreezeRules
{
    /** Reihenfolge des Regelwegs; `on_hold` und `cancelled` haben keinen Rang. */
    public const RANK = [
        PositionState::NEW => 0,
        PositionState::AWAITING_INFO => 1,
        PositionState::AWAITING_ARTWORK => 2,
        PositionState::ARTWORK_REJECTED => 2,
        PositionState::ARTWORK_CHECK => 3,
        PositionState::AWAITING_APPROVAL => 4,
        PositionState::AWAITING_PAYMENT => 5,
        PositionState::RELEASED => 6,
        PositionState::SUPPLIER_ORDERED => 7,
        PositionState::IN_PRODUCTION => 8,
        PositionState::READY_TO_SHIP => 9,
        PositionState::SHIPPED => 10,
        PositionState::DELIVERED => 11,
    ];

    /** Gründe im Protokoll `customer_freeze_ended` */
    public const END_REACHED = 'reached';
    public const END_CUSTOMER_EVENT = 'customer_event';
    public const END_FINISHED = 'finished';
    public const END_UNDONE = 'undone';

    public const END_TEXTS = [
        self::END_REACHED => 'Wieder am Stand, den der Kunde sieht',
        self::END_CUSTOMER_EVENT => 'Der Kunde muss etwas tun bzw. hat gehandelt',
        self::END_FINISHED => 'Storno, Versand oder Abschluss',
        self::END_UNDONE => 'Verschiebung rückgängig gemacht',
    ];

    private function __construct()
    {
    }

    public static function rank(?string $state): ?int
    {
        return $state !== null ? (self::RANK[$state] ?? null) : null;
    }

    /**
     * Friert diese Verschiebung den Kundenstand ein? Nur die Fälle `artwork`, `service` und `relocate` in einen früheren Abschnitt
     * (Gruppe `back`), und nur, wenn noch nichts eingefroren ist (die erste solche Verschiebung zählt). Nichts bei fertigen Positionen.
     */
    public static function freezes(string $kind, ?string $group, ?string $state, bool $alreadyFrozen): bool
    {
        if ($alreadyFrozen || \in_array($state, PositionState::FINISHED, true)) {
            return false;
        }

        return match ($kind) {
            MoveRules::KIND_ARTWORK, MoveRules::KIND_SERVICE => true,
            MoveRules::KIND_RELOCATE => $group === MoveRules::GROUP_BACK,
            default => false,
        };
    }

    /**
     * Stand vor der Verschiebung.
     *
     * @param array{state: ?string, customerStageId: ?string, customerStageSetAt: ?string, changedAt: ?string} $current
     *
     * @return array<string, mixed>
     */
    public static function snapshot(array $current, ?string $rankState, string $moveId, string $at): array
    {
        return [
            'state' => $current['state'],
            'customerStageId' => $current['customerStageId'],
            'customerStageSetAt' => $current['customerStageSetAt'],
            'changedAt' => $current['changedAt'],
            'moveId' => $moveId,
            'at' => $at,
            'rankState' => $rankState ?? $current['state'],
        ];
    }

    /**
     * Endet das Einfrieren mit diesem Statuswechsel auf dem Regelweg? Grund (END_*) oder null.
     *
     * @param array<string, mixed> $freeze
     */
    public static function endsWith(array $freeze, ?string $to): ?string
    {
        if (\in_array($to, PositionState::FINISHED, true)) {
            return self::END_FINISHED;
        }
        $target = self::rank($to);
        $frozen = self::rank(self::frozenRankState($freeze));
        if ($target === null) {
            return null;
        }

        return $frozen === null || $target >= $frozen ? self::END_REACHED : null;
    }

    /**
     * Geht der Wechsel, der das Einfrieren beendet, wieder als Flow-Ereignis hinaus (Mail)? Nur, wenn er den Kunden wirklich weiter
     * bringt (späterer Status, Storno, Versand); derselbe Status wie eingefroren wäre für den Kunden eine doppelte Mail.
     *
     * @param array<string, mixed> $freeze
     */
    public static function flowAfterEnd(array $freeze, ?string $to): bool
    {
        if (\in_array($to, PositionState::FINISHED, true)) {
            return true;
        }
        $target = self::rank($to);
        $frozen = self::rank(self::frozenRankState($freeze));

        return $target !== null && ($frozen === null || $target > $frozen);
    }

    /**
     * Was der Kunde sieht: Status, Zeitpunkt und Kundenstand aus dem eingefrorenen Stand, sonst die echten Werte.
     *
     * @param array{state: string, changedAt: ?string, customerStageId: ?string, customerStageSetAt: ?string} $real
     * @param array<string, mixed>|null $freeze
     *
     * @return array{state: string, changedAt: ?string, customerStageId: ?string, customerStageSetAt: ?string}
     */
    public static function customerView(array $real, ?array $freeze): array
    {
        if ($freeze === null || !\is_string($freeze['state'] ?? null) || $freeze['state'] === '') {
            return $real;
        }

        return [
            'state' => $freeze['state'],
            'changedAt' => \is_string($freeze['changedAt'] ?? null) ? $freeze['changedAt'] : $real['changedAt'],
            'customerStageId' => \is_string($freeze['customerStageId'] ?? null) && $freeze['customerStageId'] !== '' ? $freeze['customerStageId'] : null,
            'customerStageSetAt' => \is_string($freeze['customerStageSetAt'] ?? null) ? $freeze['customerStageSetAt'] : null,
        ];
    }

    /** JSON aus der Datenbank lesen; ungültig oder leer → null. */
    public static function decode(mixed $json): ?array
    {
        if (\is_array($json)) {
            return $json === [] ? null : $json;
        }
        if (!\is_string($json) || $json === '' || $json === 'null') {
            return null;
        }
        $value = json_decode($json, true);

        return \is_array($value) && $value !== [] ? $value : null;
    }

    /** @param array<string, mixed> $freeze */
    private static function frozenRankState(array $freeze): ?string
    {
        $state = $freeze['rankState'] ?? $freeze['state'] ?? null;

        return \is_string($state) ? $state : null;
    }
}
