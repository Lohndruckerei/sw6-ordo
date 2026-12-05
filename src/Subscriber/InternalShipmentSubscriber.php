<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Subscriber;

use Lohndruckerei\Ordo\Service\InternalShipmentService;
use Lohndruckerei\Ordo\Service\StageEvents;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * KONZEPT E33: Vectura `ShipmentStatusEvent` (nach Klassennamen, ohne Vectura-Klassen) → interne Positionen auf
 * „Versendet“. Läuft vor dem Statuskatalog (StageSubscriber -200), damit der Status schon steht. Wirft nie.
 */
class InternalShipmentSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly InternalShipmentService $service,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [StageEvents::VECTURA_EVENT_CLASS => ['onShipmentStatus', -150]];
    }

    public function onShipmentStatus(object $event): void
    {
        try {
            $key = method_exists($event, 'getKey') ? $event->getKey() : null;
            if (!\is_string($key)) {
                return;
            }
            $this->service->onShipped($key, StageEvents::data($event));
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Vectura-Sendung für interne Positionen nicht auswertbar', ['exception' => $e->getMessage()]);
        }
    }
}
