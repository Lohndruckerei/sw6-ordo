<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Tempo für das Protokoll `ld_ordo_event` (Nachtprüfung 2026-12-06): Die Duplikat- und Standprüfungen fragen bei jedem
 * Opus-, Vectura- und LieferLotse-Ereignis nach `position_id` + `type` (StageService, InternalShipmentService,
 * PositionStageProvider) bzw. nach `ordo_order_id` + `type` (SupplierReplyService, StageService, PositionStageProvider).
 * Ohne passenden Index las MySQL dafür die ganze Tabelle bzw. alle Einträge der Akte.
 *
 * - `idx.ld_ordo_event.position_type` (`position_id`, `type`)
 * - `idx.ld_ordo_event.order_type` (`ordo_order_id`, `type`, `created_at`); der bisherige Index (`ordo_order_id`,
 *   `created_at`) bleibt für das Protokoll der Akte (alle Arten, nach Zeit sortiert) und den Fremdschlüssel.
 *
 * Legt nur an, was fehlt (zweimal ausführbar).
 */
class Migration1795002200EventIndex extends MigrationStep
{
    public const INDEXES = [
        'idx.ld_ordo_event.position_type' => '(`position_id`, `type`)',
        'idx.ld_ordo_event.order_type' => '(`ordo_order_id`, `type`, `created_at`)',
    ];

    public function getCreationTimestamp(): int
    {
        return 1795002200;
    }

    public function update(Connection $connection): void
    {
        foreach (self::INDEXES as $name => $columns) {
            $exists = $connection->fetchOne(
                'SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND INDEX_NAME = :name LIMIT 1',
                ['table' => 'ld_ordo_event', 'name' => $name]
            );
            if ($exists === false) {
                $connection->executeStatement(\sprintf('ALTER TABLE `ld_ordo_event` ADD INDEX `%s` %s', $name, $columns));
            }
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
