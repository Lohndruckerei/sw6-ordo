<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Insight;

use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTask;

/** E-4a (Vertrag 1.50, 5.33): nächtlich Widersprüche zwischen Ordo und den Partner-Plugins suchen. */
class ContradictionCheckTask extends ScheduledTask
{
    public static function getTaskName(): string
    {
        return 'ld_ordo.contradictions';
    }

    public static function getDefaultInterval(): int
    {
        return 86400;
    }
}
