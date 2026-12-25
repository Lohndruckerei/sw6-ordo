<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Move;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Core\Ordo\Station\StationService;
use Lohndruckerei\Ordo\Service\OrderFileService;
use Lohndruckerei\Ordo\Service\OrdoAcl;
use Psr\Log\LoggerInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Einrichtung „Verschieben“ (Vertrag 1.52, admin-api.md 5.34.8/5.34.12): Raster „Von × Nach“, Schalter je Arbeitsplatz, Gründe.
 * Lesen mit `ld_ordo.setup` oder `ld_ordo.setup_view`, schreiben nur mit `ld_ordo.setup`.
 */
class MoveSetupService
{
    public function __construct(
        private readonly Connection $connection,
        private readonly StationService $stations,
        private readonly OrderFileService $orderFileService,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** `GET /move/setup` @return array<string, mixed> */
    public function setup(Context $context): array
    {
        OrdoAcl::requireAny($context, [OrdoAcl::SETUP, OrdoAcl::SETUP_VIEW]);
        $names = [];
        foreach ($this->stations->stations() as $station) {
            $names[$station['id']] = (string) $station['name'];
        }
        $workspaces = array_map(static fn (array $workspace): array => [
            'id' => $workspace['id'], 'name' => $workspace['name'], 'moveToAll' => $workspace['moveToAll'], 'moveDefaultTarget' => $workspace['moveDefaultTarget'],
            // 1.53.7 (5.34.15): „Zu mir holen“ none|visited|any
            'fetchScope' => $workspace['fetchScope'] ?? MoveDefaults::FETCH_VISITED,
            'stations' => array_values(array_map(static fn (string $id): array => ['id' => $id, 'name' => $names[$id]],
                array_filter($workspace['stationIds'], static fn (string $id): bool => isset($names[$id])))),
        ], $this->stations->activeWorkspaces());
        $rules = array_map(static fn (array $row): array => [
            'id' => $row['id'], 'fromWorkspaceId' => $row['fromWorkspaceId'], 'toWorkspaceId' => $row['toWorkspaceId'], 'scope' => $row['scope'],
            'stationIds' => \is_string($row['stationIds']) ? json_decode($row['stationIds'], true) : null,
            'updatedBy' => $row['updatedBy'], 'updatedAt' => $row['updatedAt'] ?? $row['createdAt'],
        ], $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`id`)) AS `id`, LOWER(HEX(`from_workspace_id`)) AS `fromWorkspaceId`, LOWER(HEX(`to_workspace_id`)) AS `toWorkspaceId`, `scope`,
                    `station_ids` AS `stationIds`, `updated_by` AS `updatedBy`, `updated_at` AS `updatedAt`, `created_at` AS `createdAt`
             FROM `ld_ordo_move_rule`',
        ));
        $used = array_flip(array_filter($this->connection->fetchFirstColumn('SELECT DISTINCT LOWER(HEX(`reason_id`)) FROM `ld_ordo_move` WHERE `reason_id` IS NOT NULL')));
        $reasons = array_map(static fn (array $row): array => [
            'id' => $row['id'], 'label' => json_decode((string) $row['label'], true) ?: [], 'active' => (bool) $row['active'], 'position' => (int) $row['position'],
            'workspaceIds' => \is_string($row['workspaceIds']) ? array_values((array) json_decode($row['workspaceIds'], true)) : null, 'used' => isset($used[$row['id']]),
        ], $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`id`)) AS `id`, `label`, `active`, `position`, `workspace_ids` AS `workspaceIds` FROM `ld_ordo_move_reason` ORDER BY `position`, `created_at`',
        ));

        return ['workspaces' => $workspaces, 'rules' => $rules, 'reasons' => $reasons];
    }

    /**
     * `POST /move/rules`: ersetzt alle Regeln (Raster speichert als Ganzes) und setzt die Schalter der Arbeitsplätze
     * (`moveToAll`, `moveDefaultTarget`, ab 1.53.7 `fetchScope`).
     *
     * @param array<string, mixed> $input `rules[]`, `workspaces[]`
     */
    public function saveRules(array $input, Context $context): void
    {
        OrdoAcl::requireAny($context, [OrdoAcl::SETUP]);
        $workspaces = $this->stations->activeWorkspaces();
        $stationsOf = array_column($workspaces, 'stationIds', 'id');
        $rules = MoveRules::normalizeRules($input['rules'] ?? [], $stationsOf);
        $flags = [];
        foreach ((array) ($input['workspaces'] ?? []) as $workspace) {
            $id = \is_array($workspace) ? strtolower((string) ($workspace['id'] ?? '')) : '';
            if (!isset($stationsOf[$id])) {
                throw new \DomainException('Einen Arbeitsplatz gibt es nicht mehr. Bitte die Seite neu laden.');
            }
            foreach (['moveToAll' => 'move_to_all', 'moveDefaultTarget' => 'move_default_target'] as $key => $column) {
                if (\array_key_exists($key, $workspace)) {
                    $flags[] = [$column, (int) (bool) $workspace[$key], $id];
                }
            }
            // 1.53.7 (5.34.15): „Zu mir holen“
            if (\array_key_exists('fetchScope', $workspace)) {
                if (!\in_array($workspace['fetchScope'], MoveDefaults::FETCH_SCOPES, true)) {
                    throw new \DomainException('Bitte bei „Zu mir holen“ „nein“, „nur, was schon bei uns war“ oder „von jeder Station“ wählen.');
                }
                $flags[] = ['fetch_scope', (string) $workspace['fetchScope'], $id];
            }
        }
        $by = $this->orderFileService->userName($context);
        $now = (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        $this->connection->transactional(function (Connection $connection) use ($rules, $flags, $by, $now, $stationsOf): void {
            // nur Regeln zwischen aktiven Arbeitsplätzen ersetzen; Regeln abgeschalteter Arbeitsplätze bleiben stehen
            $active = array_map([Uuid::class, 'fromHexToBytes'], array_keys($stationsOf));
            if ($active !== []) {
                $connection->executeStatement('DELETE FROM `ld_ordo_move_rule` WHERE `from_workspace_id` IN (:from) AND `to_workspace_id` IN (:to)',
                    ['from' => $active, 'to' => $active], ['from' => ArrayParameterType::BINARY, 'to' => ArrayParameterType::BINARY]);
            }
            foreach ($rules as $rule) {
                $connection->insert('ld_ordo_move_rule', [
                    'id' => Uuid::randomBytes(), 'from_workspace_id' => Uuid::fromHexToBytes($rule['fromWorkspaceId']), 'to_workspace_id' => Uuid::fromHexToBytes($rule['toWorkspaceId']),
                    'scope' => $rule['scope'], 'station_ids' => $rule['stationIds'] !== null ? json_encode($rule['stationIds']) : null,
                    'updated_by' => $by, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
            foreach ($flags as [$column, $value, $id]) {
                $connection->executeStatement('UPDATE `ld_ordo_workspace` SET `' . $column . '` = :value, `updated_at` = :now WHERE `id` = :id',
                    ['value' => $value, 'now' => $now, 'id' => Uuid::fromHexToBytes($id)]);
            }
        });
        // Einrichtung hat keine Akte; Protokoll im Shopware-Log (wie die übrigen Einrichtungs-Änderungen)
        $this->logger->info('Ordo: Regeln „Verschieben“ gespeichert', ['user' => $by, 'rules' => \count($rules), 'workspaces' => \count($flags)]);
    }

    /**
     * `POST /move/reason`: Grund anlegen oder ändern (nie löschen, nur abschalten, 5.34.3).
     *
     * @param array<string, mixed> $input `id?`, `label {de-DE, en-GB}`, `active?`, `workspaceIds?`, `position?`
     */
    public function saveReason(array $input, Context $context): string
    {
        OrdoAcl::requireAny($context, [OrdoAcl::SETUP]);
        $id = \is_string($input['id'] ?? null) && Uuid::isValid($input['id']) ? strtolower($input['id']) : null;
        $existing = $id !== null ? $this->connection->fetchAssociative('SELECT `label`, `active`, `position`, `workspace_ids` FROM `ld_ordo_move_reason` WHERE `id` = :id',
            ['id' => Uuid::fromHexToBytes($id)]) : null;
        if ($id !== null && $existing === false) {
            throw new \OutOfBoundsException();
        }
        $label = \is_array($input['label'] ?? null) ? $input['label'] : null;
        $de = trim((string) ($label['de-DE'] ?? ''));
        $en = trim((string) ($label['en-GB'] ?? ''));
        if ($label === null && \is_array($existing)) {
            $label = json_decode((string) $existing['label'], true) ?: [];
            $de = (string) ($label['de-DE'] ?? '');
            $en = (string) ($label['en-GB'] ?? '');
        }
        if ($de === '') {
            throw new \DomainException('Bitte einen Namen angeben, z. B. „Material fehlt“.');
        }
        $label = ['de-DE' => mb_substr($de, 0, 80), 'en-GB' => mb_substr($en !== '' ? $en : $de, 0, 80)];
        $workspaceIds = \array_key_exists('workspaceIds', $input) ? $input['workspaceIds']
            : (\is_array($existing) && $existing['workspace_ids'] !== null ? json_decode((string) $existing['workspace_ids'], true) : null);
        if ($workspaceIds !== null) {
            $known = array_column($this->stations->activeWorkspaces(), 'id');
            $workspaceIds = array_values(array_unique(array_map(static fn (mixed $value): string => strtolower((string) $value), (array) $workspaceIds)));
            if ($workspaceIds === [] || array_diff($workspaceIds, $known) !== []) {
                throw new \DomainException('Bitte gültige Arbeitsplätze wählen oder „überall“.');
            }
        }
        $active = \array_key_exists('active', $input) ? (bool) $input['active'] : (\is_array($existing) ? (bool) $existing['active'] : true);
        $position = \array_key_exists('position', $input) ? (int) $input['position']
            : (\is_array($existing) ? (int) $existing['position'] : (int) $this->connection->fetchOne('SELECT COALESCE(MAX(`position`), 0) + 10 FROM `ld_ordo_move_reason`'));
        $now = (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        $values = ['label' => json_encode($label, \JSON_UNESCAPED_UNICODE), 'active' => (int) $active, 'position' => $position,
            'workspace_ids' => $workspaceIds !== null ? json_encode($workspaceIds) : null];
        if ($id === null) {
            $id = Uuid::randomHex();
            $this->connection->insert('ld_ordo_move_reason', ['id' => Uuid::fromHexToBytes($id), 'created_at' => $now] + $values);
        } else {
            $this->connection->update('ld_ordo_move_reason', $values + ['updated_at' => $now], ['id' => Uuid::fromHexToBytes($id)]);
        }

        return $id;
    }
}
