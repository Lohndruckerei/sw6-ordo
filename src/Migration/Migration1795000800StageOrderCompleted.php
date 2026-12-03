<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Service\StageEvents;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Statuskatalog (Vertrag admin-api.md 5.2): Auslöser `ordo.order.completed` → „Abgeschlossen“ für Kataloge, die
 * 1795000700 schon vorbelegt hat. Nur wenn der Stand `done` existiert und es für das Ereignis noch keinen Auslöser ohne
 * Schlüssel gibt; einen vom Betrieb gelöschten Stand legt die Migration nicht neu an.
 */
class Migration1795000800StageOrderCompleted extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795000800;
    }

    public function update(Connection $connection): void
    {
        $stageId = $connection->fetchOne("SELECT id FROM ld_ordo_stage WHERE technical_name = 'done'");
        if ($stageId === false) {
            return;
        }
        $exists = $connection->fetchOne(
            'SELECT 1 FROM ld_ordo_stage_trigger WHERE event_name = :name AND match_key IS NULL',
            ['name' => StageEvents::ORDO_ORDER_COMPLETED]
        );
        if ($exists !== false) {
            return;
        }
        $connection->insert('ld_ordo_stage_trigger', [
            'id' => Uuid::randomBytes(),
            'stage_id' => $stageId,
            'event_name' => StageEvents::ORDO_ORDER_COMPLETED,
            'match_key' => null,
            'active' => 1,
            'created_at' => (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT),
        ]);
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
