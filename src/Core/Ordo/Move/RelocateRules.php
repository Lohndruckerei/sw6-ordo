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
     * Ist die Station ein sinnvolles Ziel zum Verlegen? Nur wenn ihr Typ eine Verschiebung annimmt (`acceptsMove`, verfügbar, keine
     * Übersicht; fremde Listen nur mit `addMoveLists`), ihr Abschnitt bekannt ist (`section`; ohne weiß Ordo nicht, was Verschieben
     * dorthin bedeutet, wie MoveRules::blocked) und sie in mindestens einem aktiven Arbeitsplatz steht (sonst sieht die Arbeit niemand).
     * Die Abschnittsregeln je Position (z. B. Datenprüfung vor Produktion) prüft erst das Verschieben selbst.
     *
     * @param array<string, mixed> $candidate `{acceptsMove, section?, workspaceNames?}`
     */
    public static function accepts(array $candidate): bool
    {
        return !empty($candidate['acceptsMove']) && !empty($candidate['section']) && !empty($candidate['workspaceNames']);
    }

    /**
     * Ziele für den Dialog: alle übrigen aktiven Stationen, die eine Verschiebung annehmen (accepts()); derselbe Typ zuerst, dann nach
     * Name.
     *
     * @param array{id: string, typeKey: string} $station
     * @param list<array<string, mixed>> $candidates `{id, name, typeKey, acceptsMove, section, workspaceNames}`
     *
     * @return list<array{stationId: string, name: string, typeKey: string, sameType: bool, workspaceNames: list<string>}>
     */
    public static function targets(array $station, array $candidates): array
    {
        $result = [];
        foreach ($candidates as $candidate) {
            if (($candidate['id'] ?? null) === $station['id'] || !self::accepts($candidate)) {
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

    /**
     * Ab 1.53.2: Welche Positionen verwaisen, wenn die Liste `$listId` ausgeht? Eine Position verwaist, wenn die Liste zu den Stationen
     * ihres aktuellen Schritts gehört und keine der übrigen Stationen dieses Schritts sichtbar ist (aktiv, nicht ausgeblendet, in einem
     * aktiven Arbeitsplatz). Liegt die Liste nicht im aktuellen Schritt, ist sie für die Position nur eine Ansicht und es verwaist nichts.
     * Nie verwaiste Positionen (Bauplan §1.3).
     *
     * @param array<string, list<string>> $currentStationIds positionId => Stationen des aktuellen Schritts (nur offene Positionen)
     * @param list<string> $shownStationIds sichtbare Stationen (aktiv, nicht ausgeblendet, mit aktivem Arbeitsplatz)
     *
     * @return list<string> verwaiste Positionen
     */
    public static function orphans(string $listId, array $currentStationIds, array $shownStationIds): array
    {
        $shown = array_flip($shownStationIds);
        unset($shown[$listId]);
        $result = [];
        foreach ($currentStationIds as $positionId => $stationIds) {
            if (!\in_array($listId, $stationIds, true)) {
                continue;
            }
            $elsewhere = false;
            foreach ($stationIds as $stationId) {
                if ($stationId !== $listId && isset($shown[$stationId])) {
                    $elsewhere = true;
                    break;
                }
            }
            if (!$elsewhere) {
                $result[] = (string) $positionId;
            }
        }

        return $result;
    }

    /** Ab 1.53.2: Text, wenn eine Liste nicht ausgehen darf, weil sonst `$count` Positionen verwaisen. */
    public static function orphanMessage(int $count): string
    {
        return \sprintf('Hier liegen noch %d Aufträge, die sonst nirgends erscheinen. Bitte zuerst eine andere Station für diesen Schritt anlegen oder die Aufträge verschieben.', $count);
    }

    /** @param array<string, mixed> $station */
    private static function answer(array $station): array
    {
        return ['stationId' => (string) $station['id'], 'name' => (string) $station['name']];
    }
}
