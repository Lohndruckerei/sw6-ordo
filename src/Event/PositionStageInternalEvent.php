<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

use Shopware\Core\Framework\Context;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * `ordo.position.stage_changed` **ohne** Flow-Builder-Schnittstelle, Gegenstück zu PositionStateInternalEvent: gleicher Name und
 * gleiche `getValues()['stage']` wie PositionStageChangedEvent. Für Stände, die Ordo nach einem stornierten Paketschein zurücknimmt
 * (InternalShipmentService::onCancelled): Shopware startet keinen Flow, also keine Kundenmail; andere Plugins hören wie immer auf
 * den Namen.
 */
class PositionStageInternalEvent extends Event
{
    public const EVENT_NAME = PositionStageChangedEvent::EVENT_NAME;

    /** @param array<string, mixed> $stage */
    public function __construct(
        private readonly array $stage,
        private readonly Context $context,
    ) {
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
        return (string) ($this->stage['orderId'] ?? '');
    }

    /** @return array<string, mixed> */
    public function getStage(): array
    {
        return $this->stage;
    }

    /** @return array<string, mixed> */
    public function getValues(): array
    {
        return ['stage' => $this->stage];
    }
}
