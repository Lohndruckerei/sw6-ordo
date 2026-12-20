<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Lohndruckerei\Ordo\Subscriber\OrderStateSubscriber;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(handles: OrderStateSyncMessage::class)]
final class OrderStateSyncHandler
{
    public function __construct(private readonly OrderStateSubscriber $subscriber)
    {
    }

    public function __invoke(OrderStateSyncMessage $message): void
    {
        $this->subscriber->sync($message->ordoOrderId, true);
    }
}
