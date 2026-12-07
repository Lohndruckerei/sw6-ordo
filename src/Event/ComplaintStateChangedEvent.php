<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

/** `ordo.complaint.state_changed`: Status gewechselt; zusätzlich `fromState`, `toState`, `customerStatus`, `resolution`, `reason`. */
class ComplaintStateChangedEvent extends ComplaintFlowEvent
{
    public const EVENT_NAME = 'ordo.complaint.state_changed';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
