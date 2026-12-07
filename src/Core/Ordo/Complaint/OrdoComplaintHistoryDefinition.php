<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Complaint;

use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\DateTimeField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\LongTextField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

/**
 * Statuswechsel einer Reklamation (5.7.2): wer, wann, Grund, Quelle.
 * Nur lesen über die DAL (Arbeitsplatz); geschrieben wird ausschließlich über ComplaintService (Routen, Automatik).
 */
class OrdoComplaintHistoryDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_ordo_complaint_history';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new FkField('complaint_id', 'complaintId', OrdoComplaintDefinition::class))->addFlags(new Required()),
            new StringField('from_state', 'fromState', 32),
            (new StringField('to_state', 'toState', 32))->addFlags(new Required()),
            (new DateTimeField('at', 'at'))->addFlags(new Required()),
            new IdField('user_id', 'userId'),
            new StringField('user_name', 'userName'),
            (new StringField('actor_type', 'actorType', 16))->addFlags(new Required()),
            new LongTextField('reason', 'reason'),
            (new StringField('source', 'source', 80))->addFlags(new Required()),
            new ManyToOneAssociationField('complaint', 'complaint_id', OrdoComplaintDefinition::class, 'id', false),
        ]);
    }
}
