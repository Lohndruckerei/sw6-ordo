<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

/**
 * Angebote (Vertrag admin-api.md 1.15, 5.9, KONZEPT E23) – reine Regeln ohne Shopware, damit sie ohne Shop prüfbar sind.
 *
 * Grundlage ist immer der **serverseitig gerechnete Warenkorb** (Preise rechnet Mensura im Warenkorb für die Kundengruppe
 * der Sitzung). Hier kommen nur schon gerechnete Zeilen an (`line`): Bezeichnung, Produkt, Menge, netto, Steuern je Satz und
 * – bei Mensura-Positionen – deren Payload `ldMensura`. Aus dem Payload werden nur Anzeigewerte und die Konfiguration
 * übernommen, nie `purchasePrices` oder andere Felder (kein EK).
 *
 * Zeile (`line`): {id, label, productId, productNumber, quantity, net, taxes[{rate, amount}], mensura: array|null,
 * deliveryDate: ?string}
 */
final class OfferRules
{
    public const DEFAULT_VALID_DAYS = 14;
    public const RATE_LIMIT = 10;

    public const STATUS_CREATED = 'created';
    public const STATUS_SENT = 'sent';
    public const STATUS_OPENED = 'opened';
    public const STATUS_ORDERED = 'ordered';
    public const STATUS_EXPIRED = 'expired';
    /** Stufe 6 (Vertrag 1.26, 5.17.2): erledigt ohne Bestellung, mit Grund. */
    public const STATUS_CLOSED = 'closed';
    public const STATUSES = [self::STATUS_CREATED, self::STATUS_SENT, self::STATUS_OPENED, self::STATUS_ORDERED, self::STATUS_EXPIRED, self::STATUS_CLOSED];

    public const SOURCE_CART = 'cart';
    public const SOURCE_CONFIGURATION = 'configuration';

    /** Payload-Schlüssel an wiederhergestellten Warenkorbpositionen (übersteht Anmelden und Zusammenführen der Warenkörbe) */
    public const PAYLOAD_KEY = 'ldOrdoOffer';

    private const TEXTS = [
        'de' => [
            'offer.title' => 'Angebot',
            'offer.number' => 'Angebotsnummer',
            'offer.date' => 'Datum',
            'offer.valid_until' => 'Gültig bis',
            'offer.customer_number' => 'Kundennummer',
            'offer.position' => 'Pos.',
            'offer.description' => 'Beschreibung',
            'offer.total' => 'Gesamt netto',
            'offer.material' => 'Material',
            'offer.format' => 'Format',
            'offer.quantity' => 'Menge',
            'offer.quantity_motifs' => '{motifs} Motive × {perMotif} Stk = {quantity} Stk',
            'offer.piece' => 'Stk',
            'offer.area' => 'Gesamtfläche',
            'offer.delivery' => 'Lieferzeit',
            'offer.delivery_date' => 'voraussichtlich {date}',
            'offer.sum_net' => 'Summe netto',
            'offer.tax' => 'zzgl. {rate} % MwSt.',
            'offer.sum_gross' => 'Summe brutto',
            'offer.filename' => 'Angebot-{number}.pdf',
            'offer.plus_tax' => 'Alle Preise netto zzgl. MwSt.',
            'offer.plus_costs' => 'Zzgl. Lieferkosten und Kosten für die gewählte Zahlungsart (z. B. Finanzierungszuschlag, Transaktionsgebühren).',
            'offer.non_binding' => 'Freibleibend, gültig bis {date}.',
            'offer.note.reference' => 'Referenz',
            'offer.note.panelization' => 'Kommentar zur Teilung',
            'offer.empty' => 'Der Warenkorb ist leer – für ein Angebot bitte zuerst Artikel hinzufügen.',
            'offer.invalid_configuration' => 'Die Konfiguration ist nicht gültig, es wurde kein Angebot erstellt.',
            'offer.email_required' => 'Bitte geben Sie Ihre E-Mail-Adresse an, damit wir Ihnen das Angebot senden können.',
            'offer.email_invalid' => 'Die E-Mail-Adresse ist nicht gültig.',
            'offer.rate_limited' => 'Sie haben in der letzten Stunde schon {limit} Angebote angefordert. Bitte versuchen Sie es später noch einmal.',
            'offer.not_found' => 'Dieses Angebot wurde nicht gefunden.',
            'offer.disabled' => 'Angebote sind zurzeit nicht verfügbar.',
            'offer.restored' => 'Angebot {number} wurde in den Warenkorb übernommen.',
            'offer.price_changed' => 'Die Preise im Warenkorb weichen vom Angebot {number} ab (Angebot {offer}, jetzt {cart} netto). Maßgeblich sind die Preise im Warenkorb, z. B. weil Wiederverkäufer-Preise nur angemeldet gelten.',
            'offer.expired' => 'Das Angebot {number} ist seit {date} abgelaufen. Der Warenkorb rechnet mit den aktuellen Preisen.',
            'offer.items_dropped' => '{count} Position(en) aus dem Angebot sind nicht mehr bestellbar und fehlen im Warenkorb.',
        ],
        'en' => [
            'offer.title' => 'Quotation',
            'offer.number' => 'Quotation number',
            'offer.date' => 'Date',
            'offer.valid_until' => 'Valid until',
            'offer.customer_number' => 'Customer number',
            'offer.position' => 'Pos.',
            'offer.description' => 'Description',
            'offer.total' => 'Total net',
            'offer.material' => 'Material',
            'offer.format' => 'Size',
            'offer.quantity' => 'Quantity',
            'offer.quantity_motifs' => '{motifs} motifs × {perMotif} pcs = {quantity} pcs',
            'offer.piece' => 'pcs',
            'offer.area' => 'Total area',
            'offer.delivery' => 'Delivery time',
            'offer.delivery_date' => 'expected {date}',
            'offer.sum_net' => 'Total net',
            'offer.tax' => 'plus {rate} % VAT',
            'offer.sum_gross' => 'Total gross',
            'offer.filename' => 'Quotation-{number}.pdf',
            'offer.plus_tax' => 'All prices net plus VAT.',
            'offer.plus_costs' => 'Plus delivery costs and costs of the chosen payment method (e.g. financing surcharge, transaction fees).',
            'offer.non_binding' => 'Subject to change, valid until {date}.',
            'offer.note.reference' => 'Reference',
            'offer.note.panelization' => 'Comment on splitting',
            'offer.empty' => 'The cart is empty – please add items before requesting a quotation.',
            'offer.invalid_configuration' => 'The configuration is not valid, no quotation was created.',
            'offer.email_required' => 'Please enter your email address so that we can send you the quotation.',
            'offer.email_invalid' => 'The email address is not valid.',
            'offer.rate_limited' => 'You have already requested {limit} quotations in the last hour. Please try again later.',
            'offer.not_found' => 'This quotation was not found.',
            'offer.disabled' => 'Quotations are currently not available.',
            'offer.restored' => 'Quotation {number} has been added to the cart.',
            'offer.price_changed' => 'The prices in the cart differ from quotation {number} (quotation {offer}, now {cart} net). The cart prices apply, e.g. because reseller prices are only available when logged in.',
            'offer.expired' => 'Quotation {number} expired on {date}. The cart uses the current prices.',
            'offer.items_dropped' => '{count} item(s) of the quotation can no longer be ordered and are missing in the cart.',
        ],
    ];

    public static function language(?string $locale): string
    {
        return str_starts_with(strtolower((string) $locale), 'en') ? 'en' : 'de';
    }

    /** @param array<string, string|int|float> $params */
    public static function text(string $key, string $lang, array $params = []): string
    {
        $text = self::TEXTS[$lang][$key] ?? self::TEXTS['de'][$key] ?? $key;
        foreach ($params as $name => $value) {
            $text = str_replace('{' . $name . '}', (string) $value, $text);
        }

        return $text;
    }

    public static function number(float|int $value, string $lang, int $decimals = 0): string
    {
        return $lang === 'en' ? number_format((float) $value, $decimals, '.', ',') : number_format((float) $value, $decimals, ',', '.');
    }

    public static function money(float $amount, string $currency, string $lang): string
    {
        if ($currency === 'EUR') {
            return $lang === 'en' ? '€' . self::number($amount, $lang, 2) : self::number($amount, $lang, 2) . ' €';
        }

        return self::number($amount, $lang, 2) . ' ' . $currency;
    }

    public static function date(?string $ymd, string $lang): string
    {
        if ($ymd === null || $ymd === '') {
            return '';
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', substr($ymd, 0, 10));
        if ($date === false) {
            return $ymd;
        }

        return $date->format($lang === 'en' ? 'd/m/Y' : 'd.m.Y');
    }

    public static function validUntil(\DateTimeImmutable $date, ?int $validDays): string
    {
        $days = $validDays !== null && $validDays > 0 ? $validDays : self::DEFAULT_VALID_DAYS;

        return $date->setTime(0, 0)->modify(\sprintf('+%d days', $days))->format('Y-m-d');
    }

    public static function normalizeEmail(mixed $email): ?string
    {
        if (!\is_string($email)) {
            return null;
        }
        $email = trim($email);

        return $email === '' ? null : mb_strtolower($email);
    }

    public static function validEmail(?string $email): bool
    {
        return $email !== null && mb_strlen($email) <= 255 && filter_var($email, \FILTER_VALIDATE_EMAIL) !== false;
    }

    /** true = Anfrage ablehnen (höchstens RATE_LIMIT Angebote je Stunde je Sitzung und je Mail-Adresse) */
    public static function rateLimited(int $lastHourBySession, int $lastHourByEmail, int $limit = self::RATE_LIMIT): bool
    {
        return $lastHourBySession >= $limit || $lastHourByEmail >= $limit;
    }

    /** Sitzungsschlüssel für die Begrenzung: Hash des Kontext-Tokens (das Token selbst wird nie gespeichert). */
    public static function sessionKey(string $contextToken): string
    {
        return hash('sha256', 'ld_ordo_offer|' . $contextToken);
    }

    public static function deepLinkCode(): string
    {
        return bin2hex(random_bytes(16));
    }

    public static function validCode(string $code): bool
    {
        return preg_match('/^[0-9a-f]{32}$/', $code) === 1;
    }

    /** Status für die Anzeige: offen und abgelaufen = `expired` (bestellt bleibt bestellt). */
    public static function effectiveStatus(string $status, string $validUntil, string $today): string
    {
        if ($status === self::STATUS_ORDERED || $status === self::STATUS_CLOSED) {
            return $status;
        }

        return substr($validUntil, 0, 10) < $today ? self::STATUS_EXPIRED : $status;
    }

    public static function expired(string $validUntil, string $today): bool
    {
        return substr($validUntil, 0, 10) < $today;
    }

    /** Preis weicht ab, wenn netto auf den Cent verschieden. */
    public static function priceChanged(float $offerNet, float $cartNet): bool
    {
        return (int) round($offerNet * 100) !== (int) round($cartNet * 100);
    }

    /**
     * Wiederherstellbare Angaben einer Zeile: nur Produkt, Menge und die Mensura-Konfiguration (Mensura rechnet den Rest im
     * Warenkorb neu); Zeilen ohne Produkt sind nicht wiederherstellbar (null).
     *
     * @param array<string, mixed> $line
     *
     * @return array{productId: string, quantity: int, configuration: array<string, mixed>|null}|null
     */
    public static function restoreData(array $line): ?array
    {
        $productId = $line['productId'] ?? null;
        if (!\is_string($productId) || $productId === '') {
            return null;
        }
        $configuration = $line['mensura']['configuration'] ?? null;

        return [
            'productId' => $productId,
            'quantity' => max(1, (int) ($line['quantity'] ?? 1)),
            'configuration' => \is_array($configuration) ? $configuration : null,
        ];
    }

    /**
     * Inhalt des Angebots (Vertrag 5.9.1, Felder wie Mensura offer.schema.json).
     *
     * @param list<array<string, mixed>> $lines
     * @param array{number: string, date: string, validUntil: string, language: string, currency: string, customer: array<string, mixed>|null} $meta
     *
     * @return array<string, mixed>
     */
    public static function build(array $lines, array $meta): array
    {
        $lang = self::language($meta['language']);
        $positions = [];
        foreach (array_values($lines) as $index => $line) {
            $positions[] = self::position($line, $index + 1, $lang);
        }
        $totals = self::totals($lines);

        return [
            'apiVersion' => 1,
            'number' => $meta['number'],
            'date' => $meta['date'],
            'validUntil' => $meta['validUntil'],
            'language' => $meta['language'],
            'currency' => $meta['currency'],
            'customer' => $meta['customer'],
            'positions' => $positions,
            'totals' => $totals,
            'notices' => [
                ['code' => 'offer.plus_tax', 'message' => self::text('offer.plus_tax', $lang)],
                ['code' => 'offer.plus_costs', 'message' => self::text('offer.plus_costs', $lang)],
                ['code' => 'offer.non_binding', 'message' => self::text('offer.non_binding', $lang, ['date' => self::date($meta['validUntil'], $lang)])],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $line
     *
     * @return array<string, mixed>
     */
    public static function position(array $line, int $number, string $lang): array
    {
        $mensura = \is_array($line['mensura'] ?? null) ? $line['mensura'] : null;
        $position = [
            'position' => $number,
            'product' => [
                'id' => (string) ($line['productId'] ?? ''),
                'productNumber' => (string) ($line['productNumber'] ?? ''),
                'name' => (string) ($line['label'] ?? ''),
            ],
            'quantity' => max(1, (int) ($line['quantity'] ?? 1)),
            'total' => round((float) ($line['net'] ?? 0), 2),
            'material' => null,
            'format' => null,
            'motifs' => null,
            'perMotif' => null,
            'area' => null,
            'options' => [],
            'delivery' => null,
            'notes' => [],
            'configuration' => null,
        ];
        if ($mensura === null) {
            return $position;
        }

        $configuration = \is_array($mensura['configuration'] ?? null) ? $mensura['configuration'] : [];
        $options = [];
        foreach (\is_array($mensura['options'] ?? null) ? $mensura['options'] : [] as $option) {
            if (!\is_array($option) || !isset($option['group'], $option['value'])) {
                continue;
            }
            $entry = [
                'group' => (string) $option['group'],
                'groupName' => (string) ($option['groupName'] ?? $option['group']),
                'value' => (string) $option['value'],
                'valueName' => (string) ($option['valueName'] ?? $option['value']),
            ];
            if (isset($option['input']) && \is_scalar($option['input']) && (string) $option['input'] !== '') {
                $entry['input'] = (string) $option['input'];
            }
            $options[] = $entry;
        }
        $notes = [];
        $reference = trim((string) ($mensura['reference'] ?? $configuration['reference'] ?? ''));
        if ($reference !== '') {
            $notes[] = ['type' => 'reference', 'label' => self::text('offer.note.reference', $lang), 'text' => $reference];
        }
        $comment = trim((string) ($configuration['panelization']['comment'] ?? ''));
        if ($comment !== '') {
            $notes[] = ['type' => 'panelization', 'label' => self::text('offer.note.panelization', $lang), 'text' => $comment];
        }
        $delivery = \is_string($mensura['delivery'] ?? null) ? $mensura['delivery'] : null;
        // Anzeigename der Lieferzeit: aus options[] der Liefergruppe (Eintrag mit dem Wert aus `delivery`), sonst null
        $deliveryName = null;
        foreach ($options as $option) {
            if ($delivery !== null && $option['value'] === $delivery) {
                $deliveryName = $option['valueName'];
                break;
            }
        }
        $area = \is_array($mensura['area'] ?? null) ? $mensura['area'] : [];
        $number = static fn (mixed $v): ?float => is_numeric($v) ? round((float) $v, 4) : null;

        return array_merge($position, [
            'material' => [
                'id' => (string) ($mensura['material']['id'] ?? ''),
                'key' => isset($mensura['material']['key']) && \is_string($mensura['material']['key']) ? $mensura['material']['key'] : null,
                'name' => (string) ($mensura['material']['name'] ?? ''),
            ],
            'format' => [
                'width' => (int) ($mensura['format']['width'] ?? 0),
                'height' => (int) ($mensura['format']['height'] ?? 0),
                'rotated' => (bool) ($mensura['format']['rotated'] ?? false),
            ],
            'motifs' => max(1, (int) ($mensura['motifs'] ?? 1)),
            'perMotif' => max(1, (int) ($mensura['perMotif'] ?? 1)),
            'area' => $area !== [] ? ['piece' => $number($area['piece'] ?? null), 'total' => $number($area['total'] ?? null), 'billed' => $number($area['billed'] ?? null)] : null,
            'options' => $options,
            'delivery' => $delivery !== null || isset($line['deliveryDate']) ? [
                'value' => $delivery ?? '',
                'name' => $deliveryName,
                'date' => isset($line['deliveryDate']) && \is_string($line['deliveryDate']) ? substr($line['deliveryDate'], 0, 10) : null,
            ] : null,
            'notes' => $notes,
            'configuration' => $configuration !== [] ? $configuration : null,
        ]);
    }

    /**
     * Summen: netto aus den Zeilen, MwSt. je Satz (aus den Steuern des Warenkorbs), brutto = netto + MwSt.
     *
     * @param list<array<string, mixed>> $lines
     *
     * @return array{net: float, taxes: list<array{rate: float, amount: float}>, gross: float}
     */
    public static function totals(array $lines): array
    {
        $net = 0.0;
        $taxes = [];
        foreach ($lines as $line) {
            $net += (float) ($line['net'] ?? 0);
            foreach (\is_array($line['taxes'] ?? null) ? $line['taxes'] : [] as $tax) {
                $rate = (float) ($tax['rate'] ?? 0);
                $key = (string) $rate;
                $taxes[$key] ??= ['rate' => $rate, 'amount' => 0.0];
                $taxes[$key]['amount'] += (float) ($tax['amount'] ?? 0);
            }
        }
        ksort($taxes, \SORT_NUMERIC);
        $taxes = array_values(array_map(static fn (array $t) => ['rate' => $t['rate'], 'amount' => round($t['amount'], 2)], $taxes));
        $net = round($net, 2);

        return ['net' => $net, 'taxes' => $taxes, 'gross' => round($net + array_sum(array_column($taxes, 'amount')), 2)];
    }

    /**
     * Netto und Steuern einer Warenkorbzeile aus Gesamtpreis und Steuern (Brutto-Kontext: netto = Gesamt − Steuern).
     *
     * @param list<array{rate: float, amount: float}> $taxes
     */
    public static function net(float $totalPrice, array $taxes, bool $grossState): float
    {
        return round($grossState ? $totalPrice - array_sum(array_column($taxes, 'amount')) : $totalPrice, 2);
    }

    /**
     * Fertig formatierte Texte für die PDF-Vorlage (die Vorlage rechnet und übersetzt nichts).
     *
     * @param array<string, mixed> $offer
     *
     * @return array<string, mixed>
     */
    public static function view(array $offer): array
    {
        $lang = self::language((string) $offer['language']);
        $money = static fn (float $amount): string => self::money($amount, (string) $offer['currency'], $lang);

        $positions = [];
        foreach ($offer['positions'] as $position) {
            $rows = [];
            if ($position['material'] !== null) {
                $rows[] = [self::text('offer.material', $lang), $position['material']['name']];
            }
            if ($position['format'] !== null && $position['format']['width'] > 0) {
                $format = self::number($position['format']['width'], $lang) . ' × ' . self::number($position['format']['height'], $lang) . ' mm';
                $rows[] = [self::text('offer.format', $lang), $format];
            }
            $rows[] = [self::text('offer.quantity', $lang), ($position['motifs'] ?? 1) > 1
                ? self::text('offer.quantity_motifs', $lang, ['motifs' => $position['motifs'], 'perMotif' => $position['perMotif'], 'quantity' => self::number($position['quantity'], $lang)])
                : self::number($position['quantity'], $lang) . ' ' . self::text('offer.piece', $lang)];
            if (($position['area']['total'] ?? null) !== null) {
                $rows[] = [self::text('offer.area', $lang), self::number((float) $position['area']['total'], $lang, 2) . ' m²'];
            }
            foreach ($position['options'] as $option) {
                if ($position['delivery'] !== null && $option['value'] === $position['delivery']['value']) {
                    continue; // steht unter „Lieferzeit“
                }
                $rows[] = [$option['groupName'], $option['valueName'] . (isset($option['input']) ? ': ' . $option['input'] : '')];
            }
            if ($position['delivery'] !== null) {
                $parts = array_filter([
                    $position['delivery']['name'],
                    $position['delivery']['date'] !== null ? self::text('offer.delivery_date', $lang, ['date' => self::date($position['delivery']['date'], $lang)]) : null,
                ]);
                if ($parts !== []) {
                    $rows[] = [self::text('offer.delivery', $lang), implode(', ', $parts)];
                }
            }
            foreach ($position['notes'] as $note) {
                $rows[] = [$note['label'], $note['text']];
            }
            $positions[] = [
                'position' => $position['position'],
                'title' => $position['product']['name'],
                'productNumber' => $position['product']['productNumber'],
                'rows' => $rows,
                'total' => $money((float) $position['total']),
            ];
        }

        return [
            'lang' => $lang,
            'title' => self::text('offer.title', $lang),
            'number' => $offer['number'],
            'meta' => array_values(array_filter([
                [self::text('offer.number', $lang), $offer['number']],
                [self::text('offer.date', $lang), self::date($offer['date'], $lang)],
                [self::text('offer.valid_until', $lang), self::date($offer['validUntil'], $lang)],
                $offer['customer'] !== null && ($offer['customer']['customerNumber'] ?? '') !== '' ? [self::text('offer.customer_number', $lang), $offer['customer']['customerNumber']] : null,
            ])),
            'customer' => $offer['customer'],
            'head' => [self::text('offer.position', $lang), self::text('offer.description', $lang), self::text('offer.total', $lang)],
            'positions' => $positions,
            'totals' => array_merge(
                [[self::text('offer.sum_net', $lang), $money((float) $offer['totals']['net'])]],
                array_map(static fn (array $tax) => [self::text('offer.tax', $lang, ['rate' => self::number((float) $tax['rate'], $lang, fmod((float) $tax['rate'], 1.0) === 0.0 ? 0 : 1)]), $money((float) $tax['amount'])], $offer['totals']['taxes']),
                [[self::text('offer.sum_gross', $lang), $money((float) $offer['totals']['gross'])]],
            ),
            'notices' => array_column($offer['notices'], 'message'),
        ];
    }

    /** Dateiname in der Sprache des Angebots, z. B. „Angebot-AN-10000.pdf“. */
    public static function filename(string $number, string $language): string
    {
        return self::text('offer.filename', self::language($language), ['number' => (string) preg_replace('/[^A-Za-z0-9_-]/', '_', $number)]);
    }

    /**
     * Verlaufseintrag (Vertrag 5.9.4 „Verlauf“).
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    public static function historyEntry(string $type, \DateTimeInterface $at, ?string $by, array $data = []): array
    {
        return ['type' => $type, 'at' => $at->format(\DATE_ATOM), 'by' => $by] + ($data !== [] ? ['data' => $data] : []);
    }

    /**
     * Angebot für Kunden (Store-API, Seite hinter dem Link): ohne Kundendaten bei Gästen, ohne Mail-Adresse und interne Felder.
     *
     * @param array<string, mixed> $content
     *
     * @return array<string, mixed>
     */
    public static function customerView(array $content, string $status, string $today, string $deepLink): array
    {
        $view = $content;
        $view['status'] = self::effectiveStatus($status, (string) $content['validUntil'], $today);
        $view['expired'] = self::expired((string) $content['validUntil'], $today);
        $view['deepLink'] = $deepLink;

        return $view;
    }
}
