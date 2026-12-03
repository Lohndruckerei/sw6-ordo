<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Stage;

use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\BoolField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

/**
 * Auslöser eines Stands (Vertrag admin-api.md 5.2): Ereignisname und optional Schlüssel im Ereignis.
 * Je `eventName` + `matchKey` höchstens ein Auslöser (eindeutige Spalte `match_slot` in der Datenbank).
 */
class OrdoStageTriggerDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_ordo_stage_trigger';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return OrdoStageTriggerEntity::class;
    }

    public function getCollectionClass(): string
    {
        return OrdoStageTriggerCollection::class;
    }

    public function getDefaults(): array
    {
        return ['active' => true];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new FkField('stage_id', 'stageId', OrdoStageDefinition::class))->addFlags(new Required()),
            (new StringField('event_name', 'eventName', 128))->addFlags(new Required()),
            (new StringField('match_key', 'matchKey', 64)),
            (new BoolField('active', 'active')),
            new ManyToOneAssociationField('stage', 'stage_id', OrdoStageDefinition::class, 'id', false),
        ]);
    }
}
