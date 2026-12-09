<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Migration\Migration1795002500Offer;
use Lohndruckerei\Ordo\Service\OfferRules;
use PHPUnit\Framework\TestCase;

/**
 * Angebote (Vertrag admin-api.md 1.15, 5.9, KONZEPT E23): Inhalt aus gerechneten Warenkorbzeilen, Summen, Texte,
 * PDF-Ansicht, Status, Begrenzung, Wiederherstellen. Warenkorb, PDF und Mail im Shop prüft tests/Backend/Shop/offer.php.
 */
class OfferTest extends TestCase
{
    /** Mensura-Zeile wie im Warenkorb (Payload wie order_line_item im Testshop, gekürzt) */
    private static function mensuraLine(): array
    {
        return [
            'id' => 'l1',
            'label' => 'Folie mit Druck',
            'productId' => '0196a0b1c2d3e4f5a6b7c8d9e0f1a2b3',
            'productNumber' => 'SW10001',
            'quantity' => 50,
            'net' => 353.0,
            'taxes' => [['rate' => 19.0, 'amount' => 67.07]],
            'mensura' => [
                'material' => ['id' => '32125e698427868b20067baf57557671', 'key' => 'emblem', 'name' => '3-4 J glanz, permanenter transparenter Kleber'],
                'format' => ['width' => 500, 'height' => 500, 'rotated' => false, 'unit' => 'mm'],
                'area' => ['piece' => 0.25, 'total' => 12.5, 'billed' => 12.5],
                'motifs' => 2,
                'perMotif' => 25,
                'options' => [
                    ['group' => 'druck', 'value' => '1-motiv', 'groupName' => 'Druck', 'valueName' => 'Druck 1 Motiv'],
                    ['group' => 'laminat', 'value' => 'kein-laminat', 'groupName' => 'Laminat', 'valueName' => 'Kein Laminat'],
                    ['group' => 'text', 'value' => 'frei', 'groupName' => 'Beschriftung', 'valueName' => 'Freitext', 'input' => 'Muster GmbH'],
                ],
                'delivery' => 'at-5',
                'reference' => 'Messe 2027',
                'configuration' => ['productId' => '0196a0b1c2d3e4f5a6b7c8d9e0f1a2b3', 'materialId' => 'm', 'panelization' => ['comment' => 'bitte in 2 Bahnen']],
            ],
            'deliveryDate' => '2026-12-17',
        ];
    }

    private static function plainLine(): array
    {
        return [
            'id' => 'l2', 'label' => 'Rakel', 'productId' => '0196a0b1c2d3e4f5a6b7c8d9e0f1a2b4', 'productNumber' => 'SW10002',
            'quantity' => 2, 'net' => 9.98, 'taxes' => [['rate' => 19.0, 'amount' => 1.9], ['rate' => 7.0, 'amount' => 0.0]], 'mensura' => null,
        ];
    }

    private static function meta(string $language = 'de-DE'): array
    {
        return ['number' => 'AN-10000', 'date' => '2026-12-09', 'validUntil' => '2026-12-23', 'language' => $language, 'currency' => 'EUR', 'customer' => null];
    }

    public function testBuildFromCartLines(): void
    {
        $offer = OfferRules::build([self::mensuraLine(), self::plainLine()], self::meta());

        static::assertSame(1, $offer['apiVersion']);
        static::assertSame('AN-10000', $offer['number']);
        static::assertSame(2, \count($offer['positions']));
        $p = $offer['positions'][0];
        static::assertSame(1, $p['position']);
        static::assertSame('Folie mit Druck', $p['product']['name']);
        static::assertSame('SW10001', $p['product']['productNumber']);
        static::assertSame(50, $p['quantity']);
        static::assertSame(353.0, $p['total']);
        static::assertSame('3-4 J glanz, permanenter transparenter Kleber', $p['material']['name']);
        static::assertSame(['width' => 500, 'height' => 500, 'rotated' => false], $p['format']);
        static::assertSame('emblem', $p['material']['key']);
        static::assertSame(['piece' => 0.25, 'total' => 12.5, 'billed' => 12.5], $p['area']);
        static::assertSame(2, $p['motifs']);
        static::assertSame(25, $p['perMotif']);
        static::assertSame('Muster GmbH', $p['options'][2]['input']);
        static::assertSame(['value' => 'at-5', 'name' => null, 'date' => '2026-12-17'], $p['delivery']);
        static::assertSame(['reference', 'panelization'], array_column($p['notes'], 'type'));
        static::assertSame('bitte in 2 Bahnen', $p['notes'][1]['text']);

        $plain = $offer['positions'][1];
        static::assertSame(null, $plain['material'], 'Artikel ohne Mensura: nur Produkt, Menge, Preis');
        static::assertSame([], $plain['options']);
        static::assertSame(null, $plain['configuration']);
        static::assertSame(9.98, $plain['total']);

        static::assertSame(362.98, $offer['totals']['net']);
        static::assertSame([['rate' => 7.0, 'amount' => 0.0], ['rate' => 19.0, 'amount' => 68.97]], $offer['totals']['taxes']);
        static::assertSame(431.95, $offer['totals']['gross']);
        static::assertSame(['offer.plus_tax', 'offer.plus_costs', 'offer.non_binding'], array_column($offer['notices'], 'code'));
        static::assertSame('Freibleibend, gültig bis 23.12.2026.', $offer['notices'][2]['message']);
    }

    public function testDeliveryNameFromOptions(): void
    {
        $line = self::mensuraLine();
        $line['mensura']['options'][] = ['group' => 'lieferzeit', 'value' => 'at-5', 'groupName' => 'Lieferzeit', 'valueName' => 'Standard (5 Arbeitstage)'];
        $offer = OfferRules::build([$line], self::meta());
        static::assertSame(['value' => 'at-5', 'name' => 'Standard (5 Arbeitstage)', 'date' => '2026-12-17'], $offer['positions'][0]['delivery'], 'Name aus options[] der Liefergruppe');
        $rows = array_column(OfferRules::view($offer)['positions'][0]['rows'], 1, 0);
        static::assertSame('Standard (5 Arbeitstage), voraussichtlich 17.12.2026', $rows['Lieferzeit']);
        static::assertSame(false, isset($rows['Lieferzeit ']) || \in_array('Standard (5 Arbeitstage)', array_values($rows), true), 'nicht doppelt als Option');
        static::assertSame(null, OfferRules::build([self::mensuraLine()], self::meta())['positions'][0]['delivery']['name'], 'ohne Eintrag null');
    }

    public function testNeverPurchasePrices(): void
    {
        $line = self::mensuraLine();
        $line['mensura']['purchasePrices'] = ['total' => 99.0];
        $line['mensura']['purchase'] = 1;
        $json = (string) json_encode(OfferRules::build([$line], self::meta()));
        // OfferService filtert ldMensura schon auf erlaubte Felder; build übernimmt ohnehin nur Anzeigefelder
        static::assertSame(false, str_contains($json, 'purchase'), 'kein EK im Angebot');
    }

    public function testEnglishTexts(): void
    {
        $offer = OfferRules::build([self::mensuraLine()], self::meta('en-GB'));
        static::assertSame('Subject to change, valid until 23/12/2026.', $offer['notices'][2]['message']);
        static::assertSame('Reference', $offer['positions'][0]['notes'][0]['label']);
        static::assertSame('Quotation-AN-10000.pdf', OfferRules::filename('AN-10000', 'en-GB'));
        static::assertSame('Angebot-AN_10_000.pdf', OfferRules::filename('AN/10 000', 'de-DE'));
    }

    public function testView(): void
    {
        $offer = OfferRules::build([self::mensuraLine(), self::plainLine()], self::meta());
        $view = OfferRules::view($offer);
        static::assertSame('Angebot', $view['title']);
        static::assertSame([['Angebotsnummer', 'AN-10000'], ['Datum', '09.12.2026'], ['Gültig bis', '23.12.2026']], $view['meta']);
        $rows = array_column($view['positions'][0]['rows'], 1, 0);
        static::assertSame('500 × 500 mm', $rows['Format']);
        static::assertSame('2 Motive × 25 Stk = 50 Stk', $rows['Menge']);
        static::assertSame('12,50 m²', $rows['Gesamtfläche']);
        static::assertSame('Freitext: Muster GmbH', $rows['Beschriftung']);
        static::assertSame('voraussichtlich 17.12.2026', $rows['Lieferzeit']);
        static::assertSame('Messe 2027', $rows['Referenz']);
        static::assertSame('353,00 €', $view['positions'][0]['total']);
        static::assertSame(['Menge' => '2 Stk'], array_column($view['positions'][1]['rows'], 1, 0), 'Artikel ohne Mensura');
        static::assertSame([['Summe netto', '362,98 €'], ['zzgl. 7 % MwSt.', '0,00 €'], ['zzgl. 19 % MwSt.', '68,97 €'], ['Summe brutto', '431,95 €']], $view['totals']);

        $customer = ['customerNumber' => '10042', 'company' => null, 'name' => 'Erika Muster', 'address' => []];
        $withCustomer = OfferRules::view(['customer' => $customer] + $offer);
        static::assertSame(['Kundennummer', '10042'], $withCustomer['meta'][3]);
        $en = OfferRules::view(OfferRules::build([self::plainLine()], self::meta('en-GB')));
        static::assertSame('€9.98', $en['positions'][0]['total']);
        static::assertSame('plus 19 % VAT', $en['totals'][2][0]);
        static::assertSame('7,5', OfferRules::number(7.5, 'de', 1));
    }

    public function testValidityAndStatus(): void
    {
        $date = new \DateTimeImmutable('2026-12-09 15:30', new \DateTimeZone('Europe/Berlin'));
        static::assertSame('2026-12-23', OfferRules::validUntil($date, 14));
        static::assertSame('2026-12-23', OfferRules::validUntil($date, null), 'Standard 14 Tage');
        static::assertSame('2026-12-23', OfferRules::validUntil($date, 0));
        static::assertSame('2026-12-16', OfferRules::validUntil($date, 7));

        static::assertSame('sent', OfferRules::effectiveStatus('sent', '2026-12-23', '2026-12-23'), 'am letzten Tag noch gültig');
        static::assertSame('expired', OfferRules::effectiveStatus('sent', '2026-12-23', '2026-12-24'));
        static::assertSame('expired', OfferRules::effectiveStatus('opened', '2026-12-23', '2027-01-02'));
        static::assertSame('ordered', OfferRules::effectiveStatus('ordered', '2026-12-23', '2027-01-02'), 'bestellt bleibt bestellt');
        static::assertTrue(OfferRules::expired('2026-12-23', '2026-12-24'));
    }

    public function testPriceChangedAndNet(): void
    {
        static::assertSame(false, OfferRules::priceChanged(353.0, 353.004));
        static::assertTrue(OfferRules::priceChanged(353.0, 335.35), 'Wiederverkäuferpreis nach Anmeldung');
        static::assertSame(353.0, OfferRules::net(420.07, [['rate' => 19.0, 'amount' => 67.07]], true), 'Brutto-Kontext');
        static::assertSame(353.0, OfferRules::net(353.0, [['rate' => 19.0, 'amount' => 67.07]], false));
    }

    public function testEmailAndLimit(): void
    {
        static::assertSame('erika@example.org', OfferRules::normalizeEmail('  Erika@Example.org '));
        static::assertSame(null, OfferRules::normalizeEmail('  '));
        static::assertSame(null, OfferRules::normalizeEmail(['x']));
        static::assertTrue(OfferRules::validEmail('erika@example.org'));
        static::assertSame(false, OfferRules::validEmail('erika@'));
        static::assertSame(false, OfferRules::validEmail(null));

        static::assertSame(false, OfferRules::rateLimited(9, 9));
        static::assertTrue(OfferRules::rateLimited(10, 0), 'Sitzung');
        static::assertTrue(OfferRules::rateLimited(0, 10), 'Mail-Adresse');
        static::assertSame(64, \strlen(OfferRules::sessionKey('token')));
        static::assertSame(false, str_contains(OfferRules::sessionKey('geheimes-token'), 'geheim'));
    }

    public function testDeepLinkCodeAndRestoreData(): void
    {
        $code = OfferRules::deepLinkCode();
        static::assertTrue(OfferRules::validCode($code));
        static::assertSame(false, $code === OfferRules::deepLinkCode());
        static::assertSame(false, OfferRules::validCode('0196A0B1'));
        static::assertSame(false, OfferRules::validCode(str_repeat('g', 32)));

        $restore = OfferRules::restoreData(self::mensuraLine());
        static::assertSame('0196a0b1c2d3e4f5a6b7c8d9e0f1a2b3', $restore['productId']);
        static::assertSame(50, $restore['quantity']);
        static::assertSame('bitte in 2 Bahnen', $restore['configuration']['panelization']['comment']);
        static::assertSame(['productId', 'quantity', 'configuration'], array_keys($restore), 'nur Produkt, Menge, Konfiguration – Preise rechnet der Warenkorb');
        static::assertSame(null, OfferRules::restoreData(self::plainLine())['configuration']);
        static::assertSame(null, OfferRules::restoreData(['label' => 'Rabatt', 'productId' => null]));
    }

    public function testCustomerView(): void
    {
        $offer = OfferRules::build([self::plainLine()], self::meta());
        $view = OfferRules::customerView($offer, 'sent', '2026-12-24', 'https://shop/ld-ordo/offer/x');
        static::assertSame('expired', $view['status']);
        static::assertTrue($view['expired']);
        static::assertSame('https://shop/ld-ordo/offer/x', $view['deepLink']);
        static::assertSame(false, \array_key_exists('email', $view));
    }

    public function testMailTemplate(): void
    {
        $texts = Migration1795002500Offer::texts();
        foreach (['de', 'en'] as $lang) {
            foreach (['subject', 'html', 'plain'] as $part) {
                static::assertTrue(str_contains($texts[$lang][$part], 'offer.number'), $lang . ' ' . $part . ' nennt die Nummer');
            }
            static::assertTrue(str_contains($texts[$lang]['html'], 'offer.deepLink'), 'Link zum Warenkorb');
            static::assertTrue(str_contains($texts[$lang]['plain'], 'offer.deepLink'));
        }
        $sample = Migration1795002500Offer::sample();
        static::assertSame('AN-10000', $sample['offer']['number']);
    }
}
