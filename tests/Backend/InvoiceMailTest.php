<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Event\OrderFullyShippedEvent;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Event\A11yRenderedDocumentAware;

/** Testtag 20.12. F-7: Die Vorlage „Neues Dokument“ braucht `a11yDocuments`; das Ereignis liefert die erstellte Rechnung dafür. */
class InvoiceMailTest extends TestCase
{
    public function testFullyShippedProvidesInvoiceForA11yDocuments(): void
    {
        $event = new OrderFullyShippedEvent(['orderId' => 'o1', 'invoiceDocumentId' => 'abc123'], Context::createDefaultContext());
        static::assertTrue($event instanceof A11yRenderedDocumentAware);
        static::assertSame(['abc123'], $event->getA11yDocumentIds());

        $none = new OrderFullyShippedEvent(['orderId' => 'o1', 'invoiceDocumentId' => null], Context::createDefaultContext());
        static::assertSame([], $none->getA11yDocumentIds());
    }
}
