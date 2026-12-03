<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

/**
 * `ordo.archive.stored`: Eine Datei wurde ins Ordo Archiv eingeliefert (neuer Eintrag; eine doppelte Einlieferung löst es nicht aus).
 */
class ArchiveStoredEvent extends ArchiveFileEvent
{
    public const EVENT_NAME = 'ordo.archive.stored';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
