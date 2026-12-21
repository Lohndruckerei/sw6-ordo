<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Gesamttest G-3 (21.12.): Datumsangaben in Ordos eigenen Mailvorlagen (`ld_ordo_*`) in Berliner Zeit statt UTC. Ergänzt an
 * `|date('…')` und `|format_date(…)`/`|format_datetime(…)` die Zeitzone Europe/Berlin, wo noch keine steht (wie Theme für die
 * Shop-Mails). Sonst bleibt der Text unverändert, auch von Hand angepasste Vorlagen. Zweimal ausführbar.
 */
class Migration1795004300MailTimezone extends MigrationStep
{
    public const TIMEZONE = 'Europe/Berlin';

    public function getCreationTimestamp(): int
    {
        return 1795004300;
    }

    public function update(Connection $connection): void
    {
        $rows = $connection->fetchAllAssociative(
            'SELECT t.mail_template_id, t.language_id, t.subject, t.content_html, t.content_plain FROM mail_template_translation t
             JOIN mail_template m ON m.id = t.mail_template_id
             JOIN mail_template_type y ON y.id = m.mail_template_type_id
             WHERE y.technical_name LIKE :prefix',
            ['prefix' => 'ld\_ordo\_%']
        );
        foreach ($rows as $row) {
            $changes = [];
            foreach (['subject', 'content_html', 'content_plain'] as $field) {
                if (!\is_string($row[$field])) {
                    continue;
                }
                $berlin = self::berlin($row[$field]);
                if ($berlin !== $row[$field]) {
                    $changes[$field] = $berlin;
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

    /** Twig-Datumsfilter ohne Zeitzone um Europe/Berlin ergänzen. */
    public static function berlin(string $text): string
    {
        $text = (string) preg_replace('/(\|\s*date\(\s*(?:\'[^\']*\'|"[^"]*"))\s*\)/', '$1, \'' . self::TIMEZONE . '\')', $text);

        return (string) preg_replace_callback(
            '/(\|\s*format_date(?:time)?\()((?:(?!timezone)[^()])*)\)/',
            static fn (array $m): string => $m[1] . (trim($m[2]) === '' ? '' : $m[2] . ', ') . 'timezone=\'' . self::TIMEZONE . '\')',
            $text
        );
    }
}
