<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Volltest 2 Teil 2 (22.12.), Reklamationsmails:
 * - V-15: „Neue Reklamation“ (intern) nennt die Herkunft in Worten („Telefon“ statt „phone“); im Textteil fehlten Zeilenumbrüche
 *   nach „Ware erhalten“ und nach den Positionen (Twig schluckt den ersten Zeilenumbruch nach einem Tag).
 * - V-16: „Reklamation eingegangen“ nennt die Meldefrist auch bei rechtzeitiger Meldung; Leerzeile nach den Positionen.
 * Ersetzt nur den ursprünglichen Wortlaut aus Migration 1795002110; von Hand geänderte Stellen bleiben. Zweimal ausführbar
 * (jeder neue Wortlaut enthält den alten Schlüssel nicht mehr bzw. nur verdoppelt, siehe Test).
 */
class Migration1795004600ComplaintMailWording extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795004600;
    }

    /** @return array<string, string> alter Wortlaut => neuer Wortlaut */
    public static function replacements(): array
    {
        $inTimeDe = '{% if not complaint.late and complaint.deadlineAt %}' . Migration1795002110ComplaintMail::IN_TIME_DE;
        $inTimeEn = '{% if not complaint.late and complaint.deadlineAt %}' . Migration1795002110ComplaintMail::IN_TIME_EN;

        return [
            // V-15 Herkunft in Worten
            'Herkunft: {{ complaint.channel }}' => 'Herkunft: ' . Migration1795002110ComplaintMail::CHANNELS_DE . '{{ ldChannels[complaint.channel] ?? complaint.channel }}',
            'Channel: {{ complaint.channel }}' => 'Channel: ' . Migration1795002110ComplaintMail::CHANNELS_EN . '{{ ldChannels[complaint.channel] ?? complaint.channel }}',
            // V-15 Zeilenumbrüche im Textteil der internen Mail
            "{% endif %}\n{% if complaint.late %}Nach der Meldefrist" => "{% endif %}\n\n{% if complaint.late %}Nach der Meldefrist",
            "{% endif %}\n{% if complaint.late %}After the notification period" => "{% endif %}\n\n{% if complaint.late %}After the notification period",
            ".\n{% endif %}\n{% for p in complaint.positions %}" => ".\n{% endif %}\n\n{% for p in complaint.positions %}",
            "{% endfor %}\n{% if not complaint.visibleToCustomer %}" => "{% endfor %}\n\n{% if not complaint.visibleToCustomer %}",
            // V-16 Eingangsbestätigung: Leerzeile nach den Positionen, Meldefrist bei rechtzeitiger Meldung
            "{% endfor %}\n{% if complaint.late %}Hinweis:" => "{% endfor %}\n\n{% if complaint.late %}Hinweis:",
            "{% endfor %}\n{% if complaint.late %}Please note:" => "{% endfor %}\n\n{% if complaint.late %}Please note:",
            "\n\n{% endif %}Sobald wir entschieden haben" => "\n\n{% endif %}" . $inTimeDe . "\n\n{% endif %}Sobald wir entschieden haben",
            "\n\n{% endif %}We will get back to you" => "\n\n{% endif %}" . $inTimeEn . "\n\n{% endif %}We will get back to you",
            "{% endif %}\n<p>Sobald wir entschieden haben" => "{% endif %}\n" . str_replace(Migration1795002110ComplaintMail::IN_TIME_DE, '<p>' . Migration1795002110ComplaintMail::IN_TIME_DE . '</p>', $inTimeDe) . "{% endif %}\n<p>Sobald wir entschieden haben",
            "{% endif %}\n<p>We will get back to you" => "{% endif %}\n" . str_replace(Migration1795002110ComplaintMail::IN_TIME_EN, '<p>' . Migration1795002110ComplaintMail::IN_TIME_EN . '</p>', $inTimeEn) . "{% endif %}\n<p>We will get back to you",
        ];
    }

    public function update(Connection $connection): void
    {
        $rows = $connection->fetchAllAssociative(
            'SELECT t.mail_template_id, t.language_id, t.content_html, t.content_plain FROM mail_template_translation t
             JOIN mail_template m ON m.id = t.mail_template_id
             JOIN mail_template_type y ON y.id = m.mail_template_type_id
             WHERE y.technical_name IN (:types)',
            ['types' => [Migration1795002110ComplaintMail::TYPE_CREATED, Migration1795002110ComplaintMail::TYPE_STAFF]],
            ['types' => \Doctrine\DBAL\ArrayParameterType::STRING]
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

    /** Neuer Wortlaut; schon umgestellte Vorlagen bleiben gleich. */
    public static function wording(string $text): string
    {
        if (str_contains($text, 'ldChannels') || str_contains($text, 'fristgerecht eingegangen') || str_contains($text, 'within the notification period')) {
            return $text;
        }

        return strtr($text, self::replacements());
    }
}
