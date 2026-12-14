<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Core\Ordo\Service6\ReturnRules;
use PHPUnit\Framework\TestCase;

/** Retouren (E14, Vertrag 1.26, admin-api.md 5.17.5): Übergänge, Mengen, Entscheidung, Regulierung. */
class ReturnRulesTest extends TestCase
{
    private const AVAILABLE = [
        'aa' => ['label' => 'Flyer', 'positionNumber' => '10023 - 1', 'quantity' => 500, 'returned' => 100, 'custom' => true],
        'bb' => ['label' => 'Stift', 'positionNumber' => '10023 - 2', 'quantity' => 0, 'returned' => 0, 'custom' => false],
    ];

    public function testTransitions(): void
    {
        self::assertTrue(ReturnRules::canMove('requested', 'approved'));
        self::assertTrue(ReturnRules::canMove('approved', 'received'));
        self::assertTrue(ReturnRules::canMove('label_sent', 'received'));
        self::assertSame(false, ReturnRules::canMove('requested', 'received'));
        self::assertSame(false, ReturnRules::canMove('resolved', 'cancelled'));
        self::assertSame(false, ReturnRules::canMove('received', 'cancelled'));
        try {
            ReturnRules::assertMove('decided', 'approved');
            self::fail('keine Ausnahme');
        } catch (\DomainException $e) {
            self::assertTrue(str_contains($e->getMessage(), 'decided'));
        }
    }

    public function testPositions(): void
    {
        $result = ReturnRules::positions([['orderLineItemId' => 'AA', 'quantity' => '400']], self::AVAILABLE);
        self::assertSame([['orderLineItemId' => 'aa', 'positionNumber' => '10023 - 1', 'label' => 'Flyer', 'quantity' => 400, 'custom' => true]], $result);
        foreach ([
            'leer' => [],
            'fremd' => [['orderLineItemId' => 'cc', 'quantity' => 1]],
            'zu viel' => [['orderLineItemId' => 'aa', 'quantity' => 401]],
            'nicht versendet' => [['orderLineItemId' => 'bb', 'quantity' => 1]],
            'doppelt' => [['orderLineItemId' => 'aa', 'quantity' => 1], ['orderLineItemId' => 'aa', 'quantity' => 1]],
            'Menge 0' => [['orderLineItemId' => 'aa', 'quantity' => 0]],
        ] as $name => $input) {
            try {
                ReturnRules::positions($input, self::AVAILABLE);
                self::fail('keine Ausnahme: ' . $name);
            } catch (\InvalidArgumentException $e) {
                self::assertTrue($e->getMessage() !== '', $name);
            }
        }
    }

    public function testDecision(): void
    {
        self::assertSame(['resolution' => 'refund_full', 'amountNet' => null, 'percent' => null, 'note' => 'ok'], ReturnRules::decision('refund_full', 5, 10, ' ok '));
        self::assertSame(['resolution' => 'refund_partial', 'amountNet' => 12.5, 'percent' => null, 'note' => 'x'], ReturnRules::decision('refund_partial', '12.5', null, 'x'));
        foreach ([['refund_partial', null, null, 'x'], ['refund_partial', 5, 10, 'x'], ['refund_partial', null, 100, 'x'], ['gift', null, null, 'x'], ['none', null, null, '']] as $case) {
            try {
                ReturnRules::decision(...$case);
                self::fail('keine Ausnahme: ' . json_encode($case));
            } catch (\InvalidArgumentException $e) {
                self::assertTrue($e->getMessage() !== '');
            }
        }
        self::assertTrue(ReturnRules::needsSettlement('refund_partial'));
        self::assertSame(false, ReturnRules::needsSettlement('replacement'));
    }

    public function testSettleArgs(): void
    {
        $positions = [['orderLineItemId' => 'aa', 'quantity' => 2, 'label' => 'Flyer']];
        self::assertSame(['positions' => [['orderLineItemId' => 'aa', 'quantity' => 2]], 'type' => 'credit_full', 'amount' => null, 'percent' => null],
            ReturnRules::settleArgs('refund_full', $positions, []));
        self::assertSame(['positions' => [['orderLineItemId' => 'aa', 'quantity' => 2]], 'type' => 'price_reduction', 'amount' => 23.8, 'percent' => null],
            ReturnRules::settleArgs('refund_partial', $positions, ['net' => 20, 'gross' => 23.8, 'percent' => null]));
        self::assertSame(['positions' => [['orderLineItemId' => 'aa', 'quantity' => 2]], 'type' => 'price_reduction', 'amount' => null, 'percent' => 30.0],
            ReturnRules::settleArgs('refund_partial', $positions, ['net' => null, 'gross' => null, 'percent' => 30]));
    }

    public function testCustomHint(): void
    {
        self::assertSame(null, ReturnRules::customHint([['custom' => true]], 'goodwill'));
        self::assertSame(null, ReturnRules::customHint([['custom' => false]], 'withdrawal'));
        self::assertTrue(str_contains((string) ReturnRules::customHint([['custom' => true]], 'withdrawal'), 'Widerruf'));
    }
}
