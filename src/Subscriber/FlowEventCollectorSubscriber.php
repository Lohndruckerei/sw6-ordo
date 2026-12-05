<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Subscriber;

use Lohndruckerei\Ordo\Event\ArchiveDeletedEvent;
use Lohndruckerei\Ordo\Event\ArchiveStoredEvent;
use Lohndruckerei\Ordo\Event\PositionStageChangedEvent;
use Lohndruckerei\Ordo\Event\PaymentClearedEvent;
use Lohndruckerei\Ordo\Event\PaymentInfoRequestedEvent;
use Lohndruckerei\Ordo\Event\PaymentReminderDueEvent;
use Lohndruckerei\Ordo\Event\PaymentWithdrawnEvent;
use Lohndruckerei\Ordo\Event\PositionStateFlowEvent;
use Lohndruckerei\Ordo\Event\PositionTargetChangedEvent;
use Shopware\Core\Framework\Event\BusinessEventCollector;
use Shopware\Core\Framework\Event\BusinessEventCollectorEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Macht die Ordo-Ereignisse `ordo.*` im Flow Builder auswählbar.
 */
class FlowEventCollectorSubscriber implements EventSubscriberInterface
{
    public const EVENTS = [
        PositionTargetChangedEvent::class,
        ArchiveStoredEvent::class,
        ArchiveDeletedEvent::class,
        PositionStageChangedEvent::class,
        PositionStateFlowEvent::class,
        PaymentClearedEvent::class,
        PaymentWithdrawnEvent::class,
        PaymentReminderDueEvent::class,
        PaymentInfoRequestedEvent::class,
    ];

    public function __construct(private readonly BusinessEventCollector $collector)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [BusinessEventCollectorEvent::NAME => 'onCollect'];
    }

    public function onCollect(BusinessEventCollectorEvent $event): void
    {
        $collection = $event->getCollection();
        foreach (self::EVENTS as $class) {
            $definition = $this->collector->define($class);
            if ($definition !== null) {
                $collection->set($definition->getName(), $definition);
            }
        }
    }
}
