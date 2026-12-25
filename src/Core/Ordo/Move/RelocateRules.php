<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Move;

/**
 * Station abschalten, auf der noch Arbeit liegt (Vertrag 1.52, admin-api.md 5.34.11), ohne Datenbank: Vorschlag der nächsten passenden
 * Station und Ziele für den Dialog. Auch für „Zurück an Absender“, wenn die Absender-Station abgeschaltet ist (5.34.6).
 */
final class RelocateRules
{
    private function __construct()
    {
    }

    /**
     * Nächste passende Station: zuerst `alternatives` (dieselbe Arbeit), sonst eine andere Station desselben Typs in denselben
     * Arbeitsplätzen, sonst (nur mit `$anyInWorkspace`) die erste Station dieser Arbeitsplätze, sonst null.
     *
     * @param array{id: string, typeKey: string} $station die abzuschaltende bzw. abgeschaltete Station
     * @param list<array<string, mixed>> $candidates aktive, sichtbare Stationen `{id, name, typeKey, position?}`
     * @param list<string> $alternatives Stationen derselben Arbeit (aus dem Weg)
     * @param list<string> $workspaceStationIds Stationen der Arbeitsplätze, in denen die Station liegt (Reihenfolge)
     *
     * @return array{stationId: string, name: string}|null
     */
    public static function suggest(array $station, array $candidates, array $alternatives, array $workspaceStationIds, bool $anyInWorkspace = false): ?array
    {
        $byId = [];
        foreach ($candidates as $candidate) {
            if (($candidate['id'] ?? null) !== $station['id']) {
                $byId[(string) $candidate['id']] = $candidate;
            }
        }
        foreach ($alternatives as $id) {
            if (isset($byId[$id])) {
                return self::answer($byId[$id]);
            }
        }
        $inWorkspace = array_values(array_filter(array_unique($workspaceStationIds), static fn (string $id): bool => isset($byId[$id])));
        foreach ($inWorkspace as $id) {
            if ($byId[$id]['typeKey'] === $station['typeKey']) {
                return self::answer($byId[$id]);
            }
        }
        if ($anyInWorkspace && $inWorkspace !== []) {
            return self::answer($byId[$inWorkspace[0]]);
        }

        return null;
    }

    /**
     * Ziele für den Dialog: alle übrigen aktiven Stationen, die eine Verschiebung annehmen; derselbe Typ zuerst, dann nach Name.
     *
     * @param array{id: string, typeKey: string} $station
     * @param list<array<string, mixed>> $candidates `{id, name, typeKey, acceptsMove, workspaceNames?}`
     *
     * @return list<array{stationId: string, name: string, typeKey: string, sameType: bool, workspaceNames: list<string>}>
     */
    public static function targets(array $station, array $candidates): array
    {
        $result = [];
        foreach ($candidates as $candidate) {
            if (($candidate['id'] ?? null) === $station['id'] || empty($candidate['acceptsMove'])) {
                continue;
            }
            $result[] = [
                'stationId' => (string) $candidate['id'],
                'name' => (string) $candidate['name'],
                'typeKey' => (string) $candidate['typeKey'],
                'sameType' => $candidate['typeKey'] === $station['typeKey'],
                'workspaceNames' => array_values(array_map('strval', (array) ($candidate['workspaceNames'] ?? []))),
            ];
        }
        usort($result, static fn (array $a, array $b): int => [(int) !$a['sameType'], mb_strtolower($a['name'])] <=> [(int) !$b['sameType'], mb_strtolower($b['name'])]);

        return $result;
    }

    /**
     * Darf die Station nach dem Verlegen abgeschaltet werden? Nur ohne Fehler und wenn danach nichts mehr liegt (unbekannter Zähler
     * zählt als „nicht leer“). Nie verwaiste Positionen.
     *
     * @param list<array<string, mixed>> $failed
     */
    public static function mayDeactivate(bool $requested, array $failed, ?int $remaining): bool
    {
        return $requested && $failed === [] && $remaining === 0;
    }

    /** @param array<string, mixed> $station */
    private static function answer(array $station): array
    {
        return ['stationId' => (string) $station['id'], 'name' => (string) $station['name']];
    }
}
