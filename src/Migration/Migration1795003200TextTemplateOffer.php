<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Core\Ordo\Service6\TextTemplateRules;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Stationen Stufe 6 (Vertrag 1.26, admin-api.md 5.17.2/5.17.3): pflegbare Textbausteine `ld_ordo_text_template` mit den
 * Vorgaben (die drei aus 1.25 plus Angebot, Anfrage, Retoure, Datenservice) und Felder zum Nachfassen an `ld_ordo_offer`.
 * Vorhandene Bausteine bleiben unverändert (Änderungen im Admin bleiben).
 */
class Migration1795003200TextTemplateOffer extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795003200;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_ordo_text_template` (
    `id` BINARY(16) NOT NULL,
    `technical_name` VARCHAR(64) NOT NULL,
    `contexts` JSON NULL,
    `texts` JSON NOT NULL,
    `active` TINYINT(1) NOT NULL DEFAULT 1,
    `position` INT NOT NULL DEFAULT 0,
    `updated_by` VARCHAR(255) NULL,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq.ld_ordo_text_template.technical_name` (`technical_name`),
    CONSTRAINT `json.ld_ordo_text_template.contexts` CHECK (JSON_VALID(`contexts`)),
    CONSTRAINT `json.ld_ordo_text_template.texts` CHECK (JSON_VALID(`texts`))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);

        $now = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.v');
        foreach (TextTemplateRules::defaults() as $position => $template) {
            $exists = $connection->fetchOne('SELECT 1 FROM `ld_ordo_text_template` WHERE `technical_name` = :name', ['name' => $template['technicalName']]);
            if ($exists !== false) {
                continue;
            }
            $connection->insert('ld_ordo_text_template', [
                'id' => Uuid::randomBytes(),
                'technical_name' => $template['technicalName'],
                'contexts' => json_encode($template['contexts'], \JSON_THROW_ON_ERROR),
                'texts' => json_encode($template['texts'], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE),
                'active' => 1,
                'position' => ($position + 1) * 10,
                'created_at' => $now,
            ]);
        }

        foreach ([
            'closed_reason' => 'VARCHAR(32) NULL',
            'closed_note' => 'VARCHAR(1000) NULL',
            'closed_at' => 'DATETIME(3) NULL',
            'closed_by' => 'VARCHAR(255) NULL',
            'customer_name' => 'VARCHAR(255) NULL',
        ] as $column => $type) {
            if (!$this->columnExists($connection, 'ld_ordo_offer', $column)) {
                $connection->executeStatement('ALTER TABLE `ld_ordo_offer` ADD COLUMN `' . $column . '` ' . $type);
            }
        }
        // Kundenname bei angemeldeten Kunden nachtragen (Firma, sonst Vor- und Nachname)
        $connection->executeStatement(<<<'SQL'
UPDATE `ld_ordo_offer` o
JOIN `customer` c ON c.`id` = o.`customer_id`
SET o.`customer_name` = IF(c.`company` IS NOT NULL AND c.`company` <> '', c.`company`, TRIM(CONCAT(c.`first_name`, ' ', c.`last_name`)))
WHERE o.`customer_name` IS NULL
SQL);
        if (!$this->hasIndex($connection, 'ld_ordo_offer', 'idx.ld_ordo_offer.status_valid')) {
            $connection->executeStatement('ALTER TABLE `ld_ordo_offer` ADD INDEX `idx.ld_ordo_offer.status_valid` (`status`, `valid_until`)');
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    private function hasIndex(Connection $connection, string $table, string $index): bool
    {
        return $connection->fetchOne('SHOW INDEX FROM `' . $table . '` WHERE Key_name = :name', ['name' => $index]) !== false;
    }
}
