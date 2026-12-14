<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Migration\Traits\ImportTranslationsTrait;
use Shopware\Core\Migration\Traits\Translations;

/**
 * Kundenanfragen (E21, Vertrag admin-api.md 1.26, 5.17.6): Tabelle `ld_ordo_inquiry`, Nummernkreis `ld_ordo_inquiry`
 * (`AF-{n}`) und die Mail „Ordo: Anfrage eingegangen“ mit **aktivem** Flow auf `ordo.inquiry.created` (Empfänger
 * „Standard“ = Absender der Anfrage). Geantwortet wird persönlich (Outlook/Starface), deshalb keine Antwortmail.
 * Die Vorlage nutzt nur `inquiry.*` (auch Anfragen ohne Bestellung). Vorhandenes bleibt unverändert.
 */
class Migration1795003300Inquiry extends MigrationStep
{
    use ImportTranslationsTrait;

    public const NUMBER_RANGE = 'ld_ordo_inquiry';
    public const MAIL_TYPE = 'ld_ordo_inquiry_created';
    public const EVENT = 'ordo.inquiry.created';

    public function getCreationTimestamp(): int
    {
        return 1795003300;
    }

    public static function flowId(): string
    {
        return Uuid::fromStringToHex('ld_ordo.flow.inquiry_created');
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_ordo_inquiry` (
    `id` BINARY(16) NOT NULL,
    `number` VARCHAR(40) NOT NULL,
    `order_id` BINARY(16) NULL,
    `ordo_order_id` BINARY(16) NULL,
    `line_item_id` BINARY(16) NULL,
    `customer_id` BINARY(16) NULL,
    `sales_channel_id` BINARY(16) NULL,
    `language_id` BINARY(16) NULL,
    `email` VARCHAR(255) NULL,
    `name` VARCHAR(255) NULL,
    `phone` VARCHAR(80) NULL,
    `topic` VARCHAR(30) NOT NULL,
    `message` TEXT NOT NULL,
    `callback_requested` TINYINT(1) NOT NULL DEFAULT 0,
    `callback_time` VARCHAR(120) NULL,
    `channel` VARCHAR(20) NOT NULL,
    `self_service_shown` VARCHAR(30) NULL,
    `status` VARCHAR(20) NOT NULL DEFAULT 'open',
    `answer_channel` VARCHAR(20) NULL,
    `note` TEXT NULL,
    `task_id` BINARY(16) NULL,
    `return_id` BINARY(16) NULL,
    `history` JSON NULL,
    `created_by` VARCHAR(255) NULL,
    `closed_at` DATETIME(3) NULL,
    `closed_by` VARCHAR(255) NULL,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq.ld_ordo_inquiry.number` (`number`),
    KEY `idx.ld_ordo_inquiry.status` (`status`, `created_at`),
    KEY `idx.ld_ordo_inquiry.order` (`order_id`),
    KEY `idx.ld_ordo_inquiry.customer` (`customer_id`),
    KEY `idx.ld_ordo_inquiry.email` (`email`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
        $now = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.v');
        $this->numberRange($connection, $now);
        [$typeId, $templateId] = $this->mailTemplate($connection, $now);
        if ($this->flow($connection, $now, $typeId, $templateId)) {
            $this->registerIndexer($connection, 'flow.indexer');
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    /** @return array{de: array{subject: string, html: string, plain: string}, en: array{subject: string, html: string, plain: string}} */
    public static function texts(): array
    {
        $style = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.5;color:#1a1a1a">';

        return [
            'de' => [
                'subject' => 'Ihre Anfrage {{ inquiry.number }} ist eingegangen',
                'html' => $style . '<p>Guten Tag{% if inquiry.name %} {{ inquiry.name|escape }}{% endif %},</p>'
                    . '<p>vielen Dank für Ihre Anfrage{% if inquiry.orderNumber %} zur Bestellung {{ inquiry.orderNumber }}{% endif %} (Thema „{{ inquiry.topicLabel }}“). '
                    . 'Wir melden uns persönlich bei Ihnen{% if inquiry.answerUntil %}, spätestens bis {{ inquiry.answerUntil|date(\'d.m.Y\') }}{% endif %}.</p>'
                    . '{% if inquiry.callbackRequested %}<p>Sie wünschen einen Rückruf{% if inquiry.callbackTime %} ({{ inquiry.callbackTime|escape }}){% endif %}{% if inquiry.phone %} unter {{ inquiry.phone|escape }}{% endif %}.</p>{% endif %}'
                    . '{% if inquiry.contactPhone %}<p>Sie erreichen uns auch telefonisch unter <strong>{{ inquiry.contactPhone }}</strong>{% if inquiry.contactHours %} ({{ inquiry.contactHours }}){% endif %}.</p>{% endif %}'
                    . '<p>Ihre Nachricht:</p><blockquote style="border-left:3px solid #ccc;margin:0;padding-left:10px">{{ inquiry.message|escape|nl2br }}</blockquote>'
                    . '<p>Mit freundlichen Grüßen<br>{{ inquiry.shopName }}</p></div>',
                'plain' => "Guten Tag{% if inquiry.name %} {{ inquiry.name }}{% endif %},\n\nvielen Dank für Ihre Anfrage{% if inquiry.orderNumber %} zur Bestellung {{ inquiry.orderNumber }}{% endif %} (Thema „{{ inquiry.topicLabel }}“). "
                    . "Wir melden uns persönlich bei Ihnen{% if inquiry.answerUntil %}, spätestens bis {{ inquiry.answerUntil|date('d.m.Y') }}{% endif %}.\n\n"
                    . "{% if inquiry.callbackRequested %}Sie wünschen einen Rückruf{% if inquiry.callbackTime %} ({{ inquiry.callbackTime }}){% endif %}{% if inquiry.phone %} unter {{ inquiry.phone }}{% endif %}.\n\n{% endif %}"
                    . "{% if inquiry.contactPhone %}Sie erreichen uns auch telefonisch unter {{ inquiry.contactPhone }}{% if inquiry.contactHours %} ({{ inquiry.contactHours }}){% endif %}.\n\n{% endif %}"
                    . "Ihre Nachricht:\n{{ inquiry.message }}\n\nMit freundlichen Grüßen\n{{ inquiry.shopName }}",
            ],
            'en' => [
                'subject' => 'Your inquiry {{ inquiry.number }} has been received',
                'html' => $style . '<p>Dear{% if inquiry.name %} {{ inquiry.name|escape }}{% else %} customer{% endif %},</p>'
                    . '<p>thank you for your inquiry{% if inquiry.orderNumber %} about order {{ inquiry.orderNumber }}{% endif %} (topic “{{ inquiry.topicLabel }}”). '
                    . 'We will get back to you personally{% if inquiry.answerUntil %} by {{ inquiry.answerUntil|date(\'d/m/Y\') }} at the latest{% endif %}.</p>'
                    . '{% if inquiry.callbackRequested %}<p>You asked for a call back{% if inquiry.callbackTime %} ({{ inquiry.callbackTime|escape }}){% endif %}{% if inquiry.phone %} at {{ inquiry.phone|escape }}{% endif %}.</p>{% endif %}'
                    . '{% if inquiry.contactPhone %}<p>You can also call us at <strong>{{ inquiry.contactPhone }}</strong>{% if inquiry.contactHours %} ({{ inquiry.contactHours }}){% endif %}.</p>{% endif %}'
                    . '<p>Your message:</p><blockquote style="border-left:3px solid #ccc;margin:0;padding-left:10px">{{ inquiry.message|escape|nl2br }}</blockquote>'
                    . '<p>Kind regards<br>{{ inquiry.shopName }}</p></div>',
                'plain' => "Dear{% if inquiry.name %} {{ inquiry.name }}{% else %} customer{% endif %},\n\nthank you for your inquiry{% if inquiry.orderNumber %} about order {{ inquiry.orderNumber }}{% endif %} (topic “{{ inquiry.topicLabel }}”). "
                    . "We will get back to you personally{% if inquiry.answerUntil %} by {{ inquiry.answerUntil|date('d/m/Y') }} at the latest{% endif %}.\n\n"
                    . "{% if inquiry.callbackRequested %}You asked for a call back{% if inquiry.callbackTime %} ({{ inquiry.callbackTime }}){% endif %}{% if inquiry.phone %} at {{ inquiry.phone }}{% endif %}.\n\n{% endif %}"
                    . "{% if inquiry.contactPhone %}You can also call us at {{ inquiry.contactPhone }}{% if inquiry.contactHours %} ({{ inquiry.contactHours }}){% endif %}.\n\n{% endif %}"
                    . "Your message:\n{{ inquiry.message }}\n\nKind regards\n{{ inquiry.shopName }}",
            ],
        ];
    }

    /** Beispieldaten für die Vorschau der Vorlage. */
    public static function sample(): array
    {
        return ['inquiry' => [
            'number' => 'AF-10000', 'orderNumber' => '270001', 'name' => 'Max Mustermann', 'topic' => 'status', 'topicLabel' => 'Auftragsstand',
            'message' => "Wann wird meine Bestellung verschickt?", 'callbackRequested' => true, 'callbackTime' => 'vormittags',
            'phone' => '0711 123456', 'answerUntil' => '2026-12-15', 'contactPhone' => '07071 000000', 'contactHours' => 'Mo–Fr 8–17 Uhr',
            'shopName' => 'Lohndruckerei',
        ]];
    }

    private function numberRange(Connection $connection, string $now): void
    {
        if ($connection->fetchOne('SELECT `id` FROM `number_range_type` WHERE `technical_name` = :name', ['name' => self::NUMBER_RANGE]) !== false) {
            return;
        }
        $typeId = Uuid::randomBytes();
        $connection->insert('number_range_type', ['id' => $typeId, 'technical_name' => self::NUMBER_RANGE, 'global' => 0, 'created_at' => $now]);
        $this->importTranslation('number_range_type_translation', new Translations(
            ['number_range_type_id' => $typeId, 'type_name' => 'Kundenanfrage (Ordo)'],
            ['number_range_type_id' => $typeId, 'type_name' => 'Customer inquiry (Ordo)'],
        ), $connection);
        $rangeId = Uuid::randomBytes();
        $connection->insert('number_range', ['id' => $rangeId, 'type_id' => $typeId, 'global' => 1, 'pattern' => 'AF-{n}', 'start' => 10000, 'created_at' => $now]);
        $this->importTranslation('number_range_translation', new Translations(
            ['number_range_id' => $rangeId, 'name' => 'Kundenanfragen'],
            ['number_range_id' => $rangeId, 'name' => 'Customer inquiries'],
        ), $connection);
    }

    /** @return array{0: string, 1: string} Bytes von Typ und Vorlage */
    private function mailTemplate(Connection $connection, string $now): array
    {
        $texts = self::texts();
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
                ['mail_template_type_id' => $typeId, 'name' => 'Ordo: Anfrage eingegangen'],
                ['mail_template_type_id' => $typeId, 'name' => 'Ordo: inquiry received'],
            ), $connection);
        }
        $templateId = $connection->fetchOne('SELECT id FROM mail_template WHERE mail_template_type_id = :type ORDER BY system_default DESC, created_at LIMIT 1', ['type' => $typeId]);
        if (!\is_string($templateId)) {
            $templateId = Uuid::randomBytes();
            $connection->insert('mail_template', ['id' => $templateId, 'mail_template_type_id' => $typeId, 'system_default' => 1, 'created_at' => $now]);
            $this->importTranslation('mail_template_translation', new Translations(
                [
                    'mail_template_id' => $templateId, 'sender_name' => '{{ inquiry.shopName }}', 'subject' => $texts['de']['subject'],
                    'description' => 'Ordo: Eingangsbestätigung einer Kundenanfrage', 'content_html' => $texts['de']['html'], 'content_plain' => $texts['de']['plain'],
                ],
                [
                    'mail_template_id' => $templateId, 'sender_name' => '{{ inquiry.shopName }}', 'subject' => $texts['en']['subject'],
                    'description' => 'Ordo: confirmation of a customer inquiry', 'content_html' => $texts['en']['html'], 'content_plain' => $texts['en']['plain'],
                ],
            ), $connection);
        }

        return [$typeId, $templateId];
    }

    private function flow(Connection $connection, string $now, string $typeId, string $templateId): bool
    {
        $flowHex = self::flowId();
        $flowId = Uuid::fromHexToBytes($flowHex);
        if ($connection->fetchOne('SELECT 1 FROM `flow` WHERE id = :id', ['id' => $flowId])) {
            return false;
        }
        $connection->insert('flow', [
            'id' => $flowId,
            'name' => 'Ordo: Anfrage eingegangen (Kunde)',
            'description' => 'Mitgeliefert von Ordo (Kundenanfragen). Bestätigt dem Kunden den Eingang seiner Anfrage, nennt Telefon und Antwortfrist; geantwortet wird persönlich. Text unter E-Mail-Vorlagen „Ordo: Anfrage eingegangen“.',
            'event_name' => self::EVENT,
            'priority' => 1,
            'invalid' => 0,
            'active' => 1,
            'created_at' => $now,
        ]);
        $connection->insert('flow_sequence', [
            'id' => Uuid::fromHexToBytes(Uuid::fromStringToHex($flowHex . '.mail')),
            'flow_id' => $flowId,
            'action_name' => 'action.mail.send',
            'config' => json_encode([
                'recipient' => ['type' => 'default', 'data' => []],
                'mailTemplateId' => Uuid::fromBytesToHex($templateId),
                'mailTemplateTypeId' => Uuid::fromBytesToHex($typeId),
                'documentTypeIds' => [],
            ], \JSON_THROW_ON_ERROR),
            'position' => 1,
            'display_group' => 1,
            'true_case' => 0,
            'created_at' => $now,
        ]);

        return true;
    }
}
