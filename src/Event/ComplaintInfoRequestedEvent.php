<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

/** `ordo.complaint.info_requested`: Rückfrage an den Kunden; zusätzlich `message`. */
class ComplaintInfoRequestedEvent extends ComplaintFlowEvent
{
    public const EVENT_NAME = 'ordo.complaint.info_requested';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
