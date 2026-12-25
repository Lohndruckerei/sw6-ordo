<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Subscriber;

use Lohndruckerei\Ordo\Service\InternalShipmentService;
use Lohndruckerei\Ordo\Service\ShipmentCancelRules;
use Lohndruckerei\Ordo\Service\StageEvents;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * KONZEPT E33: Vectura `ShipmentStatusEvent` (nach Klassennamen, ohne Vectura-Klassen) → interne Positionen auf
 * „Komplett versendet“. Läuft vor dem Statuskatalog (StageSubscriber -200), damit der Status schon steht. Ab E34 (Vertrag 1.5)
 * setzt er auch den Stand zu `ld_vectura.shipment.shipped` je Position (Teil- oder ganze Menge). Seit V3 auch
 * Lieferanten-Positionen in der Sendung (außer `ordo:…` und Ersatzsendungen). Ohne Vectura wird das Ereignis nie ausgelöst
 * (nur der Klassenname als String, kein `use`); fehlt die Klasse, ist der Subscriber ohne Wirkung. Wirft nie.
 * `ld_vectura.shipment.cancelled` (Paketschein storniert) geht an InternalShipmentService::onCancelled.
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
            if ($key === ShipmentCancelRules::EVENT) {
                // Paketschein storniert: Positionen zurück auf „Versandbereit“, soweit keine andere gültige Sendung sie trägt
                $this->service->onCancelled($key, StageEvents::data($event));

                return;
            }
            $read = StageEvents::read(StageEvents::VECTURA_EVENT_CLASS, $event);
            $this->service->onShipped($key, StageEvents::data($event), \is_array($read['meta'] ?? null) ? $read['meta'] : []);
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Vectura-Sendung für interne Positionen nicht auswertbar', ['exception' => $e->getMessage()]);
        }
    }
}
