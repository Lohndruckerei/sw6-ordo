<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Service\SupplierReferenceRules as R;
use Lohndruckerei\Ordo\Service\SupplierReplyRules;
use PHPUnit\Framework\TestCase;

/**
 * F28 a (Vertrag 1.9, 5.6): Auftragsnummer des Lieferanten je Position. Datenbank, Protokoll und Übernahme aus Meldungen prüft
 * der MySQL-Test (Wegwerf-Container).
 */
class SupplierReferenceTest extends TestCase
{
    public function testClean(): void
    {
        static::assertSame('com-409914', R::clean('  com-409914 '));
        static::assertSame(null, R::clean(''));
        static::assertSame(null, R::clean('   '));
        static::assertSame(null, R::clean(null));
        static::assertSame(str_repeat('ä', 128), R::clean(str_repeat('ä', 128)), '128 Zeichen (nicht Bytes)');
        foreach ([str_repeat('x', 129), ['a']] as $bad) {
            try {
                R::clean($bad);
                static::fail('erwartet: InvalidArgumentException');
            } catch (\InvalidArgumentException) {
                static::assertTrue(true);
            }
        }
    }

    public function testAutoApplies(): void
    {
        static::assertTrue(R::autoApplies(null, null, 'A1', R::FROM_ITEM));
        static::assertTrue(R::autoApplies('A1', R::SOURCE_LIEFERLOTSE, 'A2', R::FROM_ITEM), 'neuere items-Nummer ersetzt automatische');
        static::assertTrue(!R::autoApplies('H1', R::SOURCE_MANUAL, 'A2', R::FROM_ITEM), 'von Hand nie überschreiben');
        static::assertTrue(!R::autoApplies('A1', R::SOURCE_LIEFERLOTSE, 'A1', R::FROM_ITEM), 'gleich: nichts');
        static::assertTrue(R::autoApplies(null, null, 'M1', R::FROM_MESSAGE));
        static::assertTrue(!R::autoApplies('A1', R::SOURCE_LIEFERLOTSE, 'M1', R::FROM_MESSAGE), 'Meldungsnummer nur ohne Nummer');
        static::assertTrue(!R::autoApplies('H1', R::SOURCE_MANUAL, 'M1', R::FROM_MESSAGE));
    }

    public function testFromReply(): void
    {
        static::assertSame([
            'aa' => ['value' => 'P-1', 'from' => R::FROM_ITEM],
            'bb' => ['value' => 'COM-1', 'from' => R::FROM_MESSAGE],
        ], R::fromReply(['AA', 'bb'], ['aa' => 'P-1'], ' COM-1 '));
        static::assertSame(['aa' => ['value' => 'P-1', 'from' => R::FROM_ITEM]], R::fromReply(['aa', 'bb'], ['aa' => 'P-1'], null));
        static::assertSame([], R::fromReply(['aa'], [], ''));
    }

    public function testMessage(): void
    {
        static::assertSame('Auftragsnummer des Lieferanten com-409914 (vorher: –)', R::message(null, 'com-409914'));
        static::assertSame('Auftragsnummer des Lieferanten B (vorher: A)', R::message('A', 'B'));
        static::assertSame('Auftragsnummer des Lieferanten entfernt (vorher: A)', R::message('A', null));
    }

    public function testParseAndMatch(): void
    {
        $reply = SupplierReplyRules::normalize(['messageId' => 'm1', 'type' => SupplierReplyRules::TYPE_CONFIRMATION,
            'supplierId' => str_repeat('a', 32), 'orderId' => str_repeat('b', 32), 'reference' => 'COM-409914',
            'items' => [['position' => 2, 'supplierReference' => ' P-2 '], ['position' => 1, 'supplierReference' => ''], ['productNumber' => 'X', 'supplierReference' => str_repeat('z', 200)]]]);
        static::assertTrue(\is_array($reply));
        static::assertSame(['P-2', null], [$reply['items'][0]['supplierReference'], $reply['items'][1]['supplierReference']]);
        static::assertSame(128, mb_strlen((string) $reply['items'][2]['supplierReference']), 'gekürzt auf 128');
        $payloadItems = [['orderLineItemId' => 'L1', 'quantity' => 10], ['orderLineItemId' => 'L2', 'quantity' => 5]];
        $m = SupplierReplyRules::matchItems($reply['items'], $payloadItems, ['l1', 'l2']);
        static::assertSame(['l2' => 'P-2'], $m['references']);
        static::assertSame([], SupplierReplyRules::matchItems([], $payloadItems, ['l1', 'l2'])['references'], 'ohne items keine Nummern je Position');
        static::assertTrue(!\array_key_exists('references', SupplierReplyRules::affected($reply['items'], $payloadItems, [])));

        // LieferLotse 0.21.0: orderLineItemId (aus positionReference aufgelöst) zählt vor `position` des Lieferanten
        $l1 = str_repeat('1', 32); $l2 = str_repeat('2', 32);
        $payload = [['orderLineItemId' => $l1, 'quantity' => 10], ['orderLineItemId' => $l2, 'quantity' => 5]];
        $r = SupplierReplyRules::normalize(['messageId' => 'm2', 'type' => SupplierReplyRules::TYPE_SHIPMENT, 'supplierId' => str_repeat('a', 32), 'orderId' => str_repeat('b', 32),
            'items' => [['position' => 1, 'positionReference' => '10006 - 2', 'orderLineItemId' => strtoupper($l2), 'supplierReference' => 'com-409914-2', 'quantity' => 5],
                ['position' => 2, 'positionReference' => '10006-9', 'orderLineItemId' => null, 'supplierReference' => 'X']]]);
        static::assertSame(['10006 - 2', $l2], [$r['items'][0]['positionReference'], $r['items'][0]['orderLineItemId']]);
        static::assertSame(null, $r['items'][1]['orderLineItemId']);
        $m = SupplierReplyRules::matchItems($r['items'], $payload, [$l1, $l2]);
        static::assertSame([$l2, $l2], [$m['lineItemIds'][0], array_key_first($m['references'])], 'erstes item über orderLineItemId → Pos. 2, nicht position 1');
        static::assertSame('com-409914-2', $m['references'][$l2]);
        static::assertSame(5, $m['quantities'][$l2]);
        $m2 = SupplierReplyRules::matchItems([['position' => 1, 'orderLineItemId' => str_repeat('9', 32), 'productNumber' => null, 'quantity' => null, 'trackingCodes' => [], 'supplierReference' => 'Y']], $payload, [$l1, $l2]);
        static::assertSame([$l1], $m2['lineItemIds'], 'unbekannte orderLineItemId: Rückfall auf position');
    }

    public function testSnippetsAndAcl(): void
    {
        $root = \dirname(__DIR__, 2);
        foreach (['de-DE', 'en-GB'] as $locale) {
            $admin = json_decode((string) file_get_contents($root . "/src/Resources/app/administration/src/snippet/$locale.json"), true);
            static::assertTrue(\is_string($admin['ld-ordo']['events'][R::TYPE] ?? null), $locale . ' Protokolltyp');
        }
        $controller = (string) file_get_contents($root . '/src/Controller/Api/NumbersController.php');
        static::assertTrue(str_contains($controller, "'/api/_action/ld-ordo/position/{positionId}/supplier-reference'") && str_contains($controller, 'OrdoAcl::EDITOR'));
    }
}
