<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Move;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Core\Ordo\Path\PathRules;
use Lohndruckerei\Ordo\Core\Ordo\Path\PathService;
use Lohndruckerei\Ordo\Core\Ordo\Path\StationCountService;
use Lohndruckerei\Ordo\Core\Ordo\Path\StationQueueService;
use Lohndruckerei\Ordo\Core\Ordo\Station\OrdoStationTypesSubscriber;
use Lohndruckerei\Ordo\Core\Ordo\Station\StationService;
use Lohndruckerei\Ordo\Core\Ordo\Station\StationTypeRegistry;
use Lohndruckerei\Ordo\Event\StationRelocateEvent;
use Lohndruckerei\Ordo\Service\OrderFileService;
use Lohndruckerei\Ordo\Service\PositionNumber;
use Lohndruckerei\Ordo\Service\PositionState;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * Station abschalten, auf der noch Arbeit liegt (Vertrag 1.52, admin-api.md 5.34.11): `GET /station/{id}/relocate-preview` und
 * `POST /station/{id}/relocate` (Recht `ld_ordo.setup`, prüft der Controller). Typ mit Relocator → nur `ordo.station.relocate`; ohne →
 * Verschiebung je Position (MoveService::relocateOne, Sicherungen gelten). Abschalten nur, wenn danach nichts mehr liegt; nie verwaist.
 */
class StationRelocateService
{
    /** Höchstens so viele Aufträge durchsucht Ordo, um die Positionen an einer fremden Station ohne Relocator zu finden. */
    public const MAX_ORDERS = 300;
    public const MAX_ITEMS = 100;

    /** Kandidaten je Abschnitt der Station (Status, in denen eine Position dort liegen kann). */
    private const SECTION_STATES = [
        'artwork' => PositionState::BEFORE_RELEASE,
        'sourcing' => [PositionState::RELEASED, PositionState::SUPPLIER_ORDERED],
        'production' => [PositionState::RELEASED, PositionState::SUPPLIER_ORDERED, PositionState::IN_PRODUCTION, PositionState::ON_HOLD],
        'shipping' => [PositionState::IN_PRODUCTION, PositionState::READY_TO_SHIP, PositionState::ON_HOLD],
    ];

    public function __construct(
        private readonly Connection $connection,
        private readonly StationService $stations,
        private readonly StationTypeRegistry $types,
        private readonly StationQueueService $queue,
        private readonly StationCountService $counts,
        private readonly PathService $paths,
        private readonly MoveService $moves,
        private readonly MoveStateService $state,
        private readonly MoveExecution $execution,
        private readonly OrderFileService $orderFileService,
        private readonly PositionNumber $positionNumber,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly LoggerInterface $logger,
        // ab 1.53.2: Listen gehen nach dem Verlegen nur aus, wenn nichts verwaist (5.34.11)
        private readonly ?ListOrphanService $orphans = null,
    ) {
    }

    /**
     * `GET /station/{id}/relocate-preview` → `{count, items[] {positionId, positionNumber, label}, suggestion, targets[]}`.
     *
     * @return array<string, mixed>
     */
    public function preview(string $stationId, Context $context): array
    {
        $station = $this->stations->stationById(strtolower($stationId)) ?? throw new \OutOfBoundsException();
        [$items, $alternatives] = $this->items($station);
        $candidates = $this->candidates();

        return [
            'count' => $this->remaining($station, $context) ?? \count($items),
            'items' => \array_slice($items, 0, self::MAX_ITEMS),
            'suggestion' => RelocateRules::suggest(['id' => $station['id'], 'typeKey' => (string) $station['typeKey']],
                array_values(array_filter($candidates, RelocateRules::accepts(...))), $alternatives,
                $this->workspaceStationIds($station['id'])),
            'targets' => RelocateRules::targets(['id' => $station['id'], 'typeKey' => (string) $station['typeKey']], $candidates),
            'relocator' => $this->types->collect()->hasRelocator((string) $station['typeKey']),
        ];
    }

    /**
     * `POST /station/{id}/relocate` `{toStationId, reasonId?, text?, deactivate}` → `{moved, failed[] {positionId, error}, deactivated}`.
     *
     * @param array<string, mixed> $input
     *
     * @return array{moved: int, failed: list<array<string, mixed>>, deactivated: bool}
     */
    public function relocate(string $stationId, array $input, Context $context): array
    {
        $station = $this->stations->stationById(strtolower($stationId)) ?? throw new \OutOfBoundsException();
        $toStationId = \is_string($input['toStationId'] ?? null) && Uuid::isValid($input['toStationId']) ? strtolower($input['toStationId'])
            : throw new \DomainException('Bitte eine Station wählen, an die die Arbeit verschoben wird.');
        if ($toStationId === $station['id']) {
            throw new \DomainException('Bitte eine andere Station wählen.');
        }
        $target = $this->stations->stationById($toStationId);
        if ($target === null || !$target['active']) {
            throw new \DomainException('Die Zielstation gibt es nicht mehr. Bitte die Seite neu laden.');
        }
        // Nur Ziele, die auch die Vorschau zeigt (annehmend, aktiv, sichtbar, mit Arbeitsplatz)
        $accepting = array_filter($this->candidates(), static fn (array $candidate): bool => $candidate['id'] === $toStationId && RelocateRules::accepts($candidate));
        if ($accepting === []) {
            throw new \DomainException('Diese Station nimmt nichts an. Bitte eine andere Station wählen.');
        }
        $reasonId = \is_string($input['reasonId'] ?? null) && $input['reasonId'] !== '' ? $input['reasonId'] : null;
        $reason = $this->moves->relocateReason($reasonId, $context);
        $text = PathService::text($input['text'] ?? null, MoveService::MAX_TEXT);
        $typeKey = (string) $station['typeKey'];
        $moved = 0;
        $failed = [];
        $sameOrdoList = self::isOrdoList($typeKey) && $typeKey === (string) $target['typeKey'];

        if ($this->types->collect()->hasRelocator($typeKey)) {
            // Der Eigentümer verlegt selbst (z. B. Opus wie „gesammelt verlegen“); Ordo verschiebt nicht zusätzlich je Position
            $actor = $this->orderFileService->actor($context);
            $event = new StationRelocateEvent($this->describe($station), $this->describe($target),
                implode(' – ', array_filter([$reason !== null ? MoveRules::label($reason['label'], 'de-DE') : null, $text])) ?: MoveDefaults::REASON_STATION_OFF,
                ['userId' => $actor['id'], 'userName' => $actor['name']], $context);
            $this->execution->run(null, fn () => $this->dispatcher->dispatch($event, StationRelocateEvent::NAME));
            if (!$event->isHandled()) {
                $failed[] = ['positionId' => null, 'error' => 'Das zuständige Plugin hat die Arbeit nicht verschoben. Bitte später erneut versuchen.'];
            } else {
                $moved = $event->getMoved();
                $failed = $event->getFailed();
                if ($failed === []) {
                    $this->state->closeForStation($station['id']);
                }
            }
        } elseif (!$sameOrdoList) {
            // Ordo-Listen desselben Typs zeigen dieselben Positionen (nach Status): dort muss nichts verschoben werden
            [$items] = $this->items($station);
            $batchId = Uuid::randomHex();
            foreach ($items as $item) {
                try {
                    $this->moves->relocateOne($item['positionId'], ['id' => $station['id'], 'name' => $station['name']], $toStationId, $reason, $text, $batchId, $context);
                    ++$moved;
                } catch (\Throwable $e) {
                    $failed[] = ['positionId' => $item['positionId'], 'error' => $e instanceof \DomainException ? $e->getMessage() : 'Nicht verschoben.'];
                    if (!$e instanceof \DomainException) {
                        $this->logger->error('Ordo: Position beim Abschalten der Station nicht verlegt', ['positionId' => $item['positionId'], 'exception' => $e->getMessage()]);
                    }
                }
            }
        } else {
            $moved = $this->remaining($station, $context) ?? 0;
        }

        $deactivated = false;
        if (!empty($input['deactivate']) && $failed === []) {
            // Listen gehen ohne Leer-Prüfung aus (ab 1.53.2, 5.12.3); für sie gilt nur, dass nichts verwaist
            $remaining = $sameOrdoList || !StationService::deactivateNeedsEmpty($typeKey) ? 0 : $this->remaining($station, $context);
            if (RelocateRules::mayDeactivate(true, $failed, $remaining)) {
                // ab 1.53.2: eine Liste bleibt an, wenn sonst Positionen verwaisen
                $orphaned = $this->orphanError($station);
                if ($orphaned === null) {
                    $this->stations->deactivateRelocated($station['id'], $context);
                    $deactivated = true;
                } else {
                    $failed[] = ['positionId' => null, 'error' => $orphaned];
                }
            } else {
                $failed[] = ['positionId' => null, 'error' => $remaining === null
                    ? 'Der Zähler der Station fehlt; sie bleibt aktiv. Bitte die Seite neu laden und erneut versuchen.'
                    : \sprintf('In der Station liegen noch %d Vorgänge; sie bleibt aktiv.', $remaining)];
            }
        }

        return ['moved' => $moved, 'failed' => $failed, 'deactivated' => $deactivated];
    }

    /**
     * Ab 1.53.2: Text, wenn eine Liste nach dem Verlegen nicht ausgehen darf, weil sonst Positionen verwaisen; null, wenn sie darf
     * (oder die Station keine Liste ist).
     *
     * @param array<string, mixed> $station
     */
    private function orphanError(array $station): ?string
    {
        if ($this->orphans === null) {
            return null;
        }
        try {
            $this->orphans->assertNoOrphans($station);
        } catch (\DomainException $e) {
            return $e->getMessage();
        }

        return null;
    }

    /**
     * Was jetzt noch an der Station liegt: Ordo-Typen zählt Ordo selbst (wie beim Abschalten), fremde Typen fragt Ordo den Eigentümer.
     * Null, wenn unbekannt.
     *
     * @param array<string, mixed> $station
     */
    private function remaining(array $station, Context $context): ?int
    {
        if (($station['plugin'] ?? null) === 'ordo') {
            $listed = $this->queue->positions($station['id'], 1, 1, null);
            if ($listed !== null) {
                return (int) $listed['total'];
            }
        }
        try {
            $numbers = $this->counts->countStations([$station['id'] => $station], $context)[$station['id']] ?? null;
        } catch (\Throwable $e) {
            $this->logger->warning('Ordo: Zähler der Station beim Verlegen nicht lesbar', ['stationId' => $station['id'], 'exception' => $e->getMessage()]);

            return null;
        }
        if ($numbers === null || ($numbers['count'] ?? null) === null) {
            return null;
        }

        return (int) $numbers['count'];
    }

    /**
     * Positionen an der Station: Ordo-Typen aus der eigenen Liste, fremde Typen über den Weg (aktueller Schritt trägt die Station; dabei
     * auch die `alternatives` für den Vorschlag).
     *
     * @param array<string, mixed> $station
     *
     * @return array{0: list<array{positionId: string, positionNumber: ?string, label: ?string}>, 1: list<string>}
     */
    private function items(array $station): array
    {
        if (($station['plugin'] ?? null) === 'ordo') {
            $listed = $this->queue->positions($station['id'], 1, self::MAX_ITEMS, null);
            if ($listed !== null) {
                return [array_map(static fn (array $row): array => ['positionId' => $row['positionId'], 'positionNumber' => $row['positionNumber'], 'label' => $row['label']],
                    $listed['positions']), []];
            }
        }
        $section = $this->types->type((string) $station['typeKey'])['section'] ?? null;
        $states = self::SECTION_STATES[$section] ?? array_values(array_diff(array_keys(PositionState::STATES), PositionState::FINISHED));
        $orders = array_map('strval', $this->connection->fetchFirstColumn(
            'SELECT DISTINCT LOWER(HEX(p.`ordo_order_id`)) FROM `ld_ordo_position` p JOIN `state_machine_state` s ON s.`id` = p.`state_id`
             WHERE s.`technical_name` IN (:states) ORDER BY LOWER(HEX(p.`ordo_order_id`)) LIMIT ' . self::MAX_ORDERS,
            ['states' => $states],
            ['states' => ArrayParameterType::STRING],
        ));
        $system = Context::createDefaultContext();
        $found = [];
        $alternatives = [];
        foreach ($orders as $ordoOrderId) {
            try {
                $loaded = $this->paths->load($ordoOrderId, $system);
            } catch (\Throwable $e) {
                $this->logger->warning('Ordo: Weg beim Verlegen nicht lesbar', ['ordoOrderId' => $ordoOrderId, 'exception' => $e->getMessage()]);
                continue;
            }
            foreach ($loaded['positions'] ?? [] as $positionId => $entry) {
                $current = PathRules::currentStep($entry['path']);
                if ($current !== null && \in_array($station['id'], $current['stationIds'] ?? [], true)) {
                    $found[] = (string) $positionId;
                    array_push($alternatives, ...array_map('strval', (array) ($current['alternatives'] ?? [])));
                }
            }
        }
        if ($found === []) {
            return [[], []];
        }
        $labels = $this->connection->fetchAllKeyValue(
            'SELECT LOWER(HEX(p.`id`)), li.`label` FROM `ld_ordo_position` p LEFT JOIN `order_line_item` li ON li.`id` = p.`order_line_item_id`
                AND li.`version_id` = p.`order_line_item_version_id` WHERE p.`id` IN (:ids)',
            ['ids' => Uuid::fromHexToBytesList($found)],
            ['ids' => ArrayParameterType::BINARY],
        );
        $numbers = $this->positionNumber->forPositions($found);

        return [array_map(static fn (string $id): array => ['positionId' => $id, 'positionNumber' => $numbers[$id]['positionNumber'] ?? null,
            'label' => isset($labels[$id]) ? (string) $labels[$id] : null], $found), array_values(array_unique($alternatives))];
    }

    /** @return list<array<string, mixed>> aktive, sichtbare Stationen mit Typ-Angaben (`acceptsMove`, `section`) und Arbeitsplätzen */
    private function candidates(): array
    {
        $names = [];
        foreach ($this->stations->activeWorkspaces() as $workspace) {
            foreach ($workspace['stationIds'] as $id) {
                $names[$id][] = $workspace['name'];
            }
        }
        $result = [];
        foreach ($this->stations->stations() as $station) {
            if (!empty($station['hidden'])) {
                continue;
            }
            $type = $this->types->type((string) $station['typeKey']);
            $result[] = [
                'id' => $station['id'], 'name' => (string) $station['name'], 'typeKey' => (string) $station['typeKey'],
                'acceptsMove' => (bool) ($type['acceptsMove'] ?? false) && ($station['kind'] ?? 'flow') !== 'overview',
                'section' => $type['section'] ?? null,
                'workspaceNames' => $names[$station['id']] ?? [],
            ];
        }

        return $result;
    }

    /** @return list<string> Stationen der Arbeitsplätze, in denen die Station liegt (in deren Reihenfolge) */
    private function workspaceStationIds(string $stationId): array
    {
        $ids = [];
        foreach ($this->stations->activeWorkspaces() as $workspace) {
            if (\in_array($stationId, $workspace['stationIds'], true)) {
                array_push($ids, ...$workspace['stationIds']);
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param array<string, mixed> $station
     *
     * @return array{id: string, typeKey: string, plugin: ?string, name: string, config: array<string, mixed>, section: ?string}
     */
    private function describe(array $station): array
    {
        return [
            'id' => $station['id'], 'typeKey' => (string) $station['typeKey'], 'plugin' => $station['plugin'] ?? null, 'name' => (string) $station['name'],
            'config' => StationService::withoutCostRate($station, false)['config'] ?? [],
            'section' => $this->types->type((string) $station['typeKey'])['section'] ?? null,
        ];
    }

    private static function isOrdoList(string $typeKey): bool
    {
        return str_starts_with($typeKey, StationTypeRegistry::LIST_PREFIX . OrdoStationTypesSubscriber::ORDO_ROUTE . '/');
    }
}
