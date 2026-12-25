<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Move;

/**
 * Vorgaben für „Verschieben“ (Vertrag 1.52, admin-api.md 5.34.2/5.34.3), rein und ohne Shopware testbar. Die Migration legt sie
 * einmal an (nur, wenn noch keine Regel bzw. kein Grund existiert); danach gehören sie dem Benutzer.
 *
 * Arbeitsplätze werden **nur über ihre Stationen** erkannt (Typ bzw. Plugin), nie über Namen.
 */
final class MoveDefaults
{
    public const SERVICE = 'service';
    public const CHEF = 'chef';
    public const ARTWORK = 'artwork';
    public const PRODUCTION = 'production';
    public const SHIPPING = 'shipping';
    public const ACCOUNTING = 'accounting';

    /** Von => [Nach => scope] (Tabelle 5.34.2) */
    private const RULES = [
        self::ARTWORK => [self::SERVICE => 'all', self::PRODUCTION => 'path'],
        self::PRODUCTION => [self::SERVICE => 'all', self::ARTWORK => 'all', self::SHIPPING => 'all'],
        self::SHIPPING => [self::SERVICE => 'all', self::PRODUCTION => 'all'],
        self::ACCOUNTING => [self::SERVICE => 'all'],
    ];

    /** Vorgabe-Gründe (5.34.3) */
    public const REASONS = [
        ['Material fehlt', 'Material missing'],
        ['Daten fehlerhaft', 'Faulty artwork data'],
        ['Maschine belegt', 'Machine busy'],
        ['Rückfrage beim Kunden', 'Query to the customer'],
        ['Falsche Station', 'Wrong station'],
        ['Besseres Druckergebnis', 'Better print result'],
    ];

    /** Weitere Vorgabe-Gründe (5.34.3, Migration 1795004860), nur angelegt, wenn es sie noch nicht gibt */
    public const REASONS_ADDED = [
        ['Geklärt', 'Clarified'],
        ['Änderungswunsch des Kunden', 'Customer change request'],
        ['Ware beschädigt', 'Goods damaged'],
        ['Menge fehlt', 'Quantity missing'],
        ['Zahlung unklar', 'Payment unclear'],
        ['Rechnungsangaben falsch', 'Invoice details wrong'],
    ];

    /**
     * Für welche Arbeitsplätze ein Vorgabe-Grund gilt (5.34.3, Migration 1795004860; Befund aus Pecunias Test 25.12.): deutscher Text =>
     * Arten (siehe primaryKind()) oder null = überall. „Station abgeschaltet“ fehlt absichtlich: er bleibt, wie er ist.
     */
    public const REASON_KINDS = [
        'Material fehlt' => [self::PRODUCTION, self::SERVICE, self::CHEF],
        'Daten fehlerhaft' => [self::PRODUCTION, self::ARTWORK, self::SERVICE, self::CHEF],
        'Maschine belegt' => [self::PRODUCTION],
        'Rückfrage beim Kunden' => null,
        'Falsche Station' => null,
        'Besseres Druckergebnis' => [self::PRODUCTION],
        'Geklärt' => [self::SERVICE, self::CHEF],
        'Änderungswunsch des Kunden' => [self::SERVICE, self::CHEF],
        'Ware beschädigt' => [self::SHIPPING],
        'Menge fehlt' => [self::SHIPPING],
        'Zahlung unklar' => [self::ACCOUNTING],
        'Rechnungsangaben falsch' => [self::ACCOUNTING],
    ];

    /**
     * Vorrang, wenn ein Arbeitsplatz mehrere Erkennungen hat. Produktion zuletzt: Opus-Stationen stehen auch in anderen Arbeitsplätzen
     * (z. B. Packen in der Logistik, Kennzahlen beim Chef), die Ordo-Liste des Arbeitsplatzes bzw. das Fach-Plugin entscheidet.
     */
    private const PRIMARY_ORDER = [self::SERVICE, self::CHEF, self::ACCOUNTING, self::ARTWORK, self::SHIPPING, self::PRODUCTION];

    /** Vorgabe-Grund beim Verlegen einer Station, die abgeschaltet wird (5.34.11, Migration 1795004800) */
    public const REASON_STATION_OFF = 'Station abgeschaltet';
    public const REASON_STATION_OFF_EN = 'Station switched off';

    /**
     * Woran ein Arbeitsplatz erkannt wird: an je einer seiner Stationen (`typeKey`, `plugin`).
     *
     * @param list<array{typeKey: string, plugin: ?string}> $stations
     *
     * @return list<string> Erkennungen (mehrere möglich)
     */
    public static function kinds(array $stations): array
    {
        $kinds = [];
        foreach ($stations as $station) {
            $type = (string) ($station['typeKey'] ?? '');
            $plugin = (string) ($station['plugin'] ?? '');
            $kinds[] = match (true) {
                $type === 'list:ld.ordo.workspace/service' => self::SERVICE,
                $type === 'list:ld.ordo.workspace/chef' => self::CHEF,
                $plugin === 'proba' || $type === 'list:ld.ordo.workspace/artwork' => self::ARTWORK,
                $plugin === 'opus' || $type === 'opus.station' || $type === 'list:ld.ordo.workspace/production' => self::PRODUCTION,
                $plugin === 'vectura' || $type === 'list:ld.ordo.workspace/shipping' => self::SHIPPING,
                $plugin === 'pecunia' => self::ACCOUNTING,
                default => null,
            };
        }

        return array_values(array_unique(array_filter($kinds)));
    }

    /**
     * Die eine Art eines Arbeitsplatzes für die Gründe (aus kinds(), nach PRIMARY_ORDER) oder null, wenn er nicht erkannt wird.
     *
     * @param list<array{typeKey: string, plugin: ?string}> $stations
     */
    public static function primaryKind(array $stations): ?string
    {
        $kinds = self::kinds($stations);
        foreach (self::PRIMARY_ORDER as $kind) {
            if (\in_array($kind, $kinds, true)) {
                return $kind;
            }
        }

        return null;
    }

    /**
     * Kern der Migration 1795004860 (rein): Vorgabe-Gründe je Arbeitsplatz. Ein bestehender Grund wird nur zugeordnet, solange er
     * unverändert ist (deutscher und englischer Text wie angelegt, `workspaceIds` leer); fehlende Vorgabe-Gründe werden angelegt. Gibt es
     * keinen der Arbeitsplätze eines Grundes, bleibt ein bestehender Grund überall gültig und ein fehlender wird nicht angelegt (sonst
     * stünde er überall). Danach gehört alles dem Benutzer.
     *
     * @param list<array{id: string, label: array<string, string>|mixed, workspaceIds: list<string>|null}> $reasons alle Gründe
     * @param list<array{id: string, stations: list<array{typeKey: string, plugin: ?string}>}> $workspaces in Reihenfolge
     *
     * @return array{update: array<string, list<string>>, insert: list<array{de: string, en: string, workspaceIds: list<string>|null}>}
     */
    public static function reasonScopes(array $reasons, array $workspaces): array
    {
        $kindOf = [];
        foreach ($workspaces as $workspace) {
            $kindOf[$workspace['id']] = self::primaryKind($workspace['stations']);
        }
        // Arbeitsplätze in ihrer Reihenfolge
        $idsFor = static fn (?array $kinds): ?array => $kinds === null ? null
            : array_values(array_map('strval', array_keys(array_filter($kindOf, static fn (?string $kind): bool => \in_array($kind, $kinds, true)))));
        $english = [];
        foreach ([...self::REASONS, ...self::REASONS_ADDED] as [$de, $en]) {
            $english[$de] = $en;
        }

        $present = [];
        $update = [];
        foreach ($reasons as $reason) {
            $label = \is_array($reason['label']) ? $reason['label'] : [];
            $de = (string) ($label['de-DE'] ?? '');
            $present[$de] = true;
            if (!\array_key_exists($de, self::REASON_KINDS) || ($label['en-GB'] ?? null) !== $english[$de] || ($reason['workspaceIds'] ?? []) !== []) {
                continue;
            }
            $ids = $idsFor(self::REASON_KINDS[$de]);
            if ($ids !== null && $ids !== []) {
                $update[$reason['id']] = $ids;
            }
        }

        $insert = [];
        foreach (self::REASONS_ADDED as [$de, $en]) {
            $ids = $idsFor(self::REASON_KINDS[$de]);
            if (isset($present[$de]) || $ids === []) {
                continue;
            }
            $insert[] = ['de' => $de, 'en' => $en, 'workspaceIds' => $ids];
        }

        return ['update' => $update, 'insert' => $insert];
    }

    /**
     * Vorgabe-Regeln und Schalter. Ein Arbeitsplatz mit mehreren Erkennungen bekommt die Vereinigung (`all` schlägt `path`); was nicht
     * erkannt wird, bekommt nur „→ Kundenservice“ (eigene Stationen gelten ohne Zeile).
     *
     * @param list<array{id: string, stations: list<array{typeKey: string, plugin: ?string}>}> $workspaces
     *
     * @return array{rules: list<array{fromWorkspaceId: string, toWorkspaceId: string, scope: string}>, moveToAll: list<string>, moveDefaultTarget: list<string>}
     */
    public static function rules(array $workspaces): array
    {
        $kinds = [];
        $byKind = [];
        foreach ($workspaces as $workspace) {
            $kinds[$workspace['id']] = self::kinds($workspace['stations']);
            foreach ($kinds[$workspace['id']] as $kind) {
                $byKind[$kind][] = $workspace['id'];
            }
        }
        $moveToAll = array_values(array_unique([...($byKind[self::SERVICE] ?? []), ...($byKind[self::CHEF] ?? [])]));
        $rules = [];
        foreach ($kinds as $from => $list) {
            if (\in_array($from, $moveToAll, true)) {
                continue;
            }
            $targets = [];
            foreach ($list as $kind) {
                foreach (self::RULES[$kind] ?? [] as $toKind => $scope) {
                    foreach ($byKind[$toKind] ?? [] as $to) {
                        $targets[$to] = ($targets[$to] ?? null) === 'all' ? 'all' : $scope;
                    }
                }
            }
            if ($targets === []) {
                foreach ($byKind[self::SERVICE] ?? [] as $to) {
                    $targets[$to] = 'all';
                }
            }
            foreach ($targets as $to => $scope) {
                if ($to !== $from) {
                    $rules[] = ['fromWorkspaceId' => $from, 'toWorkspaceId' => $to, 'scope' => $scope];
                }
            }
        }

        return ['rules' => $rules, 'moveToAll' => $moveToAll, 'moveDefaultTarget' => array_values($byKind[self::SERVICE] ?? [])];
    }

    /** Werte von `fetchScope` am Arbeitsplatz (1.53.7, 5.34.15): nein · nur, was schon bei uns war · von jeder Station */
    public const FETCH_NONE = 'none';
    public const FETCH_VISITED = 'visited';
    public const FETCH_ANY = 'any';
    public const FETCH_SCOPES = [self::FETCH_NONE, self::FETCH_VISITED, self::FETCH_ANY];

    /**
     * Kern der Migration 1795004870 (rein): Vorgabe für `fetchScope` je Arbeitsplatz. Kundenservice und Chef (erkannt an ihren Stationen
     * wie 5.34.2, kinds()) `any`, alle anderen `visited`. Nie am Namen.
     *
     * @param list<array{id: string, stations: list<array{typeKey: string, plugin: ?string}>}> $workspaces
     *
     * @return array<string, string> Arbeitsplatz-ID => fetchScope
     */
    public static function fetchScopes(array $workspaces): array
    {
        $result = [];
        foreach ($workspaces as $workspace) {
            $kinds = self::kinds($workspace['stations']);
            $result[$workspace['id']] = array_intersect($kinds, [self::SERVICE, self::CHEF]) !== [] ? self::FETCH_ANY : self::FETCH_VISITED;
        }

        return $result;
    }
}
