<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Path;

use Shopware\Core\Framework\Context;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Server-Ereignis `ordo.station_counts.collect` (Zählvertrag 1.44, admin-api.md 5.27): Jede Station liefert selbst „zu tun“ und „Info“ aus
 * derselben Abfrage wie ihre Liste; Ordo sammelt nur ein. Fach-Plugins hören nur auf den **Namen** (Typ-Hinweis `object`):
 *
 *     public static function getSubscribedEvents(): array { return ['ordo.station_counts.collect' => 'counts']; }
 *     public function counts(object $event): void {
 *         $mine = array_filter($event->getStations(), fn (array $s) => $s['plugin'] === 'proba');
 *         if ($mine === [] || !$event->getContext()->isAllowed('ld_proba.viewer')) { return; }
 *         $rows = $this->queue->countByStation($mine);                 // EINE Abfrage, dieselbe wie die Liste
 *         foreach ($mine as $s) { $event->setCount($s['id'], $rows[$s['id']]['todo'] ?? 0, $rows[$s['id']]['info'] ?? 0); }
 *     }
 *
 * Antworten für Stationen anderer Plugins verwirft Ordo. `todo: null` = nicht gezählt (Oberfläche zeigt „wird geladen“, nie 0).
 */
final class StationCountsCollectEvent extends Event
{
    public const NAME = 'ordo.station_counts.collect';

    /** @var array<string, array{todo: ?int, info: int, warn: int}> */
    private array $counts = [];

    /** @var array<string, string> Station-ID => Plugin */
    private array $owners = [];

    /**
     * @param list<array<string, mixed>> $stations Arrays wie `stations/mine` (5.12.4): id, typeKey, plugin, config, name
     */
    public function __construct(
        private readonly array $stations,
        private readonly Context $context,
        private readonly ?string $userId,
        private readonly \DateTimeZone $timeZone,
    ) {
        foreach ($stations as $station) {
            $this->owners[(string) $station['id']] = (string) ($station['plugin'] ?? '');
        }
    }

    /** @return list<array<string, mixed>> */
    public function getStations(): array
    {
        return $this->stations;
    }

    public function getContext(): Context
    {
        return $this->context;
    }

    public function getUserId(): ?string
    {
        return $this->userId;
    }

    public function getTimeZone(): \DateTimeZone
    {
        return $this->timeZone;
    }

    /** Zahlen einer Station; unbekannte Stationen werden übergangen. Negative Werte gelten als 0, `warn` höchstens `todo`. */
    public function setCount(string $stationId, ?int $todo, int $info = 0, int $warn = 0): void
    {
        $stationId = strtolower($stationId);
        if (!isset($this->owners[$stationId])) {
            return;
        }
        $todo = $todo === null ? null : max(0, $todo);
        $this->counts[$stationId] = [
            'todo' => $todo,
            'info' => max(0, $info),
            'warn' => $todo === null ? 0 : min($todo, max(0, $warn)),
        ];
    }

    /** @return array<string, array{todo: ?int, info: int, warn: int}> */
    public function getCounts(): array
    {
        return $this->counts;
    }
}
