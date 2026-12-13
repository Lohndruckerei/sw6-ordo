<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Station;

use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\BoolField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\CascadeDelete;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IntField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\OneToManyAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

/**
 * Station (KONZEPT-STATIONEN §4.2, Vertrag 1.21 Entwurf, admin-api.md 5.12): eingerichtete Instanz eines Stationstyps, global.
 * `active=false` nur, wenn leer; benutzte Stationen werden ausgeblendet (`hidden`), nicht gelöscht (A3). Fremde IDs nur in `config`.
 * Schreiben nur über StationService (Admin-Routen), lesen auch über die DAL.
 */
class StationDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_ordo_station';
    public const KIND_FLOW = 'flow';
    public const KIND_OVERVIEW = 'overview';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return StationEntity::class;
    }

    public function getCollectionClass(): string
    {
        return StationCollection::class;
    }

    public function getDefaults(): array
    {
        return ['kind' => self::KIND_FLOW, 'active' => true, 'hidden' => false, 'hideWhenEmpty' => false, 'position' => 0];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new StringField('type_key', 'typeKey', 64))->addFlags(new Required()),
            (new StringField('plugin', 'plugin', 32))->addFlags(new Required()),
            (new StringField('name', 'name', 80))->addFlags(new Required()),
            new StringField('short_name', 'shortName', 16),
            new StringField('icon', 'icon', 64),
            new StringField('color', 'color', 16),
            (new StringField('kind', 'kind', 16))->addFlags(new Required()),
            new JsonField('config', 'config'),
            new BoolField('active', 'active'),
            new BoolField('hidden', 'hidden'),
            new BoolField('hide_when_empty', 'hideWhenEmpty'),
            new IntField('position', 'position'),
            (new OneToManyAssociationField('workspaceStations', WorkspaceStationDefinition::class, 'station_id'))->addFlags(new CascadeDelete()),
        ]);
    }
}
