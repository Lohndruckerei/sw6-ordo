<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Rights;

/**
 * E-1 Raster „Rolle × Station“ (Vertrag 1.47, admin-api.md 5.30): reine Regeln ohne Datenbank, damit Tests sie direkt prüfen.
 *
 * Eine Zelle sagt, was eine Shopware-Rolle an einer Station darf: zugewiesen (über ihre Arbeitsplätze), wirksam (gegen die
 * gespeicherten Rechte der Rolle) und welche Schlüssel fehlen. Warnungen (`warn`) sind Widersprüche, die den Arbeitsplatz
 * kaputt zeigen (A-5, A-9, A-16); Hinweise (`info`) sind gewollt oder nur auffällig.
 */
final class RightsMatrixRules
{
    public const WARN = 'warn';
    public const INFO = 'info';

    /** Zugewiesen, aber die Rechte zum Ansehen fehlen: die Station zeigt nichts oder Falsches (A-5, A-11). */
    public const MISSING_VIEW = 'missing_view';
    /** Bearbeiten zugewiesen, aber die Rechte zum Bearbeiten fehlen: nur ansehen (A-9, A-16). */
    public const MISSING_EDIT = 'missing_edit';
    /** Leitstand sieht Opus-Stationen gewollt nur an (ab 1.33). */
    public const CHEF_VIEW_ONLY = 'chef_view_only';
    /** Die Rolle hat die Bearbeiten-Rechte der Station, aber keinen Arbeitsplatz mit ihr zum Bearbeiten (A-16 Zusatzrolle). */
    public const RIGHTS_WITHOUT_STATION = 'rights_without_station';
    /** Die Zuweisung ist abgelaufen (Vertretung). */
    public const EXPIRED = 'expired';

    public const SEVERITY = [
        self::MISSING_VIEW => self::WARN,
        self::MISSING_EDIT => self::WARN,
        self::CHEF_VIEW_ONLY => self::INFO,
        self::RIGHTS_WITHOUT_STATION => self::INFO,
        self::EXPIRED => self::INFO,
    ];

    /** Allgemeine Schlüssel, die viele Stationen bringen; sie allein machen keine „Rechte ohne Station“. */
    private const GENERIC = ['ld_ordo.viewer', 'ld_ordo.editor', 'order.viewer', 'order.editor'];

    /**
     * @param array{view?: list<string>, edit?: list<string>, levels?: list<array{key: string, privileges?: list<string>}>} $stationPrivileges
     * @param list<string> $levels Zusatzstufen aus den Bearbeiten-Zuweisungen
     * @param list<string> $rolePrivileges gespeicherte Rechte der Rolle (`acl_role.privileges`)
     * @param bool $everything Rolle mit `ld_ordo.chef`: sieht alle Arbeitsplätze zum Bearbeiten (wie `stations/mine`)
     * @param bool $expired es gab nur abgelaufene Zuweisungen
     *
     * @return array{assigned: ?string, implicit: bool, effective: string, missing: list<string>, notes: list<string>}
     */
    public static function cell(array $stationPrivileges, ?string $assigned, array $levels, array $rolePrivileges, bool $everything, bool $expired = false): array
    {
        $implicit = false;
        if ($everything) {
            $implicit = $assigned !== 'edit';
            $assigned = 'edit';
        }
        $have = array_fill_keys($rolePrivileges, true);
        $notes = [];
        $missing = [];
        $effective = 'none';
        if ($assigned !== null) {
            $view = self::required($stationPrivileges, 'view', [], $everything);
            $missingView = array_values(array_filter($view, static fn (string $key): bool => !isset($have[$key])));
            if ($missingView !== []) {
                $missing = $missingView;
                $notes[] = self::MISSING_VIEW;
            } else {
                $effective = 'view';
            }
            if ($assigned === 'edit' && $missingView === []) {
                $chefViewOnly = $everything && array_intersect($stationPrivileges['edit'] ?? [], array_keys(RightsRules::CHEF_VIEW_ONLY)) !== [];
                $edit = self::required($stationPrivileges, 'edit', $levels, $everything);
                $missingEdit = array_values(array_filter($edit, static fn (string $key): bool => !isset($have[$key])));
                if ($chefViewOnly) {
                    $notes[] = self::CHEF_VIEW_ONLY;
                } elseif ($missingEdit !== []) {
                    $missing = $missingEdit;
                    $notes[] = self::MISSING_EDIT;
                } else {
                    $effective = 'edit';
                }
            }
        } else {
            if ($expired) {
                $notes[] = self::EXPIRED;
            }
            $specific = array_values(array_diff($stationPrivileges['edit'] ?? [], self::GENERIC, RightsRules::BASE_KEYS));
            if ($specific !== [] && array_filter($specific, static fn (string $key): bool => !isset($have[$key])) === []) {
                $notes[] = self::RIGHTS_WITHOUT_STATION;
            }
        }
        sort($missing);

        return ['assigned' => $assigned, 'implicit' => $implicit, 'effective' => $effective, 'missing' => $missing, 'notes' => $notes];
    }

    /**
     * Schlüssel, die eine Station für einen Modus verlangt (wie RightsRules::keys, mit Chef-Angleichung ab 1.33).
     *
     * @param array<string, mixed> $stationPrivileges
     * @param list<string> $levels
     *
     * @return list<string>
     */
    public static function required(array $stationPrivileges, string $mode, array $levels, bool $chef): array
    {
        // wie RightsRules::keys, aber mit den Schlüsseln, die nur der Einrichter von Hand vergibt (z. B. ld_ordo.payment_release,
        // A-16): auch die braucht die Station. „Einrichtung ansehen“ (5.29) ist für die Station selbst nicht nötig.
        $keys = [];
        foreach ($stationPrivileges['view'] ?? [] as $key) {
            $keys[] = \in_array($key, RightsRules::NEVER_VIEW_KEYS, true) ? 'ld_ordo.viewer' : (string) $key;
        }
        if ($mode === 'edit') {
            array_push($keys, ...array_map('strval', $stationPrivileges['edit'] ?? []));
            foreach ($stationPrivileges['levels'] ?? [] as $level) {
                if (\in_array($level['key'] ?? null, $levels, true)) {
                    array_push($keys, ...array_map('strval', $level['privileges'] ?? []));
                }
            }
        }
        if ($keys !== []) {
            array_push($keys, ...array_diff(RightsRules::BASE_KEYS, RightsRules::SETUP_VIEW_KEYS));
        }
        if ($chef) {
            $keys = array_map(static fn (string $key): string => RightsRules::CHEF_VIEW_ONLY[$key] ?? $key, $keys);
        }
        $keys = array_values(array_unique($keys));
        sort($keys);

        return $keys;
    }

    /**
     * 1.50.2 (Rollentest 22.12.): Zeigt das Raster die Zelle? Ohne Sichtbarkeitsrecht des Stationstyps (RightsRules::VISIBLE_ONLY_WITH)
     * nicht, wie `stations/mine`. Ausnahme: Zuweisung „bearbeiten“ – dann fehlt das Recht nur, und das ist ein Widerspruch
     * (`missing_edit`), den die Einrichtung sehen muss.
     *
     * @param list<string> $rolePrivileges
     */
    public static function shown(string $typeKey, ?string $assigned, array $rolePrivileges): bool
    {
        return $assigned === 'edit' || RightsRules::visible($typeKey, static fn (string $privilege): bool => \in_array($privilege, $rolePrivileges, true));
    }

    /** Schwerste Stufe der Hinweise einer Zelle: warn, info oder null. */
    public static function severity(array $notes): ?string
    {
        $result = null;
        foreach ($notes as $note) {
            $level = self::SEVERITY[$note] ?? self::INFO;
            if ($level === self::WARN) {
                return self::WARN;
            }
            $result = $level;
        }

        return $result;
    }
}
