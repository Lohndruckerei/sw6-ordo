<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Core\Ordo\Move\FreezeRules;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Lädt den Auftragsstand für das Kundenkonto (Vertrag docs/contract 0.1) mit wenigen SQL-Abfragen für mehrere
 * Bestellungen auf einmal (Liste „Meine Bestellungen“). Liest nur, was der Kunde sehen darf.
 *
 * - Positionen: nur Ordo-Positionen, Reihenfolge der Bestellung (order_line_item.position)
 * - changedAt: letzter Eintrag der State-Machine-Historie der Position, ohne Wechsel der Anlagezeitpunkt
 * - Sendungen (bis Schritt 9): order_delivery.tracking_codes, Link und Name aus der Versandart; je Position über
 *   order_delivery_position, ohne Zuordnung an allen Positionen der Bestellung
 * - Aktions-Adressen: noch keine Quelle (Proba-Kundenkonto, Zahlungslink) → url null
 * - customerStage (0.2, KONZEPT E25): letzter kundensichtbarer Stand, Texte in der Sprache des Kontexts
 */
class CustomerProgressLoader
{
    public function __construct(
        private readonly Connection $connection,
        private readonly ?PositionStageProvider $stageProvider = null,
    ) {
    }

    /**
     * Gehört die Bestellung (Live-Version) diesem Kunden?
     */
    public function belongsTo(string $orderId, string $customerId): bool
    {
        if (!Uuid::isValid($orderId) || !Uuid::isValid($customerId)) {
            return false;
        }

        return (bool) $this->connection->fetchOne(
            'SELECT 1 FROM order_customer
             WHERE order_id = :orderId AND order_version_id = :version AND customer_id = :customerId LIMIT 1',
            [
                'orderId' => Uuid::fromHexToBytes($orderId),
                'version' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION),
                'customerId' => Uuid::fromHexToBytes($customerId),
            ]
        );
    }

    /**
     * @param list<string> $orderIds
     *
     * @return array<string, array<string, mixed>> Bestell-ID => Auftragsstand; unbekannte IDs fehlen
     */
    public function load(array $orderIds, string $languageId): array
    {
        $orderIds = array_values(array_unique(array_filter($orderIds, static fn ($id): bool => \is_string($id) && Uuid::isValid($id))));
        if ($orderIds === []) {
            return [];
        }
        $ids = Uuid::fromHexToBytesList($orderIds);
        $live = Uuid::fromHexToBytes(Defaults::LIVE_VERSION);

        $orders = $this->connection->fetchAllKeyValue(
            'SELECT LOWER(HEX(id)), order_number FROM `order` WHERE id IN (:ids) AND version_id = :live',
            ['ids' => $ids, 'live' => $live],
            ['ids' => ArrayParameterType::BINARY]
        );
        if ($orders === []) {
            return [];
        }

        $tracked = array_flip($this->connection->fetchFirstColumn(
            'SELECT LOWER(HEX(order_id)) FROM ld_ordo_order WHERE order_id IN (:ids)',
            ['ids' => $ids],
            ['ids' => ArrayParameterType::BINARY]
        ));

        // ab 1.52 (5.34.14): eingefrorene Positionen zeigen den Stand vor der Verschiebung (Status, Zeitpunkt, Kundenstand)
        $rows = array_map(static function (array $row): array {
            $freeze = FreezeRules::decode($row['customerFreeze'] ?? null);
            if ($freeze === null) {
                return $row;
            }
            $view = FreezeRules::customerView([
                'state' => (string) $row['state'],
                'changedAt' => $row['changedAt'] !== null ? self::atom((string) $row['changedAt']) : null,
                'customerStageId' => $row['customerStageId'] ?: null,
                'customerStageSetAt' => $row['customerStageSetAt'] !== null ? self::atom((string) $row['customerStageSetAt']) : null,
            ], $freeze);

            return array_merge($row, $view);
        }, $this->positions($ids));
        $stages = $this->stageProvider?->stages(array_values(array_filter(array_column($rows, 'customerStageId'))), [$languageId]) ?? [];

        $positions = [];
        foreach ($rows as $row) {
            $stage = $stages[$row['customerStageId'] ?? ''] ?? null;
            $positions[$row['orderId']][] = [
                'lineItemId' => $row['lineItemId'],
                'label' => (string) $row['label'],
                'quantity' => (int) $row['quantity'],
                'state' => (string) $row['state'],
                'changedAt' => self::atom((string) ($row['changedAt'] ?? $row['createdAt'])),
                'pickup' => (bool) $row['pickup'],
                'customerStage' => $stage !== null && $row['customerStageSetAt'] !== null
                    ? [...$stage, 'since' => self::atom((string) $row['customerStageSetAt'])]
                    : null,
            ];
        }

        $tracking = $this->tracking($ids, $positions, $languageId);

        $result = [];
        foreach ($orders as $orderId => $orderNumber) {
            $result[$orderId] = CustomerProgress::build(
                $orderId,
                (string) $orderNumber,
                isset($tracked[$orderId]),
                $positions[$orderId] ?? [],
                $tracking
            );
        }

        return $result;
    }

    /**
     * @param list<string> $ids Bestell-IDs (binär)
     *
     * @return list<array<string, mixed>>
     */
    private function positions(array $ids): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(o.order_id)) AS orderId, LOWER(HEX(li.id)) AS lineItemId, li.label, li.quantity,
                    s.technical_name AS state, p.created_at AS createdAt,
                    LOWER(HEX(p.customer_stage_id)) AS customerStageId, p.customer_stage_set_at AS customerStageSetAt,
                    p.customer_freeze AS customerFreeze,
                    (SELECT MAX(h.created_at) FROM state_machine_history h
                     WHERE h.entity_name = :entity AND h.referenced_id = p.id) AS changedAt,
                    EXISTS(SELECT 1 FROM ld_ordo_event e WHERE e.position_id = p.id AND e.type = :stageChanged
                        AND JSON_UNQUOTE(JSON_EXTRACT(e.payload, \'$.technicalName\')) = :pickupStage) AS pickup
             FROM ld_ordo_position p
             JOIN ld_ordo_order o ON o.id = p.ordo_order_id
             JOIN order_line_item li ON li.id = p.order_line_item_id AND li.version_id = p.order_line_item_version_id
             JOIN state_machine_state s ON s.id = p.state_id
             WHERE o.order_id IN (:ids)
             ORDER BY o.order_id, li.position, li.created_at',
            ['ids' => $ids, 'entity' => PositionState::ENTITY, 'stageChanged' => 'stage_changed', 'pickupStage' => 'shipping_pickup_ready'],
            ['ids' => ArrayParameterType::BINARY]
        );
    }

    /**
     * @param list<string> $ids Bestell-IDs (binär)
     * @param array<string, list<array{lineItemId: string}>> $positions Bestell-ID => Positionen
     *
     * @return array<string, list<array{code: string, carrier: ?string, url: ?string}>> Bestellpositions-ID => Sendungen
     */
    private function tracking(array $ids, array $positions, string $languageId): array
    {
        $deliveries = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(d.id)) AS id, LOWER(HEX(d.order_id)) AS orderId, d.tracking_codes AS codes,
                    COALESCE(t.name, f.name) AS carrier, COALESCE(t.tracking_url, f.tracking_url) AS trackingUrl
             FROM order_delivery d
             LEFT JOIN shipping_method_translation t ON t.shipping_method_id = d.shipping_method_id AND t.language_id = :language
             LEFT JOIN shipping_method_translation f ON f.shipping_method_id = d.shipping_method_id AND f.language_id = :fallback
             WHERE d.order_id IN (:ids) AND d.version_id = :live',
            [
                'ids' => $ids,
                'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION),
                'language' => Uuid::fromHexToBytes(Uuid::isValid($languageId) ? $languageId : Defaults::LANGUAGE_SYSTEM),
                'fallback' => Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM),
            ],
            ['ids' => ArrayParameterType::BINARY]
        );

        $parcels = [];
        foreach ($deliveries as $delivery) {
            $codes = json_decode((string) $delivery['codes'], true);
            foreach (\is_array($codes) ? $codes : [] as $code) {
                if (\is_string($code) && trim($code) !== '') {
                    $parcels[$delivery['id']][] = CustomerProgress::parcel(trim($code), $delivery['carrier'], $delivery['trackingUrl']);
                }
            }
        }
        if ($parcels === []) {
            return [];
        }

        $assigned = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(order_delivery_id)) AS deliveryId, LOWER(HEX(order_line_item_id)) AS lineItemId
             FROM order_delivery_position WHERE order_delivery_id IN (:ids) AND version_id = :live',
            ['ids' => Uuid::fromHexToBytesList(array_keys($parcels)), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
            ['ids' => ArrayParameterType::BINARY]
        ) as $row) {
            $assigned[$row['deliveryId']][$row['lineItemId']] = true;
        }

        $result = [];
        foreach ($deliveries as $delivery) {
            foreach ($positions[$delivery['orderId']] ?? [] as $position) {
                $lineItemId = $position['lineItemId'];
                // Positionen der Lieferung; ohne Zuordnung der Lieferung zu Positionen an allen Positionen
                if (isset($parcels[$delivery['id']]) && (!isset($assigned[$delivery['id']]) || isset($assigned[$delivery['id']][$lineItemId]))) {
                    $result[$lineItemId] = [...($result[$lineItemId] ?? []), ...$parcels[$delivery['id']]];
                }
            }
        }

        return $result;
    }

    private static function atom(string $dateTime): string
    {
        return (new \DateTimeImmutable($dateTime, new \DateTimeZone('UTC')))->format(\DATE_ATOM);
    }
}
