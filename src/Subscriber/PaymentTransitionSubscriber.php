<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Subscriber;

use Lohndruckerei\Ordo\Service\PaymentGateService;
use Psr\Log\LoggerInterface;
use Shopware\Core\System\StateMachine\Event\StateMachineTransitionEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Zahlungstor (KONZEPT E30, admin-api.md 1.1, 5.3): Zustandswechsel einer Shopware-Zahlung (`order_transaction`, z. B.
 * auf `paid`, `failed`, `refunded`) → PaymentGateService rechnet vorher/nachher und meldet einen echten Wechsel.
 * Ein Fehler hier bricht den Zahlungswechsel nie ab (nur Log).
 */
class PaymentTransitionSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly PaymentGateService $paymentGate,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [StateMachineTransitionEvent::class => ['onTransition', -100]];
    }

    public function onTransition(StateMachineTransitionEvent $event): void
    {
        if ($event->getEntityName() !== 'order_transaction') {
            return;
        }
        try {
            $this->paymentGate->onTransactionTransition(
                $event->getEntityId(),
                (string) $event->getFromPlace()->getTechnicalName(),
                (string) $event->getToPlace()->getTechnicalName(),
                $event->getContext()
            );
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Zahlungswechsel für das Zahlungstor nicht auswertbar', [
                'transactionId' => $event->getEntityId(), 'exception' => $e->getMessage(),
            ]);
        }
    }
}
