<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Subscriber;

use Lohndruckerei\Ordo\Core\Ordo\Order\OrdoOrderEntity;
use Lohndruckerei\Ordo\Service\DunningLogService;
use Lohndruckerei\Ordo\Service\DunningRules;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityLoadedEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Mahnwesen von Pecunia nur lesend in der Akte (Vertrag 1.17, 5.10): hört nur nach dem Namen auf
 * `pecunia.dunning.sent|collection` und `pecunia.customer.invoice_blocked|unblocked` (keine Klassen von Pecunia; ohne
 * Pecunia kommt kein Ereignis) und setzt beim Lesen der Akte `invoiceBlocked`. Fehler stören weder Pecunia noch das Lesen.
 */
class DunningSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly DunningLogService $dunningLog,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            DunningRules::EVENT_SENT => 'onPecunia',
            DunningRules::EVENT_COLLECTION => 'onPecunia',
            DunningRules::EVENT_BLOCKED => 'onPecunia',
            DunningRules::EVENT_UNBLOCKED => 'onPecunia',
            'ld_ordo_order.loaded' => 'onLoaded',
        ];
    }

    public function onPecunia(object $event, ?string $eventName = null): void
    {
        $name = $eventName ?? (method_exists($event, 'getName') ? (string) $event->getName() : '');
        try {
            $this->dunningLog->record($name, DunningRules::values($event));
        } catch (\Throwable $e) {
            $this->logger->error(\sprintf('Ordo: %s nicht ins Protokoll übernommen.', $name), ['exception' => $e->getMessage()]);
        }
    }

    public function onLoaded(EntityLoadedEvent $event): void
    {
        $orders = array_filter($event->getEntities(), static fn ($e): bool => $e instanceof OrdoOrderEntity && $e->getInvoiceBlocked() === null);
        if ($orders === []) {
            return;
        }
        try {
            $blocked = $this->dunningLog->invoiceBlocked(array_map(static fn (OrdoOrderEntity $o): string => $o->getId(), array_values($orders)));
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: invoiceBlocked nicht gelesen', ['exception' => $e->getMessage()]);

            return;
        }
        foreach ($orders as $order) {
            $order->setInvoiceBlocked($blocked[strtolower($order->getId())] ?? DunningRules::invoiceBlocked(null));
        }
    }
}
