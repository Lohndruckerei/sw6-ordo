<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Service6;

use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Struct\ArrayStruct;
use Shopware\Storefront\Page\Account\Order\AccountOrderDetailPageLoadedEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Seitenerweiterung `ldOrdoInquiry` an der Bestell-Detailseite im Kundenkonto (Vertrag 1.26, 5.17.6): die `options`
 * des Kundendienstes, damit das Theme das Anfrageformular ohne Kontext-Token rendern kann (wie `ldOrdoProgress`).
 */
class InquiryPageSubscriber implements EventSubscriberInterface
{
    public const EXTENSION = 'ldOrdoInquiry';

    public function __construct(
        private readonly InquiryCustomerService $customer,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [AccountOrderDetailPageLoadedEvent::class => 'onOrderDetail'];
    }

    public function onOrderDetail(AccountOrderDetailPageLoadedEvent $event): void
    {
        $context = $event->getSalesChannelContext();
        $customer = $context->getCustomer();
        $order = $event->getPage()->getOrder();
        if ($customer === null) {
            return;
        }
        try {
            $options = $this->customer->options($order->getId(), [$customer->getId()], $context->getContext(), $context->getSalesChannelId());
            $order->addExtension(self::EXTENSION, new ArrayStruct($options));
        } catch (\Throwable $e) {
            $this->logger->warning('Ordo: Anfrage-Optionen für die Bestellseite nicht geladen.', ['exception' => $e->getMessage()]);
        }
    }
}
