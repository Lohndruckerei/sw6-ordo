<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Service6;

/**
 * Nachberechnung nicht gebucht, Übergabe an die Buchhaltung anbieten (5.17.4): Rechnung schon erstellt (`invoice_exists`)
 * oder Zahlung schon eingegangen (`already_paid`, Pecunia 14.12.: sonst offene Differenz ohne Aufforderung und Mahnung).
 */
class ChargeInvoiceExistsException extends \DomainException
{
    public const INVOICE_EXISTS = 'invoice_exists';
    public const ALREADY_PAID = 'already_paid';

    public function __construct(public readonly string $reason = self::INVOICE_EXISTS)
    {
        parent::__construct($reason === self::ALREADY_PAID
            ? 'Zahlung schon eingegangen – an die Buchhaltung übergeben? Die Nachberechnung wird nicht gebucht.'
            : 'Rechnung schon erstellt – an die Buchhaltung übergeben? Die Nachberechnung wird nicht gebucht.');
    }
}
