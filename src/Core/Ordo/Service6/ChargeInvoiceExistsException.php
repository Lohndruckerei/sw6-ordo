<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Service6;

/** Rechnung schon erstellt: Nachberechnung nicht gebucht, Übergabe an die Buchhaltung anbieten (5.17.4). */
class ChargeInvoiceExistsException extends \DomainException
{
}
