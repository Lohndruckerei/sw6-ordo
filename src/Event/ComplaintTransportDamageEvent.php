<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

/** `ordo.complaint.transport_damage`: Transportschaden für Vectura (5.7.8). */
class ComplaintTransportDamageEvent extends ComplaintFlowEvent
{
    public const EVENT_NAME = 'ordo.complaint.transport_damage';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
