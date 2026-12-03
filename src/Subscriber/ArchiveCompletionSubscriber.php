<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Subscriber;

use Lohndruckerei\Ordo\Archive\ArchiveRetention;
use Lohndruckerei\Ordo\Event\PositionStateChangedEvent;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Ordo Archiv (8a): Abschluss der Akte (Beginn der Aufbewahrungsfrist) nach jedem Statuswechsel einer Position nachführen.
 */
class ArchiveCompletionSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly ArchiveRetention $retention,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [PositionStateChangedEvent::class => 'onStateChanged'];
    }

    public function onStateChanged(PositionStateChangedEvent $event): void
    {
        try {
            $this->retention->updateCompletion($event->ordoOrderId);
        } catch (\Throwable $e) {
            // der Statuswechsel selbst ist gespeichert; der Abschluss wird beim nächsten Wechsel nachgeführt
            $this->logger->error('Ordo Archiv: Abschluss der Akte nicht nachgeführt.', ['ordoOrderId' => $event->ordoOrderId, 'exception' => $e]);
        }
    }
}
