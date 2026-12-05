<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Interne Positionen automatisch auf „Versendet“ (KONZEPT E33): `ld_vectura.shipment.shipped` (Vectura sendungen.md,
 * schema 1; intern über Opus „Versand fertig“ mit `origin` `internal` und `externalId` `opus:<groupId>`, aber auch
 * Paketschein oder manuell) schaltet interne Positionen (Ziel `internal`, ohne Lieferantenbestellung), sobald die
 * gemeldete Menge die Positionsmenge erreicht (InternalShipmentRules). Eigene Übergaben (`externalId` `ordo:…`) setzt
 * SupplierReplyService schon selbst – hier ausgenommen.
 *
 * Je Position: erst Protokoll `shipment_reported` (Automatik, auch bei Teilmenge oder ohne Umschalten), dann der
 * Statuswechsel über OrderFileService::transition (mit Grund, eigenes Protokoll, Stand und „Abgeschlossen“ folgen dort).
 * Wirft nie: ein Fehler hier bricht Vectura nicht ab (nur Log).
 */
class InternalShipmentService
{
    public function __construct(
        private readonly Connection $connection,
        private readonly OrderFileService $orderFileService,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @param array<string, mixed> $payload Vectura-Nutzlast (`getPayload()`)
     *
     * @return array{switched: int, logged: int}
     */
    public function onShipped(string $key, array $payload): array
    {
        $result = ['switched' => 0, 'logged' => 0];
        if ($key !== 'ld_vectura.shipment.shipped' || SupplierReplyRules::isOwnHandover($payload['externalId'] ?? null)) {
            return $result;
        }
        $eventId = \is_string($payload['eventId'] ?? null) ? $payload['eventId'] : null;
        $source = \is_string($payload['externalId'] ?? null) && $payload['externalId'] !== '' ? $payload['externalId']
            : (\is_string($payload['origin'] ?? null) ? $payload['origin'] : null);
        $context = Context::createDefaultContext();

        foreach (\is_array($payload['lineItems'] ?? null) ? $payload['lineItems'] : [] as $item) {
            $lineItemId = \is_array($item) ? ($item['orderLineItemId'] ?? null) : null;
            if (!\is_string($lineItemId) || !Uuid::isValid($lineItemId)) {
                continue;
            }
            try {
                foreach ($this->positions($lineItemId) as $position) {
                    if (!InternalShipmentRules::isInternal($position['target'], $position['hasSupplierOrder'])) {
                        continue;
                    }
                    $reported = $this->reported($position['id']);
                    if ($eventId !== null && isset($reported['events'][$eventId])) {
                        continue; // dieselbe Meldung noch einmal (Wiederholung)
                    }
                    $quantity = InternalShipmentRules::quantity($item['quantity'] ?? null, $position['quantity'], $reported['total']);
                    $total = $reported['total'] + $quantity;
                    $decision = InternalShipmentRules::decide($position['state'], $total, $position['quantity']);

                    $this->orderFileService->log($position['ordoOrderId'], InternalShipmentRules::TYPE,
                        InternalShipmentRules::message($decision, $quantity, $total, $position['quantity'], $position['state'], $source), [
                            'eventId' => $eventId,
                            'shipmentId' => $payload['shipmentId'] ?? null,
                            'origin' => $payload['origin'] ?? null,
                            'externalId' => $payload['externalId'] ?? null,
                            'trackingCodes' => \is_array($payload['trackingCodes'] ?? null) ? array_values($payload['trackingCodes']) : [],
                            'quantity' => $quantity,
                            'total' => $total,
                            'positionQuantity' => $position['quantity'],
                            'decision' => $decision,
                            'state' => $position['state'],
                        ], $context, $position['id']);
                    ++$result['logged'];

                    if ($decision === InternalShipmentRules::SHIP) {
                        $this->orderFileService->transition($position['id'], InternalShipmentRules::action($position['state']),
                            InternalShipmentRules::reason($source, $total, $position['quantity']), $context);
                        ++$result['switched'];
                    }
                }
            } catch (\Throwable $e) {
                $this->logger->error('Ordo: Versandmeldung für interne Position nicht verarbeitet', [
                    'lineItemId' => $lineItemId, 'eventId' => $eventId, 'exception' => $e->getMessage(),
                ]);
            }
        }

        return $result;
    }

    /**
     * @return list<array{id: string, ordoOrderId: string, target: ?string, hasSupplierOrder: bool, state: string, quantity: int}>
     */
    private function positions(string $lineItemId): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(p.id)) AS id, LOWER(HEX(p.ordo_order_id)) AS ordoOrderId, p.target AS target,
                    p.supplier_order_id IS NOT NULL AS hasSupplierOrder, s.technical_name AS state, li.quantity AS quantity
             FROM ld_ordo_position p
             JOIN state_machine_state s ON s.id = p.state_id
             LEFT JOIN order_line_item li ON li.id = p.order_line_item_id AND li.version_id = :live
             WHERE p.order_line_item_id = :lineItem',
            ['lineItem' => Uuid::fromHexToBytes(strtolower($lineItemId)), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)]
        );

        return array_map(static fn (array $row): array => [
            'id' => (string) $row['id'],
            'ordoOrderId' => (string) $row['ordoOrderId'],
            'target' => $row['target'] !== null ? (string) $row['target'] : null,
            'hasSupplierOrder' => (bool) $row['hasSupplierOrder'],
            'state' => (string) $row['state'],
            'quantity' => max(1, (int) ($row['quantity'] ?? 1)),
        ], $rows);
    }

    /**
     * Bisher gemeldete Menge der Position und die schon verarbeiteten Meldungen.
     *
     * @return array{total: int, events: array<string, true>}
     */
    private function reported(string $positionId): array
    {
        $payloads = $this->connection->fetchFirstColumn(
            'SELECT `payload` FROM `ld_ordo_event` WHERE `position_id` = :position AND `type` = :type',
            ['position' => Uuid::fromHexToBytes($positionId), 'type' => InternalShipmentRules::TYPE]
        );
        $total = 0;
        $events = [];
        foreach ($payloads as $raw) {
            $payload = \is_string($raw) ? json_decode($raw, true) : null;
            if (!\is_array($payload)) {
                continue;
            }
            $total += max(0, (int) ($payload['quantity'] ?? 0));
            if (\is_string($payload['eventId'] ?? null)) {
                $events[$payload['eventId']] = true;
            }
        }

        return ['total' => $total, 'events' => $events];
    }
}
