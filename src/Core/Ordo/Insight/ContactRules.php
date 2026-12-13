<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Insight;

/**
 * Persönliche Kommunikation (E17, Vertrag 1.25, 5.16.3), Regeln ohne Datenbank: Nummer zum Wählen, Betreff, Textbausteine.
 * Routine-Mails bleiben Shopware-Flows; hier entsteht nur der Vorschlag für Outlook (`mailto:`) und Starface (`tel:`).
 */
final class ContactRules
{
    /** `mailto:` bleibt darunter (Outlook und Browser schneiden lange Adressen ab). */
    public const MAILTO_MAX = 1800;

    public const CHANNELS = ['mail', 'call'];

    /** Feste Textbausteine in 1.25 (Stufe 6 macht sie pflegbar); nur reiner Text, Platzhalter {name}, {orderNumber}, {position}. */
    public const TEMPLATES = [
        'general' => [
            'de' => ['Allgemein', "Guten Tag {name},\n\nzu Ihrer Bestellung {orderNumber}{position}:\n\n\n\nMit freundlichen Grüßen"],
            'en' => ['General', "Dear {name},\n\nregarding your order {orderNumber}{position}:\n\n\n\nKind regards"],
        ],
        'artwork' => [
            'de' => ['Rückfrage Druckdaten', "Guten Tag {name},\n\nbei der Prüfung Ihrer Druckdaten zu Bestellung {orderNumber}{position} ist uns Folgendes aufgefallen:\n\n\n\nBitte melden Sie sich kurz bei uns, gern auch telefonisch.\n\nMit freundlichen Grüßen"],
            'en' => ['Artwork question', "Dear {name},\n\nwhile checking the artwork for order {orderNumber}{position} we noticed the following:\n\n\n\nPlease get back to us, by phone is fine too.\n\nKind regards"],
        ],
        'delivery' => [
            'de' => ['Liefertermin', "Guten Tag {name},\n\nzum Liefertermin Ihrer Bestellung {orderNumber}{position}:\n\n\n\nMit freundlichen Grüßen"],
            'en' => ['Delivery date', "Dear {name},\n\nabout the delivery date of your order {orderNumber}{position}:\n\n\n\nKind regards"],
        ],
    ];

    /**
     * Nummer für `tel:`: nur Ziffern, führendes `+` bleibt, aus `00` wird `+`; zu kurz (< 5 Ziffern) → null.
     * Nationale Nummern („0711 …“) bleiben national, Starface wählt sie wie am Telefon.
     */
    public static function dialNumber(?string $phone): ?string
    {
        $phone = trim((string) $phone);
        if ($phone === '') {
            return null;
        }
        $plus = str_starts_with($phone, '+');
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (!$plus && str_starts_with($digits, '00')) {
            $plus = true;
            $digits = substr($digits, 2);
        }
        if (\strlen($digits) < 5) {
            return null;
        }

        return ($plus ? '+' : '') . $digits;
    }

    /** „Bestellung 10023“ bzw. „Bestellung 10023 – Pos. 2“ (en: „Order 10023 – item 2“). */
    public static function subject(string $orderNumber, ?int $positionIndex, string $lang = 'de'): string
    {
        $en = $lang === 'en';

        return ($en ? 'Order ' : 'Bestellung ') . $orderNumber . self::positionSuffix($positionIndex, $lang);
    }

    public static function positionSuffix(?int $positionIndex, string $lang = 'de'): string
    {
        return $positionIndex !== null && $positionIndex >= 1 ? ($lang === 'en' ? ' – item ' : ' – Pos. ') . $positionIndex : '';
    }

    /** Sprache für Betreff und Bausteine aus dem Locale-Code der Bestellung („de-DE“ → de, alles andere → en). */
    public static function lang(?string $localeCode): string
    {
        return $localeCode === null || $localeCode === '' || str_starts_with(strtolower($localeCode), 'de') ? 'de' : 'en';
    }

    /**
     * Textbausteine mit ersetzten Platzhaltern.
     *
     * @return list<array{key: string, label: string, body: string}>
     */
    public static function templates(string $lang, string $name, string $orderNumber, ?int $positionIndex): array
    {
        $result = [];
        foreach (self::TEMPLATES as $key => $texts) {
            [$label, $body] = $texts[$lang] ?? $texts['de'];
            $result[] = ['key' => $key, 'label' => $label, 'body' => strtr($body, [
                '{name}' => $name,
                '{orderNumber}' => $orderNumber,
                '{position}' => self::positionSuffix($positionIndex, $lang),
            ])];
        }

        return $result;
    }

    /** Anrede: Firma, sonst „Vorname Nachname“, sonst leer. */
    public static function name(?string $company, ?string $firstName, ?string $lastName): string
    {
        $company = trim((string) $company);
        if ($company !== '') {
            return $company;
        }

        return trim(trim((string) $firstName) . ' ' . trim((string) $lastName));
    }

    /**
     * `mailto:`-Adresse; ist sie mit Text zu lang, ohne Text (5.16.3). Leerzeichen als %20 (Outlook zeigt „+“ sonst wörtlich).
     */
    public static function mailto(string $email, string $subject, ?string $body = null): string
    {
        $base = 'mailto:' . $email . '?subject=' . rawurlencode($subject);
        if ($body === null || $body === '') {
            return $base;
        }
        $full = $base . '&body=' . rawurlencode(str_replace(["\r\n", "\n"], "\r\n", $body));

        return \strlen($full) <= self::MAILTO_MAX ? $full : $base;
    }
}
