<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Subscriber;

use Lohndruckerei\Ordo\Service\PaymentGateService;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Shopware\Core\System\StateMachine\Event\StateMachineTransitionEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Zahlungstor (KONZEPT E30, admin-api.md 5.3) ab E-3 (Vertrag 1.45, 5.28): Geld gehört Pecunia. Ordo hört nur auf Pecunias
 * Ereignisse `pecunia.payment.settled` und `pecunia.payment.unsettled` (über den Namen, ohne Pecunia-Klassen; gelesen wird
 * `getOrderId()` bzw. `getValues()['orderId']`) und rechnet das Tor neu. Stornierung der Bestellung (`order` → `cancelled`)
 * erledigt die Aufgabe „Zahlung klären“. Ein Fehler hier bricht nie den Vorgang des Absenders ab (nur Log).
 */
class PaymentTransitionSubscriber implements EventSubscriberInterface
{
    public const PECUNIA_SETTLED = 'pecunia.payment.settled';
    public const PECUNIA_UNSETTLED = 'pecunia.payment.unsettled';

    public function __construct(
        private readonly PaymentGateService $paymentGate,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            StateMachineTransitionEvent::class => ['onTransition', -100],
            self::PECUNIA_SETTLED => 'onSettled',
            self::PECUNIA_UNSETTLED => 'onUnsettled',
        ];
    }

    public function onTransition(StateMachineTransitionEvent $event): void
    {
        if ($event->getEntityName() === 'order' && $event->getToPlace()->getTechnicalName() === 'cancelled') {
            $this->paymentGate->onOrderCancelled($event->getEntityId());
        }
    }

    public function onSettled(object $event): void
    {
        $this->handle($event, true);
    }

    public function onUnsettled(object $event): void
    {
        $this->handle($event, false);
    }

    private function handle(object $event, bool $settled): void
    {
        $orderId = self::orderId($event);
        if ($orderId === null) {
            return;
        }
        $context = method_exists($event, 'getContext') && $event->getContext() instanceof Context ? $event->getContext() : Context::createDefaultContext();
        try {
            $this->paymentGate->onPecuniaPayment($orderId, $settled, $context);
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Pecunias Zahlungsmeldung für das Zahlungstor nicht auswertbar', [
                'orderId' => $orderId, 'settled' => $settled, 'exception' => $e->getMessage(),
            ]);
        }
    }

    public static function orderId(object $event): ?string
    {
        $id = method_exists($event, 'getOrderId') ? $event->getOrderId() : null;
        if (!\is_string($id) && method_exists($event, 'getValues')) {
            $values = $event->getValues();
            $id = \is_array($values) ? ($values['orderId'] ?? null) : null;
        }

        return \is_string($id) && $id !== '' ? strtolower($id) : null;
    }
}
