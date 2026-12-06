<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * „Auf Teilweise versendet zurücksetzen“ je Position (F25 a, Vertrag 1.7, 5.2): Status zurück vor den Versand
 * (`supplier_ordered` bzw. `ready_to_ship`), Stand „Teilweise versendet“ von Hand, „Abgeschlossen“ des Auftrags zurücknehmen.
 * Die nächste Versandmeldung schaltet wieder auf „Komplett versendet“ (InternalShipmentRules::count).
 */
class ShippingResetService
{
    public function __construct(
        private readonly Connection $connection,
        private readonly OrderFileService $orderFileService,
        private readonly StageService $stages,
    ) {
    }

    /**
     * @return array{stateId: ?string, stageId: string}
     */
    public function reset(string $positionId, ?string $reason, Context $context): array
    {
        $positionId = strtolower($positionId);
        $position = Uuid::isValid($positionId) ? $this->position($positionId) : null;
        if ($position === null) {
            throw new \OutOfBoundsException('Unbekannte Position.');
        }
        $reason = ShippingResetRules::assertReason($reason);
        if (!ShippingResetRules::allowed($position['state'], $position['stageName'])) {
            throw new \InvalidArgumentException('Zurücksetzen geht nur bei Positionen, die „Komplett versendet“ sind.');
        }
        $stages = $this->stageIds([ShippingResetRules::STAGE_PARTIAL, ShippingResetRules::STAGE_SHIPPED]);
        $partialId = $stages[ShippingResetRules::STAGE_PARTIAL] ?? null;
        if ($partialId === null) {
            throw new \InvalidArgumentException('Der Stand „Teilweise versendet“ fehlt im Statuskatalog oder ist inaktiv. Bitte zuerst im Statuskatalog anlegen bzw. aktivieren.');
        }
        $text = ShippingResetRules::reason($reason);

        // (1) Status zurück vor den Versand – wie jeder Statuswechsel (Protokoll, Folgen, `completedAt` geleert)
        $to = $position['state'];
        $action = ShippingResetRules::action($position['state'], ShippingResetRules::targetState($position['target'], $position['hasSupplierOrder']));
        if ($action !== null) {
            $to = $this->orderFileService->transition($position['id'], $action, $text, $context)->getStateMachineState()?->getTechnicalName() ?? $to;
        }

        // (2) Stand von Hand „Teilweise versendet“
        if ($position['stageId'] !== $partialId) {
            $this->stages->set($position['id'], $partialId, $text, $context);
        }

        // (3) „Abgeschlossen“ des Auftrags zurücknehmen: andere Positionen im Bereich `done` wieder „Komplett versendet“
        $reopened = 0;
        $shippedId = $stages[ShippingResetRules::STAGE_SHIPPED] ?? null;
        if ($shippedId !== null) {
            foreach ($this->donePositions($position['ordoOrderId'], $position['id']) as $otherId) {
                $this->stages->set($otherId, $shippedId, ShippingResetRules::reopenReason($position['label'], $reason), $context);
                ++$reopened;
            }
        }

        $this->orderFileService->log($position['ordoOrderId'], ShippingResetRules::TYPE, ShippingResetRules::message($reason, $position['state'], (string) $to, $reopened), [
            'from' => $position['state'],
            'to' => $to,
            'stageId' => $partialId,
            'reopened' => $reopened,
        ], $context, $position['id']);

        return ['stateId' => $this->stateId($position['id']), 'stageId' => $partialId];
    }

    /**
     * @return array{id: string, ordoOrderId: string, state: ?string, stageId: ?string, stageName: ?string, target: ?string, hasSupplierOrder: bool, label: ?string}|null
     */
    private function position(string $positionId): ?array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(p.`id`)) AS `id`, LOWER(HEX(p.`ordo_order_id`)) AS `ordoOrderId`, s.`technical_name` AS `state`,
                    LOWER(HEX(p.`stage_id`)) AS `stageId`, st.`technical_name` AS `stageName`, p.`target`,
                    p.`supplier_order_id` IS NOT NULL AS `hasSupplierOrder`, li.`label`
             FROM `ld_ordo_position` p
             LEFT JOIN `state_machine_state` s ON s.`id` = p.`state_id`
             LEFT JOIN `ld_ordo_stage` st ON st.`id` = p.`stage_id`
             LEFT JOIN `order_line_item` li ON li.`id` = p.`order_line_item_id` AND li.`version_id` = p.`order_line_item_version_id`
             WHERE p.`id` = :id',
            ['id' => Uuid::fromHexToBytes($positionId)]
        );
        if ($row === false) {
            return null;
        }

        return [
            'id' => (string) $row['id'],
            'ordoOrderId' => (string) $row['ordoOrderId'],
            'state' => $row['state'] !== null ? (string) $row['state'] : null,
            'stageId' => $row['stageId'] !== null ? (string) $row['stageId'] : null,
            'stageName' => $row['stageName'] !== null ? (string) $row['stageName'] : null,
            'target' => $row['target'] !== null ? (string) $row['target'] : null,
            'hasSupplierOrder' => (bool) $row['hasSupplierOrder'],
            'label' => $row['label'] !== null ? (string) $row['label'] : null,
        ];
    }

    /**
     * Aktive Stände nach technischem Namen.
     *
     * @param list<string> $names
     *
     * @return array<string, string>
     */
    private function stageIds(array $names): array
    {
        $ids = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT `technical_name`, LOWER(HEX(`id`)) AS `id` FROM `ld_ordo_stage` WHERE `technical_name` IN (:names) AND `active` = 1',
            ['names' => $names],
            ['names' => ArrayParameterType::STRING]
        ) as $row) {
            $ids[(string) $row['technical_name']] = (string) $row['id'];
        }

        return $ids;
    }

    /**
     * Andere, nicht stornierte Positionen des Auftrags mit Stand im Bereich `done`.
     *
     * @return list<string>
     */
    private function donePositions(string $ordoOrderId, string $exceptId): array
    {
        return array_map('strval', $this->connection->fetchFirstColumn(
            'SELECT LOWER(HEX(p.`id`)) FROM `ld_ordo_position` p
             JOIN `ld_ordo_stage` st ON st.`id` = p.`stage_id`
             LEFT JOIN `state_machine_state` s ON s.`id` = p.`state_id`
             WHERE p.`ordo_order_id` = :order AND p.`id` <> :except AND st.`area` = :done AND (s.`technical_name` IS NULL OR s.`technical_name` <> :cancelled)',
            ['order' => Uuid::fromHexToBytes($ordoOrderId), 'except' => Uuid::fromHexToBytes($exceptId), 'done' => StageCatalog::AREA_DONE, 'cancelled' => PositionState::CANCELLED]
        ));
    }

    private function stateId(string $positionId): ?string
    {
        $id = $this->connection->fetchOne('SELECT LOWER(HEX(`state_id`)) FROM `ld_ordo_position` WHERE `id` = :id', ['id' => Uuid::fromHexToBytes($positionId)]);

        return $id !== false && $id !== null ? (string) $id : null;
    }
}
