<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Stationen Stufe 2 „Eine Akte, ein Weg, gleiche Knöpfe“ (Vertrag 1.22, admin-api.md 5.13):
 * - `ld_ordo_position`: Kennzeichen „Weg verlassen“ (`off_path`, `off_path_info`, 5.13.9), Wareneingang (`goods_in`) und
 *   Lagerprüfung (`stock_check`, 5.13.8);
 * - `ld_ordo_task`: Arbeitsplatz, zuständige Person und Angebot (5.13.7, E5), ohne Fremdschlüssel (lose Bezüge).
 */
class Migration1795002800StationPath extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795002800;
    }

    public function update(Connection $connection): void
    {
        $columns = array_map('strtolower', array_column($connection->fetchAllAssociative('SHOW COLUMNS FROM `ld_ordo_position`'), 'Field'));
        if (!\in_array('off_path', $columns, true)) {
            $connection->executeStatement(<<<'SQL'
ALTER TABLE `ld_ordo_position`
    ADD COLUMN `off_path` TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN `off_path_info` JSON NULL,
    ADD COLUMN `goods_in` JSON NULL,
    ADD COLUMN `stock_check` JSON NULL,
    ADD KEY `idx.ld_ordo_position.off_path` (`off_path`),
    ADD CONSTRAINT `json.ld_ordo_position.off_path_info` CHECK (JSON_VALID(`off_path_info`)),
    ADD CONSTRAINT `json.ld_ordo_position.goods_in` CHECK (JSON_VALID(`goods_in`)),
    ADD CONSTRAINT `json.ld_ordo_position.stock_check` CHECK (JSON_VALID(`stock_check`))
SQL);
        }

        $columns = array_map('strtolower', array_column($connection->fetchAllAssociative('SHOW COLUMNS FROM `ld_ordo_task`'), 'Field'));
        if (!\in_array('workspace_id', $columns, true)) {
            $connection->executeStatement(<<<'SQL'
ALTER TABLE `ld_ordo_task`
    ADD COLUMN `workspace_id` BINARY(16) NULL,
    ADD COLUMN `assigned_user_id` BINARY(16) NULL,
    ADD COLUMN `offer_id` BINARY(16) NULL,
    ADD KEY `idx.ld_ordo_task.workspace` (`workspace_id`),
    ADD KEY `idx.ld_ordo_task.assigned_user` (`assigned_user_id`),
    ADD KEY `idx.ld_ordo_task.offer` (`offer_id`)
SQL);
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
