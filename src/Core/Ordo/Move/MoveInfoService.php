<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Move;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Core\Ordo\Station\StationService;
use Lohndruckerei\Ordo\Core\Ordo\Station\WorkspaceRoleDefinition;
use Lohndruckerei\Ordo\Service\OrdoAcl;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Verschiebungen lesen (Vertrag 1.52, admin-api.md 5.34.4): Datensätze `ld_ordo_move` und das Kennzeichen `moveIn` beim Empfänger
 * (Weg der Akte, Stationsliste, Menü „Verschieben“). Ohne Abhängigkeit vom Weg, damit PathService es nutzen kann. Wirft nie nach außen
 * in Lesewegen (Fehler → kein Kennzeichen).
 *
 * Etappe 2 dockt hier den Lesedienst `ordo.move_info` an (`forPositions`, `forLineItems`, `forStation`).
 */
class MoveInfoService
{
    public const SELECT = 'SELECT LOWER(HEX(m.`id`)) AS `id`, LOWER(HEX(m.`batch_id`)) AS `batchId`, m.`level`, LOWER(HEX(m.`ordo_order_id`)) AS `ordoOrderId`,
            LOWER(HEX(m.`order_id`)) AS `orderId`, LOWER(HEX(m.`position_id`)) AS `positionId`,
            LOWER(HEX(m.`from_workspace_id`)) AS `fromWorkspaceId`, m.`from_workspace_name` AS `fromWorkspaceName`,
            LOWER(HEX(m.`from_station_id`)) AS `fromStationId`, m.`from_station_name` AS `fromStationName`,
            LOWER(HEX(m.`to_workspace_id`)) AS `toWorkspaceId`, m.`to_workspace_name` AS `toWorkspaceName`,
            LOWER(HEX(m.`to_station_id`)) AS `toStationId`, m.`to_station_name` AS `toStationName`,
            LOWER(HEX(m.`reason_id`)) AS `reasonId`, m.`reason_label` AS `reasonLabel`, m.`text`,
            LOWER(HEX(m.`user_id`)) AS `userId`, m.`user_name` AS `userName`, m.`state`, m.`execution`,
            LOWER(HEX(m.`undo_of_move_id`)) AS `undoOfMoveId`, LOWER(HEX(m.`return_of_move_id`)) AS `returnOfMoveId`,
            m.`started_at` AS `startedAt`, m.`closed_at` AS `closedAt`, m.`created_at` AS `createdAt`
        FROM `ld_ordo_move` m';

    public function __construct(
        private readonly Connection $connection,
        private readonly StationService $stations,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** @return array<string, mixed>|null ein Datensatz (Felder wie die Entity) */
    public function find(string $moveId): ?array
    {
        if (!Uuid::isValid($moveId)) {
            return null;
        }
        $row = $this->connection->fetchAssociative(self::SELECT . ' WHERE m.`id` = :id', ['id' => Uuid::fromHexToBytes(strtolower($moveId))]);

        return $row === false ? null : self::row($row);
    }

    /**
     * Offene bzw. begonnene Verschiebungen je Position (die neueste), Ebene Position.
     *
     * @param list<string> $positionIds
     *
     * @return array<string, array<string, mixed>> positionId => Datensatz
     */
    public function openOf(array $positionIds): array
    {
        $ids = array_values(array_filter(array_map('strtolower', $positionIds), [Uuid::class, 'isValid']));
        if ($ids === []) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            self::SELECT . " WHERE m.`position_id` IN (:ids) AND m.`level` = 'position' AND m.`state` IN ('open', 'started') ORDER BY m.`created_at`",
            ['ids' => Uuid::fromHexToBytesList($ids)],
            ['ids' => ArrayParameterType::BINARY],
        );
        $result = [];
        foreach ($rows as $row) {
            $result[(string) $row['positionId']] = self::row($row);
        }

        return $result;
    }

    /**
     * `moveIn` je Position (5.34.4), mit `canUndo` (wer verschoben hat, Chef) und `canReturn` (wer die Zielstation bearbeiten darf).
     *
     * @param list<string> $positionIds
     *
     * @return array<string, array<string, mixed>|null>
     */
    public function moveIn(array $positionIds, Context $context): array
    {
        try {
            $open = $this->openOf($positionIds);
            if ($open === []) {
                return [];
            }
            $chef = self::isChef($context);
            $source = $context->getSource();
            $userId = $source instanceof AdminApiSource ? $source->getUserId() : null;
            $editable = $chef ? [] : $this->editableStationIds($context);
            $result = [];
            foreach ($open as $positionId => $move) {
                $result[$positionId] = MoveRules::moveIn($move, $chef || ($userId !== null && $move['userId'] === $userId),
                    $chef || \in_array($move['toStationId'], $editable, true));
            }

            return $result;
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Kennzeichen „verschoben“ nicht lesbar', ['exception' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * Verschiebungen einer Akte, neueste zuerst (`GET /order/{id}/moves`).
     *
     * @return list<array<string, mixed>>
     */
    public function ofOrder(string $ordoOrderId): array
    {
        if (!Uuid::isValid($ordoOrderId)) {
            return [];
        }

        return array_map([self::class, 'row'], $this->connection->fetchAllAssociative(
            self::SELECT . ' WHERE m.`ordo_order_id` = :id ORDER BY m.`created_at` DESC',
            ['id' => Uuid::fromHexToBytes(strtolower($ordoOrderId))],
        ));
    }

    /** @return list<string> Stationen in Arbeitsplätzen, die der Benutzer bearbeiten darf */
    public function editableStationIds(Context $context): array
    {
        $ids = [];
        foreach ($this->stations->mine($context)['workspaces'] ?? [] as $workspace) {
            if (($workspace['mode'] ?? null) !== WorkspaceRoleDefinition::MODE_EDIT) {
                continue;
            }
            foreach ($workspace['stations'] ?? [] as $station) {
                $ids[] = strtolower((string) $station['id']);
            }
        }

        return array_values(array_unique($ids));
    }

    public static function isChef(Context $context): bool
    {
        $source = $context->getSource();

        return !$source instanceof AdminApiSource || $source->isAdmin() || $source->isAllowed(OrdoAcl::CHEF);
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    public static function row(array $row): array
    {
        foreach ($row as $key => $value) {
            if ($value === '') {
                $row[$key] = null;
            }
        }
        $row['execution'] = \is_string($row['execution'] ?? null) ? (json_decode($row['execution'], true) ?: null) : null;
        foreach (['createdAt', 'startedAt', 'closedAt'] as $key) {
            if (\is_string($row[$key] ?? null)) {
                $row[$key] = (new \DateTimeImmutable($row[$key], new \DateTimeZone('UTC')))->format(\DATE_ATOM);
            }
        }

        return $row;
    }
}
