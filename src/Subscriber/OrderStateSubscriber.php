<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Subscriber;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Event\PositionStateChangedEvent;
use Lohndruckerei\Ordo\Service\OrderFileService;
use Lohndruckerei\Ordo\Service\OrderStateRules;
use Lohndruckerei\Ordo\Service\OrderStateSyncMessage;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\StateMachine\StateMachineRegistry;
use Shopware\Core\System\StateMachine\Transition;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;

/**
 * Den Shopware-Bestellstatus setzt nur Ordo (Vertrag 1.22, 5.13.11): nach jedem Positionswechsel Ziel aus OrderStateRules,
 * Übergänge über die Zustandsmaschine (Mails wie im Flow Builder eingestellt), Protokoll `order_state_synced`.
 * Abschaltbar mit der Einstellung `ordoControlsOrderState`. Fehler brechen den Positionswechsel nie ab. „In Bearbeitung“ allein setzt
 * Ordo ab Testtag 20.12. (B2) über die Nachrichtenwarteschlange kurz verzögert, damit Shopwares Mail „Zahlung eingegangen“ vorher rausgeht.
 */
class OrderStateSubscriber implements EventSubscriberInterface
{
    public const CONFIG = 'LdOrdo.config.ordoControlsOrderState';

    public function __construct(
        private readonly Connection $connection,
        private readonly StateMachineRegistry $stateMachineRegistry,
        private readonly OrderFileService $orderFileService,
        private readonly SystemConfigService $systemConfig,
        private readonly LoggerInterface $logger,
        private readonly ?MessageBusInterface $bus = null,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [PositionStateChangedEvent::class => ['onPositionChanged', -50]];
    }

    public function onPositionChanged(PositionStateChangedEvent $event): void
    {
        if ($this->systemConfig->get(self::CONFIG) === false) {
            return;
        }
        try {
            $this->sync($event->ordoOrderId);
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Bestellstatus nicht abgeglichen (Positionswechsel ist gespeichert).', ['ordoOrderId' => $event->ordoOrderId, 'exception' => $e->getMessage()]);
        }
    }

    public function sync(string $ordoOrderId, bool $now = false): void
    {
        $row = $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(o.`id`)) AS `orderId`, s.`technical_name` AS `state`
             FROM `ld_ordo_order` oo JOIN `order` o ON o.`id` = oo.`order_id` AND o.`version_id` = oo.`order_version_id`
             JOIN `state_machine_state` s ON s.`id` = o.`state_id` WHERE oo.`id` = :id',
            ['id' => Uuid::fromHexToBytes($ordoOrderId)],
        );
        if ($row === false) {
            return;
        }
        // ab 1.52 (5.34.14): eingefrorene Positionen zählen mit dem eingefrorenen Status (kein Wechsel, keine Shopware-Mail)
        $states = $this->connection->fetchFirstColumn(
            'SELECT COALESCE(JSON_UNQUOTE(JSON_EXTRACT(p.`customer_freeze`, \'$.state\')), s.`technical_name`)
             FROM `ld_ordo_position` p JOIN `state_machine_state` s ON s.`id` = p.`state_id` WHERE p.`ordo_order_id` = :id',
            ['id' => Uuid::fromHexToBytes($ordoOrderId)],
        );
        $target = OrderStateRules::target(array_map('strval', $states));
        $actions = OrderStateRules::actions((string) $row['state'], $target);
        if ($actions === []) {
            return;
        }
        if (!$now && $this->bus !== null && OrderStateRules::deferred($actions)) {
            $this->bus->dispatch(new OrderStateSyncMessage($ordoOrderId), [new DelayStamp(OrderStateRules::DEFER_MS)]);

            return;
        }
        $context = Context::createDefaultContext();
        foreach ($actions as $action) {
            $this->stateMachineRegistry->transition(new Transition('order', (string) $row['orderId'], $action, 'stateId'), $context);
        }
        $this->orderFileService->log($ordoOrderId, 'order_state_synced', null, ['from' => $row['state'], 'to' => $target, 'actions' => $actions], $context);
    }
}
