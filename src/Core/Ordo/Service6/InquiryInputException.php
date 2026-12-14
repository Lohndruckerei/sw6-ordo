<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Service6;

/**
 * Eingabefehler bei Kundenanfragen mit Code und Feld (Vertrag 1.26, 5.17.6, wie 5.7.13a). Bleibt eine
 * \InvalidArgumentException; `TOO_MANY` wird zu 429.
 */
class InquiryInputException extends \InvalidArgumentException
{
    public const REQUIRED = 'LD_ORDO__INQUIRY_REQUIRED';
    public const INVALID_VALUE = 'LD_ORDO__INQUIRY_INVALID_VALUE';
    public const MESSAGE_TOO_SHORT = 'LD_ORDO__INQUIRY_MESSAGE_TOO_SHORT';
    public const MESSAGE_TOO_LONG = 'LD_ORDO__INQUIRY_MESSAGE_TOO_LONG';
    public const TOO_MANY = 'LD_ORDO__INQUIRY_TOO_MANY';
    public const INACTIVE = 'LD_ORDO__INQUIRY_INACTIVE';

    public function __construct(string $message, private readonly string $errorCode, private readonly ?string $field = null)
    {
        parent::__construct($message);
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    public function getField(): ?string
    {
        return $this->field;
    }
}
