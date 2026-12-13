<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Station;

use Symfony\Contracts\EventDispatcher\Event;

/**
 * Server-Ereignis `ordo.station_types.collect` (KONZEPT-STATIONEN §4.3, Vertrag 1.21 Entwurf, admin-api.md 5.12.2).
 *
 * Fach-Plugins hören nur auf den **Namen** und rufen `addType(array)` bzw. `addOffer(array)` auf; sie brauchen keine Ordo-Klasse
 * (Typ-Hinweis `object` genügt, ohne Ordo kommt das Ereignis nie). Beispiel in einem Subscriber eines Fach-Plugins:
 *
 *     public static function getSubscribedEvents(): array { return ['ordo.station_types.collect' => 'collect']; }
 *     public function collect(object $event): void {
 *         $event->addType(['key' => 'proba.check', 'plugin' => 'proba', 'kind' => 'flow',
 *             'label' => ['de-DE' => 'Prüfen', 'en-GB' => 'Check'], 'icon' => 'regular-file-search',
 *             'configSchema' => [], 'privileges' => ['view' => ['ld_proba.viewer'], 'edit' => ['ld_proba.editor']],
 *             'orderStates' => ['artwork_check']]);
 *         $event->addOffer(['key' => 'proba.check.folie', 'typeKey' => 'proba.check', 'name' => 'Prüfen Folie', 'config' => []]);
 *     }
 *
 * Doppelte Schlüssel: der erste gewinnt (Ordos Übergangstypen hören mit niedriger Priorität und treten zurück).
 *
 * Typ „Liste“ (Übergang, Admin-Design 4.0): Jeder `entries`-Eintrag eines Arbeitsplatzes aus `registerWorkspace` ist ohne Anmeldung
 * ein Stationstyp mit dem Schlüssel `list:<route>/<eintrag>`. Der Server kennt die Einträge nicht (sie entstehen im Browser), nur die
 * Routen: ein Plugin mit Arbeitsplatz meldet sie mit `addListWorkspace(['route' => 'ld.proba.workspace', 'plugin' => 'proba'])`.
 */
final class StationTypesCollectEvent extends Event
{
    public const NAME = 'ordo.station_types.collect';

    /** @var array<string, array<string, mixed>> */
    private array $types = [];

    /** @var array<string, array<string, mixed>> */
    private array $offers = [];

    /** @var array<string, string> Route => Plugin */
    private array $listWorkspaces = [];

    /** @var array<string, array<string, array<string, mixed>>> Route => Eintrag ('*' = alle) => Rechte */
    private array $listPrivileges = [];

    /** @param array<string, mixed> $type */
    public function addType(array $type): void
    {
        $key = trim((string) ($type['key'] ?? ''));
        if ($key === '' || isset($this->types[$key]) || !preg_match('/^[a-z0-9_]+\.[a-z0-9_.]+$/', $key)) {
            return;
        }
        $kind = ($type['kind'] ?? StationDefinition::KIND_FLOW) === StationDefinition::KIND_OVERVIEW
            ? StationDefinition::KIND_OVERVIEW : StationDefinition::KIND_FLOW;
        $this->types[$key] = [
            'key' => $key,
            'plugin' => (string) ($type['plugin'] ?? strstr($key, '.', true)),
            'kind' => $kind,
            'label' => $type['label'] ?? $key,
            'icon' => (string) ($type['icon'] ?? 'regular-circle'),
            'configSchema' => array_values((array) ($type['configSchema'] ?? [])),
            'privileges' => self::privileges((array) ($type['privileges'] ?? [])),
            'orderStates' => array_values((array) ($type['orderStates'] ?? [])),
            // Übergang (Stufe 1): Liste aus einem Arbeitsplatz nach registerWorkspace 3.0 (Route), sonst null
            'workspace' => isset($type['workspace']) ? (string) $type['workspace'] : null,
        ];
    }

    /** @param array<string, mixed> $offer */
    public function addOffer(array $offer): void
    {
        $key = trim((string) ($offer['key'] ?? ''));
        $typeKey = (string) ($offer['typeKey'] ?? '');
        $name = trim((string) ($offer['name'] ?? ''));
        if ($key === '' || $typeKey === '' || $name === '' || isset($this->offers[$key])) {
            return;
        }
        $this->offers[$key] = [
            'key' => $key,
            'typeKey' => $typeKey,
            'name' => mb_substr($name, 0, 80),
            'icon' => isset($offer['icon']) ? (string) $offer['icon'] : null,
            'config' => (array) ($offer['config'] ?? []),
            'reason' => isset($offer['reason']) ? (string) $offer['reason'] : null,
        ];
    }

    /** @param array<string, mixed> $workspace `route`, `plugin` */
    public function addListWorkspace(array $workspace): void
    {
        $route = trim((string) ($workspace['route'] ?? ''));
        if ($route === '' || isset($this->listWorkspaces[$route]) || !preg_match('/^[a-z0-9_.]+$/', $route)) {
            return;
        }
        $this->listWorkspaces[$route] = (string) ($workspace['plugin'] ?? strstr(substr($route, 3), '.', true));
    }

    /** @return array<string, string> Route => Plugin der Arbeitsplätze, deren Einträge Stationen „Liste“ sein dürfen */
    /**
     * Rechte einer Station „Liste“ (Vertrag 1.23, 5.14.2): `route`, `entry` (Eintrag oder null = alle Einträge der Route),
     * `view`, `edit`, `levels` [{key, label, privileges}]. Je Route und Eintrag gilt die erste Meldung.
     *
     * @param array<string, mixed> $privileges
     */
    public function addListPrivileges(array $privileges): void
    {
        $route = trim((string) ($privileges['route'] ?? ''));
        $entry = isset($privileges['entry']) && $privileges['entry'] !== '' ? (string) $privileges['entry'] : '*';
        if ($route === '' || !preg_match('/^[a-z0-9_.]+$/', $route) || isset($this->listPrivileges[$route][$entry])) {
            return;
        }
        $this->listPrivileges[$route][$entry] = self::privileges($privileges);
    }

    /** @return array{view: list<string>, edit: list<string>, levels: list<array{key: string, label: mixed, privileges: list<string>}>}|null */
    public function getListPrivileges(string $route, string $entry): ?array
    {
        return $this->listPrivileges[$route][$entry] ?? $this->listPrivileges[$route]['*'] ?? null;
    }

    /**
     * @param array<string, mixed> $privileges
     *
     * @return array{view: list<string>, edit: list<string>, levels: list<array{key: string, label: mixed, privileges: list<string>}>}
     */
    public static function privileges(array $privileges): array
    {
        $keys = static fn (mixed $list): array => array_values(array_unique(array_filter(
            array_map('strval', (array) $list),
            static fn (string $key): bool => (bool) preg_match('/^[a-z0-9_]+[.:][a-z0-9_]+$/', $key),
        )));
        $levels = [];
        foreach ((array) ($privileges['levels'] ?? []) as $level) {
            $key = \is_array($level) ? (string) ($level['key'] ?? '') : '';
            if ($key === '' || !preg_match('/^[a-z0-9_]{1,32}$/', $key) || isset($levels[$key])) {
                continue;
            }
            $levels[$key] = ['key' => $key, 'label' => $level['label'] ?? $key, 'privileges' => $keys($level['privileges'] ?? [])];
        }

        return ['view' => $keys($privileges['view'] ?? []), 'edit' => $keys($privileges['edit'] ?? []), 'levels' => array_values($levels)];
    }

    public function getListWorkspaces(): array
    {
        return $this->listWorkspaces;
    }

    public function hasType(string $key): bool
    {
        return isset($this->types[$key]);
    }

    /** @return array<string, array<string, mixed>> */
    public function getTypes(): array
    {
        return $this->types;
    }

    /** @return list<array<string, mixed>> Angebote nur für bekannte Typen */
    public function getOffers(): array
    {
        return array_values(array_filter($this->offers, fn (array $offer): bool => isset($this->types[$offer['typeKey']])));
    }
}
