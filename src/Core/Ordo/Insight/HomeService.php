<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Insight;

use Lohndruckerei\Ordo\Core\Ordo\Station\StationService;
use Lohndruckerei\Ordo\Core\Ordo\Station\WorkspaceRoleDefinition;
use Lohndruckerei\Ordo\Service\OrdoAcl;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * Startseiten mit echten Zahlen (Vertrag 1.25, 5.16.4): eine Anfrage je Startseite, Kacheln aller Plugins über
 * `ordo.home_tiles.collect`. Ein fehlerhaftes Plugin nimmt den anderen ihre Kacheln nicht weg.
 */
class HomeService
{
    public function __construct(
        private readonly StationService $stations,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly StatisticsService $statistics,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** @return array<string, mixed> */
    public function home(?string $workspaceId, Context $context): array
    {
        $mine = $this->stations->mine($context);
        $workspaces = $mine['workspaces'];
        if ($workspaceId !== null && $workspaceId !== '') {
            $workspaceId = strtolower($workspaceId);
            $workspaces = array_values(array_filter($workspaces, static fn (array $w): bool => $w['id'] === $workspaceId));
            if ($workspaces === []) {
                throw new \OutOfBoundsException();
            }
        } else {
            $workspaceId = null;
            $edit = array_values(array_filter($workspaces, static fn (array $w): bool => $w['mode'] === WorkspaceRoleDefinition::MODE_EDIT));
            $workspaces = $edit !== [] ? $edit : $workspaces;
        }

        $stations = [];
        foreach ($workspaces as $workspace) {
            foreach ($workspace['stations'] as $station) {
                $stations[$station['id']] ??= $station + ['workspaceId' => $workspace['id'], 'mode' => $workspace['mode']];
            }
        }
        $source = $context->getSource();
        $chef = $source instanceof AdminApiSource && ($source->isAdmin() || $context->isAllowed(OrdoAcl::CHEF));
        $groups = StatisticsRules::roleGroups(array_values($stations), $chef);
        // Welle 1 O11 (bis zu den Widgets, §11.11): Die Gesamt-Startseite der Chefin zeigt nur die Chef-Kacheln; die Bereichskacheln stehen
        // auf den Startseiten der einzelnen Arbeitsplätze. Sonst kamen über 30 Kacheln zusammen.
        if ($chef && $workspaceId === null && \in_array('chef', $groups, true)) {
            $groups = ['chef'];
        }
        $zone = $this->statistics->zone($context);

        $event = new HomeTilesCollectEvent($workspaceId === null ? 'overall' : 'workspace', $workspaceId, array_values($stations), $groups,
            $source instanceof AdminApiSource ? $source->getUserId() : null, $context, $zone);
        $this->collect($event);

        $sections = [HomeTilesCollectEvent::SECTION_ATTENTION => [], HomeTilesCollectEvent::SECTION_METRICS => []];
        $stationTiles = [];
        $seen = [];
        foreach ($event->getTiles() as ['tile' => $raw, 'stationId' => $stationId, 'section' => $section]) {
            $tile = StatisticsRules::tile($raw);
            if ($tile === null) {
                continue;
            }
            if ($tile['privilege'] !== null && !self::allowed($context, $tile['privilege'])) {
                continue;
            }
            if ($stationId !== null) {
                // nur Kacheln zu eigenen Stationen des Plugins (Ordo darf auch an Stationen „Liste“ seines Arbeitsplatzes)
                if (!isset($stations[$stationId]) || ($stations[$stationId]['plugin'] !== $tile['plugin'])) {
                    continue;
                }
                $stationTiles[$stationId][] = $tile;
                continue;
            }
            // jede Kennzahl nur einmal (Gesamt-Startseite)
            if (isset($seen[$tile['plugin'] . '/' . $tile['key']])) {
                continue;
            }
            $seen[$tile['plugin'] . '/' . $tile['key']] = true;
            $sections[$section][] = $tile;
        }
        $sort = static fn (array $a, array $b): int => [$a['order'], $a['label']] <=> [$b['order'], $b['label']];
        foreach ($sections as &$tiles) {
            usort($tiles, $sort);
        }
        unset($tiles);
        foreach ($stationTiles as &$tiles) {
            usort($tiles, $sort);
        }
        unset($tiles);

        $de = str_starts_with(strtolower((string) $this->localeOf($context)), 'de');

        return [
            'workspaceId' => $workspaceId,
            'scope' => $event->getScope(),
            'roleGroups' => $groups,
            'generatedAt' => (new \DateTimeImmutable())->format(\DATE_ATOM),
            'sections' => array_values(array_filter([
                ['key' => HomeTilesCollectEvent::SECTION_ATTENTION, 'label' => $de ? 'Braucht Aufmerksamkeit' : 'Needs attention',
                    'tiles' => $sections[HomeTilesCollectEvent::SECTION_ATTENTION]],
                ['key' => HomeTilesCollectEvent::SECTION_METRICS, 'label' => $de ? 'Kennzahlen' : 'Key figures',
                    'tiles' => $sections[HomeTilesCollectEvent::SECTION_METRICS]],
            ], static fn (array $s): bool => $s['tiles'] !== [])),
            'stationTiles' => (object) $stationTiles,
        ];
    }

    private function collect(HomeTilesCollectEvent $event): void
    {
        if (!method_exists($this->dispatcher, 'getListeners')) {
            $this->dispatcher->dispatch($event, HomeTilesCollectEvent::NAME);

            return;
        }
        foreach ($this->dispatcher->getListeners(HomeTilesCollectEvent::NAME) as $listener) {
            try {
                $listener($event, HomeTilesCollectEvent::NAME, $this->dispatcher);
            } catch (\Throwable $e) {
                $this->logger->error('Ordo: Kacheln eines Plugins nicht lesbar', ['exception' => $e->getMessage()]);
            }
        }
    }

    private static function allowed(Context $context, string $privilege): bool
    {
        $source = $context->getSource();

        return $source instanceof AdminApiSource && ($source->isAdmin() || $source->isAllowed($privilege));
    }

    private function localeOf(Context $context): ?string
    {
        return $this->statistics->userLocale($context);
    }
}
