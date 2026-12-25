<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

/**
 * Abweichung von der Bestellung entschieden (Vertrag 1.53, admin-api.md 5.35.3): `ordo.order_deviation.decided` mit `order` und
 * `deviation` {deviationId, orderId, lineItemId, decision, customerText, actor, eventId}. Auch bei `surcharge` über „Nachberechnen“.
 * Ohne Empfänger (keine Kundenmail von Ordo). Gemeinsame Form der bestellbezogenen Ordo-Ereignisse (ComplaintFlowEvent).
 */
class OrderDeviationDecidedEvent extends ComplaintFlowEvent
{
    public const EVENT_NAME = 'ordo.order_deviation.decided';
    public const VALUE_KEY = 'deviation';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
