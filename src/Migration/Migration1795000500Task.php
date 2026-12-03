<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Aufgabenliste (Vertrag admin-api.md 5.1, KONZEPT 1/7, E7, E18): Tabelle `ld_ordo_task`.
 * `open_key` ist nur bei offenen Aufgaben gefüllt und eindeutig → höchstens eine offene Aufgabe je Art + Schlüssel,
 * auch wenn zwei Ereignisse gleichzeitig kommen. Recht `ld_ordo_task:read` für alle Rollen mit Ordo-Leserecht.
 */
class Migration1795000500Task extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795000500;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_ordo_task` (
    `id` BINARY(16) NOT NULL,
    `type` VARCHAR(32) NOT NULL,
    `area` VARCHAR(32) NOT NULL,
    `ordo_order_id` BINARY(16) NOT NULL,
    `position_id` BINARY(16) NULL,
    `source` VARCHAR(16) NOT NULL,
    `source_ref` VARCHAR(64) NULL,
    `status` VARCHAR(16) NOT NULL DEFAULT 'open',
    `dedupe_key` VARCHAR(80) NOT NULL,
    `open_key` VARCHAR(120) GENERATED ALWAYS AS (IF(`status` = 'open', CONCAT(`type`, ':', `dedupe_key`), NULL)) STORED,
    `snoozed_until` DATETIME(3) NULL,
    `due_at` DATETIME(3) NULL,
    `data` JSON NULL,
    `done_at` DATETIME(3) NULL,
    `done_by_user_id` BINARY(16) NULL,
    `done_reason` VARCHAR(500) NULL,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq.ld_ordo_task.open_key` (`open_key`),
    KEY `idx.ld_ordo_task.list` (`status`, `area`, `snoozed_until`),
    KEY `idx.ld_ordo_task.ordo_order` (`ordo_order_id`),
    KEY `idx.ld_ordo_task.position` (`position_id`),
    CONSTRAINT `json.ld_ordo_task.data` CHECK (JSON_VALID(`data`)),
    CONSTRAINT `fk.ld_ordo_task.ordo_order` FOREIGN KEY (`ordo_order_id`)
        REFERENCES `ld_ordo_order` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk.ld_ordo_task.position` FOREIGN KEY (`position_id`)
        REFERENCES `ld_ordo_position` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);

        // Vertrag 5.1: Aufgaben aller Bereiche lesbar für jede Ordo-Rolle
        $connection->executeStatement(<<<'SQL'
UPDATE `acl_role` SET `privileges` = JSON_ARRAY_APPEND(`privileges`, '$', 'ld_ordo_task:read')
WHERE JSON_CONTAINS(`privileges`, '"ld_ordo.viewer"') AND NOT JSON_CONTAINS(`privileges`, '"ld_ordo_task:read"')
SQL);
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
