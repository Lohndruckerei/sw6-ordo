<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Insight;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Service\AssignmentService;
use Lohndruckerei\Ordo\Service\ComplaintRules;
use Psr\Log\LoggerInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Nachkalkulation, erster Teil (E3, Vertrag 1.25, 5.16.6). Nur für Benutzer mit EK-Recht (prüft der Controller).
 * Plan: Mensura-Schnappschuss `ld_mensura_order_line_item.purchase_total` (lesend, nur wenn die Tabelle existiert).
 * Versand: Vecturas Lesedienst `vectura.shipping_costs` (lose, ohne Vectura-Klasse). Nachproduktion: Ordo-Reklamationen „neu produzieren“.
 */
class CostingService
{
    public const BY = ['order', 'customer', 'product', 'material'];
    private const MAX_ORDERS = 2000;

    private ?bool $mensura = null;

    public function __construct(
        private readonly Connection $connection,
        private readonly LoggerInterface $logger,
        private readonly ?object $shippingCosts = null,
    ) {
    }

    /**
     * Liste über einen Zeitraum.
     *
     * @return array<string, mixed>
     */
    public function overview(\DateTimeImmutable $from, \DateTimeImmutable $to, string $by, bool $onlyDeviation, string $lang): array
    {
        if (!\in_array($by, self::BY, true)) {
            throw new \DomainException('Unbekannte Gruppierung.');
        }
        $orders = $this->orders('o.`order_date_time` >= :from AND o.`order_date_time` < :to', [
            'from' => $from->format(Defaults::STORAGE_DATE_TIME_FORMAT), 'to' => $to->format(Defaults::STORAGE_DATE_TIME_FORMAT),
        ]);
        $results = $this->calculate($orders, $lang);

        $rows = [];
        $parts = [];
        $planGroups = null;
        $sale = 0.0;
        foreach ($results as $orderId => $result) {
            $order = $orders[$orderId];
            $sale += $result['sale'];
            if (\is_array($result['planGroups'])) {
                $planGroups ??= array_fill_keys(CostingRules::PLAN_GROUPS, 0.0);
                foreach (CostingRules::PLAN_GROUPS as $group) {
                    $planGroups[$group] = round($planGroups[$group] + (float) ($result['planGroups'][$group] ?? 0.0), 2);
                }
            }
            foreach ($result['parts'] as $part) {
                $parts[$part['key']] ??= ['key' => $part['key'], 'label' => $part['label'], 'plan' => 0.0, 'actual' => 0.0, 'actualKind' => $part['actualKind'], 'actualAmount' => 0.0];
                $parts[$part['key']]['plan'] += (float) ($part['plan'] ?? 0.0);
                $parts[$part['key']]['actual'] += (float) ($part['actual'] ?? 0.0);
                if ($part['actualKind'] === CostingRules::KIND_ACTUAL) {
                    $parts[$part['key']]['actualAmount'] += (float) ($part['actual'] ?? 0.0);
                }
            }
            $base = ['sale' => $result['sale'], 'planCost' => $result['planCost'], 'actualCost' => $result['actualCost']];
            if ($by === 'order') {
                $rows[] = ['key' => $orderId, 'label' => $order['orderNumber'] . ' · ' . $order['customer'], 'orderId' => $orderId,
                    'ordoOrderId' => $order['ordoOrderId'], 'orderNumber' => $order['orderNumber'], 'count' => 1,
                    'planMargin' => $result['planMargin'], 'actualMargin' => $result['actualMargin'], 'deviation' => $result['deviation'],
                    'actualShare' => $result['actualShare'], 'missingPlan' => $result['missingPlan'], 'parts' => $result['parts']] + $base;
                continue;
            }
            if ($by === 'customer') {
                $rows[] = ['key' => $order['customerKey'], 'label' => $order['customer']] + $base;
                continue;
            }
            // je Artikel bzw. Material: Positionen einzeln (Versand gehört keiner Position und fehlt hier)
            foreach ($result['lines'] as $line) {
                $meta = $order['lines'][$line['lineItemId']] ?? [];
                [$key, $label] = $by === 'product' ? [$meta['productKey'] ?? '-', $meta['product'] ?? '–'] : [$meta['materialKey'] ?? '-', $meta['material'] ?? '–'];
                $rows[] = ['key' => $key, 'label' => $label, 'sale' => $line['sale'], 'planCost' => $line['planCost'] ?? 0.0,
                    'actualCost' => ($line['planCost'] ?? 0.0) + $line['rework']];
            }
        }
        if ($by !== 'order') {
            $rows = CostingRules::group($rows);
        } else {
            usort($rows, static fn (array $a, array $b): int => [$b['deviation'], $a['label']] <=> [$a['deviation'], $b['label']]);
        }
        if ($onlyDeviation) {
            $rows = array_values(array_filter($rows, static fn (array $row): bool => abs((float) $row['deviation']) >= 0.01));
        }
        $partList = array_map(static fn (array $p): array => ['key' => $p['key'], 'label' => $p['label'], 'plan' => round($p['plan'], 2),
            'actual' => round($p['actual'], 2), 'actualKind' => $p['actualAmount'] > 0 ? CostingRules::KIND_ACTUAL : $p['actualKind']], array_values($parts));

        return [
            'currency' => $this->currency(),
            'available' => ['mensura' => $this->hasMensura(), 'shipping' => $this->shippingAvailable()],
            'count' => \count($results),
            'limited' => \count($orders) >= self::MAX_ORDERS,
            'totals' => CostingRules::totals($sale, array_map(static fn (array $p): array => ['plan' => $p['plan'], 'actual' => $p['actual'],
                'actualKind' => CostingRules::KIND_PLAN], $partList)) + ['actualShare' => self::share($parts)],
            'parts' => $partList,
            'planGroups' => $planGroups,
            'rows' => \array_slice($rows, 0, 500),
        ];
    }

    /** @return array<string, mixed> */
    public function forOrder(string $ordoOrderId, string $lang): array
    {
        if (!Uuid::isValid($ordoOrderId)) {
            throw new \OutOfBoundsException();
        }
        $orders = $this->orders('oo.`id` = :file', ['file' => Uuid::fromHexToBytes(strtolower($ordoOrderId))], false);
        if ($orders === []) {
            throw new \OutOfBoundsException();
        }
        $orderId = (string) array_key_first($orders);
        $result = $this->calculate($orders, $lang)[$orderId];

        return ['orderId' => $orderId, 'orderNumber' => $orders[$orderId]['orderNumber'], 'currency' => $this->currency(),
            'available' => ['mensura' => $this->hasMensura(), 'shipping' => $this->shippingAvailable()]] + $result;
    }

    /**
     * @param array<string, array<string, mixed>> $orders
     *
     * @return array<string, array<string, mixed>>
     */
    private function calculate(array $orders, string $lang): array
    {
        if ($orders === []) {
            return [];
        }
        $lineIds = [];
        foreach ($orders as $order) {
            $lineIds = [...$lineIds, ...array_keys($order['lines'])];
        }
        $plans = $this->plans($lineIds);
        $rework = $this->rework($lineIds);
        $shipping = $this->shipping(array_keys($orders));

        $result = [];
        foreach ($orders as $orderId => $order) {
            $lines = [];
            foreach ($order['lines'] as $lineId => $line) {
                $lines[] = ['lineItemId' => $lineId, 'label' => $line['label'], 'quantity' => $line['quantity'], 'saleNet' => $line['saleNet'],
                    'planCost' => $plans[$lineId]['total'] ?? null, 'planGroups' => $plans[$lineId]['groups'] ?? null, 'supplier' => $line['supplier'], 'reworkQuantity' => $rework[$lineId] ?? 0];
            }
            $result[$orderId] = CostingRules::order($lines, $order['shippingNet'], $shipping[$orderId] ?? null, $lang);
        }

        return $result;
    }

    /**
     * Bestellungen mit Akte (Live-Version, ohne stornierte), Positionen mit Ordo-Position (ohne stornierte).
     *
     * @param array<string, mixed> $params
     *
     * @return array<string, array<string, mixed>>
     */
    private function orders(string $where, array $params, bool $skipCancelled = true): array
    {
        $params['live'] = Uuid::fromHexToBytes(Defaults::LIVE_VERSION);
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(o.`id`)) AS orderId, LOWER(HEX(oo.`id`)) AS ordoOrderId, o.`order_number` AS orderNumber, o.`tax_status` AS taxStatus,
                    o.`currency_factor` AS factor, o.`shipping_costs` AS shippingCosts, LOWER(HEX(oc.`customer_id`)) AS customerId, oc.`email`,
                    oc.`company`, oc.`first_name` AS firstName, oc.`last_name` AS lastName, s.`technical_name` AS state
             FROM `ld_ordo_order` oo
             JOIN `order` o ON o.`id` = oo.`order_id` AND o.`version_id` = :live
             LEFT JOIN `order_customer` oc ON oc.`order_id` = o.`id` AND oc.`order_version_id` = o.`version_id`
             LEFT JOIN `state_machine_state` s ON s.`id` = o.`state_id`
             WHERE ' . $where . '
             ORDER BY o.`order_date_time` DESC LIMIT ' . self::MAX_ORDERS,
            $params
        );
        $orders = [];
        foreach ($rows as $row) {
            if ($skipCancelled && $row['state'] === 'cancelled') {
                continue;
            }
            $factor = (float) ($row['factor'] ?: 1.0);
            $name = ContactRules::name($row['company'], $row['firstName'], $row['lastName']);
            $orders[(string) $row['orderId']] = [
                'ordoOrderId' => (string) $row['ordoOrderId'],
                'orderNumber' => (string) $row['orderNumber'],
                'customer' => $name !== '' ? $name : (string) $row['email'],
                'customerKey' => (string) ($row['customerId'] ?: $row['email']),
                'shippingNet' => self::net($row['shippingCosts'], (string) $row['taxStatus']) / $factor,
                'factor' => $factor,
                'taxStatus' => (string) $row['taxStatus'],
                'lines' => [],
            ];
        }
        if ($orders === []) {
            return [];
        }
        $lines = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(li.`order_id`)) AS orderId, LOWER(HEX(li.`id`)) AS lineItemId, li.`label`, li.`quantity`, li.`price`,
                    LOWER(HEX(li.`product_id`)) AS productId, li.`payload`, p.`target`, LOWER(HEX(p.`supplier_id`)) AS supplierId
             FROM `ld_ordo_position` p
             JOIN `order_line_item` li ON li.`id` = p.`order_line_item_id` AND li.`version_id` = :live
             JOIN `state_machine_state` s ON s.`id` = p.`state_id`
             WHERE li.`order_id` IN (:ids) AND s.`technical_name` <> :cancelled
             ORDER BY li.`position`',
            ['ids' => Uuid::fromHexToBytesList(array_keys($orders)), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION), 'cancelled' => 'cancelled'],
            ['ids' => ArrayParameterType::BINARY]
        );
        foreach ($lines as $line) {
            $order = &$orders[(string) $line['orderId']];
            $payload = \is_string($line['payload']) ? json_decode($line['payload'], true) : null;
            $material = \is_array($payload['ldMensura']['material'] ?? null) ? $payload['ldMensura']['material'] : null;
            $order['lines'][(string) $line['lineItemId']] = [
                'label' => $line['label'] !== null ? (string) $line['label'] : null,
                'quantity' => (int) $line['quantity'],
                'saleNet' => self::net($line['price'], $order['taxStatus']) / $order['factor'],
                'supplier' => $line['target'] === AssignmentService::TARGET_SUPPLIER && $line['supplierId'] !== AssignmentService::INTERNAL_SUPPLIER_ID,
                'productKey' => (string) ($line['productId'] ?: $line['label']),
                'product' => (string) ($line['label'] ?? '–'),
                'materialKey' => (string) ($material['id'] ?? $material['key'] ?? '-'),
                'material' => (string) ($material['name'] ?? '–'),
            ];
            unset($order);
        }

        return $orders;
    }

    /** Netto aus einem CalculatedPrice-JSON (Shopware): brutto minus Steuern, sonst Gesamtpreis. */
    public static function net(mixed $json, string $taxStatus): float
    {
        $price = \is_string($json) ? json_decode($json, true) : $json;
        if (!\is_array($price)) {
            return 0.0;
        }
        $total = (float) ($price['totalPrice'] ?? 0.0);
        if ($taxStatus !== 'gross') {
            return $total;
        }
        $tax = 0.0;
        foreach ((array) ($price['calculatedTaxes'] ?? []) as $row) {
            $tax += (float) ($row['tax'] ?? 0.0);
        }

        return $total - $tax;
    }

    /**
     * @param list<string> $lineIds
     *
     * @return array<string, array{total: float, groups: ?array<string, ?float>}> Summe und Gruppen aus `breakdown.purchase` (Umgebung/Mensura 13.12.)
     */
    private function plans(array $lineIds): array
    {
        if ($lineIds === [] || !$this->hasMensura()) {
            return [];
        }
        $result = [];
        foreach (array_chunk($lineIds, 1000) as $chunk) {
            $rows = $this->connection->fetchAllAssociative(
                'SELECT LOWER(HEX(`order_line_item_id`)) AS id, `purchase_total` AS plan,
                        JSON_EXTRACT(`breakdown`, \'$.purchase.lines\') AS breakdownLines, JSON_EXTRACT(`breakdown`, \'$.purchase.quantity\') AS breakdownQuantity
                 FROM `ld_mensura_order_line_item`
                 WHERE `order_line_item_id` IN (:ids) AND `purchase_total` IS NOT NULL',
                ['ids' => Uuid::fromHexToBytesList($chunk)], ['ids' => ArrayParameterType::BINARY]
            );
            foreach ($rows as $row) {
                $lines = \is_string($row['breakdownLines']) ? json_decode($row['breakdownLines'], true) : null;
                $result[(string) $row['id']] = [
                    'total' => (float) $row['plan'],
                    'groups' => \is_array($lines) ? CostingRules::planGroups($lines, (float) $row['plan'], (int) ($row['breakdownQuantity'] ?? 1)) : null,
                ];
            }
        }

        return $result;
    }

    /**
     * Ersatzmengen aus Reklamationen „neu produzieren“ (in Ausführung oder erledigt).
     *
     * @param list<string> $lineIds
     *
     * @return array<string, int>
     */
    private function rework(array $lineIds): array
    {
        if ($lineIds === []) {
            return [];
        }
        $result = [];
        foreach (array_chunk($lineIds, 1000) as $chunk) {
            $rows = $this->connection->fetchAllKeyValue(
                'SELECT LOWER(HEX(cp.`order_line_item_id`)), SUM(cp.`quantity`) FROM `ld_ordo_complaint_position` cp
                 JOIN `ld_ordo_complaint` c ON c.`id` = cp.`complaint_id`
                 WHERE cp.`order_line_item_id` IN (:ids) AND c.`resolution` = :resolution AND c.`state` IN (:states)
                 GROUP BY cp.`order_line_item_id`',
                ['ids' => Uuid::fromHexToBytesList($chunk), 'resolution' => 'reproduction',
                    'states' => [ComplaintRules::EXECUTING, ComplaintRules::RESOLVED]],
                ['ids' => ArrayParameterType::BINARY, 'states' => ArrayParameterType::STRING]
            );
            foreach ($rows as $id => $quantity) {
                $result[(string) $id] = (int) $quantity;
            }
        }

        return $result;
    }

    /**
     * Versandkosten aus Vectura (netto): `estimate` (Rang 4) und `actual` (bester Ist-Wert) je Bestellung.
     *
     * @param list<string> $orderIds
     *
     * @return array<string, array{estimate: ?float, actual: ?float}>
     */
    private function shipping(array $orderIds): array
    {
        if (!$this->shippingAvailable() || $orderIds === []) {
            return [];
        }
        $result = [];
        try {
            foreach (array_chunk($orderIds, 500) as $chunk) {
                /** @var mixed $rows */
                $rows = $this->shippingCosts->forOrders($chunk);
                foreach (\is_array($rows) ? $rows : [] as $orderId => $row) {
                    if (\is_array($row)) {
                        $result[strtolower((string) $orderId)] = [
                            'estimate' => is_numeric($row['estimate'] ?? null) ? (float) $row['estimate'] : null,
                            'actual' => is_numeric($row['actual'] ?? null) ? (float) $row['actual'] : null,
                        ];
                    }
                }
            }
        } catch (\Throwable $e) {
            $this->logger->warning('Ordo: Versandkosten aus Vectura nicht lesbar', ['exception' => $e->getMessage()]);
        }

        return $result;
    }

    /** @param array<string, array<string, mixed>> $parts */
    private static function share(array $parts): ?float
    {
        $all = array_sum(array_column($parts, 'actual'));
        $real = array_sum(array_column($parts, 'actualAmount'));

        return $all > 0 ? round($real / $all, 4) : null;
    }

    private function shippingAvailable(): bool
    {
        return $this->shippingCosts !== null && method_exists($this->shippingCosts, 'forOrders');
    }

    private function hasMensura(): bool
    {
        return $this->mensura ??= (bool) $this->connection->fetchOne(
            'SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t',
            ['t' => 'ld_mensura_order_line_item']
        );
    }

    private function currency(): string
    {
        $iso = $this->connection->fetchOne('SELECT `iso_code` FROM `currency` WHERE `id` = :id', ['id' => Uuid::fromHexToBytes(Defaults::CURRENCY)]);

        return \is_string($iso) && $iso !== '' ? $iso : 'EUR';
    }
}
