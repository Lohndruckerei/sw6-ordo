<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Move;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Core\Ordo\Path\PathRules;
use Lohndruckerei\Ordo\Core\Ordo\Path\PathService;
use Psr\Log\LoggerInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Zustand offener Verschiebungen nachführen (Vertrag 1.52, admin-api.md 5.34.4): `open` → `started`, sobald der Empfänger begonnen hat,
 * und `closed`, sobald die Position die Zielstation verlässt bzw. die Aufgabe `moved` erledigt ist. Wirft nie (nur Log): Hörer rufen
 * ihn aus fremden Abläufen auf. Was während einer Verschiebung geschieht (MoveExecution), zählt nicht.
 */
class MoveStateService
{
    public function __construct(
        private readonly Connection $connection,
        private readonly MoveExecution $execution,
        private readonly LoggerInterface $logger,
        // PathService nur für closeIfLeft(), als Closure (leicht zu bauen, kein Kreis über TaskService → PathService)
        private readonly ?\Closure $paths = null,
    ) {
    }

    private function paths(): ?PathService
    {
        $paths = $this->paths !== null ? ($this->paths)() : null;

        return $paths instanceof PathService ? $paths : null;
    }

    /**
     * Offene Verschiebungen der Positionen auf `started` setzen (5.34.4). Mit `$read` (Ereignis eines Fach-Plugins) nur, wenn es als
     * „begonnen“ zählt (MoveEventRules::countsAsStart).
     *
     * @param list<string> $positionIds
     * @param array{actor: mixed, moveId: ?string, eventId: ?string}|null $read
     *
     * @return int Anzahl gesetzter Verschiebungen
     */
    public function markStarted(array $positionIds, ?array $read = null): int
    {
        if ($this->execution->isRunning()) {
            return 0;
        }
        try {
            $open = $this->openIds($positionIds, ['open']);
            if ($open === [] || ($read !== null && !MoveEventRules::countsAsStart($read, $open))) {
                return 0;
            }

            return (int) $this->connection->executeStatement(
                "UPDATE `ld_ordo_move` SET `state` = 'started', `started_at` = :now, `updated_at` = :now WHERE `id` IN (:ids) AND `state` = 'open'",
                ['ids' => Uuid::fromHexToBytesList($open), 'now' => self::now()],
                ['ids' => ArrayParameterType::BINARY],
            );
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Verschiebung nicht als begonnen markiert', ['positionIds' => $positionIds, 'exception' => $e->getMessage()]);

            return 0;
        }
    }

    /**
     * 1.53.7 (5.34.15): zuletzt gemeldetes Ereignis „begonnen“ je Position merken (`ld_ordo_position.work_started`), für die Warnung beim
     * „Zu mir holen“ (MoveRules::workInProgress). Person aus `actor` (`name` bzw. Text), sonst null; Automatik ohne Person. Wirft nie.
     *
     * @param list<string> $positionIds
     */
    public function recordWork(array $positionIds, string $eventName, string $plugin, mixed $actor): void
    {
        $ids = array_values(array_unique(array_filter(array_map('strtolower', $positionIds), [Uuid::class, 'isValid'])));
        if ($ids === []) {
            return;
        }
        $by = null;
        if (!MoveEventRules::isAutomatic($actor)) {
            $name = \is_array($actor) ? ($actor['name'] ?? $actor['userName'] ?? null) : $actor;
            $by = \is_string($name) && trim($name) !== '' ? mb_substr(trim($name), 0, 120) : null;
        }
        try {
            $this->connection->executeStatement(
                'UPDATE `ld_ordo_position` SET `work_started` = :work WHERE `id` IN (:ids)',
                ['work' => json_encode(['event' => $eventName, 'plugin' => $plugin, 'by' => $by, 'at' => (new \DateTimeImmutable())->format(\DATE_ATOM)], \JSON_UNESCAPED_UNICODE),
                    'ids' => Uuid::fromHexToBytesList($ids)],
                ['ids' => ArrayParameterType::BINARY],
            );
        } catch (\Throwable $e) {
            $this->logger->warning('Ordo: Merker „in Arbeit“ nicht gespeichert', ['event' => $eventName, 'exception' => $e->getMessage()]);
        }
    }

    /**
     * Offene bzw. begonnene Verschiebungen der Positionen schließen (Position verlässt die Zielstation, z. B. `forward`).
     *
     * @param list<string> $positionIds
     */
    public function close(array $positionIds): int
    {
        if ($this->execution->isRunning()) {
            return 0;
        }
        try {
            return $this->closeIds($this->openIds($positionIds, ['open', 'started']));
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Verschiebung nicht geschlossen', ['positionIds' => $positionIds, 'exception' => $e->getMessage()]);

            return 0;
        }
    }

    /**
     * Halt aufgehoben (Shop-Test 25.12.): Stammte er aus einer Verschiebung an den Kundenservice (`execution.kind = service`) und
     * geschah das nicht durch eine Verschiebung selbst, hat die Position die Zielstation verlassen → `closed`. Gibt `{moveId, taskId}`
     * der geschlossenen Verschiebung zurück, damit der Aufrufer ihre Aufgabe `returned` erledigt.
     *
     * @return array{moveId: string, taskId: ?string}|null
     */
    public function closeHeld(string $positionId): ?array
    {
        if ($this->execution->isRunning() || !Uuid::isValid($positionId)) {
            return null;
        }
        try {
            $row = $this->connection->fetchAssociative(
                "SELECT LOWER(HEX(`id`)) AS `id`, JSON_UNQUOTE(JSON_EXTRACT(`execution`, '$.taskId')) AS `taskId` FROM `ld_ordo_move`
                 WHERE `position_id` = :position AND `state` IN ('open', 'started') AND JSON_UNQUOTE(JSON_EXTRACT(`execution`, '$.kind')) = 'service'
                 ORDER BY `created_at` DESC LIMIT 1",
                ['position' => Uuid::fromHexToBytes(strtolower($positionId))],
            );
            if ($row === false) {
                return null;
            }
            $this->closeByMoveId((string) $row['id']);
            $taskId = \is_string($row['taskId']) && Uuid::isValid($row['taskId']) ? strtolower($row['taskId']) : null;
            // nur eine noch offene Aufgabe zurückgeben (sonst schriebe das Erledigen ein zweites Protokoll)
            if ($taskId !== null && $this->connection->fetchOne("SELECT 1 FROM `ld_ordo_task` WHERE `id` = :id AND `status` = 'open'", ['id' => Uuid::fromHexToBytes($taskId)]) === false) {
                $taskId = null;
            }

            return ['moveId' => (string) $row['id'], 'taskId' => $taskId];
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Verschiebung nach aufgehobenem Halt nicht geschlossen', ['positionId' => $positionId, 'exception' => $e->getMessage()]);

            return null;
        }
    }

    /** Aufgabe `moved` erledigt (`level = order`, 5.34.7): ihre Verschiebung schließen. */
    public function closeByMoveId(?string $moveId): void
    {
        if ($moveId === null || !Uuid::isValid($moveId)) {
            return;
        }
        try {
            $this->connection->executeStatement(
                "UPDATE `ld_ordo_move` SET `state` = 'closed', `closed_at` = :now, `updated_at` = :now WHERE `id` = :id AND `state` IN ('open', 'started')",
                ['id' => Uuid::fromHexToBytes(strtolower($moveId)), 'now' => self::now()],
            );
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Verschiebung zur erledigten Aufgabe nicht geschlossen', ['moveId' => $moveId, 'exception' => $e->getMessage()]);
        }
    }

    /** Alle offenen Verschiebungen an eine Station schließen (Station verlegt über den Eigentümer, 5.34.11). */
    public function closeForStation(string $stationId): int
    {
        try {
            $ids = array_map('strval', $this->connection->fetchFirstColumn(
                "SELECT LOWER(HEX(`id`)) FROM `ld_ordo_move` WHERE `to_station_id` = :id AND `level` = 'position' AND `state` IN ('open', 'started')",
                ['id' => Uuid::fromHexToBytes($stationId)],
            ));

            return $this->closeIds($ids);
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Verschiebungen an die Station nicht geschlossen', ['stationId' => $stationId, 'exception' => $e->getMessage()]);

            return 0;
        }
    }

    /**
     * Meldet der Eigentümer die Arbeit an einer anderen Station als dran (z. B. Opus `opus.step.ready` nach gesammeltem Verlegen), ohne
     * dass Ordo verschoben hat: offene Verschiebungen schließen, deren Zielstation nicht mehr im aktuellen Schritt des Wegs steht.
     * Generisch über den Weg (der kommt ohnehin vom Eigentümer); Ordo liest keine fremden Stationskennungen.
     *
     * @param list<string> $positionIds
     */
    public function closeIfLeft(array $positionIds, Context $context): int
    {
        $paths = $this->execution->isRunning() ? null : $this->paths();
        if ($paths === null) {
            return 0;
        }
        $closed = 0;
        try {
            $open = $this->openRows($positionIds);
            foreach ($open as $positionId => $moves) {
                [, $entry] = $paths->entry($positionId, $context);
                $current = PathRules::currentStep($entry['path']);
                $here = $current['stationIds'] ?? [];
                $ids = [];
                foreach ($moves as $move) {
                    if (MoveRules::leftTarget($move['toStationId'], $current)) {
                        $ids[] = $move['id'];
                    }
                }
                $closed += $this->closeIds($ids);
            }
        } catch (\Throwable $e) {
            $this->logger->warning('Ordo: Verschiebung nach Meldung des Eigentümers nicht geprüft', ['positionIds' => $positionIds, 'exception' => $e->getMessage()]);
        }

        return $closed;
    }

    /**
     * @param list<string> $lineItemIds
     *
     * @return list<string>
     */
    public function positionsOfLineItems(array $lineItemIds): array
    {
        $ids = array_values(array_filter($lineItemIds, [Uuid::class, 'isValid']));
        if ($ids === []) {
            return [];
        }
        try {
            return array_map('strval', $this->connection->fetchFirstColumn(
                'SELECT LOWER(HEX(`id`)) FROM `ld_ordo_position` WHERE `order_line_item_id` IN (:ids)',
                ['ids' => Uuid::fromHexToBytesList($ids)],
                ['ids' => ArrayParameterType::BINARY],
            ));
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @param list<string> $positionIds
     * @param list<string> $states
     *
     * @return list<string> moveIds
     */
    private function openIds(array $positionIds, array $states): array
    {
        $ids = array_values(array_unique(array_filter(array_map('strtolower', $positionIds), [Uuid::class, 'isValid'])));
        if ($ids === []) {
            return [];
        }

        return array_map('strval', $this->connection->fetchFirstColumn(
            "SELECT LOWER(HEX(`id`)) FROM `ld_ordo_move` WHERE `position_id` IN (:ids) AND `level` = 'position' AND `state` IN (:states)",
            ['ids' => Uuid::fromHexToBytesList($ids), 'states' => $states],
            ['ids' => ArrayParameterType::BINARY, 'states' => ArrayParameterType::STRING],
        ));
    }

    /**
     * @param list<string> $positionIds
     *
     * @return array<string, list<array{id: string, toStationId: ?string}>>
     */
    private function openRows(array $positionIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('strtolower', $positionIds), [Uuid::class, 'isValid'])));
        if ($ids === []) {
            return [];
        }
        $result = [];
        foreach ($this->connection->fetchAllAssociative(
            "SELECT LOWER(HEX(`id`)) AS `id`, LOWER(HEX(`position_id`)) AS `positionId`, LOWER(HEX(`to_station_id`)) AS `toStationId`
             FROM `ld_ordo_move` WHERE `position_id` IN (:ids) AND `level` = 'position' AND `state` IN ('open', 'started')",
            ['ids' => Uuid::fromHexToBytesList($ids)],
            ['ids' => ArrayParameterType::BINARY],
        ) as $row) {
            $result[(string) $row['positionId']][] = ['id' => (string) $row['id'], 'toStationId' => $row['toStationId'] ?: null];
        }

        return $result;
    }

    /** @param list<string> $ids */
    private function closeIds(array $ids): int
    {
        if ($ids === []) {
            return 0;
        }

        return (int) $this->connection->executeStatement(
            "UPDATE `ld_ordo_move` SET `state` = 'closed', `closed_at` = :now, `updated_at` = :now WHERE `id` IN (:ids) AND `state` IN ('open', 'started')",
            ['ids' => Uuid::fromHexToBytesList($ids), 'now' => self::now()],
            ['ids' => ArrayParameterType::BINARY],
        );
    }

    private static function now(): string
    {
        return (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT);
    }
}
