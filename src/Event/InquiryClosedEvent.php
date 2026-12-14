<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

/** Kundenanfrage (5.17.6): `ordo.inquiry.closed`. */
class InquiryClosedEvent extends InquiryFlowEvent
{
    public const EVENT_NAME = 'ordo.inquiry.closed';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
