<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Vertrag 1.39 (Testtag 20.12., Reklamation): Die Mail „Entscheidung zu Ihrer Reklamation“ nennt bei einer Neuproduktion den
 * Ersatztermin („Die Lieferung ist voraussichtlich am …“), sonst wie bisher „Den Liefertermin teilen wir Ihnen mit.“
 * Geändert werden nur Vorlagen, deren Text noch genau der Vorgabe vor 1.39 entspricht (de und en); von Hand angepasste bleiben.
 * Zweimal ausführbar.
 */
class Migration1795004200ComplaintDecidedDueDate extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795004200;
    }

    public function update(Connection $connection): void
    {
        $texts = Migration1795002110ComplaintMail::texts()[Migration1795002110ComplaintMail::TYPE_DECIDED] ?? null;
        if ($texts === null) {
            return;
        }
        // Vorgabe vor 1.39 = heutige Vorgabe mit den alten Sätzen
        $old = static fn (string $text): string => str_replace(
            array_values(Migration1795002110ComplaintMail::REPRODUCTION_SENTENCES),
            array_keys(Migration1795002110ComplaintMail::REPRODUCTION_SENTENCES),
            $text
        );
        $rows = $connection->fetchAllAssociative(
            'SELECT t.mail_template_id, t.language_id, t.content_html, t.content_plain FROM mail_template_translation t
             JOIN mail_template m ON m.id = t.mail_template_id
             JOIN mail_template_type y ON y.id = m.mail_template_type_id
             WHERE y.technical_name = :type',
            ['type' => Migration1795002110ComplaintMail::TYPE_DECIDED]
        );
        $now = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.v');
        foreach ($rows as $row) {
            foreach (['de', 'en'] as $lang) {
                if (!isset($texts[$lang])) {
                    continue;
                }
                $set = [];
                if ((string) $row['content_html'] === $old($texts[$lang]['html'])) {
                    $set['content_html'] = $texts[$lang]['html'];
                }
                if ((string) $row['content_plain'] === $old($texts[$lang]['plain'])) {
                    $set['content_plain'] = $texts[$lang]['plain'];
                }
                if ($set !== []) {
                    $connection->update('mail_template_translation', $set + ['updated_at' => $now],
                        ['mail_template_id' => $row['mail_template_id'], 'language_id' => $row['language_id']]);
                    break;
                }
            }
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
