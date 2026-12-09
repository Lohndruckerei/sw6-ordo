<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Setzt den technischen Status interner Positionen aus Opus-Ereignissen (ProductionStateRules). Statuswechsel über
 * OrderFileService::transition mit Grund (Protokoll, Stand, Ereignis folgen dort), als Automatik (Systemkontext). Wirft nie.
 */
class ProductionStateService
{
    public function __construct(
        private readonly Connection $connection,
        private readonly OrderFileService $orderFileService,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @param array{eventName: string, matchKey: ?string, lineItemIds: list<string>, positionIds: list<string>} $read
     *
     * @return int Anzahl umgeschalteter Positionen
     */
    public function handle(array $read): int
    {
        $eventName = $read['eventName'];
        if (!ProductionStateRules::isOpus($eventName) || ($read['lineItemIds'] ?? []) === []) {
            return 0;
        }
        $count = 0;
        try {
            foreach ($this->positions($read['lineItemIds']) as $position) {
                $action = ProductionStateRules::action($eventName, $read['matchKey'] ?? null, $position['state'], $position['target'], $position['hasSupplierOrder']);
                if ($action === null) {
                    continue;
                }
                try {
                    $this->orderFileService->transition($position['id'], $action, ProductionStateRules::reason($eventName, $read['matchKey'] ?? null), Context::createDefaultContext());
                    ++$count;
                } catch (\Throwable $e) {
                    $this->logger->warning('Ordo: Status aus Opus nicht gesetzt', ['positionId' => $position['id'], 'event' => $eventName, 'action' => $action, 'exception' => $e->getMessage()]);
                }
            }
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Opus-Ereignis für den Status nicht auswertbar', ['event' => $eventName, 'exception' => $e->getMessage()]);
        }

        return $count;
    }

    /**
     * @param list<string> $lineItemIds
     *
     * @return list<array{id: string, state: string, target: ?string, hasSupplierOrder: bool}>
     */
    private function positions(array $lineItemIds): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(p.id)) AS id, s.technical_name AS state, p.target AS target, p.supplier_order_id IS NOT NULL AS hasSupplierOrder
             FROM ld_ordo_position p JOIN state_machine_state s ON s.id = p.state_id
             WHERE p.order_line_item_id IN (:ids)',
            ['ids' => Uuid::fromHexToBytesList(array_values(array_unique(array_map('strtolower', $lineItemIds))))],
            ['ids' => ArrayParameterType::BINARY]
        );

        return array_map(static fn (array $row): array => [
            'id' => (string) $row['id'],
            'state' => (string) $row['state'],
            'target' => $row['target'] !== null ? (string) $row['target'] : null,
            'hasSupplierOrder' => (bool) $row['hasSupplierOrder'],
        ], $rows);
    }
}
