<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Migration\Migration1795003500Return as R;
use Lohndruckerei\Ordo\Migration\Migration1795004770ReturnResolvedMailResult as W;
use PHPUnit\Framework\TestCase;

/** Volltest 3 Teil 2, W-19: Abschlussmail der Retoure nennt das Ergebnis jeder Entscheidung. */
class ReturnResolvedMailTest extends TestCase
{
    public function testWordingReplacesOriginalAndIsIdempotent(): void
    {
        foreach (R::texts()[R::TYPE_RESOLVED] as $lang => $texts) {
            foreach (['html', 'plain'] as $part) {
                $new = W::wording($texts[$part]);
                static::assertSame(true, $new !== $texts[$part], "$lang/$part umgestellt");
                static::assertSame($new, W::wording($new), "$lang/$part zweimal gleich");
            }
        }
    }

    public function testRenderPerResolution(): void
    {
        if (!class_exists(\Twig\Environment::class)) {
            static::markTestSkipped('ohne Twig');
        }
        $env = new \Twig\Environment(new \Twig\Loader\ArrayLoader(), ['strict_variables' => false, 'autoescape' => false]);
        $env->addFilter(new \Twig\TwigFilter('currency', static fn ($v, $iso) => number_format((float) $v, 2, ',', '.') . ' ' . $iso));
        $de = R::texts()[R::TYPE_RESOLVED]['de'];
        $render = static fn (string $tpl, array $return): string => $env->createTemplate(W::wording($tpl))->render([
            'return' => $return + ['number' => 'RT-10004', 'amountGross' => null, 'currencyIsoCode' => 'EUR', 'documentNumber' => null],
            'order' => ['orderNumber' => '2610091', 'orderCustomer' => ['firstName' => 'Wera', 'lastName' => 'V']],
            'salesChannel' => ['translated' => ['name' => 'Shop']],
        ]);

        $none = $render($de['plain'], ['resolution' => 'none']);
        static::assertSame(true, str_contains($none, "ist abgeschlossen.\n\nEine Erstattung oder einen Ersatz gibt es"), $none);
        static::assertSame(true, str_contains($none, "diese E-Mail.\n\nMit freundlichen Grüßen"), $none);
        static::assertSame(true, str_contains($render($de['html'], ['resolution' => 'none']), '<p>Eine Erstattung oder einen Ersatz gibt es'));

        $paid = $render($de['plain'], ['resolution' => 'refund_partial', 'amountGross' => 11.9, 'documentNumber' => 'GS-1']);
        static::assertSame(true, str_contains($paid, "Wir erstatten Ihnen 11,90 EUR (Gutschrift GS-1).\n\nMit freundlichen"), $paid);
        static::assertSame(true, str_contains($render($de['plain'], ['resolution' => 'refund_full']), 'den vereinbarten Betrag'));
        static::assertSame(true, str_contains($render($de['plain'], ['resolution' => 'replacement']), 'Sie erhalten Ersatz'));
        static::assertSame(false, str_contains($render($de['plain'], ['resolution' => 'replacement']), 'Eine Erstattung'));
    }
}
