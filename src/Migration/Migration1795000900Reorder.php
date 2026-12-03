<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Kennzeichen „Nachbestellung“ (Proba Q49, Vertrag admin-api.md 0.7): `ld_ordo_position.reorder` (JSON, Quelle und ob
 * Druckdaten übernommen wurden) und `ld_ordo_order.is_reorder` (für den Filter der Auftragsliste). Nur Spalten, keine Daten.
 */
class Migration1795000900Reorder extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795000900;
    }

    public function update(Connection $connection): void
    {
        if (!$this->hasColumn($connection, 'ld_ordo_position', 'reorder')) {
            $connection->executeStatement('ALTER TABLE `ld_ordo_position` ADD COLUMN `reorder` JSON NULL AFTER `customer_stage_source`');
        }
        if (!$this->hasColumn($connection, 'ld_ordo_order', 'is_reorder')) {
            $connection->executeStatement('ALTER TABLE `ld_ordo_order` ADD COLUMN `is_reorder` TINYINT(1) NOT NULL DEFAULT 0 AFTER `archive_keep_reason`,
                ADD KEY `idx.ld_ordo_order.is_reorder` (`is_reorder`)');
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    private function hasColumn(Connection $connection, string $table, string $column): bool
    {
        return \in_array($column, array_map('strtolower', array_column($connection->fetchAllAssociative('SHOW COLUMNS FROM `' . $table . '`'), 'Field')), true);
    }
}
