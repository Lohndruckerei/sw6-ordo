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
}
