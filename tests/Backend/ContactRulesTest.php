<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Core\Ordo\Insight\ContactRules;
use PHPUnit\Framework\TestCase;

/** Stationen Stufe 5 (Vertrag 1.25, admin-api.md 5.16.3): Nummer für tel:, Betreff, Textbausteine, mailto:. */
class ContactRulesTest extends TestCase
{
    public function testDialNumber(): void
    {
        self::assertSame('+4971112345', ContactRules::dialNumber('+49 (711) 123-45'));
        self::assertSame('+4971112345', ContactRules::dialNumber('0049 711 12345'));
        self::assertSame('071112345', ContactRules::dialNumber('0711 / 123 45'));
        self::assertSame(null, ContactRules::dialNumber('123'));
        self::assertSame(null, ContactRules::dialNumber(''));
        self::assertSame(null, ContactRules::dialNumber(null));
    }

    public function testSubjectAndLang(): void
    {
        self::assertSame('Bestellung 10023', ContactRules::subject('10023', null));
        self::assertSame('Bestellung 10023 – Pos. 2', ContactRules::subject('10023', 2));
        self::assertSame('Order 10023 – item 2', ContactRules::subject('10023', 2, 'en'));
        self::assertSame('de', ContactRules::lang('de-DE'));
        self::assertSame('de', ContactRules::lang(null));
        self::assertSame('en', ContactRules::lang('en-GB'));
    }

    public function testTemplatesAndName(): void
    {
        $templates = ContactRules::templates('de', 'Muster GmbH', '10023', 1);
        self::assertSame(['general', 'artwork', 'delivery'], array_column($templates, 'key'));
        self::assertTrue(str_contains($templates[0]['body'], 'Guten Tag Muster GmbH'));
        self::assertTrue(str_contains($templates[0]['body'], '10023 – Pos. 1'));
        self::assertSame('Muster GmbH', ContactRules::name('Muster GmbH', 'Max', 'Muster'));
        self::assertSame('Max Muster', ContactRules::name(' ', 'Max', 'Muster'));
        self::assertSame('', ContactRules::name(null, null, null));
    }

    public function testMailto(): void
    {
        self::assertSame('mailto:a@b.de?subject=Bestellung%2010023', ContactRules::mailto('a@b.de', 'Bestellung 10023'));
        self::assertSame('mailto:a@b.de?subject=X&body=Zeile%201%0D%0AZeile%202', ContactRules::mailto('a@b.de', 'X', "Zeile 1\nZeile 2"));
        // Zu lang: ohne Text, nur Betreff.
        self::assertSame('mailto:a@b.de?subject=X', ContactRules::mailto('a@b.de', 'X', str_repeat('ä', 1000)));
    }
}
