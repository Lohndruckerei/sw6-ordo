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
    public const PECUNIA_REMINDER_DUE = 'pecunia.payment.reminder_due';
    public const PECUNIA_INFO_REQUESTED = 'pecunia.payment.info_requested';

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
            self::PECUNIA_REMINDER_DUE => 'onReminderDue',
            self::PECUNIA_INFO_REQUESTED => 'onInfoRequested',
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

    /** Vermerk in der Akte, bei `final && !repeat` Aufgabe „Zahlung klären“ (5.28.4). */
    public function onReminderDue(object $event): void
    {
        $orderId = self::orderId($event);
        if ($orderId === null) {
            return;
        }
        $reminder = method_exists($event, 'getReminder') ? $event->getReminder() : null;
        if (!\is_array($reminder) && method_exists($event, 'getValues')) {
            $values = $event->getValues();
            $reminder = \is_array($values) ? ($values['reminder'] ?? $values) : null;
        }
        $this->paymentGate->onPecuniaReminder($orderId, \is_array($reminder) ? $reminder : [], self::context($event));
    }

    public function onInfoRequested(object $event): void
    {
        $orderId = self::orderId($event);
        if ($orderId === null) {
            return;
        }
        $values = method_exists($event, 'getValues') ? $event->getValues() : [];
        $reason = \is_array($values) && \is_string($values['reason'] ?? null) ? $values['reason'] : null;
        $this->paymentGate->onPecuniaInfoRequested($orderId, $reason, self::context($event));
    }

    private static function context(object $event): Context
    {
        return method_exists($event, 'getContext') && $event->getContext() instanceof Context ? $event->getContext() : Context::createDefaultContext();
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
