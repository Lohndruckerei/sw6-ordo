<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

/** Retoure (5.17.5): `ordo.return.resolved`. */
class ReturnResolvedEvent extends ReturnFlowEvent
{
    public const EVENT_NAME = 'ordo.return.resolved';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
