<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Service\DispatchNoteRules as R;
use PHPUnit\Framework\TestCase;

/**
 * Gesamttest G-26 (Vertrag 1.42, 5.25): Versandangaben des Kunden in der Akte. Felder wie Partnerportal 9.4 (D3: neutraler
 * Versand, eigener Lieferschein, Kommission).
 */
class DispatchNoteTest extends TestCase
{
    private const ITEM_A = '0190aaaaaaaaaaaaaaaaaaaaaaaaaaa1';
    private const ITEM_B = '0190aaaaaaaaaaaaaaaaaaaaaaaaaaa2';
    private const MEDIA = '0190BBBBBBBBBBBBBBBBBBBBBBBBBBB1';

    public function testD3OrderShowsEverything(): void
    {
        $summary = R::summarize([
            'ld_partnerportal_reference' => ' PO-4711 ',
            'ld_partnerportal_commission' => ['id' => 'x', 'name' => 'Messe Frühjahr', 'reference' => 'MF-26'],
            'ld_shipping_sender' => ['company' => 'Werbetechnik Muster GmbH', 'name' => 'Max Muster', 'street' => 'Musterweg 5', 'zipcode' => '90402', 'city' => 'Nürnberg', 'countryIso' => 'DE', 'source' => 'customer'],
            'ld_customer_delivery_note' => self::MEDIA,
        ], [
            self::ITEM_A => ['ld_partnerportal_commission' => ['id' => 'x', 'name' => 'Messe Frühjahr', 'reference' => 'MF-26']],
            self::ITEM_B => ['ld_partnerportal_commission' => ['id' => 'y', 'name' => 'Filiale Süd', 'reference' => '']],
        ]);
        static::assertSame('PO-4711', $summary['reference']);
        static::assertSame(['name' => 'Messe Frühjahr', 'reference' => 'MF-26'], $summary['commission']);
        static::assertSame([self::ITEM_B => ['name' => 'Filiale Süd', 'reference' => null]], $summary['positionCommissions'], 'nur abweichende Positionen');
        static::assertSame('Werbetechnik Muster GmbH', $summary['sender']['company']);
        static::assertSame(false, isset($summary['sender']['source']));
        static::assertTrue($summary['neutral']);
        static::assertSame(strtolower(self::MEDIA), $summary['deliveryNoteMediaId']);
        static::assertSame(false, R::isEmpty($summary));
    }

    public function testDefaultSenderIsNotNeutral(): void
    {
        $summary = R::summarize(['ld_shipping_sender' => ['company' => 'Lohndruckerei', 'source' => 'default']]);
        static::assertSame(null, $summary['sender']);
        static::assertSame(false, $summary['neutral']);
        static::assertTrue(R::isEmpty($summary), 'normale Bestellung: keine Karte');
    }

    public function testLegacyNeutralFlagAndBadValues(): void
    {
        $summary = R::summarize(['ld_neutral_shipping' => true, 'ld_customer_delivery_note' => '../etc/passwd', 'ld_partnerportal_reference' => '  ']);
        static::assertTrue($summary['neutral']);
        static::assertSame(null, $summary['sender']);
        static::assertSame(null, $summary['deliveryNoteMediaId'], 'nur gültige Media-IDs');
        static::assertSame(null, $summary['reference']);
        static::assertSame(false, R::summarize(['ld_neutral_shipping' => 'false'])['neutral'], 'nur echtes true');
        static::assertTrue(R::isEmpty(R::summarize([])));
    }

    public function testCommissionOnlyReference(): void
    {
        static::assertSame(['name' => 'MF-26', 'reference' => null], R::commission(['reference' => 'MF-26']));
        static::assertSame(null, R::commission(['id' => 'x']));
        static::assertSame(null, R::commission('Messe'));
    }

    public function testFileName(): void
    {
        static::assertSame('Lieferschein Muster.pdf', R::fileName('Lieferschein Muster.pdf', 'abc', 'pdf'));
        static::assertSame('abc.pdf', R::fileName('', 'abc', 'pdf'));
        static::assertSame('a_b_.pdf', R::fileName('a"b;.pdf', null, null), 'keine Anführungszeichen im Header');
        static::assertSame('lieferschein.pdf', R::fileName(null, null, null));
    }
}
