<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Core\Ordo\Move\MoveDefaults;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * „Verschieben“ Etappe 2 (Vertrag 1.52, admin-api.md 5.34.11): Vorgabe-Grund „Station abgeschaltet“ für das Verlegen beim Abschalten einer
 * Station. Nur, wenn es ihn noch nicht gibt (auch abgeschaltet zählt: dann hat der Benutzer entschieden). Zweimal ausführbar.
 */
class Migration1795004800MoveStationOffReason extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795004800;
    }

    public function update(Connection $connection): void
    {
        if ($connection->fetchOne('SHOW TABLES LIKE ?', ['ld_ordo_move_reason']) === false) {
            return;
        }
        $exists = $connection->fetchOne(
            "SELECT 1 FROM `ld_ordo_move_reason` WHERE JSON_UNQUOTE(JSON_EXTRACT(`label`, '$.\"de-DE\"')) = :label LIMIT 1",
            ['label' => MoveDefaults::REASON_STATION_OFF],
        );
        if ($exists !== false) {
            return;
        }
        $position = (int) $connection->fetchOne('SELECT COALESCE(MAX(`position`), 0) FROM `ld_ordo_move_reason`') + 10;
        $connection->executeStatement(
            'INSERT INTO `ld_ordo_move_reason` (`id`, `label`, `active`, `position`, `workspace_ids`, `created_at`) VALUES (:id, :label, 1, :position, NULL, :now)',
            [
                'id' => Uuid::randomBytes(),
                'label' => json_encode(['de-DE' => MoveDefaults::REASON_STATION_OFF, 'en-GB' => MoveDefaults::REASON_STATION_OFF_EN], \JSON_UNESCAPED_UNICODE),
                'position' => $position,
                'now' => (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT),
            ],
        );
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
