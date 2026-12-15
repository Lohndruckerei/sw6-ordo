<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Service\HolidayRules;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Zentraler Arbeitstage-Kalender (Vertrag 1.29, admin-api.md 5.19): Tabelle `ld_ordo_calendar_entry` und einmalige Übernahme der bisherigen
 * Einstellungen der Reklamationsfristen (`complaintHolidayRegion` → `LdOrdo.calendar.region`, `complaintExtraHolidays` → Einträge `closed`).
 * Läuft sie noch einmal, ändert sie nichts (Bundesland nur, wenn noch keins gesetzt ist; Einträge nur, wenn die Tabelle leer ist).
 */
class Migration1795003800Calendar extends MigrationStep
{
    public const IMPORT_NAME = 'Übernommen aus den Reklamationsfristen';

    public function getCreationTimestamp(): int
    {
        return 1795003800;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_ordo_calendar_entry` (
    `id` BINARY(16) NOT NULL,
    `name` VARCHAR(120) NOT NULL,
    `date_from` DATE NOT NULL,
    `date_to` DATE NOT NULL,
    `yearly` TINYINT(1) NOT NULL DEFAULT 0,
    `kinds` JSON NOT NULL,
    `carrier` VARCHAR(32) NULL,
    `note` TEXT NULL,
    `updated_by` VARCHAR(255) NULL,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    KEY `idx.ld_ordo_calendar_entry.dates` (`date_from`, `date_to`),
    CONSTRAINT `json.ld_ordo_calendar_entry.kinds` CHECK (JSON_VALID(`kinds`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);

        $config = static fn (string $key): mixed => ($raw = $connection->fetchOne(
            'SELECT `configuration_value` FROM `system_config` WHERE `configuration_key` = :key AND `sales_channel_id` IS NULL',
            ['key' => $key]
        )) === false ? null : (json_decode((string) $raw, true)['_value'] ?? null);
        $now = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.v');

        $region = HolidayRules::region($config('LdOrdo.config.complaintHolidayRegion'));
        if ($config('LdOrdo.calendar.region') === null) {
            $connection->insert('system_config', [
                'id' => Uuid::randomBytes(),
                'configuration_key' => 'LdOrdo.calendar.region',
                'configuration_value' => json_encode(['_value' => $region], \JSON_THROW_ON_ERROR),
                'sales_channel_id' => null,
                'created_at' => $now,
            ]);
        }

        if ($connection->fetchOne('SELECT COUNT(*) FROM `ld_ordo_calendar_entry`') > 0) {
            return;
        }
        foreach (HolidayRules::extra($config('LdOrdo.config.complaintExtraHolidays')) as $day) {
            $yearly = \strlen($day) === 5;
            $date = $yearly ? '2026-' . $day : $day;
            $connection->insert('ld_ordo_calendar_entry', [
                'id' => Uuid::randomBytes(),
                'name' => self::IMPORT_NAME,
                'date_from' => $date,
                'date_to' => $date,
                'yearly' => $yearly ? 1 : 0,
                'kinds' => '["closed"]',
                'updated_by' => 'Ordo',
                'created_at' => $now,
            ]);
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
