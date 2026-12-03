<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Service\OrdoAcl;
use Lohndruckerei\Ordo\Service\StageCatalog;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Statuskatalog und Stand je Position (KONZEPT E25, Vertrag admin-api.md 5.2):
 * - `ld_ordo_stage` (+ Übersetzung) und `ld_ordo_stage_trigger` (je Ereignis + Schlüssel höchstens ein Auslöser,
 *   gesichert über die Spalte `match_slot`)
 * - am `ld_ordo_position` aktueller und letzter kundensichtbarer Stand mit Quelle (Ereignisname oder `manual`); Löschen eines Stands, den eine Position trägt,
 *   ist gesperrt (RESTRICT)
 * - Vorbelegung aus StageCatalog, nur wenn der Katalog leer ist
 * - Rechte: Lesen für alle Ordo-Rollen, Pflege mit `ld_ordo.admin`, `ld_ordo.stage` für die Ordo-Rollenvorschläge
 */
class Migration1795000700StageCatalog extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795000700;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_ordo_stage` (
    `id` BINARY(16) NOT NULL,
    `technical_name` VARCHAR(64) NOT NULL,
    `visibility` VARCHAR(16) NOT NULL DEFAULT 'customer',
    `area` VARCHAR(16) NOT NULL,
    `position` INT NOT NULL DEFAULT 0,
    `color_key` VARCHAR(16) NOT NULL DEFAULT 'neutral',
    `icon` VARCHAR(64) NULL,
    `active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq.ld_ordo_stage.technical_name` (`technical_name`),
    KEY `idx.ld_ordo_stage.area` (`area`, `position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);

        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_ordo_stage_translation` (
    `ld_ordo_stage_id` BINARY(16) NOT NULL,
    `language_id` BINARY(16) NOT NULL,
    `name` VARCHAR(255) NULL,
    `customer_text` LONGTEXT NULL,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`ld_ordo_stage_id`, `language_id`),
    CONSTRAINT `fk.ld_ordo_stage_translation.stage` FOREIGN KEY (`ld_ordo_stage_id`)
        REFERENCES `ld_ordo_stage` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk.ld_ordo_stage_translation.language` FOREIGN KEY (`language_id`)
        REFERENCES `language` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);

        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_ordo_stage_trigger` (
    `id` BINARY(16) NOT NULL,
    `stage_id` BINARY(16) NOT NULL,
    `event_name` VARCHAR(128) NOT NULL,
    `match_key` VARCHAR(64) NULL,
    `match_slot` VARCHAR(64) GENERATED ALWAYS AS (COALESCE(`match_key`, '')) STORED,
    `active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq.ld_ordo_stage_trigger.event` (`event_name`, `match_slot`),
    KEY `idx.ld_ordo_stage_trigger.stage` (`stage_id`),
    CONSTRAINT `fk.ld_ordo_stage_trigger.stage` FOREIGN KEY (`stage_id`)
        REFERENCES `ld_ordo_stage` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);

        $this->addPositionColumns($connection);
        $this->seed($connection);
        $this->grant($connection);
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    private function addPositionColumns(Connection $connection): void
    {
        $columns = array_map('strtolower', array_column($connection->fetchAllAssociative('SHOW COLUMNS FROM `ld_ordo_position`'), 'Field'));
        if (\in_array('stage_id', $columns, true)) {
            return;
        }
        $connection->executeStatement(<<<'SQL'
ALTER TABLE `ld_ordo_position`
    ADD COLUMN `stage_id` BINARY(16) NULL AFTER `hold_reason`,
    ADD COLUMN `stage_set_at` DATETIME(3) NULL AFTER `stage_id`,
    ADD COLUMN `customer_stage_id` BINARY(16) NULL AFTER `stage_set_at`,
    ADD COLUMN `customer_stage_set_at` DATETIME(3) NULL AFTER `customer_stage_id`,
    ADD COLUMN `stage_source` VARCHAR(128) NULL AFTER `stage_set_at`,
    ADD COLUMN `customer_stage_source` VARCHAR(128) NULL AFTER `customer_stage_set_at`,
    ADD KEY `idx.ld_ordo_position.stage` (`stage_id`),
    ADD KEY `idx.ld_ordo_position.customer_stage` (`customer_stage_id`),
    ADD CONSTRAINT `fk.ld_ordo_position.stage` FOREIGN KEY (`stage_id`)
        REFERENCES `ld_ordo_stage` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    ADD CONSTRAINT `fk.ld_ordo_position.customer_stage` FOREIGN KEY (`customer_stage_id`)
        REFERENCES `ld_ordo_stage` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
SQL);
    }

    /** Vorbelegung, nur in einen leeren Katalog. */
    private function seed(Connection $connection): void
    {
        if ((int) $connection->fetchOne('SELECT COUNT(*) FROM `ld_ordo_stage`') > 0) {
            return;
        }
        $languages = $this->languages($connection);
        $now = (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT);

        $ids = [];
        $positions = [];
        foreach (StageCatalog::STAGES as $technicalName => [$area, $visibility, $nameDe, $nameEn, $textDe, $textEn, $icon, $colorKey]) {
            $id = Uuid::randomBytes();
            $ids[$technicalName] = $id;
            $positions[$area] = ($positions[$area] ?? 0) + 10;
            $connection->insert('ld_ordo_stage', [
                'id' => $id,
                'technical_name' => $technicalName,
                'visibility' => $visibility,
                'area' => $area,
                'position' => $positions[$area],
                'icon' => $icon,
                'color_key' => $colorKey,
                'active' => 1,
                'created_at' => $now,
            ]);
            foreach ($languages as $languageId => $german) {
                $connection->insert('ld_ordo_stage_translation', [
                    'ld_ordo_stage_id' => $id,
                    'language_id' => $languageId,
                    'name' => $german ? $nameDe : $nameEn,
                    'customer_text' => $german ? $textDe : $textEn,
                    'created_at' => $now,
                ]);
            }
        }

        foreach (StageCatalog::TRIGGERS as [$eventName, $matchKey, $technicalName]) {
            $connection->insert('ld_ordo_stage_trigger', [
                'id' => Uuid::randomBytes(),
                'stage_id' => $ids[$technicalName],
                'event_name' => $eventName,
                'match_key' => $matchKey,
                'active' => 1,
                'created_at' => $now,
            ]);
        }
    }

    /**
     * Sprachen für die Vorbelegung: Systemsprache immer (Rückfall der DAL), dazu de-DE und en-GB, falls vorhanden.
     * Deutsch bekommen alle Sprachen mit Locale `de-*`, alle anderen Englisch.
     *
     * @return array<string, bool> Sprach-ID (binär) => deutsch?
     */
    private function languages(Connection $connection): array
    {
        $rows = $connection->fetchAllAssociative(
            'SELECT `language`.`id`, `locale`.`code` FROM `language` LEFT JOIN `locale` ON `locale`.`id` = `language`.`locale_id`
             WHERE `language`.`id` = :system OR `locale`.`code` IN (\'de-DE\', \'en-GB\')',
            ['system' => Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM)]
        );
        $result = [];
        foreach ($rows as $row) {
            $result[(string) $row['id']] = str_starts_with((string) ($row['code'] ?? ''), 'de-');
        }

        return $result;
    }

    private function grant(Connection $connection): void
    {
        // Lesen für alle Ordo-Rollen (Viewer)
        foreach (['ld_ordo_stage:read', 'ld_ordo_stage_translation:read', 'ld_ordo_stage_trigger:read'] as $privilege) {
            $this->append($connection, OrdoAcl::VIEWER, $privilege);
        }
        // Pflege des Katalogs mit ld_ordo.admin
        foreach (OrdoAcl::PRIVILEGES[OrdoAcl::ADMIN] as $privilege) {
            $this->append($connection, OrdoAcl::ADMIN, $privilege);
        }
        // Stand von Hand: bestehende Ordo-Rollenvorschläge (nur nach Namen, eigene Rollen bleiben unverändert)
        foreach (OrdoAcl::ROLES as $name => [, $keys]) {
            if (!\in_array(OrdoAcl::STAGE, $keys, true)) {
                continue;
            }
            $connection->executeStatement(
                'UPDATE `acl_role` SET `privileges` = JSON_ARRAY_APPEND(`privileges`, \'$\', :privilege)
                 WHERE `name` = :name AND `deleted_at` IS NULL AND NOT JSON_CONTAINS(`privileges`, :quoted)',
                ['privilege' => OrdoAcl::STAGE, 'name' => $name, 'quoted' => json_encode(OrdoAcl::STAGE, \JSON_THROW_ON_ERROR)]
            );
        }
    }

    private function append(Connection $connection, string $requiredKey, string $privilege): void
    {
        $connection->executeStatement(
            'UPDATE `acl_role` SET `privileges` = JSON_ARRAY_APPEND(`privileges`, \'$\', :privilege)
             WHERE JSON_CONTAINS(`privileges`, :required) AND NOT JSON_CONTAINS(`privileges`, :quoted)',
            [
                'privilege' => $privilege,
                'required' => json_encode($requiredKey, \JSON_THROW_ON_ERROR),
                'quoted' => json_encode($privilege, \JSON_THROW_ON_ERROR),
            ]
        );
    }
}
