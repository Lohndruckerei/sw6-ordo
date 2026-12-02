<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Z4 „Ziel zuerst“: Storno einzelner Positionen einer Lieferantenbestellung (Teilstorno, Benutzer 2026-12-02).
 * `cancellations` = Liste {lineItemIds, reason, userName, cancelledAt, message}; sind alle Positionen storniert,
 * steht die Bestellung auf `cancelled`.
 */
class Migration1795000300SupplierOrderCancel extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795000300;
    }

    public function update(Connection $connection): void
    {
        $columns = array_column($connection->fetchAllAssociative('SHOW COLUMNS FROM `ld_ordo_supplier_order`'), 'Field');
        if (!\in_array('cancellations', $columns, true)) {
            $connection->executeStatement(<<<'SQL'
ALTER TABLE `ld_ordo_supplier_order`
    ADD COLUMN `cancellations` JSON NULL AFTER `payload`,
    ADD CONSTRAINT `json.ld_ordo_supplier_order.cancellations` CHECK (JSON_VALID(`cancellations`))
SQL);
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
