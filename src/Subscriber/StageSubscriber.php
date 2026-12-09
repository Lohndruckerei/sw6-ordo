<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Subscriber;

use Lohndruckerei\Ordo\Event\PositionStateChangedEvent;
use Lohndruckerei\Ordo\Service\ProductionStateService;
use Lohndruckerei\Ordo\Service\StageEvents;
use Lohndruckerei\Ordo\Service\StageService;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Cart\Event\CheckoutOrderPlacedEvent;
use Shopware\Core\Framework\Context;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Statuskatalog (KONZEPT E25, Vertrag admin-api.md 5.2): nimmt die Ereignisse aus StageEvents::NAMES nach ihrem Namen an
 * (keine Klassen von Proba, Opus, Vectura oder Partnerportal) und setzt den Stand über StageService. Fehlt ein Plugin, kommt sein
 * Ereignis nie; ein Fehler hier bricht das auslösende Plugin nie ab (nur Log).
 */
class StageSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly StageService $stageService,
        private readonly LoggerInterface $logger,
        private readonly ?ProductionStateService $productionState = null,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // nach den übrigen Listenern (Akte anlegen, ArtworkSync, Aufgaben), damit Positionen und Status schon stehen
        $events = array_fill_keys(array_diff(StageEvents::NAMES, [StageEvents::SHOPWARE_ORDER_PLACED, StageEvents::ORDO_STATE_CHANGED, StageEvents::ORDO_ORDER_COMPLETED]), ['onEvent', -200]);
        $events[StageEvents::VECTURA_EVENT_CLASS] = ['onEvent', -200];
        // Shopware sendet die Bestellung unter dem Klassennamen, Ordo seinen Statuswechsel ebenso
        $events[CheckoutOrderPlacedEvent::class] = ['onOrderPlaced', -200];
        $events[PositionStateChangedEvent::class] = ['onPositionStateChanged', -200];
        // Opus Umleiten: nur Protokoll je Position, kein Stand
        $events[StageEvents::OPUS_REROUTED] = ['onRerouted', -200];
        // Partnerportal: Kommission und Referenz nur ins Protokoll
        foreach (array_keys(StageEvents::PROTOCOL_ONLY) as $name) {
            $events[$name] = ['onProtocolEvent', -200];
        }

        return $events;
    }

    public function onEvent(object $event, string $eventName): void
    {
        $this->handle($eventName, $event);
    }

    public function onOrderPlaced(CheckoutOrderPlacedEvent $event): void
    {
        $this->handle(StageEvents::SHOPWARE_ORDER_PLACED, $event);
    }

    public function onPositionStateChanged(PositionStateChangedEvent $event): void
    {
        $this->handle(StageEvents::ORDO_STATE_CHANGED, $event);
    }

    public function onProtocolEvent(object $event, string $eventName): void
    {
        try {
            $protocol = StageEvents::readProtocol($eventName, $event);
            if ($protocol !== null) {
                $this->stageService->protocol($protocol, Context::createDefaultContext());
            }
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Partnerportal-Ereignis nicht auswertbar', ['event' => $eventName, 'exception' => $e->getMessage()]);
        }
    }

    public function onRerouted(object $event, string $eventName): void
    {
        try {
            $rerouted = StageEvents::readRerouted($eventName, $event);
            if ($rerouted !== null) {
                $this->stageService->rerouted($rerouted, Context::createDefaultContext());
            }
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Opus-Umleiten nicht auswertbar', ['event' => $eventName, 'exception' => $e->getMessage()]);
        }
    }

    private function handle(string $eventName, object $event): void
    {
        try {
            $read = StageEvents::read($eventName, $event);
            if ($read === null || $read['eventName'] === StageEvents::VECTURA_SHIPPED) {
                // `shipped`: Stand je Position (Teil- oder ganze Menge) setzt InternalShipmentService (KONZEPT E34)
                return;
            }
            // zuerst der technische Status (In Produktion, Versandbereit), dann der Stand aus Opus, damit er zuletzt steht
            $this->productionState?->handle($read);
            $context = method_exists($event, 'getContext') && $event->getContext() instanceof Context ? $event->getContext() : Context::createDefaultContext();
            $this->stageService->handle($read, $context);
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Ereignis für den Stand nicht auswertbar', ['event' => $eventName, 'exception' => $e->getMessage()]);
        }
    }
}
