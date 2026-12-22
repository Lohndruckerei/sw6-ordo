<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Migration\Traits\ImportTranslationsTrait;
use Shopware\Core\Migration\Traits\Translations;

/**
 * Retouren (E14, Vertrag admin-api.md 1.26, 5.17.5): Tabelle `ld_ordo_return`, Nummernkreis `ld_ordo_return` (`RT-{n}`),
 * privater Medienordner „Ordo Retouren“ und drei Kundenmails mit **aktivem** Flow:
 * - „Ordo: Retoure angenommen“ (`ordo.return.approved`; ohne Schein, bei „Kunde schickt selbst“ mit Rücksendeadresse)
 * - „Ordo: Rücksendeschein“ (`ordo.return.label_sent`; der Schein hängt über die `documentId` aus Vectura bzw. den Upload an)
 * - „Ordo: Retoure abgeschlossen“ (`ordo.return.resolved`; eine Gutschrift aus Pecunia hängt Ordo selbst an)
 * Vorhandenes bleibt unverändert (Anpassungen bleiben).
 */
class Migration1795003500Return extends MigrationStep
{
    use ImportTranslationsTrait;

    public const NUMBER_RANGE = 'ld_ordo_return';
    public const MEDIA_FOLDER_ENTITY = 'ld_ordo_return_media';
    public const TYPE_APPROVED = 'ld_ordo_return_approved';
    public const TYPE_LABEL = 'ld_ordo_return_label';
    public const TYPE_RESOLVED = 'ld_ordo_return_resolved';
    /** Typ => [Flow-Schlüssel, Ereignis, Name de, Name en] */
    public const FLOWS = [
        self::TYPE_APPROVED => ['return_approved', 'ordo.return.approved', 'Ordo: Retoure angenommen', 'Ordo: return accepted'],
        self::TYPE_LABEL => ['return_label', 'ordo.return.label_sent', 'Ordo: Rücksendeschein', 'Ordo: return label'],
        self::TYPE_RESOLVED => ['return_resolved', 'ordo.return.resolved', 'Ordo: Retoure abgeschlossen', 'Ordo: return completed'],
    ];

    public function getCreationTimestamp(): int
    {
        return 1795003500;
    }

    public static function flowId(string $type): string
    {
        return Uuid::fromStringToHex('ld_ordo.flow.' . self::FLOWS[$type][0]);
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_ordo_return` (
    `id` BINARY(16) NOT NULL,
    `number` VARCHAR(40) NOT NULL,
    `ordo_order_id` BINARY(16) NOT NULL,
    `order_id` BINARY(16) NOT NULL,
    `complaint_id` BINARY(16) NULL,
    `inquiry_id` BINARY(16) NULL,
    `positions` JSON NOT NULL,
    `reason` VARCHAR(30) NOT NULL,
    `note` TEXT NULL,
    `state` VARCHAR(20) NOT NULL,
    `label_mode` VARCHAR(10) NULL,
    `label` JSON NULL,
    `receipt` JSON NULL,
    `resolution` VARCHAR(30) NULL,
    `amount` JSON NULL,
    `settlement` JSON NULL,
    `history` JSON NULL,
    `created_by` VARCHAR(255) NULL,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq.ld_ordo_return.number` (`number`),
    KEY `idx.ld_ordo_return.ordo_order` (`ordo_order_id`),
    KEY `idx.ld_ordo_return.state` (`state`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
        $now = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.v');
        $this->numberRange($connection, $now);
        $this->mediaFolder($connection, $now);
        $texts = self::texts();
        $written = false;
        foreach (self::FLOWS as $type => $flow) {
            [$typeId, $templateId] = $this->mailTemplate($connection, $now, $type, $flow[2], $flow[3], $texts[$type]);
            $written = $this->flow($connection, $now, $type, $typeId, $templateId) || $written;
        }
        if ($written) {
            $this->registerIndexer($connection, 'flow.indexer');
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    /** @return array<string, array{de: array{subject: string, html: string, plain: string}, en: array{subject: string, html: string, plain: string}}> */
    public static function texts(): array
    {
        $style = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.5;color:#1a1a1a">';
        // F17 (1.43.5): Anrede mit Rückfall ohne Namen, Migration 1795004700
        $greetDe = Migration1795004700MailGreeting::GREETING_DE;
        $greetEn = Migration1795004700MailGreeting::GREETING_EN;
        $posDe = "{% for p in return.positions %}- {{ p.positionNumber ?: p.label }}: {{ p.label }} × {{ p.quantity }}\n{% endfor %}";
        $posHtml = '<ul>{% for p in return.positions %}<li>{{ p.label|escape }} × {{ p.quantity }}</li>{% endfor %}</ul>';
        $byeDe = 'Mit freundlichen Grüßen<br>{{ salesChannel.translated.name }}';
        $byeEn = 'Kind regards<br>{{ salesChannel.translated.name }}';

        $approved = [
            'de' => [
                'subject' => 'Ihre Rücksendung {{ return.number }} zur Bestellung {{ order.orderNumber }}',
                'html' => $style . '<p>' . $greetDe . '</p><p>wir haben Ihre Rücksendung angenommen:</p>' . $posHtml
                    . '{% if return.labelMode == \'none\' %}<p>Bitte schicken Sie die Ware gut verpackt an:<br>{{ return.returnAddress|escape|nl2br }}</p><p>Bitte legen Sie einen Zettel mit der Nummer {{ return.number }} bei.</p>'
                    . '{% else %}<p>Den Rücksendeschein schicken wir Ihnen in einer eigenen Mail.</p>{% endif %}<p>' . $byeDe . '</p></div>',
                'plain' => $greetDe . "\n\nwir haben Ihre Rücksendung angenommen:\n" . $posDe
                    . "\n{% if return.labelMode == 'none' %}Bitte schicken Sie die Ware gut verpackt an:\n{{ return.returnAddress }}\nBitte legen Sie einen Zettel mit der Nummer {{ return.number }} bei.{% else %}Den Rücksendeschein schicken wir Ihnen in einer eigenen Mail.{% endif %}\n\nMit freundlichen Grüßen\n{{ salesChannel.translated.name }}",
            ],
            'en' => [
                'subject' => 'Your return {{ return.number }} for order {{ order.orderNumber }}',
                'html' => $style . '<p>' . $greetEn . '</p><p>we have accepted your return:</p>' . $posHtml
                    . '{% if return.labelMode == \'none\' %}<p>Please send the goods, well packed, to:<br>{{ return.returnAddress|escape|nl2br }}</p><p>Please enclose a note with the number {{ return.number }}.</p>'
                    . '{% else %}<p>We will send you the return label in a separate mail.</p>{% endif %}<p>' . $byeEn . '</p></div>',
                'plain' => $greetEn . "\n\nwe have accepted your return:\n" . $posDe
                    . "\n{% if return.labelMode == 'none' %}Please send the goods, well packed, to:\n{{ return.returnAddress }}\nPlease enclose a note with the number {{ return.number }}.{% else %}We will send you the return label in a separate mail.{% endif %}\n\nKind regards\n{{ salesChannel.translated.name }}",
            ],
        ];
        $label = [
            'de' => [
                'subject' => 'Rücksendeschein für {{ return.number }}',
                'html' => $style . '<p>' . $greetDe . '</p><p>anbei der Rücksendeschein für Ihre Rücksendung {{ return.number }} zur Bestellung {{ order.orderNumber }}. '
                    . 'Bitte drucken Sie ihn aus, kleben Sie ihn gut sichtbar auf das Paket und geben Sie es{% if return.carrier %} bei {{ return.carrier }}{% endif %} ab.</p>'
                    . '{% if return.trackingCode %}<p>Sendungsnummer: {{ return.trackingCode }}</p>{% endif %}<p>' . $byeDe . '</p></div>',
                'plain' => $greetDe . "\n\nanbei der Rücksendeschein für Ihre Rücksendung {{ return.number }} zur Bestellung {{ order.orderNumber }}. Bitte drucken Sie ihn aus, kleben Sie ihn gut sichtbar auf das Paket und geben Sie es{% if return.carrier %} bei {{ return.carrier }}{% endif %} ab.\n{% if return.trackingCode %}Sendungsnummer: {{ return.trackingCode }}\n{% endif %}\nMit freundlichen Grüßen\n{{ salesChannel.translated.name }}",
            ],
            'en' => [
                'subject' => 'Return label for {{ return.number }}',
                'html' => $style . '<p>' . $greetEn . '</p><p>please find attached the return label for your return {{ return.number }} for order {{ order.orderNumber }}. '
                    . 'Please print it, stick it clearly onto the parcel and hand it in{% if return.carrier %} at {{ return.carrier }}{% endif %}.</p>'
                    . '{% if return.trackingCode %}<p>Tracking number: {{ return.trackingCode }}</p>{% endif %}<p>' . $byeEn . '</p></div>',
                'plain' => $greetEn . "\n\nplease find attached the return label for your return {{ return.number }} for order {{ order.orderNumber }}. Please print it, stick it clearly onto the parcel and hand it in{% if return.carrier %} at {{ return.carrier }}{% endif %}.\n{% if return.trackingCode %}Tracking number: {{ return.trackingCode }}\n{% endif %}\nKind regards\n{{ salesChannel.translated.name }}",
            ],
        ];
        $resolved = [
            'de' => [
                'subject' => 'Ihre Rücksendung {{ return.number }} ist abgeschlossen',
                'html' => $style . '<p>' . $greetDe . '</p><p>Ihre Rücksendung {{ return.number }} zur Bestellung {{ order.orderNumber }} ist abgeschlossen.</p>'
                    . '{% if return.amountGross %}<p>Wir erstatten Ihnen {{ return.amountGross|currency(return.currencyIsoCode ?: \'EUR\') }}{% if return.documentNumber %} (Gutschrift {{ return.documentNumber }}){% endif %}.</p>{% endif %}'
                    . '{% if return.resolution == \'replacement\' %}<p>Sie erhalten Ersatz; wir melden uns mit dem Liefertermin.</p>{% endif %}<p>' . $byeDe . '</p></div>',
                'plain' => $greetDe . "\n\nIhre Rücksendung {{ return.number }} zur Bestellung {{ order.orderNumber }} ist abgeschlossen.\n{% if return.amountGross %}Wir erstatten Ihnen {{ return.amountGross|currency(return.currencyIsoCode ?: 'EUR') }}{% if return.documentNumber %} (Gutschrift {{ return.documentNumber }}){% endif %}.\n{% endif %}{% if return.resolution == 'replacement' %}Sie erhalten Ersatz; wir melden uns mit dem Liefertermin.\n{% endif %}\nMit freundlichen Grüßen\n{{ salesChannel.translated.name }}",
            ],
            'en' => [
                'subject' => 'Your return {{ return.number }} is completed',
                'html' => $style . '<p>' . $greetEn . '</p><p>your return {{ return.number }} for order {{ order.orderNumber }} is completed.</p>'
                    . '{% if return.amountGross %}<p>We will refund {{ return.amountGross|currency(return.currencyIsoCode ?: \'EUR\') }}{% if return.documentNumber %} (credit note {{ return.documentNumber }}){% endif %}.</p>{% endif %}'
                    . '{% if return.resolution == \'replacement\' %}<p>You will receive a replacement; we will let you know the delivery date.</p>{% endif %}<p>' . $byeEn . '</p></div>',
                'plain' => $greetEn . "\n\nyour return {{ return.number }} for order {{ order.orderNumber }} is completed.\n{% if return.amountGross %}We will refund {{ return.amountGross|currency(return.currencyIsoCode ?: 'EUR') }}{% if return.documentNumber %} (credit note {{ return.documentNumber }}){% endif %}.\n{% endif %}{% if return.resolution == 'replacement' %}You will receive a replacement; we will let you know the delivery date.\n{% endif %}\nKind regards\n{{ salesChannel.translated.name }}",
            ],
        ];

        return [self::TYPE_APPROVED => $approved, self::TYPE_LABEL => $label, self::TYPE_RESOLVED => $resolved];
    }

    /** Beispieldaten für die Vorschau der Vorlage. */
    public static function sample(): array
    {
        return [
            'order' => ['orderNumber' => '270001', 'orderCustomer' => ['firstName' => 'Max', 'lastName' => 'Mustermann']],
            'salesChannel' => ['translated' => ['name' => 'Lohndruckerei']],
            'return' => [
                'number' => 'RT-10000', 'labelMode' => 'auto', 'returnAddress' => "Lohndruckerei\nMusterstraße 1\n72070 Tübingen",
                'positions' => [['positionNumber' => '270001 - 1', 'label' => 'Flyer DIN A5', 'quantity' => 500]],
                'carrier' => 'DHL', 'trackingCode' => '00340434161234567890', 'resolution' => 'refund_full', 'amountGross' => 59.5,
                'currencyIsoCode' => 'EUR', 'documentNumber' => '1001',
            ],
        ];
    }

    private function numberRange(Connection $connection, string $now): void
    {
        if ($connection->fetchOne('SELECT `id` FROM `number_range_type` WHERE `technical_name` = :name', ['name' => self::NUMBER_RANGE]) !== false) {
            return;
        }
        $typeId = Uuid::randomBytes();
        $connection->insert('number_range_type', ['id' => $typeId, 'technical_name' => self::NUMBER_RANGE, 'global' => 0, 'created_at' => $now]);
        $this->importTranslation('number_range_type_translation', new Translations(
            ['number_range_type_id' => $typeId, 'type_name' => 'Retoure (Ordo)'],
            ['number_range_type_id' => $typeId, 'type_name' => 'Return (Ordo)'],
        ), $connection);
        $rangeId = Uuid::randomBytes();
        $connection->insert('number_range', ['id' => $rangeId, 'type_id' => $typeId, 'global' => 1, 'pattern' => 'RT-{n}', 'start' => 10000, 'created_at' => $now]);
        $this->importTranslation('number_range_translation', new Translations(
            ['number_range_id' => $rangeId, 'name' => 'Retouren'],
            ['number_range_id' => $rangeId, 'name' => 'Returns'],
        ), $connection);
    }

    /** Privater Ordner „Ordo Retouren“ (Rücksendescheine von Hand; nie öffentlich). */
    private function mediaFolder(Connection $connection, string $now): void
    {
        if ($connection->fetchOne('SELECT 1 FROM `media_default_folder` WHERE `entity` = :entity', ['entity' => self::MEDIA_FOLDER_ENTITY]) !== false) {
            return;
        }
        $now = (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        $defaultFolderId = Uuid::randomBytes();
        $configurationId = Uuid::randomBytes();
        $connection->insert('media_default_folder', ['id' => $defaultFolderId, 'entity' => self::MEDIA_FOLDER_ENTITY, 'created_at' => $now]);
        $connection->insert('media_folder_configuration', ['id' => $configurationId, 'create_thumbnails' => 0, 'private' => 1, 'no_association' => 1, 'created_at' => $now]);
        $connection->insert('media_folder', [
            'id' => Uuid::randomBytes(), 'default_folder_id' => $defaultFolderId, 'name' => 'Ordo Retouren',
            'media_folder_configuration_id' => $configurationId, 'use_parent_configuration' => 0, 'created_at' => $now,
        ]);
    }

    /**
     * @param array{de: array{subject: string, html: string, plain: string}, en: array{subject: string, html: string, plain: string}} $texts
     *
     * @return array{0: string, 1: string}
     */
    private function mailTemplate(Connection $connection, string $now, string $technicalName, string $nameDe, string $nameEn, array $texts): array
    {
        $typeId = $connection->fetchOne('SELECT id FROM mail_template_type WHERE technical_name = :name', ['name' => $technicalName]);
        if (!\is_string($typeId)) {
            $typeId = Uuid::randomBytes();
            $connection->insert('mail_template_type', [
                'id' => $typeId,
                'technical_name' => $technicalName,
                'available_entities' => json_encode(['order' => 'order', 'salesChannel' => 'sales_channel'], \JSON_THROW_ON_ERROR),
                'template_data' => json_encode(self::sample(), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE),
                'created_at' => $now,
            ]);
            $this->importTranslation('mail_template_type_translation', new Translations(
                ['mail_template_type_id' => $typeId, 'name' => $nameDe],
                ['mail_template_type_id' => $typeId, 'name' => $nameEn],
            ), $connection);
        }
        $templateId = $connection->fetchOne('SELECT id FROM mail_template WHERE mail_template_type_id = :type ORDER BY system_default DESC, created_at LIMIT 1', ['type' => $typeId]);
        if (!\is_string($templateId)) {
            $templateId = Uuid::randomBytes();
            $connection->insert('mail_template', ['id' => $templateId, 'mail_template_type_id' => $typeId, 'system_default' => 1, 'created_at' => $now]);
            $this->importTranslation('mail_template_translation', new Translations(
                ['mail_template_id' => $templateId, 'sender_name' => '{{ salesChannel.translated.name }}', 'subject' => $texts['de']['subject'],
                    'description' => $nameDe, 'content_html' => $texts['de']['html'], 'content_plain' => $texts['de']['plain']],
                ['mail_template_id' => $templateId, 'sender_name' => '{{ salesChannel.translated.name }}', 'subject' => $texts['en']['subject'],
                    'description' => $nameEn, 'content_html' => $texts['en']['html'], 'content_plain' => $texts['en']['plain']],
            ), $connection);
        }

        return [$typeId, $templateId];
    }

    private function flow(Connection $connection, string $now, string $type, string $typeId, string $templateId): bool
    {
        $flowHex = self::flowId($type);
        $flowId = Uuid::fromHexToBytes($flowHex);
        if ($connection->fetchOne('SELECT 1 FROM `flow` WHERE id = :id', ['id' => $flowId])) {
            return false;
        }
        $connection->insert('flow', [
            'id' => $flowId,
            'name' => self::FLOWS[$type][2] . ' (Kunde)',
            'description' => 'Mitgeliefert von Ordo (Retouren). Text unter E-Mail-Vorlagen „' . self::FLOWS[$type][2] . '“. Anhänge (Rücksendeschein, Gutschrift) fügt Ordo selbst an.',
            'event_name' => self::FLOWS[$type][1],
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
