<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Subscriber;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\LdOrdo;
use Psr\Log\LoggerInterface;
use Shopware\Core\Content\Flow\Indexing\FlowPayloadUpdater;
use Shopware\Core\Framework\Plugin\Event\PluginLifecycleEvent;
use Shopware\Core\Framework\Plugin\Event\PluginPostActivateEvent;
use Shopware\Core\Framework\Plugin\Event\PluginPostInstallEvent;
use Shopware\Core\Framework\Plugin\Event\PluginPostUpdateEvent;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Nachtest G-31 (22.12.): Die Flow-Migrationen von Ordo schreiben `flow_sequence` direkt und melden nur den `flow.indexer` an.
 * Shopware führt ihn danach bloß über die Nachrichtenwarteschlange aus (RegisteredIndexerSubscriber); ohne laufenden Worker
 * behält `flow.payload` den alten Stand, und die Flows schicken weiter nach der alten Vorgabe (z. B. an die alte Empfängeradresse).
 * Deshalb berechnet Ordo nach Installation, Update und Aktivierung des Plugins die Payloads seiner Flows (Ereignis `ordo.*`)
 * sofort selbst neu, mit demselben Dienst wie der Indexer. Fehler brechen den Plugin-Vorgang nie ab.
 */
class FlowPayloadRefreshSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly Connection $connection,
        private readonly FlowPayloadUpdater $payloadUpdater,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            PluginPostInstallEvent::class => 'onLifecycle',
            PluginPostUpdateEvent::class => 'onLifecycle',
            PluginPostActivateEvent::class => 'onLifecycle',
        ];
    }

    public function onLifecycle(PluginLifecycleEvent $event): void
    {
        if ($event->getPlugin()->getBaseClass() !== LdOrdo::class) {
            return;
        }
        $this->refresh();
    }

    /**
     * Berechnet die Payloads aller Flows auf Ordo-Ereignisse neu.
     *
     * @return int Anzahl der Flows
     */
    public function refresh(): int
    {
        try {
            $ids = $this->connection->fetchFirstColumn("SELECT LOWER(HEX(id)) FROM flow WHERE event_name LIKE 'ordo.%'");
            $ids = array_values(array_filter($ids, static fn ($id): bool => \is_string($id) && Uuid::isValid($id)));
            if ($ids !== []) {
                $this->payloadUpdater->update($ids);
            }

            return \count($ids);
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Flow-Payloads konnten nicht neu berechnet werden: ' . $e->getMessage());

            return 0;
        }
    }
}
