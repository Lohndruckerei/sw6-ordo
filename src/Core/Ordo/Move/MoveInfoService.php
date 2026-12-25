<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Move;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Core\Ordo\Station\StationService;
use Lohndruckerei\Ordo\Core\Ordo\Station\WorkspaceRoleDefinition;
use Lohndruckerei\Ordo\Service\OrdoAcl;
use Lohndruckerei\Ordo\Service\PositionState;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Verschiebungen lesen (Vertrag 1.52, admin-api.md 5.34.4): Datensätze `ld_ordo_move` und das Kennzeichen `moveIn` beim Empfänger
 * (Weg der Akte, Stationsliste, Menü „Verschieben“). Ohne Abhängigkeit vom Weg, damit PathService es nutzen kann. Wirft nie nach außen
 * in Lesewegen (Fehler → kein Kennzeichen).
 *
 * Zugleich der Lesedienst **`ordo.move_info`** (5.34.9, Dienst-ID, lose wie 5.31): `forPositions()`, `forLineItems()`, `forStation()`.
 * Ab 1.53.6 tragen `forPositions()`/`forLineItems()` je Position `canMove` (gleiche Regel wie `canMove` in `GET /order/{id}/actions`).
 * Fehlt ein Eintrag, gibt es kein Kennzeichen. Die Methoden des Lesedienstes werfen nie.
 */
class MoveInfoService
{
    public const SELECT = 'SELECT LOWER(HEX(m.`id`)) AS `id`, LOWER(HEX(m.`batch_id`)) AS `batchId`, m.`level`, m.`kind`, LOWER(HEX(m.`ordo_order_id`)) AS `ordoOrderId`,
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
        /** ab 1.53.6: liefert MoveService (Closure gegen den Kreis MoveService → MoveInfoService) */
        private readonly ?\Closure $moves = null,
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
            return $this->moveInFor($positionIds, $context);
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Kennzeichen „verschoben“ nicht lesbar', ['exception' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * @param list<string> $positionIds
     *
     * @return array<string, array<string, mixed>|null>
     */
    private function moveInFor(array $positionIds, ?Context $context, ?array $open = null): array
    {
        $open ??= $this->openOf($positionIds);
        if ($open === []) {
            return [];
        }
        [$userId, $chef, $editable] = $this->viewer($context);
        $result = [];
        foreach ($open as $positionId => $move) {
            $result[$positionId] = $this->flagged($move, $userId, $chef, $editable);
        }

        return $result;
    }

    /**
     * Wer schaut? Ohne Kontext niemand (keine Knöpfe).
     *
     * @return array{0: ?string, 1: bool, 2: list<string>|null} userId, Chef, bearbeitbare Stationen
     */
    private function viewer(?Context $context): array
    {
        if ($context === null) {
            return [null, false, []];
        }
        $chef = self::isChef($context);
        $source = $context->getSource();

        return [$source instanceof AdminApiSource ? $source->getUserId() : null, $chef, $chef ? [] : $this->editableStationIds($context)];
    }

    /**
     * @param array<string, mixed> $move
     * @param list<string>|null $editable
     *
     * @return array<string, mixed>|null
     */
    private function flagged(array $move, ?string $userId, bool $chef, ?array $editable): ?array
    {
        return MoveRules::moveIn($move, $chef || ($userId !== null && $move['userId'] === $userId),
            $chef || \in_array($move['toStationId'], $editable ?? [], true));
    }

    /** Anzeige des eingefrorenen Stands: Name des Kundenstands, sonst Status (deutsch bzw. englisch). */
    private function freezeLabel(array $freeze, ?Context $context): ?string
    {
        $stageId = $freeze['customerStageId'] ?? null;
        if (\is_string($stageId) && Uuid::isValid($stageId)) {
            $languages = $context?->getLanguageIdChain() ?? [];
            $names = $this->connection->fetchAllKeyValue(
                'SELECT LOWER(HEX(`language_id`)), `name` FROM `ld_ordo_stage_translation` WHERE `ld_ordo_stage_id` = :id AND `name` IS NOT NULL',
                ['id' => Uuid::fromHexToBytes($stageId)],
            );
            foreach ([...$languages, ...array_keys($names)] as $language) {
                if (\is_string($names[$language] ?? null) && $names[$language] !== '') {
                    return (string) $names[$language];
                }
            }
        }
        $state = \is_string($freeze['state'] ?? null) ? $freeze['state'] : null;

        return $state !== null ? (PositionState::STATES[$state][0] ?? $state) : null;
    }

    /**
     * @param list<mixed> $values
     *
     * @return list<string>
     */
    private static function ids(array $values): array
    {
        return array_values(array_unique(array_filter(array_map(static fn (mixed $id): string => \is_string($id) ? strtolower($id) : '', $values),
            [Uuid::class, 'isValid'])));
    }

    // ----------------------------------------------------------------------------------------------------------------------------
    // Lesedienst `ordo.move_info` (5.34.9)

    /**
     * `{<positionId>: {moveIn|null, frozen}}` für jede bekannte Position. Ohne Kontext (fremde Stationslisten) sind `canUndo` und
     * `canReturn` false; die Routen prüfen die Rechte ohnehin selbst.
     *
     * @param list<mixed> $positionIds
     *
     * Ab 1.53.6 dazu `canMove` (bool): darf der Benutzer aus `$context` die Position verschieben (MoveService::canMoveFor(), Regel wie
     * `move-targets`: Recht und Quelle); ohne Kontext bzw. ohne Admin-Benutzer false.
     * Ab 1.53.7 (5.34.15) dazu `moveButton`, `returnButton` (MoveService::toolboxFor(), ohne Benutzer `mode none`) und `moveOut` (offene
     * Verschiebung weg von der bisherigen Station, auch ohne Kontext).
     *
     * @return array<string, array{moveIn: array<string, mixed>|null, frozen: bool, canMove: bool, moveButton: array<string, mixed>, returnButton: array<string, mixed>, moveOut: array<string, mixed>|null}>
     */
    public function forPositions(array $positionIds, ?Context $context = null): array
    {
        try {
            $ids = self::ids($positionIds);
            if ($ids === []) {
                return [];
            }
            $known = $this->connection->fetchAllKeyValue(
                'SELECT LOWER(HEX(`id`)), `customer_freeze` IS NOT NULL FROM `ld_ordo_position` WHERE `id` IN (:ids)',
                ['ids' => Uuid::fromHexToBytesList($ids)],
                ['ids' => ArrayParameterType::BINARY],
            );
            $open = $this->openOf(array_map('strval', array_keys($known)));
            $moveIn = $this->moveInFor(array_keys($known), $context, $open);
            $toolbox = $this->toolbox(array_map('strval', array_keys($known)), $context);
            $result = [];
            foreach ($known as $positionId => $frozen) {
                $box = $toolbox[$positionId] ?? self::noToolbox();
                $result[(string) $positionId] = ['moveIn' => $moveIn[$positionId] ?? null, 'frozen' => (bool) $frozen, 'canMove' => $box['canMove'],
                    'moveButton' => $box['moveButton'], 'returnButton' => $box['returnButton'], 'moveOut' => MoveRules::moveOut($open[$positionId] ?? null)];
            }

            return $result;
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: ordo.move_info forPositions fehlgeschlagen', ['exception' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * `{<lineItemId>: {positionId, moveIn|null, frozen}}`; Bestellpositionen ohne Ordo-Position fehlen.
     *
     * @param list<mixed> $lineItemIds
     *
     * @return array<string, array{positionId: string, moveIn: array<string, mixed>|null, frozen: bool, canMove: bool}>
     */
    public function forLineItems(array $lineItemIds, ?Context $context = null): array
    {
        try {
            $ids = self::ids($lineItemIds);
            if ($ids === []) {
                return [];
            }
            $map = $this->connection->fetchAllKeyValue(
                'SELECT LOWER(HEX(`order_line_item_id`)), LOWER(HEX(`id`)) FROM `ld_ordo_position` WHERE `order_line_item_id` IN (:ids)',
                ['ids' => Uuid::fromHexToBytesList($ids)],
                ['ids' => ArrayParameterType::BINARY],
            );
            $positions = $this->forPositions(array_values($map), $context);
            $result = [];
            foreach ($map as $lineItemId => $positionId) {
                if (isset($positions[$positionId])) {
                    $result[(string) $lineItemId] = ['positionId' => (string) $positionId] + $positions[$positionId];
                }
            }

            return $result;
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: ordo.move_info forLineItems fehlgeschlagen', ['exception' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * Offene bzw. begonnene Verschiebungen an eine Ordo-Station (neueste zuerst), je Eintrag `{moveId, level, positionId, lineItemId,
     * ordoOrderId, orderId, state, moveIn}`.
     *
     * @return list<array<string, mixed>>
     */
    public function forStation(string $ordoStationId, ?Context $context = null): array
    {
        try {
            if (!Uuid::isValid($ordoStationId)) {
                return [];
            }
            $rows = $this->connection->fetchAllAssociative(
                self::SELECT . " WHERE m.`to_station_id` = :id AND m.`state` IN ('open', 'started') ORDER BY m.`created_at` DESC",
                ['id' => Uuid::fromHexToBytes(strtolower($ordoStationId))],
            );
            $lineItems = [];
            $positionIds = array_values(array_filter(array_column($rows, 'positionId')));
            if ($positionIds !== []) {
                $lineItems = $this->connection->fetchAllKeyValue(
                    'SELECT LOWER(HEX(`id`)), LOWER(HEX(`order_line_item_id`)) FROM `ld_ordo_position` WHERE `id` IN (:ids)',
                    ['ids' => Uuid::fromHexToBytesList($positionIds)],
                    ['ids' => ArrayParameterType::BINARY],
                );
            }
            [$userId, $chef, $editable] = $this->viewer($context);

            return array_map(function (array $row) use ($lineItems, $userId, $chef, $editable): array {
                $move = self::row($row);

                return [
                    'moveId' => $move['id'], 'level' => $move['level'], 'positionId' => $move['positionId'],
                    'lineItemId' => $move['positionId'] !== null ? ($lineItems[$move['positionId']] ?? null) : null,
                    'ordoOrderId' => $move['ordoOrderId'], 'orderId' => $move['orderId'], 'state' => $move['state'],
                    'moveIn' => $this->flagged($move, $userId, $chef, $editable),
                ];
            }, $rows);
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: ordo.move_info forStation fehlgeschlagen', ['exception' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * `moveIn` zu einzelnen Verschiebungen (Aufgaben `moved` und `returned`, 5.34.4); nur offene bzw. begonnene.
     *
     * @param list<string> $moveIds
     *
     * @return array<string, array<string, mixed>> moveId => moveIn
     */
    public function moveInForMoves(array $moveIds, ?Context $context): array
    {
        try {
            $ids = self::ids($moveIds);
            if ($ids === []) {
                return [];
            }
            $rows = $this->connection->fetchAllAssociative(
                self::SELECT . " WHERE m.`id` IN (:ids) AND m.`state` IN ('open', 'started')",
                ['ids' => Uuid::fromHexToBytesList($ids)],
                ['ids' => ArrayParameterType::BINARY],
            );
            [$userId, $chef, $editable] = $this->viewer($context);
            $result = [];
            foreach ($rows as $row) {
                $move = self::row($row);
                $moveIn = $this->flagged($move, $userId, $chef, $editable);
                if ($moveIn !== null) {
                    $result[(string) $move['id']] = $moveIn;
                }
            }

            return $result;
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Kennzeichen „verschoben“ an Aufgaben nicht lesbar', ['exception' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * Eingefrorener Kundenstand je Position für die Akte („Kunde sieht: <Stand>“, 5.34.14): gespeicherter Stand plus `label`
     * (Kundenstand in der Sprache des Kontexts, sonst Status).
     *
     * @param list<string> $positionIds
     *
     * @return array<string, array<string, mixed>> positionId => customerFreeze
     */
    public function frozen(array $positionIds, ?Context $context = null): array
    {
        try {
            $ids = self::ids($positionIds);
            if ($ids === []) {
                return [];
            }
            $rows = $this->connection->fetchAllKeyValue(
                'SELECT LOWER(HEX(`id`)), `customer_freeze` FROM `ld_ordo_position` WHERE `id` IN (:ids) AND `customer_freeze` IS NOT NULL',
                ['ids' => Uuid::fromHexToBytesList($ids)],
                ['ids' => ArrayParameterType::BINARY],
            );
            $result = [];
            foreach ($rows as $positionId => $json) {
                $freeze = FreezeRules::decode($json);
                if ($freeze === null) {
                    continue;
                }
                unset($freeze['rankState']);
                $result[(string) $positionId] = $freeze + ['label' => $this->freezeLabel($freeze, $context)];
            }

            return $result;
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: eingefrorener Kundenstand nicht lesbar', ['exception' => $e->getMessage()]);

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

    /**
     * `canMove`, `moveButton`, `returnButton` je Position (1.53.6/1.53.7) in einem Aufruf; Fehler → `mode none` (der Lesedienst wirft nie).
     *
     * @param list<string> $positionIds
     *
     * @return array<string, array{canMove: bool, moveButton: array<string, mixed>, returnButton: array<string, mixed>}>
     */
    private function toolbox(array $positionIds, ?Context $context): array
    {
        if ($this->moves === null || $context === null) {
            return [];
        }
        try {
            $moves = ($this->moves)();

            return $moves instanceof MoveService ? $moves->toolboxFor($positionIds, $context) : [];
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Werkzeugkasten für ordo.move_info nicht lesbar', ['exception' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * Ohne Benutzer bzw. ohne MoveService: grau, Grund „nur für angemeldete Benutzer“ (deutsch, kein Kontext für die Sprache).
     *
     * @return array{canMove: bool, moveButton: array<string, mixed>, returnButton: array<string, mixed>}
     */
    public static function noToolbox(): array
    {
        $reason = MoveRules::toolboxText('no_user', 'de-DE');

        return [
            'canMove' => false,
            'moveButton' => ['mode' => MoveRules::MODE_NONE, 'text' => MoveRules::toolboxText('move', 'de-DE'), 'reason' => $reason],
            'returnButton' => ['enabled' => false, 'text' => MoveRules::toolboxText('return', 'de-DE'), 'reason' => $reason, 'target' => null],
        ];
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
