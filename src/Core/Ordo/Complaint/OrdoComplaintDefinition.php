<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Complaint;

use Lohndruckerei\Ordo\Core\Ordo\Order\OrdoOrderDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\BoolField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\CustomFields;
use Shopware\Core\Framework\DataAbstractionLayer\Field\DateField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\DateTimeField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FloatField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\LongTextField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\OneToManyAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

/**
 * Reklamation (F29 a, Vertrag admin-api.md 1.10, 5.7.14): gehört zu einer Akte, umfasst eine oder mehrere Positionen.
 * Nur lesen über die DAL (Arbeitsplatz); geschrieben wird ausschließlich über ComplaintService (Routen, Automatik).
 */
class OrdoComplaintDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_ordo_complaint';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new FkField('ordo_order_id', 'ordoOrderId', OrdoOrderDefinition::class))->addFlags(new Required()),
            (new IdField('order_id', 'orderId'))->addFlags(new Required()),
            (new IdField('order_version_id', 'orderVersionId'))->addFlags(new Required()),
            (new StringField('number', 'number', 64))->addFlags(new Required()),
            (new StringField('problem_type', 'problemType', 32))->addFlags(new Required()),
            (new LongTextField('description', 'description'))->addFlags(new Required()),
            new DateField('received_at', 'receivedAt'),
            new DateField('deadline_at', 'deadlineAt'),
            new BoolField('late', 'late'),
            new StringField('proposal_type', 'proposalType', 32),
            new FloatField('proposal_amount_net', 'proposalAmountNet'),
            new FloatField('proposal_amount_gross', 'proposalAmountGross'),
            new FloatField('proposal_percent', 'proposalPercent'),
            (new StringField('origin', 'origin', 16))->addFlags(new Required()),
            (new StringField('channel', 'channel', 16))->addFlags(new Required()),
            new IdField('created_by_customer_id', 'createdByCustomerId'),
            new IdField('created_by_user_id', 'createdByUserId'),
            new StringField('created_by_name', 'createdByName'),
            new BoolField('visible_to_customer', 'visibleToCustomer'),
            (new StringField('state', 'state', 32))->addFlags(new Required()),
            new StringField('resolution', 'resolution', 32),
            new LongTextField('decision_reason', 'decisionReason'),
            new FloatField('decision_amount_net', 'decisionAmountNet'),
            new FloatField('decision_amount_gross', 'decisionAmountGross'),
            new FloatField('decision_percent', 'decisionPercent'),
            new IdField('currency_id', 'currencyId'),
            new StringField('currency_iso_code', 'currencyIsoCode', 3),
            new IdField('decided_by_user_id', 'decidedByUserId'),
            new StringField('close_reason', 'closeReason', 500),
            new DateTimeField('submitted_at', 'submittedAt'),
            new DateTimeField('supplier_notified_at', 'supplierNotifiedAt'),
            new DateTimeField('supplier_decided_at', 'supplierDecidedAt'),
            new DateTimeField('review_started_at', 'reviewStartedAt'),
            new DateTimeField('decided_at', 'decidedAt'),
            new DateTimeField('execution_started_at', 'executionStartedAt'),
            new DateTimeField('resolved_at', 'resolvedAt'),
            new DateTimeField('state_changed_at', 'stateChangedAt'),
            new DateTimeField('replacement_shipped_at', 'replacementShippedAt'),
            new JsonField('settlement', 'settlement'),
            new JsonField('supplier_notices', 'supplierNotices'),
            new JsonField('damage_reports', 'damageReports'),
            new CustomFields(),
            new ManyToOneAssociationField('ordoOrder', 'ordo_order_id', OrdoOrderDefinition::class, 'id', false),
            new OneToManyAssociationField('positions', OrdoComplaintPositionDefinition::class, 'complaint_id'),
            new OneToManyAssociationField('comments', OrdoComplaintCommentDefinition::class, 'complaint_id'),
            new OneToManyAssociationField('media', OrdoComplaintMediaDefinition::class, 'complaint_id'),
            new OneToManyAssociationField('history', OrdoComplaintHistoryDefinition::class, 'complaint_id'),
        ]);
    }
}
