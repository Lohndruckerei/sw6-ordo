<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Core\Ordo\Move\MoveDefaults;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * „Verschieben“ (Vertrag 1.53.4, admin-api.md 5.34.3): Vorgabe-Gründe je Arbeitsplatz (Befund aus Pecunias Test 25.12.: die Buchhaltung
 * bekam „Maschine belegt“ angeboten). Setzt `workspace_ids` nur bei Vorgabe-Gründen, die noch unverändert sind, und legt fehlende
 * Vorgabe-Gründe an; die Regeln stehen in MoveDefaults::reasonScopes(). Arbeitsplätze werden über ihre Stationen erkannt, nie über Namen.
 * „Station abgeschaltet“ bleibt, wie er ist. Danach gehört alles dem Benutzer. Zweimal ausführbar.
 */
class Migration1795004860MoveReasonWorkspaces extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795004860;
    }

    public function update(Connection $connection): void
    {
        if ($connection->fetchOne('SHOW TABLES LIKE ?', ['ld_ordo_move_reason']) === false
            || $connection->fetchOne('SHOW TABLES LIKE ?', ['ld_ordo_workspace']) === false) {
            return;
        }
        $reasons = array_map(static fn (array $row): array => [
            'id' => (string) $row['id'],
            'label' => json_decode((string) $row['label'], true),
            'workspaceIds' => \is_string($row['workspace_ids']) ? json_decode($row['workspace_ids'], true) : null,
        ], $connection->fetchAllAssociative('SELECT LOWER(HEX(`id`)) AS `id`, `label`, `workspace_ids` FROM `ld_ordo_move_reason`'));

        $rows = $connection->fetchAllAssociative(
            'SELECT LOWER(HEX(w.`id`)) AS `w`, s.`type_key`, s.`plugin`
             FROM `ld_ordo_workspace` w
             LEFT JOIN `ld_ordo_workspace_station` ws ON ws.`workspace_id` = w.`id`
             LEFT JOIN `ld_ordo_station` s ON s.`id` = ws.`station_id`
             ORDER BY w.`position`, w.`name`',
        );
        $workspaces = [];
        foreach ($rows as $row) {
            $workspaces[$row['w']] ??= ['id' => $row['w'], 'stations' => []];
            if ($row['type_key'] !== null) {
                $workspaces[$row['w']]['stations'][] = ['typeKey' => (string) $row['type_key'], 'plugin' => $row['plugin']];
            }
        }

        $scopes = MoveDefaults::reasonScopes($reasons, array_values($workspaces));
        $now = (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        foreach ($scopes['update'] as $id => $workspaceIds) {
            // nochmals „noch leer“ prüfen, damit nichts überschrieben wird, was inzwischen gesetzt ist
            $connection->executeStatement(
                'UPDATE `ld_ordo_move_reason` SET `workspace_ids` = :ids, `updated_at` = :now
                 WHERE `id` = :id AND (`workspace_ids` IS NULL OR JSON_LENGTH(`workspace_ids`) = 0)',
                ['ids' => json_encode($workspaceIds), 'now' => $now, 'id' => Uuid::fromHexToBytes($id)],
            );
        }
        $position = (int) $connection->fetchOne('SELECT COALESCE(MAX(`position`), 0) FROM `ld_ordo_move_reason`');
        foreach ($scopes['insert'] as $reason) {
            $position += 10;
            $connection->executeStatement(
                'INSERT INTO `ld_ordo_move_reason` (`id`, `label`, `active`, `position`, `workspace_ids`, `created_at`) VALUES (:id, :label, 1, :position, :ids, :now)',
                [
                    'id' => Uuid::randomBytes(),
                    'label' => json_encode(['de-DE' => $reason['de'], 'en-GB' => $reason['en']], \JSON_UNESCAPED_UNICODE),
                    'position' => $position,
                    'ids' => $reason['workspaceIds'] !== null ? json_encode($reason['workspaceIds']) : null,
                    'now' => $now,
                ],
            );
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
