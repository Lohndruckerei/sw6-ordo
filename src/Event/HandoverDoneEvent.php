<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

/** `ordo.accounting.handover_done` (Vertrag 1.24, admin-api.md 5.15.8): Übergabe von der Buchhaltung erledigt; Werte unter `handover`. */
class HandoverDoneEvent extends OrdoPathFlowEvent
{
    public const EVENT_NAME = 'ordo.accounting.handover_done';
    public const VALUES_KEY = 'handover';
}
