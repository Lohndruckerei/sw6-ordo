<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

/**
 * Eingabefehler bei Reklamationen mit Code und Feld (Vertrag 1.16, 5.7.13a). Bleibt eine \InvalidArgumentException mit
 * demselben Text, damit bestehende Aufrufer weiterlaufen. Das Feld ist der Pfad im Eingabe-Array mit Punkten
 * (z. B. `positions.0.quantity`).
 */
class ComplaintInputException extends \InvalidArgumentException
{
    public const REQUIRED = 'LD_ORDO__COMPLAINT_REQUIRED';
    public const INVALID_VALUE = 'LD_ORDO__COMPLAINT_INVALID_VALUE';
    public const DESCRIPTION_TOO_SHORT = 'LD_ORDO__COMPLAINT_DESCRIPTION_TOO_SHORT';
    public const RECEIVED_IN_FUTURE = 'LD_ORDO__COMPLAINT_RECEIVED_IN_FUTURE';
    public const RECEIVED_BEFORE_ORDER = 'LD_ORDO__COMPLAINT_RECEIVED_BEFORE_ORDER';
    public const POSITION_UNKNOWN = 'LD_ORDO__COMPLAINT_POSITION_UNKNOWN';
    public const POSITION_NOT_COMPLAINABLE = 'LD_ORDO__COMPLAINT_POSITION_NOT_COMPLAINABLE';
    public const QUANTITY_INVALID = 'LD_ORDO__COMPLAINT_QUANTITY_INVALID';
    public const UPLOAD_MISSING = 'LD_ORDO__COMPLAINT_UPLOAD_MISSING';
    public const UPLOAD_UNKNOWN = 'LD_ORDO__COMPLAINT_UPLOAD_UNKNOWN';
    public const ACTOR_FOREIGN = 'LD_ORDO__COMPLAINT_ACTOR_FOREIGN';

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

    /** Dieselbe Meldung mit anderem Feld (z. B. `positionId` → `orderLineItemId` in der Kundensicht). */
    public function withField(?string $field): self
    {
        return new self($this->getMessage(), $this->errorCode, $field);
    }
}
