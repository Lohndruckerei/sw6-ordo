<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * W-19, Entscheidung des Benutzers 23.12. (Vertrag 1.51, 5.17.5): Bei „Nichts erstatten“ gibt es ein eigenes Feld
 * „Begründung für den Kunden“ (`ld_ordo_return.customer_note`). Es steht in der Mail „Retoure abgeschlossen“ zwischen
 * „Eine Erstattung … gibt es … nicht.“ und „Bei Fragen …“; die interne Begründung (`note` der Entscheidung) bleibt intern.
 * Ersetzt nur den Wortlaut aus Migration 1795004770; von Hand geänderte Vorlagen bleiben. Zweimal ausführbar.
 */
class Migration1795004780ReturnCustomerNote extends MigrationStep
{
    private const NONE_DE = ['Eine Erstattung oder einen Ersatz gibt es für diese Rücksendung nicht.', 'Bei Fragen antworten Sie einfach auf diese E-Mail.'];
    private const NONE_EN = ['There is no refund or replacement for this return.', 'If you have any questions, simply reply to this email.'];

    public function getCreationTimestamp(): int
    {
        return 1795004780;
    }

    /** @return array<string, string> alter Wortlaut => neuer Wortlaut */
    public static function replacements(): array
    {
        $html = static fn (array $none, string $label): array => [
            "{% elseif return.resolution == 'none' %}<p>" . $none[0] . ' ' . $none[1] . '</p>{% endif %}'
                => "{% elseif return.resolution == 'none' %}<p>" . $none[0] . '</p>'
                . '{% if return.customerNote %}<p>' . $label . ': {{ return.customerNote|escape|nl2br }}</p>{% endif %}'
                . '<p>' . $none[1] . '</p>{% endif %}',
        ];
        $plain = static fn (array $none, string $label): array => [
            "{% elseif return.resolution == 'none' %}" . $none[0] . ' ' . $none[1] . "\n\n{% endif %}"
                => "{% elseif return.resolution == 'none' %}" . $none[0] . "\n\n"
                . '{% if return.customerNote %}' . $label . ": {{ return.customerNote }}\n\n{% endif %}"
                . $none[1] . "\n\n{% endif %}",
        ];

        return $html(self::NONE_DE, 'Begründung') + $html(self::NONE_EN, 'Reason')
            + $plain(self::NONE_DE, 'Begründung') + $plain(self::NONE_EN, 'Reason');
    }

    /** Neuer Wortlaut; schon umgestellte oder von Hand geänderte Vorlagen bleiben gleich. */
    public static function wording(string $text): string
    {
        return strtr($text, self::replacements());
    }

    public function update(Connection $connection): void
    {
        $exists = (int) $connection->fetchOne(
            "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ld_ordo_return' AND COLUMN_NAME = 'customer_note'"
        );
        if ($exists === 0) {
            $connection->executeStatement('ALTER TABLE `ld_ordo_return` ADD COLUMN `customer_note` TEXT NULL AFTER `resolution`');
        }

        $rows = $connection->fetchAllAssociative(
            'SELECT t.mail_template_id, t.language_id, t.content_html, t.content_plain FROM mail_template_translation t
             JOIN mail_template m ON m.id = t.mail_template_id
             JOIN mail_template_type y ON y.id = m.mail_template_type_id
             WHERE y.technical_name = :type',
            ['type' => Migration1795003500Return::TYPE_RESOLVED]
        );
        foreach ($rows as $row) {
            $changes = [];
            foreach (['content_html', 'content_plain'] as $field) {
                if (\is_string($row[$field]) && ($new = self::wording($row[$field])) !== $row[$field]) {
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
}
