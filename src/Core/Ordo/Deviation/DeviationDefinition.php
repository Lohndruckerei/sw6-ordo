<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Deviation;

use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;
use Shopware\Core\Framework\DataAbstractionLayer\Field\BoolField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\DateTimeField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IntField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;

/**
 * Abweichung von der Bestellung (Vertrag 1.53, admin-api.md 5.35.2): DAL lesen mit `ld_ordo_order:read` (das Recht `ld_ordo.viewer`
 * bringt `ld_ordo_deviation:read` mit); schreibt nur der Kern (DeviationService). Keine Fremdschlüssel.
 */
class DeviationDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_ordo_deviation';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return DeviationEntity::class;
    }

    public function getCollectionClass(): string
    {
        return DeviationCollection::class;
    }

    public function getDefaults(): array
    {
        return ['sourcePlugin' => 'opus', 'state' => 'open', 'revision' => 0, 'textEdited' => false];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new StringField('source_plugin', 'sourcePlugin', 32))->addFlags(new Required()),
            (new IdField('job_id', 'jobId'))->addFlags(new Required()),
            (new StringField('source_key', 'sourceKey', 190))->addFlags(new Required()),
            (new IntField('revision', 'revision'))->addFlags(new Required()),
            new StringField('last_event_id', 'lastEventId', 64),
            (new IdField('ordo_order_id', 'ordoOrderId'))->addFlags(new Required()),
            (new IdField('order_id', 'orderId'))->addFlags(new Required()),
            new IdField('position_id', 'positionId'),
            new IdField('line_item_id', 'lineItemId'),
            (new JsonField('label', 'label'))->addFlags(new Required()),
            (new JsonField('ordered', 'ordered'))->addFlags(new Required()),
            (new JsonField('changed', 'changed'))->addFlags(new Required()),
            new JsonField('reported_by', 'reportedBy'),
            new DateTimeField('reported_at', 'reportedAt'),
            (new StringField('customer_text', 'customerText', 500))->addFlags(new Required()),
            new BoolField('text_edited', 'textEdited'),
            new StringField('decision', 'decision', 16),
            new IdField('charge_id', 'chargeId'),
            (new StringField('state', 'state', 16))->addFlags(new Required()),
            new JsonField('decided_by', 'decidedBy'),
            new DateTimeField('decided_at', 'decidedAt'),
            new StringField('reason', 'reason', 1000),
        ]);
    }
}
