<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

/** `ordo.order.payment_proof_rejected` (Vertrag 1.24, admin-api.md 5.15.2): Nachweis abgelehnt; keine Sperre. */
class PaymentProofRejectedEvent extends PaymentClearanceEvent
{
    public const EVENT_NAME = 'ordo.order.payment_proof_rejected';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
