<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Position;

use Lohndruckerei\Ordo\Core\Ordo\Order\OrdoOrderDefinition;
use Lohndruckerei\Ordo\Core\Ordo\Stage\OrdoStageDefinition;
use Lohndruckerei\Ordo\Core\Ordo\SupplierOrder\OrdoSupplierOrderDefinition;
use Lohndruckerei\Ordo\Service\PositionState;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemDefinition;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\BoolField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\DateTimeField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Runtime;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IntField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\WriteProtected;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ReferenceVersionField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StateMachineStateField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;
use Shopware\Core\System\StateMachine\Aggregation\StateMachineState\StateMachineStateDefinition;

/**
 * Position der Auftragsakte mit eigenem Status (Status-Maschine ld_ordo_position.state).
 * supplierId verweist lose auf LieferLotse (ld_supplier), ohne Fremdschlüssel.
 */
class OrdoPositionDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_ordo_position';

    public const TARGET_INTERNAL = 'internal';
    public const TARGET_SUPPLIER = 'supplier';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return OrdoPositionEntity::class;
    }

    public function getCollectionClass(): string
    {
        return OrdoPositionCollection::class;
    }

    protected function getParentDefinitionClass(): ?string
    {
        return OrdoOrderDefinition::class;
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new FkField('ordo_order_id', 'ordoOrderId', OrdoOrderDefinition::class))->addFlags(new Required()),
            (new FkField('order_line_item_id', 'orderLineItemId', OrderLineItemDefinition::class))->addFlags(new Required()),
            (new ReferenceVersionField(OrderLineItemDefinition::class))->addFlags(new Required()),
            (new StateMachineStateField('state_id', 'stateId', PositionState::MACHINE))->addFlags(new Required()),
            new StringField('target', 'target', 16),
            new IdField('supplier_id', 'supplierId'),
            // Herkunft der Zuteilung: mensura, lieferlotse, manual
            new StringField('assignment_source', 'assignmentSource', 16),
            new FkField('supplier_order_id', 'supplierOrderId', OrdoSupplierOrderDefinition::class),
            new StringField('hold_reason', 'holdReason', 500),
            // Stand je Position (KONZEPT E25, admin-api.md 5.2): aktueller und letzter kundensichtbarer, nur über StageService
            new FkField('stage_id', 'stageId', OrdoStageDefinition::class),
            new DateTimeField('stage_set_at', 'stageSetAt'),
            new StringField('stage_source', 'stageSource', 128),
            new FkField('customer_stage_id', 'customerStageId', OrdoStageDefinition::class),
            new DateTimeField('customer_stage_set_at', 'customerStageSetAt'),
            new StringField('customer_stage_source', 'customerStageSource', 128),
            // Kennzeichen „Nachbestellung“ (Proba Q49, Vertrag 0.7); schreibt nur ReorderService
            new JsonField('reorder', 'reorder'),
            // Auftragsnummer des Lieferanten je Position (F28 a, admin-api.md 1.9, 5.6): schreibt nur SupplierReferenceService
            new StringField('supplier_reference', 'supplierReference', 128),
            new StringField('supplier_reference_source', 'supplierReferenceSource', 16),
            // Stationen Stufe 2 (Vertrag 1.22, 5.13.8/5.13.9): nur lesen, schreibt nur der Kern (PathService, PathStationService)
            new BoolField('off_path', 'offPath'),
            new JsonField('off_path_info', 'offPathInfo'),
            new JsonField('goods_in', 'goodsIn'),
            new JsonField('stock_check', 'stockCheck'),
            // ab 1.52 (5.34.6/5.34.14): Halt aus einer Verschiebung, eingefrorener Kundenstand; nur lesen
            (new IdField('hold_by_move_id', 'holdByMoveId'))->addFlags(new WriteProtected(Context::SYSTEM_SCOPE)),
            (new JsonField('customer_freeze', 'customerFreeze'))->addFlags(new WriteProtected(Context::SYSTEM_SCOPE)),
            // „Best.-Nr. - Pos.“ (F27 a, 5.6): ohne Speicherung, beim Lesen gesetzt (PositionNumberSubscriber)
            (new StringField('position_number', 'positionNumber'))->addFlags(new Runtime()),
            // ab 1.53.7 (5.34.15): Werkzeugkasten, nur beim Lesen über die Admin-API gesetzt (ToolboxSubscriber)
            (new JsonField('move_button', 'moveButton'))->addFlags(new Runtime()),
            (new JsonField('return_button', 'returnButton'))->addFlags(new Runtime()),
            (new IntField('position_index', 'positionIndex'))->addFlags(new Runtime()),
            new ManyToOneAssociationField('ordoOrder', 'ordo_order_id', OrdoOrderDefinition::class, 'id', false),
            new ManyToOneAssociationField('orderLineItem', 'order_line_item_id', OrderLineItemDefinition::class, 'id', false),
            new ManyToOneAssociationField('supplierOrder', 'supplier_order_id', OrdoSupplierOrderDefinition::class, 'id', false),
            new ManyToOneAssociationField('stateMachineState', 'state_id', StateMachineStateDefinition::class, 'id', true),
            new ManyToOneAssociationField('stage', 'stage_id', OrdoStageDefinition::class, 'id', false),
            new ManyToOneAssociationField('customerStage', 'customer_stage_id', OrdoStageDefinition::class, 'id', false),
        ]);
    }
}
