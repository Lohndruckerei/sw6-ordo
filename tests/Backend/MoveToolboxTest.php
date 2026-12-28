<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Core\Ordo\Move\MoveDefaults;
use Lohndruckerei\Ordo\Core\Ordo\Move\MoveRules;
use Lohndruckerei\Ordo\Core\Ordo\Move\MoveService;
use Lohndruckerei\Ordo\Core\Ordo\Move\ToolboxSubscriber;
use Lohndruckerei\Ordo\Service\TaskService;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Api\Exception\MissingPrivilegeException;
use Shopware\Core\Framework\Context;

/**
 * Vertrag 1.53.7 (admin-api.md 5.34.15): Werkzeugkasten – `moveButton` (move/fetch/none mit Grund), `returnButton` (via move/path/keins),
 * „Zu mir holen“ mit `fetchScope` (none/visited/any), Ziele beim Holen nur die eigenen Stationen, Warnung bei begonnener Arbeit, `moveOut`,
 * Vorgabe der Migration 1795004870, `POST /position/{id}/return` (Ablehnungen).
 */
class MoveToolboxTest extends TestCase
{
    private const SERVICE_WS = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaa0001';
    private const PROD_WS = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaa0002';
    private const ART_WS = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaa0003';
    private const S1 = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbb0001';
    private const P1 = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbb0002';
    private const P2 = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbb0003';
    private const A1 = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbb0004';
    private const A2 = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbb0005';
    private const POS = 'dddddddddddddddddddddddddddd0001';
    private const ORDER = 'eeeeeeeeeeeeeeeeeeeeeeeeeeee0001';
    private const USER = 'ffffffffffffffffffffffffffff0001';

    // ----------------------------------------------------------------------------------------------------------------------------
    // reine Regeln

    public function testMoveButtonModesAndReasons(): void
    {
        $production = ['state' => 'in_production'];
        static::assertSame(['mode' => 'move', 'reason' => null], MoveRules::moveButton($production, true, true, false, true, false, null), 'Quelle → Verschieben');
        static::assertSame(['mode' => 'move', 'reason' => null], MoveRules::moveButton($production, true, true, true, false, false, null), 'Chef immer');
        static::assertSame(['mode' => 'fetch', 'reason' => null], MoveRules::moveButton($production, true, true, false, false, true, null), 'woanders, holen erlaubt');
        static::assertSame(['mode' => 'none', 'reason' => 'elsewhere'], MoveRules::moveButton($production, true, true, false, false, false, null));
        static::assertSame(['mode' => 'none', 'reason' => 'no_station'], MoveRules::moveButton($production, true, true, false, false, false, null, false));
        static::assertSame(['mode' => 'none', 'reason' => 'elsewhere_payment'], MoveRules::moveButton(['state' => 'awaiting_payment'], true, true, false, false, false, null), 'vor dem Zahlungstor');
        static::assertSame(['mode' => 'none', 'reason' => 'fetch_customer'], MoveRules::moveButton($production, true, true, false, false, true, 'fetch_customer'));
        static::assertSame(['mode' => 'none', 'reason' => 'shipped'], MoveRules::moveButton(['state' => 'shipped'], true, true, true, true, true, null));
        static::assertSame(['mode' => 'none', 'reason' => 'shipped'], MoveRules::moveButton(['state' => 'delivered'], true, true, false, true, false, null));
        static::assertSame(['mode' => 'none', 'reason' => 'closed'], MoveRules::moveButton(['state' => 'cancelled'], true, true, false, true, false, null));
        static::assertSame(['mode' => 'none', 'reason' => 'no_right'], MoveRules::moveButton($production, true, false, false, true, true, null));
        static::assertSame(['mode' => 'none', 'reason' => 'no_user'], MoveRules::moveButton($production, false, true, true, true, true, null), 'ohne Benutzer: none');
    }

    public function testTextsInBothLanguages(): void
    {
        static::assertSame('Liegt gerade bei Produktion, Druck Mimaki A. Verschieben kann nur, wer dort arbeitet.',
            MoveRules::toolboxText('elsewhere', 'de-DE', 'Produktion', 'Druck Mimaki A'), 'Beispiel aus dem Vertrag');
        static::assertSame('Currently at Production, Mimaki A. Only people working there can move it.', MoveRules::toolboxText('elsewhere', 'en-GB', 'Production', 'Mimaki A'));
        static::assertSame('Liegt gerade bei Mimaki A. Verschieben kann nur, wer dort arbeitet.', MoveRules::toolboxText('elsewhere', 'de-DE', null, 'Mimaki A'));
        static::assertSame('Liegt schon bei Kundenservice, Auftragsannahme, und wartet auf die Zahlung. Verschieben kann nur, wer dort arbeitet.',
            MoveRules::toolboxText('elsewhere_payment', 'de-DE', 'Kundenservice', 'Auftragsannahme'));
        static::assertSame('Liegt schon bei Auftragsannahme und wartet auf die Zahlung. Verschieben kann nur, wer dort arbeitet.',
            MoveRules::toolboxText('elsewhere_payment', 'de-DE', null, 'Auftragsannahme'));
        static::assertSame('Schon versendet. Ändern geht nur über eine Reklamation.', MoveRules::toolboxText('shipped', 'de-DE'));
        static::assertSame('Abgeschlossen.', MoveRules::toolboxText('closed', 'de-DE'));
        static::assertSame('Dir fehlt das Recht zum Verschieben.', MoveRules::toolboxText('no_right', 'de-DE'));
        static::assertSame('Kam nicht von einer anderen Station.', MoveRules::toolboxText('no_origin', 'de-DE'));
        foreach (['move' => ['Verschieben', 'Move'], 'fetch' => ['Zu mir holen', 'Bring to me'], 'return' => ['Zurückgeben', 'Return']] as $code => [$de, $en]) {
            static::assertSame($de, MoveRules::toolboxText($code, 'de-DE'));
            static::assertSame($en, MoveRules::toolboxText($code, 'en-GB'));
        }
        static::assertSame(null, MoveRules::toolboxText(null, 'de-DE'));
        static::assertSame('Schon fertig produziert. Bitte an den Kundenservice geben, er stößt über eine Reklamation Ersatz an.', MoveRules::TEXTS['production_done']);
        static::assertSame('Already produced. Please hand it to customer service; they trigger a replacement via a complaint.', MoveRules::TEXTS_EN['production_done']);
    }

    public function testFetchScopeNoneVisitedAny(): void
    {
        $ws = static fn (string $id, string $scope, array $stations): array => ['id' => $id, 'stationIds' => $stations, 'fetchScope' => $scope];
        $current = [self::P1];
        static::assertSame([], MoveRules::fetchWorkspaces([$ws(self::SERVICE_WS, 'none', [self::S1])], $current, [self::S1]), 'none: nie');
        static::assertSame([self::SERVICE_WS], array_column(MoveRules::fetchWorkspaces([$ws(self::SERVICE_WS, 'any', [self::S1])], $current, []), 'id'), 'any: immer');
        static::assertSame([], MoveRules::fetchWorkspaces([$ws(self::ART_WS, 'visited', [self::A1, self::A2])], $current, [self::S1]), 'visited: nie bei uns');
        static::assertSame([self::ART_WS], array_column(MoveRules::fetchWorkspaces([$ws(self::ART_WS, 'visited', [self::A1, self::A2])], $current, [self::A2]), 'id'));
        static::assertSame([], MoveRules::fetchWorkspaces([$ws(self::PROD_WS, 'any', [self::P1, self::P2])], $current, []), 'liegt schon dort: Verschieben, nicht Holen');
        $both = [$ws(self::SERVICE_WS, 'any', [self::S1]), $ws(self::ART_WS, 'any', [self::A1])];
        static::assertSame([self::ART_WS], array_column(MoveRules::fetchWorkspaces($both, $current, [], self::ART_WS), 'id'), 'angefragter Arbeitsplatz allein');
        static::assertSame(2, \count(MoveRules::fetchWorkspaces($both, $current, [], null)));
    }

    public function testVisitedFromDoneStepsAndMoves(): void
    {
        $path = ['current' => 'opus:1', 'steps' => [
            ['key' => 'proba:check', 'state' => 'done', 'stationIds' => [self::A1]],
            ['key' => 'opus:1', 'state' => 'current', 'stationIds' => [self::P1]],
            ['key' => 'opus:2', 'state' => 'planned', 'stationIds' => [self::P2]],
        ]];
        static::assertSame([self::A1, self::S1], MoveRules::visitedStations($path, [['fromStationId' => self::S1], ['fromStationId' => null]]));
        // Rückgängig (undoOfMoveId) zählt nicht als „war schon bei uns“
        static::assertSame([self::A1], MoveRules::visitedStations($path, [['fromStationId' => self::S1, 'undoOfMoveId' => 'x']]));
    }

    public function testFetchBlocked(): void
    {
        static::assertSame('fetch_customer', MoveRules::fetchBlocked(['state' => 'awaiting_artwork'], null, []));
        static::assertSame('fetch_customer', MoveRules::fetchBlocked(['state' => 'on_hold', 'heldFrom' => 'awaiting_approval'], null, []), 'auch angehalten von dort');
        static::assertSame('fetch_supplier', MoveRules::fetchBlocked(['state' => 'supplier_ordered'], null, [['typeKey' => 'ordo.supplier', 'typeSection' => 'sourcing']]));
        static::assertSame('fetch_supplier', MoveRules::fetchBlocked(['state' => 'supplier_ordered'], ['section' => 'sourcing'], []));
        static::assertSame(null, MoveRules::fetchBlocked(['state' => 'in_production'], ['section' => 'production'], [['typeKey' => 'opus.station', 'typeSection' => 'production']]));
    }

    public function testReturnTargetViaMovePathOrNone(): void
    {
        $path = ['current' => 'opus:2', 'steps' => [
            ['key' => 'proba:check', 'state' => 'done', 'stationIds' => [self::A1]],
            ['key' => 'opus:1', 'state' => 'done', 'stationIds' => [self::P1, self::P2]],
            ['key' => 'opus:2', 'state' => 'current', 'stationIds' => [self::S1]],
        ]];
        $open = ['id' => 'cccccccccccccccccccccccccccc0001', 'state' => 'open', 'fromStationId' => self::A2, 'fromStationName' => 'Prüfen Folie', 'fromWorkspaceName' => 'Datenprüfung'];
        static::assertSame(['stationId' => self::A2, 'via' => 'move', 'moveId' => 'cccccccccccccccccccccccccccc0001', 'workspaceName' => 'Datenprüfung', 'stationName' => 'Prüfen Folie'],
            MoveRules::returnTarget($open, $path, [self::S1], []), 'offene Verschiebung → Absender');
        static::assertSame(self::P1, MoveRules::returnTarget(null, $path, [self::S1], [])['stationId'], 'letzter erledigter Schritt, erste Station');
        static::assertSame('path', MoveRules::returnTarget(null, $path, [self::S1], [])['via']);
        static::assertSame(self::P2, MoveRules::returnTarget(null, $path, [self::S1], [['fromStationId' => self::P1, 'toStationId' => self::P2]])['stationId'],
            'bei mehreren die zuletzt benutzte');
        static::assertSame(self::P1, MoveRules::returnTarget(['state' => 'closed', 'fromStationId' => self::A2] + $open, $path, [self::S1], [])['stationId'], 'erledigte Verschiebung zählt nicht');
        $first = ['current' => 'proba:check', 'steps' => [['key' => 'proba:check', 'state' => 'current', 'stationIds' => [self::A1]]]];
        static::assertSame(null, MoveRules::returnTarget(null, $first, [self::A1], []), 'kam von nirgends');
    }

    public function testReturnButton(): void
    {
        $target = ['stationId' => self::P1, 'via' => 'path'];
        static::assertSame(['enabled' => true, 'reason' => null], MoveRules::returnButton(['mode' => 'move', 'reason' => null], $target));
        static::assertSame(['enabled' => false, 'reason' => 'no_origin'], MoveRules::returnButton(['mode' => 'move', 'reason' => null], null));
        static::assertSame(['enabled' => false, 'reason' => 'elsewhere'], MoveRules::returnButton(['mode' => 'fetch', 'reason' => null], $target), 'nur wer bewegen darf');
        static::assertSame(['enabled' => false, 'reason' => 'elsewhere_payment'],
            MoveRules::returnButton(['mode' => 'fetch', 'reason' => null], $target, 'awaiting_payment'), 'vor dem Zahlungstor derselbe Text wie Verschieben (N17)');
        static::assertSame(['enabled' => false, 'reason' => 'shipped'], MoveRules::returnButton(['mode' => 'none', 'reason' => 'shipped'], $target));
    }

    public function testWorkInProgressAndWarning(): void
    {
        static::assertSame(true, MoveRules::workInProgress(['event' => 'opus.step.started', 'by' => 'Sepp']));
        static::assertSame(false, MoveRules::workInProgress(['event' => 'opus.step.finished']));
        static::assertSame(false, MoveRules::workInProgress(null));
        static::assertSame('Daran wird gerade gearbeitet: Mimaki A, Sepp. Trotzdem zu dir holen?', MoveRules::fetchWarning('Mimaki A', 'Sepp', 'de-DE'));
        static::assertSame('Daran wird gerade gearbeitet: Mimaki A. Trotzdem zu dir holen?', MoveRules::fetchWarning('Mimaki A', null, 'de-DE'), 'ohne Person nur die Station');
        static::assertSame('Someone is working on it: Mimaki A, Sepp. Bring it to you anyway?', MoveRules::fetchWarning('Mimaki A', 'Sepp', 'en-GB'));
    }

    public function testMoveOut(): void
    {
        $move = ['id' => 'cccccccccccccccccccccccccccc0001', 'state' => 'open', 'kind' => 'fetch', 'userName' => 'Heiner', 'toWorkspaceName' => 'Kundenservice',
            'toStationName' => 'Klärung', 'reasonLabel' => 'Geklärt', 'text' => 'Kunde ruft an', 'createdAt' => '2026-12-25T10:00:00+00:00'];
        static::assertSame(['moveId' => 'cccccccccccccccccccccccccccc0001', 'kind' => 'fetch', 'byUserName' => 'Heiner', 'workspaceName' => 'Kundenservice',
            'toStationName' => 'Klärung', 'reason' => 'Geklärt – Kunde ruft an', 'at' => '2026-12-25T10:00:00+00:00'], MoveRules::moveOut($move));
        static::assertSame('move', MoveRules::moveOut(['kind' => null, 'reasonLabel' => null, 'text' => null] + $move)['kind']);
        static::assertSame(null, MoveRules::moveOut(['state' => 'closed'] + $move));
        static::assertSame(null, MoveRules::moveOut(null));
    }

    /** Migration 1795004870 als reine Funktion: Kundenservice und Chef `any`, sonst `visited`, erkannt an den Stationen. */
    public function testMigrationFetchScopeDefaults(): void
    {
        $result = MoveDefaults::fetchScopes([
            ['id' => self::SERVICE_WS, 'stations' => [['typeKey' => 'list:ld.ordo.workspace/service', 'plugin' => 'ordo']]],
            ['id' => self::PROD_WS, 'stations' => [['typeKey' => 'opus.station', 'plugin' => 'opus']]],
            ['id' => self::ART_WS, 'stations' => [['typeKey' => 'proba.check', 'plugin' => 'proba']]],
            ['id' => 'aaaaaaaaaaaaaaaaaaaaaaaaaaaa0004', 'stations' => [['typeKey' => 'list:ld.ordo.workspace/chef', 'plugin' => 'ordo']]],
            ['id' => 'aaaaaaaaaaaaaaaaaaaaaaaaaaaa0005', 'stations' => []],
        ]);
        static::assertSame([self::SERVICE_WS => 'any', self::PROD_WS => 'visited', self::ART_WS => 'visited', 'aaaaaaaaaaaaaaaaaaaaaaaaaaaa0004' => 'any',
            'aaaaaaaaaaaaaaaaaaaaaaaaaaaa0005' => 'visited'], $result);
    }

    public function testToolboxOnlyOnDalRoutes(): void
    {
        static::assertSame(true, ToolboxSubscriber::applies('api.ld_ordo_position.search'));
        static::assertSame(true, ToolboxSubscriber::applies('api.ld_ordo_task.search'));
        static::assertSame(false, ToolboxSubscriber::applies('api.action.ld-ordo.order.path'));
        static::assertSame(false, ToolboxSubscriber::applies(null));
    }

    // ----------------------------------------------------------------------------------------------------------------------------
    // MoveService mit Testdoubles (ohne Datenbank)

    private static function ready(): void
    {
        if (!class_exists(Connection::class) || !class_exists(Context::class)) {
            self::markTestSkipped('Shopware fehlt');
        }
    }

    private static function station(string $id, string $name, string $typeKey, string $plugin, ?string $section): array
    {
        return ['id' => $id, 'name' => $name, 'typeKey' => $typeKey, 'plugin' => $plugin, 'kind' => 'flow', 'position' => 1, 'config' => [],
            'available' => true, 'acceptsMove' => true, 'typeSection' => $section];
    }

    /** Kundenservice (S1), Produktion (P1, P2), Datenprüfung (A1); der Benutzer bearbeitet nur `$edit` mit `$scope`. */
    private static function service(string $edit, string $scope, array $history, string $state = 'in_production', array $steps = []): array
    {
        $source = new AdminApiSource(self::USER);
        $source->setPermissions(['ld_ordo.move']);
        $context = new Context($source);
        $workspaces = [
            ['id' => self::SERVICE_WS, 'name' => 'Kundenservice', 'position' => 1, 'stationIds' => [self::S1], 'moveToAll' => true, 'moveDefaultTarget' => true, 'fetchScope' => 'any'],
            ['id' => self::PROD_WS, 'name' => 'Produktion', 'position' => 2, 'stationIds' => [self::P1, self::P2], 'moveToAll' => false, 'moveDefaultTarget' => false, 'fetchScope' => 'visited'],
            ['id' => self::ART_WS, 'name' => 'Datenprüfung', 'position' => 3, 'stationIds' => [self::A1], 'moveToAll' => false, 'moveDefaultTarget' => false, 'fetchScope' => 'visited'],
        ];
        foreach ($workspaces as &$workspace) {
            if ($workspace['id'] === $edit) {
                $workspace['fetchScope'] = $scope;
            }
        }
        unset($workspace);
        $stations = [
            self::station(self::S1, 'Klärung', 'list:ld.ordo.workspace/service', 'ordo', 'service'),
            self::station(self::P1, 'Mimaki A', 'opus.station', 'opus', 'production'),
            self::station(self::P2, 'Mimaki B', 'opus.station', 'opus', 'production'),
            self::station(self::A1, 'Prüfen', 'proba.check', 'proba', 'artwork'),
        ];
        $byId = array_column($workspaces, null, 'id');
        $path = ['current' => 'opus:1', 'offPath' => ['active' => false], 'steps' => $steps ?: [
            ['key' => 'proba:check', 'section' => 'artwork', 'plugin' => 'proba', 'state' => 'done', 'stationIds' => [self::A1], 'alternatives' => []],
            ['key' => 'opus:1', 'section' => 'production', 'plugin' => 'opus', 'state' => 'current', 'stationIds' => [self::P1], 'alternatives' => []],
        ]];
        $position = ['positionId' => self::POS, 'state' => $state, 'holdByMoveId' => null, 'openArtworkRequest' => false, 'offPath' => false];
        $loaded = ['orderId' => self::ORDER, 'positions' => [self::POS => ['position' => $position, 'path' => $path]], 'move' => ['blocks' => [], 'warnings' => [], 'sections' => []]];
        $tasks = (new \ReflectionClass(MoveToolboxTasks::class))->newInstanceWithoutConstructor();
        $moves = (new \ReflectionClass(MoveService::class))->newInstanceWithoutConstructor();
        $set = function (array $values) use ($moves): void {
            foreach ($values as $name => $value) {
                (function () use ($name, $value): void {
                    $this->{$name} = $value;
                })->bindTo($moves, MoveService::class)();
            }
        };
        $set([
            'tasks' => $tasks, 'logger' => new NullLogger(), 'locales' => [$context->getLanguageId() => 'de-DE'],
            'base' => ['context' => $context, 'chef' => false, 'editor' => false, 'workspaces' => $workspaces, 'workspacesById' => $byId,
                'editWorkspaces' => [$byId[$edit]], 'stations' => $stations, 'stationsById' => array_column($stations, null, 'id'), 'rules' => [],
                'waiting' => array_fill_keys([self::S1, self::P1, self::P2, self::A1], 0)],
            'reading' => ['loads' => [self::ORDER => $loaded], 'orderOf' => [self::POS => self::ORDER], 'reasons' => [], 'history' => [self::POS => $history]],
        ]);

        return [$moves, $loaded, $context];
    }

    private static function call(object $object, string $method, mixed ...$args): mixed
    {
        return (new \ReflectionMethod($object, $method))->invoke($object, ...$args);
    }

    public function testFetchTargetsOnlyOwnStations(): void
    {
        self::ready();
        [$moves, $loaded, $context] = self::service(self::SERVICE_WS, 'any', []);
        $computed = self::call($moves, 'compute', self::POS, $loaded, null, $context);
        static::assertSame('fetch', $computed['mode']);
        $ids = [];
        foreach ($computed['targets']['groups'] as $group) {
            array_push($ids, ...array_column($group['targets'], 'stationId'));
        }
        static::assertSame([self::S1], $ids, 'nur die eigenen Stationen des holenden Arbeitsplatzes');
        static::assertSame(['workspaceId' => self::PROD_WS, 'workspaceName' => 'Produktion', 'stationId' => self::P1, 'stationName' => 'Mimaki A'], $computed['source'],
            'Absender bleibt die aktuelle Station');
        static::assertSame(null, MoveRules::find($computed['targets'], self::P2), 'fremde Station → POST /move lehnt mit 403 ab');
        static::assertSame([self::SERVICE_WS], array_column($computed['sources'], 'id'), 'Gründe des holenden Arbeitsplatzes');
    }

    public function testFetchVisitedNeedsHistory(): void
    {
        self::ready();
        [$moves, $loaded, $context] = self::service(self::SERVICE_WS, 'visited', []);
        $computed = self::call($moves, 'compute', self::POS, $loaded, null, $context);
        static::assertSame(false, $computed['targets']['movable'], 'nie beim Kundenservice gewesen');
        static::assertSame('no_source', $computed['targets']['reason']['code']);
        [$moves, $loaded, $context] = self::service(self::SERVICE_WS, 'visited', [['fromStationId' => self::S1, 'toStationId' => self::P1, 'state' => 'closed']]);
        static::assertSame('fetch', self::call($moves, 'compute', self::POS, $loaded, null, $context)['mode'], 'vom Kundenservice hierher verschoben');
        [$moves, $loaded, $context] = self::service(self::ART_WS, 'visited', []);
        static::assertSame('fetch', self::call($moves, 'compute', self::POS, $loaded, null, $context)['mode'], 'Datenprüfung: erledigter Schritt im Weg');
        [$moves, $loaded, $context] = self::service(self::ART_WS, 'none', []);
        static::assertSame(false, self::call($moves, 'compute', self::POS, $loaded, null, $context)['targets']['movable'], 'none');
    }

    public function testFetchBlockedForCustomerRequest(): void
    {
        self::ready();
        [$moves, $loaded, $context] = self::service(self::SERVICE_WS, 'any', [], 'awaiting_artwork');
        $computed = self::call($moves, 'compute', self::POS, $loaded, null, $context);
        static::assertSame(false, $computed['targets']['movable']);
        static::assertSame('fetch_customer', $computed['targets']['reason']['code']);
    }

    public function testToolboxOfFields(): void
    {
        self::ready();
        [$moves, $loaded, $context] = self::service(self::PROD_WS, 'visited', []);
        $box = $moves->toolboxOf($loaded, $context)[self::POS];
        static::assertSame(['mode' => 'move', 'text' => 'Verschieben', 'reason' => null], $box['moveButton'], 'liegt an der eigenen Station');
        static::assertSame(true, $box['returnButton']['enabled']);
        static::assertSame(['stationId' => self::A1, 'stationName' => 'Prüfen', 'workspaceName' => 'Datenprüfung', 'via' => 'path'], $box['returnButton']['target']);
        static::assertSame('Zurückgeben', $box['returnButton']['text']);
        static::assertSame(true, $box['canMove'], 'canMove unverändert');

        [$moves, $loaded, $context] = self::service(self::SERVICE_WS, 'any', []);
        $box = $moves->toolboxOf($loaded, $context)[self::POS];
        static::assertSame(['mode' => 'fetch', 'text' => 'Zu mir holen', 'reason' => null], $box['moveButton']);
        static::assertSame(false, $box['returnButton']['enabled']);
        static::assertSame('Liegt gerade bei Produktion, Mimaki A. Verschieben kann nur, wer dort arbeitet.', $box['returnButton']['reason']);
        static::assertSame(false, $box['canMove'], 'canMove unverändert (ohne Quelle false)');

        [$moves, $loaded, $context] = self::service(self::SERVICE_WS, 'none', []);
        $box = $moves->toolboxOf($loaded, $context)[self::POS];
        static::assertSame(['mode' => 'none', 'text' => 'Verschieben', 'reason' => 'Liegt gerade bei Produktion, Mimaki A. Verschieben kann nur, wer dort arbeitet.'], $box['moveButton']);

        [$moves, $loaded, $context] = self::service(self::PROD_WS, 'visited', [], 'shipped');
        $box = $moves->toolboxOf($loaded, $context)[self::POS];
        static::assertSame('Schon versendet. Ändern geht nur über eine Reklamation.', $box['moveButton']['reason']);
        static::assertSame('Schon versendet. Ändern geht nur über eine Reklamation.', $box['returnButton']['reason']);

        // ohne Recht: none, ohne Weg
        $plain = new Context(new AdminApiSource(self::USER));
        $box = $moves->toolboxOf($loaded, $plain)[self::POS];
        static::assertSame('none', $box['moveButton']['mode']);
        static::assertSame(false, $box['canMove']);
    }

    public function testReturnRouteRefuses(): void
    {
        self::ready();
        // kein Ziel: erster Schritt, nichts erledigt
        [$moves, , $context] = self::service(self::PROD_WS, 'visited', [], 'in_production', [
            ['key' => 'opus:1', 'section' => 'production', 'plugin' => 'opus', 'state' => 'current', 'stationIds' => [self::P1], 'alternatives' => []],
        ]);
        try {
            $moves->returnPosition(self::POS, [], $context);
            static::assertSame('Ausnahme', 'keine');
        } catch (\DomainException $e) {
            static::assertSame('Kam nicht von einer anderen Station.', $e->getMessage());
        }
        // liegt woanders (nur holen erlaubt): 403
        [$moves, , $context] = self::service(self::SERVICE_WS, 'any', []);
        try {
            $moves->returnPosition(self::POS, [], $context);
            static::assertSame('Ausnahme', 'keine');
        } catch (MissingPrivilegeException) {
            static::assertSame(true, true);
        }
        // ohne Recht: 403
        try {
            $moves->returnPosition(self::POS, [], new Context(new AdminApiSource(self::USER)));
            static::assertSame('Ausnahme', 'keine');
        } catch (MissingPrivilegeException) {
            static::assertSame(true, true);
        }
    }

    public function testFetchWarningFromRecordedWork(): void
    {
        self::ready();
        [$moves, , $context] = self::service(self::SERVICE_WS, 'any', []);
        $connection = (new \ReflectionClass(MoveToolboxConnection::class))->newInstanceWithoutConstructor();
        (function () use ($connection): void {
            $this->connection = $connection;
        })->bindTo($moves, MoveService::class)();
        $source = ['workspaceName' => 'Produktion', 'stationName' => 'Mimaki A'];
        $connection->work = json_encode(['event' => 'opus.step.started', 'plugin' => 'opus', 'by' => 'Sepp', 'at' => '2026-12-25T09:00:00+00:00']);
        static::assertSame('Daran wird gerade gearbeitet: Mimaki A, Sepp. Trotzdem zu dir holen?', self::call($moves, 'fetchWarning', self::POS, $source, $context));
        $connection->work = json_encode(['event' => 'opus.step.started', 'plugin' => 'opus', 'by' => null]);
        static::assertSame('Daran wird gerade gearbeitet: Mimaki A. Trotzdem zu dir holen?', self::call($moves, 'fetchWarning', self::POS, $source, $context));
        $connection->work = json_encode(['event' => 'opus.step.finished', 'plugin' => 'opus', 'by' => 'Sepp']);
        static::assertSame(null, self::call($moves, 'fetchWarning', self::POS, $source, $context), 'Schritt erledigt: niemand arbeitet daran');
        $connection->work = null;
        static::assertSame(null, self::call($moves, 'fetchWarning', self::POS, $source, $context));
    }
}

if (class_exists(Connection::class)) {
    /** Aufgaben: keine offene Kundenfreigabe */
    class MoveToolboxTasks extends TaskService
    {
        public function openOfPosition(string $type, string $positionId): ?array
        {
            return null;
        }
    }

    /** Antwortet nur auf `work_started` */
    class MoveToolboxConnection extends Connection
    {
        public ?string $work = null;

        public function fetchOne(string $query, array $params = [], array $types = []): mixed
        {
            return str_contains($query, '`work_started`') ? ($this->work ?? null) : false;
        }
    }
}
