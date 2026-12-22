<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Insight;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Service\ArtworkGate;
use Lohndruckerei\Ordo\Service\PositionState;
use Psr\Log\LoggerInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * E-4a Sicherheitsnetz „Widersprüche“ (Vertrag 1.50, admin-api.md 5.33): nächtliche Prüfung (Aufgabe `ld_ordo.contradictions`),
 * Ergebnis gespeichert in `LdOrdo.contradictions`, Liste beim Chef neben „Hängt seit mehr als 2 Tagen“. Liest die Partner nur über
 * ihre Lesedienste (Opus `JobStatusProvider::forLineItems`, Vectura `ShipmentStatusProvider::forOrder`, Pecunia
 * `pecunia.payment_status->forOrders`, Proba `ArtworkStatusProvider::forOrder`). Fehlt ein Dienst, entfällt seine Prüfung. Wirft nie.
 */
class ContradictionService
{
    public const CONFIG_KEY = 'LdOrdo.contradictions';
    /** Versendete Positionen nur der letzten Tage prüfen (ältere sind abgeschlossen). */
    public const SHIPPED_DAYS = 30;
    public const MAX_POSITIONS = 3000;

    public function __construct(
        private readonly Connection $connection,
        private readonly SystemConfigService $config,
        private readonly LoggerInterface $logger,
        private readonly ?object $jobStatus = null,
        private readonly ?object $shipmentStatus = null,
        private readonly ?object $paymentStatus = null,
        private readonly ?object $artworkStatus = null,
    ) {
    }

    /** @return array{checkedAt: ?string, count: int, items: list<array<string, mixed>>, checks: list<string>} zuletzt gespeichertes Ergebnis */
    public function last(): array
    {
        $stored = $this->config->get(self::CONFIG_KEY);

        return \is_array($stored) && isset($stored['items'])
            ? $stored + ['checks' => []]
            : ['checkedAt' => null, 'count' => 0, 'items' => [], 'checks' => []];
    }

    /** Jetzt prüfen und speichern (Aufgabe bzw. Knopf „Jetzt prüfen“). @return array<string, mixed> */
    public function run(?\DateTimeImmutable $now = null): array
    {
        $now ??= new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $context = Context::createDefaultContext();
        $items = [];
        $checks = [];
        try {
            $positions = $this->positions($now);
            $byOrder = [];
            foreach ($positions as $position) {
                $byOrder[$position['orderId']][] = $position;
            }

            if ($this->jobStatus !== null && method_exists($this->jobStatus, 'forLineItems')) {
                $checks[] = ContradictionRules::PRODUCTION_WITHOUT_JOB;
                $ids = array_column(array_filter($positions, static fn (array $p): bool => ContradictionRules::productionWithoutJob($p['state'], $p['target'], false)), 'lineItemId');
                $jobs = $ids === [] ? [] : $this->safe(fn () => (array) $this->jobStatus->forLineItems(array_values($ids), $context), []);
                $jobs = array_change_key_case($jobs, \CASE_LOWER);
                foreach ($positions as $p) {
                    if (ContradictionRules::productionWithoutJob($p['state'], $p['target'], isset($jobs[$p['lineItemId']]))) {
                        $items[] = self::item(ContradictionRules::PRODUCTION_WITHOUT_JOB, $p, 'Opus kennt zu dieser Position keinen Arbeitsgang.');
                    }
                }
            }

            if ($this->shipmentStatus !== null && method_exists($this->shipmentStatus, 'forOrder')) {
                $checks[] = ContradictionRules::SHIPPED_WITHOUT_SHIPMENT;
                foreach ($byOrder as $orderId => $list) {
                    $shipped = array_filter($list, static fn (array $p): bool => \in_array($p['state'], ContradictionRules::SHIPPED_STATES, true) && !$p['pickup']);
                    if ($shipped === []) {
                        continue;
                    }
                    $inShipment = ContradictionRules::shippedLineItems($this->safe(fn () => (array) $this->shipmentStatus->forOrder($orderId, $context), []));
                    foreach ($shipped as $p) {
                        if (ContradictionRules::shippedWithoutShipment($p['state'], $p['pickup'], isset($inShipment[$p['lineItemId']]))) {
                            $items[] = self::item(ContradictionRules::SHIPPED_WITHOUT_SHIPMENT, $p, 'Vectura kennt keine Sendung mit dieser Position.');
                        }
                    }
                }
            }

            if ($this->paymentStatus !== null && method_exists($this->paymentStatus, 'forOrders')) {
                $checks[] = ContradictionRules::PAID_WITH_OPEN_CLAIM;
                $orderIds = array_keys(array_filter($byOrder, static fn (array $list): bool => \in_array($list[0]['transactionState'], ArtworkGate::PAYMENT_DONE, true)));
                $rows = [];
                foreach (array_chunk($orderIds, 200) as $chunk) {
                    $rows += array_change_key_case($this->safe(fn () => (array) $this->paymentStatus->forOrders($chunk), []), \CASE_LOWER);
                }
                foreach ($orderIds as $orderId) {
                    $first = $byOrder[$orderId][0];
                    if (ContradictionRules::paidWithOpenClaim($first['transactionState'], \is_array($rows[$orderId] ?? null) ? $rows[$orderId] : null)) {
                        $items[] = self::item(ContradictionRules::PAID_WITH_OPEN_CLAIM, ['positionId' => null, 'positionNumber' => null, 'label' => null, 'state' => null] + $first,
                            'Shopware meldet „bezahlt“, Pecunia die Forderung als offen.');
                    }
                }
            }

            if ($this->artworkStatus !== null && method_exists($this->artworkStatus, 'forOrder')) {
                $checks[] = ContradictionRules::PROBA_RELEASED_NOT_IN_ORDO;
                foreach ($byOrder as $orderId => $list) {
                    $waiting = array_filter($list, static fn (array $p): bool => \in_array($p['state'], ContradictionRules::ARTWORK_STATES, true));
                    if ($waiting === []) {
                        continue;
                    }
                    $artwork = array_change_key_case($this->safe(fn () => (array) $this->artworkStatus->forOrder($orderId, $context), []), \CASE_LOWER);
                    foreach ($waiting as $p) {
                        $status = $artwork[$p['lineItemId']]['status'] ?? null;
                        if (ContradictionRules::probaReleasedNotInOrdo($p['state'], \is_string($status) ? $status : null)) {
                            $items[] = self::item(ContradictionRules::PROBA_RELEASED_NOT_IN_ORDO, $p, \sprintf('Proba: „%s“, Ordo: „%s“.', $status, $p['state']));
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Prüfung „Widersprüche“ abgebrochen', ['exception' => $e->getMessage()]);
        }

        $result = ['checkedAt' => $now->format(\DATE_ATOM), 'count' => \count($items), 'items' => \array_slice($items, 0, ContradictionRules::LIMIT), 'checks' => $checks];
        try {
            $this->config->set(self::CONFIG_KEY, $result);
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Ergebnis „Widersprüche“ nicht gespeichert', ['exception' => $e->getMessage()]);
        }

        return $result;
    }

    /** @return list<array<string, mixed>> */
    protected function positions(\DateTimeImmutable $now): array
    {
        $since = $now->modify('-' . self::SHIPPED_DAYS . ' days')->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        $rows = $this->connection->fetchAllAssociative(
            "SELECT LOWER(HEX(p.`id`)) AS positionId, LOWER(HEX(p.`ordo_order_id`)) AS ordoOrderId, LOWER(HEX(oli.`order_id`)) AS orderId,
                    LOWER(HEX(p.`order_line_item_id`)) AS lineItemId, s.`technical_name` AS state, p.`target`, oli.`label`, oli.`position` AS pos,
                    o.`order_number` AS orderNumber, COALESCE(st.`technical_name` IN (:pickup), 0) AS pickup,
                    (SELECT ts.`technical_name` FROM `order_transaction` t INNER JOIN `state_machine_state` ts ON ts.`id` = t.`state_id`
                       WHERE t.`order_id` = o.`id` AND t.`version_id` = :live ORDER BY t.`created_at` DESC LIMIT 1) AS transactionState
             FROM `ld_ordo_position` p
             INNER JOIN `state_machine_state` s ON s.`id` = p.`state_id`
             INNER JOIN `order_line_item` oli ON oli.`id` = p.`order_line_item_id` AND oli.`version_id` = p.`order_line_item_version_id`
             INNER JOIN `order` o ON o.`id` = oli.`order_id` AND o.`version_id` = :live
             LEFT JOIN `ld_ordo_stage` st ON st.`id` = p.`stage_id`
             WHERE p.`order_line_item_version_id` = :live
               AND (s.`technical_name` NOT IN (:closed) OR (s.`technical_name` IN (:shipped) AND COALESCE(p.`updated_at`, p.`created_at`) >= :since))
             ORDER BY o.`order_number`, oli.`position` LIMIT " . self::MAX_POSITIONS,
            [
                'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION),
                'closed' => [...ContradictionRules::SHIPPED_STATES, PositionState::CANCELLED],
                'shipped' => ContradictionRules::SHIPPED_STATES,
                'since' => $since,
                'pickup' => ContradictionRules::PICKUP_STAGES,
            ],
            ['closed' => ArrayParameterType::STRING, 'shipped' => ArrayParameterType::STRING, 'pickup' => ArrayParameterType::STRING],
        );

        return array_map(static fn (array $r): array => [
            'positionId' => (string) $r['positionId'],
            'ordoOrderId' => (string) $r['ordoOrderId'],
            'orderId' => (string) $r['orderId'],
            'lineItemId' => (string) $r['lineItemId'],
            'state' => (string) $r['state'],
            'target' => $r['target'] !== null ? (string) $r['target'] : null,
            'label' => (string) ($r['label'] ?? ''),
            'positionNumber' => $r['orderNumber'] !== null ? $r['orderNumber'] . ' - ' . (int) $r['pos'] : null,
            'orderNumber' => $r['orderNumber'] !== null ? (string) $r['orderNumber'] : null,
            'pickup' => (bool) $r['pickup'],
            'transactionState' => $r['transactionState'] !== null ? (string) $r['transactionState'] : null,
        ], $rows);
    }

    /**
     * @param array<string, mixed> $p
     *
     * @return array<string, mixed>
     */
    private static function item(string $kind, array $p, string $detail): array
    {
        return [
            'kind' => $kind,
            'partner' => ContradictionRules::KINDS[$kind][2],
            'orderId' => $p['orderId'],
            'ordoOrderId' => $p['ordoOrderId'],
            'orderNumber' => $p['orderNumber'],
            'positionId' => $p['positionId'],
            'positionNumber' => $p['positionNumber'],
            'label' => $p['label'],
            'state' => $p['state'],
            'detail' => $detail,
        ];
    }

    /**
     * @template T
     *
     * @param callable(): T $call
     * @param T $fallback
     *
     * @return T
     */
    private function safe(callable $call, mixed $fallback): mixed
    {
        try {
            return $call();
        } catch (\Throwable $e) {
            $this->logger->warning('Ordo: Lesedienst eines Partners bei „Widersprüche“ nicht lesbar', ['exception' => $e->getMessage()]);

            return $fallback;
        }
    }
}
