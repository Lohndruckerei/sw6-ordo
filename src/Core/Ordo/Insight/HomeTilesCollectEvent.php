<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Insight;

use Shopware\Core\Framework\Context;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Server-Ereignis `ordo.home_tiles.collect` (Vertrag 1.25, admin-api.md 5.16.4): Kacheln der Startseiten.
 *
 * Fach-Plugins hören nur auf den **Namen** und brauchen keine Ordo-Klasse (Typ-Hinweis `object`). Beispiel:
 *
 *     public static function getSubscribedEvents(): array { return ['ordo.home_tiles.collect' => 'tiles']; }
 *     public function tiles(object $event): void {
 *         $mine = array_filter($event->getStations(), fn (array $s) => $s['plugin'] === 'proba');
 *         if ($mine === [] || !$event->getContext()->isAllowed('ld_proba.viewer')) { return; }
 *         $counts = $this->counts();                                   // EINE Abfrage für alle Kacheln dieser Art
 *         foreach ($mine as $station) {
 *             $event->addTile(['key' => 'proba.late', 'plugin' => 'proba', 'label' => 'überfällig', 'value' => $counts['late'],
 *                 'state' => $counts['late'] > 0 ? 'warn' : 'ok'], $station['id']);
 *         }
 *         $event->addTile(['key' => 'proba.to_check', 'plugin' => 'proba', 'label' => 'zu prüfen', 'value' => $counts['open']]);
 *     }
 *
 * Kachel: `{key, plugin, label, value, format: number|currency|percent|duration|text, currency?, unit?, state: ok|warn|err|muted, hint?,
 * compare?: {value, label, trend}, rows?: [{label, value, hint?, to?}] (≤ 5), series?: [{label, value}] (≤ 31), to?: {name, params, query},
 * privilege?, order?}`. Kacheln zu fremden Stationen und mit fehlendem `privilege` verwirft Ordo.
 */
final class HomeTilesCollectEvent extends Event
{
    public const NAME = 'ordo.home_tiles.collect';

    public const SECTION_METRICS = 'metrics';
    public const SECTION_ATTENTION = 'attention';

    /** @var list<array{tile: array<string, mixed>, stationId: ?string, section: string}> */
    private array $tiles = [];

    /**
     * @param list<array<string, mixed>> $stations
     * @param list<string> $roleGroups
     */
    public function __construct(
        private readonly string $scope,
        private readonly ?string $workspaceId,
        private readonly array $stations,
        private readonly array $roleGroups,
        private readonly ?string $userId,
        private readonly Context $context,
        private readonly \DateTimeZone $timeZone,
    ) {
    }

    /** `overall` (Gesamt-Startseite der Person) oder `workspace`. */
    public function getScope(): string
    {
        return $this->scope;
    }

    public function getWorkspaceId(): ?string
    {
        return $this->workspaceId;
    }

    /** @return list<array<string, mixed>> Stationen der Startseite wie `stations/mine` (5.12.4) plus `workspaceId`, `mode` */
    public function getStations(): array
    {
        return $this->stations;
    }

    /** @return list<string> `chef`, `service`, `artwork`, `production`, `logistics`, `accounting` */
    public function getRoleGroups(): array
    {
        return $this->roleGroups;
    }

    public function getUserId(): ?string
    {
        return $this->userId;
    }

    public function getContext(): Context
    {
        return $this->context;
    }

    /** Zeitzone für „heute“ (Admin-Benutzer, sonst Europe/Berlin). */
    public function getTimeZone(): \DateTimeZone
    {
        return $this->timeZone;
    }

    /** @param array<string, mixed> $tile */
    public function addTile(array $tile, ?string $stationId = null, string $section = self::SECTION_METRICS): void
    {
        $this->tiles[] = [
            'tile' => $tile,
            'stationId' => $stationId !== null ? strtolower($stationId) : null,
            'section' => $section === self::SECTION_ATTENTION ? self::SECTION_ATTENTION : self::SECTION_METRICS,
        ];
    }

    /** @return list<array{tile: array<string, mixed>, stationId: ?string, section: string}> */
    public function getTiles(): array
    {
        return $this->tiles;
    }
}
