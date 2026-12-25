<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Station;

use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/** Sammelt die Stationstypen einmal je Anfrage über `ordo.station_types.collect`. */
class StationTypeRegistry
{
    private ?StationTypesCollectEvent $collected = null;

    public function __construct(private readonly EventDispatcherInterface $dispatcher)
    {
    }

    public function collect(): StationTypesCollectEvent
    {
        if ($this->collected === null) {
            $this->collected = new StationTypesCollectEvent();
            $this->dispatcher->dispatch($this->collected, StationTypesCollectEvent::NAME);
        }

        return $this->collected;
    }

    /** @return array<string, array<string, mixed>> */
    public function types(): array
    {
        return $this->collect()->getTypes();
    }

    public const LIST_PREFIX = 'list:';

    /**
     * Ab 1.52 (5.34.6): Abschnitt der Stationen „Liste“. Ordos Bereiche nach Eintrag, die Arbeitsplätze der Fach-Plugins nach Route
     * (dieselben Routen wie OrdoStationTypesSubscriber::LIST_WORKSPACES; Pecunia hat keinen Abschnitt auf dem Auftragsweg).
     */
    public const LIST_SECTIONS = [
        'ld.ordo.workspace' => ['service' => 'service', 'artwork' => 'artwork', 'production' => 'production', 'shipping' => 'shipping'],
        'ld.proba.workspace' => ['*' => 'artwork'],
        'ld.opus.workspace' => ['*' => 'production'],
        'ld.vectura.dispatch' => ['*' => 'shipping'],
    ];
    private const LIST_KEY = '/^list:([a-z0-9_.]+)\/([A-Za-z0-9_-]{1,64})$/';

    /**
     * Typ zum Schlüssel; für `list:<route>/<eintrag>` ein Typ „Liste“ (Übergang), wenn die Route zu einem aktiven Plugin gehört.
     *
     * @return array<string, mixed>|null
     */
    public function type(string $key): ?array
    {
        if (preg_match(self::LIST_KEY, $key, $match)) {
            $plugin = $this->collect()->getListWorkspaces()[$match[1]] ?? null;

            return $plugin === null ? null : [
                'key' => $key,
                'plugin' => $plugin,
                'kind' => StationDefinition::KIND_FLOW,
                'label' => $match[2],
                'icon' => null,
                'configSchema' => [],
                'privileges' => $this->collect()->getListPrivileges($match[1], $match[2]) ?? ['view' => [], 'edit' => [], 'levels' => []],
                'orderStates' => [],
                'workspace' => $match[1],
                'entry' => $match[2],
                'section' => self::LIST_SECTIONS[$match[1]][$match[2]] ?? self::LIST_SECTIONS[$match[1]]['*'] ?? null,
                // 1.53.1: Listen fremder Plugins nehmen nur an, wenn ihr Plugin sie mit `addMoveLists` meldet; Ordos eigene immer
                'acceptsMove' => $plugin === 'ordo' || $this->collect()->getMoveListPlugin($key) === $plugin,
            ];
        }

        return $this->types()[$key] ?? null;
    }

    public function isAvailable(string $key): bool
    {
        return $this->type($key) !== null;
    }

    public function reset(): void
    {
        $this->collected = null;
    }
}
