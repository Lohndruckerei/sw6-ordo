<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Service6;

use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\BoolField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IntField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

/** Textbaustein für Outlook (E17, Vertrag 1.26, 5.17.3); schreibt nur TextTemplateService. */
class OrdoTextTemplateDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_ordo_text_template';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new StringField('technical_name', 'technicalName', 64))->addFlags(new Required()),
            new JsonField('contexts', 'contexts'),
            (new JsonField('texts', 'texts'))->addFlags(new Required()),
            new BoolField('active', 'active'),
            new IntField('position', 'position'),
            new StringField('updated_by', 'updatedBy', 255),
        ]);
    }
}
