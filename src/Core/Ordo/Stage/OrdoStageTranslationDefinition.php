<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Stage;

use Shopware\Core\Framework\DataAbstractionLayer\EntityTranslationDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\LongTextField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

/**
 * Übersetzungen eines Stands: Name (Mitarbeiter) und Kundentext (Kundenkonto, Partnerportal).
 */
class OrdoStageTranslationDefinition extends EntityTranslationDefinition
{
    public const ENTITY_NAME = 'ld_ordo_stage_translation';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return OrdoStageTranslationEntity::class;
    }

    public function getCollectionClass(): string
    {
        return OrdoStageTranslationCollection::class;
    }

    protected function getParentDefinitionClass(): string
    {
        return OrdoStageDefinition::class;
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new StringField('name', 'name', 255))->addFlags(new Required()),
            (new LongTextField('customer_text', 'customerText')),
        ]);
    }
}
