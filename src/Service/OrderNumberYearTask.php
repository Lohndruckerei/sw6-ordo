<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTask;

/**
 * Bestellnummer mit Jahr JJnnnn (umg-nummernkreis a, admin-api.md 1.9, 5.6), täglich. Arbeitet nur, wenn
 * „Bestellnummer mit Jahr“ in den Einstellungen an ist.
 */
class OrderNumberYearTask extends ScheduledTask
{
    public static function getTaskName(): string
    {
        return 'ld_ordo.order_number_year';
    }

    public static function getDefaultInterval(): int
    {
        return 86400;
    }
}
