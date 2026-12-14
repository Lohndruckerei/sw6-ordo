<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Subscriber;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Core\Ordo\Shipping\ShippingService;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Document\DocumentEvents;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenEvent;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Welle 1 O9 (Vertrag 1.27, 5.15.6): Entsteht zu einer Bestellung eine Rechnung (von Hand in Shopware, über Pecunia oder „Rechnung erneut
 * erstellen“), schließt Ordo die offene Aufgabe „Rechnung nicht erstellt“ automatisch.
 */
class InvoiceDocumentSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly Connection $connection,
        private readonly ShippingService $shipping,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [DocumentEvents::DOCUMENT_WRITTEN_EVENT => 'onDocumentWritten'];
    }

    public function onDocumentWritten(EntityWrittenEvent $event): void
    {
        $ids = array_values(array_filter($event->getIds(), static fn ($id): bool => \is_string($id) && Uuid::isValid($id)));
        if ($ids === []) {
            return;
        }
        try {
            $orderIds = $this->connection->fetchFirstColumn(
                'SELECT DISTINCT LOWER(HEX(d.`order_id`)) FROM `document` d JOIN `document_type` t ON t.`id` = d.`document_type_id`
                 WHERE d.`id` IN (:ids) AND t.`technical_name` IN (:types)',
                ['ids' => Uuid::fromHexToBytesList($ids), 'types' => ShippingService::INVOICE_TYPES],
                ['ids' => ArrayParameterType::BINARY, 'types' => ArrayParameterType::STRING],
            );
            foreach ($orderIds as $orderId) {
                $ordoOrderId = $this->shipping->ordoOrderIdOf((string) $orderId);
                if ($ordoOrderId !== null) {
                    $this->shipping->invoiceDone($ordoOrderId);
                }
            }
        } catch (\Throwable $e) {
            $this->logger->warning('Ordo: Aufgabe „Rechnung nicht erstellt“ nicht geschlossen', ['exception' => $e->getMessage()]);
        }
    }
}
