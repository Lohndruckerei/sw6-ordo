<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Shipping;

use Lohndruckerei\Ordo\Event\PositionStateChangedEvent;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Stufe 4 (Vertrag 1.24, 5.15.3–5.15.6): nach jedem Statuswechsel einer Position Teillieferungen, Lieferstatus ohne Vectura und
 * „komplett versendet“ (Rechnung am Ende) nachführen. Nach Archiv/Abschluss (−300), damit der Stand „Abgeschlossen“ schon steht.
 */
class ShippingSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly ShippingService $shipping,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [PositionStateChangedEvent::class => ['onStateChanged', -400]];
    }

    public function onStateChanged(PositionStateChangedEvent $event): void
    {
        try {
            $this->shipping->onPositionStateChanged($event->ordoOrderId, $event->to, $event->context);
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Versandfolgen nach Statuswechsel fehlgeschlagen (Wechsel ist gespeichert)', ['ordoOrderId' => $event->ordoOrderId, 'exception' => $e->getMessage()]);
        }
    }
}
