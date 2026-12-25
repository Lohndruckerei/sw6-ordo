<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Insight;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Core\Ordo\Calendar\WorkCalendar;
use Lohndruckerei\Ordo\Core\Ordo\Path\StationCountService;
use Lohndruckerei\Ordo\Core\Ordo\Path\StationQueueService;
use Lohndruckerei\Ordo\Core\Ordo\Station\StationService;
use Lohndruckerei\Ordo\Core\Ordo\Station\WorkspaceRoleDefinition;
use Lohndruckerei\Ordo\Service\OrdoAcl;
use Lohndruckerei\Ordo\Service\TaskRules;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * Startseite aus Widgets (Vertrag 1.32, admin-api.md 5.20; KONZEPT-STATIONEN §11.11, Entscheidung W1 b): Bibliothek aus den Widgets und
 * Kacheln aller Plugins (`ordo.home_tiles.collect`), Layout je Benutzer (`user_config`), Vorlage je Arbeitsplatz, „Jetzt zu tun“ immer oben.
 *
 * Sichtbar ist nur, was die Rechte erlauben: Bereiche aus den Stationen aller Arbeitsplätze des Benutzers (Chef und Admin: alle), dazu
 * `privilege` jedes Widgets. Ein fehlerhaftes Plugin nimmt den anderen ihre Widgets nicht weg.
 */
class WidgetService
{
    public const CONFIG_PREFIX = 'ld.ordo.widgets.';
    public const OVERALL_TEMPLATE = 'LdOrdo.widgets.overallTemplate';
    public const OVERALL = 'overall';
    /** Ordo-Stationstypen mit eigener Seite statt Stationsliste */
    private const ROUTED_TYPES = ['ordo.offers_open', 'ordo.inquiries', 'ordo.returns', 'ordo.complaints', 'ordo.statistics'];
    private const ALL_GROUPS = ['chef', 'service', 'artwork', 'production', 'logistics', 'accounting'];

    public function __construct(
        private readonly StationService $stations,
        private readonly StationQueueService $queue,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly StatisticsService $statistics,
        private readonly WorkCalendar $calendar,
        private readonly WeatherService $weather,
        private readonly SystemConfigService $config,
        private readonly Connection $connection,
        private readonly LoggerInterface $logger,
        private readonly ?StationCountService $stationCounts = null,
    ) {
    }

    /**
     * Startseite mit Daten: `{workspaceId, custom, template, mayTemplate, items[{id, key, …Definition, size, settings, to, stationId?, data}]}`.
     *
     * @return array<string, mixed>
     */
    public function page(?string $workspaceId, Context $context): array
    {
        $scope = $this->scope($workspaceId, $context);
        $storedPage = $this->userLayout($scope, $context);
        $templatePage = $this->template($scope);
        $stored = $storedPage['widgets'] ?? null;
        $template = $templatePage['widgets'] ?? null;
        // „Boxen verschieben“: Anordnung aus dem eigenen Layout, sonst aus der Vorlage, sonst gruppiert
        $arrangement = ($storedPage ?? $templatePage)['arrangement'] ?? WidgetRules::GROUPED;

        // Definitionen: im Katalog-Modus nur, wenn noch nichts gespeichert ist (Vorgabe aus den ★), sonst reicht der Widget-Lauf
        $raw = $stored ?? $template;
        if ($raw === null) {
            $definitions = $this->collect($scope, $context, HomeTilesCollectEvent::MODE_CATALOG, [])['definitions'];
            $layout = WidgetRules::defaultLayout($definitions, $scope['pageGroups']);
        } else {
            $layout = $raw;
        }
        $requested = [];
        foreach ($layout as $item) {
            if (\is_array($item) && \is_string($item['key'] ?? null)) {
                $requested[$item['key']] = \is_array($item['settings'] ?? null) ? $item['settings'] : [];
            }
        }
        $requested[WidgetRules::NOW] = [];
        $collected = $this->collect($scope, $context, HomeTilesCollectEvent::MODE_WIDGETS, $requested);
        $definitions = $collected['definitions'];
        $layout = WidgetRules::layout($layout, $definitions, array_keys($scope['stations']), $arrangement);
        $german = $this->german($context);

        $items = [];
        foreach ($layout as $index => $item) {
            $definition = $definitions[$item['key']];
            $items[] = $this->item($index, $item, $definition, $collected['tiles'][$item['key']] ?? null, $scope, $context, $german);
        }

        return [
            'workspaceId' => $scope['workspaceId'],
            // Volltest 2 A-7: Name und Modus der Seite (Überschrift auch ohne Leiste; Ansehen ohne „Meine Aufgaben“)
            'workspaceName' => $scope['pageName'],
            'mode' => $scope['pageMode'],
            'custom' => $stored !== null,
            'template' => $template !== null,
            'arrangement' => $arrangement,
            'mayTemplate' => self::mayTemplate($context),
            'generatedAt' => (new \DateTimeImmutable())->format(\DATE_ATOM),
            'items' => $items,
        ];
    }

    /**
     * Bibliothek („Widget hinzufügen“): `{areas[{key, label}], widgets[Definition]}`, nur erlaubte Widgets.
     *
     * @return array<string, mixed>
     */
    public function catalog(?string $workspaceId, Context $context): array
    {
        $scope = $this->scope($workspaceId, $context);
        $definitions = $this->collect($scope, $context, HomeTilesCollectEvent::MODE_CATALOG, [])['definitions'];
        $german = $this->german($context);
        $rank = array_flip(WidgetRules::AREAS);
        $list = array_values($definitions);
        usort($list, static fn (array $a, array $b): int => [$rank[$a['area']], $a['order'], $a['label']] <=> [$rank[$b['area']], $b['order'], $b['label']]);
        $used = array_values(array_unique(array_column($list, 'area')));

        return [
            'workspaceId' => $scope['workspaceId'],
            'areas' => array_map(static fn (string $area): array => ['key' => $area, 'label' => WidgetRules::AREA_LABELS[$area][$german ? 0 : 1]],
                array_values(array_filter(WidgetRules::AREAS, static fn (string $a): bool => \in_array($a, $used, true)))),
            'stations' => array_values(array_map(static fn (array $s): array => ['id' => $s['id'], 'name' => $s['name'], 'workspaceId' => $s['workspaceId']],
                $scope['stations'])),
            'widgets' => array_map(static fn (array $d): array => ['standard' => $d['standard'] !== [], 'standardAreas' => $d['standard'],
                'settings' => self::schemaWithStations($d['settings'], $scope), 'multiple' => $d['kind'] === 'station'] + $d, $list),
        ];
    }

    /**
     * Eigenes Layout speichern (je Benutzer). Unerlaubtes fällt weg, „Jetzt zu tun“ kommt nach vorn.
     * `arrangement` (`grouped`|`free`) wird mitgespeichert; fehlt es (`null`), bleibt die bisher gespeicherte Anordnung.
     *
     * @return array{widgets: list<array<string, mixed>>, arrangement: string} gespeichertes Layout
     */
    public function saveLayout(?string $workspaceId, mixed $widgets, Context $context, mixed $arrangement = null): array
    {
        $userId = self::userId($context);
        if ($userId === null) {
            throw new \DomainException('Nur angemeldete Benutzer der Administration haben eine eigene Startseite.');
        }
        if (!\is_array($widgets)) {
            throw new \DomainException('„widgets“ muss eine Liste sein.');
        }
        $scope = $this->scope($workspaceId, $context);
        $arrangement = $arrangement === null ? ($this->userLayout($scope, $context)['arrangement'] ?? WidgetRules::GROUPED) : WidgetRules::arrangement($arrangement);
        $definitions = $this->collect($scope, $context, HomeTilesCollectEvent::MODE_CATALOG, [])['definitions'];
        $layout = WidgetRules::layout($widgets, $definitions, array_keys($scope['stations']), $arrangement);
        $key = self::CONFIG_PREFIX . ($scope['workspaceId'] ?? self::OVERALL);
        // im vorhandenen JSON von `user_config` (ohne Migration); alte Einträge ohne `arrangement` gelten als `grouped`
        $value = json_encode(['version' => 1, 'widgets' => $layout, 'arrangement' => $arrangement], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE);
        $now = (new \DateTimeImmutable())->format('Y-m-d H:i:s.v');
        $this->connection->executeStatement(
            'INSERT INTO `user_config` (`id`, `user_id`, `key`, `value`, `created_at`) VALUES (:id, :user, :key, :value, :now)
             ON DUPLICATE KEY UPDATE `value` = :value, `updated_at` = :now',
            ['id' => Uuid::randomBytes(), 'user' => Uuid::fromHexToBytes($userId), 'key' => $key, 'value' => $value, 'now' => $now]
        );

        return ['widgets' => self::layoutJson($layout), 'arrangement' => $arrangement];
    }

    /** „Zurücksetzen“: eigenes Layout löschen, danach gilt die Vorlage. */
    public function resetLayout(?string $workspaceId, Context $context): void
    {
        $userId = self::userId($context);
        if ($userId === null) {
            return;
        }
        $scope = $this->scope($workspaceId, $context);
        $this->connection->executeStatement('DELETE FROM `user_config` WHERE `user_id` = :user AND `key` = :key',
            ['user' => Uuid::fromHexToBytes($userId), 'key' => self::CONFIG_PREFIX . ($scope['workspaceId'] ?? self::OVERALL)]);
    }

    /**
     * Vorlage des Arbeitsplatzes (bzw. der Gesamt-Startseite) setzen; `null` = zurück zur Vorgabe aus den ★-Widgets.
     * Nur Chef oder Einrichtung (`ld_ordo.chef`, `ld_ordo.setup`). Notizen gehören nie in eine Vorlage.
     * `arrangement` (`grouped`|`free`) wird mitgespeichert; fehlt es (`null`), bleibt die bisherige Anordnung der Vorlage.
     *
     * @return array{widgets: list<array<string, mixed>>, arrangement: string}|null
     */
    public function saveTemplate(?string $workspaceId, mixed $widgets, Context $context, mixed $arrangement = null): ?array
    {
        if (!self::mayTemplate($context)) {
            throw new \DomainException('Vorlagen ändern nur Chef und Einrichtung.');
        }
        $workspaceId = $workspaceId !== null && $workspaceId !== '' ? strtolower($workspaceId) : null;
        if ($workspaceId !== null && (!Uuid::isValid($workspaceId)
            || $this->connection->fetchOne('SELECT 1 FROM `ld_ordo_workspace` WHERE `id` = :id', ['id' => Uuid::fromHexToBytes($workspaceId)]) === false)) {
            throw new \OutOfBoundsException();
        }
        $layout = null;
        if ($widgets !== null) {
            if (!\is_array($widgets)) {
                throw new \DomainException('„widgets“ muss eine Liste sein.');
            }
            // Die Vorlage gilt für alle: Bibliothek der speichernden Person, ohne persönliche Notiz und ohne Stationen (die sind je Person verschieden)
            $scope = $this->scope($workspaceId, $context, true);
            $arrangement = $arrangement === null ? ($this->template($scope)['arrangement'] ?? WidgetRules::GROUPED) : WidgetRules::arrangement($arrangement);
            $definitions = array_filter($this->collect($scope, $context, HomeTilesCollectEvent::MODE_CATALOG, [])['definitions'],
                static fn (array $d): bool => $d['kind'] !== 'station');
            $layout = array_map(static function (array $item): array {
                unset($item['settings']['text']);

                return $item;
            }, WidgetRules::layout($widgets, $definitions, [], $arrangement));
        }
        $stored = $layout === null ? null : ['version' => 1, 'widgets' => $layout, 'arrangement' => $arrangement];
        $json = $stored === null ? null : json_encode($stored, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE);
        if ($workspaceId === null) {
            $this->config->set(self::OVERALL_TEMPLATE, $stored);
        } else {
            $this->connection->executeStatement('UPDATE `ld_ordo_workspace` SET `home_widgets` = :json, `updated_at` = :now WHERE `id` = :id',
                ['json' => $json, 'now' => (new \DateTimeImmutable())->format('Y-m-d H:i:s.v'), 'id' => Uuid::fromHexToBytes($workspaceId)]);
        }

        return $layout === null ? null : ['widgets' => self::layoutJson($layout), 'arrangement' => $arrangement];
    }

    /** Leere Einstellungen als JSON-Objekt `{}` statt `[]`. */
    private static function settingsJson(array $settings): array|\stdClass
    {
        return $settings === [] ? new \stdClass() : $settings;
    }

    private static function layoutJson(array $layout): array
    {
        return array_map(static fn (array $item): array => ['settings' => self::settingsJson($item['settings'])] + $item, $layout);
    }

    public static function mayTemplate(Context $context): bool
    {
        $source = $context->getSource();

        return $source instanceof AdminApiSource && ($source->isAdmin() || $source->isAllowed(OrdoAcl::CHEF) || $source->isAllowed(OrdoAcl::SETUP));
    }

    /**
     * Wer bin ich auf dieser Startseite: Arbeitsplatz, Stationen (alle Arbeitsplätze, für Einstellungen und Ziele), Stationen zum
     * Bearbeiten der Seite („Jetzt zu tun“), Rollengruppen der Seite (Vorgabe) und erlaubte Bereiche (Bibliothek).
     *
     * @return array<string, mixed>
     */
    private function scope(?string $workspaceId, Context $context, bool $forTemplate = false): array
    {
        $mine = $this->stations->mine($context);
        $workspaces = $mine['workspaces'];
        $workspaceId = $workspaceId !== null && $workspaceId !== '' ? strtolower($workspaceId) : null;
        // Gesamt-Startseite wie GET /home (5.16.4): die Arbeitsplätze zum Bearbeiten, ohne solche alle
        $edit = array_values(array_filter($workspaces, static fn (array $w): bool => $w['mode'] === WorkspaceRoleDefinition::MODE_EDIT));
        $page = $edit !== [] ? $edit : $workspaces;
        if ($workspaceId !== null) {
            $page = array_values(array_filter($workspaces, static fn (array $w): bool => $w['id'] === $workspaceId));
            if ($page === [] && !$forTemplate) {
                throw new \OutOfBoundsException();
            }
        }
        $stations = [];
        foreach ($workspaces as $workspace) {
            foreach ($workspace['stations'] as $station) {
                $stations[$station['id']] ??= $station + ['workspaceId' => $workspace['id'], 'mode' => $workspace['mode']];
            }
        }
        $pageStations = [];
        $editStations = [];
        foreach ($page as $workspace) {
            foreach ($workspace['stations'] as $station) {
                $pageStations[$station['id']] ??= $station + ['workspaceId' => $workspace['id'], 'mode' => $workspace['mode']];
                if ($workspace['mode'] === WorkspaceRoleDefinition::MODE_EDIT) {
                    $editStations[$station['id']] ??= $pageStations[$station['id']];
                }
            }
        }
        $source = $context->getSource();
        $chef = $source instanceof AdminApiSource && ($source->isAdmin() || $context->isAllowed(OrdoAcl::CHEF));
        $groups = $chef ? self::ALL_GROUPS : StatisticsRules::roleGroups(array_values($stations), false);
        $pageGroups = StatisticsRules::roleGroups(array_values($pageStations), $chef && $workspaceId === null);
        if ($chef && $workspaceId === null && \in_array('chef', $pageGroups, true)) {
            $pageGroups = ['chef'];
        }

        return [
            'workspaceId' => $workspaceId,
            'stations' => $stations,
            'editStations' => $editStations,
            'pageStations' => $pageStations,
            // Volltest 2 A-7: Startseite eines Arbeitsplatzes, den die Person nur ansieht
            'pageMode' => $page !== [] && array_filter($page, static fn (array $w): bool => $w['mode'] === WorkspaceRoleDefinition::MODE_EDIT) === []
                ? WorkspaceRoleDefinition::MODE_VIEW : WorkspaceRoleDefinition::MODE_EDIT,
            'pageName' => $workspaceId !== null && $page !== [] ? (string) ($page[0]['name'] ?? '') : null,
            'groups' => $groups,
            'pageGroups' => $pageGroups,
            'chef' => $chef,
        ];
    }

    /**
     * Ereignis auslösen und Definitionen (erlaubt, normalisiert) sowie Daten je Widget einsammeln.
     *
     * @param array<string, array<string, mixed>> $requested
     *
     * @return array{definitions: array<string, array<string, mixed>>, tiles: array<string, array<string, mixed>>}
     */
    private function collect(array $scope, Context $context, string $mode, array $requested): array
    {
        $source = $context->getSource();
        $event = new HomeTilesCollectEvent($scope['workspaceId'] === null ? 'overall' : 'workspace', $scope['workspaceId'], array_values($scope['stations']),
            $scope['groups'], $source instanceof AdminApiSource ? $source->getUserId() : null, $context, $this->statistics->zone($context), $mode, $requested);
        foreach ($this->dispatcher->getListeners(HomeTilesCollectEvent::NAME) as $listener) {
            try {
                $listener($event, HomeTilesCollectEvent::NAME, $this->dispatcher);
            } catch (\Throwable $e) {
                $this->logger->error('Ordo: Widgets eines Plugins nicht lesbar', ['exception' => $e->getMessage()]);
            }
        }

        $allowedAreas = array_flip(['general', ...array_map(static fn (string $g): string => WidgetRules::GROUP_AREAS[$g], $scope['groups'])]);
        $definitions = [];
        foreach ($event->getWidgets() as $raw) {
            $definition = WidgetRules::definition($raw);
            if ($definition === null || isset($definitions[$definition['key']]) || !$this->visible($definition, $scope, $allowedAreas, $context)) {
                continue;
            }
            $definitions[$definition['key']] = $definition;
        }
        $tiles = [];
        foreach ($event->getTiles() as ['tile' => $raw, 'stationId' => $stationId]) {
            $tile = StatisticsRules::tile($raw);
            if ($tile === null || $stationId !== null || ($tile['privilege'] !== null && !self::allowed($context, $tile['privilege']))) {
                continue;
            }
            $key = WidgetRules::tileKey($tile);
            if (!isset($definitions[$key])) {
                // Plugin ohne addWidget (1.25): aus der Kachel ein Widget machen
                $definition = WidgetRules::fromTile($tile);
                if ($definition === null || !$this->visible($definition, $scope, $allowedAreas, $context)) {
                    continue;
                }
                $definitions[$key] = $definition;
            }
            $tiles[$key] ??= $tile;
        }

        return ['definitions' => $definitions, 'tiles' => $tiles];
    }

    /** @param array<string, mixed> $definition */
    private function visible(array $definition, array $scope, array $allowedAreas, Context $context): bool
    {
        if ($definition['privilege'] !== null && !self::allowed($context, $definition['privilege'])) {
            return false;
        }
        if (!isset($allowedAreas[$definition['area']])) {
            return false;
        }
        if ($definition['kind'] === 'station' && $scope['stations'] === []) {
            return false;
        }

        return $definition['kind'] !== 'weather' || $this->weather->enabled();
    }

    /**
     * @param array{key: string, size: string, settings: array<string, mixed>} $item
     * @param array<string, mixed> $definition
     * @param array<string, mixed>|null $tile
     *
     * @return array<string, mixed>
     */
    private function item(int $index, array $item, array $definition, ?array $tile, array $scope, Context $context, bool $german): array
    {
        $result = [
            'id' => $item['key'] . ($definition['kind'] === 'station' ? '#' . $item['settings']['stationId'] : ''),
            'key' => $item['key'],
            'plugin' => $definition['plugin'],
            'area' => $definition['area'],
            'label' => $definition['label'],
            'description' => $definition['description'],
            'kind' => $definition['kind'],
            'size' => $item['size'],
            'sizes' => $definition['sizes'],
            'required' => $definition['required'],
            'movable' => $definition['movable'] ?? false,
            'settings' => self::settingsJson($item['settings']),
            'settingsSchema' => self::schemaWithStations($definition['settings'], $scope),
            'position' => $index,
            'to' => null,
            'data' => null,
        ];
        $stationType = $definition['plugin'] === 'ordo' ? OrdoWidgetCatalog::stationType($item['key']) : null;
        $target = $stationType !== null ? $this->stationTarget($stationType, $scope) : null;
        $result['to'] = $target ?? ($tile['to'] ?? null) ?? $definition['to'];

        try {
            $result = match ($definition['kind']) {
                'station' => $this->station($result, $item['settings']['stationId'] ?? null, $scope),
                'countdown' => ['data' => $this->countdown($german)] + $result,
                'holidays' => ['data' => $this->holidays($german, $context)] + $result,
                'weather' => ['data' => $this->weather->current($german)] + $result,
                default => $item['key'] === WidgetRules::NOW ? $this->now($result, $scope, $context, $german) : ['data' => $tile] + $result,
            };
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Widget nicht lesbar', ['key' => $item['key'], 'exception' => $e->getMessage()]);
        }

        return $result;
    }

    /** Auswahl „Station“ mit den Stationen des Benutzers (ohne „alle“: ein Stations-Widget braucht genau eine). */
    private static function schemaWithStations(array $schema, array $scope): array
    {
        return array_map(static fn (array $field): array => $field['type'] === 'station'
            ? ['options' => array_values(array_map(static fn (array $s): array => ['value' => $s['id'], 'label' => (string) $s['name']], $scope['stations']))] + $field
            : $field, $schema);
    }

    /** Erste Station des Typs beim Benutzer (Arbeitsplatz der Seite zuerst) als Admin-Route; null ohne passende Station. */
    private function stationTarget(string $typeKey, array $scope): ?array
    {
        $candidates = array_filter($scope['stations'], static fn (array $s): bool => $s['typeKey'] === $typeKey);
        if ($candidates === []) {
            return null;
        }
        uasort($candidates, static fn (array $a, array $b): int => (int) ($b['workspaceId'] === $scope['workspaceId']) <=> (int) ($a['workspaceId'] === $scope['workspaceId']));
        $station = reset($candidates);
        if (\in_array($typeKey, self::ROUTED_TYPES, true)) {
            return null;
        }

        return ['name' => 'ld.ordo.station.queue', 'params' => ['stationId' => $station['id']], 'query' => ['ws' => $station['workspaceId']]];
    }

    /** Zähler einer Station; Stationen anderer Plugins zählt die Administration über deren Typ (`data` = null, `stationId` gesetzt). */
    private function station(array $result, ?string $stationId, array $scope): array
    {
        $station = $stationId !== null ? ($scope['stations'][$stationId] ?? null) : null;
        if ($station === null) {
            return $result;
        }
        $result['label'] = (string) $station['name'];
        $result['stationId'] = $station['id'];
        $result['workspaceId'] = $station['workspaceId'];
        $result['icon'] = $station['icon'] ?? null;
        if ($station['plugin'] !== 'ordo') {
            return $result;
        }
        $count = $this->queue->counts([$station['id']])[$station['id']] ?? null;
        if (\in_array($station['typeKey'], self::ROUTED_TYPES, true)) {
            $result['to'] = null;
        } else {
            $result['to'] = ['name' => 'ld.ordo.station.queue', 'params' => ['stationId' => $station['id']], 'query' => ['ws' => $station['workspaceId']]];
        }
        if (\is_array($count)) {
            $result['data'] = ['key' => 'station', 'plugin' => 'ordo', 'label' => $result['label'], 'value' => (int) $count['count'], 'format' => 'number',
                'state' => (int) ($count['warn'] ?? 0) > 0 ? 'warn' : ((int) $count['count'] > 0 ? 'ok' : 'muted'), 'rows' => [], 'series' => []];
        }

        return $result;
    }

    /**
     * „Jetzt zu tun“: Arbeit an den Stationen zum Bearbeiten dieser Startseite (Ordo zählt hier; Stationen anderer Plugins in
     * `data.foreignStations`, die Administration zählt sie über deren Typ) und mir zugewiesene offene Aufgaben.
     */
    private function now(array $result, array $scope, Context $context, bool $german): array
    {
        $t = static fn (string $de, string $en): string => $german ? $de : $en;
        // Volltest 2 A-7: Auf der Startseite eines Arbeitsplatzes zählt dessen Arbeit, auch wenn ich ihn nur ansehe (sonst „Alles erledigt“)
        $work = $scope['workspaceId'] !== null ? $scope['pageStations'] : $scope['editStations'];
        $ordo = array_filter($work, static fn (array $s): bool => $s['plugin'] === 'ordo' && $s['typeKey'] !== 'ordo.statistics');
        $counts = $ordo !== [] ? $this->queue->counts(array_keys($ordo)) : [];
        $rows = [];
        $total = 0;
        $warn = false;
        foreach ($ordo as $id => $station) {
            $count = $counts[$id] ?? null;
            if (!\is_array($count) || (int) $count['count'] <= 0) {
                continue;
            }
            $total += (int) $count['count'];
            $warn = $warn || (int) ($count['warn'] ?? 0) > 0;
            $rows[] = ['label' => (string) $station['name'], 'value' => (int) $count['count'], 'warn' => (int) ($count['warn'] ?? 0),
                'stationId' => $id,
                'to' => \in_array($station['typeKey'], self::ROUTED_TYPES, true) ? null
                    : ['name' => 'ld.ordo.station.queue', 'params' => ['stationId' => $id], 'query' => ['ws' => $station['workspaceId']]]];
        }
        // Zählvertrag 1.44 (5.27.3): fremde Stationen, die über `ordo.station_counts.collect` antworten, zählen hier mit (dieselben Zahlen
        // wie in der Leiste); nur die übrigen zählt die Administration weiter über den Browser-Typ (`foreignStations`).
        $foreignWork = array_filter($work, static fn (array $s): bool => $s['plugin'] !== 'ordo');
        $answered = [];
        if ($foreignWork !== [] && $this->stationCounts !== null) {
            foreach ($this->stationCounts->collect(array_keys($foreignWork), $context) as $id => $count) {
                if ($count['source'] !== StationCountService::SOURCE_SERVER || !isset($foreignWork[$id])) {
                    continue;
                }
                $answered[$id] = true;
                if ((int) $count['todo'] <= 0) {
                    continue;
                }
                $total += (int) $count['todo'];
                $warn = $warn || $count['warn'] > 0;
                $rows[] = ['label' => (string) $foreignWork[$id]['name'], 'value' => (int) $count['todo'], 'warn' => $count['warn'], 'stationId' => $id, 'to' => null];
            }
        }
        $userId = $scope['pageMode'] === WorkspaceRoleDefinition::MODE_EDIT ? self::userId($context) : null;
        if ($userId !== null) {
            $assigned = (int) $this->connection->fetchOne(
                'SELECT COUNT(*) FROM `ld_ordo_task` WHERE `status` = :open AND `assigned_user_id` = :user AND (`snoozed_until` IS NULL OR `snoozed_until` <= UTC_TIMESTAMP(3))',
                ['open' => TaskRules::STATUS_OPEN, 'user' => Uuid::fromHexToBytes($userId)]
            );
            if ($assigned > 0) {
                $total += $assigned;
                $rows[] = ['label' => $t('Mir zugewiesen', 'Assigned to me'), 'value' => $assigned, 'warn' => 0, 'stationId' => null,
                    'to' => $this->stationTarget('ordo.tasks', $scope)];
            }
        }
        usort($rows, static fn (array $a, array $b): int => [$b['warn'] > 0, $b['value']] <=> [$a['warn'] > 0, $a['value']]);
        $foreign = array_values(array_map(static fn (array $s): array => ['id' => $s['id'], 'typeKey' => $s['typeKey'], 'plugin' => $s['plugin'],
            'name' => $s['name'], 'workspaceId' => $s['workspaceId']],
            array_filter($foreignWork, static fn (array $s): bool => !isset($answered[$s['id']]))));

        $result['data'] = ['key' => 'now', 'plugin' => 'ordo', 'label' => $result['label'], 'value' => $total, 'format' => 'number',
            'state' => $warn ? 'warn' : ($total > 0 ? 'ok' : 'muted'),
            'hint' => $total === 0 && $foreign === [] ? $t('Alles erledigt – gut gemacht.', 'All done – well done.') : null,
            'rows' => \array_slice($rows, 0, 8), 'series' => [], 'foreignStations' => $foreign];

        return $result;
    }

    /** @return array<string, mixed> */
    private function countdown(bool $german): array
    {
        $zone = new \DateTimeZone('Europe/Berlin');
        $end = (string) ($this->config->get('LdOrdo.config.workdayEnd') ?: '17:00');
        $data = WidgetRules::countdown(new \DateTimeImmutable('now', $zone), $end, fn (string $day): bool => $this->calendar->isDay($day, 'work'));

        return $data + ['endTime' => $end, 'label' => $german ? 'Feierabend' : 'Closing time', 'weekendLabel' => $german ? 'Wochenende' : 'Weekend'];
    }

    /** Die nächsten freien Tage (Feiertage, Betriebsurlaub, eigene Einträge) der nächsten 120 Tage, Zeiträume zusammengefasst. */
    private function holidays(bool $german, Context $context): array
    {
        $today = new \DateTimeImmutable('now', new \DateTimeZone('Europe/Berlin'));
        $days = $this->calendar->days($today, $today->modify('+120 days'), null, $german ? 'de-DE' : 'en-GB');
        $rows = [];
        foreach ($days as $day) {
            if ($day['label'] === null || ($day['holiday'] === null && !$day['off']['work'] && !$day['off']['production'] && !$day['off']['shipping'])) {
                continue;
            }
            $last = $rows === [] ? null : $rows[\count($rows) - 1];
            if ($last !== null && $last['label'] === $day['label'] && (new \DateTimeImmutable($last['to']))->modify('+1 day')->format('Y-m-d') === $day['date']) {
                $rows[\count($rows) - 1]['to'] = $day['date'];
                continue;
            }
            $rows[] = ['label' => $day['label'], 'from' => $day['date'], 'to' => $day['date'], 'holiday' => $day['holiday'] !== null,
                'closed' => $day['off']['work']];
        }
        $rows = \array_slice($rows, 0, 5);
        $format = static fn (string $date): string => (new \DateTimeImmutable($date))->format('d.m.');

        return ['key' => 'holidays', 'plugin' => 'ordo', 'label' => $german ? 'Freie Tage' : 'Days off', 'value' => \count($rows), 'format' => 'number',
            'state' => 'ok', 'series' => [], 'region' => $this->calendar->region(),
            'rows' => array_map(static fn (array $r): array => $r + ['value' => $r['from'] === $r['to'] ? $format($r['from']) : $format($r['from']) . '–' . $format($r['to'])], $rows),
            'hint' => $rows === [] ? ($german ? 'Keine freien Tage in den nächsten vier Monaten.' : 'No days off in the next four months.') : null];
    }

    /**
     * Eigenes Layout aus `user_config` (null = keins).
     *
     * @return array{widgets: list<mixed>, arrangement: string}|null
     */
    private function userLayout(array $scope, Context $context): ?array
    {
        $userId = self::userId($context);
        if ($userId === null) {
            return null;
        }
        $value = $this->connection->fetchOne('SELECT `value` FROM `user_config` WHERE `user_id` = :user AND `key` = :key',
            ['user' => Uuid::fromHexToBytes($userId), 'key' => self::CONFIG_PREFIX . ($scope['workspaceId'] ?? self::OVERALL)]);

        return self::widgetsOf($value);
    }

    /** @return array{widgets: list<mixed>, arrangement: string}|null */
    private function template(array $scope): ?array
    {
        if ($scope['workspaceId'] === null) {
            return self::widgetsOf($this->config->get(self::OVERALL_TEMPLATE));
        }
        $value = $this->connection->fetchOne('SELECT `home_widgets` FROM `ld_ordo_workspace` WHERE `id` = :id', ['id' => Uuid::fromHexToBytes($scope['workspaceId'])]);

        return self::widgetsOf($value);
    }

    /** Gespeicherter Wert `{version, widgets, arrangement?}` → Widgets und Anordnung (fehlt sie: `grouped`). */
    private static function widgetsOf(mixed $value): ?array
    {
        if (\is_string($value)) {
            $value = json_decode($value, true);
        }

        return \is_array($value) && \is_array($value['widgets'] ?? null)
            ? ['widgets' => array_values($value['widgets']), 'arrangement' => WidgetRules::arrangement($value['arrangement'] ?? null)] : null;
    }

    private function german(Context $context): bool
    {
        $locale = $this->statistics->userLocale($context);

        return $locale === null || str_starts_with(strtolower($locale), 'de');
    }

    private static function userId(Context $context): ?string
    {
        $source = $context->getSource();

        return $source instanceof AdminApiSource ? $source->getUserId() : null;
    }

    private static function allowed(Context $context, string $privilege): bool
    {
        $source = $context->getSource();

        return $source instanceof AdminApiSource && ($source->isAdmin() || $source->isAllowed($privilege));
    }
}
