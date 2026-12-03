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
 * `ordo.position.stage_changed` (KONZEPT E25, Vertrag admin-api.md 5.2): nach jeder Änderung des Stands einer Position,
 * gespeichert und protokolliert. Im Flow Builder mit `order` und `stage`; andere Plugins hören lose auf den Namen und
 * lesen `getValues()['stage']`: `{positionId, lineItemId, orderId, stageId, technicalName, area, visibility,
 * previousStageId, previousTechnicalName, customerChanged, source, reason, eventName, matchKey, eventId}`.
 */
class PositionStageChangedEvent extends Event implements FlowEventAware, OrderAware, ScalarValuesAware
{
    public const EVENT_NAME = 'ordo.position.stage_changed';

    /**
     * @param array<string, mixed> $stage
     */
    public function __construct(
        private readonly array $stage,
        private readonly Context $context,
    ) {
    }

    public static function getAvailableData(): EventDataCollection
    {
        return (new EventDataCollection())
            ->add('order', new EntityType(OrderDefinition::class))
            ->add('stage', new ObjectType());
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
        return (string) $this->stage['orderId'];
    }

    /**
     * @return array<string, mixed>
     */
    public function getStage(): array
    {
        return $this->stage;
    }

    /**
     * @return array<string, mixed>
     */
    public function getValues(): array
    {
        return ['stage' => $this->stage];
    }
}
