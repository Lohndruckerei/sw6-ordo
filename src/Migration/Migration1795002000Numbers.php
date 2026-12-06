<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Nummern (Runde 24, Vertrag 1.9, 5.6):
 * - `ld_ordo_position.supplier_reference` (max. 128) und `supplier_reference_source` (F28 a);
 * - `ld_ordo_task.ordo_order_id` darf leer sein (Aufgabe „Nummernkreis fast voll“ ohne Auftrag, umg-nummernkreis a);
 * - Mail-Vorlagen „Ordo: Zahlungserinnerung“ und „Ordo: Zahlungsinformation“ bekommen die Liste „Ihre Positionen“ mit
 *   „Best.-Nr. - Pos.“ (F27 a) – je Übersetzung nur, wenn HTML **und** Text noch genau der mitgelieferte Text sind.
 * Idempotent.
 */
class Migration1795002000Numbers extends MigrationStep
{
    public const POSITIONS_HTML_DE = '{% if reminder.positions is defined and reminder.positions|length > 0 %}<p><strong>Ihre Positionen</strong></p>' . "\n"
        . '<ul>{% for item in reminder.positions %}<li>{{ item.positionNumber }}: {{ item.quantity }} × {{ item.label }}</li>{% endfor %}</ul>{% endif %}';
    public const POSITIONS_HTML_EN = '{% if reminder.positions is defined and reminder.positions|length > 0 %}<p><strong>Your items</strong></p>' . "\n"
        . '<ul>{% for item in reminder.positions %}<li>{{ item.positionNumber }}: {{ item.quantity }} × {{ item.label }}</li>{% endfor %}</ul>{% endif %}';
    public const POSITIONS_PLAIN_DE = "{% if reminder.positions is defined and reminder.positions|length > 0 %}Ihre Positionen:\n"
        . "{% for item in reminder.positions %}- {{ item.positionNumber }}: {{ item.quantity }} x {{ item.label }}\n{% endfor %}\n\n{% endif %}";
    public const POSITIONS_PLAIN_EN = "{% if reminder.positions is defined and reminder.positions|length > 0 %}Your items:\n"
        . "{% for item in reminder.positions %}- {{ item.positionNumber }}: {{ item.quantity }} x {{ item.label }}\n{% endfor %}\n\n{% endif %}";

    public function getCreationTimestamp(): int
    {
        return 1795002000;
    }

    public function update(Connection $connection): void
    {
        $columns = array_map('strtolower', array_column($connection->fetchAllAssociative('SHOW COLUMNS FROM `ld_ordo_position`'), 'Field'));
        if (!\in_array('supplier_reference', $columns, true)) {
            $connection->executeStatement('ALTER TABLE `ld_ordo_position` ADD COLUMN `supplier_reference` VARCHAR(128) NULL, ADD COLUMN `supplier_reference_source` VARCHAR(16) NULL, ADD KEY `idx.ld_ordo_position.supplier_reference` (`supplier_reference`)');
        }
        $task = $connection->fetchAssociative("SHOW COLUMNS FROM `ld_ordo_task` WHERE `Field` = 'ordo_order_id'");
        if ($task !== false && strtoupper((string) $task['Null']) === 'NO') {
            $connection->executeStatement('ALTER TABLE `ld_ordo_task` MODIFY `ordo_order_id` BINARY(16) NULL');
        }

        foreach ([Migration1795001400PaymentReminder::TYPE_REMINDER => Migration1795001400PaymentReminder::reminderTexts(),
            Migration1795001400PaymentReminder::TYPE_INFO => Migration1795001400PaymentReminder::infoTexts()] as $type => $texts) {
            $this->updateTemplates($connection, $type, $texts);
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    /**
     * Neue Texte: Liste nach dem Zahlungsblock (HTML nach der Tabelle, Text nach dem Zahlungsblock).
     *
     * @param array{subject: string, html: string, plain: string} $old
     *
     * @return array{html: string, plain: string}
     */
    public static function withPositions(array $old, string $lang): array
    {
        $html = self::insertAfter($old['html'], '</table>', "\n" . ($lang === 'de' ? self::POSITIONS_HTML_DE : self::POSITIONS_HTML_EN));
        $plain = self::insertAfter($old['plain'], "translated.description }}\n{% endif %}\n\n", $lang === 'de' ? self::POSITIONS_PLAIN_DE : self::POSITIONS_PLAIN_EN);

        return ['html' => $html, 'plain' => $plain];
    }

    private static function insertAfter(string $text, string $anchor, string $insert): string
    {
        $pos = strpos($text, $anchor);

        return $pos === false ? $text . "\n" . ltrim($insert) : substr($text, 0, $pos + \strlen($anchor)) . $insert . substr($text, $pos + \strlen($anchor));
    }

    /**
     * @param array{de: array{subject: string, html: string, plain: string}, en: array{subject: string, html: string, plain: string}} $texts
     */
    private function updateTemplates(Connection $connection, string $type, array $texts): void
    {
        $rows = $connection->fetchAllAssociative(
            'SELECT t.`mail_template_id`, t.`language_id`, t.`content_html`, t.`content_plain`
             FROM `mail_template_translation` t
             JOIN `mail_template` m ON m.`id` = t.`mail_template_id`
             JOIN `mail_template_type` y ON y.`id` = m.`mail_template_type_id`
             WHERE y.`technical_name` = :type',
            ['type' => $type]
        );
        foreach ($rows as $row) {
            foreach (['de', 'en'] as $lang) {
                if ($row['content_html'] !== $texts[$lang]['html'] || $row['content_plain'] !== $texts[$lang]['plain']) {
                    continue;
                }
                $new = self::withPositions($texts[$lang], $lang);
                $connection->update('mail_template_translation', [
                    'content_html' => $new['html'],
                    'content_plain' => $new['plain'],
                    'updated_at' => (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.v'),
                ], ['mail_template_id' => $row['mail_template_id'], 'language_id' => $row['language_id']]);
                break;
            }
        }
    }
}
