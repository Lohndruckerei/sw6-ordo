<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

/** Retoure (5.17.5): `ordo.return.received`. */
class ReturnReceivedEvent extends ReturnFlowEvent
{
    public const EVENT_NAME = 'ordo.return.received';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
