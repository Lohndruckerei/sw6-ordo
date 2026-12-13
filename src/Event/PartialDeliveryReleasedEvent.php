<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

/** `ordo.order.partial_delivery_released` (Vertrag 1.24, admin-api.md 5.15.3): Teillieferung freigegeben; Werte unter `partialDelivery`. */
class PartialDeliveryReleasedEvent extends OrdoPathFlowEvent
{
    public const EVENT_NAME = 'ordo.order.partial_delivery_released';
    public const VALUES_KEY = 'partialDelivery';
}
