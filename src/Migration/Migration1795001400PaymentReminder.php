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
 * Zahlungserinnerungen bei Vorkasse (KONZEPT E32, Vertrag admin-api.md 1.2, 5.4):
 * - `ld_ordo_order.payment_reminder_level` (0, 1, 2) und `payment_reminder_at` (letzte Erinnerung).
 * - Einstellung `LdOrdo.config.paymentReminderFrom` = Zeitpunkt dieses Laufs (nur, wenn nie gespeichert): Bestellungen
 *   davor bekommen keine automatische Erinnerung, damit alte offene Bestellungen nach dem Update keine Mails auslösen.
 * - Mail-Typen `ld_ordo_payment_reminder` (beide Stufen, `reminder.final` = letzte mit Frage nach Stornierung) und
 *   `ld_ordo_payment_info` („Zahlungsinformation erneut senden“), je mit Vorlage de-DE/en-GB.
 * - Zwei **aktive** Flows mit „E-Mail senden“ an den Kunden der Bestellung (Empfänger „Standard“).
 * Vorhandenes (Typ, Vorlage, Flow, Einstellung) bleibt unverändert, damit Anpassungen erhalten bleiben.
 */
class Migration1795001400PaymentReminder extends MigrationStep
{
    use ImportTranslationsTrait;

    public const CONFIG_FROM = 'LdOrdo.config.paymentReminderFrom';

    public const TYPE_REMINDER = 'ld_ordo_payment_reminder';
    public const TYPE_INFO = 'ld_ordo_payment_info';
    public const EVENT_REMINDER = 'ordo.payment.reminder_due';
    public const EVENT_INFO = 'ordo.payment.info_requested';

    private const PAYMENT_DE = <<<'TWIG'
{% set payment = order.transactions.last %}
<table cellpadding="4" cellspacing="0">
<tr><td><strong>Bestellung</strong></td><td>{{ order.orderNumber }} vom {{ order.orderDateTime|format_datetime('medium', 'none', locale='de-DE') }}</td></tr>
<tr><td><strong>Betrag</strong></td><td>{{ order.amountTotal|currency(order.currency.isoCode) }}</td></tr>
{% if payment and payment.paymentMethod %}<tr><td><strong>Zahlart</strong></td><td>{{ payment.paymentMethod.translated.name }}</td></tr>{% endif %}
<tr><td><strong>Verwendungszweck</strong></td><td>{{ order.orderNumber }}</td></tr>
</table>
{% if payment and payment.paymentMethod and payment.paymentMethod.translated.description %}<p>{{ payment.paymentMethod.translated.description }}</p>{% endif %}
TWIG;

    private const PAYMENT_EN = <<<'TWIG'
{% set payment = order.transactions.last %}
<table cellpadding="4" cellspacing="0">
<tr><td><strong>Order</strong></td><td>{{ order.orderNumber }} of {{ order.orderDateTime|format_datetime('medium', 'none', locale='en-GB') }}</td></tr>
<tr><td><strong>Amount</strong></td><td>{{ order.amountTotal|currency(order.currency.isoCode) }}</td></tr>
{% if payment and payment.paymentMethod %}<tr><td><strong>Payment method</strong></td><td>{{ payment.paymentMethod.translated.name }}</td></tr>{% endif %}
<tr><td><strong>Payment reference</strong></td><td>{{ order.orderNumber }}</td></tr>
</table>
{% if payment and payment.paymentMethod and payment.paymentMethod.translated.description %}<p>{{ payment.paymentMethod.translated.description }}</p>{% endif %}
TWIG;

    private const PLAIN_PAYMENT_DE = <<<'TWIG'
{% set payment = order.transactions.last %}
Bestellung: {{ order.orderNumber }} vom {{ order.orderDateTime|format_datetime('medium', 'none', locale='de-DE') }}
Betrag: {{ order.amountTotal|currency(order.currency.isoCode) }}
{% if payment and payment.paymentMethod %}Zahlart: {{ payment.paymentMethod.translated.name }}
{% endif %}Verwendungszweck: {{ order.orderNumber }}
{% if payment and payment.paymentMethod and payment.paymentMethod.translated.description %}

{{ payment.paymentMethod.translated.description }}
{% endif %}

TWIG;

    private const PLAIN_PAYMENT_EN = <<<'TWIG'
{% set payment = order.transactions.last %}
Order: {{ order.orderNumber }} of {{ order.orderDateTime|format_datetime('medium', 'none', locale='en-GB') }}
Amount: {{ order.amountTotal|currency(order.currency.isoCode) }}
{% if payment and payment.paymentMethod %}Payment method: {{ payment.paymentMethod.translated.name }}
{% endif %}Payment reference: {{ order.orderNumber }}
{% if payment and payment.paymentMethod and payment.paymentMethod.translated.description %}

{{ payment.paymentMethod.translated.description }}
{% endif %}

TWIG;

    public function getCreationTimestamp(): int
    {
        return 1795001400;
    }

    /** Feste IDs der mitgelieferten Flows (zum Wiederfinden, z. B. beim Deinstallieren). */
    public static function reminderFlowId(): string
    {
        return Uuid::fromStringToHex('ld_ordo.flow.payment_reminder');
    }

    public static function infoFlowId(): string
    {
        return Uuid::fromStringToHex('ld_ordo.flow.payment_info');
    }

    public function update(Connection $connection): void
    {
        if (!$this->hasColumn($connection, 'ld_ordo_order', 'payment_reminder_level')) {
            $connection->executeStatement('ALTER TABLE `ld_ordo_order` ADD COLUMN `payment_reminder_level` INT NOT NULL DEFAULT 0');
        }
        if (!$this->hasColumn($connection, 'ld_ordo_order', 'payment_reminder_at')) {
            $connection->executeStatement('ALTER TABLE `ld_ordo_order` ADD COLUMN `payment_reminder_at` DATETIME(3) NULL');
        }

        $now = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
        $stored = $now->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        if ($connection->fetchOne('SELECT 1 FROM `system_config` WHERE `configuration_key` = :key AND `sales_channel_id` IS NULL', ['key' => self::CONFIG_FROM]) === false) {
            $connection->insert('system_config', [
                'id' => Uuid::randomBytes(),
                'configuration_key' => self::CONFIG_FROM,
                'configuration_value' => json_encode(['_value' => $now->format(\DATE_ATOM)], \JSON_THROW_ON_ERROR),
                'sales_channel_id' => null,
                'created_at' => $stored,
            ]);
        }

        [$reminderType, $reminderTemplate] = $this->mailTemplate($connection, $stored, self::TYPE_REMINDER,
            ['Ordo: Zahlungserinnerung', 'Ordo: payment reminder'],
            ['Ordo: Zahlungserinnerung an den Kunden (Stufe 1 und 2)', 'Ordo: payment reminder to the customer (level 1 and 2)'],
            self::reminderTexts());
        [$infoType, $infoTemplate] = $this->mailTemplate($connection, $stored, self::TYPE_INFO,
            ['Ordo: Zahlungsinformation', 'Ordo: payment information'],
            ['Ordo: Zahlungsinformation erneut an den Kunden', 'Ordo: payment information resent to the customer'],
            self::infoTexts());

        $written = $this->flow($connection, $stored, self::reminderFlowId(), 'Ordo: Zahlungserinnerung an den Kunden', self::EVENT_REMINDER,
            'Mitgeliefert von Ordo (KONZEPT E32). Schickt die Zahlungserinnerung (Stufe 1 und 2) an den Kunden, solange die Zahlung nicht geklärt ist. Text unter E-Mail-Vorlagen „Ordo: Zahlungserinnerung“; Tage und Automatik in den Ordo-Einstellungen.',
            $reminderType, $reminderTemplate);
        $written = $this->flow($connection, $stored, self::infoFlowId(), 'Ordo: Zahlungsinformation an den Kunden', self::EVENT_INFO,
            'Mitgeliefert von Ordo (KONZEPT E32). Schickt die Zahlungsinformation erneut an den Kunden, wenn ein Mitarbeiter „Zahlungsinformation erneut senden“ wählt. Text unter E-Mail-Vorlagen „Ordo: Zahlungsinformation“.',
            $infoType, $infoTemplate) || $written;
        if ($written) {
            $this->registerIndexer($connection, 'flow.indexer');
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    private function hasColumn(Connection $connection, string $table, string $column): bool
    {
        return \in_array($column, array_map('strtolower', array_column($connection->fetchAllAssociative('SHOW COLUMNS FROM `' . $table . '`'), 'Field')), true);
    }

    /** @return array{de: array{subject: string, html: string, plain: string}, en: array{subject: string, html: string, plain: string}} */
    public static function reminderTexts(): array
    {
        $style = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.5;color:#1a1a1a">';

        return [
            'de' => [
                'subject' => '{% if reminder.final %}Letzte Erinnerung{% else %}Erinnerung{% endif %}: Zahlung für Ihre Bestellung {{ order.orderNumber }}',
                'html' => $style . "\n<p>Guten Tag {{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }},</p>\n"
                    . "<p>vielen Dank für Ihre Bestellung. Ihre Zahlung ist bei uns noch nicht eingegangen. Erst danach prüfen wir Ihre Druckdaten und beginnen mit der Produktion; je später die Zahlung kommt, desto später der Liefertermin.</p>\n"
                    . self::PAYMENT_DE . "\n"
                    . "{% if reminder.final %}<p><strong>Dies ist unsere letzte Erinnerung.</strong> Möchten Sie Ihre Bestellung stornieren? Dann antworten Sie einfach auf diese E-Mail – wir kümmern uns darum.</p>{% endif %}\n"
                    . "<p>Haben Sie in den letzten Tagen bezahlt? Dann ist diese E-Mail gegenstandslos.</p>\n"
                    . "<p>Mit freundlichen Grüßen<br>{{ salesChannel.translated.name }}</p>\n</div>",
                'plain' => "Guten Tag {{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }},\n\n"
                    . "vielen Dank für Ihre Bestellung. Ihre Zahlung ist bei uns noch nicht eingegangen. Erst danach prüfen wir Ihre Druckdaten und beginnen mit der Produktion; je später die Zahlung kommt, desto später der Liefertermin.\n\n"
                    . self::PLAIN_PAYMENT_DE . "\n"
                    . "{% if reminder.final %}Dies ist unsere letzte Erinnerung. Möchten Sie Ihre Bestellung stornieren? Dann antworten Sie einfach auf diese E-Mail – wir kümmern uns darum.\n\n{% endif %}"
                    . "Haben Sie in den letzten Tagen bezahlt? Dann ist diese E-Mail gegenstandslos.\n\n"
                    . "Mit freundlichen Grüßen\n{{ salesChannel.translated.name }}",
            ],
            'en' => [
                'subject' => '{% if reminder.final %}Final reminder{% else %}Reminder{% endif %}: payment for your order {{ order.orderNumber }}',
                'html' => $style . "\n<p>Dear {{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }},</p>\n"
                    . "<p>thank you for your order. We have not yet received your payment. We check your artwork and start production only after payment; the later the payment, the later the delivery date.</p>\n"
                    . self::PAYMENT_EN . "\n"
                    . "{% if reminder.final %}<p><strong>This is our final reminder.</strong> Would you like to cancel your order? Just reply to this e-mail and we will take care of it.</p>{% endif %}\n"
                    . "<p>If you have paid in the last few days, please disregard this e-mail.</p>\n"
                    . "<p>Kind regards<br>{{ salesChannel.translated.name }}</p>\n</div>",
                'plain' => "Dear {{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }},\n\n"
                    . "thank you for your order. We have not yet received your payment. We check your artwork and start production only after payment; the later the payment, the later the delivery date.\n\n"
                    . self::PLAIN_PAYMENT_EN . "\n"
                    . "{% if reminder.final %}This is our final reminder. Would you like to cancel your order? Just reply to this e-mail and we will take care of it.\n\n{% endif %}"
                    . "If you have paid in the last few days, please disregard this e-mail.\n\n"
                    . "Kind regards\n{{ salesChannel.translated.name }}",
            ],
        ];
    }

    /** @return array{de: array{subject: string, html: string, plain: string}, en: array{subject: string, html: string, plain: string}} */
    public static function infoTexts(): array
    {
        $style = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.5;color:#1a1a1a">';

        return [
            'de' => [
                'subject' => 'Zahlungsinformation zu Ihrer Bestellung {{ order.orderNumber }}',
                'html' => $style . "\n<p>Guten Tag {{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }},</p>\n"
                    . "<p>hier sind noch einmal die Angaben zur Zahlung Ihrer Bestellung:</p>\n"
                    . self::PAYMENT_DE . "\n"
                    . "<p>Haben Sie Fragen? Antworten Sie einfach auf diese E-Mail.</p>\n"
                    . "<p>Mit freundlichen Grüßen<br>{{ salesChannel.translated.name }}</p>\n</div>",
                'plain' => "Guten Tag {{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }},\n\n"
                    . "hier sind noch einmal die Angaben zur Zahlung Ihrer Bestellung:\n\n"
                    . self::PLAIN_PAYMENT_DE . "\n"
                    . "Haben Sie Fragen? Antworten Sie einfach auf diese E-Mail.\n\n"
                    . "Mit freundlichen Grüßen\n{{ salesChannel.translated.name }}",
            ],
            'en' => [
                'subject' => 'Payment information for your order {{ order.orderNumber }}',
                'html' => $style . "\n<p>Dear {{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }},</p>\n"
                    . "<p>here are the payment details for your order once more:</p>\n"
                    . self::PAYMENT_EN . "\n"
                    . "<p>Any questions? Just reply to this e-mail.</p>\n"
                    . "<p>Kind regards<br>{{ salesChannel.translated.name }}</p>\n</div>",
                'plain' => "Dear {{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }},\n\n"
                    . "here are the payment details for your order once more:\n\n"
                    . self::PLAIN_PAYMENT_EN . "\n"
                    . "Any questions? Just reply to this e-mail.\n\n"
                    . "Kind regards\n{{ salesChannel.translated.name }}",
            ],
        ];
    }

    /** Legt den Flow an, wenn es ihn noch nicht gibt; true, wenn geschrieben. */
    private function flow(Connection $connection, string $now, string $flowHex, string $name, string $event, string $description, string $typeId, string $templateId): bool
    {
        $flowId = Uuid::fromHexToBytes($flowHex);
        if ($connection->fetchOne('SELECT 1 FROM `flow` WHERE id = :id', ['id' => $flowId])) {
            return false;
        }
        $connection->insert('flow', [
            'id' => $flowId,
            'name' => $name,
            'description' => $description,
            'event_name' => $event,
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

    /**
     * @param array{0: string, 1: string} $typeNames
     * @param array{0: string, 1: string} $descriptions
     * @param array{de: array{subject: string, html: string, plain: string}, en: array{subject: string, html: string, plain: string}} $texts
     *
     * @return array{0: string, 1: string} Bytes von Typ und Vorlage (vorhandene werden wiederverwendet)
     */
    private function mailTemplate(Connection $connection, string $now, string $technicalName, array $typeNames, array $descriptions, array $texts): array
    {
        $typeId = $connection->fetchOne('SELECT id FROM mail_template_type WHERE technical_name = :name', ['name' => $technicalName]);
        if (!\is_string($typeId)) {
            $typeId = Uuid::randomBytes();
            $connection->insert('mail_template_type', [
                'id' => $typeId,
                'technical_name' => $technicalName,
                'available_entities' => json_encode(['order' => 'order', 'salesChannel' => 'sales_channel'], \JSON_THROW_ON_ERROR),
                'template_data' => json_encode([
                    'order' => ['orderNumber' => '10351', 'amountTotal' => 89.9, 'orderCustomer' => ['firstName' => 'Max', 'lastName' => 'Mustermann']],
                    'salesChannel' => ['translated' => ['name' => 'Lohndruckerei']],
                    'reminder' => ['level' => 2, 'final' => true, 'manual' => false, 'daysSinceOrder' => 7],
                ], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE),
                'created_at' => $now,
            ]);
            $this->importTranslation('mail_template_type_translation', new Translations(
                ['mail_template_type_id' => $typeId, 'name' => $typeNames[0]],
                ['mail_template_type_id' => $typeId, 'name' => $typeNames[1]],
            ), $connection);
        }

        $templateId = $connection->fetchOne('SELECT id FROM mail_template WHERE mail_template_type_id = :type ORDER BY system_default DESC, created_at LIMIT 1', ['type' => $typeId]);
        if (!\is_string($templateId)) {
            $templateId = Uuid::randomBytes();
            $connection->insert('mail_template', [
                'id' => $templateId,
                'mail_template_type_id' => $typeId,
                'system_default' => 1,
                'created_at' => $now,
            ]);
            $this->importTranslation('mail_template_translation', new Translations(
                [
                    'mail_template_id' => $templateId, 'sender_name' => '{{ salesChannel.translated.name }}', 'subject' => $texts['de']['subject'],
                    'description' => $descriptions[0], 'content_html' => $texts['de']['html'], 'content_plain' => $texts['de']['plain'],
                ],
                [
                    'mail_template_id' => $templateId, 'sender_name' => '{{ salesChannel.translated.name }}', 'subject' => $texts['en']['subject'],
                    'description' => $descriptions[1], 'content_html' => $texts['en']['html'], 'content_plain' => $texts['en']['plain'],
                ],
            ), $connection);
        }

        return [$typeId, $templateId];
    }
}
