<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

/** `ordo.task.problem_reported` (Vertrag 1.22, admin-api.md 5.13.6): Problem gemeldet; Werte `taskId`, `workspaceId`, `text`, `holdJob`. */
class ProblemReportedEvent extends OrdoPathFlowEvent
{
    public const EVENT_NAME = 'ordo.task.problem_reported';
}
