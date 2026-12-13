<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

/** `ordo.position.path_left` (Vertrag 1.22, admin-api.md 5.13.6): Kennzeichen „Weg verlassen“ gesetzt (`move`, `skip`); Werte `action`, `fromStep`, `toStep`. */
class PathLeftEvent extends OrdoPathFlowEvent
{
    public const EVENT_NAME = 'ordo.position.path_left';
}
