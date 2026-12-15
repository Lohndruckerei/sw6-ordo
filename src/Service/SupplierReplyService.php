<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Core\Ordo\SupplierOrder\OrdoSupplierOrderDefinition as SupplierOrderDefinition;
use Psr\Log\LoggerInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Übernimmt Antworten der Lieferanten aus LieferLotse (ab 0.19.0, „Eingang auswerten“):
 * - `confirmation`: Lieferantenbestellung → `confirmed`, Liefertermin (nur gespeichert) und Referenz des Lieferanten
 *   (an der Lieferantenbestellung; je Position ab 1.9 über SupplierReferenceService, auch bei `shipment`, F28 a);
 * - `shipment`: betroffene Positionen → „Komplett versendet“ (Übergang `ship`), Spediteur und Sendungsnummern nur in Ordo
 *   (Protokoll, ld_ordo_supplier_reply) – Shopware-Lieferungen (`order_delivery.trackingCodes`) bleiben Vectura-Sache;
 *   schon versendete Positionen nur im Protokoll; mit Vectura zusätzlich Übergabe per `ShipmentService::registerExternal`
 *   (KONZEPT E27, Vertrag sw6-vectura sendungen.md schema 1): Warnungen ins Protokoll, Fehler ins Protokoll und als Aufgabe
 *   `shipment_handover_failed`; Ordos eigene Übernahme läuft immer;
 *   Teillieferung über `items`, Teilmengen schalten nicht;
 * - `error`: Rückfrage oder Problem des Lieferanten (ab 1.30): eigene Aufgabe `supplier_question` je Meldung mit dem Text des
 *   Lieferanten; sie wird von Hand erledigt (eine spätere Bestätigung oder Versandmeldung schließt sie nicht). Bis 1.29 lief das
 *   als `supplier_order_failed`; solche offenen Aufgaben schließen weiter wie bisher.
 * Jede Übernahme steht als Automatik im Auftragsprotokoll. Dieselbe `messageId` wird nur einmal übernommen
 * (eindeutig in ld_ordo_supplier_reply); unbekannte Nummern gehen nur ins Log. Wirft nie.
 */
class SupplierReplyService
{
    /**
     * @param EntityRepository<\Lohndruckerei\Ordo\Core\Ordo\SupplierOrder\OrdoSupplierOrderCollection> $supplierOrderRepository
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly EntityRepository $supplierOrderRepository,
        private readonly OrderFileService $orderFileService,
        private readonly TaskService $tasks,
        private readonly LoggerInterface $logger,
        /** Vectura `ShipmentService` (on-invalid="null"); ohne Vectura null */
        private readonly ?object $vecturaShipments = null,
        /** Stand „Teilweise versendet“ für Teilmengen (KONZEPT E34); ohne (Tests) kein Stand */
        private readonly ?StageService $stages = null,
        /** Auftragsnummer des Lieferanten je Position (F28 a); ohne (Tests) nur an der Lieferantenbestellung */
        private readonly ?SupplierReferenceService $references = null,
        /** Reklamationen (Vertrag 1.10, 5.7.6): Versandmeldung einer Ersatzbestellung → Ersatz versendet */
        private readonly ?ComplaintProgressService $complaintProgress = null,
    ) {
    }

    /**
     * @param array<string, mixed> $reply aus SupplierReplyRules::normalize()
     *
     * @return string Ergebnis: processed, duplicate, unmatched, error
     */
    public function handle(array $reply): string
    {
        $rowId = Uuid::randomHex();
        try {
            $claimed = $this->connection->executeStatement(
                'INSERT IGNORE INTO `ld_ordo_supplier_reply` (`id`, `message_id`, `type`, `status`, `supplier_order_number`, `data`, `created_at`)
                 VALUES (:id, :message, :type, :status, :number, :data, NOW(3))',
                ['id' => Uuid::fromHexToBytes($rowId), 'message' => $reply['messageId'], 'type' => $reply['type'],
                    'status' => SupplierReplyRules::STATUS_PROCESSING, 'number' => $reply['supplierOrderNumber'],
                    'data' => json_encode($reply, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES)]
            );
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Lieferanten-Antwort nicht gespeichert.', ['messageId' => $reply['messageId'] ?? null, 'exception' => $e->getMessage()]);

            return 'error';
        }
        if ($claimed === 0) {
            $this->logger->info('Ordo: Lieferanten-Antwort schon übernommen, übersprungen.', ['messageId' => $reply['messageId']]);

            return 'duplicate';
        }

        try {
            $order = $this->supplierOrder($reply);
            if ($order === null) {
                $this->finish($rowId, SupplierReplyRules::STATUS_UNMATCHED, null, null);
                $this->logger->warning('Ordo: Lieferanten-Antwort ohne passende Lieferantenbestellung.', [
                    'messageId' => $reply['messageId'], 'supplierOrderNumber' => $reply['supplierOrderNumber'], 'orderNumber' => $reply['orderNumber'],
                ]);

                return SupplierReplyRules::STATUS_UNMATCHED;
            }

            $result = match ($reply['type']) {
                SupplierReplyRules::TYPE_CONFIRMATION => $this->confirm($order, $reply),
                SupplierReplyRules::TYPE_SHIPMENT => $this->ship($order, $reply, $rowId),
                default => $this->reject($order, $reply),
            };
            $this->finish($rowId, SupplierReplyRules::STATUS_PROCESSED, $order, $result);

            return SupplierReplyRules::STATUS_PROCESSED;
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Lieferanten-Antwort nicht übernommen.', ['messageId' => $reply['messageId'], 'exception' => $e->getMessage()]);
            try {
                $this->finish($rowId, SupplierReplyRules::STATUS_ERROR, null, ['error' => mb_substr($e->getMessage(), 0, 500)]);
            } catch (\Throwable) {
            }

            return 'error';
        }
    }

    /**
     * Übernommene Antworten je Lieferantenbestellung (für die Akte), älteste zuerst.
     *
     * @param list<string> $supplierOrderIds
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function forSupplierOrders(array $supplierOrderIds): array
    {
        $supplierOrderIds = array_values(array_filter($supplierOrderIds, static fn ($id): bool => \is_string($id) && Uuid::isValid($id)));
        if ($supplierOrderIds === []) {
            return [];
        }
        try {
            $rows = $this->connection->fetchAllAssociative(
                'SELECT LOWER(HEX(`supplier_order_id`)) AS supplierOrderId, `type`, `data`, `created_at`
                 FROM `ld_ordo_supplier_reply` WHERE `supplier_order_id` IN (:ids) AND `status` = :processed ORDER BY `created_at`',
                ['ids' => Uuid::fromHexToBytesList($supplierOrderIds), 'processed' => SupplierReplyRules::STATUS_PROCESSED],
                ['ids' => ArrayParameterType::BINARY]
            );
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Lieferanten-Antworten nicht gelesen.', ['exception' => $e->getMessage()]);

            return [];
        }
        $result = [];
        foreach ($rows as $row) {
            $data = json_decode((string) $row['data'], true) ?: [];
            $result[(string) $row['supplierOrderId']][] = [
                'type' => $row['type'],
                'at' => (new \DateTimeImmutable((string) $row['created_at'], new \DateTimeZone('UTC')))->format(\DATE_ATOM),
                'reference' => $data['reference'] ?? null,
                'deliveryDate' => $data['deliveryDate'] ?? null,
                'carrier' => $data['carrier'] ?? null,
                'trackingCodes' => $data['trackingCodes'] ?? [],
                'lineItemIds' => $data['result']['lineItemIds'] ?? [],
                // ab 0.8: Sendungsnummern je Bestellposition (bei Versandmeldungen), sonst leer
                'lineItemTracking' => \is_array($data['result']['lineItemTracking'] ?? null) ? $data['result']['lineItemTracking'] : [],
                'errorCode' => $data['errorCode'] ?? null,
                'errorText' => $data['errorText'] ?? null,
                'note' => ($data['result']['matchedBy'] ?? null) === SupplierReplyRules::MATCHED_BY_FALLBACK
                    ? trim(SupplierReplyRules::FALLBACK_NOTE . (($data['note'] ?? null) ? ' – ' . $data['note'] : ''))
                    : ($data['note'] ?? null),
                'matchedBy' => $data['result']['matchedBy'] ?? SupplierReplyRules::MATCHED_BY_NUMBER,
                // Übergabe an Vectura (nur Versandmeldungen mit Vectura): {status: registered|failed|partial, externalId, shipmentId, shipmentIds, trackingUrls, created, warnings, errorCode, error, shipments[]}
                'handover' => \is_array($data['result']['handover'] ?? null) ? $data['result']['handover'] : null,
            ];
        }

        return $result;
    }

    /**
     * Lieferantenbestellung zur Antwort: Nummer + Lieferant (gesendet/bestätigt bevorzugt), sonst die zuletzt aktive
     * Bestellung dieses Lieferanten zur Kundenbestellung.
     *
     * @param array<string, mixed> $reply
     *
     * @return array<string, mixed>|null
     */
    private function supplierOrder(array $reply): ?array
    {
        $sql = 'SELECT LOWER(HEX(so.`id`)) AS id, LOWER(HEX(so.`ordo_order_id`)) AS ordoOrderId, so.`number`, so.`status`,
                       so.`supplier_name` AS supplierName, so.`line_item_ids` AS lineItemIds, so.`payload`,
                       LOWER(HEX(so.`complaint_id`)) AS complaintId, c.`number` AS complaintNumber
                FROM `ld_ordo_supplier_order` so JOIN `ld_ordo_order` o ON o.`id` = so.`ordo_order_id`
                LEFT JOIN `ld_ordo_complaint` c ON c.`id` = so.`complaint_id`
                WHERE o.`order_id` = :orderId AND so.`supplier_id` = :supplierId %s
                ORDER BY so.`status` IN (:active) DESC, so.`created_at` DESC LIMIT 1';
        $params = ['orderId' => Uuid::fromHexToBytes($reply['orderId']), 'supplierId' => Uuid::fromHexToBytes($reply['supplierId']),
            'active' => SupplierOrderDefinition::ACTIVE];
        $types = ['active' => ArrayParameterType::STRING];

        $row = false;
        $matchedBy = SupplierReplyRules::MATCHED_BY_NUMBER;
        if ($reply['supplierOrderNumber'] !== null) {
            $row = $this->connection->fetchAssociative(\sprintf($sql, 'AND so.`number` = :number'), $params + ['number' => $reply['supplierOrderNumber']], $types);
        }
        if ($row === false) {
            // Ersatzweg: Nummer fehlt oder passt nicht → letzte aktive Bestellung dieses Lieferanten (im Protokoll kenntlich);
            // Ersatzbestellungen von Reklamationen nur über ihre Nummer
            $matchedBy = SupplierReplyRules::MATCHED_BY_FALLBACK;
            $row = $this->connection->fetchAssociative(\sprintf($sql, 'AND so.`status` IN (:active) AND so.`complaint_id` IS NULL'), $params, $types);
        }
        if ($row === false) {
            return null;
        }
        $row['matchedBy'] = $matchedBy;
        $row['complaintId'] = \is_string($row['complaintId'] ?? null) && $row['complaintId'] !== '' ? $row['complaintId'] : null;
        $row['lineItemIds'] = json_decode((string) $row['lineItemIds'], true) ?: [];
        $payload = json_decode((string) $row['payload'], true) ?: [];
        $row['payloadItems'] = \is_array($payload['items'] ?? null) ? array_values($payload['items']) : [];
        unset($row['payload']);

        return $row;
    }

    /**
     * @param array<string, mixed> $order
     * @param array<string, mixed> $reply
     *
     * @return array<string, mixed>
     */
    private function confirm(array $order, array $reply): array
    {
        $update = ['id' => $order['id'], 'confirmedAt' => new \DateTimeImmutable()];
        if ($order['status'] === SupplierOrderDefinition::STATUS_SENT) {
            $update['status'] = SupplierOrderDefinition::STATUS_CONFIRMED;
        }
        if ($reply['deliveryDate'] !== null) {
            $update['confirmedDeliveryDate'] = $reply['deliveryDate'];
        }
        if ($reply['reference'] !== null) {
            $update['supplierReference'] = $reply['reference'];
        }
        $context = Context::createDefaultContext();
        $this->supplierOrderRepository->update([$update], $context);

        $this->orderFileService->log($order['ordoOrderId'], 'supplier_order_confirmed', $this->message($order, $reply['note']), $this->payload($order, $reply, [
            'reference' => $reply['reference'],
            'deliveryDate' => $reply['deliveryDate'],
            'statusKept' => !isset($update['status']) ? $order['status'] : null,
        ]), $context);
        $this->tasks->resolve(TaskRules::SUPPLIER_ORDER_FAILED, $order['ordoOrderId'], null,
            \sprintf('Lieferant hat %s bestätigt', $order['number']), $reply['supplierId']);
        if (($order['complaintId'] ?? null) === null) {
            $this->applyReferences($order, $reply);
        }

        return ['status' => $update['status'] ?? $order['status']];
    }

    /**
     * Auftragsnummer des Lieferanten je Position (F28 a); Fehler nur ins Log, die Übernahme läuft weiter.
     *
     * @param array<string, mixed> $order
     * @param array<string, mixed> $reply
     */
    private function applyReferences(array $order, array $reply): void
    {
        if ($this->references === null) {
            return;
        }
        try {
            $this->references->applyReply($order, $reply);
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Auftragsnummer des Lieferanten nicht übernommen', ['messageId' => $reply['messageId'] ?? null, 'error' => $e->getMessage()]);
        }
    }

    /**
     * @param array<string, mixed> $order
     * @param array<string, mixed> $reply
     *
     * @return array<string, mixed>
     */
    private function ship(array $order, array $reply, string $rowId): array
    {
        if (($order['complaintId'] ?? null) !== null) {
            return $this->shipReplacement($order, $reply, $rowId);
        }
        $affected = SupplierReplyRules::matchItems($reply['items'], $order['payloadItems'], $order['lineItemIds']);
        $positions = $this->positions($order['ordoOrderId'], $affected['lineItemIds']);
        $text = SupplierReplyRules::shipmentText($reply['carrier'], $reply['trackingCodes']);
        $reason = \sprintf('Versandmeldung %s%s', $order['number'], $text !== '' ? ' – ' . $text : '');

        $shipped = [];
        $already = [];
        $skipped = [];
        $partialIds = [];
        $partialLineItems = [];
        $quantities = [];
        $notes = [];
        // Teilmengen über alle Versandmeldungen dieser Lieferantenbestellung (24 a, KONZEPT E34)
        $earlier = SupplierReplyRules::earlierQuantities($this->earlierShipments($order), $reply['messageId'] ?? null);
        $toUs = [];
        foreach ($positions as $lineItemId => $position) {
            // Wareneingang (Vertrag 1.22, 5.13.8): Ware kommt zu uns – kein „versendet“, keine Sendung an Vectura
            if ($position['goodsIn'] ?? false) {
                $toUs[$lineItemId] = $position['id'];
                continue;
            }
            $quantity = SupplierReplyRules::shipQuantity($position['state'], $affected['quantities'][$lineItemId] ?? null,
                $affected['ordered'][$lineItemId] ?? $position['quantity'], $earlier[$lineItemId] ?? 0);
            $quantities[$lineItemId] = ['positionId' => $position['id']] + $quantity;
            if (($note = SupplierReplyRules::excessNote($quantity)) !== null) {
                $notes[] = $note;
            }
            if ($quantity['decision'] === SupplierReplyRules::SHIP_ALREADY) {
                $already[] = $position['id']; // schon versendet: nur Protokoll, kein Fehler
                continue;
            }
            if ($quantity['decision'] === SupplierReplyRules::SHIP_PARTIAL) {
                $partialIds[] = $position['id'];
                $partialLineItems[] = $lineItemId;
                continue; // Teilmenge: Status bleibt, Stand „Teilweise versendet“ (E34), Protokoll
            }
            if ($quantity['decision'] === SupplierReplyRules::SHIP_SKIPPED) {
                $skipped[] = ['positionId' => $position['id'], 'state' => $position['state']];
                continue;
            }
            try {
                $this->orderFileService->transition($position['id'], 'ship', $reason, Context::createDefaultContext());
                $shipped[] = $position['id'];
            } catch (\Throwable $e) {
                $skipped[] = ['positionId' => $position['id'], 'state' => $position['state'], 'error' => mb_substr($e->getMessage(), 0, 200)];
            }
        }

        if ($partialIds !== [] && $this->stages !== null) {
            $this->stages->apply(StageEvents::VECTURA_SHIPPED, StageCatalog::KEY_PARTIAL, ['positionIds' => $partialIds], [
                'reason' => \sprintf('Teilmenge versendet (Versandmeldung %s)', $order['number']),
                'trackingCodes' => array_values(array_filter(array_map('strval', \is_array($reply['trackingCodes'] ?? null) ? $reply['trackingCodes'] : []))),
            ], Context::createDefaultContext());
        }

        $forCustomer = $affected;
        $forCustomer['lineItemIds'] = array_values(array_diff($affected['lineItemIds'], array_keys($toUs)));
        $groups = SupplierReplyRules::shipmentGroups($reply, $forCustomer);
        $handover = $forCustomer['lineItemIds'] !== [] ? $this->handOver($order, $reply, $forCustomer, $groups, $rowId) : null;

        $context = Context::createDefaultContext();
        $note = $reply['note'];
        if ($toUs !== []) {
            $notes[] = \sprintf('Ware unterwegs zu uns (Wareneingang): %d Position(en)', \count($toUs));
        }
        if ($notes !== []) {
            $note = trim(($note !== null && $note !== '' ? $note . ' – ' : '') . implode('; ', $notes));
        }
        $this->orderFileService->log($order['ordoOrderId'], 'supplier_order_shipped', $this->message($order, $note), $this->payload($order, $reply, [
            'carrier' => $reply['carrier'],
            'trackingCodes' => $reply['trackingCodes'],
            'positions' => \count($shipped),
            'alreadyShipped' => \count($already),
            'partial' => \count($partialIds),
            'toUs' => array_values($toUs),
            // ab 24 a: Mengen je Bestellposition (quantity = diese Meldung, total begrenzt, reported ungekürzt, excess, decision)
            'lineItemQuantities' => $quantities,
            'skipped' => $skipped,
            'unknownItems' => $affected['unknown'],
            'lineItemTracking' => SupplierReplyRules::lineItemTracking($groups),
            'shipmentId' => $handover['shipmentId'] ?? null,
            'shipmentIds' => $handover['shipmentIds'] ?? null,
            'trackingUrls' => $handover['trackingUrls'] ?? null,
        ]), $context);
        $this->tasks->resolve(TaskRules::SUPPLIER_ORDER_FAILED, $order['ordoOrderId'], null,
            \sprintf('Lieferant hat %s versendet', $order['number']), $reply['supplierId']);
        $this->applyReferences($order, $reply);

        return ['lineItemIds' => $affected['lineItemIds'], 'lineItemTracking' => SupplierReplyRules::lineItemTracking($groups),
            'shipped' => $shipped, 'alreadyShipped' => $already, 'partial' => $partialLineItems, 'skipped' => $skipped]
            + ($handover !== null ? ['handover' => $handover] : []);
    }

    /**
     * Versandmeldung einer Ersatzbestellung (Vertrag 1.10, 5.7.6): Status und Stand der Original-Positionen bleiben;
     * `replacement.shippedAt` an der Reklamation, Übergabe an Vectura als Ersatzsendung (`complaintId`).
     *
     * @param array<string, mixed> $order
     * @param array<string, mixed> $reply
     *
     * @return array<string, mixed>
     */
    private function shipReplacement(array $order, array $reply, string $rowId): array
    {
        $affected = SupplierReplyRules::matchItems($reply['items'], $order['payloadItems'], $order['lineItemIds']);
        $groups = SupplierReplyRules::shipmentGroups($reply, $affected);
        $handover = $this->handOver($order, $reply, $affected, $groups, $rowId);
        $codes = array_values(array_filter(array_map('strval', \is_array($reply['trackingCodes'] ?? null) ? $reply['trackingCodes'] : [])));
        $context = Context::createDefaultContext();
        $recorded = 0;
        if ($this->complaintProgress !== null) {
            $recorded = $this->complaintProgress->recordShipped((string) $order['complaintId'], $affected['lineItemIds'], $handover['shipmentIds'] ?? [], $codes, null, 'supplier_reply', $context);
        }
        $this->orderFileService->log($order['ordoOrderId'], 'supplier_order_shipped', $this->message($order, \sprintf('Ersatzlieferung zu %s', $order['complaintNumber'] ?? 'Reklamation')), $this->payload($order, $reply, [
            'carrier' => $reply['carrier'],
            'trackingCodes' => $reply['trackingCodes'],
            'complaintId' => $order['complaintId'],
            'complaintNumber' => $order['complaintNumber'] ?? null,
            'replacementPositions' => $recorded,
            'unknownItems' => $affected['unknown'],
            'shipmentIds' => $handover['shipmentIds'] ?? null,
        ]), $context);
        $this->tasks->resolve(TaskRules::SUPPLIER_ORDER_FAILED, $order['ordoOrderId'], null,
            \sprintf('Lieferant hat %s versendet', $order['number']), $reply['supplierId']);

        return ['lineItemIds' => $affected['lineItemIds'], 'replacement' => true, 'complaintId' => $order['complaintId']]
            + ($handover !== null ? ['handover' => $handover] : []);
    }

    /**
     * Versandmeldung an Vectura übergeben (nur wenn Vectura da ist), je Sendung aus SupplierReplyRules::shipmentGroups() ein
     * Aufruf. Warnungen und Fehler je Sendung ins Protokoll, Fehler zusätzlich als Aufgabe (eine je Auftrag + Lieferant); die
     * Aufgabe erledigt sich erst, wenn alle Sendungen der Meldung übergeben sind. Wirft nie. Das folgende
     * `ld_vectura.shipment.shipped` mit `externalId` `ordo:…` setzt keinen zweiten Stand (StageEvents::read).
     *
     * @param array<string, mixed>                                                     $order
     * @param array<string, mixed>                                                     $reply
     * @param array{lineItemIds: list<string>, quantities: array<string, ?int>}        $affected
     * @param list<array{n: ?int, lineItemIds: list<string>, trackingCodes: list<string>}> $groups
     *
     * @return array<string, mixed>|null null ohne Vectura oder ohne zugeordnete Position; sonst Zusammenfassung
     *                                   (`status` registered|failed|partial, erste `externalId`/`shipmentId`, alle `shipmentIds`,
     *                                   `trackingUrls`, `warnings`) und `shipments[]` je Sendung
     */
    private function handOver(array $order, array $reply, array $affected, array $groups, string $rowId): ?array
    {
        if ($this->vecturaShipments === null || !method_exists($this->vecturaShipments, 'registerExternal') || $groups === []) {
            return null;
        }
        $now = new \DateTimeImmutable();
        $shipments = [];
        foreach ($groups as $group) {
            $input = SupplierReplyRules::handoverInput($reply, $affected, $rowId, $now, $group);
            if ($input !== null && ($order['complaintId'] ?? null) !== null) {
                // Ersatzsendung (Vectura sendungen.md 7.5): zählt nicht zum Lieferstatus
                $input += ['complaintId' => $order['complaintId'], 'complaintNumber' => $order['complaintNumber'] ?? null];
            }
            if ($input !== null) {
                $shipments[] = ['n' => $group['n'], 'lineItemIds' => $group['lineItemIds'], 'trackingCodes' => $group['trackingCodes']]
                    + $this->register($order, $reply, $input);
            }
        }
        if ($shipments === []) {
            return null;
        }

        $failed = array_values(array_filter($shipments, static fn (array $s): bool => $s['status'] === 'failed'));
        if ($failed !== []) {
            $message = implode('; ', array_map(static fn (array $s): string => $s['error'], $failed));
            $this->tasks->raise(TaskRules::SHIPMENT_HANDOVER_FAILED, $order['ordoOrderId'], null, 'ordo', $rowId, [
                'supplierId' => $reply['supplierId'],
                'supplier' => $order['supplierName'],
                'number' => $order['number'],
                'message' => $message,
                'errorCode' => $failed[0]['errorCode'],
                'externalId' => $failed[0]['externalId'],
                'externalIds' => array_column($failed, 'externalId'),
                'messageId' => $reply['messageId'],
            ], $reply['supplierId'], $message);
        } else {
            $this->tasks->resolve(TaskRules::SHIPMENT_HANDOVER_FAILED, $order['ordoOrderId'], null,
                \sprintf('Sendung zu %s an Vectura übergeben', $order['number']), $reply['supplierId']);
        }

        $registered = array_values(array_filter($shipments, static fn (array $s): bool => $s['status'] === 'registered'));
        $first = $registered[0] ?? $shipments[0];
        $summary = [
            'status' => $failed === [] ? 'registered' : ($registered === [] ? 'failed' : 'partial'),
            'externalId' => $first['externalId'],
        ];
        if ($registered !== []) {
            $summary += [
                'shipmentId' => $first['shipmentId'],
                'shipmentIds' => array_values(array_filter(array_column($registered, 'shipmentId'))),
                'trackingUrls' => array_values(array_unique(array_merge(...array_column($registered, 'trackingUrls')))),
                'created' => $first['created'],
                'warnings' => array_merge(...array_column($registered, 'warnings')),
            ];
        } else {
            $summary += ['errorCode' => $first['errorCode'], 'error' => $first['error']];
        }

        return $summary + ['shipments' => $shipments];
    }

    /**
     * Eine Sendung an Vectura übergeben; Warnungen und Fehler ins Protokoll.
     *
     * @param array<string, mixed> $order
     * @param array<string, mixed> $reply
     * @param array<string, mixed> $input aus SupplierReplyRules::handoverInput()
     *
     * @return array<string, mixed>
     */
    private function register(array $order, array $reply, array $input): array
    {
        $context = Context::createDefaultContext();
        $lineItemIds = array_column($input['lineItems'], 'orderLineItemId');
        try {
            $answer = $this->vecturaShipments->registerExternal($input, $context);
            $answer = \is_array($answer) ? $answer : [];
        } catch (\Throwable $e) {
            $code = method_exists($e, 'getErrorCode') ? $e->getErrorCode() : null;
            $code = \is_string($code) && $code !== '' ? $code : 'error';
            $message = mb_substr($e->getMessage() !== '' ? $e->getMessage() : 'Vectura hat die Sendung nicht angelegt.', 0, 500);
            $this->logger->warning('Ordo: Versandmeldung nicht an Vectura übergeben.', ['externalId' => $input['externalId'], 'errorCode' => $code, 'exception' => $message]);
            $this->orderFileService->log($order['ordoOrderId'], 'vectura_shipment_failed', \sprintf('Sendung zu %s nicht an Vectura übergeben: %s', $order['number'], $message),
                $this->payload($order, $reply, ['externalId' => $input['externalId'], 'errorCode' => $code, 'error' => $message, 'lineItemIds' => $lineItemIds,
                    'trackingCodes' => $input['trackingCodes']]), $context);

            return ['status' => 'failed', 'externalId' => $input['externalId'], 'errorCode' => $code, 'error' => $message];
        }

        $warnings = array_values(array_filter(\is_array($answer['warnings'] ?? null) ? $answer['warnings'] : [], 'is_array'));
        $result = [
            'status' => 'registered',
            'externalId' => $input['externalId'],
            'shipmentId' => \is_string($answer['shipmentId'] ?? null) ? strtolower($answer['shipmentId']) : null,
            'trackingUrls' => array_values(array_filter(\is_array($answer['trackingUrls'] ?? null) ? $answer['trackingUrls'] : [], 'is_string')),
            'created' => (bool) ($answer['created'] ?? true),
            'warnings' => $warnings,
        ];
        if ($warnings !== []) {
            $this->orderFileService->log($order['ordoOrderId'], 'vectura_shipment_warnings', \sprintf('Vectura zu %s: %s', $order['number'], SupplierReplyRules::warningText($warnings)),
                $this->payload($order, $reply, ['externalId' => $input['externalId'], 'shipmentId' => $result['shipmentId'], 'warnings' => $warnings]), $context);
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $order
     * @param array<string, mixed> $reply
     *
     * @return array<string, mixed>
     */
    private function reject(array $order, array $reply): array
    {
        $text = $reply['errorText'] ?? $reply['note'] ?? 'Lieferant meldet einen Fehler (ohne Text).';
        $context = Context::createDefaultContext();
        $this->orderFileService->log($order['ordoOrderId'], 'supplier_order_rejected', $this->message($order, $text), $this->payload($order, $reply, [
            'errorCode' => $reply['errorCode'],
            'errorText' => $reply['errorText'],
        ]), $context);
        $taskId = $this->tasks->raise(TaskRules::SUPPLIER_QUESTION, $order['ordoOrderId'], null, 'ordo', $order['id'], [
            'supplierId' => $reply['supplierId'],
            'supplier' => $order['supplierName'],
            'number' => $order['number'],
            'message' => $text,
            'errorCode' => $reply['errorCode'],
            'errorText' => $reply['errorText'],
            'source' => 'supplier_reply',
            'messageId' => $reply['messageId'],
        ], $reply['supplierId'], $text, TaskRules::supplierQuestionKey($order['id'], (string) $reply['messageId']));

        return ['taskId' => $taskId];
    }

    /**
     * @param array<string, mixed> $order
     * @param array<string, mixed> $reply
     * @param array<string, mixed> $extra
     *
     * @return array<string, mixed>
     */
    private function payload(array $order, array $reply, array $extra): array
    {
        return [
            'number' => $order['number'],
            'supplier' => $order['supplierName'],
            'supplierOrderId' => $order['id'],
            'messageId' => $reply['messageId'],
            'fileName' => $reply['fileName'],
            'matchedBy' => $order['matchedBy'],
            'requestedNumber' => $order['matchedBy'] === SupplierReplyRules::MATCHED_BY_FALLBACK ? $reply['supplierOrderNumber'] : null,
        ] + array_filter($extra, static fn ($v): bool => $v !== null && $v !== []);
    }

    /** Text fürs Protokoll; beim Ersatzweg mit Hinweis, damit eine falsche Zuordnung auffällt. */
    private function message(array $order, ?string $text): ?string
    {
        if ($order['matchedBy'] !== SupplierReplyRules::MATCHED_BY_FALLBACK) {
            return $text;
        }

        return trim(SupplierReplyRules::FALLBACK_NOTE . ($text !== null && $text !== '' ? ' – ' . $text : ''));
    }

    /**
     * Positionen der Akte zu den Bestellpositionen.
     *
     * @param list<string> $lineItemIds
     *
     * @return array<string, array{id: string, state: ?string, quantity: int, goodsIn: bool}>
     */
    private function positions(string $ordoOrderId, array $lineItemIds): array
    {
        if ($lineItemIds === []) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(p.`id`)) AS id, LOWER(HEX(p.`order_line_item_id`)) AS lineItemId, s.`technical_name` AS state, li.`quantity` AS quantity,
                    p.`goods_in` IS NOT NULL AS goodsIn
             FROM `ld_ordo_position` p LEFT JOIN `state_machine_state` s ON s.`id` = p.`state_id`
             LEFT JOIN `order_line_item` li ON li.`id` = p.`order_line_item_id` AND li.`version_id` = :live
             WHERE p.`ordo_order_id` = :order AND p.`order_line_item_id` IN (:items)',
            ['order' => Uuid::fromHexToBytes($ordoOrderId), 'items' => Uuid::fromHexToBytesList($lineItemIds), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
            ['items' => ArrayParameterType::BINARY]
        );
        $result = [];
        foreach ($rows as $row) {
            $result[(string) $row['lineItemId']] = ['id' => (string) $row['id'], 'state' => $row['state'] !== null ? (string) $row['state'] : null,
                'quantity' => max(1, (int) ($row['quantity'] ?? 1)), 'goodsIn' => (bool) ($row['goodsIn'] ?? false)];
        }

        return $result;
    }

    /**
     * Payloads früherer Versandmeldungen dieser Lieferantenbestellung (Protokoll `supplier_order_shipped`), für die Summe.
     *
     * @param array<string, mixed> $order
     *
     * @return list<array<string, mixed>>
     */
    private function earlierShipments(array $order): array
    {
        $payloads = [];
        foreach ($this->connection->fetchFirstColumn(
            'SELECT `payload` FROM `ld_ordo_event` WHERE `ordo_order_id` = :order AND `type` = :type ORDER BY `created_at`',
            ['order' => Uuid::fromHexToBytes($order['ordoOrderId']), 'type' => 'supplier_order_shipped']
        ) as $raw) {
            $payload = \is_string($raw) ? json_decode($raw, true) : null;
            if (\is_array($payload) && strtolower((string) ($payload['supplierOrderId'] ?? '')) === strtolower((string) $order['id'])) {
                $payloads[] = $payload;
            }
        }

        return $payloads;
    }

    /**
     * @param array<string, mixed>|null $order
     * @param array<string, mixed>|null $result
     */
    private function finish(string $rowId, string $status, ?array $order, ?array $result): void
    {
        $data = $this->connection->fetchOne('SELECT `data` FROM `ld_ordo_supplier_reply` WHERE `id` = :id', ['id' => Uuid::fromHexToBytes($rowId)]);
        $data = (\is_string($data) ? json_decode($data, true) : null) ?: [];
        if ($result !== null) {
            $data['result'] = $result + ($order !== null ? ['matchedBy' => $order['matchedBy']] : []);
        }
        $this->connection->executeStatement(
            'UPDATE `ld_ordo_supplier_reply` SET `status` = :status, `ordo_order_id` = :ordo, `supplier_order_id` = :so, `data` = :data, `updated_at` = NOW(3) WHERE `id` = :id',
            [
                'status' => $status,
                'ordo' => $order !== null ? Uuid::fromHexToBytes($order['ordoOrderId']) : null,
                'so' => $order !== null ? Uuid::fromHexToBytes($order['id']) : null,
                'data' => json_encode($data, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES),
                'id' => Uuid::fromHexToBytes($rowId),
            ]
        );
    }
}
