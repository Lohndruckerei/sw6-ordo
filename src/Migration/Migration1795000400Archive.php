<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Ordo Archiv (KONZEPT 8a, E21, INTEGRATION „Ordo Archiv (Q21)“): unveränderbare Ablage der Druckdaten je Position.
 * Bestellung und Position nur per ID ohne Fremdschlüssel (lose); Bestellnummer und Positionstext als Schnappschuss.
 * Gelöschte Dateien behalten ihren Eintrag als Nachweis (`deleted_at`, `deletion`).
 *
 * Auftragsakte: `completed_at` (Abschluss = alle Positionen versendet, geliefert oder storniert; Beginn der
 * Aufbewahrungsfrist) und `archive_keep` („nicht löschen“). Recht `ld_ordo.archive` für alle Rollen mit Ordo-Leserecht.
 */
class Migration1795000400Archive extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795000400;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_ordo_archive_file` (
    `id` BINARY(16) NOT NULL,
    `order_id` BINARY(16) NOT NULL,
    `order_number` VARCHAR(64) NULL,
    `order_line_item_id` BINARY(16) NOT NULL,
    `position_label` VARCHAR(255) NULL,
    `source` VARCHAR(16) NOT NULL,
    `kind` VARCHAR(32) NOT NULL,
    `version` INT NOT NULL DEFAULT 1,
    `file_name` VARCHAR(255) NOT NULL,
    `path` VARCHAR(1024) NOT NULL,
    `sha256` CHAR(64) NOT NULL,
    `size` BIGINT UNSIGNED NOT NULL DEFAULT 0,
    `mime_type` VARCHAR(255) NULL,
    `stored_by` VARCHAR(255) NULL,
    `access_count` INT NOT NULL DEFAULT 0,
    `last_accessed_at` DATETIME(3) NULL,
    `deleted_at` DATETIME(3) NULL,
    `deletion` JSON NULL,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    KEY `idx.ld_ordo_archive_file.order` (`order_id`),
    KEY `idx.ld_ordo_archive_file.duplicate` (`order_line_item_id`, `kind`, `sha256`),
    KEY `idx.ld_ordo_archive_file.deleted` (`deleted_at`),
    CONSTRAINT `json.ld_ordo_archive_file.deletion` CHECK (JSON_VALID(`deletion`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);

        $columns = array_column($connection->fetchAllAssociative('SHOW COLUMNS FROM `ld_ordo_order`'), 'Field');
        if (!\in_array('completed_at', $columns, true)) {
            $connection->executeStatement('ALTER TABLE `ld_ordo_order` ADD COLUMN `completed_at` DATETIME(3) NULL AFTER `note`');
            $this->backfillCompletedAt($connection);
        }
        if (!\in_array('archive_keep', $columns, true)) {
            $connection->executeStatement(<<<'SQL'
ALTER TABLE `ld_ordo_order`
    ADD COLUMN `archive_keep` TINYINT(1) NOT NULL DEFAULT 0 AFTER `completed_at`,
    ADD COLUMN `archive_keep_reason` VARCHAR(500) NULL AFTER `archive_keep`
SQL);
        }

        $this->grantArchive($connection);
    }

    /**
     * Schon abgeschlossene Akten: Abschluss = letzter Statuswechsel im Protokoll (sonst Änderungs- bzw. Anlagedatum).
     */
    private function backfillCompletedAt(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
UPDATE `ld_ordo_order` o
SET o.`completed_at` = COALESCE(
    (SELECT MAX(e.`created_at`) FROM `ld_ordo_event` e WHERE e.`ordo_order_id` = o.`id` AND e.`type` = 'state_changed'),
    o.`updated_at`, o.`created_at`)
WHERE EXISTS (SELECT 1 FROM `ld_ordo_position` p WHERE p.`ordo_order_id` = o.`id`)
  AND NOT EXISTS (
    SELECT 1 FROM `ld_ordo_position` p
    LEFT JOIN `state_machine_state` s ON s.`id` = p.`state_id`
    WHERE p.`ordo_order_id` = o.`id` AND (s.`technical_name` IS NULL OR s.`technical_name` NOT IN ('shipped', 'delivered', 'cancelled'))
  )
SQL);
    }

    /**
     * KONZEPT 8a: Mitarbeiter von Ordo haben immer Zugriff aufs Archiv → Recht in allen Rollen mit `ld_ordo.viewer` ergänzen.
     */
    private function grantArchive(Connection $connection): void
    {
        foreach (['ld_ordo.archive', 'ld_ordo_archive_file:read'] as $privilege) {
            $connection->executeStatement(<<<'SQL'
UPDATE `acl_role` SET `privileges` = JSON_ARRAY_APPEND(`privileges`, '$', :privilege)
WHERE JSON_CONTAINS(`privileges`, '"ld_ordo.viewer"') AND NOT JSON_CONTAINS(`privileges`, JSON_QUOTE(:privilege))
SQL, ['privilege' => $privilege]);
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
