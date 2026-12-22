<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * E-3 „Zahlung an einer Stelle“ (Vertrag 1.45, admin-api.md 5.28; Pecunia-Vertrag 2.0): Vorkasse-Erinnerungen und Zahlungsinformation
 * macht Pecunia. Pecunia hat Einstellungen und Stand vorher einmal übernommen. Hier schaltet Ordo nur ab, gelöscht wird nichts:
 * - `LdOrdo.config.paymentReminderActive` = false (JSON), damit Pecunias Übergangsprüfung sofort frei ist;
 * - die mitgelieferten Flows „Ordo: Zahlungserinnerung“ und „Ordo: Zahlungsinformation“ inaktiv (Mail-Vorlagen bleiben);
 * - die geplante Aufgabe `ld_ordo.payment_reminder` entfällt (Klasse gibt es nicht mehr).
 */
class Migration1795004700PaymentToPecunia extends MigrationStep
{
    public const TASK = 'ld_ordo.payment_reminder';
    public const ACTIVE_KEY = 'LdOrdo.config.paymentReminderActive';

    public function getCreationTimestamp(): int
    {
        return 1795004700;
    }

    public function update(Connection $connection): void
    {
        $now = (new \DateTimeImmutable())->format('Y-m-d H:i:s.v');
        $value = json_encode(['_value' => false], \JSON_THROW_ON_ERROR);
        $id = $connection->fetchOne('SELECT `id` FROM `system_config` WHERE `configuration_key` = :key AND `sales_channel_id` IS NULL', ['key' => self::ACTIVE_KEY]);
        if ($id !== false) {
            $connection->executeStatement('UPDATE `system_config` SET `configuration_value` = :value, `updated_at` = :now WHERE `id` = :id',
                ['value' => $value, 'now' => $now, 'id' => $id]);
        } else {
            $connection->executeStatement('INSERT INTO `system_config` (`id`, `configuration_key`, `configuration_value`, `sales_channel_id`, `created_at`) VALUES (:id, :key, :value, NULL, :now)',
                ['id' => Uuid::randomBytes(), 'key' => self::ACTIVE_KEY, 'value' => $value, 'now' => $now]);
        }

        $flows = array_map(static fn (string $hex): string => Uuid::fromHexToBytes($hex),
            [Migration1795001400PaymentReminder::reminderFlowId(), Migration1795001400PaymentReminder::infoFlowId()]);
        foreach ($flows as $flowId) {
            $connection->executeStatement('UPDATE `flow` SET `active` = 0, `updated_at` = :now WHERE `id` = :id', ['now' => $now, 'id' => $flowId]);
        }

        if ($connection->fetchOne('SHOW TABLES LIKE ?', ['scheduled_task']) !== false) {
            $connection->executeStatement('DELETE FROM `scheduled_task` WHERE `name` = :name', ['name' => self::TASK]);
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
