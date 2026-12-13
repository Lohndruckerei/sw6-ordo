<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

/** `ordo.order.fully_shipped` (Vertrag 1.24, admin-api.md 5.15.5): Bestellung komplett versendet (eine Rechnung am Ende); Werte unter `shipping`. */
class OrderFullyShippedEvent extends OrdoPathFlowEvent
{
    public const EVENT_NAME = 'ordo.order.fully_shipped';
    public const VALUES_KEY = 'shipping';
}
