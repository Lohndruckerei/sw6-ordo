<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Service\CustomerProgress;
use Lohndruckerei\Ordo\Service\PositionState;
use PHPUnit\Framework\TestCase;

/**
 * Kundensicht (Vertrag docs/contract 0.1): Das Backend muss die Beispielfälle in docs/contract/fixtures/progress
 * genau so liefern. Aus jedem Beispiel werden die internen Eingaben abgeleitet und das Ergebnis verglichen.
 */
class CustomerProgressTest extends TestCase
{
    /** Kundenstufe (+ reason) => ein interner Status, der dazu führt */
    private const STATE_FOR = [
        'processing' => PositionState::NEW,
        'question' => PositionState::AWAITING_INFO,
        'artwork_missing:missing' => PositionState::AWAITING_ARTWORK,
        'artwork_missing:rejected' => PositionState::ARTWORK_REJECTED,
        'in_review' => PositionState::ARTWORK_CHECK,
        'approval_needed' => PositionState::AWAITING_APPROVAL,
        'payment_open' => PositionState::AWAITING_PAYMENT,
        'in_production' => PositionState::IN_PRODUCTION,
        'shipped' => PositionState::SHIPPED,
        'delivered' => PositionState::DELIVERED,
        'cancelled' => PositionState::CANCELLED,
    ];

    /**
     * @return iterable<string, array{0: array<string, mixed>}>
     */
    public static function fixtures(): iterable
    {
        foreach (glob(\dirname(__DIR__, 2) . '/docs/contract/fixtures/progress/*.json') ?: [] as $file) {
            yield basename($file) => [json_decode((string) file_get_contents($file), true, 512, \JSON_THROW_ON_ERROR)];
        }
    }

    /**
     * @dataProvider fixtures
     *
     * @param array<string, mixed> $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('fixtures')]
    public function testFixture(array $expected): void
    {
        $positions = [];
        $tracking = [];
        $urls = [];
        foreach ($expected['positions'] as $p) {
            $key = $p['stage'] . ($p['reason'] !== null ? ':' . $p['reason'] : '');
            $positions[] = [
                'lineItemId' => $p['lineItemId'],
                'label' => $p['label'],
                'quantity' => $p['quantity'],
                'state' => self::STATE_FOR[$key],
                'changedAt' => $p['changedAt'],
                // wie PositionStageProvider::stages() liefert (Kundentext als customerText, Zeit als setAt)
                'customerStage' => $p['customerStage'] === null ? null : [
                    'technicalName' => $p['customerStage']['technicalName'],
                    'area' => $p['customerStage']['area'],
                    'name' => $p['customerStage']['name'],
                    'customerText' => $p['customerStage']['text'],
                    'visibility' => 'customer',
                    'setAt' => $p['customerStage']['since'],
                ],
            ];
            $tracking[$p['lineItemId']] = $p['tracking'];
            if ($p['action']['url'] !== null) {
                $urls[$p['lineItemId']] = $p['action']['url'];
            }
        }

        $actual = CustomerProgress::build($expected['orderId'], $expected['orderNumber'], $expected['tracked'], $positions, $tracking, $urls);

        static::assertSame($expected, $actual);
    }

    public function testEveryInternalStateHasAStage(): void
    {
        foreach (array_keys(PositionState::STATES) as $state) {
            static::assertArrayHasKey($state, CustomerProgress::STAGES, $state);
        }
    }

    public function testInternalStatesStayInternal(): void
    {
        static::assertSame([CustomerProgress::PROCESSING, null], CustomerProgress::stage(PositionState::ON_HOLD));
        static::assertSame([CustomerProgress::IN_PRODUCTION, null], CustomerProgress::stage(PositionState::SUPPLIER_ORDERED));
        static::assertSame([CustomerProgress::IN_PRODUCTION, null], CustomerProgress::stage(PositionState::READY_TO_SHIP));
        static::assertSame([CustomerProgress::PROCESSING, null], CustomerProgress::stage('kuenftiger_status'));
    }

    public function testActionUrlOnlyForActionsAndOnlyHttp(): void
    {
        $position = ['lineItemId' => str_repeat('a', 32), 'label' => 'Flyer', 'quantity' => 1, 'changedAt' => '2026-11-30T08:00:00+00:00'];
        $id = $position['lineItemId'];

        $none = CustomerProgress::build(str_repeat('b', 32), '1', true, [['state' => PositionState::ARTWORK_CHECK] + $position], [], [$id => 'https://shop.test/x']);
        static::assertSame(['type' => 'none', 'url' => null], $none['positions'][0]['action']);
        static::assertSame(0, $none['actionRequired']);

        $script = CustomerProgress::build(str_repeat('b', 32), '1', true, [['state' => PositionState::AWAITING_ARTWORK] + $position], [], [$id => 'javascript:alert(1)']);
        static::assertSame(['type' => 'upload', 'url' => null], $script['positions'][0]['action']);
        static::assertTrue($script['positions'][0]['blocking']);
        static::assertSame(1, $script['actionRequired']);

        $question = CustomerProgress::build(str_repeat('b', 32), '1', true, [['state' => PositionState::AWAITING_INFO] + $position]);
        static::assertSame(['type' => 'none', 'url' => null], $question['positions'][0]['action']);
        static::assertTrue($question['positions'][0]['blocking']);
    }

    public function testTrackingOnlyWhenShipped(): void
    {
        $position = ['lineItemId' => str_repeat('a', 32), 'label' => 'Flyer', 'quantity' => 1, 'changedAt' => '2026-11-30T08:00:00+00:00'];
        $parcel = CustomerProgress::parcel('X1', 'GLS', 'https://gls.test/track?match=%s');
        $tracking = [$position['lineItemId'] => [$parcel]];

        $production = CustomerProgress::build(str_repeat('b', 32), '1', true, [['state' => PositionState::IN_PRODUCTION] + $position], $tracking);
        static::assertSame([], $production['positions'][0]['tracking']);

        $delivered = CustomerProgress::build(str_repeat('b', 32), '1', true, [['state' => PositionState::DELIVERED] + $position], $tracking);
        static::assertSame([['code' => 'X1', 'carrier' => 'GLS', 'url' => 'https://gls.test/track?match=X1']], $delivered['positions'][0]['tracking']);
    }

    /** Store-API 0.3 (Volltest 3 W-6): abgeholte Ware hat bei shipped/delivered `reason: pickup`, sonst nie. */
    public function testPickupReason(): void
    {
        $position = ['lineItemId' => str_repeat('a', 32), 'label' => 'Flyer', 'quantity' => 1, 'changedAt' => '2026-11-30T08:00:00+00:00', 'pickup' => true];
        foreach ([PositionState::SHIPPED, PositionState::DELIVERED] as $state) {
            static::assertSame('pickup', CustomerProgress::build(str_repeat('b', 32), '1', true, [['state' => $state] + $position])['positions'][0]['reason']);
        }
        // vor dem Versand bleibt der Grund leer, abgelehnte Daten behalten ihren Grund
        static::assertSame(null, CustomerProgress::build(str_repeat('b', 32), '1', true, [['state' => PositionState::READY_TO_SHIP] + $position])['positions'][0]['reason']);
        static::assertSame('rejected', CustomerProgress::build(str_repeat('b', 32), '1', true, [['state' => PositionState::ARTWORK_REJECTED] + $position])['positions'][0]['reason']);
        // ohne Abholung (oder ältere Aufrufer ohne `pickup`) kein Grund
        unset($position['pickup']);
        static::assertSame(null, CustomerProgress::build(str_repeat('b', 32), '1', true, [['state' => PositionState::SHIPPED] + $position])['positions'][0]['reason']);
    }

    public function testParcel(): void
    {
        static::assertSame(['code' => 'A B', 'carrier' => null, 'url' => 'https://t.test/?c=A%20B'], CustomerProgress::parcel('A B', ' ', 'https://t.test/?c=%s'));
        static::assertSame(['code' => 'X', 'carrier' => 'DHL', 'url' => null], CustomerProgress::parcel('X', 'DHL', 'https://t.test/ohne-platzhalter'));
        static::assertSame(['code' => 'X', 'carrier' => 'DHL', 'url' => null], CustomerProgress::parcel('X', 'DHL', null));
        static::assertSame(['code' => 'X', 'carrier' => 'DHL', 'url' => null], CustomerProgress::parcel('X', 'DHL', 'ftp://t.test/%s'));
    }

    public function testUntrackedHasNoPositions(): void
    {
        $result = CustomerProgress::build(str_repeat('b', 32), '10001', false, [[
            'lineItemId' => str_repeat('a', 32), 'label' => 'x', 'quantity' => 1, 'state' => PositionState::NEW, 'changedAt' => '2026-11-30T08:00:00+00:00',
        ]]);
        static::assertSame(['orderId' => str_repeat('b', 32), 'orderNumber' => '10001', 'tracked' => false, 'actionRequired' => 0, 'positions' => []], $result);
    }

    public function testCustomerStage(): void
    {
        $stage = ['technicalName' => 'prepress_check', 'area' => 'prepress', 'name' => 'Prüfung', 'customerText' => 'Wir prüfen.', 'visibility' => 'customer'];
        static::assertSame(
            ['technicalName' => 'prepress_check', 'area' => 'prepress', 'name' => 'Prüfung', 'text' => 'Wir prüfen.', 'since' => '2026-12-03T10:00:00+00:00'],
            CustomerProgress::customerStage($stage + ['since' => '2026-12-03T10:00:00+00:00'])
        );
        // interne Stände erscheinen nie, leerer Kundentext wird null, ohne Zeit oder mit fremdem Bereich kein Stand
        static::assertSame(null, CustomerProgress::customerStage(['visibility' => 'internal'] + $stage + ['since' => '2026-12-03T10:00:00+00:00']));
        static::assertSame(null, CustomerProgress::customerStage(['customerText' => ' '] + $stage + ['since' => '2026-12-03T10:00:00+00:00'])['text']);
        static::assertSame(null, CustomerProgress::customerStage($stage));
        static::assertSame(null, CustomerProgress::customerStage(['area' => 'irgendwo'] + $stage + ['since' => '2026-12-03T10:00:00+00:00']));
        static::assertSame(null, CustomerProgress::customerStage(null));

        $position = ['lineItemId' => str_repeat('a', 32), 'label' => 'Flyer', 'quantity' => 1, 'state' => PositionState::ARTWORK_CHECK, 'changedAt' => '2026-11-30T08:00:00+00:00'];
        static::assertSame(null, CustomerProgress::build(str_repeat('b', 32), '1', true, [$position])['positions'][0]['customerStage']);
    }
}
