<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

use Shopware\Core\Framework\Context;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * `ordo.position.state_changed` **ohne** Flow-Builder-Schnittstelle (Vertrag 1.52, admin-api.md 5.34.14): gleicher Name und gleiche
 * `getValues()` wie PositionStateFlowEvent, zusätzlich `moveId` und `customerFrozen`. Für Statuswechsel aus einer Verschiebung, dem
 * Aufheben ihres Halts und alle Wechsel, solange der Kundenstand eingefroren ist: Shopware startet keinen Flow, also keine Mail; Opus
 * und Proba hören wie immer auf den Namen und lesen `getValues()['position']`.
 */
class PositionStateInternalEvent extends Event
{
    public const EVENT_NAME = PositionStateFlowEvent::EVENT_NAME;

    /** @param array<string, mixed> $position */
    public function __construct(
        private readonly array $position,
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
        return (string) ($this->position['orderId'] ?? '');
    }

    /** @return array<string, mixed> */
    public function getPosition(): array
    {
        return $this->position;
    }

    /** @return array<string, mixed> */
    public function getValues(): array
    {
        return ['position' => $this->position];
    }
}
