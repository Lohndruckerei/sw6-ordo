<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

/**
 * Fehler beim Angebot mit HTTP-Status und Code (Vertrag 5.9.2): 400 leer/ungültig/ohne Mail, 404 unbekannt oder
 * Angebote aus, 429 zu viele Anfragen. `message` ist schon in der Sprache der Sitzung.
 */
class OfferException extends \RuntimeException
{
    public const CODE_INVALID = 'LD_ORDO__OFFER_INVALID';
    public const CODE_NOT_FOUND = 'LD_ORDO__OFFER_NOT_FOUND';
    public const CODE_RATE_LIMITED = 'LD_ORDO__OFFER_RATE_LIMITED';

    /** @param list<array{code: string, message: string}> $details */
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly array $details = [],
    ) {
        parent::__construct($message);
    }

    /** @return array{errors: list<array<string, mixed>>} */
    public function toResponse(): array
    {
        return ['errors' => [[
            'status' => (string) $this->status,
            'code' => $this->errorCode,
            'detail' => $this->getMessage(),
            'meta' => (object) ($this->details !== [] ? ['details' => $this->details] : []),
        ]]];
    }
}
