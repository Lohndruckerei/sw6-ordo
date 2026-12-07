<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Storefront\Subscriber;

use Lohndruckerei\Ordo\Storefront\ComplaintWindow;
use Lohndruckerei\Ordo\Subscriber\AccountProgressSubscriber;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Struct\ArrayStruct;
use Shopware\Storefront\Page\Account\Order\AccountOrderDetailPageLoadedEvent;
use Shopware\Storefront\Page\Account\Order\AccountOrderPageLoadedEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Kundenkonto: hängt `ldOrdoComplaint` ({open, expired, until, positions{lineItemId: {open, expired, until}}}) an die
 * Bestellungen von „Meine Bestellungen“ und der Ajax-Detailansicht. Läuft nach AccountProgressSubscriber (braucht
 * ldOrdoProgress). Ein Fehler hier darf das Kundenkonto nie stören – ohne Erweiterung zeigt das Frontend keinen Knopf.
 */
class AccountComplaintSubscriber implements EventSubscriberInterface
{
    public const EXTENSION = 'ldOrdoComplaint';

    public function __construct(
        private readonly ComplaintWindow $window,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            AccountOrderPageLoadedEvent::class => ['onOrderList', -10],
            AccountOrderDetailPageLoadedEvent::class => ['onOrderDetail', -10],
        ];
    }

    public function onOrderList(AccountOrderPageLoadedEvent $event): void
    {
        foreach ($event->getPage()->getOrders()->getEntities() as $order) {
            if ($order instanceof OrderEntity) {
                $this->attach($order, $event->getContext());
            }
        }
    }

    public function onOrderDetail(AccountOrderDetailPageLoadedEvent $event): void
    {
        $this->attach($event->getPage()->getOrder(), $event->getContext());
    }

    private function attach(OrderEntity $order, Context $context): void
    {
        $progress = $order->getExtension(AccountProgressSubscriber::EXTENSION);
        if (!$progress instanceof ArrayStruct || ($progress->get('tracked') ?? false) !== true) {
            return;
        }

        try {
            $window = $this->window->forOrder($progress->all(), $context);
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Reklamationsfrist für das Kundenkonto konnte nicht bestimmt werden', ['exception' => $e->getMessage()]);

            return;
        }

        $order->addExtension(self::EXTENSION, new ArrayStruct($window));
    }
}
