<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Core\Ordo\Insight\CostingRules;
use PHPUnit\Framework\TestCase;

/** Stationen Stufe 5 (Vertrag 1.25, admin-api.md 5.16.6): Nachkalkulation Plan gegen Ist, Gruppen, Kostensatz. */
class CostingRulesTest extends TestCase
{
    public function testOrderPlanAgainstActual(): void
    {
        $lines = [
            ['lineItemId' => 'a', 'label' => 'Flyer', 'quantity' => 1000, 'saleNet' => 200.0, 'planCost' => 80.0, 'supplier' => true, 'reworkQuantity' => 250],
            ['lineItemId' => 'b', 'label' => 'Banner', 'quantity' => 1, 'saleNet' => 100.0, 'planCost' => 40.0, 'supplier' => false],
            ['lineItemId' => 'c', 'label' => 'Gratis', 'quantity' => 1, 'saleNet' => 0.0, 'planCost' => null, 'supplier' => false],
        ];
        $result = CostingRules::order($lines, 10.0, ['estimate' => 8.0, 'actual' => 9.5]);

        self::assertSame(310.0, $result['sale']);
        self::assertSame(128.0, $result['planCost']);
        // Ist: 80 + 40 + 9,50 Versand + 20 Nachproduktion (250 von 1000 Stück à 80 €).
        self::assertSame(149.5, $result['actualCost']);
        self::assertSame(21.5, $result['deviation']);
        self::assertSame(1, $result['missingPlan']);
        self::assertSame(['plan', 'plan', 'actual', 'actual'], array_column($result['parts'], 'actualKind'));
        self::assertSame(20.0, $result['lines'][0]['rework']);
        self::assertSame(100.0, $result['lines'][0]['actualMargin']);
        self::assertSame(null, $result['lines'][2]['planMargin']);
        self::assertSame(round(29.5 / 149.5, 4), $result['actualShare']);
    }

    public function testShippingKinds(): void
    {
        $line = [['lineItemId' => 'a', 'label' => null, 'quantity' => 1, 'saleNet' => 10.0, 'planCost' => 5.0, 'supplier' => false]];
        $estimate = CostingRules::order($line, 0.0, ['estimate' => 4.0, 'actual' => null], 'en');
        self::assertSame('estimate', $estimate['parts'][2]['actualKind']);
        self::assertSame('Shipping', $estimate['parts'][2]['label']);
        self::assertSame(9.0, $estimate['actualCost']);
        $none = CostingRules::order($line, 0.0, null);
        self::assertSame('none', $none['parts'][2]['actualKind']);
        self::assertSame(0.0, $none['actualShare']);
        self::assertSame(null, CostingRules::totals(0.0, [])['actualShare']);
    }

    public function testGroupSortsWorstFirst(): void
    {
        $groups = CostingRules::group([
            ['key' => 'k1', 'label' => 'Kunde 1', 'sale' => 100, 'planCost' => 50, 'actualCost' => 50],
            ['key' => 'k2', 'label' => 'Kunde 2', 'sale' => 100, 'planCost' => 50, 'actualCost' => 70],
            ['key' => 'k1', 'label' => 'Kunde 1', 'sale' => 50, 'planCost' => 20, 'actualCost' => 25],
        ]);
        self::assertSame(['k2', 'k1'], array_column($groups, 'key'));
        self::assertSame(2, $groups[1]['count']);
        self::assertSame(75.0, $groups[1]['actualMargin']);
    }

    public function testPlanGroupsFromMensura(): void
    {
        $lines = [
            ['key' => 'material', 'amount' => 9.0], ['key' => 'components', 'items' => [['type' => 'per_order', 'amount' => 1.0]]],
            ['key' => 'piece', 'amount' => 5.5], ['key' => 'setup', 'amount' => 2.0], ['key' => 'minimum', 'amount' => 0.0],
        ];
        // Veredelung = 5,50 × 2 − 9 = 2; Rest = 14 − 9 − 2 − 2 = 1 (z. B. Mindestpreis).
        self::assertSame(['material' => 9.0, 'finishing' => 2.0, 'setup' => 2.0, 'other' => 1.0], CostingRules::planGroups($lines, 14.0, 2));
        $lines[1]['items'] = [];
        self::assertSame(['material' => 9.0, 'finishing' => null, 'setup' => 2.0, 'other' => 3.0], CostingRules::planGroups($lines, 14.0, 2));
        self::assertSame(null, CostingRules::planGroups([['key' => 'piece', 'amount' => 1]], 1.0, 1));

        $order = CostingRules::order([
            ['lineItemId' => 'a', 'label' => null, 'quantity' => 2, 'saleNet' => 30.0, 'planCost' => 14.0, 'supplier' => false,
                'planGroups' => ['material' => 9.0, 'finishing' => null, 'setup' => 2.0, 'other' => 3.0]],
            ['lineItemId' => 'b', 'label' => null, 'quantity' => 1, 'saleNet' => 10.0, 'planCost' => 5.0, 'supplier' => false],
        ], 0.0, null);
        self::assertSame(['material' => 9.0, 'finishing' => 0.0, 'setup' => 2.0, 'other' => 3.0], $order['planGroups']);
    }

    public function testCostRate(): void
    {
        self::assertSame(null, CostingRules::costRate(null));
        self::assertSame(null, CostingRules::costRate(['amount' => '', 'unit' => 'hour']));
        self::assertSame(['amount' => 42.5, 'unit' => 'hour', 'validFrom' => '2027-01-01'], CostingRules::costRate(['amount' => '42,5', 'unit' => 'hour', 'validFrom' => '2027-01-01']));
        foreach ([['amount' => -1, 'unit' => 'hour'], ['amount' => 1, 'unit' => 'liter'], ['amount' => 1, 'unit' => 'sqm', 'validFrom' => '2027-02-30'], 'x'] as $bad) {
            $failed = false;
            try {
                CostingRules::costRate($bad);
            } catch (\DomainException) {
                $failed = true;
            }
            self::assertTrue($failed, json_encode($bad) ?: '');
        }
    }
}
