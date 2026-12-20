<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Shopware\Core\Framework\MessageQueue\AsyncMessageInterface;

/**
 * Bestellstatus „in Bearbeitung“ verzögert setzen (Testtag 20.12. B2): verarbeitet von OrderStateSyncHandler, der den Abgleich neu
 * rechnet (idempotent; hat sich inzwischen mehr geändert, gilt der neue Stand).
 */
final class OrderStateSyncMessage implements AsyncMessageInterface
{
    public function __construct(public readonly string $ordoOrderId)
    {
    }
}
