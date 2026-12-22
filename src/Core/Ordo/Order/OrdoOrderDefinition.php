<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Order;

use Lohndruckerei\Ordo\Core\Ordo\SupplierOrder\OrdoSupplierOrderDefinition;
use Lohndruckerei\Ordo\Core\Ordo\Event\OrdoEventDefinition;
use Lohndruckerei\Ordo\Core\Ordo\Position\OrdoPositionDefinition;
use Shopware\Core\Checkout\Order\OrderDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\BoolField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\DateTimeField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\CascadeDelete;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Runtime;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IntField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\LongTextField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\OneToManyAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ReferenceVersionField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

/**
 * Auftragsakte: genau eine je Shopware-Bestellung.
 */
class OrdoOrderDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_ordo_order';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return OrdoOrderEntity::class;
    }

    public function getCollectionClass(): string
    {
        return OrdoOrderCollection::class;
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new FkField('order_id', 'orderId', OrderDefinition::class))->addFlags(new Required()),
            (new ReferenceVersionField(OrderDefinition::class))->addFlags(new Required()),
            new LongTextField('note', 'note'),
            // Ordo Archiv (8a): Abschluss = Beginn der Aufbewahrungsfrist; „nicht löschen“ je Auftrag
            new DateTimeField('completed_at', 'completedAt'),
            new BoolField('archive_keep', 'archiveKeep'),
            new StringField('archive_keep_reason', 'archiveKeepReason', 500),
            // mindestens eine Position mit Kennzeichen „Nachbestellung“ (Filter der Auftragsliste); schreibt nur ReorderService
            new BoolField('is_reorder', 'isReorder'),
            // Zahlungstor E30 (admin-api.md 1.1, 5.3): schreibt nur PaymentGateService
            new JsonField('payment_release', 'paymentRelease'),
            new JsonField('payment_withdrawal', 'paymentWithdrawal'),
            new JsonField('payment_marked_paid', 'paymentMarkedPaid'),
            // Zahlungserinnerungen E32 (5.4): ab E-3 (Vertrag 1.45, 5.28) bei Pecunia; Spalten bleiben für Pecunias einmalige Übernahme, Ordo schreibt sie nicht mehr
            new IntField('payment_reminder_level', 'paymentReminderLevel'),
            new DateTimeField('payment_reminder_at', 'paymentReminderAt'),
            // Zahlungsaufforderung F26 (5.5): ab E-3 bei Pecunia; Ordo schreibt das Feld nicht mehr
            new JsonField('payment_request', 'paymentRequest'),
            // Rechnungskauf gesperrt (admin-api.md 1.17, 5.10.2): beim Lesen aus dem Protokoll, setzt DunningSubscriber
            (new JsonField('invoice_blocked', 'invoiceBlocked'))->addFlags(new Runtime()),
            // Stationen Stufe 4 (admin-api.md 1.24, 5.15): Freigabe auf Nachweis und Teillieferungen; schreiben nur PaymentGateService bzw. ShippingService
            new JsonField('payment_proof', 'paymentProof'),
            new JsonField('partial_deliveries', 'partialDeliveries'),
            new ManyToOneAssociationField('order', 'order_id', OrderDefinition::class, 'id', false),
            (new OneToManyAssociationField('positions', OrdoPositionDefinition::class, 'ordo_order_id'))->addFlags(new CascadeDelete()),
            (new OneToManyAssociationField('events', OrdoEventDefinition::class, 'ordo_order_id'))->addFlags(new CascadeDelete()),
            (new OneToManyAssociationField('supplierOrders', OrdoSupplierOrderDefinition::class, 'ordo_order_id'))->addFlags(new CascadeDelete()),
        ]);
    }
}
