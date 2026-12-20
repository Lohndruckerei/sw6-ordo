<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

/**
 * Bestellstatus aus den Positionen (Vertrag 1.22, admin-api.md 5.13.11, §11.4): Ordo führt, Shopware zeigt. Reine Regeln:
 * `open` → `in_progress` (erste Position freigegeben oder weiter), → `completed` (alle fertig), → `cancelled` (alle storniert).
 * Ordo schaltet nur vorwärts; zurück (z. B. wieder öffnen) bleibt Handarbeit des Shop-Admins.
 */
final class OrderStateRules
{
    public const OPEN = 'open';
    public const IN_PROGRESS = 'in_progress';
    public const COMPLETED = 'completed';
    public const CANCELLED = 'cancelled';

    private const RANK = [self::OPEN => 0, self::IN_PROGRESS => 1, self::COMPLETED => 2, self::CANCELLED => 2];

    private const STARTED = [
        PositionState::RELEASED, PositionState::SUPPLIER_ORDERED, PositionState::IN_PRODUCTION, PositionState::READY_TO_SHIP,
        PositionState::SHIPPED, PositionState::DELIVERED,
    ];

    /** @param list<?string> $positionStates */
    public static function target(array $positionStates): ?string
    {
        $states = array_values(array_filter($positionStates, 'is_string'));
        if ($states === []) {
            return null;
        }
        if (array_diff($states, [PositionState::CANCELLED]) === []) {
            return self::CANCELLED;
        }
        if (array_diff($states, PositionState::FINISHED) === []) {
            return self::COMPLETED;
        }

        return array_intersect($states, self::STARTED) !== [] ? self::IN_PROGRESS : self::OPEN;
    }

    /**
     * Aktionen der Shopware-Zustandsmaschine `order.state` vom aktuellen zum Zielstatus, nur vorwärts; [] = nichts zu tun.
     *
     * @return list<string>
     */
    /** Verzögerung für „in Bearbeitung“ (Testtag 20.12. B2), damit die Mail „Zahlung eingegangen“ zuerst rausgeht. */
    public const DEFER_MS = 5000;

    /**
     * Nur der Schritt „in Bearbeitung“ (`process`) wird verzögert: Er entsteht oft mitten im Zahlungswechsel (bezahlt → Ordo gibt frei),
     * und Shopware führt den Flow des inneren Wechsels vor dem des äußeren aus. Abschluss und Storno bleiben sofort (B15).
     *
     * @param list<string> $actions
     */
    public static function deferred(array $actions): bool
    {
        return $actions === ['process'];
    }

    public static function actions(?string $current, ?string $target): array
    {
        if ($current === null || $target === null || $current === $target || !isset(self::RANK[$current], self::RANK[$target])
            || \in_array($current, [self::COMPLETED, self::CANCELLED], true) || self::RANK[$target] < self::RANK[$current]) {
            return [];
        }

        return match ($target) {
            self::IN_PROGRESS => ['process'],
            self::COMPLETED => $current === self::OPEN ? ['process', 'complete'] : ['complete'],
            self::CANCELLED => ['cancel'],
            default => [],
        };
    }
}
