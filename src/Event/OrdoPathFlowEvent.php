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
 * Grundform der Ereignisse aus Stationen Stufe 2 (Vertrag 1.22, admin-api.md 5.13.6): im Flow Builder mit `order` und den
 * Werten unter `getValues()[VALUES_KEY]` (`path`, bei `ordo.artwork.request` `request`). Andere Plugins hören lose auf den Namen.
 * Immer dabei: `positionId`, `lineItemId`, `orderId`, `actor`, `reason`, `eventId`.
 */
abstract class OrdoPathFlowEvent extends Event implements FlowEventAware, OrderAware, ScalarValuesAware
{
    public const EVENT_NAME = '';
    public const VALUES_KEY = 'path';

    /** @param array<string, mixed> $values */
    public function __construct(
        private readonly array $values,
        private readonly Context $context,
    ) {
    }

    public static function getAvailableData(): EventDataCollection
    {
        return (new EventDataCollection())
            ->add('order', new EntityType(OrderDefinition::class))
            ->add(static::VALUES_KEY, new ObjectType());
    }

    public function getName(): string
    {
        return static::EVENT_NAME;
    }

    public function getContext(): Context
    {
        return $this->context;
    }

    public function getOrderId(): string
    {
        return (string) ($this->values['orderId'] ?? '');
    }

    /** @return array<string, mixed> */
    public function getData(): array
    {
        return $this->values;
    }

    /** @return array<string, mixed> */
    public function getValues(): array
    {
        return [static::VALUES_KEY => $this->values];
    }
}
