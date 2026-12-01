<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Subscriber;

use Lohndruckerei\Ordo\Service\CustomerProgressLoader;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\Struct\ArrayStruct;
use Shopware\Storefront\Page\Account\Order\AccountOrderDetailPageLoadedEvent;
use Shopware\Storefront\Page\Account\Order\AccountOrderPageLoadedEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Kundensicht im Shop (Vertrag docs/contract 0.1): hängt den Auftragsstand als Erweiterung `ldOrdoProgress` an die
 * Bestellungen von „Meine Bestellungen“ und der Ajax-Detailansicht. Das Frontend rendert daraus in Twig; der
 * Kontext-Token bleibt im Server. Ein Fehler hier darf das Kundenkonto nie stören – ohne Erweiterung zeigt das
 * Frontend einfach nichts zusätzlich an.
 */
class AccountProgressSubscriber implements EventSubscriberInterface
{
    public const EXTENSION = 'ldOrdoProgress';

    public function __construct(
        private readonly CustomerProgressLoader $loader,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            AccountOrderPageLoadedEvent::class => 'onOrderList',
            AccountOrderDetailPageLoadedEvent::class => 'onOrderDetail',
        ];
    }

    public function onOrderList(AccountOrderPageLoadedEvent $event): void
    {
        $orders = [];
        foreach ($event->getPage()->getOrders()->getEntities() as $order) {
            if ($order instanceof OrderEntity) {
                $orders[] = $order;
            }
        }
        $this->attach($orders, $event->getSalesChannelContext()->getLanguageId());
    }

    public function onOrderDetail(AccountOrderDetailPageLoadedEvent $event): void
    {
        $this->attach([$event->getPage()->getOrder()], $event->getSalesChannelContext()->getLanguageId());
    }

    /**
     * @param list<OrderEntity> $orders
     */
    private function attach(array $orders, string $languageId): void
    {
        if ($orders === []) {
            return;
        }

        try {
            $progress = $this->loader->load(array_map(static fn (OrderEntity $order): string => $order->getId(), $orders), $languageId);
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Auftragsstand für das Kundenkonto konnte nicht geladen werden', ['exception' => $e->getMessage()]);

            return;
        }

        foreach ($orders as $order) {
            if (isset($progress[$order->getId()])) {
                $order->addExtension(self::EXTENSION, new ArrayStruct($progress[$order->getId()]));
            }
        }
    }
}
