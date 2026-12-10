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
     * `invoiceBlocked` je Akte (5.10.2), eine Abfrage für alle IDs.
     *
     * @param list<string> $ordoOrderIds
     *
     * @return array<string, array{blocked: bool, reason: string|null, since: string|null}> Schlüssel = ID klein
     */
    public function invoiceBlocked(array $ordoOrderIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('strtolower', $ordoOrderIds), [Uuid::class, 'isValid'])));
        if ($ids === []) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(ordo_order_id)) AS ordoOrderId, type, payload, created_at AS createdAt
               FROM ld_ordo_event
              WHERE ordo_order_id IN (:ids) AND type IN (:types)
              ORDER BY created_at DESC',
            ['ids' => Uuid::fromHexToBytesList($ids), 'types' => [DunningRules::TYPE_BLOCKED, DunningRules::TYPE_UNBLOCKED]],
            ['ids' => ArrayParameterType::BINARY, 'types' => ArrayParameterType::STRING]
        );
        $last = [];
        foreach ($rows as $row) {
            $id = (string) $row['ordoOrderId'];
            if (!isset($last[$id])) {
                $payload = \is_string($row['payload']) ? json_decode($row['payload'], true) : null;
                $last[$id] = ['type' => (string) $row['type'], 'payload' => \is_array($payload) ? $payload : null, 'createdAt' => $row['createdAt']];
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
