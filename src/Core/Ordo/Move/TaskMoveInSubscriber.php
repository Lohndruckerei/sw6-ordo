<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Move;

use Lohndruckerei\Ordo\Core\Ordo\Task\OrdoTaskEntity;
use Lohndruckerei\Ordo\Service\TaskRules;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityLoadedEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Setzt `moveIn` (Vertrag 1.52, admin-api.md 5.34.4) an den gelesenen Aufgaben `moved` und `returned`, wenn sie aus einer noch offenen
 * bzw. begonnenen Verschiebung stammen (`data.moveId`). Eine Abfrage je Ladevorgang; Fehler stören das Lesen nicht.
 */
class TaskMoveInSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly MoveInfoService $info,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return ['ld_ordo_task.loaded' => 'onLoaded'];
    }

    public function onLoaded(EntityLoadedEvent $event): void
    {
        $tasks = [];
        foreach ($event->getEntities() as $task) {
            if ($task instanceof OrdoTaskEntity && \in_array($task->getType(), [TaskRules::MOVED, TaskRules::RETURNED], true)
                && \is_string($task->getData()['moveId'] ?? null)) {
                $tasks[] = $task;
            }
        }
        if ($tasks === []) {
            return;
        }
        try {
            $moveIn = $this->info->moveInForMoves(array_map(static fn (OrdoTaskEntity $task): string => (string) $task->getData()['moveId'], $tasks), $event->getContext());
            foreach ($tasks as $task) {
                $task->setMoveIn($moveIn[strtolower((string) $task->getData()['moveId'])] ?? null);
            }
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Kennzeichen „verschoben“ an Aufgaben nicht gesetzt', ['exception' => $e->getMessage()]);
        }
    }
}
