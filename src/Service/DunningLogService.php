<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Trägt Pecunias Mahn- und Sperr-Ereignisse ins Protokoll der Akte ein und liest daraus `invoiceBlocked`
 * (Vertrag 1.17, 5.10). Nur lesend gegenüber Pecunia: kein Eingriff in Zahlung, Status oder Akte.
 */
class DunningLogService
{
    public function __construct(
        private readonly Connection $connection,
        private readonly OrderFileService $orderFileService,
    ) {
    }

    /**
     * @param array<string, mixed> $values `getValues()` des Pecunia-Ereignisses
     *
     * @return bool ob ein Eintrag geschrieben wurde
     */
    public function record(string $eventName, array $values): bool
    {
        $entry = DunningRules::entry($eventName, $values);
        if ($entry === null || !Uuid::isValid($entry['orderId'])) {
            return false;
        }

        return (bool) $this->connection->transactional(function () use ($entry): bool {
            // Akte sperren, damit zwei gleichzeitige gleiche Ereignisse nicht beide eintragen
            $ordoOrderId = $this->connection->fetchOne(
                'SELECT LOWER(HEX(id)) FROM ld_ordo_order WHERE order_id = :orderId ORDER BY created_at LIMIT 1 FOR UPDATE',
                ['orderId' => Uuid::fromHexToBytes($entry['orderId'])]
            );
            if (!\is_string($ordoOrderId) || $ordoOrderId === '') {
                return false; // keine Akte: nichts tun
            }
            if ($entry['key'] !== null && $this->exists($ordoOrderId, $entry['type'], $entry['key'])) {
                return false;
            }
            $this->orderFileService->log($ordoOrderId, $entry['type'], $entry['message'], $entry['payload'], Context::createDefaultContext());

            return true;
        });
    }

    /**
     * `invoiceBlocked` je Akte (5.10.2): Die Sperre gilt bei Pecunia je Kunde. Maßgeblich ist der letzte Eintrag
     * `invoice_blocked` bzw. `invoice_unblocked` über alle Akten mit demselben Kunden (`order_customer.customer_id`), auch
     * wenn Sperre und Freigabe an verschiedenen Bestellungen stehen. Ohne Kunden (`customer_id` leer) nicht gesperrt.
     * Eine Abfrage für alle IDs; Weg über die Indizes order_customer.customer_id und ld_ordo_event (ordo_order_id, type).
     *
     * @param list<string> $ordoOrderIds
     *
     * @return array<string, array{blocked: bool, reason: string|null, since: string|null, orderNumber: string|null, ordoOrderId: string|null}> Schlüssel = ID klein
     */
    public function invoiceBlocked(array $ordoOrderIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('strtolower', $ordoOrderIds), [Uuid::class, 'isValid'])));
        if ($ids === []) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(t.id)) AS target, LOWER(HEX(e.ordo_order_id)) AS ordoOrderId, e.type, e.payload,
                    e.created_at AS createdAt, ord.order_number AS orderNumber
               FROM ld_ordo_order t
               JOIN order_customer tc ON tc.order_id = t.order_id AND tc.order_version_id = t.order_version_id
               JOIN order_customer oc ON oc.customer_id = tc.customer_id
               JOIN ld_ordo_order o ON o.order_id = oc.order_id AND o.order_version_id = oc.order_version_id
               JOIN ld_ordo_event e ON e.ordo_order_id = o.id AND e.type IN (:types)
               LEFT JOIN `order` ord ON ord.id = o.order_id AND ord.version_id = o.order_version_id
              WHERE t.id IN (:ids) AND tc.customer_id IS NOT NULL
              ORDER BY e.created_at DESC',
            ['ids' => Uuid::fromHexToBytesList($ids), 'types' => [DunningRules::TYPE_BLOCKED, DunningRules::TYPE_UNBLOCKED]],
            ['ids' => ArrayParameterType::BINARY, 'types' => ArrayParameterType::STRING]
        );
        $last = [];
        foreach ($rows as $row) {
            $id = (string) $row['target'];
            if (!isset($last[$id])) {
                $payload = \is_string($row['payload']) ? json_decode($row['payload'], true) : null;
                $last[$id] = [
                    'type' => (string) $row['type'],
                    'payload' => \is_array($payload) ? $payload : null,
                    'createdAt' => $row['createdAt'],
                    'orderNumber' => $row['orderNumber'] !== null ? (string) $row['orderNumber'] : null,
                    'ordoOrderId' => (string) $row['ordoOrderId'],
                ];
            }
        }
        $result = [];
        foreach ($ids as $id) {
            $result[$id] = DunningRules::invoiceBlocked($last[$id] ?? null);
        }

        return $result;
    }

    private function exists(string $ordoOrderId, string $type, string $key): bool
    {
        return $this->connection->fetchOne(
            'SELECT 1 FROM ld_ordo_event WHERE ordo_order_id = :id AND type = :type AND JSON_UNQUOTE(JSON_EXTRACT(payload, \'$.key\')) = :key LIMIT 1',
            ['id' => Uuid::fromHexToBytes($ordoOrderId), 'type' => $type, 'key' => $key]
        ) !== false;
    }
}
