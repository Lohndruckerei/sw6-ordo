<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Complaint;

use Lohndruckerei\Ordo\Core\Ordo\Position\OrdoPositionDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FloatField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IntField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

/**
 * Position einer Reklamation mit Referenz `REKLA[n]_<Best.-Nr. - Pos.>` (Zähler im Präfix, 5.7.1).
 * Nur lesen über die DAL (Arbeitsplatz); geschrieben wird ausschließlich über ComplaintService (Routen, Automatik).
 */
class OrdoComplaintPositionDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_ordo_complaint_position';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new FkField('complaint_id', 'complaintId', OrdoComplaintDefinition::class))->addFlags(new Required()),
            (new FkField('position_id', 'positionId', OrdoPositionDefinition::class))->addFlags(new Required()),
            (new IdField('order_line_item_id', 'orderLineItemId'))->addFlags(new Required()),
            (new StringField('reference', 'reference', 64))->addFlags(new Required()),
            (new IntField('counter', 'counter'))->addFlags(new Required()),
            new StringField('position_number', 'positionNumber', 48),
            new IntField('position_index', 'positionIndex'),
            new StringField('label', 'label'),
            (new IntField('quantity', 'quantity'))->addFlags(new Required()),
            new StringField('target', 'target', 16),
            new IdField('supplier_id', 'supplierId'),
            new JsonField('shipment_ids', 'shipmentIds'),
            new JsonField('replacement', 'replacement'),
            new FloatField('line_total_net', 'lineTotalNet'),
            new FloatField('line_total_gross', 'lineTotalGross'),
            new ManyToOneAssociationField('complaint', 'complaint_id', OrdoComplaintDefinition::class, 'id', false),
            new ManyToOneAssociationField('position', 'position_id', OrdoPositionDefinition::class, 'id', false),
        ]);
    }
}
