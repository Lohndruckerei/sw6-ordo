<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

/** `ordo.complaint.replacement_requested`: Ersatz je Position (Werte unter `replacement`, 5.7.9). */
class ComplaintReplacementRequestedEvent extends ComplaintFlowEvent
{
    public const EVENT_NAME = 'ordo.complaint.replacement_requested';
    public const VALUE_KEY = 'replacement';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
