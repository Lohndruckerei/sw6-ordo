<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Rights;

use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTask;

/** Abgelaufene Vertretungen: Rechte verwalteter Rollen stündlich neu übernehmen (Vertrag 1.23, admin-api.md 5.14.6). */
class RoleExpiryTask extends ScheduledTask
{
    public static function getTaskName(): string
    {
        return 'ld_ordo.role_expiry';
    }

    public static function getDefaultInterval(): int
    {
        return 3600;
    }
}
