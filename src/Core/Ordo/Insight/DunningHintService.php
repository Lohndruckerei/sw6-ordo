<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Insight;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Service\OrderFileService;
use Lohndruckerei\Ordo\Service\TaskRules;
use Lohndruckerei\Ordo\Service\TaskService;
use Psr\Log\LoggerInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Hinweis bei hoher Mahnstufe (Vertrag 1.25, 5.16.7; vorbereitet in 1.24, 5.15.11).
 * Liest Pecunias öffentlichen Dienst `pecunia.customer_dunning` lose (nur `forCustomers`, Arrays), ohne Pecunia-Klasse.
 * Nur Hinweis und Aufgabe an den Kundenservice; keine Sperre, kein Halt. Wirft nie.
 */
class DunningHintService
{
    public function __construct(
        private readonly Connection $connection,
        private readonly TaskService $tasks,
        private readonly OrderFileService $orderFileService,
        private readonly LoggerInterface $logger,
        private readonly ?object $customerDunning = null,
    ) {
    }

    public function available(): bool
    {
        return $this->customerDunning !== null && method_exists($this->customerDunning, 'forCustomers');
    }

    /**
     * Mahnstand des Kunden einer Bestellung (Antwort des Pecunia-Dienstes) oder null.
     *
     * @return array<string, mixed>|null
     */
    public function forOrder(string $orderId): ?array
    {
        if (!$this->available() || !Uuid::isValid($orderId)) {
            return null;
        }
        try {
            $customerId = $this->connection->fetchOne(
                'SELECT LOWER(HEX(`customer_id`)) FROM `order_customer` WHERE `order_id` = :id AND `order_version_id` = :live LIMIT 1',
                ['id' => Uuid::fromHexToBytes(strtolower($orderId)), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)]
            );
            if (!\is_string($customerId) || $customerId === '') {
                return null;
            }
            /** @var mixed $result */
            $result = $this->customerDunning->forCustomers([$customerId]);
            $row = \is_array($result) ? ($result[$customerId] ?? null) : null;

            return \is_array($row) ? $row : null;
        } catch (\Throwable $e) {
            $this->logger->warning('Ordo: Mahnstand aus Pecunia nicht lesbar', ['orderId' => $orderId, 'exception' => $e->getMessage()]);

            return null;
        }
    }

    /** Pecunia ab Zahlungsalltag 1.3: Mahnstand je Bestellung (`forOrders`, G-36). */
    public function invoiceAvailable(): bool
    {
        return $this->customerDunning !== null && method_exists($this->customerDunning, 'forOrders');
    }

    /**
     * G-36 (Gesamttest 21.12.): Mahnstand der Rechnung dieser Akte aus Pecunias `forOrders` (ab 1.3) – jüngste nicht
     * ersetzte Forderung, auch erledigt. Null ohne Pecunia 1.3, ohne Rechnung oder bei Fehler. Wirft nie.
     *
     * @return array<string, mixed>|null
     */
    public function invoiceForOrdoOrder(string $ordoOrderId): ?array
    {
        $ordoOrderId = strtolower($ordoOrderId);
        if (!$this->invoiceAvailable() || !Uuid::isValid($ordoOrderId)) {
            return null;
        }
        try {
            $orderId = $this->connection->fetchOne('SELECT LOWER(HEX(`order_id`)) FROM `ld_ordo_order` WHERE `id` = :id',
                ['id' => Uuid::fromHexToBytes(strtolower($ordoOrderId))]);
            if (!\is_string($orderId) || $orderId === '') {
                return null;
            }
            /** @var mixed $result */
            $result = $this->customerDunning->forOrders([$orderId]);
            $row = \is_array($result) ? ($result[$orderId] ?? null) : null;

            return \is_array($row) ? array_intersect_key($row, array_flip(self::INVOICE_FIELDS)) : null;
        } catch (\Throwable $e) {
            $this->logger->warning('Ordo: Mahnstand der Rechnung aus Pecunia nicht lesbar', ['ordoOrderId' => $ordoOrderId, 'exception' => $e->getMessage()]);

            return null;
        }
    }

    /** Felder aus `forOrders`, die die Zahlungskarte zeigt (Pecunia-Vertrag Zahlungsalltag 1.3). */
    public const INVOICE_FIELDS = ['invoiceNumber', 'state', 'closed', 'level', 'levelName', 'kind', 'openAmount', 'feeTotal', 'dueDate', 'overdue',
        'nextDueDate', 'lastNoticeAt', 'dunningBlocked', 'blockReason', 'collection', 'source', 'sourceDate'];

    /** Wie `forOrder`, über die ID der Akte. */
    public function forOrdoOrder(string $ordoOrderId): ?array
    {
        if (!$this->available() || !Uuid::isValid($ordoOrderId)) {
            return null;
        }
        $orderId = $this->connection->fetchOne('SELECT LOWER(HEX(`order_id`)) FROM `ld_ordo_order` WHERE `id` = :id',
            ['id' => Uuid::fromHexToBytes(strtolower($ordoOrderId))]);

        return \is_string($orderId) && $orderId !== '' ? $this->forOrder($orderId) : null;
    }

    /** Hinweis nötig? `high` oder Rechnungskauf gesperrt (5.16.7). */
    public static function needsHint(?array $dunning): bool
    {
        return \is_array($dunning) && (($dunning['high'] ?? false) === true || ($dunning['invoiceBlocked'] ?? false) === true);
    }

    /** Nach einer neuen Bestellung: einmal je Bestellung die Aufgabe `customer_dunning_hint` anlegen. Wirft nie. */
    public function afterOrderPlaced(string $orderId): void
    {
        try {
            $dunning = $this->forOrder($orderId);
            if (!self::needsHint($dunning)) {
                return;
            }
            $ordoOrderId = $this->connection->fetchOne(
                'SELECT LOWER(HEX(`id`)) FROM `ld_ordo_order` WHERE `order_id` = :id',
                ['id' => Uuid::fromHexToBytes(strtolower($orderId))]
            );
            if (!\is_string($ordoOrderId) || $ordoOrderId === '') {
                return;
            }
            $message = self::message($dunning);
            $data = ['dunning' => array_intersect_key($dunning, array_flip(['level', 'levelName', 'kind', 'high', 'openCount', 'overdueCount',
                'openAmount', 'oldestDueDate', 'collection', 'invoiceBlocked', 'source']))];
            $taskId = $this->tasks->raise(TaskRules::CUSTOMER_DUNNING_HINT, $ordoOrderId, null, 'pecunia', $orderId, $data, null, $message);
            if ($taskId !== null) {
                $this->orderFileService->log($ordoOrderId, 'customer_dunning_hint', $message, $data + ['taskId' => $taskId], Context::createDefaultContext());
            }
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Mahnhinweis konnte nicht angelegt werden', ['orderId' => $orderId, 'exception' => $e->getMessage()]);
        }
    }

    /** Text der Aufgabe und des Protokolls, z. B. „Mahnstand des Kunden: 2. Mahnung, 3 offene Posten (2 überfällig), 412,50 € offen“. */
    public static function message(array $dunning): string
    {
        $parts = [];
        if (\is_string($dunning['levelName'] ?? null) && $dunning['levelName'] !== '') {
            $parts[] = $dunning['levelName'];
        }
        $open = (int) ($dunning['openCount'] ?? 0);
        if ($open > 0) {
            $overdue = (int) ($dunning['overdueCount'] ?? 0);
            $parts[] = $open . ' offene Posten' . ($overdue > 0 ? ' (' . $overdue . ' überfällig)' : '');
        }
        if (is_numeric($dunning['openAmount'] ?? null)) {
            $parts[] = number_format((float) $dunning['openAmount'], 2, ',', '.') . ' € offen';
        }
        if (($dunning['collection'] ?? false) === true) {
            $parts[] = 'an Inkasso übergeben';
        }
        if (($dunning['invoiceBlocked'] ?? false) === true) {
            $parts[] = 'Rechnungskauf gesperrt';
        }

        return 'Mahnstand des Kunden: ' . ($parts === [] ? 'hohe Mahnstufe' : implode(', ', $parts)) . ' – nur Hinweis, keine Sperre.';
    }
}
