<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * „Abweichung von der Bestellung“ (Vertrag 1.53, admin-api.md 5.35.2): Tabelle `ld_ordo_deviation`. Eine Zeile je Job und Merkmal
 * (`source_plugin` + `job_id` + `source_key`); `revision` ist die zuletzt verarbeitete des Jobs. Keine Fremdschlüssel (lose Kopplung
 * an Opus und die Bestellung, wie die anderen Ordo-Tabellen mit fremden IDs). `text_edited` merkt, ob der Kundenservice den
 * Hinweistext von Hand geändert hat (dann wird er bei einem geänderten Wert nicht neu vorbelegt). Zweimal ausführbar.
 */
class Migration1795004850Deviation extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795004850;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_ordo_deviation` (
    `id` BINARY(16) NOT NULL,
    `source_plugin` VARCHAR(32) NOT NULL,
    `job_id` BINARY(16) NOT NULL,
    `source_key` VARCHAR(190) NOT NULL,
    `revision` INT NOT NULL DEFAULT 0,
    `last_event_id` VARCHAR(64) NULL,
    `ordo_order_id` BINARY(16) NOT NULL,
    `order_id` BINARY(16) NOT NULL,
    `position_id` BINARY(16) NULL,
    `line_item_id` BINARY(16) NULL,
    `label` JSON NOT NULL,
    `ordered` JSON NOT NULL,
    `changed` JSON NOT NULL,
    `reported_by` JSON NULL,
    `reported_at` DATETIME(3) NULL,
    `customer_text` VARCHAR(500) NOT NULL,
    `text_edited` TINYINT(1) NOT NULL DEFAULT 0,
    `decision` VARCHAR(16) NULL,
    `charge_id` BINARY(16) NULL,
    `state` VARCHAR(16) NOT NULL,
    `decided_by` JSON NULL,
    `decided_at` DATETIME(3) NULL,
    `reason` VARCHAR(1000) NULL,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq.ld_ordo_deviation.source` (`source_plugin`, `job_id`, `source_key`),
    KEY `idx.ld_ordo_deviation.ordo_order` (`ordo_order_id`, `state`),
    KEY `idx.ld_ordo_deviation.order` (`order_id`, `state`),
    KEY `idx.ld_ordo_deviation.position` (`position_id`, `state`),
    CONSTRAINT `json.ld_ordo_deviation.label` CHECK (JSON_VALID(`label`)),
    CONSTRAINT `json.ld_ordo_deviation.ordered` CHECK (JSON_VALID(`ordered`)),
    CONSTRAINT `json.ld_ordo_deviation.changed` CHECK (JSON_VALID(`changed`)),
    CONSTRAINT `json.ld_ordo_deviation.reported_by` CHECK (JSON_VALID(`reported_by`)),
    CONSTRAINT `json.ld_ordo_deviation.decided_by` CHECK (JSON_VALID(`decided_by`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
