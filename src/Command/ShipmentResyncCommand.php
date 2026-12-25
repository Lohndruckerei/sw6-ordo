<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Command;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Service\InternalShipmentService;
use Lohndruckerei\Ordo\Service\InternalShipmentRules;
use Lohndruckerei\Ordo\Service\PositionState;
use Lohndruckerei\Ordo\Service\ShipmentCancelRules;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Stornierte Paketscheine nachholen (Befund Vectura 25.12., z. B. Bestellung 2610111): Für Bestellungen mit Versandmeldungen im
 * Ordo-Protokoll (`shipment_reported`) liest der Befehl die Sendungen aus Vecturas Lesedienst `ShipmentStatusProvider::forOrder`
 * (lose, ohne Vectura-Klasse) und gibt jede stornierte Sendung an InternalShipmentService::onCancelled – genau wie das Ereignis
 * `ld_vectura.shipment.cancelled`. Wiederholbar: schon verarbeitete Stornos (Protokoll `shipment_cancelled`) werden übersprungen,
 * Positionen ohne Meldung dieser Sendung bleiben unberührt. `--dry-run` zeigt nur, was passieren würde.
 */
#[AsCommand(name: 'ordo:shipment:resync', description: 'Holt stornierte Vectura-Sendungen nach: Positionen zurück auf „Versandbereit“')]
class ShipmentResyncCommand extends Command
{
    public function __construct(
        private readonly Connection $connection,
        private readonly InternalShipmentService $shipments,
        /** Vectura `ShipmentStatusProvider` (optional, lose) */
        private readonly ?object $shipmentStatus = null,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('order', null, InputOption::VALUE_REQUIRED, 'Nur diese Bestellnummer, z. B. 2610111');
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Nur anzeigen, nichts ändern');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if ($this->shipmentStatus === null || !method_exists($this->shipmentStatus, 'forOrder')) {
            $output->writeln('Vectura ist nicht installiert – keine Sendungen zum Nachholen.');

            return Command::SUCCESS;
        }
        $dryRun = (bool) $input->getOption('dry-run');
        $orderNumber = \is_string($input->getOption('order')) ? trim($input->getOption('order')) : null;
        $context = Context::createCLIContext();

        $orders = 0;
        $cancelledShipments = 0;
        $totals = ['reverted' => 0, 'logged' => 0, 'staged' => 0, 'positions' => 0];
        foreach ($this->orders($orderNumber !== '' ? $orderNumber : null) as $order) {
            ++$orders;
            foreach ((array) $this->shipmentStatus->forOrder($order['orderId'], $context) as $shipment) {
                if (!\is_array($shipment) || ($shipment['status'] ?? null) !== 'cancelled') {
                    continue;
                }
                ++$cancelledShipments;
                // wie die Nutzlast des Ereignisses: wer storniert hat, steht in `cancelActor`
                $payload = ['actor' => $shipment['cancelActor'] ?? null, 'eventId' => null] + $shipment;
                $result = $this->shipments->onCancelled(ShipmentCancelRules::EVENT, $payload, $dryRun);
                foreach ($result['positions'] as $position) {
                    $output->writeln(\sprintf('%s %s Position %s: %s (Status %s, %d Stück storniert, noch %d von %d gültig%s)',
                        $dryRun ? '[Probe]' : '', $order['orderNumber'], $position['positionId'], $position['decision'],
                        PositionState::STATES[$position['state']][0] ?? $position['state'], $position['cancelled'], $position['remaining'],
                        $position['quantity'], $position['stage'] !== null ? ', Stand ' . $position['stage'] : ''));
                }
                $totals['reverted'] += $result['reverted'];
                $totals['logged'] += $result['logged'];
                $totals['staged'] += $result['staged'];
                $totals['positions'] += \count($result['positions']);
            }
        }
        $output->writeln(\sprintf('%d Bestellungen geprüft, %d stornierte Sendungen, %d Positionen betroffen%s.', $orders, $cancelledShipments,
            $totals['positions'], $dryRun ? ' (Probe, nichts geändert)' : \sprintf(', %d zurück auf „Versandbereit“, %d Stände gesetzt', $totals['reverted'], $totals['staged'])));

        return Command::SUCCESS;
    }

    /**
     * Bestellungen mit Versandmeldungen im Ordo-Protokoll (nur eigene Tabellen und die Bestellnummer).
     *
     * @return list<array{orderId: string, orderNumber: string}>
     */
    private function orders(?string $orderNumber): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT DISTINCT LOWER(HEX(oo.`order_id`)) AS `orderId`, o.`order_number` AS `orderNumber`
             FROM `ld_ordo_event` e
             JOIN `ld_ordo_order` oo ON oo.`id` = e.`ordo_order_id`
             JOIN `order` o ON o.`id` = oo.`order_id` AND o.`version_id` = :live
             WHERE e.`type` = :type' . ($orderNumber !== null ? ' AND o.`order_number` = :number' : '') . '
             ORDER BY o.`order_number`',
            ['type' => InternalShipmentRules::TYPE, 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)] + ($orderNumber !== null ? ['number' => $orderNumber] : [])
        );

        return array_map(static fn (array $r): array => ['orderId' => (string) $r['orderId'], 'orderNumber' => (string) $r['orderNumber']], $rows);
    }
}
