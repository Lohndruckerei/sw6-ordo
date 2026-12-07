<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Complaint;

use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\LongTextField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

/**
 * Kommentar zur Reklamation (5.7.5): `internal` nur im Arbeitsplatz, `customer` auch für den Kunden.
 * Nur lesen über die DAL (Arbeitsplatz); geschrieben wird ausschließlich über ComplaintService (Routen, Automatik).
 */
class OrdoComplaintCommentDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_ordo_complaint_comment';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new FkField('complaint_id', 'complaintId', OrdoComplaintDefinition::class))->addFlags(new Required()),
            (new StringField('visibility', 'visibility', 16))->addFlags(new Required()),
            (new StringField('author_type', 'authorType', 16))->addFlags(new Required()),
            new IdField('author_user_id', 'authorUserId'),
            new IdField('author_customer_id', 'authorCustomerId'),
            new StringField('author_name', 'authorName'),
            (new LongTextField('message', 'message'))->addFlags(new Required()),
            new ManyToOneAssociationField('complaint', 'complaint_id', OrdoComplaintDefinition::class, 'id', false),
        ]);
    }
}
