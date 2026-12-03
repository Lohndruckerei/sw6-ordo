<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Subscriber;

use Lohndruckerei\Ordo\Service\ArtworkSync;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Event\OrderAware;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Hört lose auf die Proba-Ereignisse `proba.artwork.*` (nur der Name, keine Proba-Klassen) und gleicht danach die
 * Positionen der Bestellung mit dem aktuellen Proba-Status ab. Welches Ereignis kam, ist egal: maßgeblich ist der
 * Status aus `ArtworkStatusProvider`. Ein Fehler in Ordo darf Proba nie abbrechen – er wird nur protokolliert.
 */
class ArtworkSubscriber implements EventSubscriberInterface
{
    /**
     * Ereignisse laut INTEGRATION.md (auch noch nicht ausgelöste, sie schaden nicht). `status_changed` kommt bei jedem
     * Statuswechsel in Proba; die übrigen bleiben, weil die Reihenfolge nicht garantiert ist und ältere Proba-Stände
     * `status_changed` noch nicht kennen.
     */
    public const EVENTS = [
        'proba.artwork.status_changed', 'proba.artwork.uploaded', 'proba.artwork.quick_checked', 'proba.artwork.checked', 'proba.artwork.rejected',
        'proba.artwork.question', 'proba.artwork.approval_requested', 'proba.artwork.awaiting', 'proba.artwork.received',
        'proba.artwork.approved', 'proba.artwork.released', 'proba.artwork.superseded',
        // Aufgabenliste (E7): Akte notfalls anlegen, bevor TaskSubscriber die Aufgabe anlegt
        'proba.artwork.reminders_exhausted', 'proba.artwork.approval_reminders_exhausted',
    ];

    public function __construct(
        private readonly ArtworkSync $artworkSync,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // nach Proba-eigenen Listenern (Mails), damit deren Daten schon geschrieben sind
        return array_fill_keys(self::EVENTS, ['onArtworkEvent', -100]);
    }

    public function onArtworkEvent(object $event, string $eventName): void
    {
        $orderId = $event instanceof OrderAware ? $event->getOrderId() : null;
        if ($orderId === null && method_exists($event, 'getArtwork')) {
            $orderId = $event->getArtwork()['orderId'] ?? null;
        }
        if (!\is_string($orderId) || $orderId === '') {
            return;
        }

        try {
            $this->artworkSync->syncOrder($orderId, $eventName);
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Proba-Ereignis konnte nicht ausgewertet werden', [
                'event' => $eventName,
                'orderId' => $orderId,
                'exception' => $e->getMessage(),
            ]);
        }
    }
}
