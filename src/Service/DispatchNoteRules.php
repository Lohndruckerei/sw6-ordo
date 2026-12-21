<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

/**
 * Versandangaben des Kunden an der Bestellung (Gesamttest G-26, Vertrag 1.42, admin-api.md 5.25), ohne Shopware testbar.
 *
 * Gelesen werden nur Custom Fields über ihre Namen, ohne Abhängigkeit vom Partnerportal oder von Vectura:
 * - `ld_partnerportal_reference` (String): Referenz bzw. Bestellnummer des Kunden, z. B. „PO-4711“.
 * - `ld_partnerportal_commission` (`{id, name, reference}`): Kommission der Bestellung; an einer Position hat
 *   `order_line_item.customFields.ld_partnerportal_commission` Vorrang.
 * - `ld_shipping_sender`: Absender-Schnappschuss. `source: "customer"` = neutraler Versand mit dem Kunden als Absender;
 *   `source: "default"` ist der Standardabsender von Vectura und zählt nicht als neutral.
 * - `ld_neutral_shipping` (bool): alter Rückfall für neutralen Versand.
 * - `ld_customer_delivery_note` (Media-ID): Lieferschein des Kunden, „Lieferschein des Kunden beilegen“.
 */
final class DispatchNoteRules
{
    public const FIELD_REFERENCE = 'ld_partnerportal_reference';
    public const FIELD_COMMISSION = 'ld_partnerportal_commission';
    public const FIELD_SENDER = 'ld_shipping_sender';
    public const FIELD_NEUTRAL = 'ld_neutral_shipping';
    public const FIELD_DELIVERY_NOTE = 'ld_customer_delivery_note';

    public const SENDER_KEYS = ['company', 'name', 'street', 'zipcode', 'city', 'countryIso'];
    public const SENDER_DEFAULT = 'default';

    /**
     * @param array<string, mixed>                $orderFields `order.customFields`
     * @param array<string, array<string, mixed>> $itemFields  `order_line_item.customFields` je Positions-ID (hex)
     *
     * @return array{reference: ?string, commission: ?array{name: string, reference: ?string}, positionCommissions: array<string, array{name: string, reference: ?string}>, sender: ?array<string, string>, neutral: bool, deliveryNoteMediaId: ?string}
     */
    public static function summarize(array $orderFields, array $itemFields = []): array
    {
        $commission = self::commission($orderFields[self::FIELD_COMMISSION] ?? null);
        $positions = [];
        foreach ($itemFields as $lineItemId => $fields) {
            $own = self::commission($fields[self::FIELD_COMMISSION] ?? null);
            if ($own !== null && $own !== $commission) {
                $positions[strtolower((string) $lineItemId)] = $own;
            }
        }
        $sender = self::sender($orderFields[self::FIELD_SENDER] ?? null);
        $mediaId = $orderFields[self::FIELD_DELIVERY_NOTE] ?? null;

        return [
            'reference' => self::text($orderFields[self::FIELD_REFERENCE] ?? null),
            'commission' => $commission,
            'positionCommissions' => $positions,
            'sender' => $sender,
            'neutral' => $sender !== null || ($orderFields[self::FIELD_NEUTRAL] ?? false) === true,
            'deliveryNoteMediaId' => \is_string($mediaId) && preg_match('/^[0-9a-f]{32}$/i', $mediaId) === 1 ? strtolower($mediaId) : null,
        ];
    }

    /** Leer: nichts davon gesetzt, die Akte zeigt dann keine Karte. */
    public static function isEmpty(array $summary): bool
    {
        return $summary['reference'] === null && $summary['commission'] === null && $summary['positionCommissions'] === []
            && $summary['neutral'] === false && $summary['deliveryNoteMediaId'] === null;
    }

    /** @return array{name: string, reference: ?string}|null */
    public static function commission(mixed $value): ?array
    {
        if (!\is_array($value)) {
            return null;
        }
        $name = self::text($value['name'] ?? null);
        $reference = self::text($value['reference'] ?? null);
        if ($name === null && $reference === null) {
            return null;
        }

        return ['name' => $name ?? $reference ?? '', 'reference' => $name !== null ? $reference : null];
    }

    /**
     * Absender des neutralen Versands; `null` ohne Schnappschuss oder beim Standardabsender (`source: "default"`).
     *
     * @return array<string, string>|null
     */
    public static function sender(mixed $value): ?array
    {
        if (!\is_array($value) || ($value['source'] ?? null) === self::SENDER_DEFAULT) {
            return null;
        }
        $sender = [];
        foreach (self::SENDER_KEYS as $key) {
            $text = self::text($value[$key] ?? null);
            if ($text !== null) {
                $sender[$key] = $text;
            }
        }

        return $sender === [] ? null : $sender;
    }

    /** Dateiname für Content-Disposition: Titel, sonst Shopware-Dateiname; nur sichere Zeichen. */
    public static function fileName(?string $title, ?string $fileName, ?string $extension): string
    {
        $name = trim((string) $title) !== '' ? trim((string) $title) : trim((string) $fileName) . ($extension ? '.' . $extension : '');
        $name = preg_replace('/[^\p{L}\p{N}._ -]+/u', '_', $name) ?? '';

        return trim($name, ' ._') !== '' ? $name : 'lieferschein.pdf';
    }

    private static function text(mixed $value): ?string
    {
        if (!\is_string($value) && !\is_int($value)) {
            return null;
        }
        $text = trim((string) $value);

        return $text === '' ? null : mb_substr($text, 0, 255);
    }
}
