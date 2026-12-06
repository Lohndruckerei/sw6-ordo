<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Service\OrdoAcl;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Reklamationen (F29 a, Vertrag admin-api.md 1.10, 5.7.14): Reklamation mit Positionen, Kommentaren, Fotos, Historie und
 * Uploads in Stücken; `ld_ordo_supplier_order.complaint_id` für Ersatzbestellungen; privater Medienordner
 * „Ordo Reklamationen“; Rechte `ld_ordo.complaint` und `ld_ordo.complaint_decide` für die Rollenvorschläge.
 * Bezüge zu Shopware (Bestellung, Medien, Benutzer, Kunden) ohne Fremdschlüssel; innerhalb von Ordo mit.
 */
class Migration1795002100Complaint extends MigrationStep
{
    public const MEDIA_FOLDER_ENTITY = 'ld_ordo_complaint_media';

    public function getCreationTimestamp(): int
    {
        return 1795002100;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_ordo_complaint` (
    `id` BINARY(16) NOT NULL,
    `ordo_order_id` BINARY(16) NOT NULL,
    `order_id` BINARY(16) NOT NULL,
    `order_version_id` BINARY(16) NOT NULL,
    `number` VARCHAR(64) NOT NULL,
    `problem_type` VARCHAR(32) NOT NULL,
    `description` MEDIUMTEXT NOT NULL,
    `received_at` DATE NULL,
    `deadline_at` DATE NULL,
    `late` TINYINT(1) NOT NULL DEFAULT 0,
    `proposal_type` VARCHAR(32) NULL,
    `proposal_amount_net` DECIMAL(12,2) NULL,
    `proposal_amount_gross` DECIMAL(12,2) NULL,
    `proposal_percent` DECIMAL(5,2) NULL,
    `origin` VARCHAR(16) NOT NULL,
    `channel` VARCHAR(16) NOT NULL,
    `created_by_customer_id` BINARY(16) NULL,
    `created_by_user_id` BINARY(16) NULL,
    `created_by_name` VARCHAR(255) NULL,
    `visible_to_customer` TINYINT(1) NOT NULL DEFAULT 1,
    `state` VARCHAR(32) NOT NULL,
    `resolution` VARCHAR(32) NULL,
    `decision_reason` VARCHAR(5000) NULL,
    `decision_amount_net` DECIMAL(12,2) NULL,
    `decision_amount_gross` DECIMAL(12,2) NULL,
    `decision_percent` DECIMAL(5,2) NULL,
    `currency_id` BINARY(16) NULL,
    `currency_iso_code` VARCHAR(3) NULL,
    `decided_by_user_id` BINARY(16) NULL,
    `close_reason` VARCHAR(500) NULL,
    `submitted_at` DATETIME(3) NULL,
    `supplier_notified_at` DATETIME(3) NULL,
    `supplier_decided_at` DATETIME(3) NULL,
    `review_started_at` DATETIME(3) NULL,
    `decided_at` DATETIME(3) NULL,
    `execution_started_at` DATETIME(3) NULL,
    `resolved_at` DATETIME(3) NULL,
    `state_changed_at` DATETIME(3) NULL,
    `replacement_shipped_at` DATETIME(3) NULL,
    `settlement` JSON NULL,
    `supplier_notices` JSON NULL,
    `damage_reports` JSON NULL,
    `custom_fields` JSON NULL,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    KEY `idx.ld_ordo_complaint.ordo_order` (`ordo_order_id`),
    KEY `idx.ld_ordo_complaint.order` (`order_id`),
    KEY `idx.ld_ordo_complaint.number` (`number`),
    KEY `idx.ld_ordo_complaint.list` (`state`, `late`, `created_at`),
    KEY `idx.ld_ordo_complaint.customer` (`created_by_customer_id`),
    CONSTRAINT `json.ld_ordo_complaint.settlement` CHECK (JSON_VALID(`settlement`)),
    CONSTRAINT `json.ld_ordo_complaint.supplier_notices` CHECK (JSON_VALID(`supplier_notices`)),
    CONSTRAINT `json.ld_ordo_complaint.damage_reports` CHECK (JSON_VALID(`damage_reports`)),
    CONSTRAINT `json.ld_ordo_complaint.custom_fields` CHECK (JSON_VALID(`custom_fields`)),
    CONSTRAINT `fk.ld_ordo_complaint.ordo_order` FOREIGN KEY (`ordo_order_id`)
        REFERENCES `ld_ordo_order` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);

        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_ordo_complaint_position` (
    `id` BINARY(16) NOT NULL,
    `complaint_id` BINARY(16) NOT NULL,
    `position_id` BINARY(16) NOT NULL,
    `order_line_item_id` BINARY(16) NOT NULL,
    `reference` VARCHAR(64) NOT NULL,
    `counter` INT UNSIGNED NOT NULL,
    `position_number` VARCHAR(48) NULL,
    `position_index` INT NULL,
    `label` VARCHAR(255) NULL,
    `quantity` INT UNSIGNED NOT NULL,
    `target` VARCHAR(16) NULL,
    `supplier_id` BINARY(16) NULL,
    `shipment_ids` JSON NULL,
    `replacement` JSON NULL,
    `line_total_net` DECIMAL(12,2) NULL,
    `line_total_gross` DECIMAL(12,2) NULL,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq.ld_ordo_complaint_position.counter` (`position_id`, `counter`),
    KEY `idx.ld_ordo_complaint_position.complaint` (`complaint_id`),
    KEY `idx.ld_ordo_complaint_position.line_item` (`order_line_item_id`),
    KEY `idx.ld_ordo_complaint_position.reference` (`reference`),
    CONSTRAINT `json.ld_ordo_complaint_position.shipment_ids` CHECK (JSON_VALID(`shipment_ids`)),
    CONSTRAINT `json.ld_ordo_complaint_position.replacement` CHECK (JSON_VALID(`replacement`)),
    CONSTRAINT `fk.ld_ordo_complaint_position.complaint` FOREIGN KEY (`complaint_id`)
        REFERENCES `ld_ordo_complaint` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk.ld_ordo_complaint_position.position` FOREIGN KEY (`position_id`)
        REFERENCES `ld_ordo_position` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);

        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_ordo_complaint_comment` (
    `id` BINARY(16) NOT NULL,
    `complaint_id` BINARY(16) NOT NULL,
    `visibility` VARCHAR(16) NOT NULL,
    `author_type` VARCHAR(16) NOT NULL,
    `author_user_id` BINARY(16) NULL,
    `author_customer_id` BINARY(16) NULL,
    `author_name` VARCHAR(255) NULL,
    `message` VARCHAR(5000) NOT NULL,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    KEY `idx.ld_ordo_complaint_comment.complaint` (`complaint_id`, `created_at`),
    CONSTRAINT `fk.ld_ordo_complaint_comment.complaint` FOREIGN KEY (`complaint_id`)
        REFERENCES `ld_ordo_complaint` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);

        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_ordo_complaint_media` (
    `id` BINARY(16) NOT NULL,
    `complaint_id` BINARY(16) NOT NULL,
    `media_id` BINARY(16) NOT NULL,
    `comment_id` BINARY(16) NULL,
    `source` VARCHAR(16) NOT NULL,
    `file_name` VARCHAR(255) NOT NULL,
    `mime_type` VARCHAR(64) NOT NULL,
    `size` INT UNSIGNED NOT NULL,
    `uploaded_at` DATETIME(3) NOT NULL,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq.ld_ordo_complaint_media.media` (`complaint_id`, `media_id`),
    CONSTRAINT `fk.ld_ordo_complaint_media.complaint` FOREIGN KEY (`complaint_id`)
        REFERENCES `ld_ordo_complaint` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk.ld_ordo_complaint_media.comment` FOREIGN KEY (`comment_id`)
        REFERENCES `ld_ordo_complaint_comment` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);

        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_ordo_complaint_history` (
    `id` BINARY(16) NOT NULL,
    `complaint_id` BINARY(16) NOT NULL,
    `from_state` VARCHAR(32) NULL,
    `to_state` VARCHAR(32) NOT NULL,
    `at` DATETIME(3) NOT NULL,
    `user_id` BINARY(16) NULL,
    `user_name` VARCHAR(255) NULL,
    `actor_type` VARCHAR(16) NOT NULL,
    `reason` VARCHAR(5000) NULL,
    `source` VARCHAR(80) NOT NULL,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    KEY `idx.ld_ordo_complaint_history.complaint` (`complaint_id`, `at`),
    CONSTRAINT `fk.ld_ordo_complaint_history.complaint` FOREIGN KEY (`complaint_id`)
        REFERENCES `ld_ordo_complaint` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);

        // Uploads in Stücken (5.7.4); nur über DBAL, ohne DAL
        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_ordo_complaint_upload` (
    `id` BINARY(16) NOT NULL,
    `owner` VARCHAR(64) NOT NULL,
    `file_name` VARCHAR(255) NOT NULL,
    `size` INT UNSIGNED NOT NULL,
    `chunk_count` INT UNSIGNED NOT NULL,
    `state` VARCHAR(16) NOT NULL,
    `file_type` VARCHAR(8) NULL,
    `mime_type` VARCHAR(64) NULL,
    `media_id` BINARY(16) NULL,
    `expires_at` DATETIME(3) NOT NULL,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    KEY `idx.ld_ordo_complaint_upload.expires` (`state`, `expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);

        if (!$this->columnExists($connection, 'ld_ordo_supplier_order', 'complaint_id')) {
            $connection->executeStatement('ALTER TABLE `ld_ordo_supplier_order` ADD COLUMN `complaint_id` BINARY(16) NULL, ADD KEY `idx.ld_ordo_supplier_order.complaint` (`complaint_id`)');
        }

        $this->mediaFolder($connection);
        $this->grant($connection);
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    /** Privater Ordner „Ordo Reklamationen“ (Shopware-Medien, nie öffentlich). */
    private function mediaFolder(Connection $connection): void
    {
        $exists = $connection->fetchOne('SELECT 1 FROM `media_default_folder` WHERE `entity` = :entity', ['entity' => self::MEDIA_FOLDER_ENTITY]);
        if ($exists !== false) {
            return;
        }
        $now = (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        $defaultFolderId = Uuid::randomBytes();
        $configurationId = Uuid::randomBytes();
        $connection->insert('media_default_folder', ['id' => $defaultFolderId, 'entity' => self::MEDIA_FOLDER_ENTITY, 'created_at' => $now]);
        $connection->insert('media_folder_configuration', [
            'id' => $configurationId, 'create_thumbnails' => 0, 'private' => 1, 'no_association' => 1, 'created_at' => $now,
        ]);
        $connection->insert('media_folder', [
            'id' => Uuid::randomBytes(), 'default_folder_id' => $defaultFolderId, 'name' => 'Ordo Reklamationen',
            'media_folder_configuration_id' => $configurationId, 'use_parent_configuration' => 0, 'created_at' => $now,
        ]);
    }

    private function grant(Connection $connection): void
    {
        foreach (OrdoAcl::COMPLAINT_READ as $privilege) {
            $this->append($connection, OrdoAcl::VIEWER, $privilege);
        }
        // Rollenvorschläge (nur nach Namen, eigene Rollen bleiben unverändert)
        foreach (OrdoAcl::ROLES as $name => [, $keys]) {
            foreach ([OrdoAcl::COMPLAINT, OrdoAcl::COMPLAINT_DECIDE] as $key) {
                if (!\in_array($key, $keys, true)) {
                    continue;
                }
                $connection->executeStatement(
                    'UPDATE `acl_role` SET `privileges` = JSON_ARRAY_APPEND(`privileges`, \'$\', :privilege)
                     WHERE `name` = :name AND `deleted_at` IS NULL AND NOT JSON_CONTAINS(`privileges`, :quoted)',
                    ['privilege' => $key, 'name' => $name, 'quoted' => json_encode($key, \JSON_THROW_ON_ERROR)]
                );
            }
        }
    }

    private function append(Connection $connection, string $requiredKey, string $privilege): void
    {
        $connection->executeStatement(
            'UPDATE `acl_role` SET `privileges` = JSON_ARRAY_APPEND(`privileges`, \'$\', :privilege)
             WHERE JSON_CONTAINS(`privileges`, :required) AND NOT JSON_CONTAINS(`privileges`, :quoted)',
            [
                'privilege' => $privilege,
                'required' => json_encode($requiredKey, \JSON_THROW_ON_ERROR),
                'quoted' => json_encode($privilege, \JSON_THROW_ON_ERROR),
            ]
        );
    }
}
