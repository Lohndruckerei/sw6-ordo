<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

/** `ordo.order.partial_delivery_cancelled` (Vertrag 1.24, admin-api.md 5.15.3): Teillieferung zurückgenommen; Werte unter `partialDelivery`. */
class PartialDeliveryCancelledEvent extends OrdoPathFlowEvent
{
    public const EVENT_NAME = 'ordo.order.partial_delivery_cancelled';
    public const VALUES_KEY = 'partialDelivery';
}
