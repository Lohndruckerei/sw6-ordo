<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

use Shopware\Core\Checkout\Order\OrderDefinition;
use Shopware\Core\Content\Flow\Dispatching\Aware\ScalarValuesAware;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Event\EventData\EntityType;
use Shopware\Core\Framework\Event\EventData\EventDataCollection;
use Shopware\Core\Framework\Event\EventData\ObjectType;
use Shopware\Core\Framework\Event\FlowEventAware;
use Shopware\Core\Framework\Event\OrderAware;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Zahlungstor (KONZEPT E30, Vertrag admin-api.md 1.1, 5.3): Wechsel „geklärt“ ↔ „nicht geklärt“ einer Bestellung nach der
 * Bestellung. Andere Plugins hören lose auf den Namen und lesen `getValues()['payment']`:
 * `{orderId, eventId, occurredAt, cleared, reason, actor: {type, userId, name}}`. Im Flow Builder mit `order` und `payment`.
 */
abstract class PaymentClearanceEvent extends Event implements FlowEventAware, OrderAware, ScalarValuesAware
{
    /**
     * @param array{orderId: string, eventId: string, occurredAt: string, cleared: bool, reason: ?string, actor: array{type: string, userId: ?string, name: ?string}} $payment
     */
    public function __construct(
        private readonly array $payment,
        private readonly Context $context,
    ) {
    }

    public static function getAvailableData(): EventDataCollection
    {
        return (new EventDataCollection())
            ->add('order', new EntityType(OrderDefinition::class))
            ->add('payment', new ObjectType());
    }

    public function getContext(): Context
    {
        return $this->context;
    }

    public function getOrderId(): string
    {
        return $this->payment['orderId'];
    }

    /**
     * @return array<string, mixed>
     */
    public function getPayment(): array
    {
        return $this->payment;
    }

    /**
     * @return array<string, mixed>
     */
    public function getValues(): array
    {
        return ['payment' => $this->payment];
    }
}
