<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Move;

/** Warnung zum Ziel nicht bestätigt (Vertrag 1.52, 5.34.8): 400 mit Code `LD_ORDO__MOVE_WARNING`, erneut mit `confirmWarnings: true`. */
class MoveWarningException extends \DomainException
{
}
