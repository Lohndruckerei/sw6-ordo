<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Move;

use Lohndruckerei\Ordo\Core\Ordo\Station\WorkspaceDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;

/** Regel „Von × Nach“ (Vertrag 1.52, admin-api.md 5.34.2): DAL nur lesen (`ld_ordo.setup`, `ld_ordo.setup_view`); schreiben nur über `POST /move/rules`. */
class MoveRuleDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_ordo_move_rule';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return MoveRuleEntity::class;
    }

    public function getCollectionClass(): string
    {
        return MoveRuleCollection::class;
    }

    public function getDefaults(): array
    {
        return ['scope' => 'all'];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new FkField('from_workspace_id', 'fromWorkspaceId', WorkspaceDefinition::class))->addFlags(new Required()),
            (new FkField('to_workspace_id', 'toWorkspaceId', WorkspaceDefinition::class))->addFlags(new Required()),
            (new StringField('scope', 'scope', 16))->addFlags(new Required()),
            new JsonField('station_ids', 'stationIds'),
            new StringField('updated_by', 'updatedBy', 255),
            new ManyToOneAssociationField('fromWorkspace', 'from_workspace_id', WorkspaceDefinition::class, 'id', false),
            new ManyToOneAssociationField('toWorkspace', 'to_workspace_id', WorkspaceDefinition::class, 'id', false),
        ]);
    }
}
