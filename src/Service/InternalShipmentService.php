<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Interne Positionen automatisch auf „Komplett versendet“ (KONZEPT E33): `ld_vectura.shipment.shipped` (Vectura sendungen.md,
 * schema 1; intern über Opus „Versand fertig“ mit `origin` `internal` und `externalId` `opus:<groupId>`, aber auch
 * Paketschein oder manuell) schaltet interne Positionen (Ziel `internal`, ohne Lieferantenbestellung), sobald die
 * gemeldete Menge die Positionsmenge erreicht (InternalShipmentRules). Eigene Übergaben (`externalId` `ordo:…`) setzt
 * SupplierReplyService schon selbst – hier ausgenommen.
 *
 * Je Position: erst Protokoll `shipment_reported` (Automatik, auch bei Teilmenge oder ohne Umschalten), dann der
 * Statuswechsel über OrderFileService::transition (mit Grund, eigenes Protokoll, Stand und „Abgeschlossen“ folgen dort).
 * Wirft nie: ein Fehler hier bricht Vectura nicht ab (nur Log).
 *
 * Teilversand (KONZEPT E34, Vertrag 1.5): Protokoll und Mengen gelten für jede gemeldete Position mit Akte (umgeschaltet
 * werden nur interne). Den Stand zu `ld_vectura.shipment.shipped` setzt dieser Dienst je Position über StageService::apply –
 * unter der Menge mit Schlüssel `partial` („Teilweise versendet“), sonst ohne („Komplett versendet“); StageSubscriber lässt das
 * Ereignis dafür aus.
 */
class InternalShipmentService
{
    public function __construct(
        private readonly Connection $connection,
        private readonly OrderFileService $orderFileService,
        private readonly LoggerInterface $logger,
        /** Stand je Position (E34); ohne (Tests) nur Protokoll und Status */
        private readonly ?StageService $stages = null,
    ) {
    }

    /**
     * @param array<string, mixed> $payload   Vectura-Nutzlast (`getPayload()`)
     * @param array<string, mixed> $stageMeta `meta` aus StageEvents::read (eventId, occurredAt, reason, actor, trackingCodes)
     *
     * @return array{switched: int, logged: int, staged: int}
     */
    public function onShipped(string $key, array $payload, array $stageMeta = []): array
    {
        $result = ['switched' => 0, 'logged' => 0, 'staged' => 0];
        if ($key !== 'ld_vectura.shipment.shipped' || SupplierReplyRules::isOwnHandover($payload['externalId'] ?? null)
            || ComplaintExecutionRules::complaintIdOf($payload) !== null) {
            // Ersatzsendung einer Reklamation zählt nicht zur Menge der Position (5.7.8)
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
                    $internal = InternalShipmentRules::isInternal($position['target'], $position['hasSupplierOrder']);
                    $reported = $this->reported($position['id']);
                    if ($eventId !== null && isset($reported['events'][$eventId])) {
                        continue; // dieselbe Meldung noch einmal (Wiederholung)
                    }
                    // F25 a (1.7): ohne Stückzahl zu einer fertigen Position nur ein weiteres Paket; nach dem Zurücksetzen schließt die
                    // nächste Meldung ab
                    $count = InternalShipmentRules::count($item['quantity'] ?? null, $position['quantity'], $reported['total'], $position['state']);
                    $quantity = $count['quantity'];
                    $total = $count['sum'];
                    $decision = InternalShipmentRules::decide($position['state'], $total, $position['quantity'], $internal);
                    $trackingCodes = \is_array($payload['trackingCodes'] ?? null) ? array_values($payload['trackingCodes']) : [];
                    // Vectura vec-22-1 b: weiteres Paket ohne Menge kommt mit `quantityUnknown: true` (gezählt wie ohne Menge)
                    $unknown = ($item['quantityUnknown'] ?? false) === true;

                    $this->orderFileService->log($position['ordoOrderId'], InternalShipmentRules::TYPE,
                        $count['parcel'] ? InternalShipmentRules::parcelMessage($source, $trackingCodes, $position['state'], $unknown)
                            : InternalShipmentRules::message($decision, $quantity, $count['total'], $position['quantity'], $position['state'], $source, $count['excess'], $unknown), [
                            'eventId' => $eventId,
                            'shipmentId' => $payload['shipmentId'] ?? null,
                            'origin' => $payload['origin'] ?? null,
                            'externalId' => $payload['externalId'] ?? null,
                            'trackingCodes' => $trackingCodes,
                            'quantity' => $quantity,
                            'total' => $count['total'],
                            'reported' => $count['sum'],
                            'excess' => $count['excess'],
                            'positionQuantity' => $position['quantity'],
                            'internal' => $internal,
                            'decision' => $decision,
                            'state' => $position['state'],
                            'parcel' => $count['parcel'],
                            'resumed' => $count['resumed'],
                            'quantityUnknown' => $unknown,
                        ], $context, $position['id']);
                    ++$result['logged'];

                    if ($decision === InternalShipmentRules::SHIP) {
                        $this->orderFileService->transition($position['id'], InternalShipmentRules::action($position['state']),
                            InternalShipmentRules::reason($source, $count['total'], $position['quantity']), $context);
                        ++$result['switched'];
                    }

                    // Stand je Position: Teilmenge „Teilweise versendet“, sonst „Komplett versendet“ (Regel 7 gilt wie immer)
                    // weiteres Paket zu einer fertigen Position: Stand bleibt (F25 a)
                    if ($this->stages !== null && !$count['parcel']) {
                        $stageKey = InternalShipmentRules::stageKey($total, $position['quantity']);
                        $meta = $stageMeta;
                        if ($stageKey !== null) {
                            $meta['reason'] = InternalShipmentRules::partialReason($source, $count['total'], $position['quantity']);
                        }
                        $result['staged'] += $this->stages->apply($key, $stageKey, ['positionIds' => [$position['id']]], $meta, $context);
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
