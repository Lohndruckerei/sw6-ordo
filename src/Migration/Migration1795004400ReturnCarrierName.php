<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Gesamttest (Umgebung 21.12.): In der Mail „Ordo: Rücksendeschein“ stand „geben Sie es bei sandbox ab“, weil die Vorlage den
 * technischen Schlüssel `return.carrier` ausgab. Vectura liefert seit 971391f den Anzeigenamen `carrierName` (im Testversand null).
 * Die Vorlage nennt jetzt `return.carrierName` und sonst „beim Paketdienst“. Ersetzt nur den ursprünglichen Wortlaut; von Hand
 * geänderte Vorlagen bleiben. Zweimal ausführbar.
 */
class Migration1795004400ReturnCarrierName extends MigrationStep
{
    private const REPLACE = [
        'es{% if return.carrier %} bei {{ return.carrier }}{% endif %} ab' => 'es {% if return.carrierName %}bei {{ return.carrierName }}{% else %}beim Paketdienst{% endif %} ab',
        'hand it in{% if return.carrier %} at {{ return.carrier }}{% endif %}' => 'hand it in {% if return.carrierName %}at {{ return.carrierName }}{% else %}at the parcel service{% endif %}',
    ];

    public function getCreationTimestamp(): int
    {
        return 1795004400;
    }

    public function update(Connection $connection): void
    {
        $rows = $connection->fetchAllAssociative(
            'SELECT t.mail_template_id, t.language_id, t.content_html, t.content_plain FROM mail_template_translation t
             JOIN mail_template m ON m.id = t.mail_template_id
             JOIN mail_template_type y ON y.id = m.mail_template_type_id
             WHERE y.technical_name = :type',
            ['type' => Migration1795003500Return::TYPE_LABEL]
        );
        foreach ($rows as $row) {
            $changes = [];
            foreach (['content_html', 'content_plain'] as $field) {
                if (\is_string($row[$field]) && ($new = self::carrierName($row[$field])) !== $row[$field]) {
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

    public static function carrierName(string $text): string
    {
        return strtr($text, self::REPLACE);
    }
}
