<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

use Shopware\Core\Framework\Event\A11yRenderedDocumentAware;

/** `ordo.order.fully_shipped` (Vertrag 1.24, admin-api.md 5.15.5): Bestellung komplett versendet (eine Rechnung am Ende); Werte unter `shipping`. */
class OrderFullyShippedEvent extends OrdoPathFlowEvent implements A11yRenderedDocumentAware
{
    public const EVENT_NAME = 'ordo.order.fully_shipped';
    public const VALUES_KEY = 'shipping';

    /**
     * Testtag 20.12. F-7: Shopwares Vorlage „Neues Dokument“ rendert `a11yDocuments`; die Variable gibt es nur für Ereignisse mit
     * A11yRenderedDocumentAware. Ohne sie brach die Rechnungsmail beim Rendern ab (`mail.sent.error`).
     *
     * @return list<string>
     */
    public function getA11yDocumentIds(): array
    {
        $id = $this->getValues()[self::VALUES_KEY]['invoiceDocumentId'] ?? null;

        return \is_string($id) && $id !== '' ? [$id] : [];
    }
}
