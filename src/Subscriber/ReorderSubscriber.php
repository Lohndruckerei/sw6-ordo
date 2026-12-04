<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Subscriber;

use Lohndruckerei\Ordo\Service\ReorderRules;
use Lohndruckerei\Ordo\Service\ReorderService;
use Lohndruckerei\Ordo\Service\StageEvents;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Kennzeichen „Nachbestellung“ (Proba Q49): hört nur nach dem Namen auf `proba.artwork.reused` und
 * `ld_partnerportal.reorder.placed` (keine Klassen von Proba oder Partnerportal). Fehlt ein Plugin, kommt sein Ereignis nie.
 */
class ReorderSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly ReorderService $reorderService,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            ReorderRules::EVENT_REUSED => 'onReused',
            ReorderRules::EVENT_PLACED => 'onPlaced',
        ];
    }

    public function onReused(object $event): void
    {
        try {
            $this->reorderService->reused(StageEvents::data($event));
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: proba.artwork.reused nicht auswertbar.', ['exception' => $e->getMessage()]);
        }
    }

    public function onPlaced(object $event): void
    {
        try {
            $this->reorderService->placed(StageEvents::data($event));
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: ld_partnerportal.reorder.placed nicht auswertbar.', ['exception' => $e->getMessage()]);
        }
    }
}
