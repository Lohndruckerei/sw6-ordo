<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Path;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Core\Ordo\Deviation\DeviationInfoService;
use Lohndruckerei\Ordo\Core\Ordo\Move\MoveInfoService;
use Lohndruckerei\Ordo\Core\Ordo\Station\StationService;
use Lohndruckerei\Ordo\Core\Ordo\Station\StationTypeRegistry;
use Lohndruckerei\Ordo\Event\ArtworkRequestEvent;
use Lohndruckerei\Ordo\Event\GoodsReceivedEvent;
use Lohndruckerei\Ordo\Event\OrdoPathFlowEvent;
use Lohndruckerei\Ordo\Event\PathActionEvent;
use Lohndruckerei\Ordo\Event\PathLeftEvent;
use Lohndruckerei\Ordo\Event\PathReturnedEvent;
use Lohndruckerei\Ordo\Event\ProblemReportedEvent;
use Lohndruckerei\Ordo\Event\StepSkippedEvent;
use Lohndruckerei\Ordo\Service\ArtworkGate;
use Lohndruckerei\Ordo\Service\AssignmentService;
use Lohndruckerei\Ordo\Service\OrderFileService;
use Lohndruckerei\Ordo\Service\OrdoAcl;
use Lohndruckerei\Ordo\Service\PositionState;
use Lohndruckerei\Ordo\Service\TaskRules;
use Lohndruckerei\Ordo\Service\TaskService;
use Psr\Log\LoggerInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Api\Exception\MissingPrivilegeException;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * Auftragsweg, Knöpfe und Ausführung (Vertrag 1.22, admin-api.md 5.13): setzt den Weg je Akte aus Ordo-Status und den Meldungen
 * der Fach-Plugins zusammen (`ordo.position_path.collect`), leitet die Knöpfe ab (PathRules), prüft Rechte und Regeln beim
 * Ausführen erneut, lässt den Eigentümer des Schritts ausführen (`ordo.position_path.execute`), protokolliert und meldet.
 * Fehler für den Benutzer als \DomainException (400), unbekannte IDs als \OutOfBoundsException (404).
 */
class PathService
{
    public const MAX_REASON = 500;

    public function __construct(
        private readonly Connection $connection,
        private readonly OrderFileService $orderFileService,
        private readonly TaskService $taskService,
        private readonly AssignmentService $assignmentService,
        private readonly StationService $stationService,
        private readonly StationTypeRegistry $types,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly LoggerInterface $logger,
        // ab 1.52 (5.34.4): Kennzeichen `moveIn` je Position im Weg
        private readonly ?MoveInfoService $moveInfo = null,
        // ab 1.53 (5.35.3): Kennzeichen `deviation` je Position im Weg
        private readonly ?DeviationInfoService $deviationInfo = null,
    ) {
    }

    /**
     * `GET /order/{ordoOrderId}/path`: Weg aller Positionen; null, wenn die Akte fehlt.
     *
     * @return array{positions: array<string, array<string, mixed>>}|null
     */
    public function path(string $ordoOrderId, Context $context): ?array
    {
        $loaded = $this->load($ordoOrderId, $context);
        if ($loaded === null) {
            return null;
        }

        $moveIn = $this->moveInfo?->moveIn(array_keys($loaded['positions']), $context) ?? [];
        $frozen = $this->moveInfo?->frozen(array_keys($loaded['positions']), $context) ?? [];
        $deviations = $this->deviationInfo?->flags(array_map('strval', array_keys($loaded['positions']))) ?? [];

        // ab 1.52 (5.34.4): `moveIn` je Position (null ohne offene Verschiebung); 5.34.14: `customerFreeze` („Kunde sieht: <label>“)
        return ['positions' => array_map(static fn (array $entry): array => $entry['path'] + [
            'moveIn' => $moveIn[$entry['position']['positionId']] ?? null,
            'customerFreeze' => $frozen[$entry['position']['positionId']] ?? null,
            // ab 1.53 (5.35.3): {count, open} bzw. null ohne Abweichung
            'deviation' => $deviations[$entry['position']['positionId']] ?? null,
        ], $loaded['positions'])];
    }

    /**
     * `GET /order/{ordoOrderId}/actions`: Knöpfe je Position (eine Anfrage für die ganze Akte); null, wenn die Akte fehlt.
     *
     * @return array{positions: array<string, array{canEdit: bool, actions: list<array<string, mixed>>}>}|null
     */
    public function actions(string $ordoOrderId, Context $context): ?array
    {
        $loaded = $this->load($ordoOrderId, $context);

        return $loaded === null ? null : $this->actionsFor($loaded, $context);
    }

    /**
     * Knöpfe je Position einer schon geladenen Akte (load()); PathController ergänzt damit `canMove` (1.53.5), ohne neu zu laden.
     *
     * @param array{positions: array<string, array{position: array<string, mixed>, path: array<string, mixed>}>} $loaded
     *
     * @return array{positions: array<string, array{canEdit: bool, actions: list<array<string, mixed>>}>}
     */
    public function actionsFor(array $loaded, Context $context): array
    {
        $result = [];
        foreach ($loaded['positions'] as $positionId => $entry) {
            $result[$positionId] = $this->actionsOf($entry['position'], $entry['path'], $context);
        }

        return ['positions' => $result];
    }

    /**
     * `POST /position/{positionId}/action/{key}`. Antwort: Weg der Position (bei `problem` zusätzlich `taskId`).
     *
     * @param array<string, mixed> $input `reason`, `target`, `holdJob`, `workspaceId`, `text`, `area`
     *
     * @return array<string, mixed>
     */
    public function execute(string $positionId, string $key, array $input, Context $context): array
    {
        [$ordoOrderId, $entry] = $this->entry($positionId, $context);
        $position = $entry['position'];
        $path = $entry['path'];
        $offer = $this->actionsOf($position, $path, $context);
        if (!$offer['canEdit']) {
            throw new MissingPrivilegeException(['ld_ordo_position:update']);
        }
        $target = \is_string($input['target'] ?? null) ? trim($input['target']) : null;
        $action = PathRules::find($offer['actions'], $key, $target);
        if ($action === null) {
            throw new \DomainException('Diese Aktion ist gerade nicht möglich. Bitte die Seite neu laden.');
        }
        $reason = self::text($input['reason'] ?? null, self::MAX_REASON);
        $text = self::text($input['text'] ?? null, 5000);
        if ($key === 'problem') {
            $reason = $text ?? $reason;
        }
        if ($action['reasonRequired'] && $reason === null) {
            throw new \DomainException($key === 'problem'
                ? 'Bitte beschreiben, was nicht stimmt, z. B. „Folie hat Kratzer, Nachdruck nötig“.'
                : 'Bitte einen Grund angeben, z. B. „Kunde hat neue Daten geschickt“.');
        }

        $current = PathRules::currentStep($path);
        $eventId = Uuid::randomHex();
        $holdJob = (bool) ($input['holdJob'] ?? false);
        $result = [];
        $toStep = null;

        switch ($key) {
            case 'forward':
                $this->runStep('forward', $current, null, $reason, $position, $eventId, $context);
                $this->log($ordoOrderId, 'path_forwarded', $reason, $current, ['action' => 'forward', 'eventId' => $eventId], $context, $positionId);
                break;
            case 'back':
                [$kind, $value] = PathRules::target($target);
                if ($kind === 'artwork') {
                    $result['requestId'] = $this->artworkRequest($positionId, $reason, $context);
                } elseif ($kind === 'service') {
                    $this->hold($positionId, 'Zurück zum Kundenservice: ' . $reason, $context);
                    $result['taskId'] = $this->taskService->createManual(TaskRules::RETURNED, $ordoOrderId, $positionId, ['area' => 'service'],
                        ['reason' => $reason, 'fromStep' => $current['key'] ?? null], 'Zurück zum Kundenservice: ' . $reason, $context, TaskRules::RETURNED . ':' . $positionId);
                } else {
                    $toStep = $value;
                    // volles Ziel `step:<schlüssel>` wie bei move; runStep/runOrdoStep lösen das Präfix selbst
                    $this->runStep('back', $current, $target, $reason, $position, $eventId, $context);
                }
                $this->log($ordoOrderId, 'path_back', $reason, $current, ['action' => 'back', 'target' => $target, 'toStep' => $toStep, 'eventId' => $eventId], $context, $positionId);
                break;
            case 'hold':
                $this->hold($positionId, $reason, $context);
                break;
            case 'resume':
                $this->resume($positionId, $reason, $context);
                break;
            case 'problem':
                $result['taskId'] = $this->problem($positionId, $reason, $input['workspaceId'] ?? null, $input['area'] ?? null, $holdJob, $context, $current);

                return ['path' => $this->pathOf($positionId, $context)] + $result;
            case 'move':
                [, $value] = PathRules::target($target);
                $toStep = $target;
                $this->runStep('move', $current, $target, $reason, $position, $eventId, $context);
                $this->log($ordoOrderId, 'path_moved', $reason, $current, ['action' => 'move', 'target' => $target, 'toStep' => $value, 'eventId' => $eventId, 'offPath' => true], $context, $positionId);
                $this->leavePath($ordoOrderId, $positionId, 'move', $reason, $current['key'] ?? null, $target, $eventId, $context);
                break;
            case 'skip':
                $this->runStep('skip', $current, null, $reason, $position, $eventId, $context);
                $this->log($ordoOrderId, 'path_skipped', $reason, $current, ['action' => 'skip', 'eventId' => $eventId, 'offPath' => true], $context, $positionId);
                $this->leavePath($ordoOrderId, $positionId, 'skip', $reason, $current['key'] ?? null, null, $eventId, $context);
                $this->dispatch(new StepSkippedEvent($this->values($positionId, $reason, $eventId, $context) + [
                    'stepKey' => $current['key'] ?? null, 'plugin' => $current['plugin'] ?? null, 'section' => $current['section'] ?? null,
                ], $context));
                break;
            case 'reroute':
                throw new \DomainException('Lieferant wechseln bitte über den Dialog „Lieferant wechseln“ (Lieferant bzw. intern wählen).');
            case 'return':
                $this->returnToPath($ordoOrderId, $positionId, 'manual', $reason, $eventId, $context);
                break;
            case PathRules::SPECIFIC_STOCK_OK:
            case PathRules::SPECIFIC_STOCK_MISSING:
                $result['stockCheck'] = $this->stockCheck($positionId, $key === PathRules::SPECIFIC_STOCK_OK ? 'ok' : 'missing', $reason, $context);
                break;
            default:
                // Fachaktionen anderer Plugins laufen im Browser über deren Handler
                throw new \DomainException('Diese Fachaktion führt der Dialog des zuständigen Plugins aus.');
        }

        // Regelweg quittiert → Kennzeichen „Weg verlassen“ weg (5.13.3)
        if ($key === 'forward' && !empty($position['offPath'])) {
            $this->returnToPath($ordoOrderId, $positionId, 'forward', $reason, $eventId, $context);
        }
        $this->dispatch(new PathActionEvent($this->values($positionId, $reason, $eventId, $context) + [
            'action' => $key,
            'fromStep' => $current['key'] ?? null,
            'toStep' => $toStep,
            'section' => $current['section'] ?? null,
            'offPath' => \in_array($key, ['move', 'skip'], true),
            'holdJob' => $holdJob,
        ], $context));

        return ['path' => $this->pathOf($positionId, $context)] + $result;
    }

    /**
     * Anfrage an die Datenprüfung (5.13.5): Position anhalten (ein älterer Halt bleibt), Aufgabe `artwork_request`, Ereignis
     * `ordo.artwork.request`. Ohne Proba direkt `artwork_check`. Gibt die requestId zurück.
     */
    public function artworkRequest(string $positionId, ?string $reason, Context $context): string
    {
        if ($reason === null) {
            throw new \DomainException('Bitte angeben, was die Datenprüfung prüfen soll, z. B. „Kunde hat neue Datei geschickt“.');
        }
        [$ordoOrderId, $entry] = $this->entry($positionId, $context);
        $position = $entry['position'];
        if (PathRules::isFinished($position)) {
            throw new \DomainException('Die Position ist schon abgeschlossen.');
        }
        if (!empty($position['openArtworkRequest'])) {
            throw new \DomainException('Für diese Position ist schon eine Anfrage an die Datenprüfung offen.');
        }
        $requestId = Uuid::randomHex();
        $current = PathRules::currentStep($entry['path']);

        // U-2 (Vertrag 1.49, 5.32.2): Proba gehört zum Paket; die Anfrage geht immer an Proba (kein eigener Weg ohne Proba mehr)
        $priorHold = $position['state'] === PositionState::ON_HOLD;
        $text = 'Anfrage an die Datenprüfung: ' . $reason;
        if (!$priorHold) {
            $this->hold($positionId, $text, $context);
        }
        $this->taskService->createManual(TaskRules::ARTWORK_REQUEST, $ordoOrderId, $positionId, ['area' => 'artwork', 'sourceRef' => $requestId], [
            'requestId' => $requestId,
            'reason' => $reason,
            'fromStep' => $current['key'] ?? null,
            'fromState' => PathRules::effectiveState($position),
            'priorHold' => $priorHold,
            'priorHoldReason' => $priorHold ? $position['holdReason'] : null,
            'requestedBy' => $this->orderFileService->actor($context),
        ], $text, $context);
        $this->log($ordoOrderId, 'artwork_request', $reason, $current, ['requestId' => $requestId], $context, $positionId);
        $this->dispatch(new ArtworkRequestEvent($this->values($positionId, $reason, $requestId, $context) + [
            'requestId' => $requestId,
            'fromStep' => $current['key'] ?? null,
        ], $context));

        return $requestId;
    }

    /**
     * Antwort von Proba `proba.artwork.request_decided` (5.13.5), idempotent: eine schon entschiedene requestId ändert nichts.
     *
     * @param array<string, mixed> $data `{requestId, lineItemId, decision, note, actor, eventId}`
     */
    public function requestDecided(array $data): void
    {
        $requestId = strtolower((string) ($data['requestId'] ?? ''));
        if (!Uuid::isValid($requestId)) {
            return;
        }
        $row = $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(`id`)) AS `id`, LOWER(HEX(`position_id`)) AS `positionId`, LOWER(HEX(`ordo_order_id`)) AS `ordoOrderId`, `data`
             FROM `ld_ordo_task` WHERE `type` = :type AND `source_ref` = :ref AND `status` = :open LIMIT 1',
            ['type' => TaskRules::ARTWORK_REQUEST, 'ref' => $requestId, 'open' => TaskRules::STATUS_OPEN],
        );
        if ($row === false || $row['positionId'] === null) {
            return;
        }
        $task = json_decode((string) $row['data'], true) ?: [];
        $decision = ($data['decision'] ?? null) === 'accepted' ? 'accepted' : 'declined';
        $note = self::text($data['note'] ?? null, self::MAX_REASON);
        $actor = \is_array($data['actor'] ?? null) ? (string) ($data['actor']['name'] ?? $data['actor']['userName'] ?? '') : (string) ($data['actor'] ?? '');
        $context = Context::createDefaultContext();
        $positionId = (string) $row['positionId'];
        $ordoOrderId = (string) $row['ordoOrderId'];

        $this->taskService->closeRow(['id' => $row['id'], 'type' => TaskRules::ARTWORK_REQUEST, 'ordoOrderId' => $ordoOrderId, 'positionId' => $positionId],
            $decision === 'accepted' ? 'Datenprüfung hat die Anfrage angenommen' : 'Datenprüfung hat die Anfrage abgelehnt');
        $this->log($ordoOrderId, 'artwork_request_decided', $note, null, [
            'requestId' => $requestId, 'decision' => $decision, 'actor' => $actor, 'eventId' => $data['eventId'] ?? null, 'plugin' => 'proba', 'section' => 'artwork',
        ], $context, $positionId);

        try {
            $state = $this->orderFileService->position($positionId, $context)->getStateMachineState()?->getTechnicalName();
            if ($decision === 'accepted') {
                if ($state !== PositionState::ARTWORK_CHECK && !\in_array($state, PositionState::FINISHED, true)) {
                    $this->orderFileService->transition($positionId, PositionState::MOVE_PREFIX . PositionState::ARTWORK_CHECK,
                        'Anfrage an die Datenprüfung angenommen' . ($note !== null ? ': ' . $note : ''), $context);
                    // ein älterer Halt (z. B. Zahlung) bleibt bestehen
                    if (!empty($task['priorHold'])) {
                        $this->hold($positionId, \is_string($task['priorHoldReason'] ?? null) && $task['priorHoldReason'] !== ''
                            ? $task['priorHoldReason'] : 'Weiter angehalten (Halt vor der Anfrage)', $context);
                    }
                }

                return;
            }
            // abgelehnt: Anfrage-Halt aufheben (Status davor), ein älterer Halt bleibt
            if ($state === PositionState::ON_HOLD && empty($task['priorHold']) && \is_string($task['fromState'] ?? null)) {
                $this->resumeTo($positionId, (string) $task['fromState'], 'Anfrage an die Datenprüfung abgelehnt', $context);
            }
            $requestedBy = \is_array($task['requestedBy'] ?? null) ? $task['requestedBy'] : [];
            $this->taskService->createManual(TaskRules::ARTWORK_REQUEST_DECLINED, $ordoOrderId, $positionId, [
                'assignedUserId' => \is_string($requestedBy['id'] ?? null) ? $requestedBy['id'] : null,
            ], ['requestId' => $requestId, 'note' => $note, 'actor' => $actor], 'Datenprüfung hat abgelehnt: ' . ($note ?? ''), $context);
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Entscheidung der Datenprüfung nicht vollständig übernommen.', ['requestId' => $requestId, 'exception' => $e->getMessage()]);
        }
    }

    /**
     * Problem melden (5.13.7): Aufgabe an einen Arbeitsplatz bzw. Bereich (ohne beides Kundenservice), mit `holdJob` angehalten.
     *
     * @param array<string, mixed>|null $current
     */
    public function problem(string $positionId, ?string $text, mixed $workspaceId, mixed $area, bool $holdJob, Context $context, ?array $current = null): string
    {
        if ($text === null) {
            throw new \DomainException('Bitte beschreiben, was nicht stimmt, z. B. „Folie hat Kratzer, Nachdruck nötig“.');
        }
        [$ordoOrderId, $entry] = $current === null ? $this->entry($positionId, $context) : [$this->ordoOrderIdOf($positionId), null];
        $current ??= PathRules::currentStep($entry['path']);
        $workspaceId = \is_string($workspaceId) && Uuid::isValid($workspaceId) ? strtolower($workspaceId) : null;
        if ($workspaceId !== null && !\in_array($workspaceId, array_column($this->stationService->workspaceList(), 'id'), true)) {
            throw new \DomainException('Diesen Arbeitsplatz gibt es nicht mehr. Bitte die Seite neu laden.');
        }
        $area = \is_string($area) && \in_array($area, TaskRules::TARGET_AREAS, true) ? $area : 'service';
        $taskId = $this->taskService->createManual(TaskRules::PROBLEM, $ordoOrderId, $positionId, ['area' => $area, 'workspaceId' => $workspaceId], [
            'text' => $text, 'holdJob' => $holdJob, 'step' => $current['key'] ?? null, 'section' => $current['section'] ?? null,
        ], 'Problem: ' . $text, $context);
        $this->log($ordoOrderId, 'problem_reported', $text, $current, ['taskId' => $taskId, 'workspaceId' => $workspaceId, 'area' => $area, 'holdJob' => $holdJob], $context, $positionId);
        $state = $this->orderFileService->position($positionId, $context)->getStateMachineState()?->getTechnicalName();
        if ($holdJob && $state !== PositionState::ON_HOLD && !\in_array($state, PositionState::FINISHED, true)) {
            $this->hold($positionId, 'Problem: ' . $text, $context);
        }
        $this->dispatch(new ProblemReportedEvent($this->values($positionId, $text, $taskId, $context) + [
            'taskId' => $taskId, 'workspaceId' => $workspaceId, 'text' => $text, 'holdJob' => $holdJob,
        ], $context));

        return $taskId;
    }

    /**
     * Problem aus dem eigenen Dialog eines Fach-Plugins (`problemHandler`, z. B. `opus.step.problem_reported`): Aufgabe und
     * Halt wie „Problem melden“, ohne erneute Rechteprüfung (das Plugin hat geprüft).
     *
     * @param array<string, mixed> $data
     */
    public function problemFromOwner(string $positionId, string $text, mixed $workspaceId, bool $holdJob, array $data, Context $context): string
    {
        $ordoOrderId = $this->ordoOrderIdOf($positionId) ?? throw new \OutOfBoundsException();
        $workspaceId = \is_string($workspaceId) && Uuid::isValid($workspaceId) ? strtolower($workspaceId) : null;
        $state = $this->orderFileService->position($positionId, $context)->getStateMachineState()?->getTechnicalName();
        // ab 1.36: Status vor dem Halt merken, damit „Problem gelöst“ des Plugins ihn wiederherstellt
        $taskId = $this->taskService->createManual(TaskRules::PROBLEM, $ordoOrderId, $positionId, ['area' => 'service', 'workspaceId' => $workspaceId],
            ['text' => $text, 'holdJob' => $holdJob, 'fromState' => $state, 'priorHold' => $state === PositionState::ON_HOLD] + $data, 'Problem: ' . $text, $context);
        $this->orderFileService->log($ordoOrderId, 'problem_reported', $text, ['taskId' => $taskId, 'workspaceId' => $workspaceId, 'holdJob' => $holdJob] + $data, $context, $positionId);
        if ($holdJob && $state !== PositionState::ON_HOLD && !\in_array($state, PositionState::FINISHED, true)) {
            $this->hold($positionId, 'Problem: ' . $text, $context);
        }
        $this->dispatch(new ProblemReportedEvent($this->values($positionId, $text, $taskId, $context) + [
            'taskId' => $taskId, 'workspaceId' => $workspaceId, 'text' => $text, 'holdJob' => $holdJob,
        ], $context));

        return $taskId;
    }

    /**
     * Ab 1.36: Das Fach-Plugin meldet das Problem als gelöst (`opus.step.unblocked`): offene Problem-Aufgabe dieses Plugins erledigen und
     * Ordos Halt aufheben (Status davor, sonst `in_production`; ein älterer Halt bleibt). Ohne offene Aufgabe des Plugins nichts.
     */
    public function problemResolvedByOwner(string $positionId, string $plugin, ?string $note, Context $context): bool
    {
        $task = $this->taskService->openOfPosition(TaskRules::PROBLEM, $positionId);
        if ($task === null || ($task['data']['plugin'] ?? null) !== $plugin) {
            return false;
        }
        $reason = 'In ' . ucfirst($plugin) . ' gelöst' . ($note !== null && $note !== '' ? ': ' . $note : '');
        $this->taskService->closeRow(['id' => $task['id'], 'type' => TaskRules::PROBLEM, 'ordoOrderId' => $task['ordoOrderId'], 'positionId' => $positionId], $reason);
        $state = $this->orderFileService->position($positionId, $context)->getStateMachineState()?->getTechnicalName();
        $target = PathRules::resumeAfterProblem($task['data'] ?? [], $state);
        if ($target !== null) {
            try {
                $this->resumeTo($positionId, $target, $reason, $context);
            } catch (\DomainException $e) {
                $this->logger->warning('Ordo: Halt nach gelöstem Problem nicht aufgehoben.', ['positionId' => $positionId, 'to' => $target, 'exception' => $e->getMessage()]);
            }
        }

        return true;
    }

    /**
     * Wiedervorlage (E5, 5.13.7): genau ein Bezug (Akte, Position oder Angebot), Fälligkeit Pflicht.
     *
     * @param array<string, mixed> $input
     */
    public function followUp(array $input, Context $context): string
    {
        $text = self::text($input['text'] ?? null, 2000);
        if ($text === null) {
            throw new \DomainException('Bitte notieren, worum es bei der Wiedervorlage geht, z. B. „Kunde wegen Liefertermin anrufen“.');
        }
        $dueAt = TaskRules::dueAt($input['dueAt'] ?? null);
        $refs = array_filter([
            'ordoOrderId' => self::id($input['ordoOrderId'] ?? null),
            'positionId' => self::id($input['positionId'] ?? null),
            'offerId' => self::id($input['offerId'] ?? null),
        ]);
        if (\count($refs) !== 1) {
            throw new \DomainException('Eine Wiedervorlage gehört zu genau einem Auftrag, einer Position oder einem Angebot.');
        }
        $positionId = $refs['positionId'] ?? null;
        $ordoOrderId = $refs['ordoOrderId'] ?? ($positionId !== null ? $this->ordoOrderIdOf($positionId) : null);
        if (isset($refs['ordoOrderId']) && !$this->exists('ld_ordo_order', $refs['ordoOrderId'])) {
            throw new \OutOfBoundsException();
        }
        if (isset($refs['offerId']) && !$this->exists('ld_ordo_offer', $refs['offerId'])) {
            throw new \OutOfBoundsException();
        }
        $workspaceId = self::id($input['workspaceId'] ?? null);
        $assignedUserId = self::id($input['assignedUserId'] ?? null);
        $taskId = $this->taskService->createManual(TaskRules::FOLLOW_UP, $ordoOrderId, $positionId, [
            'dueAt' => $dueAt, 'workspaceId' => $workspaceId, 'assignedUserId' => $assignedUserId, 'offerId' => $refs['offerId'] ?? null,
        ], ['text' => $text], 'Wiedervorlage: ' . $text, $context);
        if ($ordoOrderId !== null) {
            $this->orderFileService->log($ordoOrderId, 'follow_up_set', $text, [
                'taskId' => $taskId, 'dueAt' => $dueAt->format(\DATE_ATOM), 'assignedUserId' => $assignedUserId, 'workspaceId' => $workspaceId,
            ], $context, $positionId);
        }

        return $taskId;
    }

    /**
     * Wareneingang festlegen (5.13.8, S-OP-4 a): `next` production|shipping, `null` = wieder direkt an den Kunden.
     *
     * @param mixed $processes Opus-Arbeitsschritte der Weiterverarbeitung
     *
     * @return array<string, mixed>|null
     */
    public function setGoodsIn(string $positionId, mixed $next, mixed $processes, ?string $reason, Context $context): ?array
    {
        if ($reason === null) {
            throw new \DomainException('Bitte einen Grund angeben, z. B. „Kaschieren bei uns, danach Versand“.');
        }
        [$ordoOrderId, $entry] = $this->entry($positionId, $context);
        $position = $entry['position'];
        if (($position['target'] ?? null) !== 'supplier') {
            throw new \DomainException('Wareneingang gibt es nur für Positionen beim Lieferanten.');
        }
        if (\in_array($position['state'], [PositionState::SHIPPED, PositionState::DELIVERED, PositionState::CANCELLED], true)
            || !empty($position['goodsIn']['receivedAt'])) {
            throw new \DomainException('Die Ware ist schon versendet bzw. eingegangen.');
        }
        if ($next !== null && !\in_array($next, ['production', 'shipping'], true)) {
            throw new \DomainException('Bitte wählen: Weiterverarbeitung oder Versand.');
        }
        $actor = $this->orderFileService->actor($context);
        $goodsIn = $next === null ? null : [
            'next' => $next,
            'processes' => $next === 'production' ? array_values(array_filter(array_map('strval', (array) $processes), [Uuid::class, 'isValid'])) : [],
            'reason' => $reason,
            'at' => (new \DateTimeImmutable())->format(\DATE_ATOM),
            'userId' => $actor['id'],
            'userName' => $actor['name'],
        ];
        $this->update($positionId, ['goods_in' => $goodsIn !== null ? json_encode($goodsIn) : null]);
        $this->log($ordoOrderId, 'goods_in_set', $reason, null, ['next' => $next, 'processes' => $goodsIn['processes'] ?? [], 'section' => 'sourcing'], $context, $positionId);

        return $goodsIn;
    }

    /**
     * Lagerprüfung (F6 c): „Geprüft“ bzw. „Nicht da“ (Aufgabe `stock_missing` an den Kundenservice). Kein Tor.
     *
     * @return array<string, mixed>
     */
    public function stockCheck(string $positionId, string $result, ?string $note, Context $context): array
    {
        if (!\in_array($result, ['ok', 'missing'], true)) {
            throw new \DomainException('Bitte „Geprüft“ oder „Nicht da“ wählen.');
        }
        if ($result === 'missing' && $note === null) {
            throw new \DomainException('Bitte kurz notieren, was fehlt, z. B. „nur 3 von 10 Stück da“.');
        }
        $ordoOrderId = $this->ordoOrderIdOf($positionId);
        $actor = $this->orderFileService->actor($context);
        $check = ['result' => $result, 'note' => $note, 'at' => (new \DateTimeImmutable())->format(\DATE_ATOM), 'userId' => $actor['id'], 'userName' => $actor['name']];
        $this->update($positionId, ['stock_check' => json_encode($check)]);
        $this->log($ordoOrderId, 'stock_checked', $note, null, ['result' => $result, 'section' => 'service'], $context, $positionId);
        if ($result === 'missing') {
            $this->taskService->createManual(TaskRules::STOCK_MISSING, $ordoOrderId, $positionId, ['area' => 'service'], ['note' => $note],
                'Lagerprüfung: nicht da – ' . $note, $context, TaskRules::STOCK_MISSING . ':' . $positionId);
        }

        return $check;
    }

    /**
     * Weg einer Position (für Antworten).
     *
     * @return array<string, mixed>
     */
    public function pathOf(string $positionId, Context $context): array
    {
        return $this->entry($positionId, $context)[1]['path'];
    }

    /**
     * Positionen einer Akte mit allem, was der Weg braucht (5.13.2), Schlüssel positionId.
     *
     * @return array<string, array<string, mixed>>
     */
    public function positions(string $ordoOrderId): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(p.`id`)) AS `positionId`, LOWER(HEX(p.`order_line_item_id`)) AS `lineItemId`, s.`technical_name` AS `state`,
                    p.`target`, LOWER(HEX(p.`supplier_id`)) AS `supplierId`, p.`hold_reason` AS `holdReason`, p.`goods_in` AS `goodsIn`,
                    p.`stock_check` AS `stockCheck`, p.`off_path` AS `offPath`, p.`off_path_info` AS `offPathInfo`, li.`payload`, li.`type` AS `lineItemType`,
                    LOWER(HEX(p.`hold_by_move_id`)) AS `holdByMoveId`
             FROM `ld_ordo_position` p
             LEFT JOIN `state_machine_state` s ON s.`id` = p.`state_id`
             LEFT JOIN `order_line_item` li ON li.`id` = p.`order_line_item_id` AND li.`version_id` = :live
             WHERE p.`ordo_order_id` = :order ORDER BY li.`position`, p.`created_at`',
            ['order' => Uuid::fromHexToBytes($ordoOrderId), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
        );
        if ($rows === []) {
            return [];
        }
        $ids = array_column($rows, 'positionId');
        $held = $this->heldFrom($ordoOrderId);
        $requests = $this->taskService->openByPosition(TaskRules::ARTWORK_REQUEST, $ordoOrderId);
        $suppliers = $this->assignmentService->suppliers(array_values(array_filter(array_column($rows, 'supplierId'))));
        $result = [];
        foreach ($rows as $row) {
            $payload = \is_string($row['payload']) ? (json_decode($row['payload'], true) ?: null) : null;
            $id = (string) $row['positionId'];
            $result[$id] = [
                'positionId' => $id,
                'lineItemId' => (string) $row['lineItemId'],
                'state' => $row['state'],
                'heldFrom' => $held[$id] ?? null,
                'holdReason' => $row['holdReason'],
                'target' => $row['target'],
                'supplierId' => $row['supplierId'] ?: null,
                'supplierName' => $row['supplierId'] ? ($suppliers[$row['supplierId']]['name'] ?? null) : null,
                'goodsIn' => \is_string($row['goodsIn']) ? json_decode($row['goodsIn'], true) : null,
                'stockCheck' => \is_string($row['stockCheck']) ? json_decode($row['stockCheck'], true) : null,
                'isStock' => $row['lineItemType'] === 'product' && !ArtworkGate::requiresArtwork($payload),
                'offPath' => (bool) $row['offPath'],
                'offPathInfo' => \is_string($row['offPathInfo']) ? json_decode($row['offPathInfo'], true) : null,
                'onHold' => $row['state'] === PositionState::ON_HOLD,
                'openArtworkRequest' => isset($requests[$id]),
                // ab 1.52 (5.34.6): Halt aus einer Verschiebung
                'holdByMoveId' => $row['holdByMoveId'] ?: null,
            ];
        }
        unset($ids);

        return $result;
    }

    /**
     * Akte laden: Positionen, Sammeln bei den Plugins (einmal je Akte), Weg je Position. Ab 1.52 auch `move` mit den Meldungen für
     * „Verschieben“ (`blocks`, `warnings`, `sections`, 5.34.10).
     *
     * @return array{orderId: string, positions: array<string, array{position: array<string, mixed>, path: array<string, mixed>}>, move: array<string, array<string, mixed>>}|null
     */
    public function load(string $ordoOrderId, Context $context): ?array
    {
        if (!Uuid::isValid($ordoOrderId)) {
            return null;
        }
        $ordoOrderId = strtolower($ordoOrderId);
        $orderId = $this->connection->fetchOne('SELECT LOWER(HEX(`order_id`)) FROM `ld_ordo_order` WHERE `id` = :id', ['id' => Uuid::fromHexToBytes($ordoOrderId)]);
        if ($orderId === false) {
            return null;
        }
        $positions = $this->positions($ordoOrderId);
        $stations = [];
        $event = new PositionPathCollectEvent((string) $orderId, array_values(array_map(static fn (array $position): array => array_intersect_key($position,
            array_flip(['positionId', 'lineItemId', 'state', 'target', 'supplierId', 'goodsIn', 'onHold', 'openArtworkRequest'])), $positions)),
            function (string $typeKey) use (&$stations): array {
                $section = $this->types->type($typeKey)['section'] ?? null;

                return $stations[$typeKey] ??= array_map(static fn (array $station): array => [
                    'id' => $station['id'], 'name' => $station['name'], 'config' => $station['config'], 'section' => $section,
                ], $this->stationService->stations($typeKey));
            }, $context);
        try {
            $this->dispatcher->dispatch($event, PositionPathCollectEvent::NAME);
            $collected = $event->getSteps();
        } catch (\Throwable $e) {
            // Fehler eines Plugins brechen den Weg nicht ab: Ordos Rückfall (5.13.2)
            $this->logger->error('Ordo: Auftragsweg konnte nicht bei allen Plugins gesammelt werden.', ['ordoOrderId' => $ordoOrderId, 'exception' => $e->getMessage()]);
            $collected = $event->getSteps();
        }

        $ordoStations = $this->ordoStations();
        $result = [];
        foreach ($positions as $positionId => $position) {
            $path = PathRules::compose($position, $collected[$positionId] ?? []);
            $path['steps'] = array_map(fn (array $step): array => $this->assignStations($step, $position, $ordoStations), $path['steps']);
            $result[$positionId] = ['position' => $position, 'path' => $path];
        }

        return ['orderId' => (string) $orderId, 'positions' => $result,
            'move' => ['blocks' => $event->getBlocks(), 'warnings' => $event->getWarnings(), 'sections' => $event->getStationSections()]];
    }

    /**
     * @return array{0: string, 1: array{position: array<string, mixed>, path: array<string, mixed>}}
     */
    public function entry(string $positionId, Context $context): array
    {
        $positionId = strtolower($positionId);
        $ordoOrderId = Uuid::isValid($positionId) ? $this->ordoOrderIdOf($positionId) : null;
        $loaded = $ordoOrderId !== null ? $this->load($ordoOrderId, $context) : null;
        if ($loaded === null || !isset($loaded['positions'][$positionId])) {
            throw new \OutOfBoundsException();
        }

        return [$ordoOrderId, $loaded['positions'][$positionId]];
    }

    /**
     * Knöpfe einer Position mit den Rechten des Benutzers (5.13.3 „Wer darf“).
     *
     * @return array{canEdit: bool, actions: list<array<string, mixed>>}
     */
    private function actionsOf(array $position, array $path, Context $context): array
    {
        $source = $context->getSource();
        $chef = !$source instanceof AdminApiSource || $source->isAdmin() || $source->isAllowed(OrdoAcl::CHEF);
        $current = PathRules::currentStep($path);
        $allowed = fn (array $step, string $action): bool => $chef || $this->mayStep($step, $action, $position, $context);
        $canEdit = $chef || ($context->isAllowed('ld_ordo_position:update')
            && ($current === null ? OrdoAcl::mayHandle($position['state'], $context) : $allowed($current, '*')));
        $stations = [];
        $stationNames = [];
        foreach ($this->stationService->stations() as $station) {
            $stationNames[$station['id']] = (string) $station['name'];
        }
        foreach ($this->stationService->stations('opus.station') as $station) {
            $stations['production'][] = ['id' => $station['id'], 'name' => $station['name'], 'plugin' => 'opus'];
        }
        $actions = PathRules::actions($position, $path, [
            'canEdit' => $canEdit,
            'chef' => $chef,
            'editor' => OrdoAcl::mayReroute($context),
            'allowed' => $allowed,
            'workspaces' => $this->stationService->workspaceList(),
            'stations' => $stations,
            'stationNames' => $stationNames,
        ]);

        return ['canEdit' => $canEdit, 'actions' => $actions];
    }

    /** Darf der Benutzer am Schritt handeln? Ordo-Schritte: Bereichsrechte; fremde: Bearbeiten-Recht des Stationstyps + `privileges`. */
    public function mayStep(array $step, string $action, array $position, Context $context): bool
    {
        foreach ($step['privileges'][$action] ?? [] as $privilege) {
            if (!$context->isAllowed($privilege)) {
                return false;
            }
        }
        $type = $step['stationTypeKey'] !== null ? $this->types->type($step['stationTypeKey']) : null;
        if ($step['plugin'] === 'ordo' || $type === null || ($type['privileges']['edit'] ?? []) === []) {
            return OrdoAcl::mayHandle($position['state'], $context);
        }
        foreach ($type['privileges']['edit'] as $privilege) {
            if (!$context->isAllowed($privilege)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Ausführen am Schritt: Ordo-Schritte selbst, sonst der Eigentümer über `ordo.position_path.execute`.
     *
     * @param array<string, mixed>|null $step
     */
    private function runStep(string $action, ?array $step, ?string $target, ?string $reason, array $position, string $eventId, Context $context): void
    {
        if ($step === null) {
            throw new \DomainException('Diese Aktion ist gerade nicht möglich. Bitte die Seite neu laden.');
        }
        if ($step['plugin'] === 'ordo') {
            $this->runOrdoStep($action, $step, $target, $reason, $position, $context);

            return;
        }
        $actor = $this->orderFileService->actor($context);
        [$kind, $value] = PathRules::target($target);
        $event = new PositionPathExecuteEvent($action, $step['plugin'], $step['key'], $kind === 'step' ? $value : $target, $reason,
            ['userId' => $actor['id'], 'userName' => $actor['name']], array_intersect_key($position,
                array_flip(['positionId', 'lineItemId', 'state', 'target', 'supplierId', 'goodsIn', 'onHold', 'openArtworkRequest'])), $eventId, $context);
        $this->dispatcher->dispatch($event, PositionPathExecuteEvent::NAME);
        if ($event->getError() !== null) {
            throw new \DomainException($event->getError());
        }
        if (!$event->isHandled()) {
            throw new \DomainException('Diese Aktion ist gerade nicht möglich.');
        }
    }

    /** @param array<string, mixed> $step */
    private function runOrdoStep(string $action, array $step, ?string $target, ?string $reason, array $position, Context $context): void
    {
        $positionId = $position['positionId'];
        $state = $position['state'];
        if ($action === 'forward') {
            $transition = match ($step['key']) {
                PathRules::STEP_INTAKE => $state === PositionState::AWAITING_INFO
                    ? ($position['isStock'] ? 'release' : 'check_artwork') : null,
                PathRules::STEP_GOODS_IN => 'goods_in',
                default => PositionState::COMPLETE[$state] ?? null,
            };
            if ($transition === 'goods_in') {
                $this->receiveGoods($position, $reason, $context);

                return;
            }
            if ($transition === null) {
                throw new \DomainException('Diese Aktion ist gerade nicht möglich. Bitte die Seite neu laden.');
            }
            $this->orderFileService->transition($positionId, $transition, $reason, $context);

            return;
        }
        if ($action === 'skip' && $step['key'] === PathRules::STEP_PRODUCTION) {
            $this->orderFileService->transition($positionId, PositionState::MOVE_PREFIX . PositionState::READY_TO_SHIP, 'Übersprungen: ' . $reason, $context);

            return;
        }
        [$kind, $value] = PathRules::target($target);
        $to = $kind === 'step' ? (PathRules::STEP_STATE[$value] ?? null) : null;
        if (\in_array($action, ['back', 'move'], true) && $to !== null) {
            $this->orderFileService->transition($positionId, PositionState::MOVE_PREFIX . $to, $reason, $context);

            return;
        }
        throw new \DomainException('Diese Aktion ist gerade nicht möglich. Bitte die Seite neu laden.');
    }

    /** Wareneingang quittieren (5.13.8): `in_production` bzw. `ready_to_ship`, Ereignis `ordo.position.goods_received`. */
    private function receiveGoods(array $position, ?string $reason, Context $context): void
    {
        $goodsIn = $position['goodsIn'] ?? null;
        if (!\is_array($goodsIn) || $position['state'] !== PositionState::SUPPLIER_ORDERED) {
            throw new \DomainException('Für diese Position ist kein Wareneingang offen.');
        }
        $positionId = $position['positionId'];
        $next = $goodsIn['next'] === 'production' ? 'production' : 'shipping';
        $actor = $this->orderFileService->actor($context);
        $goodsIn['receivedAt'] = (new \DateTimeImmutable())->format(\DATE_ATOM);
        $goodsIn['receivedBy'] = $actor['name'] ?? 'Automatik';
        $this->update($positionId, ['goods_in' => json_encode($goodsIn)]);
        $this->orderFileService->transition($positionId, $next === 'production' ? 'start_production' : 'ready',
            'Wareneingang' . ($reason !== null ? ': ' . $reason : ''), $context);
        $ordoOrderId = $this->ordoOrderIdOf($positionId);
        $this->log($ordoOrderId, 'goods_received', $reason, null, ['next' => $next, 'processes' => $goodsIn['processes'] ?? [], 'section' => 'sourcing'], $context, $positionId);
        $this->dispatch(new GoodsReceivedEvent($this->values($positionId, $reason, Uuid::randomHex(), $context) + [
            'next' => $next,
            'processes' => $goodsIn['processes'] ?? [],
        ], $context));
    }

    public function hold(string $positionId, ?string $reason, Context $context): void
    {
        $this->orderFileService->transition($positionId, 'hold', $reason, $context);
    }

    /** Fortsetzen: zurück in den Status vor dem Anhalten (5.11.2), zuerst die normale Aktion, sonst `move_<status>`. */
    private function resume(string $positionId, ?string $reason, Context $context): void
    {
        $held = $this->heldFrom($this->ordoOrderIdOf($positionId))[$positionId] ?? null;
        if ($held === null) {
            throw new \DomainException('Der Status vor dem Anhalten ist unbekannt. Bitte über „Weiter an …“ in der Akte fortsetzen.');
        }
        $this->resumeTo($positionId, $held, $reason, $context);
    }

    /** @param array<string, mixed>|null $extra z. B. `['moveId' => …]`: Wechsel gehört zu einer Verschiebung (kein Flow, beendet kein Einfrieren) */
    public function resumeTo(string $positionId, string $to, ?string $reason, Context $context, ?array $extra = null): void
    {
        $matching = array_values(array_filter($this->orderFileService->availableTransitions($positionId, Context::createDefaultContext()),
            static fn (array $transition): bool => $transition['to'] === $to && $transition['action'] !== 'cancel'));
        usort($matching, static fn (array $a, array $b): int => (int) str_starts_with($a['action'], PositionState::MOVE_PREFIX) <=> (int) str_starts_with($b['action'], PositionState::MOVE_PREFIX));
        if ($matching === []) {
            throw new \DomainException('Fortsetzen ist gerade nicht möglich. Bitte über „Weiter an …“ in der Akte fortsetzen.');
        }
        if ($extra !== null) {
            $this->orderFileService->transitionWithValues($positionId, $matching[0]['action'], $reason, $context, $extra);

            return;
        }
        $this->orderFileService->transition($positionId, $matching[0]['action'], $reason, $context);
    }

    public function leavePath(string $ordoOrderId, string $positionId, string $action, ?string $reason, ?string $fromStep, ?string $toStep, string $eventId, Context $context): void
    {
        $actor = $this->orderFileService->actor($context);
        $info = ['action' => $action, 'reason' => $reason, 'fromStep' => $fromStep, 'toStep' => $toStep,
            'at' => (new \DateTimeImmutable())->format(\DATE_ATOM), 'userId' => $actor['id'], 'userName' => $actor['name']];
        $this->update($positionId, ['off_path' => 1, 'off_path_info' => json_encode($info)]);
        $this->orderFileService->log($ordoOrderId, 'path_left', $reason, ['action' => $action, 'fromStep' => $fromStep, 'toStep' => $toStep, 'eventId' => $eventId, 'offPath' => true], $context, $positionId);
        $this->dispatch(new PathLeftEvent($this->values($positionId, $reason, $eventId, $context) + ['action' => $action, 'fromStep' => $fromStep, 'toStep' => $toStep], $context));
    }

    public function returnToPath(string $ordoOrderId, string $positionId, string $how, ?string $reason, string $eventId, Context $context): void
    {
        $this->update($positionId, ['off_path' => 0]);
        $this->orderFileService->log($ordoOrderId, 'path_returned', $reason, ['how' => $how, 'eventId' => $eventId], $context, $positionId);
        $this->dispatch(new PathReturnedEvent($this->values($positionId, $reason, $eventId, $context) + ['how' => $how], $context));
    }

    /**
     * Stationen eines Schritts: vom Eigentümer gemeldet, sonst über `stationRef` (`opus.station` + Opus-Stations-ID) bzw. den Typ.
     *
     * @param array<string, list<array<string, mixed>>> $ordoStations
     */
    private function assignStations(array $step, array $position, array $ordoStations): array
    {
        if ($step['stationIds'] !== []) {
            return $step;
        }
        $ids = [];
        if ($step['stationRef'] !== null && str_contains($step['stationRef'], ':')) {
            [$type, $ref] = explode(':', $step['stationRef'], 2);
            // 1.39 e: Opus-Stationen über jede Station mit `config.opusStationIds` (auch z. B. `vectura.packing`), nicht nur `opus.station`
            $candidates = $type === 'opus.station' ? array_merge(...array_values($ordoStations)) : ($ordoStations[$type] ?? []);
            foreach ($candidates as $station) {
                if (\in_array(strtolower($ref), (array) ($station['config']['opusStationIds'] ?? []), true)) {
                    $ids[] = $station['id'];
                }
            }
        } elseif ($step['stationTypeKey'] !== null) {
            foreach ($ordoStations[$step['stationTypeKey']] ?? [] as $station) {
                if ($step['stationTypeKey'] === 'ordo.supplier') {
                    $config = $station['config'];
                    $match = ($position['target'] === 'internal' && !empty($config['internal']))
                        || ($position['target'] === 'supplier' && ($config['supplierId'] ?? null) === $position['supplierId']);
                    if (!$match) {
                        continue;
                    }
                }
                $ids[] = $station['id'];
            }
        }
        $step['stationIds'] = $ids;

        return $step;
    }

    /** @return array<string, list<array<string, mixed>>> Typ => Stationen */
    private function ordoStations(): array
    {
        $result = [];
        foreach ($this->stationService->stations() as $station) {
            $result[$station['typeKey']][] = $station;
        }

        return $result;
    }

    /** @return array<string, string> positionId => Status vor dem letzten Anhalten (aus dem Protokoll, wie panel.js) */
    public function heldFrom(?string $ordoOrderId): array
    {
        if ($ordoOrderId === null) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            "SELECT LOWER(HEX(`position_id`)) AS `positionId`, JSON_UNQUOTE(JSON_EXTRACT(`payload`, '$.from')) AS `fromState`
             FROM `ld_ordo_event`
             WHERE `ordo_order_id` = :order AND `type` = 'state_changed' AND JSON_UNQUOTE(JSON_EXTRACT(`payload`, '$.to')) = :hold
             ORDER BY `created_at`",
            ['order' => Uuid::fromHexToBytes($ordoOrderId), 'hold' => PositionState::ON_HOLD],
        );
        $result = [];
        foreach ($rows as $row) {
            if ($row['positionId'] !== null && \is_string($row['fromState']) && $row['fromState'] !== PositionState::ON_HOLD) {
                $result[(string) $row['positionId']] = $row['fromState'];
            }
        }

        return $result;
    }

    /**
     * Protokoll mit Abschnitt, Plugin und Station des Schritts (E19).
     *
     * @param array<string, mixed>|null $step
     * @param array<string, mixed> $payload
     */
    public function log(?string $ordoOrderId, string $type, ?string $message, ?array $step, array $payload, Context $context, string $positionId): void
    {
        if ($ordoOrderId === null) {
            return;
        }
        if ($step !== null) {
            $payload += ['fromStep' => $step['key'], 'section' => $step['section'], 'plugin' => $step['plugin'],
                'stepLabel' => $step['label'], 'stationIds' => $step['stationIds']];
        }
        $this->orderFileService->log($ordoOrderId, $type, $message, $payload, $context, $positionId);
    }

    /** @return array<string, mixed> gemeinsame Werte der Ereignisse (5.13.6) */
    public function values(string $positionId, ?string $reason, string $eventId, Context $context): array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(p.`order_line_item_id`)) AS `lineItemId`, LOWER(HEX(o.`order_id`)) AS `orderId`
             FROM `ld_ordo_position` p JOIN `ld_ordo_order` o ON o.`id` = p.`ordo_order_id` WHERE p.`id` = :id',
            ['id' => Uuid::fromHexToBytes($positionId)],
        ) ?: [];

        return [
            'positionId' => $positionId,
            'lineItemId' => $row['lineItemId'] ?? null,
            'orderId' => $row['orderId'] ?? null,
            'actor' => $this->orderFileService->userName($context) ?? 'system',
            'reason' => $reason,
            'eventId' => $eventId,
        ];
    }

    public function dispatch(OrdoPathFlowEvent $event): void
    {
        try {
            if ($event->getOrderId() !== '') {
                $this->dispatcher->dispatch($event, $event->getName());
            }
        } catch (\Throwable $e) {
            // Flows und fremde Listener brechen die gespeicherte Aktion nie ab
            $this->logger->error('Ordo: Ereignis nach einer Aktion am Auftragsweg fehlgeschlagen.', ['event' => $event->getName(), 'exception' => $e->getMessage()]);
        }
    }

    /**
     * Ab 1.52 (5.34): `ordo.position_path.execute` an einen Eigentümer schicken; `fail` bzw. niemand `handled` → \DomainException.
     *
     * @return array<string, mixed> Ergebnis des Eigentümers
     */
    public function executeAtOwner(PositionPathExecuteEvent $event): array
    {
        $this->dispatcher->dispatch($event, PositionPathExecuteEvent::NAME);
        if ($event->getError() !== null) {
            throw new \DomainException($event->getError());
        }
        if (!$event->isHandled()) {
            throw new \DomainException('Die Zielstation hat die Position nicht angenommen.');
        }

        return $event->getResult();
    }

    /** Ab 1.52 (5.34.6): Halt aus einer Verschiebung merken bzw. lösen (`hold_by_move_id`). */
    public function setHoldByMove(string $positionId, ?string $moveId): void
    {
        $this->update($positionId, ['hold_by_move_id' => $moveId !== null ? Uuid::fromHexToBytes($moveId) : null]);
    }

    /** Felder der Position für Ereignisse an Eigentümer (wie in `ordo.position_path.collect`). */
    public static function eventPosition(array $position): array
    {
        return array_intersect_key($position, array_flip(['positionId', 'lineItemId', 'state', 'target', 'supplierId', 'goodsIn', 'onHold', 'openArtworkRequest']));
    }

    /** @param array<string, mixed> $fields Spalten */
    private function update(string $positionId, array $fields): void
    {
        $set = implode(', ', array_map(static fn (string $column): string => '`' . $column . '` = :' . $column, array_keys($fields)));
        $this->connection->executeStatement('UPDATE `ld_ordo_position` SET ' . $set . ', `updated_at` = :now WHERE `id` = :id',
            $fields + ['id' => Uuid::fromHexToBytes($positionId), 'now' => (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT)]);
    }

    public function ordoOrderIdOf(string $positionId): ?string
    {
        if (!Uuid::isValid($positionId)) {
            return null;
        }
        $id = $this->connection->fetchOne('SELECT LOWER(HEX(`ordo_order_id`)) FROM `ld_ordo_position` WHERE `id` = :id', ['id' => Uuid::fromHexToBytes($positionId)]);

        return \is_string($id) ? $id : null;
    }

    private function exists(string $table, string $id): bool
    {
        try {
            return $this->connection->fetchOne('SELECT 1 FROM `' . $table . '` WHERE `id` = :id', ['id' => Uuid::fromHexToBytes($id)]) !== false;
        } catch (\Throwable) {
            return false;
        }
    }

    public static function text(mixed $value, int $max): ?string
    {
        return \is_string($value) && trim($value) !== '' ? mb_substr(trim($value), 0, $max) : null;
    }

    private static function id(mixed $value): ?string
    {
        return \is_string($value) && Uuid::isValid($value) ? strtolower($value) : null;
    }
}
