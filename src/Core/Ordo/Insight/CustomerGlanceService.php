<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Insight;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Service\ComplaintRules;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * „Kunde auf einen Blick“ in der Akte (W4, Vertrag 1.41, admin-api.md 5.24.3): letzte Bestellungen des Kunden, Zahl der
 * Reklamationen und – nur mit Recht – offene Rechnungen und Mahnsperre aus Pecunias `pecunia.customer_dunning`
 * (über `DunningHintService`, lose). Kunde = `order_customer.customer_id`, bei Gästen ohne Konto die Mailadresse.
 */
class CustomerGlanceService
{
    public const LAST_ORDERS = 5;

    /** Felder aus Pecunias Antwort, die die Akte zeigt (keine Beträge einzelner Rechnungen). */
    private const DUNNING_FIELDS = ['openCount', 'openAmount', 'overdueCount', 'oldestDueDate', 'level', 'levelName', 'kind', 'high',
        'invoiceBlocked', 'collection', 'source', 'sourceDate'];

    public function __construct(
        private readonly Connection $connection,
        private readonly DunningHintService $dunning,
    ) {
    }

    /** @return array<string, mixed>|null null = Akte unbekannt */
    public function forOrder(string $ordoOrderId, bool $withDunning): ?array
    {
        if (!Uuid::isValid($ordoOrderId)) {
            return null;
        }
        $live = Uuid::fromHexToBytes(Defaults::LIVE_VERSION);
        $customer = $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(o.`id`)) AS `orderId`, LOWER(HEX(oc.`customer_id`)) AS `customerId`, oc.`customer_number` AS `customerNumber`,
                    oc.`company`, oc.`first_name` AS `firstName`, oc.`last_name` AS `lastName`, oc.`email`
             FROM `ld_ordo_order` oo
             INNER JOIN `order` o ON o.`id` = oo.`order_id` AND o.`version_id` = :live
             LEFT JOIN `order_customer` oc ON oc.`order_id` = o.`id` AND oc.`order_version_id` = :live
             WHERE oo.`id` = :id',
            ['id' => Uuid::fromHexToBytes(strtolower($ordoOrderId)), 'live' => $live]
        );
        if ($customer === false) {
            return null;
        }
        $byCustomer = \is_string($customer['customerId'] ?? null) && $customer['customerId'] !== '';
        $byEmail = !$byCustomer && trim((string) ($customer['email'] ?? '')) !== '';
        $where = $byCustomer ? 'oc.`customer_id` = :who' : 'oc.`email` = :who';
        $who = $byCustomer ? Uuid::fromHexToBytes((string) $customer['customerId']) : (string) ($customer['email'] ?? '');

        $orders = [];
        $orderCount = 0;
        $complaints = ['total' => 0, 'open' => 0];
        if ($byCustomer || $byEmail) {
            $params = ['who' => $who, 'live' => $live, 'current' => Uuid::fromHexToBytes((string) $customer['orderId'])];
            $from = ' FROM `order` o
                      INNER JOIN `order_customer` oc ON oc.`order_id` = o.`id` AND oc.`order_version_id` = o.`version_id`
                      WHERE o.`version_id` = :live AND ' . $where;
            $orderCount = (int) $this->connection->fetchOne('SELECT COUNT(*)' . $from, $params);
            $orders = array_map(static fn (array $row): array => [
                'orderId' => $row['orderId'],
                'ordoOrderId' => $row['ordoOrderId'] ?: null,
                'orderNumber' => $row['orderNumber'],
                'orderDate' => $row['orderDate'],
                'amountTotal' => $row['amountTotal'] !== null ? round((float) $row['amountTotal'], 2) : null,
                'currency' => $row['currency'] ?: null,
                'state' => $row['state'] ?: null,
                'current' => (bool) $row['current'],
            ], $this->connection->fetchAllAssociative(
                'SELECT LOWER(HEX(o.`id`)) AS `orderId`, LOWER(HEX(oo.`id`)) AS `ordoOrderId`, o.`order_number` AS `orderNumber`,
                        o.`order_date_time` AS `orderDate`, o.`amount_total` AS `amountTotal`, c.`iso_code` AS `currency`,
                        s.`technical_name` AS `state`, o.`id` = :current AS `current`'
                . str_replace('WHERE', 'LEFT JOIN `ld_ordo_order` oo ON oo.`order_id` = o.`id`
                      LEFT JOIN `currency` c ON c.`id` = o.`currency_id`
                      LEFT JOIN `state_machine_state` s ON s.`id` = o.`state_id`
                      WHERE', $from)
                . ' ORDER BY o.`order_date_time` DESC LIMIT ' . (self::LAST_ORDERS + 1),
                $params
            ));
            $orders = \array_slice(array_values(array_filter($orders, static fn (array $order): bool => !$order['current'])), 0, self::LAST_ORDERS);
            $row = $this->connection->fetchAssociative(
                'SELECT COUNT(*) AS `total`, COALESCE(SUM(cp.`state` NOT IN (:closed)), 0) AS `open`
                 FROM `ld_ordo_complaint` cp
                 INNER JOIN `order_customer` oc ON oc.`order_id` = cp.`order_id` AND oc.`order_version_id` = :live
                 WHERE ' . $where,
                ['who' => $who, 'live' => $live, 'closed' => [ComplaintRules::RESOLVED, 'rejected']],
                ['closed' => ArrayParameterType::STRING]
            );
            $complaints = ['total' => (int) ($row['total'] ?? 0), 'open' => (int) ($row['open'] ?? 0)];
        }

        $dunning = null;
        $dunningAvailable = $this->dunning->available();
        if ($withDunning && $dunningAvailable && $byCustomer) {
            $raw = $this->dunning->forOrder((string) $customer['orderId']);
            $dunning = \is_array($raw) ? array_intersect_key($raw, array_flip(self::DUNNING_FIELDS)) : [];
        }

        return [
            'customerId' => $byCustomer ? $customer['customerId'] : null,
            'customerNumber' => $customer['customerNumber'] ?: null,
            'name' => trim(((string) ($customer['firstName'] ?? '')) . ' ' . ((string) ($customer['lastName'] ?? ''))) ?: null,
            'company' => $customer['company'] ?: null,
            'email' => $customer['email'] ?: null,
            'orderCount' => $orderCount,
            'orders' => $orders,
            'complaints' => $complaints,
            // null = nicht gezeigt (kein Recht, kein Pecunia, Gast); [] = Pecunia kennt keine offenen Rechnungen
            'dunning' => $dunning,
            'dunningAvailable' => $dunningAvailable,
        ];
    }
}
