<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Move;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Core\Ordo\Path\PathRules;
use Lohndruckerei\Ordo\Core\Ordo\Path\PathService;
use Lohndruckerei\Ordo\Core\Ordo\Path\PositionPathExecuteEvent;
use Lohndruckerei\Ordo\Core\Ordo\Path\StationCountService;
use Lohndruckerei\Ordo\Core\Ordo\Station\StationService;
use Lohndruckerei\Ordo\Core\Ordo\Station\StationTypeRegistry;
use Lohndruckerei\Ordo\Core\Ordo\Station\WorkspaceRoleDefinition;
use Lohndruckerei\Ordo\Event\PositionMovedEvent;
use Lohndruckerei\Ordo\Service\OrderFileService;
use Lohndruckerei\Ordo\Service\OrdoAcl;
use Lohndruckerei\Ordo\Service\PaymentClearance;
use Lohndruckerei\Ordo\Service\PositionState;
use Lohndruckerei\Ordo\Service\TaskRules;
use Lohndruckerei\Ordo\Service\TaskService;
use Psr\Log\LoggerInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Api\Exception\MissingPrivilegeException;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\Cache\Adapter\TagAwareAdapterInterface;

/**
 * „Verschieben“ (Vertrag 1.52, admin-api.md 5.34): Ziele rechnen (MoveRules), ausführen (5.34.6), Rückgängig, „Zurück an Absender“,
 * Bestellungen als Aufgabe (5.34.7). Jede Position in eigener Transaktion; Fehler für den Benutzer als \DomainException (400),
 * nicht erlaubte Ziele als MissingPrivilegeException (403), unbekannte IDs als \OutOfBoundsException (404).
 *
 * Statuswechsel, die Ordo selbst wegen einer Verschiebung setzt (Halt, `artwork_check`, Status des Ziel-Abschnitts), laufen als
 * Automatik (Kontext ohne Benutzer): Wer verschiebt, braucht kein Bereichsrecht für den Status (5.34.8). Wer es war, steht im
 * Datensatz `ld_ordo_move` und im Protokoll `path_moved`.
 *
 * Etappe 2: Alles, was eine Verschiebung bzw. ein Rückgängig auslöst, läuft in MoveExecution (zählt nie als „begonnen“, beendet kein
 * Einfrieren, Statuswechsel ohne Flow). Vor den Fällen artwork/service/relocate in einen früheren Abschnitt friert Ordo den Kundenstand
 * ein (5.34.14, CustomerFreezeService). `started`/`closed` führt MoveStateService über Hörer nach (MoveSubscriber, MoveEventListener).
 * Verlegen beim Abschalten einer Station: relocateOne() für StationRelocateService (5.34.11).
 */
class MoveService
{
    public const MAX_POSITIONS = 100;
    public const MAX_TEXT = 1000;

    /** Merker in waiting(): Station gezählt, aber ohne Antwort (fehlt in der Antwort wie vorher) */
    private const NOT_COUNTED = -1;

    /**
     * 1.53.6: so lange (Sekunden) gelten die Zähler der Ziele je Benutzer. Die Zähler der anderen Plugins kosten je Fenster 0,3–0,9 s
     * und hängen nicht an der Position; nach einer eigenen Verschiebung, einem Rückgängig oder „Zurück an Absender“ zählt Ordo neu.
     */
    public const WAITING_TTL = 20;
    public const WAITING_TAG = 'ld-ordo-move-waiting';

    /** Abschnitt => Aufgabenbereich (TaskRules::TARGET_AREAS) für `level = order` */
    private const TASK_AREAS = ['service' => 'service', 'artwork' => 'artwork', 'production' => 'production', 'shipping' => 'shipping'];

    /** @var array<string, mixed>|null je Anfrage */
    private ?array $base = null;

    /**
     * Nur während reading() (Ziele rechnen, 1.53.6): geladene Akten je ordoOrderId, Akte je Position, Gründe. Sonst null = immer frisch.
     *
     * @var array{loads: array<string, ?array<string, mixed>>, orderOf: array<string, ?string>, reasons: ?list<array<string, mixed>>, history?: array<string, list<array<string, mixed>>>}|null
     */
    private ?array $reading = null;

    /** @var array<string, string> Sprach-ID => Locale */
    private array $locales = [];

    public function __construct(
        private readonly Connection $connection,
        private readonly PathService $paths,
        private readonly StationService $stations,
        private readonly StationTypeRegistry $types,
        private readonly OrderFileService $orderFileService,
        private readonly TaskService $tasks,
        private readonly PaymentClearance $clearance,
        private readonly MoveInfoService $info,
        private readonly StationCountService $counts,
        private readonly LoggerInterface $logger,
        // ab Etappe 2 (5.34.4/5.34.14)
        private readonly ?MoveExecution $execution = null,
        private readonly ?CustomerFreezeService $freeze = null,
        // ab 1.53.6: Zähler der Ziele (`waiting`) je Benutzer kurz zwischenspeichern (`cache.object`); nicht readonly, damit Messungen ihn setzen können
        private ?TagAwareAdapterInterface $cache = null,
        // ab 1.53.7: Opus `JobStatusProvider` (lose, nur `forLineItems` → `currentWork` {startedAt, byName}, Opus 0.32); ohne Opus null
        private readonly ?object $opusJobs = null,
    ) {
    }

    /**
     * `GET /position/{positionId}/move-targets` (5.34.8a).
     *
     * @return array<string, mixed>
     */
    public function targetsOf(string $positionId, ?string $workspaceId, Context $context): array
    {
        self::requireMove($context);
        $positionId = strtolower($positionId);

        return $this->reading(function () use ($positionId, $workspaceId, $context): array {
            [, $loaded] = $this->loaded($positionId, $context);
            $computed = $this->compute($positionId, $loaded, self::id($workspaceId), $context);

            return $this->answer($computed, $context) + ['moveIn' => $this->info->moveIn([$positionId], $context)[$positionId] ?? null];
        });
    }

    /**
     * `POST /move-targets`: mehrere Positionen bzw. Bestellungen zusammen.
     *
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed>
     */
    public function targetsOfMany(array $input, Context $context): array
    {
        self::requireMove($context);

        return $this->reading(fn (): array => $this->computeMany($input, $context));
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed>
     */
    private function computeMany(array $input, Context $context): array
    {
        $workspaceId = self::id($input['workspaceId'] ?? null);
        if (($input['level'] ?? null) === 'order') {
            $orders = $this->orderIds($input);
            $computed = $this->computeOrder($workspaceId, $context, self::id($input['fromStationId'] ?? null), $this->orderPathStations($orders, $context));
            $answer = $this->answer($computed, $context);
            foreach ($answer['groups'] as &$group) {
                foreach ($group['targets'] as &$target) {
                    // Bestellungen ohne Akte zählen als gesperrt (5.34.7)
                    $target['blockedFor'] = $target['enabled'] ? \count(array_filter($orders, 'is_null')) : \count($orders);
                    $target['enabled'] = $target['blockedFor'] === 0;
                }
            }
            unset($group, $target);

            return $answer;
        }
        $results = [];
        $sources = [];
        $modes = [];
        $positionIds = self::positionIds($input);
        $this->prefetchOrders($positionIds);
        foreach ($positionIds as $positionId) {
            try {
                [, $loaded] = $this->loaded($positionId, $context);
                $computed = $this->compute($positionId, $loaded, $workspaceId, $context);
            } catch (\OutOfBoundsException) {
                $computed = ['targets' => ['movable' => false, 'reason' => ['code' => 'not_found', 'text' => 'Position nicht gefunden.'], 'groups' => []], 'sources' => []];
            }
            $results[] = $computed['targets'];
            $modes[] = $computed['mode'] ?? MoveRules::MODE_NONE;
            array_push($sources, ...$computed['sources']);
        }
        $combined = MoveRules::combine($results);

        // 1.53.7: `fetch` nur, wenn alle Positionen geholt würden
        return $this->answer(['targets' => $combined, 'sources' => $sources, 'source' => null,
            'mode' => array_unique($modes) === [MoveRules::MODE_FETCH] ? MoveRules::MODE_FETCH : MoveRules::MODE_MOVE], $context);
    }

    /**
     * `POST /move` (5.34.8): je Position bzw. Bestellung eigene Transaktion, 200 auch bei Teilerfolg.
     *
     * @param array<string, mixed> $input
     *
     * @return array{batchId: string, results: list<array<string, mixed>>}
     */
    public function move(array $input, Context $context): array
    {
        self::requireMove($context);
        $toStationId = self::id($input['toStationId'] ?? null) ?? throw new \DomainException('Bitte ein Ziel wählen.');
        $station = $this->station($toStationId) ?? throw new \DomainException('Diese Station gibt es nicht mehr. Bitte die Seite neu laden.');
        $reasonId = self::id($input['reasonId'] ?? null);
        if (($input['reasonId'] ?? null) !== null && ($input['reasonId'] ?? '') !== '' && $reasonId === null) {
            throw new \DomainException('Diesen Grund gibt es nicht mehr. Bitte die Seite neu laden.');
        }
        $text = PathService::text($input['text'] ?? null, self::MAX_TEXT);
        $workspaceId = self::id($input['workspaceId'] ?? null);
        $batchId = Uuid::randomHex();
        if (($input['level'] ?? null) === 'order') {
            return ['batchId' => $batchId, 'results' => $this->moveOrders($this->orderIds($input), $station, $reasonId, $text, $workspaceId, $batchId, $context,
                self::id($input['fromStationId'] ?? null))];
        }

        // Vorab für alle: Ziel erlaubt (sonst 403), Warnungen bestätigt (sonst 400 LD_ORDO__MOVE_WARNING). Nur lesend, darum je Bestellung
        // eine Akte (1.53.6); ausgeführt wird danach mit frisch geladener Akte (perform()).
        $plans = [];
        $warnings = [];
        $positionIds = self::positionIds($input);
        $this->reading(function () use ($positionIds, $workspaceId, $toStationId, $context, &$plans, &$warnings): void {
            $this->prefetchOrders($positionIds);
            foreach ($positionIds as $positionId) {
                try {
                    [, $loaded] = $this->loaded($positionId, $context);
                    $computed = $this->compute($positionId, $loaded, $workspaceId, $context);
                } catch (\OutOfBoundsException) {
                    $plans[$positionId] = ['error' => 'Position nicht gefunden.'];
                    continue;
                }
                if (!$computed['targets']['movable']) {
                    $plans[$positionId] = ['error' => $computed['targets']['reason']['text']];
                    continue;
                }
                $target = MoveRules::find($computed['targets'], $toStationId);
                if ($target === null) {
                    self::rejectRerouted($computed['targets'], $toStationId);
                    throw new MissingPrivilegeException([OrdoAcl::MOVE]);
                }
                if (!$target['enabled']) {
                    $plans[$positionId] = ['error' => $target['blocked']['text'] ?? MoveRules::TEXTS['not_accepted']];
                    continue;
                }
                if (isset($target['warning'])) {
                    $warnings[] = $target['warning']['text'];
                }
                // 1.53.7 (5.34.15): Holen, während an der Quelle gearbeitet wird → vorher bestätigen
                if ($computed['mode'] === MoveRules::MODE_FETCH) {
                    $warning = $this->fetchWarning($positionId, $computed['source'], $context);
                    if ($warning !== null) {
                        $warnings[] = $warning;
                    }
                }
                $plans[$positionId] = ['target' => $target, 'sources' => $computed['sources'], 'source' => $computed['source'], 'mode' => $computed['mode']];
            }
        });
        if ($warnings !== [] && empty($input['confirmWarnings']) && empty($input['confirm'])) {
            throw new MoveWarningException('Bitte bestätigen: ' . implode(' ', array_unique($warnings)));
        }
        if (\count($positionIds) === 1 && isset($plans[$positionIds[0]]['error'])) {
            throw new \DomainException($plans[$positionIds[0]]['error']);
        }

        $results = [];
        foreach ($positionIds as $positionId) {
            $plan = $plans[$positionId];
            if (isset($plan['error'])) {
                $results[] = ['positionId' => $positionId, 'ok' => false, 'error' => $plan['error']];
                continue;
            }
            $reason = MoveRules::reasonFor($reasonId, $this->reasons(), array_column($plan['sources'], 'id'));
            try {
                $moveId = $this->perform($positionId, $station, $plan['target'], $plan['source'], $reason, $text, $batchId, null, $context,
                    $plan['mode'] === MoveRules::MODE_FETCH ? MoveRules::MOVE_KIND_FETCH : MoveRules::MOVE_KIND_MOVE);
                $results[] = ['positionId' => $positionId, 'ok' => true, 'moveId' => $moveId, 'path' => $this->paths->pathOf($positionId, $context)];
            } catch (\DomainException|MissingPrivilegeException $e) {
                if (\count($positionIds) === 1) {
                    throw $e;
                }
                $results[] = ['positionId' => $positionId, 'ok' => false, 'error' => $e->getMessage()];
            }
        }

        return ['batchId' => $batchId, 'results' => $results];
    }

    /**
     * `POST /move/{moveId}/undo` (5.34.6): nur `open`; wer verschoben hat oder Chef.
     *
     * @return array{moveId: string, path: array<string, mixed>|null}
     */
    public function undo(string $moveId, Context $context): array
    {
        $move = $this->info->find($moveId) ?? throw new \OutOfBoundsException();
        $source = $context->getSource();
        $userId = $source instanceof AdminApiSource ? $source->getUserId() : null;
        if (!MoveInfoService::isChef($context) && ($userId === null || $move['userId'] !== $userId)) {
            throw new MissingPrivilegeException([OrdoAcl::CHEF]);
        }
        if ($move['state'] !== 'open') {
            throw new \DomainException($move['state'] === 'started' ? 'Der Empfänger hat schon begonnen.' : 'Diese Verschiebung lässt sich nicht mehr rückgängig machen.');
        }
        $execution = (array) ($move['execution'] ?? []);
        $undoId = Uuid::randomHex();
        $positionId = $move['positionId'];

        return $this->running($undoId, function () use ($move, $execution, $undoId, $positionId, $context): array {
            $this->connection->beginTransaction();
            try {
                if ($move['level'] === 'order' || $positionId === null) {
                    $this->closeTask($execution['taskId'] ?? null, 'Rückgängig gemacht');
                } else {
                    $this->undoPosition($move, $execution, $undoId, $context);
                }
                $this->setState($move['id'], 'undone');
                $this->insert($undoId, [
                    'batchId' => $undoId, 'level' => $move['level'], 'ordoOrderId' => $move['ordoOrderId'], 'orderId' => $move['orderId'], 'positionId' => $positionId,
                    'from' => ['workspaceId' => $move['toWorkspaceId'], 'workspaceName' => $move['toWorkspaceName'], 'stationId' => $move['toStationId'], 'stationName' => $move['toStationName']],
                    'to' => ['workspaceId' => $move['fromWorkspaceId'], 'workspaceName' => $move['fromWorkspaceName'], 'stationId' => $move['fromStationId'], 'stationName' => $move['fromStationName']],
                    'reason' => null, 'text' => null, 'state' => 'closed', 'execution' => ['kind' => 'undo', 'plugin' => $execution['plugin'] ?? null],
                    'undoOfMoveId' => $move['id'], 'returnOfMoveId' => null,
                ], $context);
                $this->orderFileService->log($move['ordoOrderId'], 'move_undone', 'Verschiebung rückgängig gemacht', [
                    'moveId' => $undoId, 'undoOfMoveId' => $move['id'], 'toStationId' => $move['fromStationId'], 'fromStationId' => $move['toStationId'],
                    'kind' => $execution['kind'] ?? null,
                ], $context, $positionId);
                // 5.34.14: Rückgängig der Verschiebung, die eingefroren hat → der Status ist wieder der von davor, Einfrieren endet
                if ($positionId !== null && $this->freeze !== null && ($this->freeze->get($positionId)['moveId'] ?? null) === $move['id']) {
                    $this->freeze->end($positionId, FreezeRules::END_UNDONE, ['undoOfMoveId' => $move['id']]);
                }
                $this->connection->commit();
            } catch (\Throwable $e) {
                $this->connection->rollBack();
                throw $e;
            }
            $this->event($undoId, $context);

            return ['moveId' => $undoId, 'path' => $positionId !== null ? $this->paths->pathOf($positionId, $context) : null];
        });
    }

    /**
     * `POST /move/{moveId}/return` (5.34.6): neue Verschiebung an die Absender-Station, ohne Regelprüfung (Sicherungen gelten).
     * Dürfen: wer die Zielstation bearbeiten darf, und Chef.
     *
     * @param array<string, mixed> $input `reasonId`, `text`
     *
     * @return array{moveId: string, path: array<string, mixed>|null}
     */
    public function returnToSender(string $moveId, array $input, Context $context): array
    {
        $move = $this->info->find($moveId) ?? throw new \OutOfBoundsException();
        if (!MoveInfoService::isChef($context) && !\in_array($move['toStationId'], $this->info->editableStationIds($context), true)) {
            throw new MissingPrivilegeException([OrdoAcl::MOVE]);
        }
        if (!\in_array($move['state'], ['open', 'started'], true)) {
            throw new \DomainException('Diese Verschiebung ist schon erledigt.');
        }
        // 5.34.6/5.34.11: Ist die Absender-Station abgeschaltet, geht es an die nächste passende Station desselben Arbeitsplatzes
        $station = $move['fromStationId'] !== null ? $this->station($move['fromStationId']) : null;
        $station ??= $this->returnSuggestion($move, $context);
        if ($station === null) {
            throw new \DomainException('Die Absender-Station gibt es nicht mehr. Bitte ein anderes Ziel über „Verschieben“ wählen.');
        }
        $reasonId = self::id($input['reasonId'] ?? null);
        $text = PathService::text($input['text'] ?? null, self::MAX_TEXT);
        $reason = MoveRules::reasonFor($reasonId, $this->reasons(), array_filter([$move['toWorkspaceId']]));
        $base = $this->base($context);
        $source = $base['workspacesById'][$move['toWorkspaceId']] ?? null;
        $sourceInfo = ['workspaceId' => $move['toWorkspaceId'], 'workspaceName' => $move['toWorkspaceName'], 'stationId' => $move['toStationId'], 'stationName' => $move['toStationName']];

        if ($move['level'] === 'order' || $move['positionId'] === null) {
            $workspace = $base['workspacesById'][$move['fromWorkspaceId']] ?? throw new \DomainException('Den Absender-Arbeitsplatz gibt es nicht mehr.');
            $newId = $this->moveOrder($move['ordoOrderId'], $station, $workspace, $sourceInfo, $reason, $text, Uuid::randomHex(), $move['id'], $context);
            $this->setState($move['id'], 'returned');

            return ['moveId' => $newId, 'path' => null];
        }

        $positionId = $move['positionId'];
        [, $loaded] = $this->loaded($positionId, $context);
        $computed = $this->compute($positionId, $loaded, null, $context, [$station['id'] => $move['fromWorkspaceId']], $source !== null ? [$source] : []);
        $target = MoveRules::find($computed['targets'], $station['id']);
        if (!$computed['targets']['movable']) {
            throw new \DomainException($computed['targets']['reason']['text']);
        }
        if ($target === null) {
            self::rejectRerouted($computed['targets'], $station['id']);
            throw new \DomainException('Die Position liegt schon an der Absender-Station.');
        }
        // 1.53.6: an die Ursprungsstation geht es immer, auch wenn sie sonst nichts annimmt (z. B. eine Liste von Vectura): Stand von vor
        // der Verschiebung wie beim Rückgängig; andere Sperren gelten weiter
        if ($station['id'] === $move['fromStationId'] && MoveRules::returnRestores($target)) {
            return ['moveId' => $this->restoreReturn($move, $station, $sourceInfo, $reason, $text, $context), 'path' => $this->paths->pathOf($positionId, $context)];
        }
        if (!$target['enabled']) {
            throw new \DomainException($target['blocked']['text'] ?? MoveRules::TEXTS['not_accepted']);
        }
        $newId = $this->perform($positionId, $station, $target, $sourceInfo, $reason, $text, Uuid::randomHex(), $move['id'], $context);

        return ['moveId' => $newId, 'path' => $this->paths->pathOf($positionId, $context)]
            + ($station['id'] !== $move['fromStationId'] ? ['station' => ['id' => $station['id'], 'name' => $station['name']]] : []);
    }

    /**
     * „Zurück an Absender“ an eine Ursprungsstation, die sonst nichts annimmt (1.53.6): wie Rückgängig (Eigentümer mit `getUndoOfMoveId()`,
     * Stand und Halt von davor, Aufgabe erledigt, Einfrieren endet), aber als neue Verschiebung mit `returnOfMoveId` (Ausführung `restore`),
     * damit Akte, Protokoll, `moveIn` (`toStationId` = Ursprungsstation) und `ordo.position.moved` (`kind: return`) es zeigen.
     *
     * @param array<string, mixed> $move die offene bzw. begonnene Verschiebung
     * @param array<string, mixed> $station Ursprungsstation (station())
     * @param array<string, mixed> $sourceInfo Absender der Rückgabe (Zielstation der Verschiebung)
     * @param array<string, mixed>|null $reason
     */
    private function restoreReturn(array $move, array $station, array $sourceInfo, ?array $reason, ?string $text, Context $context): string
    {
        $execution = (array) ($move['execution'] ?? []);
        $newId = Uuid::randomHex();
        $positionId = (string) $move['positionId'];
        $reasonLabel = $reason !== null ? MoveRules::label($reason['label'], $this->locale($context)) : null;
        $actor = $this->orderFileService->actor($context);
        $note = 'Zurückgegeben an ' . $station['name'] . ($actor['name'] !== null ? ' von ' . $actor['name'] : '')
            . (($reasonLabel ?? $text) !== null ? ': ' . implode(' – ', array_filter([$reasonLabel, $text])) : '');

        return $this->running($newId, function () use ($move, $execution, $newId, $positionId, $station, $sourceInfo, $reason, $reasonLabel, $text, $note, $context): string {
            $this->connection->beginTransaction();
            try {
                $this->undoPosition($move, $execution, $newId, $context, $note);
                $this->closeOpen($positionId);
                $this->setState($move['id'], 'returned');
                $this->insert($newId, [
                    'batchId' => $newId, 'level' => 'position', 'ordoOrderId' => $move['ordoOrderId'], 'orderId' => $move['orderId'], 'positionId' => $positionId,
                    'from' => $sourceInfo,
                    'to' => ['workspaceId' => $move['fromWorkspaceId'], 'workspaceName' => $move['fromWorkspaceName'], 'stationId' => $station['id'], 'stationName' => $station['name']],
                    'reason' => $reason !== null ? ['id' => $reason['id'], 'label' => $reasonLabel] : null, 'text' => $text, 'state' => 'open',
                    'execution' => ['kind' => MoveRules::KIND_RESTORE, 'plugin' => $execution['plugin'] ?? null, 'target' => 'station:' . $station['id'],
                        'previousState' => $execution['previousState'] ?? null],
                    'undoOfMoveId' => null, 'returnOfMoveId' => $move['id'],
                ], $context);
                $this->orderFileService->log($move['ordoOrderId'], 'move_returned', $note, [
                    'action' => 'move', 'moveId' => $newId, 'returnOfMoveId' => $move['id'], 'toStationId' => $station['id'], 'fromStationId' => $move['toStationId'],
                    'execution' => MoveRules::KIND_RESTORE, 'eventId' => $newId, 'reasonId' => $reason['id'] ?? null, 'text' => $text,
                ], $context, $positionId);
                if ($this->freeze !== null && ($this->freeze->get($positionId)['moveId'] ?? null) === $move['id']) {
                    $this->freeze->end($positionId, FreezeRules::END_UNDONE, ['returnOfMoveId' => $move['id']]);
                }
                $this->connection->commit();
            } catch (\Throwable $e) {
                $this->connection->rollBack();
                throw $e;
            }
            $this->event($newId, $context);

            return $newId;
        });
    }

    /**
     * Station abschalten mit Verlegen (5.34.11), Typ ohne Relocator: eine Position an die Zielstation verschieben, ohne Regelprüfung
     * (der Einrichter entscheidet, Recht `ld_ordo.setup`), mit den Sicherungen 5.34.5. Gibt die moveId zurück; Fehler als \DomainException.
     *
     * @param array<string, mixed> $from abzuschaltende Station `{id, name}` (Absender im Datensatz)
     * @param array<string, mixed>|null $reason Grund `{id, label}`
     */
    public function relocateOne(string $positionId, array $from, string $toStationId, ?array $reason, ?string $text, string $batchId, Context $context): string
    {
        $station = $this->station($toStationId) ?? throw new \DomainException('Die Zielstation gibt es nicht mehr. Bitte die Seite neu laden.');
        $base = $this->base($context);
        $toWorkspace = null;
        $fromWorkspace = null;
        foreach ($base['workspaces'] as $workspace) {
            $toWorkspace ??= \in_array($station['id'], $workspace['stationIds'], true) ? $workspace : null;
            $fromWorkspace ??= \in_array($from['id'], $workspace['stationIds'], true) ? $workspace : null;
        }
        [, $loaded] = $this->loaded($positionId, $context);
        $computed = $this->compute($positionId, $loaded, null, $context, [$station['id'] => $toWorkspace['id'] ?? ''], []);
        if (!$computed['targets']['movable']) {
            throw new \DomainException($computed['targets']['reason']['text']);
        }
        $target = MoveRules::find($computed['targets'], $station['id']);
        if ($target === null) {
            self::rejectRerouted($computed['targets'], $station['id']);
            throw new \DomainException('Die Position liegt schon an der Zielstation.');
        }
        if (!$target['enabled']) {
            throw new \DomainException($target['blocked']['text'] ?? MoveRules::TEXTS['not_accepted']);
        }
        $source = ['workspaceId' => $fromWorkspace['id'] ?? null, 'workspaceName' => $fromWorkspace['name'] ?? null, 'stationId' => $from['id'], 'stationName' => $from['name'] ?? null];

        return $this->perform(strtolower($positionId), $station, $target, $source, $reason, $text, $batchId, null, $context);
    }

    /**
     * Gründe für das Verlegen (5.34.11): angegebener aktiver Grund, sonst die Vorgabe „Station abgeschaltet“ (Migration 1795004800).
     *
     * @return array<string, mixed>|null `{id, label}` mit Text in der Sprache des Benutzers
     */
    public function relocateReason(?string $reasonId, Context $context): ?array
    {
        $reasons = array_values(array_filter($this->reasons(), static fn (array $reason): bool => $reason['active']));
        $chosen = null;
        foreach ($reasons as $reason) {
            if ($reasonId !== null && $reason['id'] === strtolower($reasonId)) {
                $chosen = $reason;
            }
        }
        if ($reasonId !== null && $chosen === null) {
            throw new \DomainException('Diesen Grund gibt es nicht mehr. Bitte die Seite neu laden.');
        }
        foreach ($reasons as $reason) {
            $chosen ??= (($reason['label']['de-DE'] ?? null) === MoveDefaults::REASON_STATION_OFF ? $reason : null);
        }

        return $chosen !== null ? ['id' => $chosen['id'], 'label' => $chosen['label']] : null;
    }

    /**
     * Abgeschaltete Absender-Station (5.34.6): nächste passende Station desselben Arbeitsplatzes (gleicher Typ, sonst die erste aktive).
     *
     * @param array<string, mixed> $move
     *
     * @return array<string, mixed>|null station()
     */
    private function returnSuggestion(array $move, Context $context): ?array
    {
        $old = $move['fromStationId'] !== null ? $this->stations->stationById($move['fromStationId']) : null;
        $workspace = $this->base($context)['workspacesById'][$move['fromWorkspaceId'] ?? ''] ?? null;
        if ($workspace === null) {
            return null;
        }
        if ($old === null) {
            // ohne alte Station (z. B. `level = order` ohne `fromStationId`, 1.53.1): erste aktive Station des Absender-Arbeitsplatzes
            $first = MoveRules::firstStationOf($workspace['stationIds'], $this->base($context)['stationsById']);

            return $first !== null ? $this->station($first) : null;
        }
        $suggestion = RelocateRules::suggest(['id' => $old['id'], 'typeKey' => (string) $old['typeKey']], $this->base($context)['stations'], [],
            $workspace['stationIds'], true);

        return $suggestion !== null ? $this->station($suggestion['stationId']) : null;
    }

    /**
     * `GET /move/reasons?workspaceId=`: aktive Gründe für die Quelle.
     *
     * @return array{reasons: list<array{id: string, label: string}>}
     */
    public function reasonList(?string $workspaceId, Context $context): array
    {
        $workspaceId = self::id($workspaceId);
        $sources = $workspaceId !== null ? [$workspaceId] : (MoveInfoService::isChef($context) ? [] : array_column($this->base($context)['editWorkspaces'], 'id'));

        return ['reasons' => $this->reasonAnswer(MoveRules::reasonsFor($this->reasons(), $sources), $context)];
    }

    /**
     * `GET /order/{ordoOrderId}/moves`.
     *
     * @return array{moves: list<array<string, mixed>>}|null
     */
    public function orderMoves(string $ordoOrderId): ?array
    {
        if (!Uuid::isValid($ordoOrderId) || $this->connection->fetchOne('SELECT 1 FROM `ld_ordo_order` WHERE `id` = :id', ['id' => Uuid::fromHexToBytes(strtolower($ordoOrderId))]) === false) {
            return null;
        }

        return ['moves' => $this->info->ofOrder($ordoOrderId)];
    }

    // ----------------------------------------------------------------------------------------------------------------------------
    // Ziele rechnen

    /**
     * @param array<string, string>|null $allowedOverride Station-ID => Arbeitsplatz (Zurück an Absender: ohne Regelprüfung)
     * @param list<array<string, mixed>>|null $sourcesOverride
     *
     * @return array{targets: array<string, mixed>, sources: list<array<string, mixed>>, source: ?array<string, mixed>, mode: string}
     */
    private function compute(string $positionId, array $loaded, ?string $workspaceId, Context $context, ?array $allowedOverride = null, ?array $sourcesOverride = null): array
    {
        $base = $this->base($context);
        $entry = $loaded['positions'][$positionId] ?? throw new \OutOfBoundsException();
        $position = $entry['position'];
        $path = $entry['path'];
        $currentStationIds = self::currentStations($path, $this->heldAtStations([$positionId => $position])[$positionId] ?? null);
        $sources = $sourcesOverride ?? MoveRules::sources($currentStationIds, $base['editWorkspaces'], $workspaceId, $base['chef'], $base['workspaces']);
        $mode = MoveRules::MODE_MOVE;
        $allowed = $allowedOverride;
        if ($sources === [] && !$base['chef'] && $allowedOverride === null) {
            // 1.53.7 (5.34.15): „Zu mir holen“ – Ziele nur die eigenen Stationen des holenden Arbeitsplatzes, Quelle bleibt die aktuelle Station
            $fetch = MoveRules::fetchWorkspaces($base['editWorkspaces'], $currentStationIds,
                MoveRules::visitedStations($path, $this->history([$positionId])[$positionId] ?? []), $workspaceId);
            if ($fetch === []) {
                return ['targets' => ['movable' => false, 'reason' => MoveRules::reason('no_source'), 'groups' => []], 'sources' => [], 'source' => null, 'mode' => MoveRules::MODE_NONE];
            }
            $stop = MoveRules::notMovable($position)
                ?? (($block = MoveRules::fetchBlocked($position, PathRules::currentStep($path), $this->stationsOf($currentStationIds, $base))) !== null
                    ? ['code' => $block, 'text' => (string) MoveRules::toolboxText($block, $this->locale($context))] : null);
            if ($stop !== null) {
                return ['targets' => ['movable' => false, 'reason' => $stop, 'groups' => []], 'sources' => [], 'source' => null, 'mode' => MoveRules::MODE_NONE];
            }
            $mode = MoveRules::MODE_FETCH;
            $sources = $fetch;
            $allowed = [];
            foreach ($fetch as $workspace) {
                foreach ($workspace['stationIds'] as $stationId) {
                    $allowed[$stationId] ??= $workspace['id'];
                }
            }
        }
        $allowed ??= MoveRules::allowed($sources, $base['workspaces'], $base['rules'], MoveRules::nextStepStations($path), $base['chef']);
        $move = $loaded['move'] ?? [];
        $targets = MoveRules::targets($position, $path, $base['stations'], $allowed, $base['workspacesById'], [
            'editor' => $base['editor'],
            'paymentCleared' => $this->paymentCleared((string) $loaded['orderId']),
            'openApproval' => $this->tasks->openOfPosition(TaskRules::APPROVAL_MISSING, $positionId) !== null,
            'blocks' => $move['blocks'][$positionId] ?? [],
            'warnings' => $move['warnings'][$positionId] ?? [],
            'sections' => $move['sections'] ?? [],
            'waiting' => $this->waiting(array_keys($allowed), $context),
            'currentStationIds' => $currentStationIds,
        ]);

        // beim Holen ist der Absender die Station, an der die Position liegt, mit deren Arbeitsplatz (nicht der holende)
        $sourceInfo = $mode === MoveRules::MODE_FETCH
            ? $this->sourceInfo(array_values(array_filter($base['workspaces'], static fn (array $workspace): bool => array_intersect($currentStationIds, $workspace['stationIds']) !== [])), $currentStationIds)
            : $this->sourceInfo($sources, $currentStationIds);

        return ['targets' => $targets, 'sources' => $sources, 'source' => $sourceInfo, 'mode' => $mode];
    }

    /**
     * `canMove` je Position für `GET /order/{ordoOrderId}/actions` (1.53.5): true genau dann, wenn `move-targets` eine Quelle fände
     * (MoveRules::canMove). Billig: eine Abfrage für angehaltene Positionen, Arbeitsplätze aus base() (einmal je Anfrage).
     *
     * @param array{positions: array<string, array{position: array<string, mixed>, path: array<string, mixed>}>} $loaded PathService::load()
     *
     * @return array<string, bool> Position-ID => darf verschieben
     */
    public function canMoveOf(array $loaded, Context $context): array
    {
        $positions = $loaded['positions'] ?? [];
        if (!self::mayMove($context)) {
            return array_map(static fn (): bool => false, $positions);
        }
        $base = $this->base($context);
        $held = $base['chef'] ? [] : $this->heldAtStations(array_map(static fn (array $entry): array => $entry['position'], $positions));
        $result = [];
        foreach ($positions as $positionId => $entry) {
            $result[$positionId] = MoveRules::canMove(self::currentStations($entry['path'], $held[$positionId] ?? null), $base['editWorkspaces'], $base['chef'], true);
        }

        return $result;
    }

    /**
     * `canMove` für den Lesedienst `ordo.move_info` (1.53.6): wie canMoveOf(), für beliebige Positionen. Ohne Admin-Benutzer bzw. ohne Recht
     * false, Chef true, beides ohne Weg; sonst je Bestellung ein Weg (Positionen einer Bestellung zusammen), Akten in einer Abfrage.
     *
     * @param list<string> $positionIds
     *
     * @return array<string, bool> Position-ID => darf verschieben (unbekannte Positionen fehlen)
     */
    public function canMoveFor(array $positionIds, Context $context): array
    {
        $ids = array_values(array_unique(array_filter(array_map([self::class, 'id'], $positionIds))));
        if ($ids === []) {
            return [];
        }
        $source = $context->getSource();
        $user = $source instanceof AdminApiSource && ($source->getUserId() !== null || $source->isAdmin());
        if (!$user || !self::mayMove($context)) {
            return array_fill_keys($ids, false);
        }
        $base = $this->base($context);
        if (!$base['chef'] && $base['editWorkspaces'] === []) {
            return array_fill_keys($ids, false);
        }

        return $this->reading(function () use ($ids, $base, $context): array {
            $this->prefetchOrders($ids);
            $byOrder = [];
            foreach ($ids as $id) {
                $ordoOrderId = $this->reading['orderOf'][$id] ?? null;
                if ($ordoOrderId !== null) {
                    $byOrder[$ordoOrderId][] = $id;
                }
            }
            $result = [];
            foreach ($byOrder as $ordoOrderId => $positionIds) {
                if ($base['chef']) {
                    $result += array_fill_keys($positionIds, true);
                    continue;
                }
                $loaded = $this->load($ordoOrderId, $context);
                $result += $this->canMoveOf(['positions' => array_intersect_key($loaded['positions'] ?? [], array_flip($positionIds))], $context);
            }

            return $result;
        });
    }

    // ----------------------------------------------------------------------------------------------------------------------------
    // Werkzeugkasten (1.53.7, 5.34.15)

    /**
     * `moveButton` und `returnButton` je Position einer schon geladenen Akte (PathService::load()), für `GET /order/{id}/actions`. Eine
     * Berechnung für alle Positionen: Arbeitsplätze und Regeln aus base() (je Anfrage frisch, kein Cache über Anfragen), angehaltene Positionen
     * und Verschiebungen je eine Abfrage. Rechte und Sperren kommen nie aus einem Zwischenspeicher; nur `waiting` in move-targets darf 20 s alt sein.
     *
     * @param array{positions?: array<string, array{position: array<string, mixed>, path: array<string, mixed>}>} $loaded
     *
     * @return array<string, array{canMove: bool, moveButton: array<string, mixed>, returnButton: array<string, mixed>}>
     */
    public function toolboxOf(array $loaded, Context $context): array
    {
        $positions = $loaded['positions'] ?? [];
        if ($positions === []) {
            return [];
        }
        $locale = $this->locale($context);
        $source = $context->getSource();
        $user = $source instanceof AdminApiSource && ($source->getUserId() !== null || $source->isAdmin());
        $mayMove = $user && self::mayMove($context);
        if (!$mayMove) {
            $none = MoveRules::moveButton([], $user, false, false, false, false, null);

            return array_map(fn (): array => ['canMove' => false] + $this->toolboxAnswer($none, null, null, [], $locale), $positions);
        }
        $base = $this->base($context);
        $held = $this->heldAtStations(array_map(static fn (array $entry): array => $entry['position'], $positions));
        $history = $this->history(array_map('strval', array_keys($positions)));
        $result = [];
        foreach ($positions as $positionId => $entry) {
            $position = $entry['position'];
            $path = $entry['path'];
            $moves = $history[$positionId] ?? [];
            $current = self::currentStations($path, $held[$positionId] ?? null);
            $sources = MoveRules::sources($current, $base['editWorkspaces'], null, $base['chef'], $base['workspaces']);
            $fetch = $base['chef'] || $sources !== [] ? [] : MoveRules::fetchWorkspaces($base['editWorkspaces'], $current, MoveRules::visitedStations($path, $moves));
            $block = $fetch !== [] ? MoveRules::fetchBlocked($position, PathRules::currentStep($path), $this->stationsOf($current, $base)) : null;
            $button = MoveRules::moveButton($position, true, true, $base['chef'], $sources !== [], $fetch !== [], $block, $current !== []);
            $open = null;
            foreach ($moves as $move) {
                $open = \in_array($move['state'], ['open', 'started'], true) ? $move : $open;
            }
            $target = MoveRules::returnTarget($open, $path, $current, $moves);
            // `canMove` unverändert (1.53.5/1.53.6, wie canMoveOf())
            $canMove = MoveRules::canMove($current, $base['editWorkspaces'], $base['chef'], true);
            $result[(string) $positionId] = ['canMove' => $canMove] + $this->toolboxAnswer($button, $target, $this->location($current, $base), $base, $locale,
                isset($position['state']) ? (string) $position['state'] : null);
        }

        return $result;
    }

    /**
     * Wie toolboxOf() für beliebige Positionen (Lesedienst `ordo.move_info`, Ordos Listen): je Bestellung ein Weg, Akten in einer Abfrage.
     * Ohne Admin-Benutzer bzw. ohne Recht ohne Weg (`mode none`). Unbekannte Positionen fehlen.
     *
     * @param list<string> $positionIds
     *
     * @return array<string, array{canMove: bool, moveButton: array<string, mixed>, returnButton: array<string, mixed>}>
     */
    public function toolboxFor(array $positionIds, Context $context): array
    {
        $ids = array_values(array_unique(array_filter(array_map([self::class, 'id'], $positionIds))));
        if ($ids === []) {
            return [];
        }
        $source = $context->getSource();
        $user = $source instanceof AdminApiSource && ($source->getUserId() !== null || $source->isAdmin());
        if (!$user || !self::mayMove($context)) {
            $none = MoveRules::moveButton([], $user, false, false, false, false, null);

            return array_fill_keys($ids, ['canMove' => false] + $this->toolboxAnswer($none, null, null, [], $this->locale($context)));
        }

        return $this->reading(function () use ($ids, $context): array {
            $this->prefetchOrders($ids);
            $byOrder = [];
            foreach ($ids as $id) {
                $ordoOrderId = $this->reading['orderOf'][$id] ?? null;
                if ($ordoOrderId !== null) {
                    $byOrder[$ordoOrderId][] = $id;
                }
            }
            $result = [];
            foreach ($byOrder as $ordoOrderId => $orderPositionIds) {
                $loaded = $this->load($ordoOrderId, $context);
                $result += $this->toolboxOf(['positions' => array_intersect_key($loaded['positions'] ?? [], array_flip($orderPositionIds))], $context);
            }

            return $result;
        });
    }

    /**
     * `POST /position/{positionId}/return` (5.34.15): Ziel wählt der Server (returnTarget()). Mit offener Verschiebung wie
     * `/move/{moveId}/return`, sonst Verschieben an die Station des letzten erledigten Schritts (ohne Regelprüfung, Sicherungen gelten).
     * Antwort wie `POST /move`.
     *
     * @param array<string, mixed> $input `reasonId?`, `text?`, `confirm?`
     *
     * @return array{batchId: string, results: list<array<string, mixed>>}
     */
    public function returnPosition(string $positionId, array $input, Context $context): array
    {
        self::requireMove($context);
        $positionId = strtolower($positionId);
        [, $loaded] = $this->loaded($positionId, $context);
        $entry = $loaded['positions'][$positionId];
        $toolbox = $this->toolboxOf(['positions' => [$positionId => $entry]], $context)[$positionId];
        $button = $toolbox['returnButton'];
        if ($toolbox['moveButton']['mode'] !== MoveRules::MODE_MOVE) {
            if (MoveRules::notMovable($entry['position']) !== null) {
                throw new \DomainException((string) $button['reason']);
            }
            throw new MissingPrivilegeException([OrdoAcl::MOVE]);
        }
        $target = $button['target'];
        if (!$button['enabled'] || $target === null) {
            throw new \DomainException((string) ($button['reason'] ?? MoveRules::toolboxText('no_origin', $this->locale($context))));
        }
        if ($target['via'] === MoveRules::VIA_MOVE) {
            $open = $this->info->openOf([$positionId])[$positionId] ?? null;
            if ($open === null) {
                throw new \DomainException('Diese Verschiebung ist schon erledigt.');
            }
            $done = $this->returnToSender((string) $open['id'], $input, $context);

            return ['batchId' => $done['moveId'], 'results' => [['positionId' => $positionId, 'ok' => true, 'moveId' => $done['moveId'], 'path' => $done['path']]]];
        }

        $station = $this->station($target['stationId']) ?? throw new \DomainException('Diese Station gibt es nicht mehr. Bitte ein Ziel über „Verschieben“ wählen.');
        $base = $this->base($context);
        $workspaceId = null;
        foreach ($base['workspaces'] as $workspace) {
            $workspaceId ??= \in_array($station['id'], $workspace['stationIds'], true) ? $workspace['id'] : null;
        }
        $sources = MoveRules::sources(self::currentStations($entry['path'], $this->heldAtStations([$positionId => $entry['position']])[$positionId] ?? null),
            $base['editWorkspaces'], self::id($input['workspaceId'] ?? null), $base['chef'], $base['workspaces']);
        $computed = $this->compute($positionId, $loaded, null, $context, [$station['id'] => (string) $workspaceId], $sources);
        if (!$computed['targets']['movable']) {
            throw new \DomainException($computed['targets']['reason']['text']);
        }
        $found = MoveRules::find($computed['targets'], $station['id']);
        if ($found === null) {
            self::rejectRerouted($computed['targets'], $station['id']);
            throw new \DomainException('Die Position liegt schon an dieser Station.');
        }
        if (!$found['enabled']) {
            throw new \DomainException($found['blocked']['text'] ?? MoveRules::TEXTS['not_accepted']);
        }
        if (isset($found['warning']) && empty($input['confirm']) && empty($input['confirmWarnings'])) {
            throw new MoveWarningException('Bitte bestätigen: ' . $found['warning']['text']);
        }
        $reasonId = self::id($input['reasonId'] ?? null);
        if (($input['reasonId'] ?? null) !== null && ($input['reasonId'] ?? '') !== '' && $reasonId === null) {
            throw new \DomainException('Diesen Grund gibt es nicht mehr. Bitte die Seite neu laden.');
        }
        $reason = MoveRules::reasonFor($reasonId, $this->reasons(), array_column($sources, 'id'));
        $batchId = Uuid::randomHex();
        $moveId = $this->perform($positionId, $station, $found, $computed['source'], $reason, PathService::text($input['text'] ?? null, self::MAX_TEXT), $batchId, null, $context);

        return ['batchId' => $batchId, 'results' => [['positionId' => $positionId, 'ok' => true, 'moveId' => $moveId, 'path' => $this->paths->pathOf($positionId, $context)]]];
    }

    /**
     * Antwort des Werkzeugkastens mit Texten (de/en).
     *
     * @param array{mode: string, reason: ?string} $button
     * @param array<string, mixed>|null $target returnTarget()
     * @param array{0: ?string, 1: ?string}|null $location Arbeitsplatz und Station, an der die Position liegt
     * @param array<string, mixed> $base
     * @param string|null $state Status der Position (Text von „Zurückgeben“ vor dem Zahlungstor)
     *
     * @return array{moveButton: array<string, mixed>, returnButton: array<string, mixed>}
     */
    private function toolboxAnswer(array $button, ?array $target, ?array $location, array $base, string $locale, ?string $state = null): array
    {
        [$workspaceName, $stationName] = $location ?? [null, null];
        $return = MoveRules::returnButton($button, $target, $state);
        if ($target !== null && $target['via'] === MoveRules::VIA_PATH) {
            $target['stationName'] = $base['stationsById'][$target['stationId']]['name'] ?? null;
            foreach ($base['workspaces'] ?? [] as $workspace) {
                $target['workspaceName'] ??= \in_array($target['stationId'], $workspace['stationIds'], true) ? $workspace['name'] : null;
            }
        }

        return [
            'moveButton' => [
                'mode' => $button['mode'],
                'text' => MoveRules::toolboxText($button['mode'] === MoveRules::MODE_FETCH ? 'fetch' : 'move', $locale),
                'reason' => MoveRules::toolboxText($button['reason'], $locale, $workspaceName, $stationName),
            ],
            'returnButton' => [
                'enabled' => $return['enabled'],
                'text' => MoveRules::toolboxText('return', $locale),
                'reason' => MoveRules::toolboxText($return['reason'], $locale, $workspaceName, $stationName),
                'target' => $target !== null ? ['stationId' => $target['stationId'], 'stationName' => $target['stationName'], 'workspaceName' => $target['workspaceName'],
                    'via' => $target['via']] : null,
            ],
        ];
    }

    /**
     * Arbeitsplatz und Station, an der die Position liegt (für „Liegt gerade bei …“).
     *
     * @param list<string> $currentStationIds
     * @param array<string, mixed> $base
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function location(array $currentStationIds, array $base): array
    {
        foreach ($currentStationIds as $stationId) {
            $station = $base['stationsById'][$stationId] ?? null;
            if ($station === null) {
                continue;
            }
            foreach ($base['workspaces'] as $workspace) {
                if (\in_array($stationId, $workspace['stationIds'], true)) {
                    return [(string) $workspace['name'], (string) $station['name']];
                }
            }

            return [null, (string) $station['name']];
        }

        return [null, null];
    }

    /**
     * @param list<string> $stationIds
     * @param array<string, mixed> $base
     *
     * @return list<array<string, mixed>>
     */
    private function stationsOf(array $stationIds, array $base): array
    {
        return array_values(array_filter(array_map(static fn (string $id): ?array => $base['stationsById'][$id] ?? null, $stationIds)));
    }

    /**
     * Verschiebungen je Position (Ebene Position), älteste zuerst; eine Abfrage für alle, während reading() je Position nur einmal.
     *
     * @param list<string> $positionIds
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function history(array $positionIds): array
    {
        $ids = array_values(array_filter(array_map('strtolower', $positionIds), [Uuid::class, 'isValid']));
        $known = $this->reading['history'] ?? [];
        $missing = array_values(array_diff($ids, array_keys($known)));
        if ($missing !== []) {
            foreach ($missing as $id) {
                $known[$id] = [];
            }
            foreach ($this->connection->fetchAllAssociative(
                MoveInfoService::SELECT . " WHERE m.`position_id` IN (:ids) AND m.`level` = 'position' ORDER BY m.`created_at`",
                ['ids' => Uuid::fromHexToBytesList($missing)],
                ['ids' => ArrayParameterType::BINARY],
            ) as $row) {
                $known[(string) $row['positionId']][] = MoveInfoService::row($row);
            }
            if ($this->reading !== null) {
                $this->reading['history'] = $known;
            }
        }

        return array_intersect_key($known, array_flip($ids));
    }

    /**
     * Warnung beim Holen (5.34.15): Wird an der Quelle gerade gearbeitet (MoveRules::workInProgress, zuletzt gemeldetes Ereignis „begonnen“),
     * „Daran wird gerade gearbeitet: <Station>, <Person>. Trotzdem zu dir holen?“; Person nur, wenn das Ereignis sie nennt.
     *
     * @param array<string, mixed>|null $source sourceInfo()
     */
    private function fetchWarning(string $positionId, ?array $source, Context $context): ?string
    {
        try {
            $json = $this->connection->fetchOne('SELECT `work_started` FROM `ld_ordo_position` WHERE `id` = :id', ['id' => Uuid::fromHexToBytes($positionId)]);
        } catch (\Throwable) {
            return null; // Spalte fehlt vor der Migration 1795004870
        }
        $work = \is_string($json) ? json_decode($json, true) : null;
        $station = (string) ($source['stationName'] ?? $source['workspaceName'] ?? '?');
        // Opus 0.32: `currentWork` aus dem Lesedienst ist verlässlicher als der Merker aus Ereignissen (gilt auch für vor 1.53.7 begonnene Schritte)
        $opus = $this->opusCurrentWork($positionId, $context);
        if ($opus !== null) {
            return MoveRules::fetchWarning($station, \is_string($opus['byName'] ?? null) && $opus['byName'] !== '' ? $opus['byName'] : null, $this->locale($context));
        }
        if (!\is_array($work) || !MoveRules::workInProgress($work)) {
            return null;
        }

        return MoveRules::fetchWarning($station, \is_string($work['by'] ?? null) ? $work['by'] : null, $this->locale($context));
    }

    /**
     * Opus `JobStatusProvider::forLineItems` → `currentWork` der Position (Opus 0.32), sonst null (kein Opus, kein Job, Schritt wartet).
     *
     * @return array<string, mixed>|null
     */
    private function opusCurrentWork(string $positionId, Context $context): ?array
    {
        if (!isset($this->opusJobs) || !method_exists($this->opusJobs, 'forLineItems')) {
            return null;
        }
        try {
            $lineItemId = $this->connection->fetchOne('SELECT LOWER(HEX(`order_line_item_id`)) FROM `ld_ordo_position` WHERE `id` = :id',
                ['id' => Uuid::fromHexToBytes($positionId)]);
            if (!\is_string($lineItemId) || $lineItemId === '') {
                return null;
            }
            $entry = $this->opusJobs->forLineItems([$lineItemId], $context)[$lineItemId] ?? null;
            $work = \is_array($entry) ? ($entry['currentWork'] ?? null) : null;

            return \is_array($work) ? $work : null;
        } catch (\Throwable $e) {
            $this->logger->info('Ordo: Opus currentWork nicht lesbar', ['positionId' => $positionId, 'exception' => $e->getMessage()]);

            return null;
        }
    }

    /** Merker „wird gerade bearbeitet“ nach einer Verschiebung löschen (in der Transaktion der Verschiebung). */
    private function clearWork(string $positionId): void
    {
        try {
            $this->connection->executeStatement('UPDATE `ld_ordo_position` SET `work_started` = NULL WHERE `id` = :id AND `work_started` IS NOT NULL',
                ['id' => Uuid::fromHexToBytes($positionId)]);
        } catch (\Throwable $e) {
            $this->logger->warning('Ordo: Merker „in Arbeit“ nicht gelöscht', ['positionId' => $positionId, 'exception' => $e->getMessage()]);
        }
    }

    /**
     * Stationen, an denen die Position liegt: Shop-Test 25.12.: angehalten durch eine Verschiebung (Kundenservice) liegt sie an deren
     * Zielstation, nicht am Schritt des Wegs (der Eigentümer meldet seinen Schritt weiter als aktuell) → Quelle, Ausschluss und
     * Absender von dort.
     *
     * @return list<string>
     */
    private static function currentStations(array $path, ?string $heldAt): array
    {
        return $heldAt !== null ? [$heldAt] : (PathRules::currentStep($path)['stationIds'] ?? []);
    }

    /**
     * Zielstation der Verschiebung, die die Position angehalten hat (`holdByMoveId`, noch offen oder begonnen); eine Abfrage für alle.
     *
     * @param array<string, array<string, mixed>> $positions Position-ID => Position
     *
     * @return array<string, string> Position-ID => Station-ID (nur angehaltene)
     */
    private function heldAtStations(array $positions): array
    {
        $moveIds = [];
        foreach ($positions as $positionId => $position) {
            $moveId = $position['holdByMoveId'] ?? null;
            if (($position['state'] ?? null) === PositionState::ON_HOLD && \is_string($moveId) && Uuid::isValid($moveId)) {
                $moveIds[$positionId] = strtolower($moveId);
            }
        }
        if ($moveIds === []) {
            return [];
        }
        $stations = $this->connection->fetchAllKeyValue(
            "SELECT LOWER(HEX(`id`)), LOWER(HEX(`to_station_id`)) FROM `ld_ordo_move` WHERE `id` IN (:ids) AND `state` IN ('open', 'started')",
            ['ids' => Uuid::fromHexToBytesList(array_values(array_unique($moveIds)))],
            ['ids' => ArrayParameterType::BINARY],
        );
        $result = [];
        foreach ($moveIds as $positionId => $moveId) {
            if (\is_string($stations[$moveId] ?? null) && $stations[$moveId] !== '') {
                $result[$positionId] = $stations[$moveId];
            }
        }

        return $result;
    }

    /** @return array{targets: array<string, mixed>, sources: list<array<string, mixed>>, source: ?array<string, mixed>} */
    /** `$fromStationId` (1.53.1, Pecunia): Station, auf der der Benutzer steht; zählt nur, wenn sie zum einzigen Quell-Arbeitsplatz gehört. */
    private function computeOrder(?string $workspaceId, Context $context, ?string $fromStationId = null, array $pathStationIds = []): array
    {
        $base = $this->base($context);
        $sources = $base['chef'] && $workspaceId === null ? $base['workspaces'] : MoveRules::orderSources($base['chef'] ? $base['workspaces'] : $base['editWorkspaces'], $workspaceId);
        if ($sources === []) {
            return ['targets' => ['movable' => false, 'reason' => MoveRules::reason('no_source'), 'groups' => []], 'sources' => [], 'source' => null];
        }
        $allowed = MoveRules::allowed($sources, $base['workspaces'], $base['rules'], [], $base['chef']);
        $own = \count($sources) === 1 ? $sources[0]['stationIds'] : [];

        return ['targets' => MoveRules::orderTargets($base['stations'], $allowed, $base['workspacesById'], $this->waiting(array_keys($allowed), $context), $own, $pathStationIds),
            'sources' => $sources, 'source' => \count($sources) === 1 ? ['workspaceId' => $sources[0]['id'], 'workspaceName' => $sources[0]['name']]
                + MoveRules::orderSourceStation($fromStationId, $sources[0]['stationIds'], $base['stationsById']) : null];
    }

    /**
     * Antwort 5.34.8a: Texte in der Sprache des Benutzers, Quelle und Gründe.
     *
     * @param array<string, mixed> $computed
     *
     * @return array<string, mixed>
     */
    private function answer(array $computed, Context $context): array
    {
        $locale = $this->locale($context);
        $targets = $computed['targets'];
        unset($targets['_rerouted']);
        foreach ($targets['groups'] as &$group) {
            $group['label'] = MoveRules::label($group['label'], $locale);
            // 1.53.6: Hinweis (Datenprüfung mit Stationsnamen) und neue Sperrtexte in der Sprache des Benutzers
            foreach ($group['targets'] as &$target) {
                if (isset($target['hint'])) {
                    $target['hint'] = MoveRules::label($target['hint'], $locale);
                }
                $code = $target['blocked']['code'] ?? null;
                if ($locale === 'en-GB' && \is_string($code) && isset(MoveRules::TEXTS_EN[$code])) {
                    $target['blocked']['text'] = MoveRules::TEXTS_EN[$code];
                }
            }
            unset($target);
        }
        unset($group);

        return $targets + [
            // 1.53.7 (5.34.15): `fetch` = „Zu mir holen“ (Ziele nur die eigenen Stationen), sonst `move`
            'mode' => ($computed['mode'] ?? null) === MoveRules::MODE_FETCH ? MoveRules::MODE_FETCH : MoveRules::MODE_MOVE,
            'source' => $computed['source'] ?? null,
            'reasons' => $targets['movable'] ? $this->reasonAnswer(MoveRules::reasonsFor($this->reasons(), array_values(array_unique(array_column($computed['sources'], 'id')))), $context) : [],
        ];
    }

    /**
     * @param list<array<string, mixed>> $sources
     * @param list<string> $currentStationIds
     *
     * @return array{workspaceId: ?string, workspaceName: ?string, stationId: ?string, stationName: ?string}|null
     */
    private function sourceInfo(array $sources, array $currentStationIds): ?array
    {
        $stationId = null;
        foreach ($currentStationIds as $id) {
            foreach ($sources as $source) {
                if (\in_array($id, $source['stationIds'], true)) {
                    $stationId = $id;
                    break 2;
                }
            }
        }
        $stationId ??= $currentStationIds[0] ?? null;
        $workspace = null;
        foreach ($sources as $source) {
            if ($stationId === null || \in_array($stationId, $source['stationIds'], true)) {
                $workspace = $source;
                break;
            }
        }
        if ($workspace === null && $stationId === null) {
            return null;
        }

        return ['workspaceId' => $workspace['id'] ?? null, 'workspaceName' => $workspace['name'] ?? null, 'stationId' => $stationId,
            'stationName' => $stationId !== null ? ($this->base['stationsById'][$stationId]['name'] ?? $this->station($stationId)['name'] ?? null) : null];
    }

    // ----------------------------------------------------------------------------------------------------------------------------
    // Ausführen (5.34.6)

    /**
     * Eine Position verschieben, eigene Transaktion. Gibt die moveId zurück.
     *
     * @param array<string, mixed> $station Zielstation (station())
     * @param array<string, mixed> $target Ziel aus MoveRules::targets() (`execution`, `section`, `workspaceId`, `group`)
     * @param array<string, mixed>|null $source Quelle `{workspaceId, workspaceName, stationId, stationName}`
     * @param array<string, mixed>|null $reason
     */
    private function perform(string $positionId, array $station, array $target, ?array $source, ?array $reason, ?string $text, string $batchId, ?string $returnOf, Context $context,
        string $moveKind = MoveRules::MOVE_KIND_MOVE): string
    {
        $kind = (string) $target['execution'];
        if ($kind === MoveRules::KIND_REROUTE) {
            throw new \DomainException(MoveRules::HINTS[MoveRules::KIND_REROUTE]);
        }
        $moveId = Uuid::randomHex();
        $locale = $this->locale($context);
        $reasonLabel = $reason !== null ? MoveRules::label($reason['label'], $locale) : null;
        $actor = $this->orderFileService->actor($context);
        $note = ($moveKind === MoveRules::MOVE_KIND_FETCH ? 'Zu sich geholt an ' : 'Verschoben an ') . $station['name'] . ($actor['name'] !== null ? ' von ' . $actor['name'] : '')
            . (($reasonLabel ?? $text) !== null ? ': ' . implode(' – ', array_filter([$reasonLabel, $text])) : '');
        $workspace = $this->base($context)['workspacesById'][$target['workspaceId'] ?? ''] ?? null;

        // alles, was diese Verschiebung auslöst, zählt nie als „begonnen“ (5.34.4) und geht ohne Flow hinaus (5.34.14)
        return $this->running($moveId, function () use ($positionId, $station, $target, $source, $reason, $reasonLabel, $text, $batchId, $returnOf, $context, $moveId, $kind, $note, $workspace, $moveKind): string {
            $this->connection->beginTransaction();
            try {
                [$ordoOrderId, $entry] = $this->paths->entry($positionId, $context);
                // Halt aus einer früheren Verschiebung zuerst lösen (5.34.6), Aufgabe `returned` erledigen
                if (!empty($entry['position']['holdByMoveId'])) {
                    $this->releaseMoveHold($positionId, (string) $entry['position']['holdByMoveId'], 'Weiter verschoben an ' . $station['name']);
                    [$ordoOrderId, $entry] = $this->paths->entry($positionId, $context);
                }
                $position = $entry['position'];
                $current = PathRules::currentStep($entry['path']);
                $fromStation = $source !== null && $source['stationId'] !== null ? $this->station($source['stationId']) : null;
                // an den Eigentümer (5.34.8a, 1.52.1): Absender und Ziel mit Arbeitsplatz, Grund nur „Grund – Text“ (ohne „Verschoben an …“)
                if ($fromStation !== null) {
                    $fromStation['workspaceName'] = $source['workspaceName'] ?? null;
                }
                $ownerReason = MoveRules::ownerReason($reasonLabel, $text);
                $execution = $this->executeTarget($kind, $moveId, $position, $entry['path'], $current, $station + ['workspaceName' => $workspace['name'] ?? null],
                    $target, $fromStation, $workspace, $note, $context, $ownerReason);
                $this->closeOpen($positionId);
                $this->insert($moveId, [
                    'batchId' => $batchId, 'level' => 'position', 'ordoOrderId' => $ordoOrderId, 'orderId' => $this->orderIdOf($ordoOrderId), 'positionId' => $positionId,
                    'from' => $source ?? [], 'to' => ['workspaceId' => $workspace['id'] ?? null, 'workspaceName' => $workspace['name'] ?? null, 'stationId' => $station['id'], 'stationName' => $station['name']],
                    'reason' => $reason !== null ? ['id' => $reason['id'], 'label' => $reasonLabel] : null, 'text' => $text, 'state' => 'open', 'execution' => $execution,
                    'undoOfMoveId' => null, 'returnOfMoveId' => $returnOf, 'kind' => $moveKind,
                ], $context);
                // 1.53.7: wer vorher daran gearbeitet hat, arbeitet hier nicht mehr (Warnung beim Holen, MoveRules::workInProgress)
                $this->clearWork($positionId);
                if ($returnOf !== null) {
                    $this->setState($returnOf, 'returned');
                }
                $this->paths->log($ordoOrderId, $returnOf !== null ? 'move_returned' : 'path_moved', $note, $current, [
                    'action' => 'move', 'moveId' => $moveId, 'returnOfMoveId' => $returnOf, 'target' => 'station:' . $station['id'], 'toStationId' => $station['id'],
                    'toWorkspaceId' => $workspace['id'] ?? null, 'execution' => $kind, 'eventId' => $moveId, 'reasonId' => $reason['id'] ?? null, 'text' => $text,
                    'kind' => $moveKind,
                ], $context, $positionId);
                $this->connection->commit();
            } catch (\Throwable $e) {
                $this->connection->rollBack();
                throw $e;
            }
            $this->event($moveId, $context);

            return $moveId;
        });
    }

    /**
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    private function running(?string $moveId, callable $callback): mixed
    {
        return $this->execution !== null ? $this->execution->run($moveId, $callback) : $callback();
    }

    /**
     * Fälle aus 5.34.6. Grundregel: Liegt das Ziel in einer Station eines Fach-Plugins, fragt Ordo dieses Plugin über
     * `ordo.position_path.execute` (bei `move`/`back` den Eigentümer des aktuellen Schritts).
     *
     * @return array<string, mixed> `execution` des Datensatzes
     */
    private function executeTarget(string $kind, string $moveId, array $position, array $path, ?array $current, array $station, array $target, ?array $fromStation, ?array $workspace, string $note, Context $context, ?string $ownerReason = null): array
    {
        $positionId = $position['positionId'];
        $previousState = PathRules::effectiveState($position);
        $previousHold = $position['state'] === PositionState::ON_HOLD ? ($position['holdReason'] ?? '') : null;
        $targetKey = 'station:' . $station['id'];
        $section = $target['section'] ?? null;
        $execution = ['kind' => $kind, 'target' => $targetKey, 'stepKey' => $current['key'] ?? null, 'previousState' => $previousState, 'previousHold' => $previousHold];
        $system = Context::createDefaultContext();
        // 5.34.14: vor den Fällen artwork, service und relocate in einen früheren Abschnitt den Kundenstand einfrieren (nur die erste
        // solche Verschiebung; die Transaktion nimmt es bei einem Fehler zurück)
        if ($this->freeze !== null && FreezeRules::freezes($kind, $target['group'] ?? null, $position['state'] ?? null, $this->freeze->get($positionId) !== null)) {
            $execution['froze'] = $this->freeze->freeze($positionId, $moveId, $previousState);
        }

        switch ($kind) {
            case MoveRules::KIND_MOVE:
            case MoveRules::KIND_BACK:
                $owner = (string) ($current['plugin'] ?? 'ordo');
                $execution['plugin'] = $owner;
                if ($owner === 'ordo') {
                    $this->ordoStep($positionId, $station['id'], $path, $previousState, $note, $moveId);
                } else {
                    $this->paths->executeAtOwner($this->executeEvent($kind, $owner, (string) $current['key'], $targetKey, $ownerReason ?? '', $position, $moveId, $station, $fromStation, null, $context));
                }
                // „Weg verlassen“ wie `move` (5.13.9), außer dieselbe Arbeit an einer anderen Maschine; `back` (früherer Schritt) wie bisher ohne
                $execution['previousOffPath'] = !empty($position['offPath']);
                if ($kind === MoveRules::KIND_MOVE && ($target['group'] ?? null) !== MoveRules::GROUP_SAME) {
                    $execution['leftPath'] = true;
                    $this->paths->leavePath((string) $this->paths->ordoOrderIdOf($positionId), $positionId, 'move', $note, $current['key'] ?? null, $targetKey, $moveId, $context);
                }
                break;
            case MoveRules::KIND_ARTWORK:
                $execution['plugin'] = $this->relocateAtOwner($station, $current, $targetKey, $ownerReason ?? '', $position, $moveId, $fromStation, null, $context);
                $request = $this->tasks->openOfPosition(TaskRules::ARTWORK_REQUEST, $positionId);
                if ($request !== null) {
                    $this->tasks->closeRow(['id' => $request['id'], 'type' => TaskRules::ARTWORK_REQUEST, 'ordoOrderId' => $request['ordoOrderId'], 'positionId' => $positionId],
                        'Durch Verschiebung angenommen');
                }
                if ($position['state'] !== PositionState::ARTWORK_CHECK) {
                    $this->orderFileService->transitionWithValues($positionId, PositionState::MOVE_PREFIX . PositionState::ARTWORK_CHECK, $note, $system,
                        ['moveId' => $moveId, 'afterArtworkRequest' => $moveId]);
                }
                break;
            case MoveRules::KIND_SERVICE:
                $execution['plugin'] = $this->relocateAtOwner($station, $current, $targetKey, $ownerReason ?? '', $position, $moveId, $fromStation, null, $context);
                if ($position['state'] !== PositionState::ON_HOLD) {
                    $this->orderFileService->transitionWithValues($positionId, 'hold', $note, $system, ['moveId' => $moveId]);
                    $this->paths->setHoldByMove($positionId, $moveId);
                }
                $execution['taskId'] = $this->tasks->createManual(TaskRules::RETURNED, $this->paths->ordoOrderIdOf($positionId), $positionId,
                    ['area' => 'service', 'workspaceId' => $workspace['id'] ?? null], [
                        'reason' => $note, 'moveId' => $moveId, 'fromStep' => $current['key'] ?? null,
                        'fromStationName' => $fromStation['name'] ?? null, 'toStationId' => $station['id'],
                    ], $note, $context);
                break;
            case MoveRules::KIND_RELOCATE:
                $execution['plugin'] = $this->relocateAtOwner($station, $current, $targetKey, $ownerReason ?? '', $position, $moveId, $fromStation, null, $context);
                $to = MoveRules::SECTION_STATE[$section] ?? null;
                if ($to !== null && $position['state'] !== $to) {
                    $this->orderFileService->transitionWithValues($positionId, PositionState::MOVE_PREFIX . $to, $note, $system, ['moveId' => $moveId]);
                }
                break;
            default:
                throw new \DomainException('Diese Verschiebung ist gerade nicht möglich.');
        }

        return $execution;
    }

    /** `relocate` an den Eigentümer der Zielstation; Ordo-Stationen übernimmt Ordo selbst. Gibt das Plugin zurück. */
    private function relocateAtOwner(array $station, ?array $current, string $targetKey, string $note, array $position, string $moveId, ?array $fromStation, ?string $undoOf, Context $context): string
    {
        $owner = (string) ($station['plugin'] ?? 'ordo');
        if ($owner !== 'ordo') {
            $this->paths->executeAtOwner($this->executeEvent('relocate', $owner, (string) ($current['key'] ?? ''), $targetKey, $note, $position, $moveId, $station, $fromStation, $undoOf, $context));
        }

        return $owner;
    }

    /** Ordo-Schritt im selben Abschnitt: Status des Zielschritts (PathRules::STEP_STATE), sonst ändert sich nichts. */
    private function ordoStep(string $positionId, string $stationId, array $path, ?string $state, string $note, string $moveId): void
    {
        foreach ($path['steps'] as $step) {
            if (\in_array($stationId, $step['stationIds'], true)) {
                $to = PathRules::STEP_STATE[$step['key']] ?? null;
                if ($to !== null && $to !== $state) {
                    $this->orderFileService->transitionWithValues($positionId, PositionState::MOVE_PREFIX . $to, $note, Context::createDefaultContext(), ['moveId' => $moveId]);
                }

                return;
            }
        }
        throw new \DomainException('Diese Station zeigt Positionen nach ihrem Stand; dorthin lässt sich nicht verschieben.');
    }

    /**
     * Rückgängig je Position (5.34.6): über denselben Eigentümer mit `getUndoOfMoveId()`, sonst über `previousState`/`previousHold`.
     *
     * @param array<string, mixed> $move
     * @param array<string, mixed> $execution
     */
    private function undoPosition(array $move, array $execution, string $undoId, Context $context, string $note = 'Verschiebung rückgängig gemacht'): void
    {
        $positionId = (string) $move['positionId'];
        [, $entry] = $this->paths->entry($positionId, $context);
        $position = $entry['position'];
        $current = PathRules::currentStep($entry['path']);
        $targetKey = 'station:' . ($move['fromStationId'] ?? '');
        $plugin = (string) ($execution['plugin'] ?? 'ordo');
        $fromStation = $move['fromStationId'] !== null ? $this->station($move['fromStationId']) : null;
        $toStation = $move['toStationId'] !== null ? $this->station($move['toStationId']) : null;
        $system = Context::createDefaultContext();
        $previous = \is_string($execution['previousState'] ?? null) ? $execution['previousState'] : null;

        switch ($execution['kind'] ?? null) {
            case MoveRules::KIND_MOVE:
            case MoveRules::KIND_BACK:
                if ($plugin !== 'ordo') {
                    $this->paths->executeAtOwner($this->executeEvent((string) $execution['kind'], $plugin, (string) ($current['key'] ?? ''), $targetKey, $note, $position,
                        $undoId, $fromStation, $toStation, $move['id'], $context));
                } elseif ($previous !== null && $position['state'] !== $previous) {
                    $this->orderFileService->transitionWithValues($positionId, PositionState::MOVE_PREFIX . $previous, $note, $system, ['moveId' => $undoId]);
                }
                // genau wiederherstellen (5.34.6): „Weg verlassen“ nur, wenn die Verschiebung es gesetzt hat und es vorher nicht stand;
                // bei fremden Eigentümern stellt der Eigentümer den Weg wieder her, das Ordo-Kennzeichen setzt Ordo selbst zurück
                if (!empty($execution['leftPath']) && empty($execution['previousOffPath'])) {
                    $this->paths->returnToPath((string) $this->paths->ordoOrderIdOf($positionId), $positionId, 'undo', $note, $undoId, $context);
                }
                break;
            case MoveRules::KIND_ARTWORK:
            case MoveRules::KIND_RELOCATE:
                if ($plugin !== 'ordo') {
                    $this->paths->executeAtOwner($this->executeEvent('relocate', $plugin, (string) ($current['key'] ?? ''), $targetKey, $note, $position,
                        $undoId, $fromStation, $toStation, $move['id'], $context));
                }
                $this->restore($positionId, $position, $previous, $execution['previousHold'] ?? null, $note, $undoId);
                break;
            case MoveRules::KIND_SERVICE:
                if ($plugin !== 'ordo') {
                    $this->paths->executeAtOwner($this->executeEvent('relocate', $plugin, (string) ($current['key'] ?? ''), $targetKey, $note, $position,
                        $undoId, $fromStation, $toStation, $move['id'], $context));
                }
                if ($position['state'] === PositionState::ON_HOLD && ($position['holdByMoveId'] ?? null) === $move['id'] && $previous !== null) {
                    $this->paths->resumeTo($positionId, $previous, $note, $system);
                }
                $this->closeTask($execution['taskId'] ?? null, 'Rückgängig gemacht');
                break;
            default:
                throw new \DomainException('Diese Verschiebung lässt sich nicht rückgängig machen.');
        }
    }

    /** Status vor der Verschiebung wiederherstellen (ein älterer Halt wird wieder gesetzt). */
    private function restore(string $positionId, array $position, ?string $previous, mixed $previousHold, string $note, string $moveId): void
    {
        $system = Context::createDefaultContext();
        if ($previous !== null && PathRules::effectiveState($position) !== $previous && $position['state'] !== $previous) {
            $this->orderFileService->transitionWithValues($positionId, PositionState::MOVE_PREFIX . $previous, $note, $system, ['moveId' => $moveId]);
        }
        if (\is_string($previousHold)) {
            $state = $this->orderFileService->position($positionId, $system)->getStateMachineState()?->getTechnicalName();
            if ($state !== PositionState::ON_HOLD) {
                $this->orderFileService->transitionWithValues($positionId, 'hold', $previousHold !== '' ? $previousHold : 'Weiter angehalten (Halt vor der Verschiebung)', $system, ['moveId' => $moveId]);
            }
        }
    }

    /** Halt aus einer Verschiebung lösen (Status vor dem Halt, wie `resume`) und deren Aufgabe `returned` erledigen. */
    /**
     * „Lieferant wechseln“ an einer Position, die eine Verschiebung angehalten hat (1.52.1): Halt lösen (zurück auf den Stand davor,
     * Verschiebung schließen, Aufgabe `returned` erledigen), damit der Wechsel greift. `$changeable` = erlaubte Stände davor (sonst
     * DomainException, nichts geändert). Andere Halte bleiben unberührt. Gibt true zurück, wenn ein Halt gelöst wurde.
     *
     * @param list<string>|null $changeable
     */
    public function releaseHoldForReroute(string $positionId, ?array $changeable, string $reason): bool
    {
        $positionId = strtolower($positionId);
        $ordoOrderId = $this->paths->ordoOrderIdOf($positionId);
        $loaded = $ordoOrderId !== null ? $this->paths->load($ordoOrderId, Context::createDefaultContext()) : null;
        $position = $loaded['positions'][$positionId]['position'] ?? $loaded['positions'][$positionId] ?? null;
        $holdMoveId = \is_array($position) ? ($position['holdByMoveId'] ?? null) : null;
        if (!\is_string($holdMoveId) || ($position['state'] ?? null) !== PositionState::ON_HOLD) {
            return false;
        }
        $held = $this->paths->heldFrom($ordoOrderId)[$positionId] ?? null;
        if ($changeable !== null && ($held === null || !\in_array($held, $changeable, true))) {
            throw new \DomainException('Die Position ist schon beim Lieferanten bestellt bzw. in Produktion. Lieferant wechseln geht jetzt nur noch über „Stornieren und Lieferant wechseln“.');
        }
        $this->releaseMoveHold($positionId, $holdMoveId, $reason);

        return true;
    }

    private function releaseMoveHold(string $positionId, string $holdMoveId, string $reason): void
    {
        $system = Context::createDefaultContext();
        $held = $this->paths->heldFrom($this->paths->ordoOrderIdOf($positionId))[$positionId] ?? null;
        $state = $this->orderFileService->position($positionId, $system)->getStateMachineState()?->getTechnicalName();
        if ($state === PositionState::ON_HOLD && $held !== null) {
            // gehört zur Verschiebung (5.34.14, Bedingung Umgebung 25.12.): kein Flow, beendet das Einfrieren nicht – auch nicht, wenn der
            // Stand davor schon der eingefrorene war; das Einfrieren endet erst auf dem Regelweg
            $this->paths->resumeTo($positionId, $held, $reason, $system, ['moveId' => $holdMoveId]);
        }
        $this->paths->setHoldByMove($positionId, null);
        $old = $this->info->find($holdMoveId);
        $this->closeTask($old['execution']['taskId'] ?? null, $reason);
    }

    // ----------------------------------------------------------------------------------------------------------------------------
    // Bestellungen (5.34.7)

    /**
     * @param array<string, ?string> $orders angefragte ID => ordoOrderId (null = keine Akte)
     *
     * @return list<array<string, mixed>>
     */
    private function moveOrders(array $orders, array $station, ?string $reasonId, ?string $text, ?string $workspaceId, string $batchId, Context $context, ?string $fromStationId = null): array
    {
        $computed = $this->computeOrder($workspaceId, $context, $fromStationId);
        $target = MoveRules::find($computed['targets'], $station['id']);
        if ($target === null) {
            self::rejectRerouted($computed['targets'], $station['id']);
            throw new MissingPrivilegeException([OrdoAcl::MOVE]);
        }
        if (!$target['enabled']) {
            throw new \DomainException($target['blocked']['text'] ?? MoveRules::TEXTS['not_accepted']);
        }
        $reason = MoveRules::reasonFor($reasonId, $this->reasons(), array_column($computed['sources'], 'id'));
        $workspace = $this->base($context)['workspacesById'][$target['workspaceId']] ?? throw new \DomainException('Diesen Arbeitsplatz gibt es nicht mehr.');
        $source = $computed['source'] ?? ['workspaceId' => null, 'workspaceName' => null, 'stationId' => null, 'stationName' => null];
        $results = [];
        foreach ($orders as $requested => $ordoOrderId) {
            $key = $ordoOrderId === null || $ordoOrderId !== $requested ? ['orderId' => $requested] : [];
            if ($ordoOrderId === null) {
                $results[] = $key + ['ok' => false, 'error' => 'Zu dieser Bestellung gibt es keine Akte.'];
                continue;
            }
            try {
                $moveId = $this->moveOrder($ordoOrderId, $station, $workspace, $source, $reason, $text, $batchId, null, $context);
                $results[] = ['ordoOrderId' => $ordoOrderId] + $key + ['ok' => true, 'moveId' => $moveId];
            } catch (\DomainException $e) {
                $results[] = ['ordoOrderId' => $ordoOrderId] + $key + ['ok' => false, 'error' => $e->getMessage()];
            }
        }

        return $results;
    }

    /** Bestellung als Aufgabe `moved` an den Ziel-Arbeitsplatz; frühere offene Verschiebungen der Bestellung werden geschlossen. */
    private function moveOrder(string $ordoOrderId, array $station, array $workspace, array $source, ?array $reason, ?string $text, string $batchId, ?string $returnOf, Context $context): string
    {
        $moveId = Uuid::randomHex();
        $locale = $this->locale($context);
        $reasonLabel = $reason !== null ? MoveRules::label($reason['label'], $locale) : null;
        $actor = $this->orderFileService->actor($context);
        $note = 'Verschoben an ' . $station['name'] . ($actor['name'] !== null ? ' von ' . $actor['name'] : '')
            . (($reasonLabel ?? $text) !== null ? ': ' . implode(' – ', array_filter([$reasonLabel, $text])) : '');
        $section = $this->base($context)['stationsById'][$station['id']]['typeSection'] ?? null;

        $this->connection->beginTransaction();
        try {
            foreach ($this->connection->fetchAllAssociative(
                MoveInfoService::SELECT . " WHERE m.`ordo_order_id` = :id AND m.`level` = 'order' AND m.`state` IN ('open', 'started')",
                ['id' => Uuid::fromHexToBytes($ordoOrderId)],
            ) as $row) {
                $old = MoveInfoService::row($row);
                $this->closeTask($old['execution']['taskId'] ?? null, 'Weiter verschoben an ' . $station['name']);
                $this->setState($old['id'], 'closed');
            }
            $taskId = $this->tasks->createManual(TaskRules::MOVED, $ordoOrderId, null, ['area' => self::TASK_AREAS[$section] ?? 'service', 'workspaceId' => $workspace['id']], [
                'moveId' => $moveId, 'fromWorkspaceName' => $source['workspaceName'] ?? null, 'userName' => $actor['name'], 'reason' => $reasonLabel, 'text' => $text,
                'toStationId' => $station['id'],
            ], $note, $context);
            $this->insert($moveId, [
                'batchId' => $batchId, 'level' => 'order', 'ordoOrderId' => $ordoOrderId, 'orderId' => $this->orderIdOf($ordoOrderId), 'positionId' => null,
                'from' => $source, 'to' => ['workspaceId' => $workspace['id'], 'workspaceName' => $workspace['name'], 'stationId' => $station['id'], 'stationName' => $station['name']],
                'reason' => $reason !== null ? ['id' => $reason['id'], 'label' => $reasonLabel] : null, 'text' => $text, 'state' => 'open',
                'execution' => ['kind' => MoveRules::KIND_TASK, 'taskId' => $taskId, 'target' => 'station:' . $station['id']], 'undoOfMoveId' => null, 'returnOfMoveId' => $returnOf,
            ], $context);
            $this->orderFileService->log($ordoOrderId, $returnOf !== null ? 'move_returned' : 'path_moved', $note, [
                'action' => 'move', 'level' => 'order', 'moveId' => $moveId, 'returnOfMoveId' => $returnOf, 'taskId' => $taskId, 'toStationId' => $station['id'],
                'toWorkspaceId' => $workspace['id'], 'eventId' => $moveId,
            ], $context);
            $this->connection->commit();
        } catch (\Throwable $e) {
            $this->connection->rollBack();
            throw $e;
        }
        $this->event($moveId, $context);

        return $moveId;
    }

    // ----------------------------------------------------------------------------------------------------------------------------
    // Hilfen

    /** @return array<string, mixed> Benutzer, Arbeitsplätze, Regeln, Stationen (einmal je Anfrage) */
    private function base(Context $context): array
    {
        if ($this->base !== null && $this->base['context'] === $context) {
            return $this->base;
        }
        $source = $context->getSource();
        $chef = MoveInfoService::isChef($context);
        $workspaces = $this->stations->activeWorkspaces();
        $byId = array_column($workspaces, null, 'id');
        $editIds = [];
        if (!$chef) {
            foreach ($this->stations->mine($context)['workspaces'] ?? [] as $workspace) {
                if (($workspace['mode'] ?? null) === WorkspaceRoleDefinition::MODE_EDIT) {
                    $editIds[] = $workspace['id'];
                }
            }
        }
        $stations = [];
        foreach ($this->stations->stations() as $station) {
            if (!empty($station['hidden'])) {
                continue;
            }
            $type = $this->types->type((string) $station['typeKey']);
            $stations[] = [
                'id' => $station['id'], 'name' => (string) $station['name'], 'typeKey' => (string) $station['typeKey'], 'plugin' => $station['plugin'],
                'kind' => $station['kind'], 'position' => (int) $station['position'], 'config' => $station['config'],
                'available' => $type !== null, 'acceptsMove' => (bool) ($type['acceptsMove'] ?? false), 'typeSection' => $type['section'] ?? null,
            ];
        }
        $rules = array_map(static fn (array $row): array => [
            'fromWorkspaceId' => $row['fromWorkspaceId'], 'toWorkspaceId' => $row['toWorkspaceId'], 'scope' => $row['scope'],
            'stationIds' => \is_string($row['stationIds']) ? (json_decode($row['stationIds'], true) ?: []) : null,
        ], $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`from_workspace_id`)) AS `fromWorkspaceId`, LOWER(HEX(`to_workspace_id`)) AS `toWorkspaceId`, `scope`, `station_ids` AS `stationIds` FROM `ld_ordo_move_rule`',
        ));

        return $this->base = [
            'context' => $context,
            'chef' => $chef,
            'editor' => $chef || ($source instanceof AdminApiSource && $source->isAllowed(OrdoAcl::EDITOR)),
            'workspaces' => $workspaces,
            'workspacesById' => $byId,
            'editWorkspaces' => $chef ? $workspaces : array_values(array_filter($workspaces, static fn (array $workspace): bool => \in_array($workspace['id'], $editIds, true))),
            'stations' => $stations,
            'stationsById' => array_column($stations, null, 'id'),
            'rules' => $rules,
            'waiting' => [],
        ];
    }

    /**
     * 1.53.3: Lieferanten-Stationen sind kein Ziel mehr; `POST /move` lehnt sie weiter mit dem Hinweis ab (400 statt 403).
     *
     * @param array<string, mixed> $targets
     */
    private static function rejectRerouted(array $targets, string $stationId): void
    {
        if (\in_array($stationId, (array) ($targets['_rerouted'] ?? []), true)) {
            throw new \DomainException(MoveRules::HINTS[MoveRules::KIND_REROUTE]);
        }
    }

    /**
     * Vereinigung der Wege aller Positionen der Bestellungen (1.53.3, `more` bei `level = order`).
     *
     * @param array<string, ?string> $orders angefragte ID => ordoOrderId
     *
     * @return list<string>
     */
    private function orderPathStations(array $orders, Context $context): array
    {
        $ids = [];
        foreach (array_unique(array_filter($orders)) as $ordoOrderId) {
            foreach ($this->load((string) $ordoOrderId, $context)['positions'] ?? [] as $entry) {
                array_push($ids, ...MoveRules::pathStationIds((array) ($entry['path'] ?? [])));
            }
        }

        return array_values(array_unique($ids));
    }

    /** @return array{0: string, 1: array<string, mixed>} [ordoOrderId, geladene Akte] */
    private function loaded(string $positionId, Context $context): array
    {
        $positionId = strtolower($positionId);
        $ordoOrderId = !Uuid::isValid($positionId) ? null
            : ($this->reading !== null && \array_key_exists($positionId, $this->reading['orderOf']) ? $this->reading['orderOf'][$positionId] : $this->paths->ordoOrderIdOf($positionId));
        $loaded = $ordoOrderId !== null ? $this->load($ordoOrderId, $context) : null;
        if ($loaded === null || !isset($loaded['positions'][$positionId])) {
            throw new \OutOfBoundsException();
        }

        return [$ordoOrderId, $loaded];
    }

    /** PathService::load(), während reading() je Akte nur einmal (Mehrfachauswahl aus einer Bestellung: vorher je Position neu). */
    private function load(string $ordoOrderId, Context $context): ?array
    {
        if ($this->reading === null) {
            return $this->paths->load($ordoOrderId, $context);
        }
        if (!\array_key_exists($ordoOrderId, $this->reading['loads'])) {
            $this->reading['loads'][$ordoOrderId] = $this->paths->load($ordoOrderId, $context);
        }

        return $this->reading['loads'][$ordoOrderId];
    }

    /**
     * Nur lesende Abläufe (Ziele rechnen, Vorabprüfung von `POST /move`): Akten, Gründe und bei StationService Stationen/Arbeitsplätze
     * je Anfrage nur einmal lesen (1.53.6). Danach wieder frisch.
     *
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    private function reading(callable $callback): mixed
    {
        if ($this->reading !== null) {
            return $callback();
        }
        $this->reading = ['loads' => [], 'orderOf' => [], 'reasons' => null];
        try {
            return $this->stations->remember($callback);
        } finally {
            $this->reading = null;
        }
    }

    /**
     * Akte je Position für alle angefragten Positionen in einer Abfrage (statt einer je Position), nur während reading().
     *
     * @param list<string> $positionIds
     */
    private function prefetchOrders(array $positionIds): void
    {
        $ids = array_values(array_filter($positionIds, static fn (string $id): bool => Uuid::isValid($id)));
        if ($this->reading === null || $ids === []) {
            return;
        }
        $found = $this->connection->fetchAllKeyValue(
            'SELECT LOWER(HEX(`id`)), LOWER(HEX(`ordo_order_id`)) FROM `ld_ordo_position` WHERE `id` IN (:ids)',
            ['ids' => Uuid::fromHexToBytesList($ids)],
            ['ids' => ArrayParameterType::BINARY],
        );
        foreach ($ids as $id) {
            $this->reading['orderOf'][$id] = \is_string($found[$id] ?? null) ? $found[$id] : null;
        }
    }

    /** @return array<string, mixed>|null aktive, nicht ausgeblendete Station mit Typ-Angaben */
    private function station(string $stationId): ?array
    {
        $station = $this->stations->stationById($stationId);
        if ($station === null || !$station['active']) {
            return null;
        }
        $type = $this->types->type((string) $station['typeKey']);

        return ['id' => $station['id'], 'typeKey' => (string) $station['typeKey'], 'plugin' => $station['plugin'], 'name' => (string) $station['name'],
            'config' => StationService::withoutCostRate($station, false)['config'] ?? [], 'section' => $type['section'] ?? null];
    }

    private function executeEvent(string $action, string $plugin, string $stepKey, string $targetKey, string $reason, array $position, string $moveId,
        ?array $targetStation, ?array $fromStation, ?string $undoOf, Context $context): PositionPathExecuteEvent
    {
        $actor = $this->orderFileService->actor($context);

        return new PositionPathExecuteEvent($action, $plugin, $stepKey, $targetKey, $reason, ['userId' => $actor['id'], 'userName' => $actor['name']],
            PathService::eventPosition($position), $moveId, $context, $targetStation, $fromStation, $moveId, $undoOf);
    }

    /** @param list<string> $stationIds */
    private function waiting(array $stationIds, Context $context): array
    {
        // 1.53.6: je Anfrage und Station nur einmal zählen (Mehrfachauswahl fragte die Zähler aller Plugins je Position neu), dazu
        // WAITING_TTL Sekunden je Benutzer und Sprache im Cache
        $this->base($context);
        $known = $this->base['waiting'];
        $item = null;
        if ($known === [] && $this->cache !== null) {
            try {
                $item = $this->cache->getItem($this->waitingKey($context));
                $known = $item->isHit() && \is_array($item->get()) ? $item->get() : [];
            } catch (\Throwable $e) {
                $this->logger->warning('Ordo: Zähler der Ziele nicht im Cache lesbar', ['exception' => $e->getMessage()]);
                $item = null;
            }
        }
        $stations = [];
        foreach ($stationIds as $id) {
            $station = $this->base['stationsById'][$id] ?? null;
            if ($station !== null && !\array_key_exists($id, $known)) {
                $stations[$id] = $station;
            }
        }
        if ($stations !== []) {
            try {
                $counted = array_map(static fn (array $numbers): ?int => $numbers['todo'], $this->counts->countStations($stations, $context));
            } catch (\Throwable $e) {
                $this->logger->warning('Ordo: Zähler der Ziele nicht lesbar', ['exception' => $e->getMessage()]);
                $counted = [];
            }
            foreach (array_keys($stations) as $id) {
                $known[$id] = \array_key_exists($id, $counted) ? $counted[$id] : self::NOT_COUNTED;
            }
            if ($this->cache !== null) {
                try {
                    $item ??= $this->cache->getItem($this->waitingKey($context));
                    $item->set($known)->expiresAfter(self::WAITING_TTL);
                    if (method_exists($item, 'tag')) {
                        $item->tag(self::WAITING_TAG);
                    }
                    $this->cache->save($item);
                } catch (\Throwable $e) {
                    $this->logger->warning('Ordo: Zähler der Ziele nicht im Cache speicherbar', ['exception' => $e->getMessage()]);
                }
            }
        }
        $this->base['waiting'] = $known;
        $result = [];
        foreach ($stationIds as $id) {
            if (\array_key_exists($id, $known) && $known[$id] !== self::NOT_COUNTED) {
                $result[$id] = $known[$id];
            }
        }

        return $result;
    }

    /** Cache-Schlüssel der Zähler: je Benutzer (Rechte entscheiden, was andere Plugins zählen) und Sprache */
    private function waitingKey(Context $context): string
    {
        $source = $context->getSource();
        $user = $source instanceof AdminApiSource ? ($source->getUserId() ?? ($source->isAdmin() ? 'admin' : 'integration')) : 'system';

        return 'ld_ordo_move_waiting_' . hash('xxh3', $user . '|' . ($this->base($context)['chef'] ? 'c' : '') . '|' . $context->getLanguageId());
    }

    /** Nach einer eigenen Verschiebung (auch Rückgängig, Zurück an Absender) zählen alle neu, die das Fenster öffnen. */
    private function forgetWaiting(): void
    {
        if ($this->base !== null) {
            $this->base['waiting'] = [];
        }
        try {
            $this->cache?->invalidateTags([self::WAITING_TAG]);
        } catch (\Throwable $e) {
            $this->logger->warning('Ordo: Zähler der Ziele nicht aus dem Cache entfernbar', ['exception' => $e->getMessage()]);
        }
    }

    /** @var array<string, bool> */
    private array $cleared = [];

    private function paymentCleared(string $orderId): bool
    {
        try {
            return $this->cleared[$orderId] ??= (bool) ($this->clearance->evaluate($orderId)['cleared'] ?? true);
        } catch (\Throwable) {
            return true;
        }
    }

    /** @return list<array<string, mixed>> alle Gründe */
    private function reasons(): array
    {
        if ($this->reading !== null) {
            return $this->reading['reasons'] ??= $this->readReasons();
        }

        return $this->readReasons();
    }

    /** @return list<array<string, mixed>> */
    private function readReasons(): array
    {
        return array_map(static fn (array $row): array => [
            'id' => $row['id'], 'label' => json_decode((string) $row['label'], true) ?: [], 'active' => (bool) $row['active'], 'position' => (int) $row['position'],
            'workspaceIds' => \is_string($row['workspaceIds']) ? array_values((array) json_decode($row['workspaceIds'], true)) : null,
        ], $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`id`)) AS `id`, `label`, `active`, `position`, `workspace_ids` AS `workspaceIds` FROM `ld_ordo_move_reason`',
        ));
    }

    /**
     * @param list<array<string, mixed>> $reasons
     *
     * @return list<array{id: string, label: string}>
     */
    private function reasonAnswer(array $reasons, Context $context): array
    {
        $locale = $this->locale($context);

        return array_map(static fn (array $reason): array => ['id' => $reason['id'], 'label' => MoveRules::label($reason['label'], $locale)], $reasons);
    }

    private function locale(Context $context): string
    {
        return $this->locales[$context->getLanguageId()] ??= $this->readLocale($context);
    }

    private function readLocale(Context $context): string
    {
        try {
            $code = $this->connection->fetchOne('SELECT lo.`code` FROM `language` la JOIN `locale` lo ON lo.`id` = la.`locale_id` WHERE la.`id` = :id',
                ['id' => Uuid::fromHexToBytes($context->getLanguageId())]);
        } catch (\Throwable) {
            $code = false;
        }

        return $code === 'en-GB' ? 'en-GB' : 'de-DE';
    }

    /** Frühere offene bzw. begonnene Verschiebungen der Position schließen (Position verlässt die Zielstation, 5.34.4). */
    private function closeOpen(string $positionId): void
    {
        $this->connection->executeStatement(
            "UPDATE `ld_ordo_move` SET `state` = 'closed', `closed_at` = :now, `updated_at` = :now WHERE `position_id` = :id AND `level` = 'position' AND `state` IN ('open', 'started')",
            ['id' => Uuid::fromHexToBytes($positionId), 'now' => self::now()],
        );
    }

    private function setState(string $moveId, string $state): void
    {
        $this->connection->executeStatement(
            'UPDATE `ld_ordo_move` SET `state` = :state, `closed_at` = COALESCE(`closed_at`, :now), `updated_at` = :now WHERE `id` = :id',
            ['state' => $state, 'id' => Uuid::fromHexToBytes($moveId), 'now' => self::now()],
        );
    }

    private function closeTask(mixed $taskId, string $reason): void
    {
        if (!\is_string($taskId) || !Uuid::isValid($taskId)) {
            return;
        }
        $row = $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(`id`)) AS `id`, `type`, LOWER(HEX(`ordo_order_id`)) AS `ordoOrderId`, LOWER(HEX(`position_id`)) AS `positionId`, `status`
             FROM `ld_ordo_task` WHERE `id` = :id',
            ['id' => Uuid::fromHexToBytes($taskId)],
        );
        if ($row !== false && $row['status'] === TaskRules::STATUS_OPEN) {
            $this->tasks->closeRow(['id' => $row['id'], 'type' => $row['type'], 'ordoOrderId' => $row['ordoOrderId'], 'positionId' => $row['positionId'] ?: null], $reason);
        }
    }

    /** @param array<string, mixed> $data */
    private function insert(string $moveId, array $data, Context $context): void
    {
        $actor = $this->orderFileService->actor($context);
        $bytes = static fn (mixed $id): ?string => \is_string($id) && Uuid::isValid($id) ? Uuid::fromHexToBytes(strtolower($id)) : null;
        $name = static fn (mixed $value): ?string => \is_string($value) && $value !== '' ? mb_substr($value, 0, 80) : null;
        $this->connection->insert('ld_ordo_move', [
            'id' => Uuid::fromHexToBytes($moveId),
            'batch_id' => Uuid::fromHexToBytes($data['batchId']),
            'level' => $data['level'],
            // 1.53.7: Art der Verschiebung (`fetch` = „Zu mir holen“); Rückgängig und Rückgaben sind `move`
            'kind' => ($data['kind'] ?? null) === MoveRules::MOVE_KIND_FETCH ? MoveRules::MOVE_KIND_FETCH : MoveRules::MOVE_KIND_MOVE,
            'ordo_order_id' => Uuid::fromHexToBytes($data['ordoOrderId']),
            'order_id' => $bytes($data['orderId']),
            'position_id' => $bytes($data['positionId']),
            'from_workspace_id' => $bytes($data['from']['workspaceId'] ?? null),
            'from_workspace_name' => $name($data['from']['workspaceName'] ?? null),
            'from_station_id' => $bytes($data['from']['stationId'] ?? null),
            'from_station_name' => $name($data['from']['stationName'] ?? null),
            'to_workspace_id' => $bytes($data['to']['workspaceId'] ?? null),
            'to_workspace_name' => $name($data['to']['workspaceName'] ?? null),
            'to_station_id' => $bytes($data['to']['stationId'] ?? null),
            'to_station_name' => $name($data['to']['stationName'] ?? null),
            'reason_id' => $bytes($data['reason']['id'] ?? null),
            'reason_label' => isset($data['reason']['label']) ? mb_substr((string) $data['reason']['label'], 0, 255) : null,
            'text' => $data['text'],
            'user_id' => $bytes($actor['id']),
            'user_name' => $actor['name'] !== null ? mb_substr($actor['name'], 0, 255) : null,
            'state' => $data['state'],
            'execution' => json_encode($data['execution'], \JSON_UNESCAPED_UNICODE),
            'undo_of_move_id' => $bytes($data['undoOfMoveId']),
            'return_of_move_id' => $bytes($data['returnOfMoveId']),
            'closed_at' => $data['state'] === 'closed' ? self::now() : null,
            'created_at' => self::now(),
        ]);
    }

    /** Flow-Ereignis `ordo.position.moved` (5.34.9), nach dem Speichern; Fehler brechen nichts ab. */
    private function event(string $moveId, Context $context): void
    {
        $this->forgetWaiting();
        try {
            $move = $this->info->find($moveId);
            if ($move === null || $move['orderId'] === null) {
                return;
            }
            $lineItemId = $move['positionId'] !== null ? $this->connection->fetchOne('SELECT LOWER(HEX(`order_line_item_id`)) FROM `ld_ordo_position` WHERE `id` = :id',
                ['id' => Uuid::fromHexToBytes($move['positionId'])]) : null;
            $toStation = $move['toStationId'] !== null ? $this->stations->stationById($move['toStationId']) : null;
            $this->paths->dispatch(new PositionMovedEvent([
                'moveId' => $move['id'], 'batchId' => $move['batchId'],
                'kind' => $move['undoOfMoveId'] !== null ? 'undo' : ($move['returnOfMoveId'] !== null ? 'return'
                    : (($move['kind'] ?? null) === MoveRules::MOVE_KIND_FETCH ? MoveRules::MOVE_KIND_FETCH : 'move')),
                'undoOfMoveId' => $move['undoOfMoveId'], 'returnOfMoveId' => $move['returnOfMoveId'], 'level' => $move['level'],
                'positionId' => $move['positionId'], 'lineItemId' => \is_string($lineItemId) ? $lineItemId : null, 'orderId' => $move['orderId'],
                'fromWorkspaceId' => $move['fromWorkspaceId'], 'fromStationId' => $move['fromStationId'],
                'toWorkspaceId' => $move['toWorkspaceId'], 'toStationId' => $move['toStationId'],
                'toSection' => $toStation !== null ? ($this->types->type((string) $toStation['typeKey'])['section'] ?? null) : null,
                'toPlugin' => $toStation['plugin'] ?? null,
                'reason' => $move['reasonLabel'], 'text' => $move['text'], 'actor' => $this->orderFileService->userName($context) ?? 'system', 'eventId' => $move['id'],
                // 1.53.7 (5.34.15): wer verschoben bzw. geholt hat, für die Station, an der die Position vorher lag
                'byUserName' => $move['userName'],
            ], $context));
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Ereignis ordo.position.moved fehlgeschlagen', ['moveId' => $moveId, 'exception' => $e->getMessage()]);
        }
    }

    private function orderIdOf(string $ordoOrderId): ?string
    {
        $id = $this->connection->fetchOne('SELECT LOWER(HEX(`order_id`)) FROM `ld_ordo_order` WHERE `id` = :id', ['id' => Uuid::fromHexToBytes($ordoOrderId)]);

        return \is_string($id) ? $id : null;
    }

    /**
     * Bestellungen aus `ordoOrderIds[]` bzw. `orderIds[]` (5.34.7): angefragte ID => ordoOrderId (null ohne Akte).
     *
     * @param array<string, mixed> $input
     *
     * @return array<string, ?string>
     */
    private function orderIds(array $input): array
    {
        $result = [];
        foreach ((array) ($input['ordoOrderIds'] ?? []) as $id) {
            $id = self::id($id);
            if ($id !== null) {
                $result[$id] = $this->connection->fetchOne('SELECT 1 FROM `ld_ordo_order` WHERE `id` = :id', ['id' => Uuid::fromHexToBytes($id)]) !== false ? $id : null;
            }
        }
        foreach ((array) ($input['orderIds'] ?? []) as $id) {
            $id = self::id($id);
            if ($id !== null) {
                $found = $this->connection->fetchOne('SELECT LOWER(HEX(`id`)) FROM `ld_ordo_order` WHERE `order_id` = :id ORDER BY `created_at` LIMIT 1', ['id' => Uuid::fromHexToBytes($id)]);
                $result[$id] = \is_string($found) ? $found : null;
            }
        }
        if ($result === [] || \count($result) > self::MAX_POSITIONS) {
            throw new \DomainException('Bitte 1 bis ' . self::MAX_POSITIONS . ' Bestellungen wählen.');
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return list<string>
     */
    private static function positionIds(array $input): array
    {
        $ids = array_values(array_unique(array_filter(array_map([self::class, 'id'], (array) ($input['positionIds'] ?? [])))));
        if ($ids === [] || \count($ids) > self::MAX_POSITIONS) {
            throw new \DomainException('Bitte 1 bis ' . self::MAX_POSITIONS . ' Positionen wählen.');
        }

        return $ids;
    }

    /** Recht `ld_ordo.move`; Chef und Shop-Admin immer (5.34.8). */
    public static function requireMove(Context $context): void
    {
        OrdoAcl::requireAny($context, [OrdoAcl::MOVE, OrdoAcl::CHEF]);
    }

    /** Wie requireMove(), ohne Ausnahme. */
    public static function mayMove(Context $context): bool
    {
        try {
            self::requireMove($context);
        } catch (MissingPrivilegeException) {
            return false;
        }

        return true;
    }

    private static function id(mixed $value): ?string
    {
        return \is_string($value) && Uuid::isValid($value) ? strtolower($value) : null;
    }

    private static function now(): string
    {
        return (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT);
    }
}
