<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Core\Ordo\Move\MoveDefaults;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * „Verschieben“ (Vertrag 1.52, admin-api.md 5.34): Regeln „Von × Nach“ (`ld_ordo_move_rule`), Gründe (`ld_ordo_move_reason`),
 * Verschiebungen (`ld_ordo_move`), Schalter am Arbeitsplatz (`move_to_all`, `move_default_target`) und an der Position
 * (`hold_by_move_id`, `customer_freeze`). Vorgaben nur, wenn noch keine Regel bzw. kein Grund existiert (danach gehören sie dem
 * Benutzer); Arbeitsplätze werden über ihre Stationen erkannt (MoveDefaults), nie über Namen. Zweimal ausführbar.
 */
class Migration1795004790Move extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795004790;
    }

    public function update(Connection $connection): void
    {
        if ($connection->fetchOne('SHOW TABLES LIKE ?', ['ld_ordo_workspace']) === false) {
            return;
        }
        $this->column($connection, 'ld_ordo_workspace', 'move_to_all', 'TINYINT(1) NOT NULL DEFAULT 0');
        $this->column($connection, 'ld_ordo_workspace', 'move_default_target', 'TINYINT(1) NOT NULL DEFAULT 0');
        $this->column($connection, 'ld_ordo_position', 'hold_by_move_id', 'BINARY(16) NULL');
        if ($connection->fetchOne("SHOW COLUMNS FROM `ld_ordo_position` LIKE 'customer_freeze'") === false) {
            $connection->executeStatement('ALTER TABLE `ld_ordo_position` ADD COLUMN `customer_freeze` JSON NULL,
                ADD CONSTRAINT `json.ld_ordo_position.customer_freeze` CHECK (JSON_VALID(`customer_freeze`))');
        }

        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_ordo_move_rule` (
    `id` BINARY(16) NOT NULL,
    `from_workspace_id` BINARY(16) NOT NULL,
    `to_workspace_id` BINARY(16) NOT NULL,
    `scope` VARCHAR(16) NOT NULL,
    `station_ids` JSON NULL,
    `updated_by` VARCHAR(255) NULL,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq.ld_ordo_move_rule.pair` (`from_workspace_id`, `to_workspace_id`),
    KEY `idx.ld_ordo_move_rule.to` (`to_workspace_id`),
    CONSTRAINT `json.ld_ordo_move_rule.station_ids` CHECK (JSON_VALID(`station_ids`)),
    CONSTRAINT `fk.ld_ordo_move_rule.from_workspace_id` FOREIGN KEY (`from_workspace_id`)
        REFERENCES `ld_ordo_workspace` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk.ld_ordo_move_rule.to_workspace_id` FOREIGN KEY (`to_workspace_id`)
        REFERENCES `ld_ordo_workspace` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);

        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_ordo_move_reason` (
    `id` BINARY(16) NOT NULL,
    `label` JSON NOT NULL,
    `active` TINYINT(1) NOT NULL DEFAULT 1,
    `position` INT NOT NULL DEFAULT 0,
    `workspace_ids` JSON NULL,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    CONSTRAINT `json.ld_ordo_move_reason.label` CHECK (JSON_VALID(`label`)),
    CONSTRAINT `json.ld_ordo_move_reason.workspace_ids` CHECK (JSON_VALID(`workspace_ids`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);

        // Namen von Station und Arbeitsplatz werden mitgespeichert; keine Fremdschlüssel, damit der Datensatz das Löschen überlebt
        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_ordo_move` (
    `id` BINARY(16) NOT NULL,
    `batch_id` BINARY(16) NOT NULL,
    `level` VARCHAR(16) NOT NULL,
    `ordo_order_id` BINARY(16) NOT NULL,
    `order_id` BINARY(16) NULL,
    `position_id` BINARY(16) NULL,
    `from_workspace_id` BINARY(16) NULL,
    `from_workspace_name` VARCHAR(80) NULL,
    `from_station_id` BINARY(16) NULL,
    `from_station_name` VARCHAR(80) NULL,
    `to_workspace_id` BINARY(16) NULL,
    `to_workspace_name` VARCHAR(80) NULL,
    `to_station_id` BINARY(16) NULL,
    `to_station_name` VARCHAR(80) NULL,
    `reason_id` BINARY(16) NULL,
    `reason_label` VARCHAR(255) NULL,
    `text` VARCHAR(1000) NULL,
    `user_id` BINARY(16) NULL,
    `user_name` VARCHAR(255) NULL,
    `state` VARCHAR(16) NOT NULL,
    `execution` JSON NULL,
    `undo_of_move_id` BINARY(16) NULL,
    `return_of_move_id` BINARY(16) NULL,
    `started_at` DATETIME(3) NULL,
    `closed_at` DATETIME(3) NULL,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    KEY `idx.ld_ordo_move.position_state` (`position_id`, `state`),
    KEY `idx.ld_ordo_move.order` (`ordo_order_id`, `created_at`),
    KEY `idx.ld_ordo_move.to_station_state` (`to_station_id`, `state`),
    KEY `idx.ld_ordo_move.batch` (`batch_id`),
    CONSTRAINT `json.ld_ordo_move.execution` CHECK (JSON_VALID(`execution`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);

        $this->defaultRules($connection);
        $this->defaultReasons($connection);
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    private function column(Connection $connection, string $table, string $column, string $definition): void
    {
        if ($connection->fetchOne('SHOW COLUMNS FROM `' . $table . '` LIKE ?', [$column]) === false) {
            $connection->executeStatement('ALTER TABLE `' . $table . '` ADD COLUMN `' . $column . '` ' . $definition);
        }
    }

    private function defaultRules(Connection $connection): void
    {
        if ($connection->fetchOne('SELECT 1 FROM `ld_ordo_move_rule` LIMIT 1') !== false
            || $connection->fetchOne('SELECT 1 FROM `ld_ordo_workspace` WHERE `move_to_all` = 1 OR `move_default_target` = 1 LIMIT 1') !== false) {
            return;
        }
        $rows = $connection->fetchAllAssociative(
            'SELECT LOWER(HEX(w.`id`)) AS `w`, s.`type_key`, s.`plugin`
             FROM `ld_ordo_workspace` w
             LEFT JOIN `ld_ordo_workspace_station` ws ON ws.`workspace_id` = w.`id`
             LEFT JOIN `ld_ordo_station` s ON s.`id` = ws.`station_id`
             ORDER BY w.`position`, w.`name`',
        );
        $workspaces = [];
        foreach ($rows as $row) {
            $workspaces[$row['w']] ??= ['id' => $row['w'], 'stations' => []];
            if ($row['type_key'] !== null) {
                $workspaces[$row['w']]['stations'][] = ['typeKey' => (string) $row['type_key'], 'plugin' => $row['plugin']];
            }
        }
        $defaults = MoveDefaults::rules(array_values($workspaces));
        $now = (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        foreach ($defaults['rules'] as $rule) {
            $connection->executeStatement(
                'INSERT IGNORE INTO `ld_ordo_move_rule` (`id`, `from_workspace_id`, `to_workspace_id`, `scope`, `station_ids`, `updated_by`, `created_at`)
                 VALUES (:id, :from, :to, :scope, NULL, :by, :now)',
                ['id' => Uuid::randomBytes(), 'from' => Uuid::fromHexToBytes($rule['fromWorkspaceId']), 'to' => Uuid::fromHexToBytes($rule['toWorkspaceId']),
                    'scope' => $rule['scope'], 'by' => 'Vorgabe (Migration)', 'now' => $now],
            );
        }
        foreach (['move_to_all' => $defaults['moveToAll'], 'move_default_target' => $defaults['moveDefaultTarget']] as $column => $ids) {
            foreach ($ids as $id) {
                $connection->executeStatement('UPDATE `ld_ordo_workspace` SET `' . $column . '` = 1 WHERE `id` = :id', ['id' => Uuid::fromHexToBytes($id)]);
            }
        }
    }

    private function defaultReasons(Connection $connection): void
    {
        if ($connection->fetchOne('SELECT 1 FROM `ld_ordo_move_reason` LIMIT 1') !== false) {
            return;
        }
        $now = (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        foreach (MoveDefaults::REASONS as $index => [$de, $en]) {
            $connection->executeStatement(
                'INSERT INTO `ld_ordo_move_reason` (`id`, `label`, `active`, `position`, `workspace_ids`, `created_at`) VALUES (:id, :label, 1, :position, NULL, :now)',
                ['id' => Uuid::randomBytes(), 'label' => json_encode(['de-DE' => $de, 'en-GB' => $en], \JSON_UNESCAPED_UNICODE), 'position' => ($index + 1) * 10, 'now' => $now],
            );
        }
    }
}
