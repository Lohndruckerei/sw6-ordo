<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Station;

use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IntField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

/** Station in einem Arbeitsplatz mit Reihenfolge; eine Station darf in mehreren Arbeitsplätzen stehen (F2). */
class WorkspaceStationDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_ordo_workspace_station';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return WorkspaceStationEntity::class;
    }

    public function getCollectionClass(): string
    {
        return WorkspaceStationCollection::class;
    }

    public function getDefaults(): array
    {
        return ['position' => 0];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new FkField('workspace_id', 'workspaceId', WorkspaceDefinition::class))->addFlags(new Required()),
            (new FkField('station_id', 'stationId', StationDefinition::class))->addFlags(new Required()),
            new IntField('position', 'position'),
            new ManyToOneAssociationField('workspace', 'workspace_id', WorkspaceDefinition::class, 'id', false),
            new ManyToOneAssociationField('station', 'station_id', StationDefinition::class, 'id', false),
        ]);
    }
}
