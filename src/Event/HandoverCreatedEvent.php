<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

/** `ordo.accounting.handover_created` (Vertrag 1.24, admin-api.md 5.15.8): An die Buchhaltung übergeben; Werte unter `handover`. */
class HandoverCreatedEvent extends OrdoPathFlowEvent
{
    public const EVENT_NAME = 'ordo.accounting.handover_created';
    public const VALUES_KEY = 'handover';
}
