<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Volltest 2 Teil 2, G-31 (22.12.): Der Flow „Ordo: Neue Reklamation (Mitarbeiter)“ schickte an den Empfängertyp „Shop-Admin“,
 * also an die Adresse des Admin-Benutzers (im Testsystem `user@example.com`). Er schickt jetzt an das Postfach des Shops
 * (Einstellungen → Stammdaten → E-Mail-Adresse, `core.basicInformation.email`) als eigenen Empfänger; die Adresse bleibt in der
 * Aktion „E-Mail senden“ des Flows änderbar (Shopware-Standard, keine eigene Einstellung). Nur wenn die Aktion noch unverändert
 * auf „Shop-Admin“ steht und eine Shop-Adresse eingetragen ist; sonst bleibt alles, wie es ist. Zweimal ausführbar.
 */
class Migration1795004610ComplaintStaffRecipient extends MigrationStep
{
    public const DESCRIPTION_OLD = 'Meldet eine neue Reklamation an die Shop-Admins; Empfänger in der Aktion „E-Mail senden“ änderbar.';
    public const DESCRIPTION_NEW = 'Meldet eine neue Reklamation an das Postfach des Shops (Stammdaten, E-Mail-Adresse); Empfänger in der Aktion „E-Mail senden“ änderbar.';

    public function getCreationTimestamp(): int
    {
        return 1795004610;
    }

    /**
     * Empfänger der internen Mail: Postfach des Shops, ohne eingetragene Adresse wie bisher „Shop-Admin“.
     *
     * @return array{type: string, data: array<string, string>}
     */
    public static function recipient(Connection $connection): array
    {
        $email = self::value($connection, 'core.basicInformation.email');
        if ($email === null || filter_var($email, \FILTER_VALIDATE_EMAIL) === false) {
            return ['type' => 'admin', 'data' => []];
        }

        return ['type' => 'custom', 'data' => [$email => self::value($connection, 'core.basicInformation.shopName') ?? $email]];
    }

    public function update(Connection $connection): void
    {
        $recipient = self::recipient($connection);
        if ($recipient['type'] !== 'custom') {
            return;
        }
        $flowId = Uuid::fromHexToBytes(Migration1795002110ComplaintMail::flowId(Migration1795002110ComplaintMail::TYPE_STAFF));
        $rows = $connection->fetchAllAssociative(
            "SELECT id, config FROM flow_sequence WHERE flow_id = :flow AND action_name = 'action.mail.send'",
            ['flow' => $flowId]
        );
        $written = false;
        foreach ($rows as $row) {
            $config = json_decode((string) $row['config'], true);
            if (!\is_array($config) || ($config['recipient']['type'] ?? null) !== 'admin') {
                continue;
            }
            $config['recipient'] = $recipient;
            $connection->update('flow_sequence', [
                'config' => json_encode($config, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE),
                'updated_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s.v'),
            ], ['id' => $row['id']]);
            $written = true;
        }
        $description = $connection->fetchOne('SELECT description FROM flow WHERE id = :id', ['id' => $flowId]);
        if (\is_string($description) && str_contains($description, self::DESCRIPTION_OLD)) {
            $connection->update('flow', ['description' => str_replace(self::DESCRIPTION_OLD, self::DESCRIPTION_NEW, $description)], ['id' => $flowId]);
            $written = true;
        }
        if ($written) {
            $this->registerIndexer($connection, 'flow.indexer');
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    private static function value(Connection $connection, string $key): ?string
    {
        $raw = $connection->fetchOne(
            'SELECT configuration_value FROM system_config WHERE configuration_key = :key AND sales_channel_id IS NULL',
            ['key' => $key]
        );
        $value = \is_string($raw) ? (json_decode($raw, true)['_value'] ?? null) : null;

        return \is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
