<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Core\Ordo\Service6\TextTemplateRules;
use PHPUnit\Framework\TestCase;

/** Stationen Stufe 6 (Vertrag 1.26, admin-api.md 5.17.3): pflegbare Textbausteine. */
class TextTemplateRulesTest extends TestCase
{
    public function testSalutation(): void
    {
        self::assertSame('Sehr geehrte Frau Müller', TextTemplateRules::salutation('mrs', 'Müller'));
        self::assertSame('Sehr geehrter Herr Müller', TextTemplateRules::salutation('mr', 'Müller'));
        self::assertSame('Guten Tag', TextTemplateRules::salutation('not_specified', 'Müller'));
        self::assertSame('Guten Tag', TextTemplateRules::salutation('mrs', ''));
        self::assertSame('Dear Ms Smith', TextTemplateRules::salutation('mrs', 'Smith', 'en'));
        self::assertSame('Hello', TextTemplateRules::salutation(null, null, 'en'));
    }

    public function testRender(): void
    {
        $text = TextTemplateRules::render('{salutation},{position} {orderNumber} {unknown} {offerNumber}', [
            'salutation' => 'Guten Tag', 'position' => ' – Pos. 2', 'orderNumber' => '10023',
        ]);
        self::assertSame('Guten Tag, – Pos. 2 10023 {unknown} ', $text);
    }

    public function testPickFallsBackToGerman(): void
    {
        $texts = ['de-DE' => ['label' => 'A', 'subject' => '', 'body' => 'Text'], 'en-GB' => ['label' => 'B', 'body' => '']];
        self::assertSame(['label' => 'A', 'subject' => null, 'body' => 'Text'], TextTemplateRules::pick($texts, 'en'));
        self::assertTrue(TextTemplateRules::matches([], 'offer'));
        self::assertTrue(TextTemplateRules::matches(['offer'], 'offer'));
        self::assertSame(false, TextTemplateRules::matches(['order'], 'offer'));
    }

    public function testValidate(): void
    {
        $ok = TextTemplateRules::validate(['technicalName' => 'Nachfassen_2', 'contexts' => ['offer'], 'texts' => [
            'de-DE' => ['label' => 'Nachfassen', 'body' => "Zeile\r\nZwei"], 'en-GB' => ['label' => '', 'body' => ''],
        ]]);
        self::assertSame('nachfassen_2', $ok['technicalName']);
        self::assertSame(['de-DE'], array_keys($ok['texts']));
        self::assertSame("Zeile\nZwei", $ok['texts']['de-DE']['body']);

        foreach ([
            ['technicalName' => 'x y', 'texts' => ['de-DE' => ['label' => 'a', 'body' => 'b']]],
            ['technicalName' => 'abc', 'texts' => ['en-GB' => ['label' => 'a', 'body' => 'b']]],
            ['technicalName' => 'abc', 'texts' => ['de-DE' => ['label' => 'a', 'body' => '<b>fett</b>']]],
            ['technicalName' => 'abc', 'contexts' => ['foo'], 'texts' => ['de-DE' => ['label' => 'a', 'body' => 'b']]],
            ['technicalName' => 'abc', 'texts' => ['de-DE' => ['label' => 'a', 'body' => str_repeat('x', 1501)]]],
        ] as $input) {
            $failed = false;
            try {
                TextTemplateRules::validate($input);
            } catch (\InvalidArgumentException) {
                $failed = true;
            }
            self::assertTrue($failed, json_encode($input) ?: '');
        }
    }

    public function testDefaultsAreValid(): void
    {
        $names = [];
        foreach (TextTemplateRules::defaults() as $template) {
            $valid = TextTemplateRules::validate($template);
            $names[] = $valid['technicalName'];
            self::assertSame(['de-DE', 'en-GB'], array_keys($valid['texts']));
        }
        self::assertSame(['general', 'artwork', 'delivery', 'data_service', 'offer_follow_up', 'inquiry_answer', 'return_info'], $names);
    }
}
