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

    /** Positionsstatus, aus denen eine Versandmeldung „Komplett versendet“ schaltet (Übergang `ship`). */
    public const SHIPPABLE = [PositionState::SUPPLIER_ORDERED, PositionState::READY_TO_SHIP];

    /** Entscheidung je Position einer Versandmeldung (24 a, KONZEPT E34): Summe über alle Meldungen. */
    public const SHIP = 'ship';
    public const SHIP_PARTIAL = 'partial';
    public const SHIP_ALREADY = 'already_shipped';
    public const SHIP_SKIPPED = 'skipped';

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

        $codes = static function (mixed $list) use ($s): array {
            $result = [];
            foreach (\is_array($list) ? $list : [] as $code) {
                $code = $s($code, 128);
                if ($code !== null && !\in_array($code, $result, true)) {
                    $result[] = $code;
                }
            }

            return $result;
        };
        $tracking = $codes($raw['trackingCodes'] ?? null);
        $items = [];
        foreach (\is_array($raw['items'] ?? null) ? $raw['items'] : [] as $item) {
            if (\is_array($item)) {
                $items[] = [
                    'position' => isset($item['position']) && is_numeric($item['position']) ? (int) $item['position'] : null,
                    'productNumber' => $s($item['productNumber'] ?? null, 128),
                    'quantity' => isset($item['quantity']) && is_numeric($item['quantity']) ? (int) $item['quantity'] : null,
                    // ab LieferLotse 0.20.2 immer eine Liste, leer ohne eigene Nummer
                    'trackingCodes' => $codes($item['trackingCodes'] ?? null),
                    // ab LieferLotse 0.21.0: Auftragsnummer des Lieferanten je Position (F28 a), sonst null
                    'supplierReference' => $s($item['supplierReference'] ?? null, 128),
                    // ab LieferLotse 0.21.0: „Best.-Nr. - Pos.“ wie zurückgeschickt und die daraus aufgelöste Bestellposition
                    'positionReference' => $s($item['positionReference'] ?? null, 128),
                    'orderLineItemId' => $hex($item['orderLineItemId'] ?? null),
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
        unset($result['quantities'], $result['codes'], $result['ordered'], $result['references']);

        return $result;
    }

    /**
     * Wie affected(), dazu die gemeldete Menge je Bestellposition (`null` = keine Angabe, für Vectura „ganze offene Menge“).
     *
     * @param list<array{position: ?int, productNumber: ?string, quantity: ?int}> $items
     * @param list<array<string, mixed>>                                          $payloadItems
     * @param list<string>                                                        $lineItemIds
     *
     * `codes` = eigene Sendungsnummern je Bestellposition (`items[].trackingCodes`, leer ohne eigene Nummer).
     * `ordered` = bestellte Menge je Bestellposition aus `payload.items` (null = unbekannt), für die Summe (24 a).
     * `references` = Auftragsnummer des Lieferanten je Bestellposition (`items[].supplierReference`, F28 a; nur mit Nummer,
     * bei mehreren items derselben Position gilt die erste).
     * `partial` vergleicht nur diese eine Meldung mit der bestellten Menge; über alle Meldungen entscheidet shipQuantity().
     *
     * @return array{lineItemIds: list<string>, partial: list<string>, unknown: list<string>, quantities: array<string, ?int>, codes: array<string, list<string>>, ordered: array<string, ?int>, references: array<string, string>}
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

            return ['lineItemIds' => $ids, 'partial' => [], 'unknown' => [], 'quantities' => array_fill_keys($ids, null), 'codes' => array_fill_keys($ids, []),
                'ordered' => array_column($ordered, 'quantity', 'id'), 'references' => []];
        }

        $result = [];
        $partial = [];
        $unknown = [];
        $quantities = [];
        $codes = [];
        $references = [];
        foreach ($items as $item) {
            $match = null;
            $position = $item['position'] ?? null;
            $lineItemId = $item['orderLineItemId'] ?? null;
            if (\is_string($lineItemId) && \in_array(strtolower($lineItemId), array_column($ordered, 'id'), true)) {
                // ab LieferLotse 0.21.0: aus `positionReference` aufgelöst, eindeutig vor `position`
                $match = $ordered[array_search(strtolower($lineItemId), array_column($ordered, 'id'), true)];
            } elseif (\is_int($position) && isset($ordered[$position - 1])) {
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
            if (($item['supplierReference'] ?? null) !== null && !isset($references[$match['id']])) {
                $references[$match['id']] = (string) $item['supplierReference'];
            }
            if (\in_array($match['id'], $result, true)) {
                $codes[$match['id']] = array_values(array_unique([...$codes[$match['id']], ...($item['trackingCodes'] ?? [])]));
                continue;
            }
            $result[] = $match['id'];
            $codes[$match['id']] = array_values($item['trackingCodes'] ?? []);
            $quantity = $item['quantity'] ?? null;
            $quantities[$match['id']] = $quantity;
            if ($quantity !== null && $match['quantity'] !== null && $quantity < $match['quantity']) {
                $partial[] = $match['id'];
            }
        }

        return ['lineItemIds' => $result, 'partial' => $partial, 'unknown' => $unknown, 'quantities' => $quantities, 'codes' => $codes,
            'ordered' => array_column($ordered, 'quantity', 'id'), 'references' => $references];
    }

    /**
     * Teilmengen über alle Versandmeldungen (24 a, KONZEPT E34): `$before` = Summe der früheren Meldungen dieser Position.
     * Ohne Stückzahl (`$reported` null) gilt die ganze offene Menge. Schon versendete/zugestellte Positionen: nur Protokoll.
     * Unter der Menge: Teilmenge (Stand „Teilweise versendet“); sonst `ship`, wenn der Status es erlaubt.
     * `total` ist auf die Positionsmenge begrenzt, `reported` ungekürzt, `excess` die Mehrmenge.
     *
     * @return array{quantity: int, total: int, reported: int, excess: int, positionQuantity: int, decision: string, parcel: bool, resumed: bool}
     */
    public static function shipQuantity(?string $state, ?int $reported, int $positionQuantity, int $before): array
    {
        $positionQuantity = max(1, $positionQuantity);
        $already = $state === PositionState::SHIPPED || $state === PositionState::DELIVERED;
        // F25 a (1.7): ohne Stückzahl zu einer versendeten Position nur ein weiteres Paket; nach dem Zurücksetzen schließt
        // die nächste Meldung ab (InternalShipmentRules::count)
        $count = InternalShipmentRules::count($reported, $positionQuantity, $before, $already ? $state : null);
        $decision = match (true) {
            $already => self::SHIP_ALREADY,
            $count['sum'] < $positionQuantity => self::SHIP_PARTIAL,
            \in_array($state, self::SHIPPABLE, true) => self::SHIP,
            default => self::SHIP_SKIPPED,
        };

        return ['quantity' => $count['quantity'], 'total' => $count['total'], 'reported' => $count['sum'], 'excess' => $count['excess'],
            'positionQuantity' => $positionQuantity, 'decision' => $decision, 'parcel' => $count['parcel'], 'resumed' => $count['resumed']];
    }

    /**
     * Frühere Mengen je Bestellposition aus den Protokoll-Payloads `supplier_order_shipped` (`lineItemQuantities`, ab 24 a):
     * jede `messageId` nur einmal, die laufende Meldung zählt nicht mit. Ältere Einträge ohne Mengen zählen 0.
     *
     * @param list<array<string, mixed>> $payloads
     *
     * @return array<string, int>
     */
    public static function earlierQuantities(array $payloads, ?string $messageId): array
    {
        $seen = [];
        $sums = [];
        foreach ($payloads as $payload) {
            $id = \is_string($payload['messageId'] ?? null) ? $payload['messageId'] : null;
            if ($id !== null && ($id === $messageId || isset($seen[$id]))) {
                continue;
            }
            if ($id !== null) {
                $seen[$id] = true;
            }
            foreach (\is_array($payload['lineItemQuantities'] ?? null) ? $payload['lineItemQuantities'] : [] as $lineItemId => $entry) {
                $sums[strtolower((string) $lineItemId)] = ($sums[strtolower((string) $lineItemId)] ?? 0) + max(0, (int) (\is_array($entry) ? ($entry['quantity'] ?? 0) : 0));
            }
        }

        return $sums;
    }

    /** Hinweis bei Mehrmenge, z. B. „Mehrmenge gemeldet (550 statt 500)“; sonst null. */
    public static function excessNote(array $quantity): ?string
    {
        return ($quantity['excess'] ?? 0) > 0 ? \sprintf('Mehrmenge gemeldet (%d statt %d)', $quantity['reported'], $quantity['positionQuantity']) : null;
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
     * Sendungen einer Versandmeldung (Admin-API 0.8, mit LieferLotse 0.20.2 und Vectura abgestimmt):
     * 1. keine Position mit eigenen Nummern → eine Sendung (`n` null, `externalId` `ordo:<replyId>`) mit allen Nummern der Meldung;
     * 2. sonst je gleicher Nummernliste (Reihenfolge egal) eine Sendung, `n` = 1, 2, … in der Reihenfolge der items;
     *    mehrere Pakete einer Position sind eine Sendung;
     * 3. Positionen ohne eigene Nummer: eine weitere Sendung (letztes `n`) mit den Nummern der Meldung ohne alle
     *    `items[].trackingCodes` (auch die nicht zugeordneter items); bleibt nichts übrig, ohne Nummer.
     * Dieselbe Meldung ergibt immer dieselben `n` (stabil, nur aus der Meldung und der gesendeten Bestellung).
     *
     * @param array<string, mixed>                                                                $reply   aus normalize()
     * @param array{lineItemIds: list<string>, codes?: array<string, list<string>>}              $matched aus matchItems()
     *
     * @return list<array{n: ?int, lineItemIds: list<string>, trackingCodes: list<string>}>
     */
    public static function shipmentGroups(array $reply, array $matched): array
    {
        if ($matched['lineItemIds'] === []) {
            return [];
        }
        $all = array_values($reply['trackingCodes'] ?? []);
        $own = $matched['codes'] ?? [];
        if (array_filter($own) === []) {
            return [['n' => null, 'lineItemIds' => $matched['lineItemIds'], 'trackingCodes' => $all]];
        }

        $groups = [];
        $rest = [];
        foreach ($matched['lineItemIds'] as $lineItemId) {
            $codes = $own[$lineItemId] ?? [];
            if ($codes === []) {
                $rest[] = $lineItemId;
                continue;
            }
            $key = $codes;
            sort($key);
            $key = json_encode($key);
            $groups[$key] ??= ['n' => \count($groups) + 1, 'lineItemIds' => [], 'trackingCodes' => $codes];
            $groups[$key]['lineItemIds'][] = $lineItemId;
        }
        $groups = array_values($groups);
        if ($rest !== []) {
            $used = [];
            foreach ($reply['items'] ?? [] as $item) {
                foreach ($item['trackingCodes'] ?? [] as $code) {
                    $used[$code] = true;
                }
            }
            $groups[] = ['n' => \count($groups) + 1, 'lineItemIds' => $rest,
                'trackingCodes' => array_values(array_filter($all, static fn (string $code): bool => !isset($used[$code])))];
        }

        return $groups;
    }

    /**
     * Sendungsnummern je Bestellposition aus den Sendungen (für Protokoll und Stand).
     *
     * @param list<array{lineItemIds: list<string>, trackingCodes: list<string>}> $groups
     *
     * @return array<string, list<string>>
     */
    public static function lineItemTracking(array $groups): array
    {
        $result = [];
        foreach ($groups as $group) {
            foreach ($group['lineItemIds'] as $lineItemId) {
                $result[$lineItemId] = $group['trackingCodes'];
            }
        }

        return $result;
    }

    /**
     * Eingabe für Vectura `ShipmentService::registerExternal` (Vertrag sw6-vectura docs/contract/sendungen.md, schema 1).
     * Ohne `$group` die ganze Meldung (Regel 1), sonst eine Sendung aus shipmentGroups() mit `externalId` `ordo:<replyId>:<n>`.
     *
     * @param array<string, mixed>                                                      $reply   aus normalize()
     * @param array{lineItemIds: list<string>, quantities: array<string, ?int>}         $matched aus matchItems()
     * @param array{n: ?int, lineItemIds: list<string>, trackingCodes: list<string>}|null $group
     *
     * @return array<string, mixed>|null null ohne zugeordnete Position (nichts zu übergeben)
     */
    public static function handoverInput(array $reply, array $matched, string $supplierReplyId, \DateTimeImmutable $now, ?array $group = null): ?array
    {
        $lineItemIds = $group['lineItemIds'] ?? $matched['lineItemIds'];
        if ($lineItemIds === []) {
            return null;
        }
        $n = $group['n'] ?? null;

        return [
            'orderId' => $reply['orderId'],
            'lineItems' => array_map(static fn (string $id): array => ['orderLineItemId' => $id, 'quantity' => $matched['quantities'][$id] ?? null], $lineItemIds),
            'carrierKey' => self::carrierKey($reply['carrier'] ?? null),
            // Vectura-Vertrag 1.1 (Entwurf 08.12.2026): Spediteur-Text immer mit, auch neben einem erkannten carrierKey
            'carrierName' => self::carrierName($reply['carrier'] ?? null),
            'trackingCodes' => array_values($group['trackingCodes'] ?? $reply['trackingCodes'] ?? []),
            'source' => 'supplier',
            'sourceKey' => $reply['supplierId'],
            'externalId' => self::EXTERNAL_PREFIX . strtolower($supplierReplyId) . ($n !== null ? ':' . $n : ''),
            'occurredAt' => $now->format(\DATE_ATOM),
            'actor' => ['type' => 'integration', 'name' => 'Ordo'],
        ];
    }

    /** Spediteur-Text für Vectura `carrierName` (Vertrag 1.1): getrimmt, höchstens 100 Zeichen, leer → null. */
    public static function carrierName(mixed $carrier): ?string
    {
        $name = \is_string($carrier) ? trim($carrier) : '';

        return $name !== '' ? mb_substr($name, 0, 100) : null;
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
                'duplicate_tracking' => self::duplicateText($warning),
                default => (string) ($warning['code'] ?? 'Hinweis'),
            };
        }

        return implode('; ', $texts);
    }

    /**
     * Vectura sendungen.md 5.3 (Fall 2): alle Nummern stecken schon in einer Sendung der Bestellung; Vectura legt keine
     * neue Sendung an und schickt keine Mail (`created` = false), trägt aber fehlende Positionen bzw. Mengen nach.
     *
     * @param array<mixed> $warning {code, shipmentId, externalId, trackingCodes[], addedLineItems[{orderLineItemId, quantity}]}
     */
    private static function duplicateText(array $warning): string
    {
        $codes = array_values(array_filter(\is_array($warning['trackingCodes'] ?? null) ? $warning['trackingCodes'] : [], 'is_string'));
        $text = 'Wiederholte Versandmeldung: Sendung schon vorhanden'
            . ($codes === [] ? '' : \sprintf(' (%s %s)', \count($codes) === 1 ? 'Sendungsnummer' : 'Sendungsnummern', implode(', ', $codes)))
            . ', keine neue Sendung und keine Mail.';
        $added = \count(array_filter(\is_array($warning['addedLineItems'] ?? null) ? $warning['addedLineItems'] : [], 'is_array'));
        if ($added > 0) {
            $text .= \sprintf(' %d %s ergänzt.', $added, $added === 1 ? 'Position' : 'Positionen');
        }

        return $text;
    }
}
