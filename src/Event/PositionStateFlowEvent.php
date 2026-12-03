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
 * `ordo.position.state_changed` (Vertrag admin-api.md 5.2, für Opus 0.6): nach jedem gespeicherten und protokollierten
 * Wechsel des technischen Positionsstatus – dort, wo intern PositionStateChangedEvent kommt. Im Flow Builder mit `order`
 * und `position`; andere Plugins hören lose auf den Namen und lesen `getValues()['position']`:
 * `{positionId, lineItemId, orderId, from, to, reason, actor}` (`actor` Name des Benutzers, `system` bei Automatik).
 */
class PositionStateFlowEvent extends Event implements FlowEventAware, OrderAware, ScalarValuesAware
{
    public const EVENT_NAME = 'ordo.position.state_changed';

    /**
     * @param array{positionId: string, lineItemId: string, orderId: string, from: ?string, to: ?string, reason: ?string, actor: string} $position
     */
    public function __construct(
        private readonly array $position,
        private readonly Context $context,
    ) {
    }

    public static function getAvailableData(): EventDataCollection
    {
        return (new EventDataCollection())
            ->add('order', new EntityType(OrderDefinition::class))
            ->add('position', new ObjectType());
    }

    public function getName(): string
    {
        return self::EVENT_NAME;
    }

    public function getContext(): Context
    {
        return $this->context;
    }

    public function getOrderId(): string
    {
        return $this->position['orderId'];
    }

    /**
     * @return array<string, mixed>
     */
    public function getPosition(): array
    {
        return $this->position;
    }

    /**
     * @return array<string, mixed>
     */
    public function getValues(): array
    {
        return ['position' => $this->position];
    }
}
