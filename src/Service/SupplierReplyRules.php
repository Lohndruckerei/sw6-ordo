<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

/**
 * Reine Regeln für Antworten der Lieferanten (LieferLotse ab 0.19.0, `SupplierMessageReceivedEvent`), ohne Shopware
 * testbar: Ereignis lesen, Positionen der Meldung den Positionen der gesendeten Bestellung zuordnen, Datum prüfen.
 */
final class SupplierReplyRules
{
    public const TYPE_CONFIRMATION = 'confirmation';
    public const TYPE_SHIPMENT = 'shipment';
    public const TYPE_ERROR = 'error';
    public const TYPES = [self::TYPE_CONFIRMATION, self::TYPE_SHIPMENT, self::TYPE_ERROR];

    /** Klassenname des LieferLotse-Ereignisses, nur als String (ohne LieferLotse wird nie darauf gehört). */
    public const EVENT = 'Lohndruckerei\LieferLotse\Event\SupplierMessageReceivedEvent';

    /** Zeilen in ld_ordo_supplier_reply */
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_PROCESSED = 'processed';
    public const STATUS_UNMATCHED = 'unmatched';
    public const STATUS_ERROR = 'error';

    /** Wie die Antwort der Lieferantenbestellung zugeordnet wurde. */
    public const MATCHED_BY_NUMBER = 'number';
    public const MATCHED_BY_FALLBACK = 'fallback';
    public const FALLBACK_NOTE = 'Zugeordnet über letzte Bestellung des Lieferanten';

    /** Positionsstatus, aus denen eine Versandmeldung „Versendet“ schaltet (Übergang `ship`). */
    public const SHIPPABLE = [PositionState::SUPPLIER_ORDERED, PositionState::READY_TO_SHIP];

    private const TEXT = 1000;

    /** Präfix der eigenen Übergabe an Vectura (`externalId`). */
    public const EXTERNAL_PREFIX = 'ordo:';

    /** Vectura-Carrier-Schlüssel => Muster im Spediteur-Text. */
    public const CARRIERS = [
        'dhl' => '/\\bdhl\\b|deutsche post/',
        'dpd' => '/\\bdpd\\b/',
        'gls' => '/\\bgls\\b/',
        'ups' => '/\\bups\\b/',
        'hermes' => '/\\bhermes\\b/',
        'fedex' => '/\\bfed ?ex\\b/',
        'tnt' => '/\\btnt\\b/',
    ];

    /**
     * Ereignis (öffentliche Eigenschaften, `message` = IncomingMessage) in eine feste Form bringen; null, wenn Pflicht-
     * angaben fehlen oder der Typ unbekannt ist.
     *
     * @return array<string, mixed>|null
     */
    public static function fromEvent(object $event): ?array
    {
        $message = $event->message ?? null;
        if (!\is_object($message)) {
            return null;
        }
        $raw = method_exists($message, 'toArray') ? $message->toArray() : get_object_vars($message);

        return self::normalize([
            'messageId' => $event->messageId ?? null,
            'supplierId' => $event->supplierId ?? null,
            'supplierNumber' => $event->supplierNumber ?? null,
            'orderId' => $event->orderId ?? null,
            'orderNumber' => $event->orderNumber ?? null,
            'supplierOrderNumber' => ($event->supplierOrderNumber ?? null) ?: ($raw['supplierOrderNumber'] ?? null),
            'fileName' => $event->fileName ?? null,
        ] + $raw);
    }

    /**
     * @param array<string, mixed> $raw
     *
     * @return array<string, mixed>|null
     */
    public static function normalize(array $raw): ?array
    {
        $s = static fn (mixed $v, int $max = self::TEXT): ?string => \is_scalar($v) && trim((string) $v) !== '' ? mb_substr(trim((string) $v), 0, $max) : null;
        $hex = static fn (mixed $v): ?string => \is_string($v) && preg_match('/^[0-9a-f]{32}$/i', $v) === 1 ? strtolower($v) : null;

        $type = $s($raw['type'] ?? null);
        $messageId = $s($raw['messageId'] ?? null, 64);
        $supplierId = $hex($raw['supplierId'] ?? null);
        $orderId = $hex($raw['orderId'] ?? null);
        if ($messageId === null || $supplierId === null || $orderId === null || !\in_array($type, self::TYPES, true)) {
            return null;
        }

        $tracking = [];
        foreach (\is_array($raw['trackingCodes'] ?? null) ? $raw['trackingCodes'] : [] as $code) {
            $code = $s($code, 128);
            if ($code !== null && !\in_array($code, $tracking, true)) {
                $tracking[] = $code;
            }
        }
        $items = [];
        foreach (\is_array($raw['items'] ?? null) ? $raw['items'] : [] as $item) {
            if (\is_array($item)) {
                $items[] = [
                    'position' => isset($item['position']) && is_numeric($item['position']) ? (int) $item['position'] : null,
                    'productNumber' => $s($item['productNumber'] ?? null, 128),
                    'quantity' => isset($item['quantity']) && is_numeric($item['quantity']) ? (int) $item['quantity'] : null,
                ];
            }
        }

        return [
            'messageId' => $messageId,
            'type' => $type,
            'supplierId' => $supplierId,
            'supplierNumber' => $s($raw['supplierNumber'] ?? null, 64),
            'orderId' => $orderId,
            'orderNumber' => $s($raw['orderNumber'] ?? null, 64),
            'supplierOrderNumber' => $s($raw['supplierOrderNumber'] ?? null, 128),
            'fileName' => $s($raw['fileName'] ?? null, 255),
            'reference' => $s($raw['reference'] ?? null, 128),
            'date' => self::date($raw['date'] ?? null),
            'deliveryDate' => self::date($raw['deliveryDate'] ?? null),
            'carrier' => $s($raw['carrier'] ?? null, 128),
            'trackingCodes' => $tracking,
            'items' => $items,
            'errorCode' => $s($raw['errorCode'] ?? null, 64),
            'errorText' => $s($raw['errorText'] ?? null),
            'note' => $s($raw['note'] ?? null),
        ];
    }

    /** Datum JJJJ-MM-TT (LieferLotse liefert es so); alles andere → null (wird nicht gespeichert). */
    public static function date(mixed $value): ?string
    {
        if (!\is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value ? $value : null;
    }

    /**
     * Welche Bestellpositionen meint die Meldung? `items[].position` ist die laufende Nummer (ab 1) in der gesendeten
     * Bestellung (Reihenfolge `payload.items`, so nummeriert LieferLotse), ersatzweise die (Lieferanten-)Produktnummer.
     * Ohne `items` gilt die Meldung für die ganze Bestellung. Eine kleinere Menge als bestellt ist eine Teilmenge.
     *
     * @param list<array{position: ?int, productNumber: ?string, quantity: ?int}> $items
     * @param list<array<string, mixed>> $payloadItems `payload.items` der gesendeten Bestellung
     * @param list<string> $lineItemIds `lineItemIds` der gesendeten Bestellung (Ersatz ohne payload)
     *
     * @return array{lineItemIds: list<string>, partial: list<string>, unknown: list<string>}
     */
    public static function affected(array $items, array $payloadItems, array $lineItemIds): array
    {
        $result = self::matchItems($items, $payloadItems, $lineItemIds);
        unset($result['quantities']);

        return $result;
    }

    /**
     * Wie affected(), dazu die gemeldete Menge je Bestellposition (`null` = keine Angabe, für Vectura „ganze offene Menge“).
     *
     * @param list<array{position: ?int, productNumber: ?string, quantity: ?int}> $items
     * @param list<array<string, mixed>>                                          $payloadItems
     * @param list<string>                                                        $lineItemIds
     *
     * @return array{lineItemIds: list<string>, partial: list<string>, unknown: list<string>, quantities: array<string, ?int>}
     */
    public static function matchItems(array $items, array $payloadItems, array $lineItemIds): array
    {
        $ordered = [];
        foreach (array_values($payloadItems) as $i => $item) {
            $id = \is_string($item['orderLineItemId'] ?? null) ? strtolower($item['orderLineItemId']) : (isset($lineItemIds[$i]) ? strtolower($lineItemIds[$i]) : null);
            if ($id !== null) {
                $ordered[] = ['id' => $id, 'quantity' => isset($item['quantity']) && is_numeric($item['quantity']) ? (int) $item['quantity'] : null,
                    'numbers' => array_values(array_filter(array_map(
                        static fn ($n): ?string => \is_scalar($n) && (string) $n !== '' ? strtolower((string) $n) : null,
                        [$item['supplierProductNumber'] ?? null, $item['productNumber'] ?? null]
                    )))];
            }
        }
        if ($ordered === []) {
            $ordered = array_map(static fn (string $id): array => ['id' => strtolower($id), 'quantity' => null, 'numbers' => []], array_values($lineItemIds));
        }

        if ($items === []) {
            $ids = array_column($ordered, 'id');

            return ['lineItemIds' => $ids, 'partial' => [], 'unknown' => [], 'quantities' => array_fill_keys($ids, null)];
        }

        $result = [];
        $partial = [];
        $unknown = [];
        $quantities = [];
        foreach ($items as $item) {
            $match = null;
            $position = $item['position'] ?? null;
            if (\is_int($position) && isset($ordered[$position - 1])) {
                $match = $ordered[$position - 1];
            } elseif (($item['productNumber'] ?? null) !== null) {
                $number = strtolower((string) $item['productNumber']);
                foreach ($ordered as $candidate) {
                    if (\in_array($number, $candidate['numbers'], true) && !\in_array($candidate['id'], $result, true)) {
                        $match = $candidate;
                        break;
                    }
                }
            }
            if ($match === null) {
                $unknown[] = $position !== null ? 'Position ' . $position : (string) ($item['productNumber'] ?? '?');
                continue;
            }
            if (\in_array($match['id'], $result, true)) {
                continue;
            }
            $result[] = $match['id'];
            $quantity = $item['quantity'] ?? null;
            $quantities[$match['id']] = $quantity;
            if ($quantity !== null && $match['quantity'] !== null && $quantity < $match['quantity']) {
                $partial[] = $match['id'];
            }
        }

        return ['lineItemIds' => $result, 'partial' => $partial, 'unknown' => $unknown, 'quantities' => $quantities];
    }

    /** Text fürs Protokoll: Spediteur und Sendungsnummern. */
    public static function shipmentText(?string $carrier, array $trackingCodes): string
    {
        $codes = implode(', ', $trackingCodes);

        return trim(($carrier ?? '') . ($carrier !== null && $codes !== '' ? ': ' : '') . $codes);
    }

    /** Vectura-Carrier-Schlüssel aus dem Spediteur der Meldung (frei geschrieben); unbekannt → null, Vectura erkennt ihn dann an der Nummer. */
    public static function carrierKey(?string $carrier): ?string
    {
        if ($carrier === null) {
            return null;
        }
        $text = mb_strtolower($carrier);
        foreach (self::CARRIERS as $key => $pattern) {
            if (preg_match($pattern, $text) === 1) {
                return $key;
            }
        }

        return null;
    }

    /**
     * Eingabe für Vectura `ShipmentService::registerExternal` (Vertrag sw6-vectura docs/contract/sendungen.md, schema 1).
     *
     * @param array<string, mixed>                                    $reply   aus normalize()
     * @param array{lineItemIds: list<string>, quantities: array<string, ?int>} $matched aus matchItems()
     *
     * @return array<string, mixed>|null null ohne zugeordnete Position (nichts zu übergeben)
     */
    public static function handoverInput(array $reply, array $matched, string $supplierReplyId, \DateTimeImmutable $now): ?array
    {
        if ($matched['lineItemIds'] === []) {
            return null;
        }

        return [
            'orderId' => $reply['orderId'],
            'lineItems' => array_map(static fn (string $id): array => ['orderLineItemId' => $id, 'quantity' => $matched['quantities'][$id] ?? null], $matched['lineItemIds']),
            'carrierKey' => self::carrierKey($reply['carrier'] ?? null),
            'trackingCodes' => array_values($reply['trackingCodes'] ?? []),
            'source' => 'supplier',
            'sourceKey' => $reply['supplierId'],
            'externalId' => self::EXTERNAL_PREFIX . strtolower($supplierReplyId),
            'occurredAt' => $now->format(\DATE_ATOM),
            'actor' => ['type' => 'integration', 'name' => 'Ordo'],
        ];
    }

    /** Ist ein Vectura-Ereignis die eigene Übergabe (`externalId` `ordo:…`)? */
    public static function isOwnHandover(mixed $externalId): bool
    {
        return \is_string($externalId) && str_starts_with($externalId, self::EXTERNAL_PREFIX);
    }

    /**
     * Text der Vectura-Warnungen fürs Protokoll.
     *
     * @param list<mixed> $warnings
     */
    public static function warningText(array $warnings): string
    {
        $texts = [];
        foreach ($warnings as $warning) {
            if (!\is_array($warning)) {
                continue;
            }
            $texts[] = match ($warning['code'] ?? null) {
                'quantity_exceeded' => \sprintf('Mehrmenge: %s statt %s', $warning['reported'] ?? '?', $warning['ordered'] ?? '?'),
                'tracking_code_invalid' => \sprintf('Sendungsnummer %s ungültig, übersprungen', $warning['trackingCode'] ?? '?'),
                'carrier_unknown' => \sprintf('Versanddienst zu %s nicht erkannt', $warning['trackingCode'] ?? '?'),
                default => (string) ($warning['code'] ?? 'Hinweis'),
            };
        }

        return implode('; ', $texts);
    }
}
