<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Move;

use Lohndruckerei\Ordo\Event\OrdoPathFlowEvent;
use Lohndruckerei\Ordo\Event\PathActionEvent;
use Lohndruckerei\Ordo\Event\PositionStateChangedEvent;
use Lohndruckerei\Ordo\Event\ProblemReportedEvent;
use Lohndruckerei\Ordo\Service\PositionState;
use Lohndruckerei\Ordo\Service\TaskRules;
use Lohndruckerei\Ordo\Service\TaskService;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Ordos eigene Auslöser für den Zustand offener Verschiebungen (Vertrag 1.52, admin-api.md 5.34.4):
 * - Aktion am Weg (`ordo.position.path_action`, `ordo.task.problem_reported`): `forward` schließt, alles andere setzt `started`;
 * - Statuswechsel durch einen Menschen (nicht die Verschiebung selbst): `started`;
 * - `opus.step.ready` (Ordo hört den Namen schon für den Statuskatalog, StageEvents::OPUS): steht die Zielstation nicht mehr im aktuellen
 *   Schritt des Wegs, schließt Ordo die Verschiebung (der Eigentümer hat die Arbeit an einer anderen Station als dran gemeldet).
 * Die Ereignisse aus `addStartEvents`/`addCustomerEvents` meldet MoveEventListener an (Namen erst zur Laufzeit bekannt).
 */
class MoveSubscriber implements EventSubscriberInterface
{
    /** Ereignisse, nach denen Ordo prüft, ob die Position die Zielstation verlassen hat (nur Namen, die Ordo ohnehin hört). */
    public const LEFT_CHECK_EVENTS = ['opus.step.ready', 'proba.artwork.status_changed'];

    public function __construct(
        private readonly MoveStateService $state,
        private readonly LoggerInterface $logger,
        // TaskService als Closure (TaskService kennt MoveStateService über einen Setter)
        private readonly ?\Closure $tasks = null,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        $events = [
            PathActionEvent::EVENT_NAME => ['onPathAction', -100],
            ProblemReportedEvent::EVENT_NAME => ['onPathAction', -100],
            PositionStateChangedEvent::class => ['onStateChanged', -100],
        ];
        foreach (self::LEFT_CHECK_EVENTS as $name) {
            $events[$name] = ['onOwnerReady', -300];
        }

        return $events;
    }

    public function onPathAction(OrdoPathFlowEvent $event): void
    {
        $data = $event->getData();
        $positionId = \is_string($data['positionId'] ?? null) ? $data['positionId'] : null;
        if ($positionId === null) {
            return;
        }
        if (($data['action'] ?? null) === 'forward') {
            $this->state->close([$positionId]);

            return;
        }
        if (MoveEventRules::isAutomatic($data['actor'] ?? null)) {
            return;
        }
        $this->state->markStarted([$positionId]);
    }

    public function onStateChanged(PositionStateChangedEvent $event): void
    {
        // Halt aus einer Verschiebung aufgehoben (z. B. „Fortsetzen“): Verschiebung schließen, Aufgabe `returned` erledigen
        if ($event->from === PositionState::ON_HOLD && $event->to !== PositionState::ON_HOLD) {
            $closed = $this->state->closeHeld($event->positionId);
            $tasks = $this->tasks !== null ? ($this->tasks)() : null;
            if ($closed !== null && $closed['taskId'] !== null && $tasks instanceof TaskService) {
                try {
                    $this->closeTaskById($closed['taskId'], $event->positionId, (string) $event->ordoOrderId, $tasks);
                } catch (\Throwable $e) {
                    $this->logger->error('Ordo: Aufgabe zur Verschiebung nicht erledigt', ['positionId' => $event->positionId, 'exception' => $e->getMessage()]);
                }
            }
        }
        // 5.34.4: Statuswechsel, auch durch ein Fach-Plugin (z. B. Freigabe in Proba) → hat die Position die Zielstation verlassen, ist die
        // Verschiebung `closed` (Befund Proba-Test 25.12.: moveIn blieb nach der Freigabe stehen)
        if ($event->from !== $event->to) {
            $this->state->closeIfLeft([$event->positionId], Context::createDefaultContext());
        }
        $source = $event->context->getSource();
        if (!$source instanceof AdminApiSource || $source->getUserId() === null) {
            // Automatik setzt nie `started`
            return;
        }
        $this->state->markStarted([$event->positionId]);
    }

    public function onOwnerReady(object $event, string $eventName): void
    {
        try {
            $read = MoveEventRules::read($event, explode('.', $eventName)[0]);
            if ($read === null) {
                return;
            }
            $positionIds = [...$read['positionIds'], ...$this->state->positionsOfLineItems($read['lineItemIds'])];
            if ($positionIds !== []) {
                // Weg mit Systemrechten lesen: das Ereignis kann aus einem fremden Ablauf ohne Ordo-Rechte kommen
                $this->state->closeIfLeft($positionIds, Context::createDefaultContext());
            }
        } catch (\Throwable $e) {
            $this->logger->warning('Ordo: Meldung des Eigentümers für „Verschieben“ nicht auswertbar', ['event' => $eventName, 'exception' => $e->getMessage()]);
        }
    }

    private function closeTaskById(string $taskId, string $positionId, string $ordoOrderId, TaskService $tasks): void
    {
        $tasks->closeRow(['id' => $taskId, 'type' => TaskRules::RETURNED, 'ordoOrderId' => $ordoOrderId, 'positionId' => $positionId], 'Halt aufgehoben, Position fortgesetzt');
    }
}
