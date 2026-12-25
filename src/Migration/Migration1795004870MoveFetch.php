<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Core\Ordo\Move\MoveDefaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Werkzeugkasten (Vertrag 1.53.7, admin-api.md 5.34.15):
 * - `ld_ordo_workspace.fetch_scope` (`none|visited|any`, „Zu mir holen“). Vorgabe nur beim Anlegen der Spalte: Kundenservice und Chef `any`,
 *   alle anderen `visited` (MoveDefaults::fetchScopes(), erkannt an den Stationen wie 5.34.2). Danach gehört der Wert dem Benutzer.
 * - `ld_ordo_move.kind` (`move` bzw. `fetch`): Art der Verschiebung; alte Datensätze sind `move`.
 * - `ld_ordo_position.work_started` (JSON): zuletzt gemeldetes Ereignis „begonnen“ eines Fach-Plugins (Name, Plugin, Person, Zeit) für die
 *   Warnung „Daran wird gerade gearbeitet“ beim Holen. Nur intern, nicht in der DAL.
 * Zweimal ausführbar.
 */
class Migration1795004870MoveFetch extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795004870;
    }

    public function update(Connection $connection): void
    {
        if ($connection->fetchOne('SHOW TABLES LIKE ?', ['ld_ordo_workspace']) !== false
            && $connection->fetchOne("SHOW COLUMNS FROM `ld_ordo_workspace` LIKE 'fetch_scope'") === false) {
            $connection->executeStatement("ALTER TABLE `ld_ordo_workspace` ADD COLUMN `fetch_scope` VARCHAR(16) NOT NULL DEFAULT 'visited'");
            foreach (MoveDefaults::fetchScopes(self::workspaces($connection)) as $id => $scope) {
                if ($scope !== MoveDefaults::FETCH_VISITED) {
                    $connection->executeStatement('UPDATE `ld_ordo_workspace` SET `fetch_scope` = :scope WHERE `id` = :id',
                        ['scope' => $scope, 'id' => Uuid::fromHexToBytes($id)]);
                }
            }
        }
        if ($connection->fetchOne('SHOW TABLES LIKE ?', ['ld_ordo_move']) !== false
            && $connection->fetchOne("SHOW COLUMNS FROM `ld_ordo_move` LIKE 'kind'") === false) {
            $connection->executeStatement("ALTER TABLE `ld_ordo_move` ADD COLUMN `kind` VARCHAR(16) NOT NULL DEFAULT 'move' AFTER `level`");
        }
        if ($connection->fetchOne("SHOW COLUMNS FROM `ld_ordo_position` LIKE 'work_started'") === false) {
            $connection->executeStatement('ALTER TABLE `ld_ordo_position` ADD COLUMN `work_started` JSON NULL');
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    /**
     * Arbeitsplätze mit den Typen ihrer Stationen (wie Migration 1795004860).
     *
     * @return list<array{id: string, stations: list<array{typeKey: string, plugin: ?string}>}>
     */
    public static function workspaces(Connection $connection): array
    {
        $rows = $connection->fetchAllAssociative(
            'SELECT LOWER(HEX(w.`id`)) AS `w`, s.`type_key`, s.`plugin`
             FROM `ld_ordo_workspace` w
             LEFT JOIN `ld_ordo_workspace_station` ws ON ws.`workspace_id` = w.`id`
             LEFT JOIN `ld_ordo_station` s ON s.`id` = ws.`station_id`
             ORDER BY w.`position`, w.`name`',
        );
        $workspaces = [];
        foreach ($rows as $row) {
            $workspaces[$row['w']] ??= ['id' => (string) $row['w'], 'stations' => []];
            if ($row['type_key'] !== null) {
                $workspaces[$row['w']]['stations'][] = ['typeKey' => (string) $row['type_key'], 'plugin' => $row['plugin']];
            }
        }

        return array_values($workspaces);
    }
}
