<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Volltest 3 Teil 2, W-19: Die Mail „Retoure abgeschlossen“ nennt das Ergebnis für jede Entscheidung – auch „Nichts erstatten“
 * (bisher nur „… ist abgeschlossen.“) und eine Erstattung, deren Betrag erst Pecunia festlegt. Die Begründung aus dem
 * Entscheidungsdialog bleibt intern (Hilfetext „Für das Team und den Verlauf“) und kommt nicht in die Mail.
 * Im Textteil fehlte die Leerzeile vor dem Gruß (Twig schluckt den Zeilenumbruch nach einem Tag).
 * Ersetzt nur den ursprünglichen Wortlaut aus Migration 1795003500; von Hand geänderte Vorlagen bleiben. Zweimal ausführbar.
 */
class Migration1795004770ReturnResolvedMailResult extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795004770;
    }

    /** @return array<string, string> alter Wortlaut => neuer Wortlaut */
    public static function replacements(): array
    {
        $refundDe = 'Wir erstatten Ihnen {{ return.amountGross|currency(return.currencyIsoCode ?: \'EUR\') }}{% if return.documentNumber %} (Gutschrift {{ return.documentNumber }}){% endif %}.';
        $refundEn = 'We will refund {{ return.amountGross|currency(return.currencyIsoCode ?: \'EUR\') }}{% if return.documentNumber %} (credit note {{ return.documentNumber }}){% endif %}.';
        $replDe = 'Sie erhalten Ersatz; wir melden uns mit dem Liefertermin.';
        $replEn = 'You will receive a replacement; we will let you know the delivery date.';
        $agreedDe = 'Wir erstatten Ihnen den vereinbarten Betrag; die Gutschrift folgt.';
        $agreedEn = 'We will refund the agreed amount; the credit note will follow.';
        $noneDe = 'Eine Erstattung oder einen Ersatz gibt es für diese Rücksendung nicht. Bei Fragen antworten Sie einfach auf diese E-Mail.';
        $noneEn = 'There is no refund or replacement for this return. If you have any questions, simply reply to this email.';
        $refundKinds = "return.resolution in ['refund_full', 'refund_partial']";

        $html = static fn (string $refund, string $agreed, string $repl, string $none): string => '{% if return.amountGross %}<p>' . $refund . '</p>'
            . '{% elseif ' . $refundKinds . ' %}<p>' . $agreed . '</p>'
            . '{% elseif return.resolution == \'replacement\' %}<p>' . $repl . '</p>'
            . '{% elseif return.resolution == \'none\' %}<p>' . $none . '</p>{% endif %}';
        $plain = static fn (string $refund, string $agreed, string $repl, string $none): string => "\n\n{% if return.amountGross %}" . $refund . "\n\n"
            . '{% elseif ' . $refundKinds . ' %}' . $agreed . "\n\n"
            . "{% elseif return.resolution == 'replacement' %}" . $repl . "\n\n"
            . "{% elseif return.resolution == 'none' %}" . $none . "\n\n{% endif %}\n";

        return [
            '{% if return.amountGross %}<p>' . $refundDe . '</p>{% endif %}{% if return.resolution == \'replacement\' %}<p>' . $replDe . '</p>{% endif %}'
                => $html($refundDe, $agreedDe, $replDe, $noneDe),
            '{% if return.amountGross %}<p>' . $refundEn . '</p>{% endif %}{% if return.resolution == \'replacement\' %}<p>' . $replEn . '</p>{% endif %}'
                => $html($refundEn, $agreedEn, $replEn, $noneEn),
            "\n{% if return.amountGross %}" . $refundDe . "\n{% endif %}{% if return.resolution == 'replacement' %}" . $replDe . "\n{% endif %}\n"
                => $plain($refundDe, $agreedDe, $replDe, $noneDe),
            "\n{% if return.amountGross %}" . $refundEn . "\n{% endif %}{% if return.resolution == 'replacement' %}" . $replEn . "\n{% endif %}\n"
                => $plain($refundEn, $agreedEn, $replEn, $noneEn),
        ];
    }

    /** Neuer Wortlaut; schon umgestellte oder von Hand geänderte Vorlagen bleiben gleich. */
    public static function wording(string $text): string
    {
        return strtr($text, self::replacements());
    }

    public function update(Connection $connection): void
    {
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
