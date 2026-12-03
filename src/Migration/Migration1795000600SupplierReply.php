<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Antworten der Lieferanten (LieferLotse ab 0.19.0, „Eingang auswerten“): Bestätigung an der Lieferantenbestellung
 * (`confirmed_at`, `confirmed_delivery_date`, `supplier_reference`, Status `confirmed`) und je Meldung eine Zeile in
 * `ld_ordo_supplier_reply` – die eindeutige `message_id` verhindert, dass dieselbe Meldung zweimal übernommen wird.
 * Bestellung und Akte nur per ID (lose wie LieferLotse), der Liefertermin wird nur gespeichert (Termine: Schritt 7).
 */
class Migration1795000600SupplierReply extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795000600;
    }

    public function update(Connection $connection): void
    {
        $columns = array_column($connection->fetchAllAssociative('SHOW COLUMNS FROM `ld_ordo_supplier_order`'), 'Field');
        if (!\in_array('confirmed_at', $columns, true)) {
            $connection->executeStatement(<<<'SQL'
ALTER TABLE `ld_ordo_supplier_order`
    ADD COLUMN `confirmed_at` DATETIME(3) NULL AFTER `sent_at`,
    ADD COLUMN `confirmed_delivery_date` DATE NULL AFTER `confirmed_at`,
    ADD COLUMN `supplier_reference` VARCHAR(128) NULL AFTER `confirmed_delivery_date`
SQL);
        }

        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_ordo_supplier_reply` (
    `id` BINARY(16) NOT NULL,
    `message_id` VARCHAR(64) NOT NULL,
    `type` VARCHAR(16) NOT NULL,
    `status` VARCHAR(16) NOT NULL,
    `ordo_order_id` BINARY(16) NULL,
    `supplier_order_id` BINARY(16) NULL,
    `supplier_order_number` VARCHAR(128) NULL,
    `data` JSON NULL,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq.ld_ordo_supplier_reply.message` (`message_id`),
    KEY `idx.ld_ordo_supplier_reply.supplier_order` (`supplier_order_id`),
    KEY `idx.ld_ordo_supplier_reply.ordo_order` (`ordo_order_id`),
    CONSTRAINT `json.ld_ordo_supplier_reply.data` CHECK (JSON_VALID(`data`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
