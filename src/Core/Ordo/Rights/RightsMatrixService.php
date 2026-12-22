<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Rights;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Core\Ordo\Station\StationService;
use Lohndruckerei\Ordo\Core\Ordo\Station\WorkspaceRoleDefinition;

/**
 * E-1 Raster „Rolle × Station“ für die Einrichtung (Vertrag 1.47, admin-api.md 5.30, `GET rights/matrix`).
 *
 * Je Shopware-Rolle und Station: zugewiesener Modus (über die aktiven Arbeitsplätze der Rolle), wirksamer Modus gegen die
 * gespeicherten Rechte der Rolle und Widersprüche (RightsMatrixRules). Nur Stationen, die aktiv sind und deren Plugin läuft.
 */
class RightsMatrixService
{
    public function __construct(
        private readonly Connection $connection,
        private readonly StationService $stations,
        private readonly RoleRightsService $roles,
    ) {
    }

    /** @return array<string, mixed> */
    public function matrix(): array
    {
        $setup = $this->stations->setup();
        $workspaces = array_values(array_filter($setup['workspaces'], static fn (array $workspace): bool => $workspace['active']));
        $placed = array_fill_keys(array_merge([], ...array_column($workspaces, 'stationIds')), true);
        // wie stations/mine: aktiv, nicht ausgeblendet, Plugin läuft
        $stations = array_values(array_filter($setup['stations'], static fn (array $station): bool => $station['active'] && !$station['hidden'] && $station['available']));
        $privileges = [];
        foreach ($this->connection->fetchAllAssociative('SELECT LOWER(HEX(`id`)) AS `id`, `privileges` FROM `acl_role` WHERE `deleted_at` IS NULL') as $row) {
            $privileges[$row['id']] = array_values(array_map('strval', (array) json_decode((string) ($row['privileges'] ?? '[]'), true)));
        }

        // Rolle → Station → {mode, levels, expired}
        $assigned = [];
        foreach ($workspaces as $workspace) {
            foreach ($workspace['roles'] as $role) {
                foreach ($workspace['stationIds'] as $stationId) {
                    $current = $assigned[$role['aclRoleId']][$stationId] ?? ['mode' => null, 'levels' => [], 'expired' => false];
                    if ($role['expired']) {
                        $current['expired'] = true;
                    } elseif ($role['mode'] === WorkspaceRoleDefinition::MODE_EDIT) {
                        $current['mode'] = WorkspaceRoleDefinition::MODE_EDIT;
                        $current['levels'] = array_values(array_unique([...$current['levels'], ...array_map('strval', $role['levels'])]));
                    } elseif ($current['mode'] === null) {
                        $current['mode'] = WorkspaceRoleDefinition::MODE_VIEW;
                    }
                    $assigned[$role['aclRoleId']][$stationId] = $current;
                }
            }
        }

        $roles = [];
        $cells = [];
        $counts = [RightsMatrixRules::WARN => 0, RightsMatrixRules::INFO => 0];
        foreach ($this->roles->roles() as $role) {
            $have = $privileges[$role['id']] ?? [];
            $everything = \in_array('ld_ordo.chef', $have, true);
            $roleCounts = [RightsMatrixRules::WARN => 0, RightsMatrixRules::INFO => 0];
            foreach ($stations as $station) {
                $assignment = $assigned[$role['id']][$station['id']] ?? null;
                // 1.50.2 (Rollentest 22.12.): wie stations/mine – ohne Sichtbarkeitsrecht keine Zelle (Statistik nur mit Chef-Recht)
                if (!RightsMatrixRules::shown($station['typeKey'], $assignment['mode'] ?? null, $have)) {
                    continue;
                }
                $cell = RightsMatrixRules::cell(
                    $station['privileges'],
                    $assignment['mode'] ?? null,
                    $assignment['levels'] ?? [],
                    $have,
                    $everything,
                    $assignment['expired'] ?? false,
                );
                if (!isset($placed[$station['id']])) {
                    // Station ohne aktiven Arbeitsplatz (A-13, `unplaced`): keine Rolle könnte sie bekommen
                    $cell['notes'] = array_values(array_diff($cell['notes'], [RightsMatrixRules::RIGHTS_WITHOUT_STATION]));
                }
                if ($cell['assigned'] === null && $cell['notes'] === []) {
                    continue;
                }
                $severity = RightsMatrixRules::severity($cell['notes']);
                if ($severity !== null) {
                    ++$roleCounts[$severity];
                }
                $cells[] = ['roleId' => $role['id'], 'stationId' => $station['id']] + $cell + ['severity' => $severity];
            }
            $notes = [];
            if ($role['managed'] && !$role['inSync']) {
                $notes[] = 'not_applied';
                ++$roleCounts[RightsMatrixRules::INFO];
            }
            $counts[RightsMatrixRules::WARN] += $roleCounts[RightsMatrixRules::WARN];
            $counts[RightsMatrixRules::INFO] += $roleCounts[RightsMatrixRules::INFO];
            $roles[] = [
                'id' => $role['id'],
                'name' => $role['name'],
                'users' => \count($role['users']),
                'managed' => $role['managed'],
                'everything' => $everything,
                'notes' => $notes,
                'warnings' => $roleCounts[RightsMatrixRules::WARN],
                'hints' => $roleCounts[RightsMatrixRules::INFO],
            ];
        }

        return [
            'roles' => $roles,
            'workspaces' => array_map(static fn (array $workspace): array => [
                'id' => $workspace['id'], 'name' => $workspace['name'], 'stationIds' => $workspace['stationIds'],
            ], $workspaces),
            'stations' => array_map(static fn (array $station): array => [
                'id' => $station['id'], 'name' => $station['name'], 'typeKey' => $station['typeKey'], 'plugin' => $station['plugin'],
                'workspaceIds' => array_values(array_intersect($station['workspaceIds'], array_column($workspaces, 'id'))),
            ], $stations),
            'cells' => $cells,
            // A-13: aktive Stationen, die in keinem aktiven Arbeitsplatz stehen
            'unplaced' => array_values(array_map(static fn (array $station): string => $station['id'], array_filter($stations, static fn (array $station): bool => !isset($placed[$station['id']])))),
            'summary' => ['warnings' => $counts[RightsMatrixRules::WARN], 'hints' => $counts[RightsMatrixRules::INFO]],
        ];
    }
}
