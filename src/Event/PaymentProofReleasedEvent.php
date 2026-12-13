<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

/** `ordo.order.payment_proof_released` (Vertrag 1.24, admin-api.md 5.15.2): Freigabe auf Nachweis; Werte unter `payment` mit `proof`. */
class PaymentProofReleasedEvent extends PaymentClearanceEvent
{
    public const EVENT_NAME = 'ordo.order.payment_proof_released';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
