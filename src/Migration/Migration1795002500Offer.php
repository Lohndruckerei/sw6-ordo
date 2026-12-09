<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Migration\Traits\ImportTranslationsTrait;
use Shopware\Core\Migration\Traits\Translations;

/**
 * Angebote (Vertrag admin-api.md 1.15, 5.9, KONZEPT E23): Tabelle `ld_ordo_offer`, Nummernkreis `ld_ordo_offer`
 * (Muster `AN-{n}`, Start 10000) und Mail-Vorlage `ld_ordo_offer` (de-DE/en-GB, PDF im Anhang, Link zum gespeicherten
 * Warenkorb). Vorhandenes bleibt unverändert (Anpassungen im Admin bleiben).
 */
class Migration1795002500Offer extends MigrationStep
{
    use ImportTranslationsTrait;

    public const NUMBER_RANGE = 'ld_ordo_offer';
    public const MAIL_TYPE = 'ld_ordo_offer';

    public function getCreationTimestamp(): int
    {
        return 1795002500;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_ordo_offer` (
    `id` BINARY(16) NOT NULL,
    `number` VARCHAR(64) NOT NULL,
    `offer_date` DATE NOT NULL,
    `valid_until` DATE NOT NULL,
    `sales_channel_id` BINARY(16) NOT NULL,
    `language_id` BINARY(16) NOT NULL,
    `currency_id` BINARY(16) NOT NULL,
    `customer_id` BINARY(16) NULL,
    `customer_group_id` BINARY(16) NULL,
    `email` VARCHAR(255) NULL,
    `source` VARCHAR(16) NOT NULL,
    `status` VARCHAR(16) NOT NULL,
    `positions` JSON NOT NULL,
    `totals` JSON NOT NULL,
    `content` JSON NOT NULL,
    `line_items` JSON NOT NULL,
    `net_total` DOUBLE NOT NULL,
    `gross_total` DOUBLE NOT NULL,
    `deep_link_code` VARCHAR(32) NOT NULL,
    `session_key` VARCHAR(64) NULL,
    `pdf_path` VARCHAR(255) NULL,
    `order_id` BINARY(16) NULL,
    `history` JSON NULL,
    `sent_at` DATETIME(3) NULL,
    `opened_at` DATETIME(3) NULL,
    `ordered_at` DATETIME(3) NULL,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq.ld_ordo_offer.number` (`number`),
    UNIQUE KEY `uniq.ld_ordo_offer.deep_link_code` (`deep_link_code`),
    KEY `idx.ld_ordo_offer.customer` (`customer_id`),
    KEY `idx.ld_ordo_offer.email` (`email`, `created_at`),
    KEY `idx.ld_ordo_offer.session` (`session_key`, `created_at`),
    KEY `idx.ld_ordo_offer.order` (`order_id`),
    CONSTRAINT `json.ld_ordo_offer.positions` CHECK (JSON_VALID(`positions`)),
    CONSTRAINT `json.ld_ordo_offer.totals` CHECK (JSON_VALID(`totals`)),
    CONSTRAINT `json.ld_ordo_offer.content` CHECK (JSON_VALID(`content`)),
    CONSTRAINT `json.ld_ordo_offer.line_items` CHECK (JSON_VALID(`line_items`)),
    CONSTRAINT `json.ld_ordo_offer.history` CHECK (JSON_VALID(`history`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);

        $now = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.v');
        $this->numberRange($connection, $now);
        $this->mailTemplate($connection, $now);
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    private function numberRange(Connection $connection, string $now): void
    {
        $typeId = $connection->fetchOne('SELECT `id` FROM `number_range_type` WHERE `technical_name` = :name', ['name' => self::NUMBER_RANGE]);
        if ($typeId !== false) {
            return;
        }
        $typeId = Uuid::randomBytes();
        $connection->insert('number_range_type', ['id' => $typeId, 'technical_name' => self::NUMBER_RANGE, 'global' => 0, 'created_at' => $now]);
        $this->importTranslation('number_range_type_translation', new Translations(
            ['number_range_type_id' => $typeId, 'type_name' => 'Angebot (Ordo)'],
            ['number_range_type_id' => $typeId, 'type_name' => 'Quotation (Ordo)'],
        ), $connection);
        $rangeId = Uuid::randomBytes();
        $connection->insert('number_range', ['id' => $rangeId, 'type_id' => $typeId, 'global' => 1, 'pattern' => 'AN-{n}', 'start' => 10000, 'created_at' => $now]);
        $this->importTranslation('number_range_translation', new Translations(
            ['number_range_id' => $rangeId, 'name' => 'Angebote'],
            ['number_range_id' => $rangeId, 'name' => 'Quotations'],
        ), $connection);
    }

    private function mailTemplate(Connection $connection, string $now): void
    {
        $typeId = $connection->fetchOne('SELECT id FROM mail_template_type WHERE technical_name = :name', ['name' => self::MAIL_TYPE]);
        if (!\is_string($typeId)) {
            $typeId = Uuid::randomBytes();
            $connection->insert('mail_template_type', [
                'id' => $typeId,
                'technical_name' => self::MAIL_TYPE,
                'available_entities' => json_encode(['salesChannel' => 'sales_channel'], \JSON_THROW_ON_ERROR),
                'template_data' => json_encode(self::sample(), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE),
                'created_at' => $now,
            ]);
            $this->importTranslation('mail_template_type_translation', new Translations(
                ['mail_template_type_id' => $typeId, 'name' => 'Ordo: Angebot'],
                ['mail_template_type_id' => $typeId, 'name' => 'Ordo: quotation'],
            ), $connection);
        }
        $templateId = $connection->fetchOne('SELECT id FROM mail_template WHERE mail_template_type_id = :type LIMIT 1', ['type' => $typeId]);
        if (\is_string($templateId)) {
            return;
        }
        $templateId = Uuid::randomBytes();
        $connection->insert('mail_template', ['id' => $templateId, 'mail_template_type_id' => $typeId, 'system_default' => 1, 'created_at' => $now]);
        $texts = self::texts();
        $this->importTranslation('mail_template_translation', new Translations(
            [
                'mail_template_id' => $templateId, 'sender_name' => '{{ salesChannel.translated.name }}', 'subject' => $texts['de']['subject'],
                'description' => 'Ordo: Angebot als PDF mit Link zum gespeicherten Warenkorb', 'content_html' => $texts['de']['html'], 'content_plain' => $texts['de']['plain'],
            ],
            [
                'mail_template_id' => $templateId, 'sender_name' => '{{ salesChannel.translated.name }}', 'subject' => $texts['en']['subject'],
                'description' => 'Ordo: quotation as PDF with link to the saved cart', 'content_html' => $texts['en']['html'], 'content_plain' => $texts['en']['plain'],
            ],
        ), $connection);
    }

    /** @return array{de: array{subject: string, html: string, plain: string}, en: array{subject: string, html: string, plain: string}} */
    public static function texts(): array
    {
        $style = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.5;color:#1a1a1a">';
        $positionsDe = "<table cellpadding=\"4\" cellspacing=\"0\" style=\"border-collapse:collapse\">\n<tr><th align=\"left\">Pos.</th><th align=\"left\">Artikel</th><th align=\"right\">Menge</th><th align=\"right\">Gesamt netto</th></tr>\n{% for p in offer.positions %}<tr><td>{{ p.position }}</td><td>{{ p.product.name|escape }}{% if p.material %}<br><small>{{ p.material.name|escape }}</small>{% endif %}</td><td align=\"right\">{{ p.quantity }}</td><td align=\"right\">{{ p.total|currency(offer.currency) }}</td></tr>\n{% endfor %}</table>";
        $positionsEn = "<table cellpadding=\"4\" cellspacing=\"0\" style=\"border-collapse:collapse\">\n<tr><th align=\"left\">Pos.</th><th align=\"left\">Product</th><th align=\"right\">Quantity</th><th align=\"right\">Total net</th></tr>\n{% for p in offer.positions %}<tr><td>{{ p.position }}</td><td>{{ p.product.name|escape }}{% if p.material %}<br><small>{{ p.material.name|escape }}</small>{% endif %}</td><td align=\"right\">{{ p.quantity }}</td><td align=\"right\">{{ p.total|currency(offer.currency) }}</td></tr>\n{% endfor %}</table>";

        return [
            'de' => [
                'subject' => 'Ihr Angebot {{ offer.number }}',
                'html' => $style . '<p>Guten Tag{% if offer.customer %} {{ offer.customer.name }}{% endif %},</p>'
                    . '<p>vielen Dank für Ihre Anfrage. Im Anhang finden Sie Ihr Angebot <strong>{{ offer.number }}</strong> vom {{ offer.date|date(\'d.m.Y\') }}, freibleibend gültig bis {{ offer.validUntil|date(\'d.m.Y\') }}.</p>'
                    . $positionsDe
                    . '<p>Summe netto {{ offer.totals.net|currency(offer.currency) }}, brutto {{ offer.totals.gross|currency(offer.currency) }} (zzgl. Lieferkosten und Kosten der Zahlungsart).</p>'
                    . '<p><a href="{{ offer.deepLink }}">Angebot in den Warenkorb übernehmen</a><br><small>Zum Bestellen melden Sie sich an oder legen ein Kundenkonto an. Die Preise rechnet der Warenkorb für Ihr Kundenkonto neu.</small></p>'
                    . '<p>Mit freundlichen Grüßen<br>{{ salesChannel.translated.name }}</p></div>',
                'plain' => "Guten Tag{% if offer.customer %} {{ offer.customer.name }}{% endif %},\n\nvielen Dank für Ihre Anfrage. Im Anhang finden Sie Ihr Angebot {{ offer.number }} vom {{ offer.date|date('d.m.Y') }}, freibleibend gültig bis {{ offer.validUntil|date('d.m.Y') }}.\n\n{% for p in offer.positions %}{{ p.position }}. {{ p.product.name }} × {{ p.quantity }}: {{ p.total|currency(offer.currency) }}\n{% endfor %}\nSumme netto {{ offer.totals.net|currency(offer.currency) }}, brutto {{ offer.totals.gross|currency(offer.currency) }} (zzgl. Lieferkosten und Kosten der Zahlungsart).\n\nAngebot in den Warenkorb übernehmen: {{ offer.deepLink }}\nZum Bestellen melden Sie sich an oder legen ein Kundenkonto an.\n\nMit freundlichen Grüßen\n{{ salesChannel.translated.name }}",
            ],
            'en' => [
                'subject' => 'Your quotation {{ offer.number }}',
                'html' => $style . '<p>Dear{% if offer.customer %} {{ offer.customer.name }}{% else %} customer{% endif %},</p>'
                    . '<p>thank you for your request. Please find attached your quotation <strong>{{ offer.number }}</strong> dated {{ offer.date|date(\'d/m/Y\') }}, subject to change and valid until {{ offer.validUntil|date(\'d/m/Y\') }}.</p>'
                    . $positionsEn
                    . '<p>Total net {{ offer.totals.net|currency(offer.currency) }}, gross {{ offer.totals.gross|currency(offer.currency) }} (plus delivery costs and costs of the payment method).</p>'
                    . '<p><a href="{{ offer.deepLink }}">Add quotation to the cart</a><br><small>To order, please log in or create a customer account. The cart recalculates the prices for your account.</small></p>'
                    . '<p>Kind regards<br>{{ salesChannel.translated.name }}</p></div>',
                'plain' => "Dear{% if offer.customer %} {{ offer.customer.name }}{% else %} customer{% endif %},\n\nthank you for your request. Please find attached your quotation {{ offer.number }} dated {{ offer.date|date('d/m/Y') }}, valid until {{ offer.validUntil|date('d/m/Y') }}.\n\n{% for p in offer.positions %}{{ p.position }}. {{ p.product.name }} × {{ p.quantity }}: {{ p.total|currency(offer.currency) }}\n{% endfor %}\nTotal net {{ offer.totals.net|currency(offer.currency) }}, gross {{ offer.totals.gross|currency(offer.currency) }} (plus delivery costs and costs of the payment method).\n\nAdd quotation to the cart: {{ offer.deepLink }}\nTo order, please log in or create a customer account.\n\nKind regards\n{{ salesChannel.translated.name }}",
            ],
        ];
    }

    /** Beispieldaten für die Vorschau im Admin (E-Mail-Vorlagen). @return array<string, mixed> */
    public static function sample(): array
    {
        return [
            'offer' => [
                'number' => 'AN-10000',
                'date' => '2026-12-09',
                'validUntil' => '2026-12-23',
                'currency' => 'EUR',
                'customer' => null,
                'deepLink' => 'https://shop.example/ld-ordo/offer/0123456789abcdef0123456789abcdef',
                'positions' => [[
                    'position' => 1,
                    'product' => ['name' => 'Folie mit Druck'],
                    'material' => ['name' => 'Weiße Folie glänzend'],
                    'quantity' => 50,
                    'total' => 353.0,
                ]],
                'totals' => ['net' => 353.0, 'gross' => 420.07],
            ],
        ];
    }
}
