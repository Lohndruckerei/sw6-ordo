<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

/** `ordo.order.payment_withdrawn`: Zahlung der Bestellung nicht mehr geklärt (Freigabe zurückgenommen, Zahlung gescheitert …). */
class PaymentWithdrawnEvent extends PaymentClearanceEvent
{
    public const EVENT_NAME = 'ordo.order.payment_withdrawn';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
