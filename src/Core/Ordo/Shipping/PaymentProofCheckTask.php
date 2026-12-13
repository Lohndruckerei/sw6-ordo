<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Shipping;

use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTask;

/** Frist der Freigabe auf Nachweis (Vertrag 1.24, 5.15.2): täglich unbestätigte Nachweise als Aufgabe melden. */
class PaymentProofCheckTask extends ScheduledTask
{
    public static function getTaskName(): string
    {
        return 'ld_ordo.payment_proof_check';
    }

    public static function getDefaultInterval(): int
    {
        return 86400;
    }
}
