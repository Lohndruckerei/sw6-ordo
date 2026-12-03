<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Archive;

use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTask;

/**
 * Löschlauf des Ordo Archivs (KONZEPT 8a), täglich. Löscht nur, wenn „Löschlauf aktiv“ in den Einstellungen an ist.
 */
class ArchiveRetentionTask extends ScheduledTask
{
    public static function getTaskName(): string
    {
        return 'ld_ordo.archive_retention';
    }

    public static function getDefaultInterval(): int
    {
        return 86400;
    }
}
