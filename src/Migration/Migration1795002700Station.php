<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Stationen und Arbeitsplätze, Stufe 1 „Baukasten“ (KONZEPT-STATIONEN Fassung 2, §4.2; Vertrag 1.21 Entwurf, admin-api.md 5.12).
 * Eigener Code-Bereich `Core/Ordo/Station`. Fremdschlüssel nur untereinander und auf `acl_role`; fremde IDs (Opus-Station,
 * Lieferant, Arbeitsplatz-Eintrag eines anderen Plugins) stehen nur in `config`.
 */
class Migration1795002700Station extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795002700;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_ordo_station` (
    `id` BINARY(16) NOT NULL,
    `type_key` VARCHAR(64) NOT NULL,
    `plugin` VARCHAR(32) NOT NULL,
    `name` VARCHAR(80) NOT NULL,
    `short_name` VARCHAR(16) NULL,
    `icon` VARCHAR(64) NULL,
    `color` VARCHAR(16) NULL,
    `kind` VARCHAR(16) NOT NULL,
    `config` JSON NULL,
    `active` TINYINT(1) NOT NULL DEFAULT 1,
    `hidden` TINYINT(1) NOT NULL DEFAULT 0,
    `hide_when_empty` TINYINT(1) NOT NULL DEFAULT 0,
    `position` INT NOT NULL DEFAULT 0,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    KEY `idx.ld_ordo_station.type` (`type_key`),
    CONSTRAINT `json.ld_ordo_station.config` CHECK (JSON_VALID(`config`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);

        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_ordo_workspace` (
    `id` BINARY(16) NOT NULL,
    `name` VARCHAR(80) NOT NULL,
    `icon` VARCHAR(64) NULL,
    `position` INT NOT NULL DEFAULT 0,
    `home_tiles` JSON NULL,
    `active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    CONSTRAINT `json.ld_ordo_workspace.home_tiles` CHECK (JSON_VALID(`home_tiles`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);

        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_ordo_workspace_station` (
    `id` BINARY(16) NOT NULL,
    `workspace_id` BINARY(16) NOT NULL,
    `station_id` BINARY(16) NOT NULL,
    `position` INT NOT NULL DEFAULT 0,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq.ld_ordo_workspace_station` (`workspace_id`, `station_id`),
    KEY `idx.ld_ordo_workspace_station.station` (`station_id`),
    CONSTRAINT `fk.ld_ordo_workspace_station.workspace_id` FOREIGN KEY (`workspace_id`)
        REFERENCES `ld_ordo_workspace` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk.ld_ordo_workspace_station.station_id` FOREIGN KEY (`station_id`)
        REFERENCES `ld_ordo_station` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);

        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_ordo_workspace_role` (
    `id` BINARY(16) NOT NULL,
    `workspace_id` BINARY(16) NOT NULL,
    `acl_role_id` BINARY(16) NOT NULL,
    `mode` VARCHAR(8) NOT NULL,
    `valid_until` DATETIME(3) NULL,
    `manual` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq.ld_ordo_workspace_role` (`workspace_id`, `acl_role_id`),
    KEY `idx.ld_ordo_workspace_role.role` (`acl_role_id`),
    CONSTRAINT `fk.ld_ordo_workspace_role.workspace_id` FOREIGN KEY (`workspace_id`)
        REFERENCES `ld_ordo_workspace` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk.ld_ordo_workspace_role.acl_role_id` FOREIGN KEY (`acl_role_id`)
        REFERENCES `acl_role` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
