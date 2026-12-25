<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Lohndruckerei\Ordo\Core\Ordo\Order\OrdoOrderCollection;
use Lohndruckerei\Ordo\Event\PositionStateChangedEvent;
use Lohndruckerei\Ordo\Core\Ordo\Move\CustomerFreezeService;
use Lohndruckerei\Ordo\Core\Ordo\Move\FreezeRules;
use Lohndruckerei\Ordo\Core\Ordo\Move\MoveExecution;
use Lohndruckerei\Ordo\Event\PositionStateFlowEvent;
use Lohndruckerei\Ordo\Event\PositionStateInternalEvent;
use Lohndruckerei\Ordo\Event\PositionsAssignedEvent;
use Lohndruckerei\Ordo\Event\PositionTargetChangedEvent;
use Lohndruckerei\Ordo\Core\Ordo\Position\OrdoPositionCollection;
use Lohndruckerei\Ordo\Core\Ordo\Position\OrdoPositionEntity;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;
use Shopware\Core\Checkout\Order\OrderCollection;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Api\Exception\MissingPrivilegeException;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\StateMachine\StateMachineRegistry;
use Shopware\Core\System\StateMachine\Transition;
use Shopware\Core\System\User\UserCollection;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * Legt Auftragsakten an, führt Statuswechsel der Positionen aus und schreibt das Protokoll.
 * Alle Statuswechsel laufen hier durch, damit jeder Wechsel mit Benutzer und Grund protokolliert wird.
 */
class OrderFileService
{
    /** Positionsarten, die einen Workflow bekommen (keine Rabatte, Gutscheine, Container). */
    public const LINE_ITEM_TYPES = [LineItem::PRODUCT_LINE_ITEM_TYPE, LineItem::CUSTOM_LINE_ITEM_TYPE];

    /** Grund im Ereignis `ordo.position.target_changed` ohne eigenen Text. */
    public const REASON_AUTOMATIC = 'automatic';
    public const REASON_MANUAL = 'manual';

    /**
     * @param EntityRepository<OrderCollection> $orderRepository
     * @param EntityRepository<OrdoOrderCollection> $ordoOrderRepository
     * @param EntityRepository<OrdoPositionCollection> $positionRepository
     * @param EntityRepository<\Lohndruckerei\Ordo\Core\Ordo\Event\OrdoEventCollection> $eventRepository
     * @param EntityRepository<UserCollection> $userRepository
     */
    public function __construct(
        private readonly EntityRepository $orderRepository,
        private readonly EntityRepository $ordoOrderRepository,
        private readonly EntityRepository $positionRepository,
        private readonly EntityRepository $eventRepository,
        private readonly EntityRepository $userRepository,
        private readonly StateMachineRegistry $stateMachineRegistry,
        private readonly AssignmentService $assignmentService,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly LoggerInterface $logger = new NullLogger(),
        private readonly ?PositionNumber $positionNumber = null,
        // ab 1.52 (5.34.14): Kundenstand einfrieren und Merker „Verschiebung läuft“
        private readonly ?CustomerFreezeService $customerFreeze = null,
        private readonly ?MoveExecution $moveExecution = null,
    ) {
    }

    /**
     * Legt die Akte an, falls sie fehlt, und ergänzt fehlende Positionen. Gibt die ID der Akte zurück.
     */
    public function ensure(string $orderId, Context $context, string $reason = 'order_placed'): ?string
    {
        $criteria = (new Criteria([$orderId]))->addAssociation('lineItems');
        $order = $this->orderRepository->search($criteria, $context)->first();
        if (!$order instanceof OrderEntity) {
            return null;
        }

        $existing = $this->ordoOrderRepository->search(
            (new Criteria())->addFilter(new EqualsFilter('orderId', $orderId))->addAssociation('positions'),
            $context
        )->first();

        $ordoOrderId = $existing?->getId() ?? Uuid::randomHex();
        $known = [];
        foreach ($existing?->getPositions() ?? [] as $position) {
            $known[$position->getOrderLineItemId()] = true;
        }

        $initialStateId = (string) $this->stateMachineRegistry->getStateMachine(PositionState::MACHINE, $context)->getInitialStateId();
        $positions = [];
        foreach ($order->getLineItems() ?? [] as $lineItem) {
            if (isset($known[$lineItem->getId()]) || !\in_array($lineItem->getType(), self::LINE_ITEM_TYPES, true)) {
                continue;
            }
            $positions[] = [
                'id' => Uuid::randomHex(),
                'orderLineItemId' => $lineItem->getId(),
                'orderLineItemVersionId' => $lineItem->getVersionId(),
                'stateId' => $initialStateId,
            ];
        }

        if ($existing !== null && $positions === []) {
            $this->assign($ordoOrderId, $context);

            return $ordoOrderId;
        }

        $user = $this->user($context);
        $event = [
            'id' => Uuid::randomHex(),
            'type' => $existing === null ? 'created' : 'positions_added',
            'payload' => ['reason' => $reason, 'positions' => \count($positions)],
            'userId' => $user['id'],
            'userName' => $user['name'],
        ];

        $context->scope(Context::SYSTEM_SCOPE, function (Context $context) use ($existing, $ordoOrderId, $order, $positions, $event): void {
            $this->ordoOrderRepository->upsert([[
                'id' => $ordoOrderId,
                'orderId' => $order->getId(),
                'orderVersionId' => $order->getVersionId(),
                'positions' => $positions,
                'events' => [$event],
            ]], $context);
        });

        $this->assign($ordoOrderId, $context);

        return $ordoOrderId;
    }

    /**
     * Automatische Zuteilung offener Positionen (E18/E20) mit Protokoll und Ereignis `ordo.position.target_changed`;
     * danach immer PositionsAssignedEvent (Aufgabe „Ziel offen“).
     */
    public function assign(string $ordoOrderId, Context $context): void
    {
        $assigned = $this->assignmentService->assignOpen($ordoOrderId, $context);
        if ($assigned === []) {
            $this->dispatcher->dispatch(new PositionsAssignedEvent($ordoOrderId, $context));

            return;
        }
        $orderId = $this->orderIdOf($ordoOrderId, $context);
        foreach ($assigned as $row) {
            $this->log($ordoOrderId, 'assigned', $row['reason'] ?? null, [
                'target' => $row['target'],
                'supplierId' => $row['supplierId'],
                'supplier' => $row['supplier'],
                'internal' => $row['internal'],
                'source' => $row['source'],
            ], $context, $row['positionId']);
            if ($orderId !== null) {
                $this->dispatchTargetChanged($row['lineItemId'], $orderId, null, null, $row['target'], $row['supplierId'],
                    $row['internal'], $row['source'], $row['reason'] ?? self::REASON_AUTOMATIC, $context);
            }
        }
        $this->dispatcher->dispatch(new PositionsAssignedEvent($ordoOrderId, $context));
    }

    /**
     * Zuteilung von Hand ändern bzw. umleiten (Ziel und Lieferant, Z3), nur solange die Position nicht `locked` ist
     * (Status in AssignmentService::CHANGEABLE); der Grund ist Pflicht. Protokolliert alt und neu.
     * Ziel `internal` speichert den internen Lieferanten („INTERN“); ein interner Lieferant als Ziel `supplier` wird zu
     * `internal`.
     */
    public function setAssignment(string $positionId, ?string $target, ?string $supplierId, ?string $reason, Context $context): void
    {
        $position = $this->position($positionId, $context);
        if (!\in_array($position->getStateMachineState()?->getTechnicalName(), AssignmentService::CHANGEABLE, true)) {
            throw new \DomainException('Die Position ist schon beim Lieferanten bestellt bzw. in Produktion. Lieferant wechseln geht jetzt nur noch über „Stornieren und Lieferant wechseln“.');
        }
        [$target, $supplierId] = $this->normalizeAssignment($target, $supplierId);
        $this->applyAssignment($position, $target, $supplierId, self::requireReason($reason), $context);
    }

    /**
     * Grund ist Pflicht beim Umleiten (Z3/Z4).
     */
    public static function requireReason(?string $reason): string
    {
        if ($reason === null || trim($reason) === '') {
            throw new \DomainException('Bitte einen Grund für den Lieferantenwechsel angeben, z. B. „Comdatek hat Lieferengpass bis KW 49“.');
        }

        return trim($reason);
    }

    /**
     * Prüft Ziel und Lieferant und gleicht sie an: Ziel intern → interner Lieferant („INTERN“), interner Lieferant als
     * Ziel `supplier` → `internal`.
     *
     * @return array{0: ?string, 1: ?string} [target, supplierId]
     */
    public function normalizeAssignment(?string $target, ?string $supplierId): array
    {
        if ($target !== null && !\in_array($target, AssignmentService::TARGETS, true)) {
            throw new \DomainException('Unbekanntes Ziel.');
        }
        $supplierId = $supplierId !== null ? strtolower($supplierId) : null;
        if ($target === null) {
            $supplierId = null;
        } elseif ($target === AssignmentService::TARGET_INTERNAL) {
            if ($supplierId === null || !$this->assignmentService->isInternal($supplierId)) {
                $supplierId = $this->assignmentService->internalSupplierId();
            }
        } elseif ($supplierId === null || !$this->assignmentService->supplierExists($supplierId)) {
            throw new \DomainException('Bitte einen Lieferanten auswählen, z. B. den Vorschlag aus Mensura.');
        } elseif ($this->assignmentService->isInternal($supplierId)) {
            $target = AssignmentService::TARGET_INTERNAL;
        }

        return [$target, $supplierId];
    }

    /**
     * Speichert die Zuteilung von Hand mit Protokoll und Ereignis, ohne Status-Prüfung. Nur nach
     * normalizeAssignment(); ohne Prüfung nur für „Stornieren und umleiten“ (Z4) nach erfolgreichem Storno.
     */
    public function applyAssignment(OrdoPositionEntity $position, ?string $target, ?string $supplierId, string $reason, Context $context): void
    {
        $positionId = $position->getId();
        $context->scope(Context::SYSTEM_SCOPE, function (Context $context) use ($positionId, $target, $supplierId): void {
            $this->positionRepository->update([[
                'id' => $positionId,
                'target' => $target,
                'supplierId' => $supplierId,
                'assignmentSource' => AssignmentService::SOURCE_MANUAL,
            ]], $context);
        });

        $previousSupplierId = $position->getSupplierId() !== null ? strtolower($position->getSupplierId()) : null;
        $reason = trim($reason) !== '' ? trim($reason) : null;
        $internal = $target === AssignmentService::TARGET_INTERNAL;
        $names = $this->assignmentService->suppliers(array_values(array_filter([$previousSupplierId, $supplierId])));
        $this->log($position->getOrdoOrderId(), 'assigned', $reason, [
            'target' => $target,
            'supplierId' => $supplierId,
            'supplier' => $supplierId !== null ? ($names[$supplierId]['name'] ?? null) : null,
            'internal' => $internal,
            'previousTarget' => $position->getTarget(),
            'previousSupplierId' => $previousSupplierId,
            'previousSupplier' => $previousSupplierId !== null ? ($names[$previousSupplierId]['name'] ?? null) : null,
            'source' => AssignmentService::SOURCE_MANUAL,
        ], $context, $positionId);

        $orderId = $this->orderIdOf($position->getOrdoOrderId(), $context);
        if ($orderId !== null && ($previousSupplierId !== $supplierId || $position->getTarget() !== $target)) {
            $this->dispatchTargetChanged($position->getOrderLineItemId(), $orderId, $position->getTarget(), $previousSupplierId,
                $target, $supplierId, $internal, AssignmentService::SOURCE_MANUAL, $reason ?? self::REASON_MANUAL, $context);
        }
    }

    /**
     * Führt einen Statuswechsel aus und protokolliert ihn. Wirft eine Exception, wenn der Übergang nicht erlaubt ist.
     *
     * Fehler fremder Plugins brechen einen gespeicherten Wechsel nie ab (Testbericht F16): Shopware speichert den Status,
     * bevor es die Ereignisse der Zustandsmaschine (`state_machine.transition`, `state_enter/leave.*`) verschickt; wirft
     * dort ein Listener, steht der Wechsel schon. Dann laufen Protokoll und Ordos Folgen trotzdem (nur Log). Danach
     * `PositionStateChangedEvent` (Ordos eigene Folgen: Stand, Aufgaben, Senden an den Lieferanten, Abschluss) und zuletzt
     * das Flow-Ereignis `ordo.position.state_changed` für andere Plugins, Flows und Mails – beide abgesichert.
     */
    /**
     * Ab 1.52 (5.34.6/5.34.9): wie transition(), mit Zusatzwerten für `ordo.position.state_changed` (z. B. `moveId`,
     * `afterArtworkRequest`). Eigene Methode, damit die Signatur von transition() unverändert bleibt.
     *
     * @param array<string, mixed> $extra
     */
    public function transitionWithValues(string $positionId, string $action, ?string $reason, Context $context, array $extra): OrdoPositionEntity
    {
        $this->pendingValues = $extra;
        try {
            return $this->transition($positionId, $action, $reason, $context);
        } finally {
            $this->pendingValues = [];
        }
    }

    /** @var array<string, mixed> Zusatzwerte des laufenden transitionWithValues() */
    private array $pendingValues = [];

    public function transition(string $positionId, string $action, ?string $reason, Context $context): OrdoPositionEntity
    {
        $extra = $this->pendingValues;
        $this->pendingValues = [];
        $before = $this->position($positionId, $context);
        $from = $before->getStateMachineState()?->getTechnicalName();
        if (!OrdoAcl::mayHandle($from, $context)) {
            // Arbeitsbereiche: Produktion, Datenprüfung und Versand handeln nur in ihrer eigenen Warteschlange
            throw new MissingPrivilegeException([OrdoAcl::EDITOR]);
        }

        try {
            $this->stateMachineRegistry->transition(
                new Transition(PositionState::ENTITY, $positionId, $action, PositionState::FIELD),
                $context
            );
        } catch (\Throwable $e) {
            // nicht gewechselt (Übergang nicht erlaubt, gesperrt …): Fehler wie bisher nach außen
            if ($this->position($positionId, $context)->getStateMachineState()?->getTechnicalName() === $from) {
                throw $e;
            }
            $this->logger->error('Ordo: Fehler nach dem Statuswechsel in einem Listener der Zustandsmaschine (Wechsel ist gespeichert)', [
                'positionId' => $positionId,
                'event' => 'state_machine.' . PositionState::ENTITY,
                'action' => $action,
                'exception' => $e->getMessage(),
            ]);
        }

        $after = $this->position($positionId, $context);
        $to = $after->getStateMachineState()?->getTechnicalName();
        $reason = $reason !== null ? trim($reason) : null;

        $context->scope(Context::SYSTEM_SCOPE, function (Context $context) use ($positionId, $to, $reason): void {
            $this->positionRepository->update([[
                'id' => $positionId,
                'holdReason' => $to === PositionState::ON_HOLD ? ($reason ?: null) : null,
            ] + ($to !== PositionState::ON_HOLD ? ['holdByMoveId' => null] : [])], $context);
        });

        $this->log($after->getOrdoOrderId(), 'state_changed', $reason ?: null, [
            'action' => $action,
            'from' => $from,
            'to' => $to,
        ] + (isset($extra['moveId']) ? ['moveId' => $extra['moveId']] : []), $context, $positionId);

        // Paketschein storniert (InternalShipmentService::onCancelled): Rückschritt ohne Flow (keine Kundenmail), Zusatzwert `silent`
        $silent = ($extra['silent'] ?? false) === true;
        unset($extra['silent']);
        // ab 1.52 (5.34.14): Wechsel aus einer Verschiebung bzw. solange eingefroren gehen ohne Flow-Builder-Schnittstelle hinaus; ein
        // Wechsel auf dem Regelweg, der den eingefrorenen (oder einen späteren) Status erreicht, beendet das Einfrieren – vor den Folgen
        // (Stand), damit der echte Kundenstand wieder gesetzt wird
        $fromMove = isset($extra['moveId']) || ($this->moveExecution?->isRunning() ?? false);
        $moveId = \is_string($extra['moveId'] ?? null) ? $extra['moveId'] : $this->moveExecution?->currentMoveId();
        $freeze = $this->customerFreeze?->get($positionId);
        $internal = $fromMove || $freeze !== null || $silent;
        if ($freeze !== null && !$fromMove) {
            $end = FreezeRules::endsWith($freeze, $to);
            if ($end !== null && $this->customerFreeze?->end($positionId, $end, ['to' => $to, 'from' => $from])) {
                $internal = $silent || !FreezeRules::flowAfterEnd($freeze, $to);
                $freeze = $internal ? $freeze : null;
            }
        }

        try {
            // Ordos eigene Folgen; Listener, die fremden Code aufrufen, sichern sich selbst ab (SupplierOrderSubscriber, Stand)
            $this->dispatcher->dispatch(new PositionStateChangedEvent($positionId, $after->getOrdoOrderId(), $from, $to, $context));
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Folgen des Statuswechsels nicht vollständig ausgeführt (Wechsel ist gespeichert)', [
                'positionId' => $positionId,
                'event' => PositionStateChangedEvent::class,
                'exception' => $e->getMessage(),
            ]);
        }

        // benanntes Flow-Ereignis für andere Plugins (Opus 0.6: Job abbrechen bei `cancelled`), Vertrag 5.2; Flows und Mails
        // fremder Plugins dürfen den Wechsel nicht abbrechen
        try {
            $orderId = $this->orderIdOf($after->getOrdoOrderId(), $context);
            if ($orderId !== null) {
                $event = new PositionStateFlowEvent([
                    'positionId' => $positionId,
                    'lineItemId' => $after->getOrderLineItemId(),
                    'orderId' => $orderId,
                    'from' => $from,
                    'to' => $to,
                    'reason' => $reason ?: null,
                    'actor' => $this->user($context)['name'] ?? 'system',
                    // ab 1.22 (5.13.5): wieder frei nach einer angenommenen Anfrage an die Datenprüfung → Opus beginnt denselben Job ab RIP
                    'afterArtworkRequest' => $to === PositionState::RELEASED ? $this->acceptedArtworkRequest($positionId, $context) : null,
                    // ab 1.9 (F27 a): „Best.-Nr. - Pos.“ für Mails
                ] + ($this->positionNumber?->values($positionId) ?? ['positionNumber' => null, 'positionIndex' => null]), $context);
                // ab 1.52 (5.34.6/5.34.9): Zusatzwerte aus einer Verschiebung (`moveId`, `afterArtworkRequest`) überschreiben die Vorgabe
                if ($extra !== []) {
                    $event = new PositionStateFlowEvent(array_merge($event->getPosition(), $extra), $context);
                }
                if ($internal) {
                    // 5.34.14: gleicher Name, gleiche Werte, aber ohne FlowEventAware → kein Flow, keine Mail
                    $event = new PositionStateInternalEvent(array_merge($event->getPosition(), [
                        'moveId' => $moveId ?? ($freeze['moveId'] ?? null),
                        'customerFrozen' => $freeze !== null,
                    ]), $context);
                }
                $this->dispatcher->dispatch($event, $event->getName());
            }
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Flow-Ereignis nach dem Statuswechsel fehlgeschlagen (Wechsel ist gespeichert)', [
                'positionId' => $positionId,
                'event' => PositionStateFlowEvent::EVENT_NAME,
                'exception' => $e->getMessage(),
            ]);
        }

        return $after;
    }

    /**
     * @return list<array{action: string, to: string}>
     */
    public function availableTransitions(string $positionId, Context $context): array
    {
        return $this->transitionsOf($this->position($positionId, $context), $context);
    }

    /**
     * Erlaubte Wechsel aller Positionen einer Akte in einer Anfrage (F31 a, Vertrag 1.11): gleiche Regeln wie je Position,
     * Positionen ohne Wechsel mit []. Null, wenn die Akte fehlt.
     *
     * @return array<string, list<array{action: string, to: string}>>|null
     */
    public function availableTransitionsForOrder(string $ordoOrderId, Context $context): ?array
    {
        $exists = $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->ordoOrderRepository->searchIds(new Criteria([$ordoOrderId]), $c)->getTotal());
        if ($exists === 0) {
            return null;
        }
        $criteria = (new Criteria())->addFilter(new EqualsFilter('ordoOrderId', $ordoOrderId))->addAssociation('stateMachineState');
        $positions = $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->positionRepository->search($criteria, $c));
        $result = [];
        foreach ($positions as $position) {
            if ($position instanceof OrdoPositionEntity) {
                $result[$position->getId()] = $this->transitionsOf($position, $context);
            }
        }

        return $result;
    }

    /** @return list<array{action: string, to: string}> */
    private function transitionsOf(OrdoPositionEntity $position, Context $context): array
    {
        $result = [];
        if (!OrdoAcl::mayHandle($position->getStateMachineState()?->getTechnicalName(), $context)) {
            return $result;
        }
        foreach ($this->stateMachineRegistry->getAvailableTransitions(PositionState::ENTITY, $position->getId(), PositionState::FIELD, $context) as $transition) {
            $result[] = [
                'action' => $transition->getActionName(),
                'to' => $transition->getToStateMachineState()?->getTechnicalName() ?? '',
            ];
        }

        return $result;
    }

    /**
     * @param array<string, mixed>|null $payload
     */
    public function log(string $ordoOrderId, string $type, ?string $message, ?array $payload, Context $context, ?string $positionId = null): void
    {
        $user = $this->user($context);
        // ab 1.9 (F27 a): Einträge an einer Position beginnen mit „Best.-Nr. - Pos.“, payload.positionNumber
        if ($positionId !== null && $this->positionNumber !== null) {
            try {
                $number = $this->positionNumber->forPosition($positionId);
            } catch (\Throwable) {
                $number = null;
            }
            if ($number !== null) {
                $message = PositionNumber::prefix($number, $message);
                $payload = ($payload ?? []) + ['positionNumber' => $number];
            }
        }
        $context->scope(Context::SYSTEM_SCOPE, function (Context $context) use ($ordoOrderId, $type, $message, $payload, $positionId, $user): void {
            $this->eventRepository->create([[
                'id' => Uuid::randomHex(),
                'ordoOrderId' => $ordoOrderId,
                'positionId' => $positionId,
                'type' => $type,
                'message' => $message,
                'payload' => $payload,
                'userId' => $user['id'],
                'userName' => $user['name'],
            ]], $context);
        });
    }

    public function position(string $positionId, Context $context): OrdoPositionEntity
    {
        $criteria = (new Criteria([$positionId]))->addAssociation('stateMachineState');
        $position = $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->positionRepository->search($criteria, $c)->first());
        if (!$position instanceof OrdoPositionEntity) {
            throw new \InvalidArgumentException(\sprintf('Position %s nicht gefunden.', $positionId));
        }

        return $position;
    }

    /**
     * requestId der zuletzt angenommenen Anfrage an die Datenprüfung (Protokoll `artwork_request_decided`), wenn die Position
     * seitdem noch nicht wieder freigegeben war; sonst null.
     */
    private function acceptedArtworkRequest(string $positionId, Context $context): ?string
    {
        $criteria = (new Criteria())
            ->addFilter(new EqualsFilter('positionId', $positionId))
            ->addSorting(new \Shopware\Core\Framework\DataAbstractionLayer\Search\Sorting\FieldSorting('createdAt', 'DESC'))
            ->setLimit(30);
        try {
            $events = $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->eventRepository->search($criteria, $c));
        } catch (\Throwable) {
            return null;
        }
        $skippedCurrent = false;
        foreach ($events as $event) {
            $payload = $event->getPayload() ?? [];
            if ($event->getType() === 'state_changed' && ($payload['to'] ?? null) === PositionState::RELEASED) {
                // der gerade protokollierte Wechsel selbst zählt nicht
                if (!$skippedCurrent) {
                    $skippedCurrent = true;
                    continue;
                }

                return null;
            }
            if ($event->getType() === 'artwork_request_decided' && ($payload['decision'] ?? null) === 'accepted') {
                return \is_string($payload['requestId'] ?? null) ? $payload['requestId'] : null;
            }
        }

        return null;
    }

    private function orderIdOf(string $ordoOrderId, Context $context): ?string
    {
        $order = $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->ordoOrderRepository->search(new Criteria([$ordoOrderId]), $c)->first());

        return $order?->getOrderId();
    }

    private function dispatchTargetChanged(
        string $lineItemId,
        string $orderId,
        ?string $previousTarget,
        ?string $previousSupplierId,
        ?string $target,
        ?string $supplierId,
        bool $internal,
        string $source,
        string $reason,
        Context $context,
    ): void {
        // E-4c (Vertrag 1.48, 5.31.3): Namen der Lieferanten mitgeben, damit Partner (Opus) nicht in `ld_supplier` lesen
        $names = $this->assignmentService->suppliers(array_values(array_filter([$supplierId, $previousSupplierId])));
        $event = new PositionTargetChangedEvent([
            'lineItemId' => $lineItemId,
            'orderId' => $orderId,
            'previousSupplierId' => $previousSupplierId,
            'supplierId' => $supplierId,
            'supplierName' => $supplierId !== null ? ($names[strtolower($supplierId)]['name'] ?? null) : null,
            'previousSupplierName' => $previousSupplierId !== null ? ($names[strtolower($previousSupplierId)]['name'] ?? null) : null,
            'internal' => $internal,
            'reason' => $reason,
            'actor' => $this->user($context)['name'] ?? 'system',
            'target' => $target,
            'previousTarget' => $previousTarget,
            'source' => $source,
        ], $context);
        $this->dispatcher->dispatch($event, $event->getName());
    }

    /**
     * Benutzer aus dem Admin-Kontext; ohne Benutzer (Automatik, Shop, Konsole) bleibt die ID leer.
     *
     * @return array{id: ?string, name: ?string}
     */
    public function userName(Context $context): ?string
    {
        return $this->user($context)['name'];
    }

    /**
     * Benutzer aus dem Admin-Kontext (ID und Name), ohne Benutzer beides null.
     *
     * @return array{id: ?string, name: ?string}
     */
    public function actor(Context $context): array
    {
        return $this->user($context);
    }

    /**
     * @return array{id: ?string, name: ?string}
     */
    private function user(Context $context): array
    {
        $source = $context->getSource();
        $userId = $source instanceof AdminApiSource ? $source->getUserId() : null;
        if ($userId === null) {
            return ['id' => null, 'name' => null];
        }

        $user = $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->userRepository->search(new Criteria([$userId]), $c)->first());
        $name = $user ? trim($user->getFirstName() . ' ' . $user->getLastName()) : null;

        return ['id' => $userId, 'name' => $name ?: $user?->getUsername()];
    }
}
