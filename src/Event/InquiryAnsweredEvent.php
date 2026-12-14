<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

/** Kundenanfrage (5.17.6): `ordo.inquiry.answered`. */
class InquiryAnsweredEvent extends InquiryFlowEvent
{
    public const EVENT_NAME = 'ordo.inquiry.answered';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
