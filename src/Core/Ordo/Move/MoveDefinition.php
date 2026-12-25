<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Move;

use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;
use Shopware\Core\Framework\DataAbstractionLayer\Field\DateTimeField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\LongTextField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;

/** Verschiebung (Vertrag 1.52, admin-api.md 5.34.4): DAL lesen mit `ld_ordo_position:read`; schreibt nur der Kern (MoveService). Keine Fremdschlüssel: Namen bleiben lesbar, auch wenn Station oder Arbeitsplatz gelöscht werden. */
class MoveDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_ordo_move';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return MoveEntity::class;
    }

    public function getCollectionClass(): string
    {
        return MoveCollection::class;
    }

    public function getDefaults(): array
    {
        return ['level' => 'position', 'state' => 'open', 'kind' => 'move'];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new IdField('batch_id', 'batchId'))->addFlags(new Required()),
            (new StringField('level', 'level', 16))->addFlags(new Required()),
            // ab 1.53.7 (5.34.15): `move` bzw. `fetch` („Zu mir holen“)
            new StringField('kind', 'kind', 16),
            (new IdField('ordo_order_id', 'ordoOrderId'))->addFlags(new Required()),
            new IdField('order_id', 'orderId'),
            new IdField('position_id', 'positionId'),
            new IdField('from_workspace_id', 'fromWorkspaceId'),
            new StringField('from_workspace_name', 'fromWorkspaceName', 80),
            new IdField('from_station_id', 'fromStationId'),
            new StringField('from_station_name', 'fromStationName', 80),
            new IdField('to_workspace_id', 'toWorkspaceId'),
            new StringField('to_workspace_name', 'toWorkspaceName', 80),
            new IdField('to_station_id', 'toStationId'),
            new StringField('to_station_name', 'toStationName', 80),
            new IdField('reason_id', 'reasonId'),
            new StringField('reason_label', 'reasonLabel', 255),
            new LongTextField('text', 'text'),
            new IdField('user_id', 'userId'),
            new StringField('user_name', 'userName', 255),
            (new StringField('state', 'state', 16))->addFlags(new Required()),
            new JsonField('execution', 'execution'),
            new IdField('undo_of_move_id', 'undoOfMoveId'),
            new IdField('return_of_move_id', 'returnOfMoveId'),
            new DateTimeField('started_at', 'startedAt'),
            new DateTimeField('closed_at', 'closedAt'),
        ]);
    }
}
