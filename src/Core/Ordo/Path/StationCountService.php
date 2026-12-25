<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Path;

use Lohndruckerei\Ordo\Core\Ordo\Station\StationService;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Zählvertrag 1.44 (admin-api.md 5.27): sammelt „zu tun“/„Info“ für **alle** Stationen ein. Ordo-Stationen zählt Ordo selbst
 * (`StationQueueService`), alle anderen antworten über `ordo.station_counts.collect`. Ordo rechnet nichts um.
 */
class StationCountService
{
    public const SOURCE_SERVER = 'server';
    public const SOURCE_NONE = 'none';

    public function __construct(
        private readonly StationQueueService $queue,
        private readonly StationService $stations,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @param list<string> $stationIds leer = alle Stationen des Benutzers
     *
     * @return array<string, array{todo: ?int, info: int, warn: int, count: ?int, source: string}>
     */
    public function collect(array $stationIds, Context $context): array
    {
        $visible = $this->visibleStations($context);
        $wanted = array_map('strtolower', array_filter($stationIds, 'is_string'));
        $stations = $wanted === [] ? $visible : array_intersect_key($visible, array_flip($wanted));

        return $this->countStations($stations, $context);
    }

    /**
     * Ab 1.52 (5.34.8a `waiting`): Zahlen für die übergebenen Stationen, ohne Sichtbarkeitsprüfung (Ziele von „Verschieben“ liegen
     * oft in fremden Arbeitsplätzen). Ordo zählt eigene Stationen nur mit `ld_ordo_position:read`, fremde fragt es beim Eigentümer.
     *
     * @param array<string, array<string, mixed>> $stations Station-ID => Station `{id, plugin, typeKey, …}`
     *
     * @return array<string, array{todo: ?int, info: int, warn: int, count: ?int, source: string}>
     */
    public function countStations(array $stations, Context $context): array
    {
        if ($stations === []) {
            return [];
        }

        $ordo = [];
        $foreign = [];
        foreach ($stations as $id => $station) {
            if (($station['plugin'] ?? '') === 'ordo') {
                $ordo[] = $id;
            } else {
                $foreign[] = $station;
            }
        }

        $result = [];
        if ($ordo !== [] && self::allowed($context, 'ld_ordo_position:read')) {
            foreach ($this->queue->counts($ordo) as $id => $numbers) {
                $result[$id] = self::row($numbers['todo'], $numbers['info'], $numbers['warn'], self::SOURCE_SERVER);
            }
        }
        foreach ($ordo as $id) {
            // Ordo-Stationen ohne Zahl (Statistik) oder ohne Leserecht: beantwortet, aber ohne Zahl
            $result[$id] ??= self::row(null, 0, 0, self::SOURCE_SERVER);
        }

        if ($foreign !== []) {
            $source = $context->getSource();
            $event = new StationCountsCollectEvent(array_values($foreign), $context,
                $source instanceof AdminApiSource ? $source->getUserId() : null, new \DateTimeZone('Europe/Berlin'));
            $this->dispatch($event);
            $answered = $event->getCounts();
            foreach ($foreign as $station) {
                $id = $station['id'];
                $result[$id] = isset($answered[$id])
                    ? self::row($answered[$id]['todo'], $answered[$id]['info'], $answered[$id]['warn'], self::SOURCE_SERVER)
                    : self::row(null, 0, 0, self::SOURCE_NONE);
            }
        }

        return $result;
    }

    /**
     * Stationen, die der Benutzer in seinen Arbeitsplätzen sieht (wie `stations/mine`), je ID einmal.
     *
     * @return array<string, array<string, mixed>>
     */
    private function visibleStations(Context $context): array
    {
        $stations = [];
        foreach ($this->stations->mine($context)['workspaces'] ?? [] as $workspace) {
            foreach ($workspace['stations'] ?? [] as $station) {
                $stations[strtolower((string) $station['id'])] ??= [
                    'id' => strtolower((string) $station['id']),
                    'typeKey' => $station['typeKey'] ?? '',
                    'plugin' => $station['plugin'] ?? '',
                    'config' => $station['config'] ?? [],
                    'name' => $station['name'] ?? '',
                ];
            }
        }

        return $stations;
    }

    private function dispatch(StationCountsCollectEvent $event): void
    {
        if (!method_exists($this->dispatcher, 'getListeners')) {
            $this->dispatcher->dispatch($event, StationCountsCollectEvent::NAME);

            return;
        }
        foreach ($this->dispatcher->getListeners(StationCountsCollectEvent::NAME) as $listener) {
            try {
                $listener($event, StationCountsCollectEvent::NAME, $this->dispatcher);
            } catch (\Throwable $e) {
                $this->logger->error('Ordo: Zahlen einer Station nicht lesbar', ['exception' => $e->getMessage()]);
            }
        }
    }

    /** @return array{todo: ?int, info: int, warn: int, count: ?int, source: string} */
    private static function row(?int $todo, int $info, int $warn, string $source): array
    {
        return ['todo' => $todo, 'info' => $info, 'warn' => $todo === null ? 0 : $warn, 'count' => $todo, 'source' => $source];
    }

    private static function allowed(Context $context, string $privilege): bool
    {
        $source = $context->getSource();

        return $source instanceof AdminApiSource && ($source->isAdmin() || $source->isAllowed($privilege));
    }
}
