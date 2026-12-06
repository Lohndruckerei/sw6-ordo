<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Auftragsnummer des Lieferanten je Position (F28 a, Vertrag admin-api.md 1.9, 5.6): automatisch aus Antworten von LieferLotse
 * (Bestätigung, Versandmeldung) und von Hand (Route `supplier-reference`). Jede Änderung steht im Protokoll
 * `supplier_reference_set` (alt → neu). Die Nummer an der Lieferantenbestellung bleibt unberührt.
 */
class SupplierReferenceService
{
    public function __construct(
        private readonly Connection $connection,
        private readonly OrderFileService $orderFileService,
    ) {
    }

    /**
     * Von Hand setzen, ändern oder leeren. Danach Quelle `manual` (geleert: null, dann darf die Automatik wieder).
     *
     * @return array{supplierReference: ?string, supplierReferenceSource: ?string}
     */
    public function set(string $positionId, mixed $value, ?string $reason, Context $context): array
    {
        $positionId = strtolower($positionId);
        $value = SupplierReferenceRules::clean($value);
        $row = $this->row($positionId);
        if ($row === null) {
            throw new \OutOfBoundsException('Position nicht gefunden');
        }
        $source = $value !== null ? SupplierReferenceRules::SOURCE_MANUAL : null;
        if ($row['reference'] === $value && $row['source'] === $source) {
            return ['supplierReference' => $value, 'supplierReferenceSource' => $source];
        }
        $this->write($row, $value, $source, $reason !== null && trim($reason) !== '' ? mb_substr(trim($reason), 0, 500) : null, null, $context);

        return ['supplierReference' => $value, 'supplierReferenceSource' => $source];
    }

    /**
     * Aus einer Antwort von LieferLotse (Bestätigung oder Versandmeldung). Wirft nie.
     *
     * @param array<string, mixed> $order Lieferantenbestellung aus SupplierReplyService
     * @param array<string, mixed> $reply aus SupplierReplyRules::normalize()
     *
     * @return int Anzahl geänderter Positionen
     */
    public function applyReply(array $order, array $reply): int
    {
        $lineItemIds = array_values(array_map('strtolower', array_filter($order['lineItemIds'] ?? [], 'is_string')));
        if ($lineItemIds === []) {
            foreach ($order['payloadItems'] ?? [] as $item) {
                if (\is_string($item['orderLineItemId'] ?? null)) {
                    $lineItemIds[] = strtolower($item['orderLineItemId']);
                }
            }
        }
        $matched = SupplierReplyRules::matchItems($reply['items'] ?? [], $order['payloadItems'] ?? [], $lineItemIds);
        $wanted = SupplierReferenceRules::fromReply($lineItemIds, $matched['references'], $reply['reference'] ?? null);
        if ($wanted === []) {
            return 0;
        }
        $changed = 0;
        $context = Context::createDefaultContext();
        foreach ($this->rowsForLineItems((string) $order['ordoOrderId'], array_keys($wanted)) as $lineItemId => $row) {
            $new = $wanted[$lineItemId];
            if (!SupplierReferenceRules::autoApplies($row['reference'], $row['source'], $new['value'], $new['from'])) {
                continue;
            }
            try {
                $this->write($row, $new['value'], SupplierReferenceRules::SOURCE_LIEFERLOTSE, null, $reply['messageId'] ?? null, $context);
                ++$changed;
            } catch (\Throwable) {
                // eine Position darf die anderen nicht aufhalten
            }
        }

        return $changed;
    }

    /** @param array{id: string, ordoOrderId: string, reference: ?string, source: ?string} $row */
    private function write(array $row, ?string $value, ?string $source, ?string $reason, ?string $messageId, Context $context): void
    {
        $this->connection->executeStatement(
            'UPDATE `ld_ordo_position` SET `supplier_reference` = :value, `supplier_reference_source` = :source, `updated_at` = NOW(3) WHERE `id` = :id',
            ['value' => $value, 'source' => $source, 'id' => Uuid::fromHexToBytes($row['id'])]
        );
        $message = SupplierReferenceRules::message($row['reference'], $value);
        if ($reason !== null) {
            $message .= ' – ' . $reason;
        }
        $this->orderFileService->log($row['ordoOrderId'], SupplierReferenceRules::TYPE, $message, [
            'from' => $row['reference'],
            'to' => $value,
            'source' => $source ?? SupplierReferenceRules::SOURCE_MANUAL,
            'reason' => $reason,
            'messageId' => $messageId,
        ], $context, $row['id']);
    }

    /** @return array{id: string, ordoOrderId: string, reference: ?string, source: ?string}|null */
    private function row(string $positionId): ?array
    {
        if (!Uuid::isValid($positionId)) {
            return null;
        }
        $row = $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(`id`)) AS id, LOWER(HEX(`ordo_order_id`)) AS ordoOrderId, `supplier_reference` AS reference, `supplier_reference_source` AS source
             FROM `ld_ordo_position` WHERE `id` = :id',
            ['id' => Uuid::fromHexToBytes($positionId)]
        );

        return $row === false ? null : self::normalize($row);
    }

    /**
     * @param list<string> $lineItemIds
     *
     * @return array<string, array{id: string, ordoOrderId: string, reference: ?string, source: ?string}>
     */
    private function rowsForLineItems(string $ordoOrderId, array $lineItemIds): array
    {
        $lineItemIds = array_values(array_filter($lineItemIds, [Uuid::class, 'isValid']));
        if ($lineItemIds === [] || !Uuid::isValid($ordoOrderId)) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`id`)) AS id, LOWER(HEX(`ordo_order_id`)) AS ordoOrderId, LOWER(HEX(`order_line_item_id`)) AS lineItemId,
                    `supplier_reference` AS reference, `supplier_reference_source` AS source
             FROM `ld_ordo_position` WHERE `ordo_order_id` = :order AND `order_line_item_id` IN (:items)',
            ['order' => Uuid::fromHexToBytes($ordoOrderId), 'items' => Uuid::fromHexToBytesList($lineItemIds)],
            ['items' => ArrayParameterType::BINARY]
        );
        $result = [];
        foreach ($rows as $row) {
            $result[(string) $row['lineItemId']] = self::normalize($row);
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array{id: string, ordoOrderId: string, reference: ?string, source: ?string}
     */
    private static function normalize(array $row): array
    {
        return ['id' => (string) $row['id'], 'ordoOrderId' => (string) $row['ordoOrderId'],
            'reference' => $row['reference'] !== null && $row['reference'] !== '' ? (string) $row['reference'] : null,
            'source' => $row['source'] !== null ? (string) $row['source'] : null];
    }
}
