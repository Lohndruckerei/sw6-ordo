<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * F17 (Benutzer 22.12., DESIGN.md 7.50): Jede Kundenmail von Ordo beginnt mit „Guten Tag <Vorname Nachname>,“, ohne bekannten Namen
 * mit „Guten Tag,“ (englisch „Dear <name>,“ bzw. „Dear customer,“ wie bei Anfrage und Angebot).
 *
 * Ist-Stand vorher: Anfrage (`ld_ordo_inquiry_created`) und Angebot (`ld_ordo_offer`) hatten Anrede und Rückfall schon; die Mails zu
 * Zahlung, Reklamation und Retoure sagten „Guten Tag {{ Vorname }} {{ Nachname }},“ ohne Rückfall (ohne Namen „Guten Tag  ,“).
 * Ersetzt nur die ursprüngliche Anrede aus den Migrationen 1795001400, 1795002110 und 1795003500; von Hand geänderte Anreden bleiben.
 * Zweimal ausführbar: die neue Anrede enthält die alte nicht.
 */
class Migration1795004700MailGreeting extends MigrationStep
{
    public const OLD_DE = 'Guten Tag {{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }},';
    public const OLD_EN = 'Dear {{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }},';

    public const GREETING_DE = 'Guten Tag{% if order.orderCustomer.firstName or order.orderCustomer.lastName %} '
        . "{{ (order.orderCustomer.firstName ~ ' ' ~ order.orderCustomer.lastName)|trim }}{% endif %},";

    public const GREETING_EN = 'Dear{% if order.orderCustomer.firstName or order.orderCustomer.lastName %} '
        . "{{ (order.orderCustomer.firstName ~ ' ' ~ order.orderCustomer.lastName)|trim }}{% else %} customer{% endif %},";

    /** Kundenmails mit der Anrede aus der Bestellung (interne Mail `ld_ordo_complaint_staff` hat keine Anrede). */
    public const TYPES = [
        Migration1795001400PaymentReminder::TYPE_REMINDER,
        Migration1795001400PaymentReminder::TYPE_INFO,
        Migration1795002110ComplaintMail::TYPE_CREATED,
        Migration1795002110ComplaintMail::TYPE_INFO,
        Migration1795002110ComplaintMail::TYPE_DECIDED,
        Migration1795003500Return::TYPE_APPROVED,
        Migration1795003500Return::TYPE_LABEL,
        Migration1795003500Return::TYPE_RESOLVED,
    ];

    public function getCreationTimestamp(): int
    {
        return 1795004700;
    }

    public function update(Connection $connection): void
    {
        $rows = $connection->fetchAllAssociative(
            'SELECT t.mail_template_id, t.language_id, t.content_html, t.content_plain FROM mail_template_translation t
             JOIN mail_template m ON m.id = t.mail_template_id
             JOIN mail_template_type y ON y.id = m.mail_template_type_id
             WHERE y.technical_name IN (:types)',
            ['types' => self::TYPES],
            ['types' => ArrayParameterType::STRING]
        );
        foreach ($rows as $row) {
            $changes = [];
            foreach (['content_html', 'content_plain'] as $field) {
                if (\is_string($row[$field]) && ($new = self::greeting($row[$field])) !== $row[$field]) {
                    $changes[$field] = $new;
                }
            }
            if ($changes !== []) {
                $connection->update('mail_template_translation', $changes + ['updated_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s.v')], [
                    'mail_template_id' => $row['mail_template_id'], 'language_id' => $row['language_id'],
                ]);
            }
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    /** Neue Anrede statt der ursprünglichen; alles andere (auch eine von Hand geänderte Anrede) bleibt. */
    public static function greeting(string $text): string
    {
        return strtr($text, [self::OLD_DE => self::GREETING_DE, self::OLD_EN => self::GREETING_EN]);
    }
}
