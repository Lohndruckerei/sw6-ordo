<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Subscriber;

use Lohndruckerei\Ordo\Service\PaymentRequestService;
use Shopware\Core\Checkout\Order\OrderEvents;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Zahlungsaufforderung neu erzeugen, wenn sich der Betrag einer Bestellung ändert (F26, Vertrag 1.8, 5.5): nur Schreibvorgänge
 * der Live-Version, die Betrag oder Währung berühren; ob wirklich neu erzeugt wird, entscheidet PaymentRequestService.
 */
class PaymentRequestSubscriber implements EventSubscriberInterface
{
    /** Felder der Bestellung, die den Betrag der Aufforderung ändern können. */
    public const AMOUNT_FIELDS = ['price', 'amountTotal', 'amountNet', 'currencyId'];

    public function __construct(private readonly PaymentRequestService $paymentRequests)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [OrderEvents::ORDER_WRITTEN_EVENT => 'onOrderWritten'];
    }

    public function onOrderWritten(EntityWrittenEvent $event): void
    {
        $orderIds = [];
        foreach ($event->getWriteResults() as $result) {
            $payload = $result->getPayload();
            $id = $result->getPrimaryKey();
            $id = \is_array($id) ? ($id['id'] ?? null) : $id;
            if (!\is_string($id) || !self::relevant($payload)) {
                continue;
            }
            $orderIds[] = $id;
        }
        if ($orderIds !== []) {
            $this->paymentRequests->afterOrdersWritten($orderIds); // wirft nie
        }
    }

    /** @param array<string, mixed> $payload */
    public static function relevant(array $payload): bool
    {
        if (isset($payload['versionId']) && $payload['versionId'] !== Defaults::LIVE_VERSION) {
            return false;
        }

        return array_intersect(self::AMOUNT_FIELDS, array_keys($payload)) !== [];
    }
}
