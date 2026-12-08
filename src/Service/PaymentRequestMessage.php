<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Shopware\Core\Framework\MessageQueue\AsyncMessageInterface;

/**
 * Zahlungsaufforderung im Hintergrund erzeugen (F30 a): statt im Request des Bestellabschlusses bzw. der Bestelländerung
 * über Shopwares Nachrichtenwarteschlange (Transport `async`). Der Schlüssel aus Bestellung, Anlass und Betrag macht die
 * Zustellung idempotent (PaymentRequestRules::key), verarbeitet von PaymentRequestHandler.
 */
final class PaymentRequestMessage implements AsyncMessageInterface
{
    public function __construct(
        public readonly string $orderId,
        public readonly string $occasion,
        public readonly int $amountCents = 0,
        public readonly ?string $currencyIsoCode = null,
    ) {
    }

    public function key(): string
    {
        return PaymentRequestRules::key($this->orderId, $this->occasion, $this->amountCents, $this->currencyIsoCode);
    }
}
