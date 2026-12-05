<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTask;

/**
 * Zahlungserinnerungen bei Vorkasse (KONZEPT E32), stündlich. Erinnert nur, wenn „Automatik“ in den Einstellungen an ist.
 */
class PaymentReminderTask extends ScheduledTask
{
    public static function getTaskName(): string
    {
        return 'ld_ordo.payment_reminder';
    }

    public static function getDefaultInterval(): int
    {
        return 3600;
    }
}
