<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Subscriber;

use Lohndruckerei\Ordo\Core\Ordo\Insight\DunningHintService;
use Lohndruckerei\Ordo\Service\ArtworkSync;
use Lohndruckerei\Ordo\Service\OfferService;
use Lohndruckerei\Ordo\Service\OrderFileService;
use Lohndruckerei\Ordo\Service\PaymentRequestService;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Cart\Event\CheckoutOrderPlacedEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Auftragsannahme: Zu jeder neuen Bestellung entsteht die Auftragsakte mit Positionen im Status „Neu“.
 * Ein Fehler hier darf die Bestellung des Kunden nie verhindern – er wird nur protokolliert;
 * fehlende Akten legt `bin/console ordo:order:sync` nachträglich an.
 * Danach bei Vorkasse die Zahlungsaufforderung (F26, Vertrag 1.8, 5.5): seit F30 a nur eingereiht (Warteschlange), der Beleg
 * entsteht im Hintergrund und kommt mit der Mail „Ordo: Zahlungsinformation“ zum Kunden, nicht mehr mit der Bestellbestätigung.
 * Danach: Positionen aus einem Angebot (Payload `ldOrdoOffer`) verbinden Angebot und Bestellung (Vertrag 1.15, 5.9.2).
 * Zuletzt: Hinweis bei hoher Mahnstufe aus Pecunia (Vertrag 1.25, 5.16.7).
 */
class OrderPlacedSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly OrderFileService $orderFileService,
        private readonly LoggerInterface $logger,
        private readonly ?PaymentRequestService $paymentRequests = null,
        private readonly ?ArtworkSync $artworkSync = null,
        private readonly ?OfferService $offers = null,
        private readonly ?DunningHintService $dunningHints = null,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [CheckoutOrderPlacedEvent::class => 'onOrderPlaced'];
    }

    public function onOrderPlaced(CheckoutOrderPlacedEvent $event): void
    {
        try {
            $this->orderFileService->ensure($event->getOrderId(), $event->getContext());
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Auftragsakte konnte nicht angelegt werden', [
                'orderId' => $event->getOrderId(),
                'exception' => $e->getMessage(),
            ]);

            return;
        }
        // Positionen ohne Druck kommt kein Proba-Ereignis: gleich abgleichen (Zahlungstor bzw. „Für Produktion frei“)
        try {
            $this->artworkSync?->syncOrder($event->getOrderId(), 'order_placed');
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Abgleich nach Bestelleingang fehlgeschlagen', ['orderId' => $event->getOrderId(), 'exception' => $e->getMessage()]);
        }
        $this->paymentRequests?->afterOrderPlaced($event->getOrderId()); // wirft nie
        $this->offers?->afterOrderPlaced($event->getOrderId(), $event->getContext()); // wirft nie
        $this->dunningHints?->afterOrderPlaced($event->getOrderId()); // ab 1.25 (5.16.7), wirft nie
    }
}
