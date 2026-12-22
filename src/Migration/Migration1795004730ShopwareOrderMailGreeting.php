<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * F17 (Benutzer 22.12., DESIGN.md 7.50), Shopware-Standardmails rund um die Bestellung: Bestellbestätigung (`order_confirmation_mail`) und
 * alle Bestellstatus-Mails (`order.state.*`) beginnen mit „Guten Tag <Vorname Nachname>,“ statt „Herr/Frau <Nachname>“ (englisch
 * „Dear <Vorname Nachname>,“ statt „Mr./Mrs. …“), ohne Namen „Guten Tag,“ bzw. „Dear customer,“.
 *
 * Ersetzt nur die Anrede im Shopware-Auslieferungsstand (exakter Vergleich, de-DE und en-GB, HTML- und Textteil); von Hand angepasste
 * Anreden bleiben. Zweimal ausführbar: die neue Anrede enthält die alte nicht. Zahlungsmails (`order_transaction.state.*`) gehören
 * Pecunia und bleiben unberührt.
 */
class Migration1795004730ShopwareOrderMailGreeting extends MigrationStep
{
    /** Anrede im Auslieferungsstand von Shopware 6.7 (de-DE). */
    public const SHOPWARE_DE = "{% if order.orderCustomer.salutation and order.orderCustomer.salutation.salutationKey != 'not_specified' and not order.orderCustomer.company %}"
        . '{{ order.orderCustomer.salutation.translated.letterName }} {{ order.orderCustomer.lastName }}{% else %}Guten Tag {{ order.orderCustomer.firstName }} '
        . '{{ order.orderCustomer.lastName }}{% endif %},';

    /** Anrede im Auslieferungsstand von Shopware 6.7 (en-GB). */
    public const SHOPWARE_EN = "{% if order.orderCustomer.salutation %}{{ order.orderCustomer.salutation.translated.letterName ~ ' ' }}{% endif %}"
        . '{{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }},';

    public const CONFIRMATION = 'order_confirmation_mail';
    public const STATE_PREFIX = 'order.state.';

    public function getCreationTimestamp(): int
    {
        return 1795004730;
    }

    public function update(Connection $connection): void
    {
        $rows = $connection->fetchAllAssociative(
            'SELECT t.mail_template_id, t.language_id, t.content_html, t.content_plain FROM mail_template_translation t
             JOIN mail_template m ON m.id = t.mail_template_id
             JOIN mail_template_type y ON y.id = m.mail_template_type_id
             WHERE y.technical_name = :confirmation OR y.technical_name LIKE :state',
            ['confirmation' => self::CONFIRMATION, 'state' => self::STATE_PREFIX . '%']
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

    /** Neue Anrede statt der Shopware-Anrede; alles andere bleibt. */
    public static function greeting(string $text): string
    {
        return strtr($text, [
            self::SHOPWARE_DE => Migration1795004720MailGreeting::GREETING_DE,
            self::SHOPWARE_EN => Migration1795004720MailGreeting::GREETING_EN,
        ]);
    }
}
