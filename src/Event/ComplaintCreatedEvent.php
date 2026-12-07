<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

/** `ordo.complaint.created`: Reklamation angelegt (Bestätigung an den Kunden, Mail an Mitarbeiter). */
class ComplaintCreatedEvent extends ComplaintFlowEvent
{
    public const EVENT_NAME = 'ordo.complaint.created';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
