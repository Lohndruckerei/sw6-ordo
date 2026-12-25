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
 *
 * Ab 1.52 („Verschieben“, 5.34.10), nur ergänzt:
 * - `addType` mit optional `section` (Vorgabe-Abschnitt der Stationen: service, artwork, sourcing, production, shipping) und `acceptsMove`
 *   (nimmt Verschiebungen an; Vorgabe true für `kind = flow`, false für `overview`; ein flow-Typ darf false melden, z. B. „wartet auf Kunde“).
 * - `addRelocator(['typeKey' => …])`: der Typ verlegt beim Abschalten einer Station seine wartende Arbeit selbst (5.34.11).
 * - `addStartEvents(['plugin' => …, 'events' => [Namen]])`: eigene Ereignisse, die „Arbeit an der Position begonnen“ bedeuten (5.34.4).
 * - `addCustomerEvents(['plugin' => …, 'events' => [Namen]])`: eigene Ereignisse, bei denen der Kunde etwas tun muss oder gehandelt hat (5.34.14).
 *
 *     $event->addType(['key' => 'proba.check', 'plugin' => 'proba', 'kind' => 'flow', 'section' => 'artwork', 'acceptsMove' => true, …]);
 *     $event->addType(['key' => 'proba.waiting', 'plugin' => 'proba', 'kind' => 'flow', 'section' => 'artwork', 'acceptsMove' => false, …]);
 *     $event->addRelocator(['typeKey' => 'opus.station']);
 *     $event->addStartEvents(['plugin' => 'opus', 'events' => ['opus.step.started', 'opus.step.finished']]);
 *     $event->addCustomerEvents(['plugin' => 'proba', 'events' => ['proba.artwork.question']]);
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

    /** Abschnitte des Auftragswegs (wie PathRules::SECTIONS), ab 1.52 für `section`. */
    public const SECTIONS = ['service', 'artwork', 'sourcing', 'production', 'shipping'];

    /** @var array<string, true> Typen mit eigenem Verlegen beim Abschalten (ab 1.52) */
    private array $relocators = [];

    /** @var array<string, list<string>> Plugin => Ereignisse „begonnen“ (ab 1.52) */
    private array $startEvents = [];

    /** @var array<string, list<string>> Plugin => Ereignisse „Kunde“ (ab 1.52) */
    private array $customerEvents = [];

    /** @var array<string, string> typeKey `list:<route>/<eintrag>` → Plugin (1.53.1) */
    private array $moveLists = [];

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
            // ab 1.52 (5.34.10)
            'section' => \in_array($type['section'] ?? null, self::SECTIONS, true) ? $type['section'] : null,
            'acceptsMove' => \array_key_exists('acceptsMove', $type) ? (bool) $type['acceptsMove'] : $kind === StationDefinition::KIND_FLOW,
        ];
    }

    /** @param array<string, mixed> $relocator `typeKey` */
    public function addRelocator(array $relocator): void
    {
        $typeKey = trim((string) ($relocator['typeKey'] ?? ''));
        if ($typeKey !== '') {
            $this->relocators[$typeKey] = true;
        }
    }

    /**
     * 1.53.1 (5.34.10): Listen eines Plugins, die verschobene Positionen annehmen, z. B.
     * `addMoveLists(['plugin' => 'proba', 'typeKeys' => ['list:ld.proba.workspace/eingang']])`. Fremde Listen ohne Meldung nehmen nichts an.
     */
    public function addMoveLists(array $lists): void
    {
        $plugin = trim((string) ($lists['plugin'] ?? ''));
        if ($plugin === '' || !\is_array($lists['typeKeys'] ?? null)) {
            return;
        }
        foreach ($lists['typeKeys'] as $typeKey) {
            if (\is_string($typeKey) && str_starts_with($typeKey, 'list:')) {
                $this->moveLists[$typeKey] = $plugin;
            }
        }
    }

    /** Plugin, das diese Liste als Ziel angemeldet hat, sonst null. */
    public function getMoveListPlugin(string $typeKey): ?string
    {
        return $this->moveLists[$typeKey] ?? null;
    }

    public function hasRelocator(string $typeKey): bool
    {
        return isset($this->relocators[$typeKey]);
    }

    /** @return list<string> */
    public function getRelocators(): array
    {
        return array_keys($this->relocators);
    }

    /** @param array<string, mixed> $events `plugin`, `events` */
    public function addStartEvents(array $events): void
    {
        self::addEvents($this->startEvents, $events);
    }

    /** @return array<string, list<string>> Plugin => Ereignisnamen */
    public function getStartEvents(): array
    {
        return $this->startEvents;
    }

    /** @param array<string, mixed> $events `plugin`, `events` */
    public function addCustomerEvents(array $events): void
    {
        self::addEvents($this->customerEvents, $events);
    }

    /** @return array<string, list<string>> Plugin => Ereignisnamen */
    public function getCustomerEvents(): array
    {
        return $this->customerEvents;
    }

    /**
     * @param array<string, list<string>> $list
     * @param array<string, mixed> $events
     */
    private static function addEvents(array &$list, array $events): void
    {
        $plugin = strtolower(trim((string) ($events['plugin'] ?? '')));
        if ($plugin === '') {
            return;
        }
        $names = array_filter(array_map(static fn (mixed $name): string => trim((string) $name), (array) ($events['events'] ?? [])),
            static fn (string $name): bool => (bool) preg_match('/^[a-z0-9_]+(\.[a-z0-9_]+)+$/', $name));
        $list[$plugin] = array_values(array_unique([...($list[$plugin] ?? []), ...$names]));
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
