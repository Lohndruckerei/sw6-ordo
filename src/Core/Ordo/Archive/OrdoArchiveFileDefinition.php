<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Archive;

use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\DateTimeField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IntField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

/**
 * Ordo Archiv (KONZEPT 8a/9): ein unveränderbarer Eintrag je eingelieferter Datei. Bestellung und Position nur per ID
 * (lose), Bestellnummer und Positionstext als Schnappschuss. Gelöscht wird nur die Datei; der Eintrag bleibt mit
 * `deletedAt` und `deletion` ({rule, months, completedAt, deletedBy, runAt}) als Nachweis.
 */
class OrdoArchiveFileDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_ordo_archive_file';

    public const SOURCES = ['proba', 'opus', 'ordo'];

    /** Bekannte Arten (frei erweiterbar, technischer Name aus a–z, 0–9, _). */
    public const KIND_ARTWORK = 'artwork';
    public const KIND_JOB_SHEET = 'job_sheet';
    public const KIND_PROOF = 'proof';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return OrdoArchiveFileEntity::class;
    }

    public function getCollectionClass(): string
    {
        return OrdoArchiveFileCollection::class;
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new IdField('order_id', 'orderId'))->addFlags(new Required()),
            new StringField('order_number', 'orderNumber', 64),
            (new IdField('order_line_item_id', 'orderLineItemId'))->addFlags(new Required()),
            new StringField('position_label', 'positionLabel'),
            (new StringField('source', 'source', 16))->addFlags(new Required()),
            (new StringField('kind', 'kind', 32))->addFlags(new Required()),
            (new IntField('version', 'version', 1))->addFlags(new Required()),
            (new StringField('file_name', 'fileName'))->addFlags(new Required()),
            (new StringField('path', 'path', 1024))->addFlags(new Required()),
            (new StringField('sha256', 'sha256', 64))->addFlags(new Required()),
            (new IntField('size', 'size', 0))->addFlags(new Required()),
            new StringField('mime_type', 'mimeType'),
            new StringField('stored_by', 'storedBy'),
            new IntField('access_count', 'accessCount', 0),
            new DateTimeField('last_accessed_at', 'lastAccessedAt'),
            new DateTimeField('deleted_at', 'deletedAt'),
            new JsonField('deletion', 'deletion'),
        ]);
    }
}
