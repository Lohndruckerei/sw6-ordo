<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/** Verarbeitet PaymentRequestMessage (F30 a); wirft nie, doppelte Zustellung erzeugt nichts doppelt. */
#[AsMessageHandler(handles: PaymentRequestMessage::class)]
final class PaymentRequestHandler
{
    public function __construct(private readonly PaymentRequestService $paymentRequests)
    {
    }

    public function __invoke(PaymentRequestMessage $message): void
    {
        $this->paymentRequests->handle($message);
    }
}
