<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

/**
 * Ereignisse, auf die der Statuskatalog hört (Vertrag admin-api.md 5.2), und das tolerante Auslesen ihres Inhalts.
 * Ordo kennt keine Klassen der anderen Plugins: Es liest nur, was das Ereignis über `getPayload()`, `getArtwork()`,
 * `getValues()` bzw. `getOrderId()` herausgibt. Fehlt etwas, ist das Ergebnis leer – nie ein Fehler.
 */
final class StageEvents
{
    /** Ordos eigener technischer Statuswechsel (PositionStateChangedEvent), `matchKey` = neuer Status. */
    public const ORDO_STATE_CHANGED = 'ordo.position.state_changed';
    /** Ordo intern: alle Positionen des Auftrags fertig (PositionState::FINISHED); kein eigenes Ereignis, StageService::completeOrder. */
    public const ORDO_ORDER_COMPLETED = 'ordo.order.completed';

    /** Vectura: PHP-Ereignis mit `getKey()` und `getPayload()` (sendungen.md, schema 1). */
    public const VECTURA_EVENT_CLASS = 'Lohndruckerei\Vectura\Event\ShipmentStatusEvent';

    /** Stand dazu je Position aus InternalShipmentService (Teilversand, KONZEPT E34), nicht aus StageSubscriber. */
    public const VECTURA_SHIPPED = 'ld_vectura.shipment.shipped';

    public const SHOPWARE_ORDER_PLACED = 'checkout.order.placed';

    /**
     * Opus 0.8 Umleiten (contract/umleiten): nur Protokoll `opus_rerouted` je Position, **kein Stand** (der kommt aus
     * `opus.step.started` am Ziel bzw. bei `toDataCheck` von Proba); der technische Positionsstatus bleibt (KONZEPT E28).
     */
    public const OPUS_REROUTED = 'opus.step.rerouted';

    /**
     * U-2 (Vertrag 1.49, 5.32): Vecturas Flow-Ereignis „Abholbereit“ (`getOrderId()`, `getValues()['positions']` mit
     * `orderLineItemId`, `complaintId` bei Ersatz). Ersetzt Opus' `opus.shipment.pickup_ready`; `opus.step.collect_waiting` entfällt.
     */
    public const VECTURA_PICKUP_READY = 'ld_vectura.pickup.ready';
    public const REROUTED_TYPE = 'opus_rerouted';

    /** Shopware-Ereignisse mit Bestellung (`OrderAware`), wirken auf alle Positionen der Bestellung. */
    public const SHOPWARE = [
        self::SHOPWARE_ORDER_PLACED,
        'state_enter.order_transaction.state.paid',
        'state_enter.order_transaction.state.authorized',
        'state_enter.order_transaction.state.paid_partially',
        'state_enter.order_transaction.state.refunded',
        'state_enter.order_transaction.state.cancelled',
        'state_enter.order_transaction.state.failed',
        'state_enter.order_delivery.state.shipped',
        'state_enter.order_delivery.state.shipped_partially',
        'state_enter.order_delivery.state.returned',
        'state_enter.order_delivery.state.cancelled',
    ];

    public const PROBA = ['proba.artwork.status_changed'];

    public const OPUS = [
        'opus.job.created', 'opus.job.started', 'opus.job.finished', 'opus.job.cancelled',
        'opus.step.ready', 'opus.step.started', 'opus.step.finished', 'opus.step.skipped',
        'opus.step.blocked', 'opus.step.unblocked', 'opus.step.problem_reported', self::OPUS_REROUTED,
    ];

    public const VECTURA = [
        'ld_vectura.shipment.packed', 'ld_vectura.shipment.shipped', 'ld_vectura.shipment.in_transit',
        'ld_vectura.shipment.delivered', 'ld_vectura.shipment.exception', 'ld_vectura.shipment.cancelled',
        self::VECTURA_PICKUP_READY,
    ];

    /** Partnerportal: Nutzlast über `getPayload()` {eventId, name, orderId, lineItemIds (leer = ganze Bestellung), actorType, actor, occurredAt, data}. */
    public const PARTNERPORTAL = ['ld_partnerportal.reorder.placed'];

    /** Partnerportal-Ereignisse, die nur ins Protokoll gehen (kein Stand): Name => Protokolltyp. */
    public const PROTOCOL_ONLY = [
        'ld_partnerportal.commission.changed' => 'partnerportal_commission_changed',
        'ld_partnerportal.order.reference_changed' => 'partnerportal_reference_changed',
    ];

    /** Alle Namen, die ein Auslöser im Katalog tragen kann und auf die Ordo hört. */
    public const NAMES = [...self::SHOPWARE, ...self::PROBA, ...self::OPUS, ...self::VECTURA, ...self::PARTNERPORTAL, self::ORDO_STATE_CHANGED, self::ORDO_ORDER_COMPLETED];

    private const HEX = '/^[0-9a-f]{32}$/';

    private function __construct()
    {
    }

    /**
     * Wirkt ein Auslöser im Katalog auf dieses Ereignis? `opus.step.rerouted` hört Ordo zwar (NAMES), setzt aber nie einen
     * Stand – deshalb nicht „bekannt“ für die Pflegeseite.
     */
    public static function isKnown(string $eventName): bool
    {
        return $eventName !== self::OPUS_REROUTED && \in_array($eventName, self::NAMES, true);
    }

    /**
     * Ereignis lesen.
     *
     * @return array{eventName: string, matchKey: ?string, lineItemIds: list<string>, positionIds: list<string>, orderIds: list<string>,
     *               meta: array{eventId: ?string, occurredAt: ?string, reason: ?string, actor: ?array<string, mixed>, trackingCodes: list<string>}}|null
     *         null, wenn das Ereignis nicht zum Statuskatalog gehört oder keine Position benennt
     */
    public static function read(string $eventName, object $event): ?array
    {
        if ($eventName === self::VECTURA_EVENT_CLASS) {
            $key = self::call($event, 'getKey');
            if (!\is_string($key)) {
                return null;
            }
            $eventName = $key;
        }
        if (!self::isKnown($eventName)) {
            // auch `opus.step.rerouted`: Umleiten setzt keinen Stand (readRerouted)
            return null;
        }

        if ($eventName === self::ORDO_STATE_CHANGED) {
            $positionId = self::id($event->positionId ?? null);

            return $positionId === null ? null : self::result($eventName, StageRules::key($event->to ?? null), [], [$positionId], [], []);
        }

        // Vecturas Flow-Ereignis trägt die Positionen nur in getValues() (getPayload() ist die Mail-Nutzlast)
        $data = $eventName === self::VECTURA_PICKUP_READY ? (\is_array($values = self::call($event, 'getValues')) ? $values : []) : self::data($event);
        if (ComplaintExecutionRules::complaintIdOf($data) !== null) {
            // Ersatz-Job (Opus REKLA_) bzw. Ersatzsendung (Vectura) gehört zur Reklamation, nie zum Stand der Position
            // (Vertrag 1.10, 5.7.8: keine Mehrmenge, kein Stand); ComplaintSubscriber ordnet sie zu
            return null;
        }
        if (str_starts_with($eventName, 'ld_vectura.shipment.') && SupplierReplyRules::isOwnHandover($data['externalId'] ?? null)) {
            // eigene Übergabe einer Lieferanten-Versandmeldung (`externalId` `ordo:…`): Ordo hat Status und Stand schon gesetzt
            // (Teilmengen bewusst nicht), kein zweiter Stand (Vertrag sendungen.md, admin-api.md 5.2)
            return null;
        }
        $lineItemIds = self::lineItemIds($data);
        if ($eventName === self::VECTURA_PICKUP_READY) {
            // Vectura nennt die abholbereiten Positionen in `positions` [{orderLineItemId, …}]; ohne Angabe die ganze Bestellung
            $lineItemIds = array_values(array_unique([...$lineItemIds, ...self::lineItemIds(['lineItems' => \is_array($data['positions'] ?? null) ? $data['positions'] : []])]));
        }
        $orderIds = [];
        if (\in_array($eventName, self::SHOPWARE, true) || $lineItemIds === []) {
            $orderId = self::id(self::call($event, 'getOrderId') ?? ($data['orderId'] ?? null));
            $orderIds = $orderId !== null ? [$orderId] : [];
            if (\in_array($eventName, self::SHOPWARE, true)) {
                $lineItemIds = [];
            }
        }
        if ($lineItemIds === [] && $orderIds === []) {
            return null;
        }

        return self::result($eventName, self::matchKey($eventName, $data), $lineItemIds, [], $orderIds, $data);
    }

    /**
     * Partnerportal-Ereignis, das nur ins Protokoll geht.
     *
     * @return array{type: string, orderId: string, payload: array<string, mixed>}|null
     */
    public static function readProtocol(string $eventName, object $event): ?array
    {
        $type = self::PROTOCOL_ONLY[$eventName] ?? null;
        if ($type === null) {
            return null;
        }
        $data = self::data($event);
        $orderId = self::id(self::call($event, 'getOrderId') ?? ($data['orderId'] ?? null));
        if ($orderId === null) {
            return null;
        }
        $meta = self::result($eventName, null, [], [], [], $data)['meta'];

        return [
            'type' => $type,
            'orderId' => $orderId,
            'payload' => [
                'eventId' => $meta['eventId'],
                'name' => $eventName,
                'lineItemIds' => self::lineItemIds($data),
                'actorType' => \is_string($data['actorType'] ?? null) ? $data['actorType'] : null,
                'actor' => \is_scalar($data['actor'] ?? null) ? (string) $data['actor'] : null,
                'occurredAt' => $meta['occurredAt'],
                'data' => \is_array($data['data'] ?? null) ? $data['data'] : null,
            ],
        ];
    }

    /**
     * `opus.step.rerouted` lesen (Opus 0.8): Protokoll je Position, kein Stand. Ohne Bestellposition null (ein Job ist
     * immer eine Position; ohne `lineItemId` würde es die ganze Bestellung treffen).
     *
     * Opus main 61a321a: `eventId` Pflicht (32 Hex klein), `reroute.fromStepId`, `reroute.versionId`; der Job bleibt bestehen.
     *
     * @return array{lineItemIds: list<string>, message: string, payload: array<string, mixed>}|null
     */
    public static function readRerouted(string $eventName, object $event): ?array
    {
        if ($eventName !== self::OPUS_REROUTED) {
            return null;
        }
        $data = self::data($event);
        $lineItemIds = self::lineItemIds($data);
        if ($lineItemIds === []) {
            return null;
        }
        $reroute = \is_array($data['reroute'] ?? null) ? $data['reroute'] : [];
        $text = static fn (mixed $value, int $length = 255): ?string => \is_string($value) && trim($value) !== '' ? mb_substr(trim($value), 0, $length) : null;
        $ids = static fn (mixed $list): array => array_values(array_filter(array_map(self::id(...), \is_array($list) ? $list : [])));
        $meta = self::result($eventName, null, $lineItemIds, [], [], $data)['meta'];
        $from = $text($data['stationName'] ?? null);
        $to = $text($reroute['toStationName'] ?? null);
        $reason = $text($reroute['reason'] ?? null, 500) ?? $text($data['note'] ?? null, 500);

        return [
            'lineItemIds' => $lineItemIds,
            'message' => self::reroutedMessage($from, $to, $reason),
            'payload' => [
                'eventId' => $meta['eventId'],
                'name' => $eventName,
                'occurredAt' => $meta['occurredAt'],
                'actor' => $meta['actor'],
                'jobId' => self::id($data['jobId'] ?? null),
                'jobNumber' => $text($data['jobNumber'] ?? null, 64),
                // Ausgangsschritt: `reroute.fromStepId` (Opus main 61a321a), sonst `stepId` des Ereignisses
                'stepId' => self::id($reroute['fromStepId'] ?? null) ?? self::id($data['stepId'] ?? null),
                'fromStepId' => self::id($reroute['fromStepId'] ?? null),
                'stationId' => self::id($data['stationId'] ?? null),
                'stationName' => $from,
                'toStepId' => self::id($reroute['toStepId'] ?? null),
                'toStationId' => self::id($reroute['toStationId'] ?? null),
                'toStationName' => $to,
                'reasonCode' => $text($reroute['reasonCode'] ?? null, 64),
                'reason' => $reason,
                'toDataCheck' => ($reroute['toDataCheck'] ?? false) === true,
                'fromStatusKey' => StageRules::key($reroute['fromStatusKey'] ?? null),
                'toStatusKey' => StageRules::key($reroute['toStatusKey'] ?? null),
                // Proba-Version bei „zurück zur Prüfung“, sonst null
                'versionId' => self::id($reroute['versionId'] ?? null),
                'newStepIds' => $ids($reroute['newStepIds'] ?? null),
                'skippedStepIds' => $ids($reroute['skippedStepIds'] ?? null),
            ],
        ];
    }

    /** „Verschoben von <stationName> nach <toStationName>: <reason>“ (1.53.7 feste Wörter, vorher „Umgeleitet“); fehlende Teile entfallen. */
    public static function reroutedMessage(?string $from, ?string $to, ?string $reason): string
    {
        return 'Verschoben' . ($from !== null ? ' von ' . $from : '') . ($to !== null ? ' nach ' . $to : '') . ($reason !== null ? ': ' . $reason : '');
    }

    /** Schlüssel des Ereignisses (Tabelle im Vertrag). */
    public static function matchKey(string $eventName, array $data): ?string
    {
        return StageRules::key(match (true) {
            str_starts_with($eventName, 'proba.artwork.') => $data['status'] ?? null,
            \in_array($eventName, ['opus.step.blocked', 'opus.step.unblocked', 'opus.step.problem_reported'], true) => $data['blockReasonCode'] ?? null,
            $eventName === 'opus.job.cancelled' => $data['cancelReasonCode'] ?? null,
            str_starts_with($eventName, 'opus.') => $data['statusKey'] ?? null,
            str_starts_with($eventName, 'ld_vectura.shipment.') => $data['reasonCode'] ?? null,
            default => null,
        });
    }

    /**
     * Inhalt des Ereignisses als Feld-Liste: `getPayload()` (Vectura), `getArtwork()` (Proba), sonst aus `getValues()`
     * das Feld mit den Angaben zur Position (Opus `opus`), sonst `getValues()` selbst.
     *
     * @return array<string, mixed>
     */
    public static function data(object $event): array
    {
        foreach (['getPayload', 'getArtwork'] as $method) {
            $value = self::call($event, $method);
            if (\is_array($value)) {
                return $value;
            }
        }
        $values = self::call($event, 'getValues');
        if (!\is_array($values)) {
            return [];
        }
        if (self::describesPosition($values)) {
            return $values;
        }
        foreach ($values as $value) {
            if (\is_array($value) && self::describesPosition($value)) {
                return $value;
            }
        }

        return [];
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return list<string>
     */
    public static function lineItemIds(array $data): array
    {
        $ids = [];
        $single = self::id($data['lineItemId'] ?? $data['orderLineItemId'] ?? null);
        if ($single !== null) {
            $ids[] = $single;
        }
        $items = [...(\is_array($data['lineItems'] ?? null) ? $data['lineItems'] : []), ...(\is_array($data['lineItemIds'] ?? null) ? $data['lineItemIds'] : [])];
        foreach ($items as $item) {
            $id = self::id(\is_array($item) ? ($item['orderLineItemId'] ?? $item['lineItemId'] ?? null) : $item);
            if ($id !== null) {
                $ids[] = $id;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function describesPosition(array $data): bool
    {
        return isset($data['lineItemId']) || isset($data['lineItems']) || isset($data['lineItemIds']) || isset($data['orderLineItemId']);
    }

    /**
     * @param list<string>         $lineItemIds
     * @param list<string>         $positionIds
     * @param list<string>         $orderIds
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private static function result(string $eventName, ?string $matchKey, array $lineItemIds, array $positionIds, array $orderIds, array $data): array
    {
        $eventId = $data['eventId'] ?? null;
        $occurredAt = $data['occurredAt'] ?? null;
        $reason = null;
        foreach (['reason', 'blockReason', 'cancelReason', 'skipReason'] as $field) {
            if (\is_string($data[$field] ?? null) && trim($data[$field]) !== '') {
                $reason = mb_substr(trim($data[$field]), 0, 500);
                break;
            }
        }

        return [
            'eventName' => $eventName,
            'matchKey' => $matchKey,
            'lineItemIds' => $lineItemIds,
            'positionIds' => $positionIds,
            'orderIds' => $orderIds,
            'meta' => [
                'eventId' => \is_string($eventId) && trim($eventId) !== '' ? mb_substr(trim($eventId), 0, 64) : null,
                'occurredAt' => \is_string($occurredAt) && self::date($occurredAt) !== null ? $occurredAt : null,
                'reason' => $reason,
                'actor' => self::actor($data),
                'trackingCodes' => self::trackingCodes($data['trackingCodes'] ?? null),
            ],
        ];
    }

    /**
     * Akteur: Opus `actor` {type, name, userId}; Vectura `actorType`/`actorName`/`actorUserId`; Proba `actorType`/`actor`.
     *
     * @param array<string, mixed> $data
     *
     * @return array{type: ?string, name: ?string, userId: ?string}|null
     */
    private static function actor(array $data): ?array
    {
        if (\is_array($data['actor'] ?? null)) {
            $actor = $data['actor'];

            return [
                'type' => \is_string($actor['type'] ?? null) ? $actor['type'] : null,
                'name' => \is_string($actor['name'] ?? null) ? $actor['name'] : null,
                'userId' => self::id($actor['userId'] ?? null),
            ];
        }
        if (\is_string($data['actorType'] ?? null)) {
            $name = $data['actorName'] ?? null;
            $actor = \is_string($data['actor'] ?? null) ? $data['actor'] : null;
            $userId = self::id($data['actorUserId'] ?? $actor);
            // Partnerportal: `actor` ist ein Name (Kunde), keine ID
            if (!\is_string($name) && $actor !== null && $userId === null && $actor !== 'system') {
                $name = mb_substr($actor, 0, 255);
            }

            return [
                'type' => $data['actorType'],
                'name' => \is_string($name) ? $name : null,
                'userId' => $userId,
            ];
        }

        return null;
    }

    /**
     * Sendungsnummern (Vectura `trackingCodes`, auch `order_delivery.tracking_codes`): getrimmt, ohne leere und doppelte,
     * je höchstens 64 Zeichen, höchstens 20.
     *
     * @return list<string>
     */
    public static function trackingCodes(mixed $codes): array
    {
        if (\is_string($codes)) {
            $codes = json_decode($codes, true);
        }
        $result = [];
        foreach (\is_array($codes) ? $codes : [] as $code) {
            if (\is_string($code) && trim($code) !== '') {
                $result[] = mb_substr(trim($code), 0, 64);
            }
        }

        return \array_slice(array_values(array_unique($result)), 0, 20);
    }

    public static function date(?string $value): ?\DateTimeImmutable
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception) {
            return null;
        }
    }

    private static function id(mixed $value): ?string
    {
        if (!\is_string($value)) {
            return null;
        }
        $value = strtolower(trim($value));

        return preg_match(self::HEX, $value) === 1 ? $value : null;
    }

    private static function call(object $event, string $method): mixed
    {
        if (!method_exists($event, $method)) {
            return null;
        }
        try {
            return $event->{$method}();
        } catch (\Throwable) {
            return null;
        }
    }
}
