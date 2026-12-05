<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

/** `ordo.order.payment_cleared`: Zahlung der Bestellung jetzt geklärt (bezahlt, freigegeben, als bezahlt markiert …). */
class PaymentClearedEvent extends PaymentClearanceEvent
{
    public const EVENT_NAME = 'ordo.order.payment_cleared';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
