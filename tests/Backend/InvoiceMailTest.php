<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Core\Ordo\Shipping\ShippingRules;
use Lohndruckerei\Ordo\Event\OrderFullyShippedEvent;
use Lohndruckerei\Ordo\Migration\Migration1795004720MailGreeting;
use Lohndruckerei\Ordo\Migration\Migration1795004760InvoiceMail;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Event\A11yRenderedDocumentAware;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Testtag 20.12. F-7: Die Vorlage „Neues Dokument“ braucht `a11yDocuments`; das Ereignis liefert die erstellte Rechnung dafür.
 * Befund 22.12. (1.50.1): eigene Ordo-Rechnungsmail mit Rechnungs- und Bestellnummer, Ereignis feuert nur einmal je Bestellung.
 */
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

    public function testFiresOnlyOnce(): void
    {
        static::assertTrue(ShippingRules::fireFullyShipped(['shipped'], false), 'erste Meldung: Rechnung und Mail');
        static::assertSame(false, ShippingRules::fireFullyShipped(['shipped'], true), 'zweiter Paketschein: nichts mehr');
        static::assertSame(false, ShippingRules::fireFullyShipped(['delivered'], true), 'Zustellung danach: nichts mehr');
        static::assertSame(false, ShippingRules::fireFullyShipped(['shipped', 'in_production'], false), 'noch nicht komplett');
    }

    public function testTemplateTexts(): void
    {
        $texts = Migration1795004760InvoiceMail::texts();
        static::assertSame('Ihre Rechnung{% if shipping.invoiceNumber %} {{ shipping.invoiceNumber }}{% endif %} zur Bestellung {{ order.orderNumber }}', $texts['de']['subject']);
        static::assertTrue(str_starts_with($texts['en']['subject'], 'Your invoice'));
        foreach (['de' => Migration1795004720MailGreeting::GREETING_DE, 'en' => Migration1795004720MailGreeting::GREETING_EN] as $lang => $greeting) {
            static::assertTrue(str_contains($texts[$lang]['html'], $greeting), "Anrede F17 ($lang, HTML)");
            static::assertTrue(str_starts_with($texts[$lang]['plain'], $greeting), "Anrede F17 ($lang, Text)");
            static::assertTrue(str_contains($texts[$lang]['plain'], '{{ order.orderNumber }}'), "Bestellnummer ($lang)");
        }
        static::assertSame('1036', Migration1795004760InvoiceMail::sample()['shipping']['invoiceNumber']);
    }

    public function testRendersWithTwig(): void
    {
        $twig = new \Twig\Environment(new \Twig\Loader\ArrayLoader());
        $data = Migration1795004760InvoiceMail::sample();
        $subject = $twig->createTemplate(Migration1795004760InvoiceMail::texts()['de']['subject'])->render($data);
        static::assertSame('Ihre Rechnung 1036 zur Bestellung 2610078', $subject);
        $data['shipping']['invoiceNumber'] = null;
        static::assertSame('Ihre Rechnung zur Bestellung 2610078', $twig->createTemplate(Migration1795004760InvoiceMail::texts()['de']['subject'])->render($data));
        $plain = $twig->createTemplate(Migration1795004760InvoiceMail::texts()['de']['plain'])->render(Migration1795004760InvoiceMail::sample());
        static::assertTrue(str_starts_with($plain, 'Guten Tag Max Mustermann,'), $plain);
    }

    public function testFlowSequenceIdMatchesShippedFlow(): void
    {
        static::assertSame(Uuid::fromStringToHex(Uuid::fromStringToHex('ld_ordo.flow.invoice_after_last_shipment') . '.mail'), Migration1795004760InvoiceMail::flowSequenceId());
    }
}
