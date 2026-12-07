<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

/** `ordo.complaint.decided`: Entschieden; zusätzlich `resolution`, `decisionAmount`, `decisionPercent`, `message`, `documentIds`, `documentNumber`, `documentTechnicalName`. */
class ComplaintDecidedEvent extends ComplaintFlowEvent
{
    public const EVENT_NAME = 'ordo.complaint.decided';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
