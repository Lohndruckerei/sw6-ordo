<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Core\Ordo\Path\PathRules;
use Lohndruckerei\Ordo\Service\OrderStateRules;
use PHPUnit\Framework\TestCase;

/**
 * Stationen Stufe 2 (Vertrag 1.22, admin-api.md 5.13): Weg aus Abschnitten mit Ordos Rückfall, Überlagerung „Angehalten“,
 * Knöpfe nach Regelweg und Ausnahmen (§11.4, P1 c, F3 a) und der Bestellstatus aus den Positionen (5.13.11).
 */
class PathRulesTest extends TestCase
{
    private const POSITION = '0196000000007000800000000000a001';

    private function position(array $extra = []): array
    {
        return $extra + [
            'positionId' => self::POSITION, 'lineItemId' => 'li', 'state' => 'released', 'heldFrom' => null, 'holdReason' => null,
            'target' => 'internal', 'supplierId' => null, 'supplierName' => null, 'goodsIn' => null, 'stockCheck' => null,
            'isStock' => false, 'offPath' => false, 'offPathInfo' => null, 'openArtworkRequest' => false,
        ];
    }

    private static function keys(array $path): array
    {
        return array_map(static fn (array $step): string => $step['key'] . '=' . $step['state'], $path['steps']);
    }

    private static function actionKeys(array $actions): array
    {
        return array_column($actions, 'key');
    }

    /** Testtag 20.12. B2: nur „in Bearbeitung“ allein wird verzögert, Abschluss und Storno nie. */
    public function testOrderStateDeferredOnlyProcess(): void
    {
        static::assertTrue(OrderStateRules::deferred(OrderStateRules::actions('open', 'in_progress')));
        static::assertTrue(!OrderStateRules::deferred(OrderStateRules::actions('open', 'completed')), 'process + complete sofort');
        static::assertTrue(!OrderStateRules::deferred(OrderStateRules::actions('in_progress', 'completed')));
        static::assertTrue(!OrderStateRules::deferred(OrderStateRules::actions('open', 'cancelled')));
        static::assertTrue(!OrderStateRules::deferred([]));
    }

    public function testFallbackInternalReleased(): void
    {
        $path = PathRules::compose($this->position(), []);
        static::assertSame(['ordo:intake=done', 'ordo:artwork=done', 'ordo:supplier=done', 'ordo:production=current', 'ordo:shipping=planned'], self::keys($path));
        static::assertSame('ordo:production', $path['current']);
        static::assertSame(false, $path['offPath']['active']);
    }

    public function testSupplierWithGoodsIn(): void
    {
        $path = PathRules::compose($this->position(['state' => 'supplier_ordered', 'target' => 'supplier', 'supplierName' => 'Comdatek',
            'goodsIn' => ['next' => 'shipping']]), []);
        static::assertSame(['ordo:intake=done', 'ordo:artwork=done', 'ordo:supplier=done', 'ordo:order_supplier=done', 'ordo:goods_in=current', 'ordo:shipping=planned'], self::keys($path));
        static::assertSame('Comdatek', $path['steps'][2]['label']);
        // Wareneingang mit Weiterverarbeitung: Abschnitt Produktion kommt dazu
        $path = PathRules::compose($this->position(['state' => 'supplier_ordered', 'target' => 'supplier', 'goodsIn' => ['next' => 'production']]), []);
        static::assertContains('ordo:production=planned', self::keys($path));
    }

    public function testPluginStepsReplaceFallbackOnly(): void
    {
        $path = PathRules::compose($this->position(['state' => 'in_production']), [
            'production' => [
                ['plugin' => 'opus', 'key' => 'opus:step:1', 'label' => 'Laminieren', 'state' => 'done'],
                ['plugin' => 'opus', 'key' => 'opus:step:2', 'label' => 'Schneiden', 'state' => 'current', 'actions' => ['forward', 'move', 'skip'], 'skippable' => true],
            ],
            // in eigenen Abschnitten meldet niemand außer Ordo
            'service' => [['plugin' => 'opus', 'key' => 'opus:x', 'label' => 'X', 'state' => 'current']],
        ]);
        static::assertSame(['ordo:intake=done', 'ordo:artwork=done', 'ordo:supplier=done', 'opus:step:1=done', 'opus:step:2=current', 'ordo:shipping=planned'], self::keys($path));
        static::assertSame('opus:step:2', $path['current']);
    }

    public function testArtworkNeverSkippable(): void
    {
        $step = PathRules::step(['plugin' => 'proba', 'key' => 'proba:check', 'label' => 'Prüfen', 'state' => 'current', 'skippable' => true], 'artwork');
        static::assertSame(false, $step['skippable']);
        static::assertSame(null, PathRules::step(['key' => '', 'label' => 'x'], 'artwork'), 'ohne Schlüssel verworfen');
    }

    public function testHoldOverlay(): void
    {
        $path = PathRules::compose($this->position(['state' => 'on_hold', 'heldFrom' => 'in_production', 'holdReason' => 'Rückfrage Folie']), []);
        static::assertSame('ordo:production', $path['current']);
        static::assertSame('blocked', $path['steps'][3]['state']);
        static::assertSame('Rückfrage Folie', $path['steps'][3]['hint']);
    }

    public function testActionsRegularPath(): void
    {
        $position = $this->position(['state' => 'in_production']);
        $path = PathRules::compose($position, ['production' => [
            ['plugin' => 'opus', 'key' => 'opus:step:1', 'label' => 'Laminieren', 'state' => 'done'],
            ['plugin' => 'opus', 'key' => 'opus:step:2', 'label' => 'Schneiden', 'state' => 'current', 'actions' => ['forward', 'back', 'move', 'skip'], 'skippable' => true],
            ['plugin' => 'opus', 'key' => 'opus:step:3', 'label' => 'Entgittern', 'state' => 'planned'],
        ]]);
        $actions = PathRules::actions($position, $path, ['canEdit' => true, 'editor' => true,
            'stations' => ['production' => [['id' => 's9', 'name' => 'Mimaki', 'plugin' => 'opus']]]]);
        static::assertSame(['forward', 'back', 'hold', 'problem', 'move', 'skip', 'reroute'], self::actionKeys($actions));
        $back = PathRules::find($actions, 'back', 'artwork');
        static::assertTrue($back !== null);
        static::assertSame(['artwork', 'service', 'step:opus:step:1'], array_column($back['targets'], 'key'));
        // verschieben nur im Abschnitt, auch auf Stationen ohne Schritt (F3 a, §11.4)
        $move = PathRules::find($actions, 'move', 'step:opus:step:3');
        static::assertSame(['step:opus:step:1', 'step:opus:step:3', 'station:s9'], array_column($move['targets'], 'key'));
        static::assertSame(null, PathRules::find($actions, 'move', 'step:ordo:shipping'), 'kein Sprung in einen anderen Abschnitt');
        static::assertSame([], PathRules::actions($position, $path, ['canEdit' => false]));
        static::assertSame(['reroute'], self::actionKeys(PathRules::actions($position, $path, ['canEdit' => false, 'editor' => true])));
    }

    /** 1.52.1 (Umgebung 25.12.): „Lieferant wechseln“ für Kundenservice/Chef auch ohne Bearbeiten am Schritt und bei Halt aus Verschiebung. */
    public function testRerouteForServiceWithoutStepAndOnMoveHold(): void
    {
        $position = $this->position(['state' => 'in_production']);
        $path = PathRules::compose($position, []);
        static::assertSame(['reroute'], self::actionKeys(PathRules::actions($position, $path, ['canEdit' => false, 'editor' => true])));
        static::assertSame([], PathRules::actions($position, $path, ['canEdit' => false, 'editor' => false]), 'Logistik ohne Kundenservice');

        $held = $this->position(['state' => 'on_hold', 'heldFrom' => 'released', 'holdByMoveId' => 'aa']);
        $heldPath = PathRules::compose($held, []);
        static::assertSame(['resume', 'problem', 'reroute'], self::actionKeys(PathRules::actions($held, $heldPath, ['canEdit' => true, 'editor' => true])));
        static::assertSame(['reroute'], self::actionKeys(PathRules::actions($held, $heldPath, ['canEdit' => false, 'editor' => true])));

        $other = $this->position(['state' => 'on_hold', 'heldFrom' => 'released', 'holdByMoveId' => null]);
        $otherPath = PathRules::compose($other, []);
        static::assertSame(['resume', 'problem'], self::actionKeys(PathRules::actions($other, $otherPath, ['canEdit' => true, 'editor' => true])), 'anderer Halt bleibt gesperrt');
        static::assertSame([], PathRules::actions($other, $otherPath, ['canEdit' => false, 'editor' => true]));
    }

    public function testArtworkOnlyBackwards(): void
    {
        $position = $this->position(['state' => 'artwork_check']);
        $path = PathRules::compose($position, ['artwork' => [
            ['plugin' => 'proba', 'key' => 'proba:in', 'label' => 'Eingang', 'state' => 'done'],
            ['plugin' => 'proba', 'key' => 'proba:check', 'label' => 'Prüfen', 'state' => 'current', 'actions' => ['forward', 'move', 'skip'], 'skippable' => true],
            ['plugin' => 'proba', 'key' => 'proba:approval', 'label' => 'Kundenfreigabe', 'state' => 'planned'],
        ]]);
        $actions = PathRules::actions($position, $path, ['canEdit' => true]);
        static::assertTrue(!\in_array('skip', self::actionKeys($actions), true), 'Prüfung nie überspringen (P1 c)');
        static::assertSame(['step:proba:in'], array_column(PathRules::find($actions, 'move', 'step:proba:in')['targets'], 'key'));
        $back = PathRules::find($actions, 'back', 'service');
        static::assertSame(['service'], array_column($back['targets'], 'key'), 'in der Datenprüfung keine Anfrage an sich selbst');
    }

    public function testPrivilegesPerAction(): void
    {
        $position = $this->position(['state' => 'artwork_check']);
        $path = PathRules::compose($position, ['artwork' => [
            ['plugin' => 'proba', 'key' => 'proba:out', 'label' => 'Ausgang', 'state' => 'current', 'actions' => ['forward'], 'privileges' => ['forward' => ['ld_proba.release']]],
        ]]);
        $actions = PathRules::actions($position, $path, ['canEdit' => true,
            'allowed' => static fn (array $step, string $action): bool => !isset($step['privileges'][$action])]);
        static::assertTrue(!\in_array('forward', self::actionKeys($actions), true));
    }

    public function testOpenRequestAndHoldAndFinished(): void
    {
        $chef = ['canEdit' => true, 'chef' => true];
        $request = $this->position(['state' => 'on_hold', 'heldFrom' => 'in_production', 'openArtworkRequest' => true, 'offPath' => true]);
        static::assertSame(['problem', 'return'], self::actionKeys(PathRules::actions($request, PathRules::compose($request, []), $chef)));
        $held = $this->position(['state' => 'on_hold', 'heldFrom' => 'in_production']);
        static::assertSame(['resume', 'problem'], self::actionKeys(PathRules::actions($held, PathRules::compose($held, []), $chef)));
        $shipped = $this->position(['state' => 'shipped']);
        $actions = PathRules::actions($shipped, PathRules::compose($shipped, []), $chef);
        static::assertSame(['problem'], self::actionKeys($actions));
        static::assertSame(false, $actions[0]['options']['holdJob']);
    }

    public function testStockCheckIsNoGate(): void
    {
        $position = $this->position(['isStock' => true]);
        $path = PathRules::compose($position, []);
        static::assertContains('ordo:stock_check=planned', self::keys($path));
        static::assertSame('ordo:production', $path['current'], 'Lagerprüfung hält nichts auf (F6 c)');
        $keys = self::actionKeys(PathRules::actions($position, $path, ['canEdit' => true]));
        static::assertContains(PathRules::SPECIFIC_STOCK_OK, $keys);
        static::assertContains(PathRules::SPECIFIC_STOCK_MISSING, $keys);
    }

    public function testOrderState(): void
    {
        static::assertSame('open', OrderStateRules::target(['new', 'artwork_check']));
        static::assertSame('in_progress', OrderStateRules::target(['artwork_check', 'released']));
        static::assertSame('completed', OrderStateRules::target(['shipped', 'cancelled', 'delivered']));
        static::assertSame('cancelled', OrderStateRules::target(['cancelled', 'cancelled']));
        static::assertSame(null, OrderStateRules::target([]));
        static::assertSame(['process', 'complete'], OrderStateRules::actions('open', 'completed'));
        static::assertSame(['complete'], OrderStateRules::actions('in_progress', 'completed'));
        static::assertSame([], OrderStateRules::actions('in_progress', 'open'), 'nur vorwärts');
        static::assertSame([], OrderStateRules::actions('completed', 'cancelled'), 'Abgeschlossenes bleibt');
        static::assertSame(['cancel'], OrderStateRules::actions('open', 'cancelled'));
    }

    /** Vertrag 1.36 (Testtag 15.12., 2610003): „Problem gelöst, freigeben“ in Opus hebt Ordos Halt auf. */
    public function testResumeAfterProblem(): void
    {
        static::assertSame('in_production', PathRules::resumeAfterProblem(['holdJob' => true, 'fromState' => 'in_production', 'priorHold' => false], 'on_hold'));
        static::assertSame('released', PathRules::resumeAfterProblem(['holdJob' => true, 'fromState' => 'released'], 'on_hold'));
        static::assertSame('in_production', PathRules::resumeAfterProblem(['holdJob' => true], 'on_hold'), 'ältere Aufgabe ohne fromState');
        static::assertSame(null, PathRules::resumeAfterProblem(['holdJob' => false, 'fromState' => 'in_production'], 'on_hold'), 'nicht angehalten');
        static::assertSame(null, PathRules::resumeAfterProblem(['holdJob' => true, 'priorHold' => true, 'fromState' => 'on_hold'], 'on_hold'), 'älterer Halt bleibt');
        static::assertSame(null, PathRules::resumeAfterProblem(['holdJob' => true, 'fromState' => 'in_production'], 'in_production'), 'schon weiter');
        static::assertSame('regular-printer', \Lohndruckerei\Ordo\Core\Ordo\Station\StationService::iconAlias('regular-print'));
        static::assertSame('regular-cog', \Lohndruckerei\Ordo\Core\Ordo\Station\StationService::iconAlias('regular-cog'));
    }

    /** Vertrag 1.39 (5.13.3): `forward.next` = nächster offener Schritt nach `current`, Name der Station vor dem Schrittnamen. */
    public function testForwardNext(): void
    {
        $path = ['current' => 'b', 'steps' => [
            ['key' => 'a', 'label' => 'Druck', 'state' => 'done', 'stationIds' => ['s1']],
            ['key' => 'b', 'label' => 'Schneiden', 'state' => 'current', 'stationIds' => ['s2']],
            ['key' => 'c', 'label' => 'Laminieren', 'state' => 'skipped', 'stationIds' => ['s3']],
            ['key' => 'd', 'label' => ['de-DE' => 'Verpacken', 'en-GB' => 'Packing'], 'state' => 'open', 'stationIds' => ['s4']],
        ]];
        static::assertSame(['label' => 'Verpackung', 'stationIds' => ['s4'], 'final' => false],
            PathRules::next($path, $path['steps'][1], ['s4' => 'Verpackung']));
        static::assertSame(['label' => ['de-DE' => 'Verpacken', 'en-GB' => 'Packing'], 'stationIds' => ['s4'], 'final' => false],
            PathRules::next($path, $path['steps'][1]), 'ohne Stationsnamen der Schrittname');
        static::assertSame(['label' => '', 'stationIds' => [], 'final' => true], PathRules::next($path, $path['steps'][3]), 'letzter Schritt');
    }
}
