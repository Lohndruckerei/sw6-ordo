<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\SupplierReply;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Service\OrderFileService;
use Lohndruckerei\Ordo\Service\PositionNumber;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Testtag B18 (Vertrag 1.38, 5.22): „Antwort erfassen“ je Lieferantenbestellung in der Akte. Übersetzt die Eingabe für den
 * LieferLotse-Dienst `ManualSupplierReply::record` (lose, ab LieferLotse main dd5c463). LieferLotse legt die Meldung in den Eingang und
 * wertet sie wie eine automatische Antwort aus; Ordo bekommt sie danach über `SupplierMessageReceivedEvent` wie jede Antwort
 * (Protokoll, Stand, Vectura-Übergabe, Versandmail). Ordo schreibt zusätzlich, wer die Antwort von Hand erfasst hat.
 */
class ManualReplyService
{
    public const KIND_LABELS = [
        'confirmation' => 'Auftragsbestätigung',
        'delivery_date' => 'Liefertermin',
        'shipment' => 'Versandmeldung',
        'problem' => 'Rückfrage',
    ];

    public function __construct(
        private readonly Connection $connection,
        private readonly OrderFileService $orderFileService,
        private readonly PositionNumber $positionNumber,
        private readonly ?object $manualSupplierReply = null,
    ) {
    }

    public function isAvailable(): bool
    {
        return $this->manualSupplierReply !== null && method_exists($this->manualSupplierReply, 'record');
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array{status: string, target: ?string, error: ?string, kind: string}
     */
    public function record(string $supplierOrderId, array $body, Context $context): array
    {
        if (!$this->isAvailable()) {
            throw new \DomainException('Antworten von Hand erfassen braucht LieferLotse mit dem Dienst „Antwort eines Lieferanten von Hand erfassen“.');
        }
        $row = $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(so.`ordo_order_id`)) AS `ordoOrderId`, LOWER(HEX(so.`supplier_id`)) AS `supplierId`, so.`number`, so.`supplier_number` AS `supplierNumber`, so.`line_item_ids`,
                    o.`order_number` AS `orderNumber`
             FROM `ld_ordo_supplier_order` so
             JOIN `ld_ordo_order` oo ON oo.`id` = so.`ordo_order_id`
             JOIN `order` o ON o.`id` = oo.`order_id` AND o.`version_id` = :live
             WHERE so.`id` = :id',
            ['id' => Uuid::fromHexToBytes($supplierOrderId), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
        );
        if ($row === false) {
            throw new \OutOfBoundsException();
        }
        $lineItemIds = array_values(array_filter(array_map('strtolower', (array) json_decode((string) $row['line_item_ids'], true)), [Uuid::class, 'isValid']));
        $request = ManualReplyRules::input($body, ['supplierOrderNumber' => (string) $row['number'], 'orderNumber' => (string) $row['orderNumber'], 'supplierNumber' => $row['supplierNumber']],
            $this->lineItems((string) $row['ordoOrderId'], $lineItemIds));

        $result = $context->scope(Context::SYSTEM_SCOPE, fn (Context $system): array => $this->manualSupplierReply->record(
            (string) $row['supplierId'], $request['kind'], $request['input'], $system,
        ));
        $status = \is_string($result['status'] ?? null) ? $result['status'] : 'error';
        $error = \is_string($result['error'] ?? null) && $result['error'] !== '' ? $result['error'] : null;
        $this->orderFileService->log((string) $row['ordoOrderId'], 'supplier_reply_manual',
            \sprintf('%s von Hand erfasst (%s)', self::KIND_LABELS[$request['kind']], $row['number']) . ($error !== null ? ': ' . $error : ''),
            ['supplierOrderId' => $supplierOrderId, 'kind' => $request['kind'], 'status' => $status, 'input' => $request['input']], $context);

        return ['status' => $status, 'target' => \is_string($result['target'] ?? null) ? $result['target'] : null, 'error' => $error, 'kind' => $request['kind']];
    }

    /**
     * @param list<string> $lineItemIds
     *
     * @return array<string, array{positionReference: ?string, productNumber: ?string}>
     */
    private function lineItems(string $ordoOrderId, array $lineItemIds): array
    {
        if ($lineItemIds === []) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(p.`id`)) AS `positionId`, LOWER(HEX(p.`order_line_item_id`)) AS `lineItemId`,
                    JSON_UNQUOTE(JSON_EXTRACT(li.`payload`, \'$.productNumber\')) AS `productNumber`
             FROM `ld_ordo_position` p
             LEFT JOIN `order_line_item` li ON li.`id` = p.`order_line_item_id` AND li.`version_id` = :live
             WHERE p.`ordo_order_id` = :ordo AND p.`order_line_item_id` IN (:ids)',
            ['ordo' => Uuid::fromHexToBytes($ordoOrderId), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION), 'ids' => Uuid::fromHexToBytesList($lineItemIds)],
            ['ids' => \Doctrine\DBAL\ArrayParameterType::BINARY],
        );
        $numbers = $this->positionNumber->forPositions(array_column($rows, 'positionId'));
        $result = [];
        foreach ($rows as $row) {
            $product = $row['productNumber'];
            $result[$row['lineItemId']] = [
                'positionReference' => $numbers[$row['positionId']]['positionNumber'] ?? null,
                'productNumber' => \is_string($product) && $product !== '' && $product !== 'null' ? $product : null,
            ];
        }

        return $result;
    }
}
