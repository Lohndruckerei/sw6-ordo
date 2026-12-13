<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

/** `ordo.position.path_action` (Vertrag 1.22, admin-api.md 5.13.6): nach jeder Aktion am Auftragsweg; Werte `action`, `fromStep`, `toStep`, `section`, `offPath`, `holdJob`. */
class PathActionEvent extends OrdoPathFlowEvent
{
    public const EVENT_NAME = 'ordo.position.path_action';
}
