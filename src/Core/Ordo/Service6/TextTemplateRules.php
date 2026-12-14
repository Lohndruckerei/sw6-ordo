<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Service6;

/**
 * Pflegbare Textbausteine (E17, Vertrag 1.26, admin-api.md 5.17.3), Regeln ohne Datenbank: Platzhalter, Anrede, Prüfung, Vorgaben.
 * Nur reiner Text für Outlook (`mailto:`); Shopware verschickt damit nichts.
 */
final class TextTemplateRules
{
    public const CONTEXTS = ['order', 'position', 'offer', 'inquiry', 'complaint', 'return'];

    public const LOCALES = ['de-DE', 'en-GB'];

    public const MAX_BODY = 1500;

    public const MAX_LABEL = 80;

    public const MAX_SUBJECT = 200;

    /** Platzhalter => Beschreibung (de) für die Pflegeseite. */
    public const PLACEHOLDERS = [
        'salutation' => 'Anrede („Sehr geehrte Frau Müller“)',
        'name' => 'Firma, sonst Vor- und Nachname',
        'firstName' => 'Vorname',
        'lastName' => 'Nachname',
        'company' => 'Firma',
        'customerNumber' => 'Kundennummer',
        'orderNumber' => 'Bestellnummer',
        'position' => 'Zusatz „ – Pos. 2“',
        'positionNumber' => 'Positionsnummer „10023 - 2“',
        'positionLabel' => 'Produktname der Position',
        'offerNumber' => 'Angebotsnummer',
        'offerValidUntil' => 'Angebot gültig bis',
        'inquiryTopic' => 'Thema der Anfrage',
        'returnNumber' => 'Retourennummer',
        'userName' => 'Ihr Name (angemeldeter Mitarbeiter)',
        'shopName' => 'Name des Shops',
    ];

    /**
     * Anrede ohne Komma. `$salutationKey` = Shopware `salutation.salutation_key` (`mr`, `mrs`, `not_specified`, …).
     */
    public static function salutation(?string $salutationKey, ?string $lastName, string $lang = 'de'): string
    {
        $lastName = trim((string) $lastName);
        $en = $lang === 'en';
        if ($lastName !== '' && $salutationKey === 'mrs') {
            return ($en ? 'Dear Ms ' : 'Sehr geehrte Frau ') . $lastName;
        }
        if ($lastName !== '' && $salutationKey === 'mr') {
            return ($en ? 'Dear Mr ' : 'Sehr geehrter Herr ') . $lastName;
        }

        return $en ? 'Hello' : 'Guten Tag';
    }

    /**
     * Ersetzt `{platzhalter}`: bekannte ohne Wert werden leer, unbekannte bleiben stehen.
     *
     * @param array<string, string|null> $values
     */
    public static function render(string $text, array $values): string
    {
        return (string) preg_replace_callback('/\{([a-zA-Z]+)\}/', static function (array $match) use ($values): string {
            $key = $match[1];
            if (\array_key_exists($key, $values)) {
                return (string) ($values[$key] ?? '');
            }

            return \array_key_exists($key, self::PLACEHOLDERS) ? '' : $match[0];
        }, $text);
    }

    /**
     * Text in der gewünschten Sprache, sonst de-DE, sonst der erste vorhandene.
     *
     * @param array<string, array<string, string|null>> $texts
     *
     * @return array{label: string, subject: string|null, body: string}
     */
    public static function pick(array $texts, string $lang): array
    {
        $locale = $lang === 'en' ? 'en-GB' : 'de-DE';
        $text = $texts[$locale] ?? null;
        if (!\is_array($text) || trim((string) ($text['body'] ?? '')) === '') {
            $text = $texts['de-DE'] ?? (array_values($texts)[0] ?? []);
        }
        $subject = trim((string) ($text['subject'] ?? ''));

        return [
            'label' => (string) ($text['label'] ?? ''),
            'subject' => $subject !== '' ? $subject : null,
            'body' => (string) ($text['body'] ?? ''),
        ];
    }

    /** Passt ein Baustein zum Kontext? Leere Liste = überall. @param list<string>|null $contexts */
    public static function matches(?array $contexts, string $context): bool
    {
        return $contexts === null || $contexts === [] || \in_array($context, $contexts, true);
    }

    /**
     * Prüft und bereinigt die Eingabe der Pflegeseite. Wirft \InvalidArgumentException mit Text für den Benutzer.
     *
     * @param array<string, mixed> $input
     *
     * @return array{technicalName: string, contexts: list<string>, texts: array<string, array{label: string, subject: string|null, body: string}>, active: bool, position: int}
     */
    public static function validate(array $input): array
    {
        $name = strtolower(trim((string) ($input['technicalName'] ?? '')));
        if (!preg_match('/^[a-z0-9_]{2,64}$/', $name)) {
            throw new \InvalidArgumentException('Technischer Name: 2–64 Zeichen, nur a–z, 0–9 und _.');
        }
        $contexts = [];
        foreach ((array) ($input['contexts'] ?? []) as $context) {
            if (!\in_array($context, self::CONTEXTS, true)) {
                throw new \InvalidArgumentException('Unbekannter Bereich: ' . (string) $context);
            }
            $contexts[] = $context;
        }
        $texts = [];
        foreach (self::LOCALES as $locale) {
            $text = $input['texts'][$locale] ?? null;
            if (!\is_array($text)) {
                continue;
            }
            $label = trim((string) ($text['label'] ?? ''));
            $body = str_replace("\r\n", "\n", (string) ($text['body'] ?? ''));
            $subject = trim((string) ($text['subject'] ?? ''));
            if ($label === '' && trim($body) === '' && $subject === '') {
                continue;
            }
            if ($label === '' || trim($body) === '') {
                throw new \InvalidArgumentException(($locale === 'de-DE' ? 'Deutsch' : 'Englisch') . ': Name und Text sind Pflicht.');
            }
            if (mb_strlen($label) > self::MAX_LABEL || mb_strlen($subject) > self::MAX_SUBJECT || mb_strlen($body) > self::MAX_BODY) {
                throw new \InvalidArgumentException('Text zu lang: Name höchstens ' . self::MAX_LABEL . ', Betreff ' . self::MAX_SUBJECT . ', Text ' . self::MAX_BODY . ' Zeichen.');
            }
            if (preg_match('/<[a-z!\/][^>]*>/i', $body) === 1) {
                throw new \InvalidArgumentException('Nur reiner Text, kein HTML.');
            }
            $texts[$locale] = ['label' => $label, 'subject' => $subject !== '' ? $subject : null, 'body' => $body];
        }
        if (!isset($texts['de-DE'])) {
            throw new \InvalidArgumentException('Deutsch: Name und Text sind Pflicht.');
        }

        return [
            'technicalName' => $name,
            'contexts' => array_values(array_unique($contexts)),
            'texts' => $texts,
            'active' => (bool) ($input['active'] ?? true),
            'position' => max(0, min(9999, (int) ($input['position'] ?? 0))),
        ];
    }

    /**
     * Vorgaben (Migration 1795003200): die drei aus 1.25 und die neuen der Stufe 6.
     *
     * @return list<array{technicalName: string, contexts: list<string>, texts: array<string, array{label: string, subject: string|null, body: string}>}>
     */
    public static function defaults(): array
    {
        $t = static fn (string $label, ?string $subject, string $body): array => ['label' => $label, 'subject' => $subject, 'body' => $body];

        return [
            ['technicalName' => 'general', 'contexts' => ['order', 'position'], 'texts' => [
                'de-DE' => $t('Allgemein', null, "{salutation},\n\nzu Ihrer Bestellung {orderNumber}{position}:\n\n\n\nMit freundlichen Grüßen\n{userName}"),
                'en-GB' => $t('General', null, "{salutation},\n\nregarding your order {orderNumber}{position}:\n\n\n\nKind regards\n{userName}"),
            ]],
            ['technicalName' => 'artwork', 'contexts' => ['order', 'position'], 'texts' => [
                'de-DE' => $t('Rückfrage Druckdaten', null, "{salutation},\n\nbei der Prüfung Ihrer Druckdaten zu Bestellung {orderNumber}{position} ist uns Folgendes aufgefallen:\n\n\n\nBitte melden Sie sich kurz bei uns, gern auch telefonisch.\n\nMit freundlichen Grüßen\n{userName}"),
                'en-GB' => $t('Artwork question', null, "{salutation},\n\nwhile checking the artwork for order {orderNumber}{position} we noticed the following:\n\n\n\nPlease get back to us, by phone is fine too.\n\nKind regards\n{userName}"),
            ]],
            ['technicalName' => 'delivery', 'contexts' => ['order', 'position'], 'texts' => [
                'de-DE' => $t('Liefertermin', null, "{salutation},\n\nzum Liefertermin Ihrer Bestellung {orderNumber}{position}:\n\n\n\nMit freundlichen Grüßen\n{userName}"),
                'en-GB' => $t('Delivery date', null, "{salutation},\n\nabout the delivery date of your order {orderNumber}{position}:\n\n\n\nKind regards\n{userName}"),
            ]],
            ['technicalName' => 'data_service', 'contexts' => ['order', 'position'], 'texts' => [
                'de-DE' => $t('Datenservice abstimmen', 'Bestellung {orderNumber}{position}: Anpassung Ihrer Druckdaten', "{salutation},\n\nIhre Druckdaten zu {positionNumber} ({positionLabel}) brauchen eine Anpassung:\n\n\n\nGern übernehmen wir das für Sie als Datenservice. Der Aufwand beträgt etwa … Minuten, das sind … € netto. Sind Sie einverstanden? Eine kurze Antwort oder ein Anruf genügt.\n\nMit freundlichen Grüßen\n{userName}"),
                'en-GB' => $t('Data service', 'Order {orderNumber}{position}: adjusting your artwork', "{salutation},\n\nyour artwork for {positionNumber} ({positionLabel}) needs an adjustment:\n\n\n\nWe are happy to do this for you as a data service. It takes about … minutes, that is … € net. Do you agree? A short reply or a call is enough.\n\nKind regards\n{userName}"),
            ]],
            ['technicalName' => 'offer_follow_up', 'contexts' => ['offer'], 'texts' => [
                'de-DE' => $t('Angebot nachfassen', null, "{salutation},\n\nvor einigen Tagen haben Sie unser Angebot {offerNumber} erhalten; es ist freibleibend gültig bis {offerValidUntil}.\n\nHaben Sie noch Fragen, oder sollen wir etwas anpassen? Wir beraten Sie gern, auch telefonisch.\n\nMit freundlichen Grüßen\n{userName}"),
                'en-GB' => $t('Quotation follow-up', null, "{salutation},\n\na few days ago you received our quotation {offerNumber}; it is valid until {offerValidUntil}.\n\nDo you have any questions, or should we adjust anything? We are happy to help, by phone as well.\n\nKind regards\n{userName}"),
            ]],
            ['technicalName' => 'inquiry_answer', 'contexts' => ['inquiry'], 'texts' => [
                'de-DE' => $t('Antwort auf Anfrage', null, "{salutation},\n\nvielen Dank für Ihre Anfrage zum Thema „{inquiryTopic}“.\n\n\n\nMit freundlichen Grüßen\n{userName}"),
                'en-GB' => $t('Answer to inquiry', null, "{salutation},\n\nthank you for your inquiry about “{inquiryTopic}”.\n\n\n\nKind regards\n{userName}"),
            ]],
            ['technicalName' => 'return_info', 'contexts' => ['return'], 'texts' => [
                'de-DE' => $t('Retoure', 'Ihre Rücksendung {returnNumber}', "{salutation},\n\nzu Ihrer Rücksendung {returnNumber} (Bestellung {orderNumber}):\n\n\n\nMit freundlichen Grüßen\n{userName}"),
                'en-GB' => $t('Return', 'Your return {returnNumber}', "{salutation},\n\nregarding your return {returnNumber} (order {orderNumber}):\n\n\n\nKind regards\n{userName}"),
            ]],
        ];
    }
}
