<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Stage;

use Lohndruckerei\Ordo\Core\Ordo\Position\OrdoPositionDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\BoolField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\CascadeDelete;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\RestrictDelete;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IntField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\OneToManyAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\TranslatedField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\TranslationsAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

/**
 * Statuskatalog (KONZEPT E25, Vertrag admin-api.md 5.2): ein „Stand“, den eine Position zusätzlich zum technischen
 * Status trägt. Pflege über die DAL mit `ld_ordo.admin`; Positionen setzt nur der Kern (StageService).
 * Löschen ist gesperrt, solange eine Position den Stand trägt (deaktivieren statt löschen).
 */
class OrdoStageDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_ordo_stage';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return OrdoStageEntity::class;
    }

    public function getCollectionClass(): string
    {
        return OrdoStageCollection::class;
    }

    public function getDefaults(): array
    {
        return ['visibility' => 'customer', 'position' => 0, 'colorKey' => 'neutral', 'active' => true];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new StringField('technical_name', 'technicalName', 64))->addFlags(new Required()),
            (new TranslatedField('name')),
            (new TranslatedField('customerText')),
            (new StringField('visibility', 'visibility', 16))->addFlags(new Required()),
            (new StringField('area', 'area', 16))->addFlags(new Required()),
            (new IntField('position', 'position'))->addFlags(new Required()),
            (new StringField('color_key', 'colorKey', 16))->addFlags(new Required()),
            (new StringField('icon', 'icon', 64)),
            (new BoolField('active', 'active')),
            (new TranslationsAssociationField(OrdoStageTranslationDefinition::class, 'ld_ordo_stage_id'))->addFlags(new Required()),
            (new OneToManyAssociationField('triggers', OrdoStageTriggerDefinition::class, 'stage_id'))->addFlags(new CascadeDelete()),
            (new OneToManyAssociationField('positions', OrdoPositionDefinition::class, 'stage_id'))->addFlags(new RestrictDelete()),
            (new OneToManyAssociationField('customerPositions', OrdoPositionDefinition::class, 'customer_stage_id'))->addFlags(new RestrictDelete()),
        ]);
    }
}
