<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Insight;

use Lohndruckerei\Ordo\Service\ArtworkGate;
use Lohndruckerei\Ordo\Service\AssignmentService;
use Lohndruckerei\Ordo\Service\PositionState;

/**
 * E-4a Sicherheitsnetz „Widersprüche“ (Vertrag 1.50, admin-api.md 5.33): reine Regeln, ob Ordo und ein Partner-Plugin
 * Verschiedenes über dieselbe Position bzw. Bestellung sagen. Jede Regel prüft nur, was der Partner geliefert hat; fehlt ein
 * Partner (Dienst null), prüft der Dienst diese Regel nicht.
 */
final class ContradictionRules
{
    /** In Produktion (INTERN), aber Opus kennt keinen Arbeitsgang. */
    public const PRODUCTION_WITHOUT_JOB = 'production_without_job';
    /** Versendet bzw. zugestellt, aber Vectura kennt keine (nicht stornierte) Sendung mit der Position; Abholung zählt nicht. */
    public const SHIPPED_WITHOUT_SHIPMENT = 'shipped_without_shipment';
    /** Shopware-Zahlung bezahlt, aber Pecunia meldet die Forderung offen. */
    public const PAID_WITH_OPEN_CLAIM = 'paid_with_open_claim';
    /** In Proba freigegeben, aber in Ordo noch in der Datenprüfung. */
    public const PROBA_RELEASED_NOT_IN_ORDO = 'proba_released_not_in_ordo';

    public const KINDS = [
        self::PRODUCTION_WITHOUT_JOB => ['In Produktion ohne Arbeitsgang', 'In production without a job', 'Opus'],
        self::SHIPPED_WITHOUT_SHIPMENT => ['Versendet ohne Sendung', 'Shipped without a shipment', 'Vectura'],
        self::PAID_WITH_OPEN_CLAIM => ['Bezahlt, aber Forderung offen', 'Paid, but claim still open', 'Pecunia'],
        self::PROBA_RELEASED_NOT_IN_ORDO => ['In Proba freigegeben, in Ordo nicht', 'Released in Proba, not in Ordo', 'Proba'],
    ];

    /** Ordo-Zustände der Datenprüfung (vor Freigabe der Druckdaten). */
    public const ARTWORK_STATES = [PositionState::AWAITING_ARTWORK, PositionState::ARTWORK_CHECK, PositionState::ARTWORK_REJECTED, PositionState::AWAITING_APPROVAL];

    public const SHIPPED_STATES = [PositionState::SHIPPED, PositionState::DELIVERED];

    /** Stände der Abholung (Ordos eigener Stand der Position): dort gibt es keine Sendung bei Vectura. */
    public const PICKUP_STAGES = ['shipping_pickup_ready', 'shipping_collect_waiting'];

    /** Höchstens so viele Einträge werden gespeichert und angezeigt. */
    public const LIMIT = 200;

    private function __construct()
    {
    }

    /** @return array<string, array{de-DE: string, en-GB: string, partner: string}> */
    public static function labels(): array
    {
        $result = [];
        foreach (self::KINDS as $kind => [$de, $en, $partner]) {
            $result[$kind] = ['de-DE' => $de, 'en-GB' => $en, 'partner' => $partner];
        }

        return $result;
    }

    public static function productionWithoutJob(string $state, ?string $target, bool $hasJob): bool
    {
        return $state === PositionState::IN_PRODUCTION && $target === AssignmentService::TARGET_INTERNAL && !$hasJob;
    }

    public static function shippedWithoutShipment(string $state, bool $pickup, bool $inShipment): bool
    {
        return \in_array($state, self::SHIPPED_STATES, true) && !$pickup && !$inShipment;
    }

    /** @param array<string, mixed>|null $pecunia Zeile aus `pecunia.payment_status->forOrders` */
    public static function paidWithOpenClaim(?string $transactionState, ?array $pecunia): bool
    {
        return \in_array($transactionState, ArtworkGate::PAYMENT_DONE, true) && \is_array($pecunia)
            && \array_key_exists('settled', $pecunia) && $pecunia['settled'] === false;
    }

    public static function probaReleasedNotInOrdo(string $state, ?string $artworkStatus): bool
    {
        return \in_array($state, self::ARTWORK_STATES, true) && \in_array($artworkStatus, ['approved', 'released'], true);
    }

    /**
     * Zeile der Chef-Kachel (wie StaleRules::row): Auftrag/Position, Art, Ziel = Akte mit markierter Position.
     *
     * @param array<string, mixed> $item
     *
     * @return array<string, mixed>
     */
    public static function row(array $item, \Closure $t): array
    {
        $kind = self::KINDS[(string) ($item['kind'] ?? '')] ?? ['–', '–', ''];
        $orderId = \is_string($item['orderId'] ?? null) && $item['orderId'] !== '' ? $item['orderId'] : null;

        return [
            'label' => (string) ($item['positionNumber'] ?? $item['orderNumber'] ?? '–'),
            'value' => $t($kind[0], $kind[1]),
            'hint' => $kind[2],
            'to' => $orderId === null ? null : ['name' => 'sw.order.detail', 'params' => ['id' => $orderId]]
                + (\is_string($item['positionId'] ?? null) ? ['query' => ['ordoPosition' => $item['positionId']]] : []),
        ];
    }

    /**
     * Sendungen aus Vecturas `ShipmentStatusProvider::forOrder` → Positionen in nicht stornierten Sendungen.
     *
     * @param list<array<string, mixed>> $shipments
     *
     * @return array<string, true>
     */
    public static function shippedLineItems(array $shipments): array
    {
        $result = [];
        foreach ($shipments as $shipment) {
            if (($shipment['status'] ?? null) === 'cancelled') {
                continue;
            }
            foreach ((array) ($shipment['lineItems'] ?? []) as $item) {
                $id = \is_array($item) ? ($item['orderLineItemId'] ?? $item['lineItemId'] ?? null) : $item;
                if (\is_string($id) && $id !== '') {
                    $result[strtolower($id)] = true;
                }
            }
        }

        return $result;
    }
}
