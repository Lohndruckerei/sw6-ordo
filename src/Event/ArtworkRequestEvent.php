<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

/** `ordo.artwork.request` (Vertrag 1.22, admin-api.md 5.13.6): Anfrage an die Datenprüfung (5.13.5); `getValues()['request']` = `{requestId, positionId, lineItemId, orderId, reason, fromStep, actor, eventId}`. */
class ArtworkRequestEvent extends OrdoPathFlowEvent
{
    public const EVENT_NAME = 'ordo.artwork.request';
    public const VALUES_KEY = 'request';
}
