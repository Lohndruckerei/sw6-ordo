<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

/**
 * `ordo.archive.deleted`: Die Datei eines Archiveintrags wurde nach der Aufbewahrungsregel gelöscht; der Eintrag bleibt als Nachweis. Proba und Opus verweisen danach nicht mehr auf die Datei.
 */
class ArchiveDeletedEvent extends ArchiveFileEvent
{
    public const EVENT_NAME = 'ordo.archive.deleted';

    public function getName(): string
    {
        return self::EVENT_NAME;
    }
}
