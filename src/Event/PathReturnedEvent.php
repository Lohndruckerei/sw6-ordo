<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

/** `ordo.position.path_returned` (Vertrag 1.22, admin-api.md 5.13.6): Kennzeichen „Weg verlassen“ weg; Wert `how` (`forward`/`manual`). */
class PathReturnedEvent extends OrdoPathFlowEvent
{
    public const EVENT_NAME = 'ordo.position.path_returned';
}
