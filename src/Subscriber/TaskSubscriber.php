<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Subscriber;

use Lohndruckerei\Ordo\Event\PositionsAssignedEvent;
use Lohndruckerei\Ordo\Event\PositionStateChangedEvent;
use Lohndruckerei\Ordo\Event\PositionTargetChangedEvent;
use Lohndruckerei\Ordo\Service\PositionState;
use Lohndruckerei\Ordo\Service\TaskRules;
use Lohndruckerei\Ordo\Service\StageEvents;
use Lohndruckerei\Ordo\Service\TaskService;
use Shopware\Core\Framework\Event\OrderAware;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Aufgabenliste (Vertrag admin-api.md 5.1): legt Aufgaben aus Ereignissen an und erledigt sie automatisch.
 * - Zuteilung (PositionsAssignedEvent) und `ordo.position.target_changed` → `target_open` abgleichen, außerdem
 *   `supplier_order_failed` (umgeleitet: keine offene Position des Lieferanten mehr);
 * - Position storniert → alle Aufgaben der Position erledigt; war sie beim Lieferanten bestellt, Aufgabe `supplier_cancel` (B1);
 * - Proba `proba.artwork.*` lose per Name: die beiden `…reminders_exhausted` legen Aufgaben an, jedes Ereignis
 *   gleicht die offenen Proba-Aufgaben mit dem aktuellen Stand ab. Ohne Proba kommen diese Ereignisse nie.
 * Alle Wege in TaskService fangen Fehler selbst ab (nur Log).
 */
class TaskSubscriber implements EventSubscriberInterface
{
    public function __construct(private readonly TaskService $tasks)
    {
    }

    public static function getSubscribedEvents(): array
    {
        // nach ArtworkSubscriber (-100), damit Akte und Positionsstatus schon nachgeführt sind
        $events = array_fill_keys(ArtworkSubscriber::EVENTS, ['onArtworkEvent', -110]);

        return $events + [
            PositionsAssignedEvent::class => 'onAssigned',
            PositionTargetChangedEvent::EVENT_NAME => 'onTargetChanged',
            PositionStateChangedEvent::class => 'onStateChanged',
            StageEvents::VECTURA_EVENT_CLASS => ['onShipmentStatus', -120],
        ];
    }

    public function onAssigned(PositionsAssignedEvent $event): void
    {
        $this->tasks->syncTargets($event->ordoOrderId);
    }

    public function onTargetChanged(object $event): void
    {
        if (!$event instanceof PositionTargetChangedEvent) {
            return;
        }
        foreach ($this->tasks->ordoOrderIds($event->getOrderId()) as $ordoOrderId) {
            $this->tasks->syncTargets($ordoOrderId);
            $this->tasks->syncSupplierFailed($ordoOrderId);
        }
    }

    public function onStateChanged(PositionStateChangedEvent $event): void
    {
        if ($event->to === PositionState::CANCELLED) {
            $this->tasks->resolvePosition($event->positionId, 'Position storniert');
            $this->tasks->syncSupplierFailed($event->ordoOrderId);
            // B1: nach dem Erledigen der übrigen – sonst schlösse resolvePosition die neue Aufgabe gleich wieder
            $this->tasks->raiseSupplierCancel($event->positionId, $event->ordoOrderId, $event->from);
        }
    }

    /** B1: Zustellproblem aus Vectura → Aufgabe `shipment_problem`; Vectura-Klasse nur als Name (lose). */
    public function onShipmentStatus(object $event): void
    {
        $key = method_exists($event, 'getKey') ? $event->getKey() : null;
        $payload = method_exists($event, 'getPayload') ? $event->getPayload() : null;
        if (\is_string($key) && \is_array($payload)) {
            $this->tasks->onShipmentStatus($key, $payload);
        }
    }

    public function onArtworkEvent(object $event, string $eventName): void
    {
        $artwork = method_exists($event, 'getArtwork') ? $event->getArtwork() : [];
        $artwork = \is_array($artwork) ? $artwork : [];
        if (isset(TaskRules::PROBA_EVENTS[$eventName])) {
            $this->tasks->onProbaEvent($eventName, $artwork);
        }
        $orderId = $event instanceof OrderAware ? $event->getOrderId() : ($artwork['orderId'] ?? null);
        if (\is_string($orderId) && $orderId !== '') {
            $this->tasks->syncArtwork($orderId);
        }
    }
}
