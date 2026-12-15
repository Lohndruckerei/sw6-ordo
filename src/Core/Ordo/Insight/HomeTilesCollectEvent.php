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
 *
 * **Ab 1.32 (Widgets, admin-api.md 5.20, nur ergänzt):** Dasselbe Ereignis füllt die Widget-Startseite. `getMode()` sagt, wofür gefragt wird:
 * `tiles` (bisher, `GET /home`), `widgets` (Daten der Widgets auf der Startseite) oder `catalog` (Bibliothek „Widget hinzufügen“, keine Zahlen
 * nötig). Wer mag, meldet seine Widgets mit `addWidget(['key' => 'to_check', 'plugin' => 'proba', 'area' => 'artwork', 'label' => 'Zu prüfen',
 * 'description' => '…', 'size' => 'S', 'sizes' => ['S', 'M'], 'standard' => true, 'settings' => ['period', 'station', 'mine'], 'privilege' =>
 * 'ld_proba.viewer', 'to' => [...]])` und rechnet nur, was `wants('proba', 'to_check')` verlangt; die Einstellungen des Benutzers liefert
 * `getWidgetSettings('proba', 'to_check')`. Plugins, die nur `addTile` kennen, laufen unverändert weiter: Ordo macht aus jeder Kachel ein
 * Widget (Größe aus der Form, Bereich aus dem Plugin).
 */
final class HomeTilesCollectEvent extends Event
{
    public const NAME = 'ordo.home_tiles.collect';

    public const MODE_TILES = 'tiles';
    public const MODE_WIDGETS = 'widgets';
    public const MODE_CATALOG = 'catalog';

    public const SECTION_METRICS = 'metrics';
    public const SECTION_ATTENTION = 'attention';

    /** @var list<array{tile: array<string, mixed>, stationId: ?string, section: string}> */
    private array $tiles = [];

    /** @var list<array<string, mixed>> */
    private array $widgets = [];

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
        private readonly string $mode = self::MODE_TILES,
        /** Widget-Schlüssel `<plugin>.<key>` => Einstellungen; null = alle (Modus `tiles`) */
        private readonly ?array $requested = null,
    ) {
    }

    /** Ab 1.32: `tiles`, `widgets` oder `catalog`. */
    public function getMode(): string
    {
        return $this->mode;
    }

    public function isCatalog(): bool
    {
        return $this->mode === self::MODE_CATALOG;
    }

    /** Ab 1.32: Soll dieses Widget gerechnet werden? Im Katalog nie, bei `tiles` immer, bei `widgets` nur die auf der Startseite. */
    public function wants(string $plugin, string $key): bool
    {
        if ($this->mode === self::MODE_CATALOG) {
            return false;
        }

        return $this->requested === null || \array_key_exists(self::widgetKey($plugin, $key), $this->requested);
    }

    /**
     * Ab 1.32: Einstellungen des Benutzers für ein Widget (`period`: today|tomorrow|week|month, `stationId`, `mine`: bool), leer = Vorgaben.
     *
     * @return array<string, mixed>
     */
    public function getWidgetSettings(string $plugin, string $key): array
    {
        $settings = $this->requested[self::widgetKey($plugin, $key)] ?? [];

        return \is_array($settings) ? $settings : [];
    }

    /** @return list<string> Ab 1.32: angefragte Widget-Schlüssel (`<plugin>.<key>`); null = alle */
    public function getRequestedWidgets(): ?array
    {
        return $this->requested === null ? null : array_keys($this->requested);
    }

    /**
     * Ab 1.32: Widget für die Bibliothek melden (Felder siehe Klassenkommentar und admin-api.md 5.20.2). Darf in jedem Modus gerufen werden.
     *
     * @param array<string, mixed> $definition
     */
    public function addWidget(array $definition): void
    {
        $this->widgets[] = $definition;
    }

    /** @return list<array<string, mixed>> */
    public function getWidgets(): array
    {
        return $this->widgets;
    }

    private static function widgetKey(string $plugin, string $key): string
    {
        $plugin = strtolower($plugin);

        return str_starts_with($key, $plugin . '.') ? $key : $plugin . '.' . $key;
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
