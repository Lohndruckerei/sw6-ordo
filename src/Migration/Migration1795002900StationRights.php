<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Stationen Stufe 3 „Rechte“ (Vertrag 1.23, admin-api.md 5.14):
 * - `ld_ordo_role`: Kennzeichen „von Ordo verwaltet“ je Shopware-Rolle (`manual` = Rolle von Hand pflegen) und was Ordo zuletzt
 *   automatisch gesetzt hat (`auto_privileges`, `auto_keys`), FK nur auf `acl_role` (löscht mit);
 * - `ld_ordo_workspace_role`: Zusatzstufen (`levels`) und die beim letzten Übernehmen berechneten Rechte (`privileges`).
 */
class Migration1795002900StationRights extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795002900;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_ordo_role` (
    `id` BINARY(16) NOT NULL,
    `acl_role_id` BINARY(16) NOT NULL,
    `manual` TINYINT(1) NOT NULL DEFAULT 0,
    `created_by_ordo` TINYINT(1) NOT NULL DEFAULT 0,
    `auto_privileges` JSON NULL,
    `auto_keys` JSON NULL,
    `applied_at` DATETIME(3) NULL,
    `applied_by_user_id` BINARY(16) NULL,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq.ld_ordo_role.acl_role_id` (`acl_role_id`),
    CONSTRAINT `fk.ld_ordo_role.acl_role_id` FOREIGN KEY (`acl_role_id`)
        REFERENCES `acl_role` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);

        $columns = array_map('strtolower', array_column($connection->fetchAllAssociative('SHOW COLUMNS FROM `ld_ordo_workspace_role`'), 'Field'));
        if (!\in_array('levels', $columns, true)) {
            $connection->executeStatement('ALTER TABLE `ld_ordo_workspace_role` ADD COLUMN `levels` JSON NULL, ADD COLUMN `privileges` JSON NULL');
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
