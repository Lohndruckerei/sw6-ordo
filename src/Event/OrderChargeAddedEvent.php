<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

/**
 * Nachberechnung gebucht (E20, Vertrag 1.26, 5.17.4): `ordo.order.charge_added` mit `order` und `charge`
 * {id, kind, label, amountNet, taxRate, amountGross, lineItemId, eventId}. Ohne Empfänger (keine Mail von Ordo).
 * Nutzt die gemeinsame Form der bestellbezogenen Ordo-Ereignisse (ComplaintFlowEvent).
 */
class OrderChargeAddedEvent extends ComplaintFlowEvent
{
    public const EVENT_NAME = 'ordo.order.charge_added';
    public const VALUE_KEY = 'charge';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
