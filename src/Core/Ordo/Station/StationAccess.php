<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Station;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Lesedienst `ordo.station_access` (Vertrag 1.35, admin-api.md 5.21): Stationen der Ordo-Arbeitsplätze eines Benutzers für andere
 * Plugins (Opus S-OP-2 a). Rechnet wie `stations/mine` (StationService::mine) mit einem Kontext für diesen Benutzer. Wirft nie.
 */
class StationAccess
{
    public const VERSION = '1.0';

    public function __construct(
        private readonly Connection $connection,
        private readonly StationService $stations,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function version(): string
    {
        return self::VERSION;
    }

    public function isConfigured(): bool
    {
        try {
            return (bool) ($this->stations->mine(Context::createDefaultContext())['configured'] ?? false);
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: station_access isConfigured', ['exception' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * @return list<array{id: string, plugin: ?string, typeKey: string, kind: string, name: string, config: array<string, mixed>, workspaceId: string, workspaceIds: list<string>, edit: bool}>
     */
    public function stationsOfUser(string $userId): array
    {
        try {
            $context = $this->contextFor($userId);

            return $context === null ? [] : self::flatten($this->stations->mine($context)['workspaces'] ?? []);
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: station_access stationsOfUser', ['exception' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * Arbeitsplätze aus `stations/mine` → je Station einmal; `edit`, wenn ein Arbeitsplatz zum Bearbeiten sie enthält.
     *
     * @param list<array<string, mixed>> $workspaces
     *
     * @return list<array{id: string, plugin: ?string, typeKey: string, kind: string, name: string, config: array<string, mixed>, workspaceId: string, workspaceIds: list<string>, edit: bool}>
     */
    public static function flatten(array $workspaces): array
    {
        $result = [];
        foreach ($workspaces as $workspace) {
            $edit = ($workspace['mode'] ?? null) === WorkspaceRoleDefinition::MODE_EDIT;
            foreach ($workspace['stations'] ?? [] as $station) {
                $id = (string) $station['id'];
                if (!isset($result[$id])) {
                    $result[$id] = [
                        'id' => $id,
                        'plugin' => $station['plugin'] ?? null,
                        'typeKey' => (string) $station['typeKey'],
                        'kind' => (string) ($station['kind'] ?? ''),
                        'name' => (string) ($station['name'] ?? ''),
                        'config' => \is_array($station['config'] ?? null) ? $station['config'] : [],
                        'workspaceId' => (string) $workspace['id'],
                        'workspaceIds' => [],
                        'edit' => false,
                    ];
                }
                $result[$id]['workspaceIds'][] = (string) $workspace['id'];
                if ($edit && !$result[$id]['edit']) {
                    $result[$id]['edit'] = true;
                    $result[$id]['workspaceId'] = (string) $workspace['id'];
                }
            }
        }

        return array_values($result);
    }

    private function contextFor(string $userId): ?Context
    {
        $userId = strtolower(trim($userId));
        if (!Uuid::isValid($userId)) {
            return null;
        }
        $user = $this->connection->fetchAssociative('SELECT `admin`, `active` FROM `user` WHERE `id` = :id', ['id' => Uuid::fromHexToBytes($userId)]);
        if ($user === false || !$user['active']) {
            return null;
        }
        $privileges = [];
        foreach ($this->connection->fetchFirstColumn(
            'SELECT r.`privileges` FROM `acl_user_role` ur INNER JOIN `acl_role` r ON r.`id` = ur.`acl_role_id`
             WHERE ur.`user_id` = :id AND r.`deleted_at` IS NULL',
            ['id' => Uuid::fromHexToBytes($userId)],
        ) as $json) {
            array_push($privileges, ...array_map('strval', (array) json_decode((string) $json, true)));
        }
        $source = new AdminApiSource($userId);
        $source->setIsAdmin((bool) $user['admin']);
        $source->setPermissions(array_values(array_unique($privileges)));

        return new Context($source);
    }
}
