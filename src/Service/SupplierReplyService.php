<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Core\Ordo\SupplierOrder\OrdoSupplierOrderDefinition as SupplierOrderDefinition;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Übernimmt Antworten der Lieferanten aus LieferLotse (ab 0.19.0, „Eingang auswerten“):
 * - `confirmation`: Lieferantenbestellung → `confirmed`, Liefertermin (nur gespeichert) und Referenz des Lieferanten;
 * - `shipment`: betroffene Positionen → „Versendet“ (Übergang `ship`), Spediteur und Sendungsnummern nur in Ordo
 *   (Protokoll, ld_ordo_supplier_reply) – Shopware-Lieferungen (`order_delivery.trackingCodes`) bleiben Vectura-Sache;
 *   schon versendete Positionen nur im Protokoll; mit Vectura zusätzlich Übergabe per `ShipmentService::registerExternal`
 *   (KONZEPT E27, Vertrag sw6-vectura sendungen.md schema 1): Warnungen ins Protokoll, Fehler ins Protokoll und als Aufgabe
 *   `shipment_handover_failed`; Ordos eigene Übernahme läuft immer;
 *   Teillieferung über `items`, Teilmengen schalten nicht;
 * - `error`: Aufgabe `supplier_order_failed` mit Fehlertext; Bestätigung oder Versand erledigen sie automatisch.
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
                'errorCode' => $data['errorCode'] ?? null,
                'errorText' => $data['errorText'] ?? null,
                'note' => ($data['result']['matchedBy'] ?? null) === SupplierReplyRules::MATCHED_BY_FALLBACK
                    ? trim(SupplierReplyRules::FALLBACK_NOTE . (($data['note'] ?? null) ? ' – ' . $data['note'] : ''))
                    : ($data['note'] ?? null),
                'matchedBy' => $data['result']['matchedBy'] ?? SupplierReplyRules::MATCHED_BY_NUMBER,
                // Übergabe an Vectura (nur Versandmeldungen mit Vectura): {status: registered|failed, shipmentId, trackingUrls, created, warnings, errorCode, error}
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
                       so.`supplier_name` AS supplierName, so.`line_item_ids` AS lineItemIds, so.`payload`
                FROM `ld_ordo_supplier_order` so JOIN `ld_ordo_order` o ON o.`id` = so.`ordo_order_id`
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
            // Ersatzweg: Nummer fehlt oder passt nicht → letzte aktive Bestellung dieses Lieferanten (im Protokoll kenntlich)
            $matchedBy = SupplierReplyRules::MATCHED_BY_FALLBACK;
            $row = $this->connection->fetchAssociative(\sprintf($sql, 'AND so.`status` IN (:active)'), $params, $types);
        }
        if ($row === false) {
            return null;
        }
        $row['matchedBy'] = $matchedBy;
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

        return ['status' => $update['status'] ?? $order['status']];
    }

    /**
     * @param array<string, mixed> $order
     * @param array<string, mixed> $reply
     *
     * @return array<string, mixed>
     */
    private function ship(array $order, array $reply, string $rowId): array
    {
        $affected = SupplierReplyRules::matchItems($reply['items'], $order['payloadItems'], $order['lineItemIds']);
        $positions = $this->positions($order['ordoOrderId'], $affected['lineItemIds']);
        $text = SupplierReplyRules::shipmentText($reply['carrier'], $reply['trackingCodes']);
        $reason = \sprintf('Versandmeldung %s%s', $order['number'], $text !== '' ? ' – ' . $text : '');

        $shipped = [];
        $already = [];
        $skipped = [];
        foreach ($positions as $lineItemId => $position) {
            if (\in_array($lineItemId, $affected['partial'], true)) {
                continue; // Teilmenge: Position bleibt, steht nur im Protokoll
            }
            if (!\in_array($position['state'], SupplierReplyRules::SHIPPABLE, true)) {
                if ($position['state'] === PositionState::SHIPPED || $position['state'] === PositionState::DELIVERED) {
                    $already[] = $position['id']; // schon versendet: nur Protokoll, kein Fehler
                } else {
                    $skipped[] = ['positionId' => $position['id'], 'state' => $position['state']];
                }
                continue;
            }
            try {
                $this->orderFileService->transition($position['id'], 'ship', $reason, Context::createDefaultContext());
                $shipped[] = $position['id'];
            } catch (\Throwable $e) {
                $skipped[] = ['positionId' => $position['id'], 'state' => $position['state'], 'error' => mb_substr($e->getMessage(), 0, 200)];
            }
        }

        $handover = $this->handOver($order, $reply, $affected, $rowId);

        $context = Context::createDefaultContext();
        $this->orderFileService->log($order['ordoOrderId'], 'supplier_order_shipped', $this->message($order, $reply['note']), $this->payload($order, $reply, [
            'carrier' => $reply['carrier'],
            'trackingCodes' => $reply['trackingCodes'],
            'positions' => \count($shipped),
            'alreadyShipped' => \count($already),
            'partial' => \count($affected['partial']),
            'skipped' => $skipped,
            'unknownItems' => $affected['unknown'],
            'shipmentId' => $handover['shipmentId'] ?? null,
            'trackingUrls' => $handover['trackingUrls'] ?? null,
        ]), $context);
        $this->tasks->resolve(TaskRules::SUPPLIER_ORDER_FAILED, $order['ordoOrderId'], null,
            \sprintf('Lieferant hat %s versendet', $order['number']), $reply['supplierId']);

        return ['lineItemIds' => $affected['lineItemIds'], 'shipped' => $shipped, 'alreadyShipped' => $already, 'partial' => $affected['partial'], 'skipped' => $skipped]
            + ($handover !== null ? ['handover' => $handover] : []);
    }

    /**
     * Versandmeldung an Vectura übergeben (nur wenn Vectura da ist). Warnungen und Fehler ins Protokoll, Fehler zusätzlich als
     * Aufgabe; wirft nie. Das folgende `ld_vectura.shipment.shipped` mit `externalId` `ordo:…` setzt keinen zweiten Stand
     * (StageEvents::read).
     *
     * @param array<string, mixed>                                              $order
     * @param array<string, mixed>                                              $reply
     * @param array{lineItemIds: list<string>, quantities: array<string, ?int>} $affected
     *
     * @return array<string, mixed>|null null ohne Vectura oder ohne zugeordnete Position
     */
    private function handOver(array $order, array $reply, array $affected, string $rowId): ?array
    {
        if ($this->vecturaShipments === null || !method_exists($this->vecturaShipments, 'registerExternal')) {
            return null;
        }
        $input = SupplierReplyRules::handoverInput($reply, $affected, $rowId, new \DateTimeImmutable());
        if ($input === null) {
            return null;
        }
        $context = Context::createDefaultContext();
        try {
            $answer = $this->vecturaShipments->registerExternal($input, $context);
            $answer = \is_array($answer) ? $answer : [];
        } catch (\Throwable $e) {
            $code = method_exists($e, 'getErrorCode') ? $e->getErrorCode() : null;
            $code = \is_string($code) && $code !== '' ? $code : 'error';
            $message = mb_substr($e->getMessage() !== '' ? $e->getMessage() : 'Vectura hat die Sendung nicht angelegt.', 0, 500);
            $result = ['status' => 'failed', 'externalId' => $input['externalId'], 'errorCode' => $code, 'error' => $message];
            $this->logger->warning('Ordo: Versandmeldung nicht an Vectura übergeben.', ['externalId' => $input['externalId'], 'errorCode' => $code, 'exception' => $message]);
            $this->orderFileService->log($order['ordoOrderId'], 'vectura_shipment_failed', \sprintf('Sendung zu %s nicht an Vectura übergeben: %s', $order['number'], $message),
                $this->payload($order, $reply, ['externalId' => $input['externalId'], 'errorCode' => $code, 'error' => $message, 'lineItemIds' => $affected['lineItemIds']]), $context);
            $this->tasks->raise(TaskRules::SHIPMENT_HANDOVER_FAILED, $order['ordoOrderId'], null, 'ordo', $rowId, [
                'supplierId' => $reply['supplierId'],
                'supplier' => $order['supplierName'],
                'number' => $order['number'],
                'message' => $message,
                'errorCode' => $code,
                'externalId' => $input['externalId'],
                'messageId' => $reply['messageId'],
            ], $reply['supplierId'], $message);

            return $result;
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
        $this->tasks->resolve(TaskRules::SHIPMENT_HANDOVER_FAILED, $order['ordoOrderId'], null,
            \sprintf('Sendung zu %s an Vectura übergeben', $order['number']), $reply['supplierId']);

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
        $taskId = $this->tasks->raise(TaskRules::SUPPLIER_ORDER_FAILED, $order['ordoOrderId'], null, 'ordo', $order['id'], [
            'supplierId' => $reply['supplierId'],
            'supplier' => $order['supplierName'],
            'number' => $order['number'],
            'message' => $text,
            'errorCode' => $reply['errorCode'],
            'errorText' => $reply['errorText'],
            'source' => 'supplier_reply',
            'messageId' => $reply['messageId'],
        ], $reply['supplierId'], $text);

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
     * @return array<string, array{id: string, state: ?string}>
     */
    private function positions(string $ordoOrderId, array $lineItemIds): array
    {
        if ($lineItemIds === []) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(p.`id`)) AS id, LOWER(HEX(p.`order_line_item_id`)) AS lineItemId, s.`technical_name` AS state
             FROM `ld_ordo_position` p LEFT JOIN `state_machine_state` s ON s.`id` = p.`state_id`
             WHERE p.`ordo_order_id` = :order AND p.`order_line_item_id` IN (:items)',
            ['order' => Uuid::fromHexToBytes($ordoOrderId), 'items' => Uuid::fromHexToBytesList($lineItemIds)],
            ['items' => ArrayParameterType::BINARY]
        );
        $result = [];
        foreach ($rows as $row) {
            $result[(string) $row['lineItemId']] = ['id' => (string) $row['id'], 'state' => $row['state'] !== null ? (string) $row['state'] : null];
        }

        return $result;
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
