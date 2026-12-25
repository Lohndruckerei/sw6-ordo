<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Move;

use Lohndruckerei\Ordo\Service\StageEvents;

/**
 * Ereignisse der Fach-Plugins für „Verschieben“ lesen (Vertrag 1.52, admin-api.md 5.34.4 und 5.34.10), ohne Datenbank: Ereignisse aus
 * `addStartEvents` setzen `started`, solche aus `addCustomerEvents` beenden das Einfrieren. Tolerant wie der Statuskatalog: aus
 * `getValues()` (sonst `getPayload()`), oberste Ebene oder unter dem Plugin-Schlüssel (`values['proba']`); die Position über
 * `positionId`, sonst `lineItemId`. Fehlt die Position, zählt das Ereignis nicht.
 */
final class MoveEventRules
{
    private const HEX = '/^[0-9a-f]{32}$/';

    private function __construct()
    {
    }

    /**
     * @param array<string, list<string>> $byPlugin Plugin => Ereignisnamen (aus `getStartEvents()` bzw. `getCustomerEvents()`)
     *
     * @return array<string, string> Ereignisname => Plugin (ein Name gehört dem ersten Plugin, das ihn meldet)
     */
    public static function names(array $byPlugin): array
    {
        $result = [];
        foreach ($byPlugin as $plugin => $names) {
            foreach ($names as $name) {
                if (\is_string($name) && $name !== '' && !str_starts_with($name, 'ordo.')) {
                    $result[$name] ??= (string) $plugin;
                }
            }
        }
        ksort($result);

        return $result;
    }

    /**
     * Inhalt eines Ereignisses lesen.
     *
     * @return array{positionIds: list<string>, lineItemIds: list<string>, actor: mixed, moveId: ?string, eventId: ?string}|null
     *         null, wenn das Ereignis keine Position benennt
     */
    public static function read(object $event, string $plugin): ?array
    {
        $values = self::call($event, 'getValues');
        if (!\is_array($values)) {
            $values = self::call($event, 'getPayload');
        }
        if (!\is_array($values)) {
            return null;
        }

        return self::readValues($values, $plugin);
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array{positionIds: list<string>, lineItemIds: list<string>, actor: mixed, moveId: ?string, eventId: ?string}|null
     */
    public static function readValues(array $values, string $plugin): ?array
    {
        $candidates = [$values];
        if (\is_array($values[$plugin] ?? null)) {
            $candidates[] = $values[$plugin];
        }
        foreach ($candidates as $data) {
            $positionIds = self::ids([$data['positionId'] ?? null, ...(\is_array($data['positionIds'] ?? null) ? $data['positionIds'] : [])]);
            $lineItemIds = $positionIds === [] ? StageEvents::lineItemIds($data) : [];
            if ($positionIds === [] && $lineItemIds === []) {
                continue;
            }

            return [
                'positionIds' => $positionIds,
                'lineItemIds' => $lineItemIds,
                'actor' => $data['actor'] ?? (isset($data['actorType']) ? ['type' => $data['actorType']] : ($values['actor'] ?? null)),
                'moveId' => self::id($data['moveId'] ?? $values['moveId'] ?? null),
                'eventId' => self::id($data['eventId'] ?? $values['eventId'] ?? null),
            ];
        }

        return null;
    }

    /** Automatik (`actor` `system` bzw. `{type: system}`): setzt nie `started`. Fehlt der Akteur, zählt es als Mensch. */
    public static function isAutomatic(mixed $actor): bool
    {
        if (\is_string($actor)) {
            return \in_array(strtolower(trim($actor)), ['system', 'automatik', 'automatic'], true);
        }
        if (\is_array($actor)) {
            $type = $actor['type'] ?? $actor['actorType'] ?? null;

            return \is_string($type) && \in_array(strtolower($type), ['system', 'automatik', 'automatic', 'scheduler', 'cron'], true);
        }

        return false;
    }

    /**
     * Zählt das Ereignis als „begonnen“ für eine offene Verschiebung? Nicht bei Automatik, nicht wenn es eine `moveId` trägt oder die
     * `eventId` der Verschiebung selbst (die Verschiebung meldet sich so).
     *
     * @param array{actor: mixed, moveId: ?string, eventId: ?string} $read
     * @param list<string> $openMoveIds offene Verschiebungen der Position
     */
    public static function countsAsStart(array $read, array $openMoveIds): bool
    {
        if (self::isAutomatic($read['actor'])) {
            return false;
        }
        if ($read['moveId'] !== null) {
            return false;
        }

        return $read['eventId'] === null || !\in_array($read['eventId'], $openMoveIds, true);
    }

    /**
     * @param list<mixed> $values
     *
     * @return list<string>
     */
    private static function ids(array $values): array
    {
        $ids = [];
        foreach ($values as $value) {
            $id = self::id($value);
            if ($id !== null) {
                $ids[] = $id;
            }
        }

        return array_values(array_unique($ids));
    }

    private static function id(mixed $value): ?string
    {
        if (!\is_string($value)) {
            return null;
        }
        $value = strtolower(trim($value));

        return preg_match(self::HEX, $value) ? $value : null;
    }

    private static function call(object $event, string $method): mixed
    {
        if (!method_exists($event, $method)) {
            return null;
        }
        try {
            return $event->{$method}();
        } catch (\Throwable) {
            return null;
        }
    }
}
