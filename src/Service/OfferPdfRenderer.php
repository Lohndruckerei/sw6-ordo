<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Dompdf\Dompdf;
use Dompdf\Options;
use Shopware\Core\Checkout\Document\Service\DocumentConfigLoader;
use Shopware\Core\Checkout\Document\Twig\DocumentTemplateRenderer;
use Shopware\Core\Framework\Context;

/**
 * PDF eines Angebots (Vertrag 5.9.3, KONZEPT E23): Kopf, Fuß, Firmendaten und Grundlayout aus dem Shopware-Dokumentenkern –
 * Dokumenteinstellungen der Rechnung (Logo, Firma, Bank, Steuernummer, Gerichtsstand) und Shopwares eigene Twig-Blöcke für
 * Logo und Fuß samt Basis-CSS. Eine eigene Shopware-Dokumentart gibt es nicht: Shopware-Dokumente hängen immer an einer
 * Bestellung, ein Angebot hat keine. Kein Preis je Stück, keine Teilungsskizze, kein AGB-Hinweis.
 */
class OfferPdfRenderer
{
    public const TEMPLATE = '@LdOrdo/documents/ld-ordo-offer.html.twig';
    public const DOCUMENT_TYPE = 'invoice';

    /** @param array<string, mixed> $dompdfOptions */
    public function __construct(
        private readonly DocumentTemplateRenderer $templateRenderer,
        private readonly DocumentConfigLoader $documentConfigLoader,
        private readonly array $dompdfOptions = [],
    ) {
    }

    /** @param array<string, mixed> $offer Inhalt nach OfferRules::build */
    public function render(array $offer, string $salesChannelId, string $languageId, Context $context): string
    {
        // Kopie: der Lader hält die Einstellungen im Speicher; die Seitenzahl „x / y“ braucht Shopwares PdfRenderer (nur mit Bestellung)
        $config = clone $this->documentConfigLoader->load(self::DOCUMENT_TYPE, $salesChannelId, $context);
        $config->assign(['displayPageCount' => false]);
        $locale = OfferRules::language((string) $offer['language']) === 'en' ? 'en-GB' : 'de-DE';

        $html = $this->templateRenderer->render(self::TEMPLATE, [
            'view' => OfferRules::view($offer),
            'config' => $config,
        ], $context, $salesChannelId, $languageId, $locale);

        $dompdf = new Dompdf(new Options($this->dompdfOptions + ['isRemoteEnabled' => true, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans']));
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        return (string) $dompdf->output();
    }
}
