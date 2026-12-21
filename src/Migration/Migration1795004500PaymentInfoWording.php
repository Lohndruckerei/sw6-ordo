<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Volltest 2, V-9 (21.12.): Die Mail „Ordo: Zahlungsinformation“ ist die erste Zahlungsaufforderung, begann aber mit „hier sind
 * noch einmal die Angaben zur Zahlung“. „noch einmal“ / „once more“ entfällt. Ersetzt nur den ursprünglichen Wortlaut; von Hand
 * geänderte Vorlagen bleiben. Zweimal ausführbar.
 */
class Migration1795004500PaymentInfoWording extends MigrationStep
{
    private const REPLACE = [
        'hier sind noch einmal die Angaben zur Zahlung Ihrer Bestellung:' => 'hier sind die Angaben zur Zahlung Ihrer Bestellung:',
        'here are the payment details for your order once more:' => 'here are the payment details for your order:',
    ];

    public function getCreationTimestamp(): int
    {
        return 1795004500;
    }

    public function update(Connection $connection): void
    {
        $rows = $connection->fetchAllAssociative(
            'SELECT t.mail_template_id, t.language_id, t.content_html, t.content_plain FROM mail_template_translation t
             JOIN mail_template m ON m.id = t.mail_template_id
             JOIN mail_template_type y ON y.id = m.mail_template_type_id
             WHERE y.technical_name = :type',
            ['type' => Migration1795001400PaymentReminder::TYPE_INFO]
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

    public static function wording(string $text): string
    {
        return strtr($text, self::REPLACE);
    }
}
