<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

/**
 * Technischer Status interner Positionen aus Opus (KONZEPT 4.2: „In Produktion“ = interner Job läuft, „Versandbereit“ =
 * intern fertig; Probedurchlauf 09.12.). Nur Ziel `internal` ohne Lieferantenbestellung, nur vorwärts:
 * - Opus startet bzw. beendet einen Schritt: „Für Produktion frei“ → „In Produktion“
 * - Opus fertig für den Versand (Job fertig, Schritt `shipping_ready`, wartet auf die Sendungsgruppe, abholbereit):
 *   „In Produktion“ → „Versandbereit“ (aus „Für Produktion frei“ direkt, mit Grund)
 * Andere Status (z. B. Angehalten, schon versendet) bleiben. Den Versand selbst setzt InternalShipmentService (E33).
 */
final class ProductionStateRules
{
    public const START_EVENTS = ['opus.job.started', 'opus.step.started', 'opus.step.finished'];
    public const READY_EVENTS = ['opus.job.finished', StageEvents::OPUS_COLLECT_WAITING, StageEvents::OPUS_PICKUP_READY];
    public const READY_STATUS_KEY = 'shipping_ready';

    private function __construct()
    {
    }

    public static function isOpus(string $eventName): bool
    {
        return str_starts_with($eventName, 'opus.');
    }

    public static function isReady(string $eventName, ?string $matchKey): bool
    {
        return \in_array($eventName, self::READY_EVENTS, true)
            || ($eventName === 'opus.step.finished' && $matchKey === self::READY_STATUS_KEY);
    }

    /** Aktion für den Statuswechsel oder null (nichts zu tun). */
    public static function action(string $eventName, ?string $matchKey, string $state, ?string $target, bool $hasSupplierOrder): ?string
    {
        if ($target !== AssignmentService::TARGET_INTERNAL || $hasSupplierOrder) {
            return null;
        }
        if (self::isReady($eventName, $matchKey)) {
            return match ($state) {
                PositionState::IN_PRODUCTION => 'ready',
                PositionState::RELEASED => PositionState::MOVE_PREFIX . PositionState::READY_TO_SHIP,
                default => null,
            };
        }
        if (\in_array($eventName, self::START_EVENTS, true) && $state === PositionState::RELEASED) {
            return 'start_production';
        }

        return null;
    }

    public static function reason(string $eventName, ?string $matchKey): string
    {
        return self::isReady($eventName, $matchKey)
            ? \sprintf('Automatik: Opus meldet fertig für den Versand (%s)', $eventName)
            : \sprintf('Automatik: Opus-Job läuft (%s%s)', $eventName, $matchKey !== null && $matchKey !== '' ? ' ' . $matchKey : '');
    }
}
