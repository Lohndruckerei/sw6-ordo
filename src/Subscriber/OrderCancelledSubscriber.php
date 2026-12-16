<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Subscriber;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Service\OrderFileService;
use Lohndruckerei\Ordo\Service\PositionState;
use Psr\Log\LoggerInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\StateMachine\Event\StateMachineTransitionEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Testtag B19 (Vertrag 1.37, 5.2): Wird die Bestellung in Shopware storniert (`order.state` → `cancelled`, auch von Hand im
 * Shopware-Backend), storniert Ordo jede noch offene Position über den normalen Positionswechsel `cancel`. Damit laufen Protokoll,
 * Aufgaben, Stand und das Flow-Ereignis `ordo.position.state_changed` (`to: cancelled`, Opus bricht den Job ab, Vertrag 0.6) wie bei
 * einem Storno in Ordo. Positionen, die schon versendet, geliefert oder storniert sind, bleiben. Stornierte Lieferantenbestellungen
 * schickt Ordo nicht von selbst (Storno beim Lieferanten bleibt Handarbeit über „Umleiten“); die offenen Aufgaben räumt TaskSubscriber.
 * Fehler brechen das Storno in Shopware nie ab.
 */
class OrderCancelledSubscriber implements EventSubscriberInterface
{
    public const REASON = 'Bestellung in Shopware storniert';

    public function __construct(
        private readonly Connection $connection,
        private readonly OrderFileService $orderFileService,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [StateMachineTransitionEvent::class => ['onTransition', -110]];
    }

    /**
     * Positionen, die beim Storno der Bestellung mit storniert werden (alles außer versendet, geliefert, storniert).
     *
     * @param array<string, ?string> $states positionId => technischer Name
     *
     * @return list<string>
     */
    public static function positionsToCancel(array $states): array
    {
        return array_values(array_map('strval', array_keys(array_filter(
            $states,
            static fn (?string $state): bool => $state !== null && !\in_array($state, PositionState::FINISHED, true),
        ))));
    }

    public function onTransition(StateMachineTransitionEvent $event): void
    {
        if ($event->getEntityName() !== 'order' || $event->getToPlace()->getTechnicalName() !== 'cancelled') {
            return;
        }
        try {
            $this->cancelOrder($event->getEntityId());
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Positionen der stornierten Bestellung nicht storniert', [
                'orderId' => $event->getEntityId(), 'exception' => $e->getMessage(),
            ]);
        }
    }

    /** @return int Anzahl stornierter Positionen */
    public function cancelOrder(string $orderId): int
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(p.`id`)) AS `id`, s.`technical_name` AS `state`
             FROM `ld_ordo_order` oo
             JOIN `ld_ordo_position` p ON p.`ordo_order_id` = oo.`id`
             JOIN `state_machine_state` s ON s.`id` = p.`state_id`
             WHERE oo.`order_id` = :order AND oo.`order_version_id` = :live',
            ['order' => Uuid::fromHexToBytes($orderId), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
        );
        $ids = self::positionsToCancel(array_column($rows, 'state', 'id'));
        $context = Context::createDefaultContext();
        $done = 0;
        foreach ($ids as $positionId) {
            try {
                $this->orderFileService->transition($positionId, 'cancel', self::REASON, $context);
                ++$done;
            } catch (\Throwable $e) {
                $this->logger->error('Ordo: Position der stornierten Bestellung nicht storniert', [
                    'orderId' => $orderId, 'positionId' => $positionId, 'exception' => $e->getMessage(),
                ]);
            }
        }

        return $done;
    }
}
