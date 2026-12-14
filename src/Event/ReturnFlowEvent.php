<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

/**
 * Retouren (E14, Vertrag 1.26, 5.17.5): Flow-Ereignisse `ordo.return.*` mit `order` und `return` (mit `eventId`).
 * Gleiche Form wie die Reklamation; Empfänger „Standard“ = Kunde der Bestellung.
 */
abstract class ReturnFlowEvent extends ComplaintFlowEvent
{
    public const VALUE_KEY = 'return';
}
