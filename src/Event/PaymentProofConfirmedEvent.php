<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

/** `ordo.order.payment_proof_confirmed` (Vertrag 1.24, admin-api.md 5.15.2): Nachweis bestätigt (von Hand oder weil die Zahlung eingegangen ist). */
class PaymentProofConfirmedEvent extends PaymentClearanceEvent
{
    public const EVENT_NAME = 'ordo.order.payment_proof_confirmed';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
