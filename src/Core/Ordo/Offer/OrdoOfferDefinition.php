<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Offer;

use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\DateField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\DateTimeField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FloatField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

/**
 * Angebot (Vertrag admin-api.md 1.15, 5.9.1, KONZEPT E23): Abzug des Warenkorbs mit den von Mensura gerechneten Preisen,
 * nie EK. Schreibt nur der Kern (OfferService); die Administration liest über die DAL bzw. die Admin-Routen 5.9.4.
 * Lose gekoppelt: Kunde, Kanal, Sprache, Währung und Bestellung nur als IDs ohne Fremdschlüssel.
 * `lineItems` = was zum Wiederherstellen des Warenkorbs nötig ist (Produkt, Menge, Mensura-Konfiguration).
 */
class OrdoOfferDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_ordo_offer';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new StringField('number', 'number', 64))->addFlags(new Required()),
            (new DateField('offer_date', 'date'))->addFlags(new Required()),
            (new DateField('valid_until', 'validUntil'))->addFlags(new Required()),
            (new IdField('sales_channel_id', 'salesChannelId'))->addFlags(new Required()),
            (new IdField('language_id', 'languageId'))->addFlags(new Required()),
            (new IdField('currency_id', 'currencyId'))->addFlags(new Required()),
            new IdField('customer_id', 'customerId'),
            new IdField('customer_group_id', 'customerGroupId'),
            new StringField('email', 'email', 255),
            (new StringField('source', 'source', 16))->addFlags(new Required()),
            (new StringField('status', 'status', 16))->addFlags(new Required()),
            (new JsonField('positions', 'positions'))->addFlags(new Required()),
            (new JsonField('totals', 'totals'))->addFlags(new Required()),
            (new JsonField('content', 'content'))->addFlags(new Required()),
            (new JsonField('line_items', 'lineItems'))->addFlags(new Required()),
            (new FloatField('net_total', 'netTotal'))->addFlags(new Required()),
            (new FloatField('gross_total', 'grossTotal'))->addFlags(new Required()),
            (new StringField('deep_link_code', 'deepLinkCode', 32))->addFlags(new Required()),
            new StringField('session_key', 'sessionKey', 64),
            new StringField('pdf_path', 'pdfPath', 255),
            new IdField('order_id', 'orderId'),
            new JsonField('history', 'history'),
            new DateTimeField('sent_at', 'sentAt'),
            new DateTimeField('opened_at', 'openedAt'),
            new DateTimeField('ordered_at', 'orderedAt'),
        ]);
    }
}
