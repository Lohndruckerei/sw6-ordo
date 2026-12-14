<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Datenservice nachberechnen (E20, Vertrag admin-api.md 1.26, 5.17.4): Tabelle `ld_ordo_charge`. Gebucht wird über
 * Pecunia (Position an der Bestellung); Ordo ändert die Bestellung nie selbst.
 */
class Migration1795003400Charge extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795003400;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_ordo_charge` (
    `id` BINARY(16) NOT NULL,
    `ordo_order_id` BINARY(16) NOT NULL,
    `order_id` BINARY(16) NOT NULL,
    `line_item_id` BINARY(16) NULL,
    `kind` VARCHAR(20) NOT NULL,
    `label` VARCHAR(255) NOT NULL,
    `minutes` INT NULL,
    `amount_net` DECIMAL(12,2) NOT NULL,
    `tax_rate` DECIMAL(6,2) NOT NULL,
    `amount_gross` DECIMAL(12,2) NOT NULL,
    `reason` VARCHAR(1000) NOT NULL,
    `agreement` JSON NOT NULL,
    `status` VARCHAR(20) NOT NULL,
    `charge_line_item_id` BINARY(16) NULL,
    `error` VARCHAR(1000) NULL,
    `user_id` BINARY(16) NULL,
    `user_name` VARCHAR(255) NULL,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    KEY `idx.ld_ordo_charge.ordo_order` (`ordo_order_id`, `created_at`),
    KEY `idx.ld_ordo_charge.order` (`order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
