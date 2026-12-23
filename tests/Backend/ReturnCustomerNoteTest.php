<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Core\Ordo\Service6\ReturnRules;
use Lohndruckerei\Ordo\Migration\Migration1795003500Return as R;
use Lohndruckerei\Ordo\Migration\Migration1795004770ReturnResolvedMailResult as W;
use Lohndruckerei\Ordo\Migration\Migration1795004780ReturnCustomerNote as C;
use PHPUnit\Framework\TestCase;

/** W-19, Benutzer 23.12. (Vertrag 1.51): Begründung für den Kunden bei „Nichts erstatten“ in der Abschlussmail. */
class ReturnCustomerNoteTest extends TestCase
{
    public function testCustomerNoteOnlyForNone(): void
    {
        static::assertSame('Sonderanfertigung', ReturnRules::customerNote('none', '  Sonderanfertigung '));
        static::assertSame(null, ReturnRules::customerNote('none', '   '));
        static::assertSame(null, ReturnRules::customerNote('none', null));
        static::assertSame(null, ReturnRules::customerNote('refund_full', 'Text'));
        static::assertSame(null, ReturnRules::customerNote('replacement', 'Text'));
        static::assertSame(ReturnRules::MAX_CUSTOMER_NOTE, mb_strlen((string) ReturnRules::customerNote('none', ' ' . str_repeat('ä', 1000) . ' ')));
        $error = null;
        try {
            ReturnRules::customerNote('none', str_repeat('ä', 1001));
        } catch (\InvalidArgumentException $e) {
            $error = $e->getMessage();
        }
        static::assertSame(true, \is_string($error) && str_contains($error, '1001 von höchstens 1000'), (string) $error);
        static::assertSame(null, ReturnRules::customerNote('refund_full', str_repeat('ä', 1001)));
    }

    public function testWordingIsIdempotent(): void
    {
        foreach (R::texts()[R::TYPE_RESOLVED] as $lang => $texts) {
            foreach (['html', 'plain'] as $part) {
                $before = W::wording($texts[$part]);
                $new = C::wording($before);
                static::assertSame(true, $new !== $before, "$lang/$part umgestellt");
                static::assertSame(true, str_contains($new, 'return.customerNote'), "$lang/$part mit Feld");
                static::assertSame($new, C::wording($new), "$lang/$part zweimal gleich");
            }
        }
    }

    public function testRender(): void
    {
        if (!class_exists(\Twig\Environment::class)) {
            static::markTestSkipped('ohne Twig');
        }
        $env = new \Twig\Environment(new \Twig\Loader\ArrayLoader(), ['strict_variables' => false, 'autoescape' => false]);
        $env->addFilter(new \Twig\TwigFilter('currency', static fn ($v, $iso) => number_format((float) $v, 2, ',', '.') . ' ' . $iso));
        $de = R::texts()[R::TYPE_RESOLVED]['de'];
        $render = static fn (string $tpl, array $return): string => $env->createTemplate(C::wording(W::wording($tpl)))->render([
            'return' => $return + ['number' => 'RT-10004', 'amountGross' => null, 'currencyIsoCode' => 'EUR', 'documentNumber' => null, 'customerNote' => null],
            'order' => ['orderNumber' => '2610091', 'orderCustomer' => ['firstName' => 'Wera', 'lastName' => 'V']],
            'salesChannel' => ['translated' => ['name' => 'Shop']],
        ]);

        $with = $render($de['plain'], ['resolution' => 'none', 'customerNote' => 'Sonderanfertigung nach Ihren Vorgaben']);
        static::assertSame(true, str_contains($with, "gibt es für diese Rücksendung nicht.\n\nBegründung: Sonderanfertigung nach Ihren Vorgaben\n\nBei Fragen"), $with);
        static::assertSame(true, str_contains($with, "diese E-Mail.\n\nMit freundlichen Grüßen"), $with);

        $without = $render($de['plain'], ['resolution' => 'none']);
        static::assertSame(true, str_contains($without, "Rücksendung nicht.\n\nBei Fragen antworten"), $without);
        static::assertSame(false, str_contains($without, 'Begründung'), $without);

        $html = $render($de['html'], ['resolution' => 'none', 'customerNote' => "A <b>\nB"]);
        static::assertSame(true, str_contains($html, '<p>Begründung: A &lt;b&gt;<br />' . "\n" . 'B</p><p>Bei Fragen'), $html);
        static::assertSame(false, str_contains($render($de['plain'], ['resolution' => 'replacement', 'customerNote' => 'X']), 'Begründung'));
    }
}
