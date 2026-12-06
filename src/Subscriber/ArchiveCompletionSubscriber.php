<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Subscriber;

use Lohndruckerei\Ordo\Archive\ArchiveRetention;
use Lohndruckerei\Ordo\Event\PositionStateChangedEvent;
use Lohndruckerei\Ordo\Service\StageService;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Ordo Archiv (8a): Abschluss der Akte (Beginn der Aufbewahrungsfrist) nach jedem Statuswechsel einer Position nachführen.
 * Ist der Auftrag damit abgeschlossen, setzt StageService „Abgeschlossen“ (`ordo.order.completed`, Vertrag 5.2) – nach dem
 * Stand aus dem Statuswechsel selbst (StageSubscriber, -200), damit der Verlauf z. B. „Komplett versendet“ vor „Abgeschlossen“ zeigt.
 */
class ArchiveCompletionSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly ArchiveRetention $retention,
        private readonly LoggerInterface $logger,
        private readonly ?StageService $stageService = null,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [PositionStateChangedEvent::class => ['onStateChanged', -300]];
    }

    public function onStateChanged(PositionStateChangedEvent $event): void
    {
        try {
            $complete = $this->retention->updateCompletion($event->ordoOrderId);
        } catch (\Throwable $e) {
            // der Statuswechsel selbst ist gespeichert; der Abschluss wird beim nächsten Wechsel nachgeführt
            $this->logger->error('Ordo Archiv: Abschluss der Akte nicht nachgeführt.', ['ordoOrderId' => $event->ordoOrderId, 'exception' => $e]);

            return;
        }
        if ($complete) {
            $this->stageService?->completeOrder($event->ordoOrderId, $event->context);
        }
    }
}
