<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Doctrine\DBAL\ArrayParameterType;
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
 *
 * V3: Lieferanten-Positionen (mit Lieferantenbestellung) in der Sendung schalten ebenso (aus `supplier_ordered` oder
 * `ready_to_ship`, Aktion `ship`). Doppelt mit LieferLotse `supplier_order_shipped` (SupplierReplyService) wird nichts:
 * Wer zuerst kommt, schaltet; der andere findet die Position fertig und protokolliert nur. Kreuzen sich beide, scheitert der
 * zweite Statuswechsel an der Status-Maschine – das zählt hier als „schon versendet“ (nur Log info, `shipment_reported` steht schon), nicht
 * als Fehler. Vectura bleibt lose: nur Ereignisname und Methoden, keine Vectura-Klasse.
 *
 * Paketschein storniert (`ld_vectura.shipment.cancelled`, Befund Vectura 25.12., onCancelled): Die Menge der stornierten Sendung
 * zählt nicht mehr (Protokoll `shipment_cancelled` mit `cancelledShipmentId`). Reicht die Menge in den übrigen gültigen Sendungen
 * nicht mehr, geht eine „Komplett versendete“ Position zurück auf „Versandbereit“ – ohne Flow (keine Kundenmail), Stand
 * „Teilweise versendet“ bzw. „Übergabe an Versand“, ebenfalls ohne Flow. Rechnung und Lieferstatus fasst Ordo hier nicht an:
 * Die Rechnung bleibt (beim erneuten Versand keine zweite, ShippingService: `order_fully_shipped` nur einmal, vorhandene Rechnung
 * wird erkannt), den Lieferstatus (`order_delivery`) zieht Vectura beim Storno selbst zurück. Doppelte Meldungen: je Position und
 * Sendung nur einmal.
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
                    $supplier = !$internal && InternalShipmentRules::isSupplier($position['hasSupplierOrder']);
                    $reported = $this->reported($position['id']);
                    if ($eventId !== null && isset($reported['events'][$eventId])) {
                        continue; // dieselbe Meldung noch einmal (Wiederholung)
                    }
                    // F25 a (1.7): ohne Stückzahl zu einer fertigen Position nur ein weiteres Paket; nach dem Zurücksetzen schließt die
                    // nächste Meldung ab
                    $count = InternalShipmentRules::count($item['quantity'] ?? null, $position['quantity'], $reported['total'], $position['state']);
                    $quantity = $count['quantity'];
                    $total = $count['sum'];
                    $decision = InternalShipmentRules::decide($position['state'], $total, $position['quantity'], $internal, $supplier);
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
                            'supplier' => $supplier,
                            'decision' => $decision,
                            'state' => $position['state'],
                            'parcel' => $count['parcel'],
                            'resumed' => $count['resumed'],
                            'quantityUnknown' => $unknown,
                        ], $context, $position['id']);
                    ++$result['logged'];

                    if ($decision === InternalShipmentRules::SHIP) {
                        try {
                            $this->orderFileService->transition($position['id'], InternalShipmentRules::action($position['state']),
                                InternalShipmentRules::reason($source, $count['total'], $position['quantity']), $context);
                            ++$result['switched'];
                        } catch (\Throwable $e) {
                            // V3: LieferLotse (oder ein anderer Lauf) war gerade schneller – Position ist schon fertig
                            if (!\in_array($this->state($position['id']), PositionState::FINISHED, true)) {
                                throw $e;
                            }
                            $this->logger->info('Ordo: Position schon versendet, Vectura-Meldung nur protokolliert', [
                                'positionId' => $position['id'], 'eventId' => $eventId,
                            ]);
                        }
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
     * Paketschein bzw. Sendung storniert (`ld_vectura.shipment.cancelled`). Je Position, deren Menge in dieser Sendung gemeldet war:
     * Menge abziehen, ggf. zurück auf „Versandbereit“ (ohne Flow), Stand nachziehen, Protokoll `shipment_cancelled`. Ohne Eintrag
     * `shipment_reported` dieser Sendung (z. B. eigene Übergabe, Ersatzsendung, nie gemeldet) passiert nichts; schon verarbeitete
     * Stornos werden übersprungen. Wirft nie. `$dryRun` (Befehl ordo:shipment:resync): nur ermitteln, nichts schreiben.
     *
     * @param array<string, mixed> $payload Vectura-Nutzlast (`getPayload()` bzw. ein Eintrag aus `ShipmentStatusProvider::forOrder`)
     *
     * @return array{reverted: int, logged: int, staged: int, positions: list<array{positionId: string, ordoOrderId: string, decision: string, state: string, cancelled: int, remaining: int, quantity: int, stage: ?string}>}
     */
    public function onCancelled(string $key, array $payload, bool $dryRun = false): array
    {
        $result = ['reverted' => 0, 'logged' => 0, 'staged' => 0, 'positions' => []];
        $shipmentId = \is_string($payload['shipmentId'] ?? null) && Uuid::isValid($payload['shipmentId']) ? strtolower($payload['shipmentId']) : null;
        if ($key !== ShipmentCancelRules::EVENT || $shipmentId === null || SupplierReplyRules::isOwnHandover($payload['externalId'] ?? null)
            || ComplaintExecutionRules::complaintIdOf($payload) !== null) {
            return $result;
        }
        $eventId = \is_string($payload['eventId'] ?? null) ? $payload['eventId'] : null;
        $trackingCodes = \is_array($payload['trackingCodes'] ?? null) ? array_values($payload['trackingCodes']) : [];
        $actor = ShipmentCancelRules::actorName($payload['actor'] ?? null);
        $context = Context::createDefaultContext();

        $seen = [];
        foreach (\is_array($payload['lineItems'] ?? null) ? $payload['lineItems'] : [] as $item) {
            $lineItemId = \is_array($item) ? ($item['orderLineItemId'] ?? null) : null;
            if (!\is_string($lineItemId) || !Uuid::isValid($lineItemId) || isset($seen[strtolower($lineItemId)])) {
                continue;
            }
            $seen[strtolower($lineItemId)] = true;
            try {
                $positions = $this->positions($lineItemId);
            } catch (\Throwable $e) {
                $this->logger->error('Ordo: Storno der Sendung für Position nicht verarbeitet', ['lineItemId' => $lineItemId, 'shipmentId' => $shipmentId, 'exception' => $e->getMessage()]);
                continue;
            }
            foreach ($positions as $position) {
                try {
                    $reported = $this->reported($position['id']);
                    if (!\array_key_exists($shipmentId, $reported['shipments']) || isset($reported['cancelled'][$shipmentId])) {
                        continue; // nicht in dieser Sendung gemeldet bzw. Storno schon verarbeitet (doppelte Meldung)
                    }
                    $cancelled = $reported['shipments'][$shipmentId];
                    $remaining = max(0, $reported['total'] - $cancelled);
                    $decision = ShipmentCancelRules::decide($position['state'], $remaining, $position['quantity']);
                    $stage = ShipmentCancelRules::stage($decision, $remaining);
                    $result['positions'][] = ['positionId' => $position['id'], 'ordoOrderId' => $position['ordoOrderId'], 'decision' => $decision,
                        'state' => $position['state'], 'cancelled' => $cancelled, 'remaining' => $remaining, 'quantity' => $position['quantity'], 'stage' => $stage];
                    if ($dryRun) {
                        continue;
                    }

                    // erst der Statuswechsel (ohne Flow): scheitert er, bleibt kein Storno-Eintrag, und ein neuer Lauf versucht es wieder
                    $to = $position['state'];
                    if ($decision === ShipmentCancelRules::REVERT) {
                        $to = $this->orderFileService->transitionWithValues($position['id'], ShipmentCancelRules::ACTION,
                            ShipmentCancelRules::reason($trackingCodes), $context, ['silent' => true])->getStateMachineState()?->getTechnicalName() ?? ShipmentCancelRules::TARGET_STATE;
                        ++$result['reverted'];
                    }

                    $this->orderFileService->log($position['ordoOrderId'], ShipmentCancelRules::TYPE,
                        ShipmentCancelRules::message($decision, $trackingCodes, $actor, $cancelled, $remaining, $position['quantity'], $position['state']), [
                            'eventId' => $eventId,
                            'cancelledShipmentId' => $shipmentId,
                            'trackingCodes' => $trackingCodes,
                            'cancelledQuantity' => $cancelled,
                            'remaining' => $remaining,
                            'positionQuantity' => $position['quantity'],
                            'decision' => $decision,
                            'from' => $position['state'],
                            'to' => $to,
                            'actor' => $actor,
                            'reasonCode' => $payload['reasonCode'] ?? null,
                            'origin' => $payload['origin'] ?? null,
                            'externalId' => $payload['externalId'] ?? null,
                        ], $context, $position['id']);
                    ++$result['logged'];

                    if ($this->stages !== null) {
                        $result['staged'] += $this->restage($position, $stage, $decision, $trackingCodes, $context);
                    }
                } catch (\Throwable $e) {
                    $this->logger->error('Ordo: Storno der Sendung für Position nicht verarbeitet', [
                        'positionId' => $position['id'], 'shipmentId' => $shipmentId, 'exception' => $e->getMessage(),
                    ]);
                }
            }
        }

        return $result;
    }

    /**
     * Stand nach dem Storno (ohne Flow): „Teilweise versendet“ bzw. „Übergabe an Versand“; ging die Position zurück, verlieren
     * andere Positionen den Stand „Abgeschlossen“ (wie ShippingResetService). Fehler nur ins Log.
     *
     * @param array{id: string, ordoOrderId: string, stageId: ?string} $position
     * @param list<mixed>                                             $trackingCodes
     */
    private function restage(array $position, ?string $stage, string $decision, array $trackingCodes, Context $context): int
    {
        if ($stage === null || $this->stages === null) {
            return 0;
        }
        $count = 0;
        try {
            $ids = $this->stageIds([ShipmentCancelRules::STAGE_PARTIAL, ShipmentCancelRules::STAGE_OPEN, ShipmentCancelRules::STAGE_SHIPPED]);
            $target = $ids[$stage] ?? null;
            if ($target !== null && $position['stageId'] !== $target) {
                $this->stages->set($position['id'], $target, ShipmentCancelRules::reason($trackingCodes), $context, false);
                ++$count;
            }
            $shipped = $ids[ShipmentCancelRules::STAGE_SHIPPED] ?? null;
            if ($decision === ShipmentCancelRules::REVERT && $shipped !== null) {
                foreach ($this->donePositions($position['ordoOrderId'], $position['id']) as $otherId) {
                    $this->stages->set($otherId, $shipped, ShipmentCancelRules::reopenReason($trackingCodes), $context, false);
                    ++$count;
                }
            }
        } catch (\Throwable $e) {
            $this->logger->warning('Ordo: Stand nach storniertem Paketschein nicht gesetzt', ['positionId' => $position['id'], 'exception' => $e->getMessage()]);
        }

        return $count;
    }

    /**
     * Aktive Stände nach technischem Namen.
     *
     * @param list<string> $names
     *
     * @return array<string, string>
     */
    private function stageIds(array $names): array
    {
        $ids = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT `technical_name`, LOWER(HEX(`id`)) AS `id` FROM `ld_ordo_stage` WHERE `technical_name` IN (:names) AND `active` = 1',
            ['names' => $names],
            ['names' => ArrayParameterType::STRING]
        ) as $row) {
            $ids[(string) $row['technical_name']] = (string) $row['id'];
        }

        return $ids;
    }

    /**
     * Andere, nicht stornierte Positionen des Auftrags mit Stand im Bereich `done`.
     *
     * @return list<string>
     */
    private function donePositions(string $ordoOrderId, string $exceptId): array
    {
        return array_map('strval', $this->connection->fetchFirstColumn(
            'SELECT LOWER(HEX(p.`id`)) FROM `ld_ordo_position` p
             JOIN `ld_ordo_stage` st ON st.`id` = p.`stage_id`
             LEFT JOIN `state_machine_state` s ON s.`id` = p.`state_id`
             WHERE p.`ordo_order_id` = :order AND p.`id` <> :except AND st.`area` = :done AND (s.`technical_name` IS NULL OR s.`technical_name` <> :cancelled)',
            ['order' => Uuid::fromHexToBytes($ordoOrderId), 'except' => Uuid::fromHexToBytes($exceptId), 'done' => StageCatalog::AREA_DONE, 'cancelled' => PositionState::CANCELLED]
        ));
    }

    /**
     * @return list<array{id: string, ordoOrderId: string, target: ?string, hasSupplierOrder: bool, state: string, quantity: int, stageId: ?string}>
     */
    private function positions(string $lineItemId): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(p.id)) AS id, LOWER(HEX(p.ordo_order_id)) AS ordoOrderId, p.target AS target,
                    p.supplier_order_id IS NOT NULL AS hasSupplierOrder, s.technical_name AS state, li.quantity AS quantity,
                    LOWER(HEX(p.stage_id)) AS stageId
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
            'stageId' => isset($row['stageId']) && $row['stageId'] !== '' ? (string) $row['stageId'] : null,
        ], $rows);
    }

    private function state(string $positionId): ?string
    {
        $state = $this->connection->fetchOne(
            'SELECT s.technical_name FROM ld_ordo_position p JOIN state_machine_state s ON s.id = p.state_id WHERE p.id = :id',
            ['id' => Uuid::fromHexToBytes($positionId)]
        );

        return \is_string($state) ? $state : null;
    }

    /**
     * Bisher gemeldete Menge der Position und die schon verarbeiteten Meldungen. Stornierte Sendungen (Protokoll `shipment_cancelled`
     * mit `cancelledShipmentId`) zählen nicht mehr mit; meldet dieselbe Sendung danach wieder, zählt sie neu (zeitliche Reihenfolge).
     *
     * @return array{total: int, events: array<string, true>, shipments: array<string, int>, cancelled: array<string, true>}
     */
    private function reported(string $positionId): array
    {
        $payloads = $this->connection->fetchFirstColumn(
            'SELECT `payload` FROM `ld_ordo_event` WHERE `position_id` = :position AND `type` IN (:types) ORDER BY `created_at`, `id`',
            ['position' => Uuid::fromHexToBytes($positionId), 'types' => [InternalShipmentRules::TYPE, ShipmentCancelRules::TYPE]],
            ['types' => ArrayParameterType::STRING]
        );
        $shipments = [];
        $cancelled = [];
        $events = [];
        foreach ($payloads as $raw) {
            $payload = \is_string($raw) ? json_decode($raw, true) : null;
            if (!\is_array($payload)) {
                continue;
            }
            if (\is_string($payload['eventId'] ?? null)) {
                $events[$payload['eventId']] = true;
            }
            if (\is_string($payload['cancelledShipmentId'] ?? null)) {
                $id = strtolower($payload['cancelledShipmentId']);
                $shipments[$id] = 0;
                $cancelled[$id] = true;
                continue;
            }
            // Meldungen ohne Sendungs-ID (alt, Lieferant) unter '' – nie storniert
            $id = \is_string($payload['shipmentId'] ?? null) ? strtolower($payload['shipmentId']) : '';
            $shipments[$id] = ($shipments[$id] ?? 0) + max(0, (int) ($payload['quantity'] ?? 0));
            unset($cancelled[$id]);
        }

        return ['total' => array_sum($shipments), 'events' => $events, 'shipments' => $shipments, 'cancelled' => $cancelled];
    }
}
