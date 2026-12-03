<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

use Shopware\Core\Framework\Context;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Nach jeder automatischen Zuteilung einer Akte (OrderFileService::assign, auch wenn nichts zugeteilt wurde), intern
 * für die Aufgabenliste: Positionen, die danach noch ohne Ziel sind, bekommen die Aufgabe `target_open` (E18/E20).
 * Kein Flow-Ereignis; nach außen gilt `ordo.position.target_changed`.
 */
class PositionsAssignedEvent extends Event
{
    public function __construct(
        public readonly string $ordoOrderId,
        public readonly Context $context,
    ) {
    }
}
