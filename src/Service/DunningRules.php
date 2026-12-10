<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

/**
 * Mahnwesen von Pecunia nur lesend in der Akte (Vertrag 1.17, 5.10; Quelle Pecunia 0.9.0 main d825a80). Reine Regeln ohne
 * Datenbank: welches Ereignis welchen Protokolleintrag ergibt, woran ein doppeltes Ereignis erkannt wird und wie
 * `invoiceBlocked` aus dem letzten Sperr-Eintrag folgt. Gelesen wird nur `getValues()` (Pecunia `AbstractSettlementEvent`), keine
 * Klassen von Pecunia.
 */
final class DunningRules
{
    public const EVENT_SENT = 'pecunia.dunning.sent';
    public const EVENT_COLLECTION = 'pecunia.dunning.collection';
    public const EVENT_BLOCKED = 'pecunia.customer.invoice_blocked';
    public const EVENT_UNBLOCKED = 'pecunia.customer.invoice_unblocked';

    public const TYPE_SENT = 'dunning_sent';
    public const TYPE_COLLECTION = 'dunning_collection';
    public const TYPE_BLOCKED = 'invoice_blocked';
    public const TYPE_UNBLOCKED = 'invoice_unblocked';

    /** Ereignisname → Protokolltyp */
    public const TYPES = [
        self::EVENT_SENT => self::TYPE_SENT,
        self::EVENT_COLLECTION => self::TYPE_COLLECTION,
        self::EVENT_BLOCKED => self::TYPE_BLOCKED,
        self::EVENT_UNBLOCKED => self::TYPE_UNBLOCKED,
    ];

    /** Felder je Ereignis, die in `payload` übernommen werden (wie Pecunia `scalarFields()`) */
    private const FIELDS = [
        self::EVENT_SENT => ['dunningId', 'documentId', 'documentNumber', 'level', 'levelName', 'feeTotal', 'openAmount'],
        self::EVENT_COLLECTION => ['dunningId', 'customerId', 'openAmount'],
        self::EVENT_BLOCKED => ['blockId', 'customerId', 'reason'],
        self::EVENT_UNBLOCKED => ['blockId', 'customerId', 'reason'],
    ];

    /**
     * `getValues()` eines Ereignisses ohne Klassen von Pecunia; fehlt die Methode, leer.
     *
     * @return array<string, mixed>
     */
    public static function values(object $event): array
    {
        if (!method_exists($event, 'getValues')) {
            return [];
        }
        $values = $event->getValues();

        return \is_array($values) ? $values : [];
    }

    /**
     * Protokolleintrag zu einem Pecunia-Ereignis, `null` ohne `orderId` oder bei fremdem Namen.
     *
     * @param array<string, mixed> $values
     *
     * @return array{orderId: string, type: string, key: string|null, message: string, payload: array<string, mixed>}|null
     */
    public static function entry(string $eventName, array $values): ?array
    {
        $type = self::TYPES[$eventName] ?? null;
        $orderId = self::text($values['orderId'] ?? null);
        if ($type === null || $orderId === null) {
            return null;
        }
        $payload = [];
        foreach (self::FIELDS[$eventName] as $field) {
            $payload[$field] = self::value($values[$field] ?? null);
        }
        $key = self::key($eventName, $payload);
        $payload['key'] = $key;

        return [
            'orderId' => strtolower($orderId),
            'type' => $type,
            'key' => $key,
            'message' => self::message($eventName, $payload),
            'payload' => $payload,
        ];
    }

    /**
     * Schlüssel gegen doppelte Einträge (5.10.1): eine Forderung durchläuft mehrere Stufen, jede Stufe einmal. Ohne
     * `dunningId` bzw. `blockId` gibt es keinen Schlüssel (dann wird ohne Prüfung eingetragen).
     *
     * @param array<string, mixed> $payload
     */
    public static function key(string $eventName, array $payload): ?string
    {
        $type = self::TYPES[$eventName] ?? null;
        $dunningId = self::text($payload['dunningId'] ?? null);
        $blockId = self::text($payload['blockId'] ?? null);

        return match ($eventName) {
            self::EVENT_SENT => $dunningId === null ? null : \sprintf('%s:%s:%s', $type, strtolower($dunningId), (string) ($payload['level'] ?? '')),
            self::EVENT_COLLECTION => $dunningId === null ? null : $type . ':' . strtolower($dunningId),
            self::EVENT_BLOCKED, self::EVENT_UNBLOCKED => $blockId === null ? null : $type . ':' . strtolower($blockId),
            default => null,
        };
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function message(string $eventName, array $payload): string
    {
        $reason = self::text($payload['reason'] ?? null);

        switch ($eventName) {
            case self::EVENT_SENT:
                $level = self::text($payload['levelName'] ?? null)
                    ?? (isset($payload['level']) && $payload['level'] !== null ? 'Mahnstufe ' . $payload['level'] : 'Mahnung');
                $text = $level;
                $number = self::text($payload['documentNumber'] ?? null);
                if ($number !== null) {
                    $text .= ' ' . $number;
                }
                $text .= ' versendet';
                if (is_numeric($payload['openAmount'] ?? null)) {
                    $text .= ', offen ' . self::money((float) $payload['openAmount']);
                }
                if (is_numeric($payload['feeTotal'] ?? null) && (float) $payload['feeTotal'] > 0.0) {
                    $text .= ', Gebühr ' . self::money((float) $payload['feeTotal']);
                }

                return $text;
            case self::EVENT_COLLECTION:
                return is_numeric($payload['openAmount'] ?? null)
                    ? 'An Inkasso übergeben, offen ' . self::money((float) $payload['openAmount'])
                    : 'An Inkasso übergeben';
            case self::EVENT_BLOCKED:
                return $reason === null ? 'Rechnungskauf gesperrt' : 'Rechnungskauf gesperrt: ' . $reason;
            case self::EVENT_UNBLOCKED:
                return $reason === null ? 'Rechnungskauf freigegeben' : 'Rechnungskauf freigegeben: ' . $reason;
        }

        return '';
    }

    /**
     * `invoiceBlocked` aus dem letzten Eintrag `invoice_blocked` bzw. `invoice_unblocked` des Kunden (5.10.2);
     * `orderNumber`/`ordoOrderId` = Bestellung bzw. Akte, an der die Sperre steht (nur bei `blocked`).
     *
     * @param array{type: string, payload: array<string, mixed>|null, createdAt: string|null, orderNumber?: string|null, ordoOrderId?: string|null}|null $last
     *
     * @return array{blocked: bool, reason: string|null, since: string|null, orderNumber: string|null, ordoOrderId: string|null}
     */
    public static function invoiceBlocked(?array $last): array
    {
        if ($last === null || $last['type'] !== self::TYPE_BLOCKED) {
            return ['blocked' => false, 'reason' => null, 'since' => null, 'orderNumber' => null, 'ordoOrderId' => null];
        }

        return [
            'blocked' => true,
            'reason' => self::text($last['payload']['reason'] ?? null),
            'since' => self::iso($last['createdAt'] ?? null),
            'orderNumber' => self::text($last['orderNumber'] ?? null),
            'ordoOrderId' => self::text($last['ordoOrderId'] ?? null),
        ];
    }

    /** Betrag in Euro, deutsch formatiert („1.234,50 €“); Pecunia 0.9.0 liefert keine Währung */
    public static function money(float $amount): string
    {
        return number_format($amount, 2, ',', '.') . ' €';
    }

    /** Zeitpunkt aus der Datenbank (UTC, „Y-m-d H:i:s.v“) als ISO 8601 */
    private static function iso(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        try {
            return (new \DateTimeImmutable($value, new \DateTimeZone('UTC')))->format(\DATE_ATOM);
        } catch (\Throwable) {
            return null;
        }
    }

    private static function value(mixed $value): mixed
    {
        return \is_scalar($value) || $value === null ? $value : null;
    }

    private static function text(mixed $value): ?string
    {
        if (!\is_scalar($value)) {
            return null;
        }
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }
}
