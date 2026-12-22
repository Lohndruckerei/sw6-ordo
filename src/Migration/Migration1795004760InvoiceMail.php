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
 * Befund Umgebung 22.12. (Vertrag 1.50.1, admin-api.md 5.15.5): Der Flow „Ordo: Rechnung nach der letzten Sendung“ nutzte Shopwares
 * Vorlage zu `invoice_mail` („Neues Dokument für Ihre Bestellung“, ohne „Rechnung“ und Bestellnummer). Ab jetzt eigene Ordo-Vorlage
 * `ld_ordo_invoice_after_shipment`: Betreff „Ihre Rechnung 1036 zur Bestellung 2610078“, Anrede nach F17, de und en; die Rechnungsnummer
 * kommt aus dem Ereignis (`shipping.invoiceNumber`). Der mitgelieferte Flow wird nur umgestellt, solange er noch auf Shopwares
 * Rechnungsvorlage zeigt; von Hand gewählte Vorlagen bleiben. Zweimal ausführbar.
 */
class Migration1795004760InvoiceMail extends MigrationStep
{
    use ImportTranslationsTrait;

    public const TYPE = 'ld_ordo_invoice_after_shipment';

    public function getCreationTimestamp(): int
    {
        return 1795004760;
    }

    public static function flowSequenceId(): string
    {
        return Uuid::fromStringToHex(Uuid::fromStringToHex('ld_ordo.flow.invoice_after_last_shipment') . '.mail');
    }

    public function update(Connection $connection): void
    {
        $now = (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        [$typeId, $templateId] = $this->mailTemplate($connection, $now);

        $sequenceId = Uuid::fromHexToBytes(self::flowSequenceId());
        $config = $connection->fetchOne('SELECT `config` FROM `flow_sequence` WHERE `id` = :id', ['id' => $sequenceId]);
        if (!\is_string($config)) {
            return;
        }
        $data = json_decode($config, true);
        $shopwareType = $connection->fetchOne('SELECT LOWER(HEX(`id`)) FROM `mail_template_type` WHERE `technical_name` = :name', ['name' => 'invoice_mail']);
        if (!\is_array($data) || !\is_string($shopwareType) || strtolower((string) ($data['mailTemplateTypeId'] ?? '')) !== $shopwareType) {
            return; // schon umgestellt oder von Hand geändert
        }
        $data['mailTemplateTypeId'] = Uuid::fromBytesToHex($typeId);
        $data['mailTemplateId'] = Uuid::fromBytesToHex($templateId);
        $connection->update('flow_sequence', ['config' => json_encode($data, \JSON_THROW_ON_ERROR), 'updated_at' => $now], ['id' => $sequenceId]);
        $this->registerIndexer($connection, 'flow.indexer');
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    /** @return array{de: array{subject: string, html: string, plain: string}, en: array{subject: string, html: string, plain: string}} */
    public static function texts(): array
    {
        $style = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.5;color:#1a1a1a">';
        $greetDe = Migration1795004720MailGreeting::GREETING_DE;
        $greetEn = Migration1795004720MailGreeting::GREETING_EN;
        $numDe = '{% if shipping.invoiceNumber %} {{ shipping.invoiceNumber }}{% endif %}';

        return [
            'de' => [
                'subject' => 'Ihre Rechnung' . $numDe . ' zur Bestellung {{ order.orderNumber }}',
                'html' => $style . '<p>' . $greetDe . '</p><p>Ihre Bestellung {{ order.orderNumber }} ist vollständig versendet. '
                    . 'Im Anhang finden Sie die Rechnung' . $numDe . ' als PDF.</p>'
                    . '<p>Vielen Dank für Ihren Auftrag.</p><p>Mit freundlichen Grüßen<br>{{ salesChannel.translated.name }}</p></div>',
                'plain' => $greetDe . "\n\nIhre Bestellung {{ order.orderNumber }} ist vollständig versendet. Im Anhang finden Sie die Rechnung"
                    . $numDe . " als PDF.\n\nVielen Dank für Ihren Auftrag.\n\nMit freundlichen Grüßen\n{{ salesChannel.translated.name }}",
            ],
            'en' => [
                'subject' => 'Your invoice' . $numDe . ' for order {{ order.orderNumber }}',
                'html' => $style . '<p>' . $greetEn . '</p><p>your order {{ order.orderNumber }} has been shipped completely. '
                    . 'Please find attached the invoice' . $numDe . ' as PDF.</p>'
                    . '<p>Thank you for your order.</p><p>Kind regards<br>{{ salesChannel.translated.name }}</p></div>',
                'plain' => $greetEn . "\n\nyour order {{ order.orderNumber }} has been shipped completely. Please find attached the invoice"
                    . $numDe . " as PDF.\n\nThank you for your order.\n\nKind regards\n{{ salesChannel.translated.name }}",
            ],
        ];
    }

    /** @return array<string, mixed> Beispieldaten für die Vorschau der Vorlage */
    public static function sample(): array
    {
        return [
            'order' => ['orderNumber' => '2610078', 'orderCustomer' => ['firstName' => 'Max', 'lastName' => 'Mustermann']],
            'salesChannel' => ['translated' => ['name' => 'Lohndruckerei']],
            'shipping' => ['invoiceNumber' => '1036', 'invoiceDocumentId' => null, 'partialDeliveries' => 0],
        ];
    }

    /** @return array{0: string, 1: string} Typ- und Vorlagen-ID (Bytes) */
    private function mailTemplate(Connection $connection, string $now): array
    {
        $typeId = $connection->fetchOne('SELECT id FROM mail_template_type WHERE technical_name = :name', ['name' => self::TYPE]);
        if (!\is_string($typeId)) {
            $typeId = Uuid::randomBytes();
            $connection->insert('mail_template_type', [
                'id' => $typeId,
                'technical_name' => self::TYPE,
                'available_entities' => json_encode(['order' => 'order', 'salesChannel' => 'sales_channel'], \JSON_THROW_ON_ERROR),
                'template_data' => json_encode(self::sample(), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE),
                'created_at' => $now,
            ]);
            $this->importTranslation('mail_template_type_translation', new Translations(
                ['mail_template_type_id' => $typeId, 'name' => 'Ordo: Rechnung nach der letzten Sendung'],
                ['mail_template_type_id' => $typeId, 'name' => 'Ordo: invoice after the last shipment'],
            ), $connection);
        }
        $templateId = $connection->fetchOne('SELECT id FROM mail_template WHERE mail_template_type_id = :type ORDER BY system_default DESC, created_at LIMIT 1', ['type' => $typeId]);
        if (!\is_string($templateId)) {
            $texts = self::texts();
            $templateId = Uuid::randomBytes();
            $connection->insert('mail_template', ['id' => $templateId, 'mail_template_type_id' => $typeId, 'system_default' => 1, 'created_at' => $now]);
            $this->importTranslation('mail_template_translation', new Translations(
                ['mail_template_id' => $templateId, 'sender_name' => '{{ salesChannel.translated.name }}', 'subject' => $texts['de']['subject'],
                    'description' => 'Ordo: Rechnung nach der letzten Sendung', 'content_html' => $texts['de']['html'], 'content_plain' => $texts['de']['plain']],
                ['mail_template_id' => $templateId, 'sender_name' => '{{ salesChannel.translated.name }}', 'subject' => $texts['en']['subject'],
                    'description' => 'Ordo: invoice after the last shipment', 'content_html' => $texts['en']['html'], 'content_plain' => $texts['en']['plain']],
            ), $connection);
        }

        return [$typeId, $templateId];
    }
}
