<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

/** `ordo.position.goods_received` (Vertrag 1.22, admin-api.md 5.13.6): Wareneingang quittiert; Werte `next` (`production`/`shipping`), `processes[]`. */
class GoodsReceivedEvent extends OrdoPathFlowEvent
{
    public const EVENT_NAME = 'ordo.position.goods_received';
}
