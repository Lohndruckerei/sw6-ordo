<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Subscriber;

use Lohndruckerei\Ordo\Event\ArchiveDeletedEvent;
use Lohndruckerei\Ordo\Event\ArtworkRequestEvent;
use Lohndruckerei\Ordo\Event\GoodsReceivedEvent;
use Lohndruckerei\Ordo\Event\PathActionEvent;
use Lohndruckerei\Ordo\Event\PathLeftEvent;
use Lohndruckerei\Ordo\Event\PathReturnedEvent;
use Lohndruckerei\Ordo\Event\ProblemReportedEvent;
use Lohndruckerei\Ordo\Event\StepSkippedEvent;
use Lohndruckerei\Ordo\Event\ArchiveStoredEvent;
use Lohndruckerei\Ordo\Event\ComplaintCreatedEvent;
use Lohndruckerei\Ordo\Event\ComplaintDecidedEvent;
use Lohndruckerei\Ordo\Event\ComplaintInfoRequestedEvent;
use Lohndruckerei\Ordo\Event\ComplaintReplacementCancelledEvent;
use Lohndruckerei\Ordo\Event\ComplaintReplacementRequestedEvent;
use Lohndruckerei\Ordo\Event\ComplaintStateChangedEvent;
use Lohndruckerei\Ordo\Event\ComplaintTransportDamageEvent;
use Lohndruckerei\Ordo\Event\PositionStageChangedEvent;
use Lohndruckerei\Ordo\Event\PaymentClearedEvent;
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
        ComplaintCreatedEvent::class,
        ComplaintStateChangedEvent::class,
        ComplaintInfoRequestedEvent::class,
        ComplaintDecidedEvent::class,
        ComplaintTransportDamageEvent::class,
        ComplaintReplacementRequestedEvent::class,
        ComplaintReplacementCancelledEvent::class,
        // Stationen Stufe 2 (Vertrag 1.22, 5.13.6)
        PathActionEvent::class,
        PathLeftEvent::class,
        StepSkippedEvent::class,
        PathReturnedEvent::class,
        ArtworkRequestEvent::class,
        GoodsReceivedEvent::class,
        ProblemReportedEvent::class,
        // „Verschieben“ (Vertrag 1.52, 5.34.9)
        \Lohndruckerei\Ordo\Event\PositionMovedEvent::class,
        // Stationen Stufe 4 (Vertrag 1.24, 5.15)
        \Lohndruckerei\Ordo\Event\PaymentProofReleasedEvent::class,
        \Lohndruckerei\Ordo\Event\PaymentProofConfirmedEvent::class,
        \Lohndruckerei\Ordo\Event\PaymentProofRejectedEvent::class,
        \Lohndruckerei\Ordo\Event\PartialDeliveryReleasedEvent::class,
        \Lohndruckerei\Ordo\Event\PartialDeliveryCancelledEvent::class,
        \Lohndruckerei\Ordo\Event\OrderFullyShippedEvent::class,
        \Lohndruckerei\Ordo\Event\HandoverCreatedEvent::class,
        \Lohndruckerei\Ordo\Event\HandoverDoneEvent::class,
        \Lohndruckerei\Ordo\Event\InquiryCreatedEvent::class,
        \Lohndruckerei\Ordo\Event\InquiryAnsweredEvent::class,
        \Lohndruckerei\Ordo\Event\InquiryClosedEvent::class,
        \Lohndruckerei\Ordo\Event\OrderChargeAddedEvent::class,
        // „Abweichung von der Bestellung“ (Vertrag 1.53, 5.35.3)
        \Lohndruckerei\Ordo\Event\OrderDeviationDecidedEvent::class,
        \Lohndruckerei\Ordo\Event\ReturnCreatedEvent::class,
        \Lohndruckerei\Ordo\Event\ReturnApprovedEvent::class,
        \Lohndruckerei\Ordo\Event\ReturnLabelSentEvent::class,
        \Lohndruckerei\Ordo\Event\ReturnReceivedEvent::class,
        \Lohndruckerei\Ordo\Event\ReturnDecidedEvent::class,
        \Lohndruckerei\Ordo\Event\ReturnResolvedEvent::class,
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
