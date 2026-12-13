<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

/** `ordo.position.step_skipped` (Vertrag 1.22, admin-api.md 5.13.6): Schritt als übersprungen quittiert; Werte `stepKey`, `plugin`, `section`. */
class StepSkippedEvent extends OrdoPathFlowEvent
{
    public const EVENT_NAME = 'ordo.position.step_skipped';
}
