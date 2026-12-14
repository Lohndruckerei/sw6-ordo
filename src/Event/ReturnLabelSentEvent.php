<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

/** Retoure (5.17.5): `ordo.return.label_sent`. */
class ReturnLabelSentEvent extends ReturnFlowEvent
{
    public const EVENT_NAME = 'ordo.return.label_sent';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
