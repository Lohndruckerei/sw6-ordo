<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Complaint;

use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\DateTimeField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IntField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

/**
 * Foto bzw. Datei zur Reklamation (5.7.4): Shopware-Medium, privat; Ausgabe nur über Ordos Routen.
 * Nur lesen über die DAL (Arbeitsplatz); geschrieben wird ausschließlich über ComplaintService (Routen, Automatik).
 */
class OrdoComplaintMediaDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_ordo_complaint_media';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new FkField('complaint_id', 'complaintId', OrdoComplaintDefinition::class))->addFlags(new Required()),
            (new IdField('media_id', 'mediaId'))->addFlags(new Required()),
            new FkField('comment_id', 'commentId', OrdoComplaintCommentDefinition::class),
            (new StringField('source', 'source', 16))->addFlags(new Required()),
            (new StringField('file_name', 'fileName'))->addFlags(new Required()),
            (new StringField('mime_type', 'mimeType', 64))->addFlags(new Required()),
            (new IntField('size', 'size'))->addFlags(new Required()),
            (new DateTimeField('uploaded_at', 'uploadedAt'))->addFlags(new Required()),
            new ManyToOneAssociationField('complaint', 'complaint_id', OrdoComplaintDefinition::class, 'id', false),
        ]);
    }
}
