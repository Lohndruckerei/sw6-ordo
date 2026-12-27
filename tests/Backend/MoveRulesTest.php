<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Core\Ordo\Move\MoveDefaults;
use Lohndruckerei\Ordo\Core\Ordo\Move\MoveRules;
use Lohndruckerei\Ordo\Core\Ordo\Path\PathRules;
use Lohndruckerei\Ordo\Core\Ordo\Path\PositionPathCollectEvent;
use Lohndruckerei\Ordo\Core\Ordo\Path\PositionPathExecuteEvent;
use Lohndruckerei\Ordo\Core\Ordo\Station\StationTypesCollectEvent;
use PHPUnit\Framework\TestCase;

/**
 * „Verschieben“ (Vertrag 1.52, admin-api.md 5.34): Regeln und Scopes, Quelle, Abschnitt einer Station, Gruppen, jede Sicherung
 * aus 5.34.5, Ausführungsart (5.34.6), Vorgaben der Migration und die Ergänzungen der Partner-Ereignisse (5.34.10).
 */
class MoveRulesTest extends TestCase
{
    private const POS = '0196000000007000800000000000a001';

    // Arbeitsplätze
    private const W_SERVICE = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaa0001';
    private const W_ARTWORK = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaa0002';
    private const W_PROD = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaa0003';
    private const W_SHIP = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaa0004';
    private const W_ACC = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaa0005';

    // Stationen
    private const S_SERVICE = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbb0001';
    private const S_CHECK = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbb0002';
    private const S_RIP = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbb0003';
    private const S_MIMAKI_A = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbb0004';
    private const S_MIMAKI_B = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbb0005';
    private const S_LAMINATE = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbb0006';
    private const S_PACK = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbb0007';
    private const S_PECUNIA = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbb0008';
    private const S_SUPPLIER = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbb0009';
    private const S_STATS = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbb0010';

    private function position(array $extra = []): array
    {
        return $extra + [
            'positionId' => self::POS, 'lineItemId' => 'li', 'state' => 'in_production', 'heldFrom' => null, 'holdReason' => null,
            'target' => 'internal', 'supplierId' => null, 'supplierName' => null, 'goodsIn' => null, 'stockCheck' => null,
            'isStock' => false, 'offPath' => false, 'offPathInfo' => null, 'openArtworkRequest' => false, 'holdByMoveId' => null,
        ];
    }

    /** Weg: Intake (done) → Prüfen (done) → RIP (done) → Druck an Mimaki A (current, Alternative B) → Laminieren → Verpacken */
    private function path(array $position = null): array
    {
        $position ??= $this->position();

        return PathRules::compose($position, [
            'artwork' => [['plugin' => 'proba', 'key' => 'proba:check', 'label' => 'Prüfen', 'state' => 'done', 'stationIds' => [self::S_CHECK]]],
            'production' => [
                ['plugin' => 'opus', 'key' => 'opus:1', 'label' => 'RIP', 'state' => 'done', 'stationIds' => [self::S_RIP]],
                ['plugin' => 'opus', 'key' => 'opus:2', 'label' => 'Druck', 'state' => 'current', 'stationIds' => [self::S_MIMAKI_A], 'alternatives' => [self::S_MIMAKI_B]],
                ['plugin' => 'opus', 'key' => 'opus:3', 'label' => 'Laminieren', 'state' => 'planned', 'stationIds' => [self::S_LAMINATE]],
            ],
            'shipping' => [['plugin' => 'opus', 'key' => 'opus:4', 'label' => 'Verpacken', 'state' => 'planned', 'stationIds' => [self::S_PACK]]],
        ]);
    }

    private function stations(): array
    {
        $station = static fn (string $id, string $name, string $type, string $plugin, ?string $section, bool $accepts = true, string $kind = 'flow', int $pos = 0): array => [
            'id' => $id, 'name' => $name, 'typeKey' => $type, 'plugin' => $plugin, 'kind' => $kind, 'position' => $pos,
            'available' => true, 'acceptsMove' => $accepts, 'typeSection' => $section,
        ];

        return [
            $station(self::S_SERVICE, 'Kundenservice', 'list:ld.ordo.workspace/service', 'ordo', 'service', true, 'flow', 1),
            $station(self::S_CHECK, 'Prüfen', 'proba.check', 'proba', 'artwork', true, 'flow', 2),
            $station(self::S_RIP, 'RIP', 'opus.station', 'opus', 'production', true, 'flow', 3),
            $station(self::S_MIMAKI_A, 'Mimaki A', 'opus.station', 'opus', 'production', true, 'flow', 4),
            $station(self::S_MIMAKI_B, 'Mimaki B', 'opus.station', 'opus', 'production', true, 'flow', 5),
            $station(self::S_LAMINATE, 'Laminator', 'opus.station', 'opus', 'production', true, 'flow', 6),
            $station(self::S_PACK, 'Verpackung', 'opus.station', 'opus', 'production', true, 'flow', 7),
            $station(self::S_PECUNIA, 'Zahlungen', 'pecunia.payments', 'pecunia', null, true, 'flow', 8),
            $station(self::S_SUPPLIER, 'Comdatek', 'ordo.supplier', 'ordo', 'sourcing', true, 'flow', 9),
            $station(self::S_STATS, 'Statistik', 'ordo.statistics', 'ordo', null, false, 'overview', 10),
        ];
    }

    private function workspaces(): array
    {
        return [
            ['id' => self::W_SERVICE, 'name' => 'Kundenservice', 'position' => 1, 'stationIds' => [self::S_SERVICE, self::S_SUPPLIER], 'moveToAll' => true],
            ['id' => self::W_ARTWORK, 'name' => 'Datenprüfung', 'position' => 2, 'stationIds' => [self::S_CHECK], 'moveToAll' => false],
            ['id' => self::W_PROD, 'name' => 'Produktion', 'position' => 3, 'stationIds' => [self::S_RIP, self::S_MIMAKI_A, self::S_MIMAKI_B, self::S_LAMINATE], 'moveToAll' => false],
            ['id' => self::W_SHIP, 'name' => 'Logistik', 'position' => 4, 'stationIds' => [self::S_PACK], 'moveToAll' => false],
            ['id' => self::W_ACC, 'name' => 'Buchhaltung', 'position' => 5, 'stationIds' => [self::S_PECUNIA, self::S_STATS], 'moveToAll' => false],
        ];
    }

    private function rules(): array
    {
        return [
            ['fromWorkspaceId' => self::W_ARTWORK, 'toWorkspaceId' => self::W_SERVICE, 'scope' => 'all', 'stationIds' => null],
            ['fromWorkspaceId' => self::W_ARTWORK, 'toWorkspaceId' => self::W_PROD, 'scope' => 'path', 'stationIds' => null],
            ['fromWorkspaceId' => self::W_PROD, 'toWorkspaceId' => self::W_SERVICE, 'scope' => 'all', 'stationIds' => null],
            ['fromWorkspaceId' => self::W_PROD, 'toWorkspaceId' => self::W_ARTWORK, 'scope' => 'all', 'stationIds' => null],
            ['fromWorkspaceId' => self::W_PROD, 'toWorkspaceId' => self::W_SHIP, 'scope' => 'all', 'stationIds' => null],
            ['fromWorkspaceId' => self::W_SHIP, 'toWorkspaceId' => self::W_PROD, 'scope' => 'stations', 'stationIds' => [self::S_LAMINATE]],
        ];
    }

    private function ctx(array $extra = []): array
    {
        return $extra + ['editor' => false, 'paymentCleared' => true, 'openApproval' => false, 'blocks' => [], 'warnings' => [], 'sections' => [], 'waiting' => []];
    }

    private function targetsFor(string $workspace, array $position = null, array $ctx = [], bool $chef = false): array
    {
        $position ??= $this->position();
        $path = $this->path($position);
        $byId = array_column($this->workspaces(), null, 'id');
        $sources = MoveRules::sources(PathRules::currentStep($path)['stationIds'] ?? [], [$byId[$workspace]], null, $chef, $this->workspaces());
        $allowed = MoveRules::allowed($sources, $this->workspaces(), $this->rules(), MoveRules::nextStepStations($path), $chef);

        return MoveRules::targets($position, $path, $this->stations(), $allowed, $byId, $this->ctx($ctx));
    }

    /** @return array<string, array<string, mixed>> Station-ID => Ziel */
    private static function flat(array $targets): array
    {
        $result = [];
        foreach ($targets['groups'] as $group) {
            foreach ($group['targets'] as $target) {
                $result[$target['stationId']] = $target + ['group' => $group['key']];
            }
        }

        return $result;
    }

    public function testProductionTargetsAndGroups(): void
    {
        $targets = $this->targetsFor(self::W_PROD);
        static::assertSame(true, $targets['movable']);
        $flat = self::flat($targets);
        static::assertSame(false, isset($flat[self::S_MIMAKI_A]), 'aktuelle Station ist nie Ziel');
        static::assertSame(false, isset($flat[self::S_PECUNIA]), 'Buchhaltung erlaubt keine Regel (Abnahme: Sepp sieht sie nicht)');
        static::assertSame(false, isset($flat[self::S_STATS]), 'Übersichten sind kein Ziel');
        static::assertSame('same', $flat[self::S_MIMAKI_B]['group']);
        static::assertSame('back', $flat[self::S_RIP]['group']);
        static::assertSame('back', $flat[self::S_CHECK]['group'], 'früherer Schritt in der Datenprüfung');
        static::assertSame('back', $flat[self::S_SERVICE]['group'], 'früherer Abschnitt');
        static::assertSame('handover', $flat[self::S_PACK]['group']);
        static::assertSame('handover', $flat[self::S_LAMINATE]['group'], 'späterer Schritt im selben Abschnitt');
        static::assertSame(['back', 'same', 'handover'], array_column($targets['groups'], 'key'));
    }

    public function testExecutionKinds(): void
    {
        $flat = self::flat($this->targetsFor(self::W_PROD));
        static::assertSame(MoveRules::KIND_MOVE, $flat[self::S_MIMAKI_B]['execution']);
        static::assertSame(MoveRules::KIND_MOVE, $flat[self::S_LAMINATE]['execution']);
        static::assertSame(MoveRules::KIND_BACK, $flat[self::S_RIP]['execution']);
        static::assertSame(MoveRules::KIND_ARTWORK, $flat[self::S_CHECK]['execution']);
        static::assertSame(MoveRules::KIND_SERVICE, $flat[self::S_SERVICE]['execution']);
        // Verpackung: Opus meldet sie als shipping, sonst wäre sie production (Weg) – hier über den Weg: Schritt im Abschnitt shipping
        static::assertSame('shipping', $flat[self::S_PACK]['section']);
        static::assertSame(MoveRules::KIND_RELOCATE, $flat[self::S_PACK]['execution']);
        // 1.53.6: Hinweis mit dem Stationsnamen, aus der Produktion
        static::assertSame(['de-DE' => 'Kommt direkt an „Prüfen“. Die Produktion wartet so lange.', 'en-GB' => 'Goes straight to “Prüfen”. Production waits until then.'],
            $flat[self::S_CHECK]['hint']);
    }

    public function testSectionOrder(): void
    {
        $path = $this->path();
        static::assertSame('artwork', MoveRules::section(self::S_CHECK, $path, [], 'production'), 'Weg vor Typ');
        static::assertSame('shipping', MoveRules::section(self::S_MIMAKI_B, null, [self::S_MIMAKI_B => 'shipping'], 'production'), 'setStationSection vor Typ');
        static::assertSame('production', MoveRules::section(self::S_MIMAKI_B, $path, [], 'production'), 'Typ');
        static::assertSame(null, MoveRules::section(self::S_PECUNIA, $path, [], null));
        static::assertSame(null, MoveRules::section(self::S_PECUNIA, $path, [], 'unsinn'));
    }

    public function testScopes(): void
    {
        $byId = array_column($this->workspaces(), null, 'id');
        // path: Datenprüfung → Produktion nur die Station des nächsten offenen Schritts
        $allowed = MoveRules::allowed([$byId[self::W_ARTWORK]], $this->workspaces(), $this->rules(), [self::S_RIP], false);
        static::assertSame(self::W_PROD, $allowed[self::S_RIP] ?? null);
        static::assertSame(false, isset($allowed[self::S_MIMAKI_A]));
        static::assertSame(self::W_SERVICE, $allowed[self::S_SERVICE]);
        static::assertSame(self::W_ARTWORK, $allowed[self::S_CHECK], 'eigene Stationen ohne Zeile');
        // path ohne passende Station im Ziel: nichts
        $none = MoveRules::allowed([$byId[self::W_ARTWORK]], $this->workspaces(), $this->rules(), [self::S_PACK], false);
        static::assertSame(false, isset($none[self::S_PACK]));
        // stations: Logistik → Produktion nur Laminator
        $ship = MoveRules::allowed([$byId[self::W_SHIP]], $this->workspaces(), $this->rules(), [], false);
        static::assertSame([self::S_PACK, self::S_LAMINATE], array_keys($ship));
        // moveToAll: Kundenservice überall hin, auch Buchhaltung
        $service = MoveRules::allowed([$byId[self::W_SERVICE]], $this->workspaces(), [], [], false);
        static::assertSame(self::W_ACC, $service[self::S_PECUNIA]);
        // Chef: alle
        static::assertSame(10, \count(MoveRules::allowed([], $this->workspaces(), [], [], true)));
        // neue Station im Arbeitsplatz ist sofort Ziel einer Regel `all`
        $workspaces = $this->workspaces();
        $workspaces[3]['stationIds'][] = 'cccccccccccccccccccccccccccc0001';
        static::assertSame(self::W_SHIP, MoveRules::allowed([$byId[self::W_PROD]], $workspaces, $this->rules(), [], false)['cccccccccccccccccccccccccccc0001'] ?? null);
    }

    public function testSources(): void
    {
        $ws = $this->workspaces();
        static::assertSame([self::W_PROD], array_column(MoveRules::sources([self::S_MIMAKI_A], $ws, null, false, $ws), 'id'));
        static::assertSame([], MoveRules::sources([self::S_MIMAKI_A], [$ws[0], $ws[1]], null, false, $ws), 'nicht bearbeitbar → keine Quelle');
        $double = $ws;
        $double[0]['stationIds'][] = self::S_MIMAKI_A;
        static::assertSame([self::W_SERVICE, self::W_PROD], array_column(MoveRules::sources([self::S_MIMAKI_A], $double, null, false, $double), 'id'), 'Vereinigung');
        static::assertSame([self::W_PROD], array_column(MoveRules::sources([self::S_MIMAKI_A], $double, self::W_PROD, false, $double), 'id'), 'geöffneter Arbeitsplatz');
        static::assertSame([self::W_ACC], array_column(MoveRules::sources([self::S_MIMAKI_A], [], self::W_ACC, true, $ws), 'id'), 'Chef wählt frei');
        static::assertSame([self::W_ACC], array_column(MoveRules::orderSources($ws, self::W_ACC), 'id'));
        static::assertSame(5, \count(MoveRules::orderSources($ws, null)));
    }

    /**
     * 1.53.5 `canMove` (Befund 25.12., Akte 2610107): Position an RIP (Produktion). Heiner (Kundenservice) und Lisa (Logistik) haben
     * `ld_ordo.move`, aber keinen Arbeitsplatz mit RIP → kein „Verschieben“; Produktion ja, Chef immer; ohne Recht nie.
     */
    public function testCanMove(): void
    {
        $ws = array_column($this->workspaces(), null, 'id');
        $path = PathRules::compose($this->position(), [
            'production' => [['plugin' => 'opus', 'key' => 'opus:1', 'label' => 'RIP', 'state' => 'current', 'stationIds' => [self::S_RIP]]],
        ]);
        $current = PathRules::currentStep($path)['stationIds'];
        static::assertSame([self::S_RIP], $current);
        static::assertSame(false, MoveRules::canMove($current, [$ws[self::W_SERVICE]], false, true), 'test-hs (Kundenservice)');
        static::assertSame(false, MoveRules::canMove($current, [$ws[self::W_SHIP]], false, true), 'test-lv (Logistik)');
        static::assertSame(true, MoveRules::canMove($current, [], true, true), 'test-ch (Chef, ohne eigenen Arbeitsplatz)');
        static::assertSame(true, MoveRules::canMove($current, [$ws[self::W_SERVICE], $ws[self::W_PROD]], false, true), 'Produktion bearbeitbar');
        static::assertSame(false, MoveRules::canMove($current, [$ws[self::W_PROD]], false, false), 'ohne ld_ordo.move');
        static::assertSame(false, MoveRules::canMove([], [$ws[self::W_PROD]], false, true), 'an keiner Station');
        // gleiche Regel wie move-targets: canMove ⇔ sources() nicht leer bzw. Chef
        foreach ($ws as $id => $workspace) {
            static::assertSame(MoveRules::sources($current, [$workspace], null, false, $this->workspaces()) !== [], MoveRules::canMove($current, [$workspace], false, true), $id);
        }
    }

    public function testShippedNotMovable(): void
    {
        foreach (['shipped', 'delivered', 'cancelled'] as $state) {
            $targets = $this->targetsFor(self::W_PROD, $this->position(['state' => $state]));
            static::assertSame(false, $targets['movable'], $state);
            static::assertSame('shipped', $targets['reason']['code']);
            static::assertSame([], $targets['groups']);
        }
    }

    public function testArtworkNotReleased(): void
    {
        $position = $this->position(['state' => 'artwork_check']);
        $flat = self::flat($this->targetsFor(self::W_SERVICE, $position, [], true));
        static::assertSame('artwork_not_released', $flat[self::S_LAMINATE]['blocked']['code']);
        static::assertSame('Erst nach der Datenfreigabe.', $flat[self::S_LAMINATE]['blocked']['text']);
        static::assertSame(true, $flat[self::S_CHECK]['enabled'] ?? true, 'Datenprüfung bleibt erlaubt');
        // offene Kundenfreigabe in Proba zählt als fehlend
        $open = self::flat($this->targetsFor(self::W_PROD, null, ['openApproval' => true]));
        static::assertSame('artwork_not_released', $open[self::S_PACK]['blocked']['code']);
        static::assertSame(true, $open[self::S_MIMAKI_B]['enabled'], 'dieselbe Arbeit nie gesperrt');
    }

    public function testPaymentOpen(): void
    {
        $laminator = $this->stations()[5];
        $ctx = $this->ctx(['paymentCleared' => false]);
        // Daten geprüft, Zahlung offen (Vorkasse): Produktion und Logistik gesperrt, Kundenservice frei
        $waiting = $this->position(['state' => 'awaiting_payment']);
        static::assertSame('payment_open', MoveRules::blocked($waiting, $laminator, 'production', MoveRules::KIND_RELOCATE, false, $ctx)['code']);
        static::assertSame('Erst wenn die Zahlung geklärt ist.', MoveRules::blocked($waiting, $laminator, 'shipping', MoveRules::KIND_RELOCATE, false, $ctx)['text']);
        static::assertSame(null, MoveRules::blocked($waiting, $laminator, 'service', MoveRules::KIND_SERVICE, false, $ctx));
        static::assertSame(null, MoveRules::blocked($waiting, $laminator, 'production', MoveRules::KIND_RELOCATE, false, $this->ctx()), 'Tor frei');
        // hinter dem Tor hat die Position die Prüfung schon passiert
        static::assertSame(null, MoveRules::blocked($this->position(['state' => 'released']), $laminator, 'production', MoveRules::KIND_RELOCATE, false, $ctx));
        // vor der Datenprüfung greift zuerst die Datenfreigabe
        static::assertSame('artwork_not_released', MoveRules::blocked($this->position(['state' => 'artwork_check']), $laminator, 'production', MoveRules::KIND_RELOCATE, false, $ctx)['code']);
    }

    /** 1.53.3: Lieferanten-Stationen sind für keine Rolle mehr Ziel; `_rerouted` merkt sie für die Ablehnung in `POST /move`. */
    public function testRerouteMissingForEveryRole(): void
    {
        $chef = $this->targetsFor(self::W_PROD, null, [], true);
        static::assertSame(false, isset(self::flat($chef)[self::S_SUPPLIER]));
        static::assertSame([self::S_SUPPLIER], $chef['_rerouted']);
        $editor = $this->targetsFor(self::W_PROD, null, ['editor' => true], true);
        static::assertSame(false, isset(self::flat($editor)[self::S_SUPPLIER]), 'auch mit „Aufträge bearbeiten“');
        static::assertSame(null, MoveRules::find($editor, self::S_SUPPLIER));
        static::assertSame([self::S_SUPPLIER], MoveRules::combine([$chef, $editor])['_rerouted']);
        // die Sicherung selbst bleibt (Regel für andere Aufrufer)
        static::assertSame('reroute_privilege', MoveRules::blocked($this->position(), $this->stations()[8], 'sourcing', MoveRules::KIND_REROUTE, false, $this->ctx())['code']);
    }

    /**
     * 1.53.3 `more`: Weg und Alternativen direkt, je anderem Arbeitsplatz genau ein Einstieg, der Rest eingeklappt (auch gesperrt).
     * Zusätzlich zum Grundbestand: Schneidplotter (Produktion, nicht im Weg), zwei weitere Kundenservice-Stationen (eine nimmt nichts
     * an, steht aber vorn) und eine zweite Logistik-Station.
     */
    public function testMoreDirectPathAlternativesAndOneEntryPerWorkspace(): void
    {
        $plot = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbb0011';
        $refuse = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbb0012';
        $service2 = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbb0013';
        $ship2 = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbb0014';
        $extra = static fn (string $id, string $name, string $type, string $plugin, ?string $section, bool $accepts): array => [
            'id' => $id, 'name' => $name, 'typeKey' => $type, 'plugin' => $plugin, 'kind' => 'flow', 'position' => 20,
            'available' => true, 'acceptsMove' => $accepts, 'typeSection' => $section,
        ];
        $stations = array_merge($this->stations(), [
            $extra($plot, 'Schneidplotter', 'opus.station', 'opus', 'production', true),
            $extra($refuse, 'Angebote', 'list:x', 'ordo', 'service', false),
            $extra($service2, 'Reklamationen', 'list:y', 'ordo', 'service', true),
            $extra($ship2, 'Abholung', 'opus.station', 'opus', 'shipping', true),
        ]);
        $workspaces = $this->workspaces();
        $workspaces[0]['stationIds'] = [$refuse, self::S_SUPPLIER, self::S_SERVICE, $service2];
        $workspaces[2]['stationIds'][] = $plot;
        $workspaces[3]['stationIds'] = [$ship2, self::S_PACK];
        $byId = array_column($workspaces, null, 'id');
        $path = $this->path();
        $allowed = MoveRules::allowed([$byId[self::W_PROD]], $workspaces, $this->rules(), MoveRules::nextStepStations($path), false);
        $result = MoveRules::targets($this->position(), $path, $stations, $allowed, $byId, $this->ctx([
            'blocks' => [self::S_LAMINATE => ['code' => 'owner:material', 'text' => 'Material passt nicht.']],
        ]));
        $flat = self::flat($result);

        static::assertSame(false, isset($flat[self::S_SUPPLIER]), 'reroute fehlt');
        // Weg (frühere und kommende Schritte), auch gesperrt
        static::assertSame(false, $flat[self::S_RIP]['more']);
        static::assertSame(false, $flat[self::S_CHECK]['more']);
        static::assertSame(false, $flat[self::S_LAMINATE]['more'], 'gesperrt, aber im Weg');
        static::assertSame(false, $flat[self::S_PACK]['more'], 'Logistik: Wegstation ist der Einstieg');
        // Alternative
        static::assertSame(false, $flat[self::S_MIMAKI_B]['more']);
        // je Arbeitsplatz genau ein Einstieg: Kundenservice ohne Wegstation → erste freie in der Reihenfolge des Arbeitsplatzes
        static::assertSame(false, $flat[self::S_SERVICE]['more']);
        static::assertSame(true, $flat[$refuse]['more'], 'nimmt nichts an, auch wenn sie vorn steht');
        static::assertSame(true, $flat[$service2]['more']);
        $perWorkspace = [];
        foreach ($flat as $target) {
            if ($target['workspaceId'] !== self::W_PROD && !$target['more']) {
                $perWorkspace[$target['workspaceId']] = ($perWorkspace[$target['workspaceId']] ?? 0) + 1;
            }
        }
        static::assertSame([self::W_SERVICE => 1, self::W_ARTWORK => 1, self::W_SHIP => 1], $perWorkspace);
        // Rest: eigener Arbeitsplatz ohne Weg, zweite Logistik-Station
        static::assertSame(true, $flat[$plot]['more'], 'Schneidplotter braucht der Auftrag nicht');
        static::assertSame(true, $flat[$ship2]['more']);
        // jedes Ziel hat das Feld
        static::assertSame([], array_values(array_filter($flat, static fn (array $target): bool => !\is_bool($target['more'] ?? null))));
    }

    /** markMore: ohne freie Station wird die erste annehmende (gesperrt aus Gründen der Position) Einstieg; Bestellebene nimmt Wege. */
    public function testMoreEntryFallbackAndCombineAndOrderLevel(): void
    {
        $workspaces = [self::W_SERVICE => ['id' => self::W_SERVICE, 'stationIds' => ['s1', 's2', 's3']]];
        $target = static fn (string $id, bool $enabled, ?string $code = null): array => ['stationId' => $id, 'workspaceId' => self::W_SERVICE,
            'enabled' => $enabled] + ($code !== null ? ['blocked' => ['code' => $code, 'text' => '']] : []);
        $result = ['movable' => true, 'groups' => [['key' => 'handover', 'targets' => [
            $target('s1', false, 'owner:not_accepted'), $target('s2', false, 'payment_open'), $target('s3', false, 'payment_open')]]]];
        $more = array_column(MoveRules::markMore($result, [], $workspaces)['groups'][0]['targets'], 'more', 'stationId');
        static::assertSame(['s1' => true, 's2' => false, 's3' => true], $more);
        static::assertSame(['s1' => true, 's2' => true, 's3' => true],
            array_column(MoveRules::markMore($result, [], $workspaces, [self::W_SERVICE])['groups'][0]['targets'], 'more', 'stationId'), 'Quelle: kein Einstieg');
        static::assertSame(['s1' => true, 's2' => true, 's3' => false],
            array_column(MoveRules::markMore($result, ['s3'], $workspaces)['groups'][0]['targets'], 'more', 'stationId'), 'Weg statt Einstieg');
        static::assertSame(['s1' => true, 's2' => false, 's3' => true],
            array_column(MoveRules::markMore($result, ['s1'], $workspaces)['groups'][0]['targets'], 'more', 'stationId'), 'Wegstation, die nichts annimmt: eingeklappt, Einstieg bleibt');
        // Alternativen des aktuellen und der kommenden Schritte, nicht früherer
        $path = ['current' => 'b', 'steps' => [['key' => 'a', 'alternatives' => ['x']], ['key' => 'b', 'alternatives' => ['y']], ['key' => 'c', 'alternatives' => ['z', 'y']]]];
        static::assertSame(['y', 'z'], MoveRules::comingAlternatives($path));

        // mehrere Positionen: direkt, sobald für eine direkt
        $a = MoveRules::markMore($result, ['s3'], $workspaces);
        $b = MoveRules::markMore($result, ['s2'], $workspaces);
        static::assertSame(['s1' => true, 's2' => false, 's3' => false], array_column(MoveRules::combine([$a, $b])['groups'][0]['targets'], 'more', 'stationId'));

        // Bestellebene: Vereinigung der Wege, sonst ein Einstieg je Arbeitsplatz
        $byId = array_column($this->workspaces(), null, 'id');
        $allowed = MoveRules::allowed([$byId[self::W_ACC]], $this->workspaces(), [['fromWorkspaceId' => self::W_ACC, 'toWorkspaceId' => self::W_SERVICE, 'scope' => 'all', 'stationIds' => null],
            ['fromWorkspaceId' => self::W_ACC, 'toWorkspaceId' => self::W_PROD, 'scope' => 'all', 'stationIds' => null]], [], false);
        $order = MoveRules::orderTargets($this->stations(), $allowed, $byId, [], $byId[self::W_ACC]['stationIds'], [self::S_MIMAKI_A, self::S_LAMINATE]);
        $flat = self::flat($order);
        static::assertSame([self::S_SUPPLIER], $order['_rerouted']);
        static::assertSame(false, $flat[self::S_SERVICE]['more']);
        static::assertSame(false, $flat[self::S_MIMAKI_A]['more']);
        static::assertSame(false, $flat[self::S_LAMINATE]['more']);
        static::assertSame(true, $flat[self::S_RIP]['more'], 'Produktion hat Wegstationen, also kein zusätzlicher Einstieg');
    }

    public function testArtworkRequestOpen(): void
    {
        $flat = self::flat($this->targetsFor(self::W_PROD, $this->position(['openArtworkRequest' => true, 'state' => 'on_hold', 'heldFrom' => 'in_production'])));
        static::assertSame('artwork_request_open', $flat[self::S_LAMINATE]['blocked']['code']);
        static::assertSame('artwork_request_open', $flat[self::S_PACK]['blocked']['code']);
        static::assertSame(true, $flat[self::S_CHECK]['enabled']);
        static::assertSame(true, $flat[self::S_SERVICE]['enabled']);
    }

    public function testOnHoldAndHoldFromMove(): void
    {
        $held = $this->position(['state' => 'on_hold', 'heldFrom' => 'in_production', 'holdReason' => 'Zahlung offen']);
        $flat = self::flat($this->targetsFor(self::W_PROD, $held));
        static::assertSame('on_hold', $flat[self::S_LAMINATE]['blocked']['code']);
        static::assertSame('Angehalten: Zahlung offen.', $flat[self::S_LAMINATE]['blocked']['text']);
        static::assertSame(true, $flat[self::S_SERVICE]['enabled']);
        static::assertSame(true, $flat[self::S_CHECK]['enabled']);
        static::assertSame(true, $flat[self::S_MIMAKI_B]['enabled'], 'dieselbe Arbeit nie gesperrt');
        // Halt aus einer Verschiebung sperrt nichts
        $byMove = self::flat($this->targetsFor(self::W_PROD, array_merge($held, ['holdByMoveId' => 'dddddddddddddddddddddddddddd0001'])));
        static::assertSame(true, $byMove[self::S_LAMINATE]['enabled']);
        static::assertSame(true, $byMove[self::S_PACK]['enabled']);
    }

    public function testNotAcceptedAndOwnerBlockAndWarning(): void
    {
        $stations = $this->stations();
        $stations[6]['acceptsMove'] = false; // Verpackung nimmt nichts an
        $stations[5]['available'] = false;   // Plugin des Laminators nicht aktiv
        $path = $this->path();
        $byId = array_column($this->workspaces(), null, 'id');
        $allowed = MoveRules::allowed([$byId[self::W_PROD]], $this->workspaces(), $this->rules(), [], false);
        $flat = self::flat(MoveRules::targets($this->position(), $path, $stations, $allowed, $byId, $this->ctx([
            'blocks' => [self::S_RIP => ['code' => 'owner:material', 'text' => 'Material passt nicht.'], self::S_MIMAKI_B => ['code' => 'owner:x', 'text' => 'nie']],
            'warnings' => [self::S_CHECK => ['code' => 'owner:capability', 'text' => 'Kann kein Weiß.']],
            'waiting' => [self::S_RIP => 4],
        ])));
        static::assertSame('not_accepted', $flat[self::S_PACK]['blocked']['code']);
        static::assertSame('not_accepted', $flat[self::S_LAMINATE]['blocked']['code']);
        static::assertSame('owner:material', $flat[self::S_RIP]['blocked']['code']);
        static::assertSame(4, $flat[self::S_RIP]['waiting']);
        static::assertSame(null, $flat[self::S_CHECK]['waiting']);
        static::assertSame(true, $flat[self::S_MIMAKI_B]['enabled'], 'Sperre des Eigentümers nie für dieselbe Arbeit');
        static::assertSame('Kann kein Weiß.', $flat[self::S_CHECK]['warning']['text']);
        static::assertSame(true, $flat[self::S_CHECK]['enabled']);
    }

    public function testCombine(): void
    {
        $free = $this->targetsFor(self::W_PROD);
        $unpaid = $this->targetsFor(self::W_PROD, $this->position(['state' => 'artwork_check']));
        $shipped = $this->targetsFor(self::W_PROD, $this->position(['state' => 'shipped']));
        $combined = self::flat(MoveRules::combine([$free, $unpaid, $shipped]));
        static::assertSame(true, $combined[self::S_SERVICE]['enabled'] === false, 'versendete Position zählt als gesperrt');
        static::assertSame(1, $combined[self::S_SERVICE]['blockedFor']);
        static::assertSame(2, $combined[self::S_PACK]['blockedFor']);
        static::assertSame(false, MoveRules::combine([$shipped])['movable']);
        static::assertSame(0, self::flat(MoveRules::combine([$free, $free]))[self::S_PACK]['blockedFor']);
    }

    public function testOrderTargets(): void
    {
        $byId = array_column($this->workspaces(), null, 'id');
        $allowed = MoveRules::allowed([$byId[self::W_ACC]], $this->workspaces(), [['fromWorkspaceId' => self::W_ACC, 'toWorkspaceId' => self::W_SERVICE, 'scope' => 'all', 'stationIds' => null]], [], false);
        $flat = self::flat(MoveRules::orderTargets($this->stations(), $allowed, $byId, [], $byId[self::W_ACC]['stationIds']));
        static::assertSame([self::S_SERVICE], array_keys($flat), '1.53.3: Lieferanten-Station fehlt auch bei level = order');
        static::assertSame(MoveRules::KIND_TASK, $flat[self::S_SERVICE]['execution']);
        static::assertSame(false, $flat[self::S_SERVICE]['more'], 'einziger Einstieg des Kundenservice');
    }

    public function testReasons(): void
    {
        $reasons = [
            ['id' => 'r1', 'label' => ['de-DE' => 'Material fehlt', 'en-GB' => 'Material missing'], 'active' => true, 'position' => 20, 'workspaceIds' => null],
            ['id' => 'r2', 'label' => ['de-DE' => 'Maschine belegt'], 'active' => true, 'position' => 10, 'workspaceIds' => [self::W_PROD]],
            ['id' => 'r3', 'label' => ['de-DE' => 'Alt'], 'active' => false, 'position' => 5, 'workspaceIds' => null],
        ];
        static::assertSame(['r2', 'r1'], array_column(MoveRules::reasonsFor($reasons, [self::W_PROD]), 'id'));
        static::assertSame(['r1'], array_column(MoveRules::reasonsFor($reasons, [self::W_SERVICE]), 'id'));
        static::assertSame(null, MoveRules::reasonFor(null, $reasons, [self::W_SERVICE]), 'Grund nie Pflicht');
        static::assertSame('r1', MoveRules::reasonFor('r1', $reasons, [self::W_SERVICE])['id']);
        static::assertSame('Material missing', MoveRules::label($reasons[0]['label'], 'en-GB'));
        static::assertSame('Maschine belegt', MoveRules::label($reasons[1]['label'], 'en-GB'), 'Rückfall Deutsch');
        foreach (['r3', 'r2'] as $id) {
            try {
                MoveRules::reasonFor($id, $reasons, [self::W_SERVICE]);
                static::assertSame('Fehler', $id);
            } catch (\DomainException) {
                static::assertSame(true, true);
            }
        }
    }

    public function testNormalizeRules(): void
    {
        $stations = [self::W_PROD => [self::S_RIP, self::S_LAMINATE], self::W_SHIP => [self::S_PACK]];
        $rules = MoveRules::normalizeRules([
            ['fromWorkspaceId' => self::W_SHIP, 'toWorkspaceId' => self::W_PROD, 'scope' => 'stations', 'stationIds' => [strtoupper(self::S_LAMINATE)]],
            ['fromWorkspaceId' => self::W_PROD, 'toWorkspaceId' => self::W_PROD, 'scope' => 'all'],
            ['fromWorkspaceId' => self::W_PROD, 'toWorkspaceId' => self::W_SHIP, 'scope' => 'all', 'stationIds' => [self::S_PACK]],
        ], $stations);
        static::assertSame(2, \count($rules), 'Diagonale entfällt');
        static::assertSame([self::S_LAMINATE], $rules[0]['stationIds']);
        static::assertSame(null, $rules[1]['stationIds'], 'stationIds nur bei stations');
        foreach ([
            [['fromWorkspaceId' => self::W_PROD, 'toWorkspaceId' => self::W_SHIP, 'scope' => 'unsinn']],
            [['fromWorkspaceId' => self::W_PROD, 'toWorkspaceId' => self::W_ACC, 'scope' => 'all']],
            [['fromWorkspaceId' => self::W_SHIP, 'toWorkspaceId' => self::W_PROD, 'scope' => 'stations', 'stationIds' => [self::S_PACK]]],
        ] as $bad) {
            try {
                MoveRules::normalizeRules($bad, $stations);
                static::assertSame('Fehler erwartet', json_encode($bad));
            } catch (\DomainException) {
                static::assertSame(true, true);
            }
        }
    }

    public function testMoveIn(): void
    {
        $move = ['id' => 'm1', 'state' => 'open', 'fromWorkspaceName' => 'Produktion', 'fromStationName' => 'Mimaki A', 'userName' => 'Sepp',
            'reasonLabel' => 'Material fehlt', 'text' => null, 'createdAt' => '2026-12-25T10:00:00+00:00'];
        $in = MoveRules::moveIn($move, true, true);
        static::assertSame('Sepp', $in['userName']);
        static::assertSame(true, $in['canUndo']);
        static::assertSame(false, MoveRules::moveIn(['state' => 'started'] + $move, true, true)['canUndo'], 'begonnen: kein Rückgängig');
        static::assertSame(true, MoveRules::moveIn(['state' => 'started'] + $move, true, true)['canReturn']);
        static::assertSame(null, MoveRules::moveIn(['state' => 'closed'] + $move, true, true));
        static::assertSame(null, MoveRules::moveIn(null, true, true));
        // 1.53.6: Ziel der Verschiebung (Vectura: zurückgekommen oder weggeschickt?)
        $full = MoveRules::moveIn($move + ['toStationId' => self::S_PACK, 'toStationName' => 'Verpackung', 'returnOfMoveId' => 'm0'], true, true);
        static::assertSame([self::S_PACK, 'Verpackung', 'm0'], [$full['toStationId'], $full['toStationName'], $full['returnOfMoveId']]);
        static::assertSame([null, null], [$in['toStationId'], $in['returnOfMoveId']]);
        static::assertSame(false, MoveRules::moveIn(['execution' => ['kind' => MoveRules::KIND_RESTORE]] + $move, true, true)['canUndo']);
        // G19: Art der Bewegung, damit das Kennzeichen „von Logistik, geholt durch Heiner Service“ sagen kann
        static::assertSame(MoveRules::MOVE_KIND_MOVE, $in['kind'], 'ohne kind: move');
        static::assertSame(MoveRules::MOVE_KIND_FETCH, MoveRules::moveIn(['kind' => MoveRules::MOVE_KIND_FETCH] + $move, true, true)['kind']);
        static::assertSame(MoveRules::MOVE_KIND_MOVE, MoveRules::moveIn(['kind' => 'unbekannt'] + $move, true, true)['kind']);
    }

    /** Weg nach der Produktion: alle Produktionsschritte erledigt, Verpacken (Versand) aktuell */
    private function packingPath(array $position): array
    {
        return PathRules::compose($position, [
            'artwork' => [['plugin' => 'proba', 'key' => 'proba:check', 'label' => 'Prüfen', 'state' => 'done', 'stationIds' => [self::S_CHECK]]],
            'production' => [
                ['plugin' => 'opus', 'key' => 'opus:1', 'label' => 'RIP', 'state' => 'done', 'stationIds' => [self::S_RIP]],
                ['plugin' => 'opus', 'key' => 'opus:2', 'label' => 'Druck', 'state' => 'done', 'stationIds' => [self::S_MIMAKI_A], 'alternatives' => [self::S_MIMAKI_B]],
                ['plugin' => 'opus', 'key' => 'opus:3', 'label' => 'Laminieren', 'state' => 'done', 'stationIds' => [self::S_LAMINATE]],
            ],
            'shipping' => [['plugin' => 'opus', 'key' => 'opus:4', 'label' => 'Verpacken', 'state' => 'current', 'stationIds' => [self::S_PACK]]],
        ]);
    }

    /** Ziele als Chef (alle Arbeitsplätze erlaubt) für einen eigenen Weg */
    private function chefTargets(array $position, array $path): array
    {
        $byId = array_column($this->workspaces(), null, 'id');
        $sources = MoveRules::sources(PathRules::currentStep($path)['stationIds'] ?? [], [], null, true, $this->workspaces());
        $allowed = MoveRules::allowed($sources, $this->workspaces(), $this->rules(), MoveRules::nextStepStations($path), true);

        return MoveRules::targets($position, $path, $this->stations(), $allowed, $byId, $this->ctx());
    }

    public function testArtworkHintOnlyFromProductionOrShipping(): void
    {
        $position = $this->position(['state' => 'ready_to_ship']);
        $flat = self::flat($this->chefTargets($position, $this->packingPath($position)));
        static::assertSame(['de-DE' => 'Kommt direkt an „Prüfen“. Der Versand wartet so lange.', 'en-GB' => 'Goes straight to “Prüfen”. Shipping waits until then.'],
            $flat[self::S_CHECK]['hint'], 'aus dem Versand');
        static::assertSame(null, MoveRules::artworkHint('Prüfen', 'service'), 'aus dem Kundenservice kein Hinweis');
        static::assertSame(null, MoveRules::artworkHint('Prüfen', 'artwork'));
        static::assertSame(null, MoveRules::artworkHint('Prüfen', null), 'ohne aktuellen Abschnitt kein Hinweis');
        // Position noch in der Auftragsannahme (Kundenservice): Ziel Datenprüfung ohne Hinweis
        $intake = $this->position(['state' => 'open']);
        $path = PathRules::compose($intake, ['artwork' => [['plugin' => 'proba', 'key' => 'proba:check', 'label' => 'Prüfen', 'state' => 'planned', 'stationIds' => [self::S_CHECK]]]]);
        static::assertSame(false, isset(self::flat($this->chefTargets($intake, $path))[self::S_CHECK]['hint']));
    }

    public function testProductionDoneBlocksProductionTargetsOneLinePerWorkspace(): void
    {
        $position = $this->position(['state' => 'ready_to_ship']);
        $path = $this->packingPath($position);
        static::assertSame(true, MoveRules::productionDone($position, $path));
        static::assertSame(false, MoveRules::productionDone($this->position(), $this->path()), 'in Produktion nicht fertig');
        static::assertSame(true, MoveRules::productionDone($this->position(['state' => 'on_hold', 'heldFrom' => 'ready_to_ship']), $this->path()), 'angehalten nach der Produktion');
        $flat = self::flat($this->chefTargets($position, $path));
        foreach ([self::S_RIP, self::S_MIMAKI_A, self::S_MIMAKI_B, self::S_LAMINATE] as $id) {
            static::assertSame(false, $flat[$id]['enabled'], $flat[$id]['name']);
            static::assertSame(['code' => 'production_done', 'text' => 'Schon fertig produziert. Bitte an den Kundenservice geben, er stößt über eine Reklamation Ersatz an.'],
                $flat[$id]['blocked']);
        }
        $direct = array_values(array_filter([self::S_RIP, self::S_MIMAKI_A, self::S_MIMAKI_B, self::S_LAMINATE], static fn (string $id): bool => !$flat[$id]['more']));
        static::assertSame([self::S_RIP], $direct, 'je Arbeitsplatz eine gesperrte Zeile direkt, die erste in seiner Reihenfolge');
        static::assertSame(true, $flat[self::S_SERVICE]['enabled'], 'Kundenservice bleibt Ziel');
        static::assertSame('Already produced. Please hand it to customer service; they trigger a replacement via a complaint.', MoveRules::TEXTS_EN['production_done']);
    }

    public function testReturnRestoresOnlyForNotAccepting(): void
    {
        static::assertSame(true, MoveRules::returnRestores(['enabled' => false, 'blocked' => MoveRules::reason('not_accepted')]));
        static::assertSame(true, MoveRules::returnRestores(['enabled' => false, 'blocked' => ['code' => 'owner:not_accepted', 'text' => 'Liste']]));
        static::assertSame(false, MoveRules::returnRestores(['enabled' => false, 'blocked' => MoveRules::reason('payment_open')]), 'andere Sperren gelten weiter');
        static::assertSame(false, MoveRules::returnRestores(['enabled' => true]), 'nimmt an: normale Rückgabe');
        static::assertSame(false, MoveRules::returnRestores(null));
        // Liste von Vectura (nimmt nichts an) als Ursprungsstation: Rückgabe stellt den Stand wieder her
        $stations = array_merge($this->stations(), [['id' => 'bbbbbbbbbbbbbbbbbbbbbbbbbbbb0011', 'name' => 'Zu versenden', 'typeKey' => 'vectura.list', 'plugin' => 'vectura',
            'kind' => 'flow', 'position' => 11, 'available' => true, 'acceptsMove' => false, 'typeSection' => 'shipping']]);
        $targets = MoveRules::targets($this->position(['state' => 'on_hold', 'heldFrom' => 'ready_to_ship', 'holdByMoveId' => 'm1']), $this->path(), $stations,
            ['bbbbbbbbbbbbbbbbbbbbbbbbbbbb0011' => self::W_SHIP], array_column($this->workspaces(), null, 'id'), $this->ctx());
        static::assertSame(true, MoveRules::returnRestores(MoveRules::find($targets, 'bbbbbbbbbbbbbbbbbbbbbbbbbbbb0011')));
    }

    public function testNextStepStations(): void
    {
        static::assertSame([self::S_LAMINATE], MoveRules::nextStepStations($this->path()));
    }

    public function testDefaultsRecognizeByStations(): void
    {
        $defaults = MoveDefaults::rules([
            ['id' => 'ks', 'stations' => [['typeKey' => 'list:ld.ordo.workspace/service', 'plugin' => 'ordo']]],
            ['id' => 'dp', 'stations' => [['typeKey' => 'proba.check', 'plugin' => 'proba']]],
            ['id' => 'pr', 'stations' => [['typeKey' => 'opus.station', 'plugin' => 'opus']]],
            ['id' => 'lo', 'stations' => [['typeKey' => 'vectura.packing', 'plugin' => 'vectura']]],
            ['id' => 'bu', 'stations' => [['typeKey' => 'pecunia.payments', 'plugin' => 'pecunia']]],
            ['id' => 'ch', 'stations' => [['typeKey' => 'list:ld.ordo.workspace/chef', 'plugin' => 'ordo']]],
            ['id' => 'xx', 'stations' => [['typeKey' => 'ordo.statistics', 'plugin' => 'ordo']]],
            ['id' => 'mix', 'stations' => [['typeKey' => 'list:ld.ordo.workspace/artwork', 'plugin' => 'ordo'], ['typeKey' => 'list:ld.ordo.workspace/shipping', 'plugin' => 'ordo']]],
        ]);
        $pairs = array_map(static fn (array $rule): string => $rule['fromWorkspaceId'] . '>' . $rule['toWorkspaceId'] . ':' . $rule['scope'], $defaults['rules']);
        static::assertSame(['ks', 'ch'], $defaults['moveToAll']);
        static::assertSame(['ks'], $defaults['moveDefaultTarget']);
        static::assertContains('dp>ks:all', $pairs);
        static::assertContains('dp>pr:path', $pairs);
        static::assertContains('pr>dp:all', $pairs);
        static::assertContains('pr>lo:all', $pairs);
        static::assertContains('lo>pr:all', $pairs);
        static::assertContains('bu>ks:all', $pairs);
        static::assertContains('xx>ks:all', $pairs, 'nicht erkannt: nur → Kundenservice');
        static::assertContains('mix>pr:all', $pairs, 'Vereinigung: all schlägt path');
        static::assertContains('pr>mix:all', $pairs);
        static::assertSame(false, \in_array('bu>pr:all', $pairs, true));
        static::assertSame(false, \in_array('mix>mix:all', $pairs, true), 'nie auf sich selbst');
        static::assertSame(0, \count(array_filter($pairs, static fn (string $pair): bool => str_starts_with($pair, 'ks>') || str_starts_with($pair, 'ch>'))));
        static::assertSame(6, \count(MoveDefaults::REASONS));
    }

    public function testStepAlternativesNormalized(): void
    {
        $step = PathRules::step(['key' => 'k', 'label' => 'L', 'alternatives' => [strtoupper(self::S_MIMAKI_B), 'unsinn', self::S_MIMAKI_B]], 'production');
        static::assertSame([self::S_MIMAKI_B], $step['alternatives']);
        static::assertSame([], PathRules::step(['key' => 'k', 'label' => 'L'], 'production')['alternatives']);
    }

    public function testStationTypesCollectExtensions(): void
    {
        $event = new StationTypesCollectEvent();
        $event->addType(['key' => 'proba.check', 'kind' => 'flow', 'section' => 'artwork']);
        $event->addType(['key' => 'proba.waiting', 'kind' => 'flow', 'section' => 'artwork', 'acceptsMove' => false]);
        $event->addType(['key' => 'ordo.statistics', 'kind' => 'overview', 'section' => 'unsinn']);
        $types = $event->getTypes();
        static::assertSame('artwork', $types['proba.check']['section']);
        static::assertSame(true, $types['proba.check']['acceptsMove']);
        static::assertSame(false, $types['proba.waiting']['acceptsMove']);
        static::assertSame(false, $types['ordo.statistics']['acceptsMove']);
        static::assertSame(null, $types['ordo.statistics']['section']);
        $event->addRelocator(['typeKey' => 'opus.station']);
        $event->addStartEvents(['plugin' => 'opus', 'events' => ['opus.step.started', 'kein name', 'opus.step.started']]);
        $event->addStartEvents(['plugin' => 'opus', 'events' => ['opus.step.finished']]);
        $event->addCustomerEvents(['plugin' => 'proba', 'events' => ['proba.artwork.question']]);
        static::assertSame(true, $event->hasRelocator('opus.station'));
        static::assertSame(['opus' => ['opus.step.started', 'opus.step.finished']], $event->getStartEvents());
        static::assertSame(['proba' => ['proba.artwork.question']], $event->getCustomerEvents());
    }

    public function testCollectAndExecuteExtensions(): void
    {
        if (!class_exists(\Shopware\Core\Framework\Context::class)) {
            static::markTestSkipped('Shopware fehlt');
        }
        $context = \Shopware\Core\Framework\Context::createDefaultContext();
        $event = new PositionPathCollectEvent('o', [['positionId' => self::POS]], static fn (string $type): array => [
            ['id' => self::S_PACK, 'name' => 'Verpackung', 'config' => [], 'section' => 'production'],
            ['id' => self::S_RIP, 'name' => 'RIP', 'config' => [], 'section' => 'production'],
        ], $context);
        $event->setStationSection(strtoupper(self::S_PACK), 'shipping');
        $event->setStationSection(self::S_RIP, 'unsinn');
        static::assertSame(['shipping', 'production'], array_column($event->getStations('opus.station'), 'section'));
        $event->blockTarget(self::POS, self::S_RIP, 'Mate-rial', 'Material passt nicht.');
        $event->blockTarget(self::POS, self::S_RIP, 'second', 'zweite zählt nicht');
        $event->warnTarget('ffffffffffffffffffffffffffff0000', self::S_RIP, 'x', 'unbekannte Position');
        $event->warnTarget(self::POS, self::S_PACK, 'skips_steps', 'Wird übersprungen: Laminieren.');
        static::assertSame(['code' => 'owner:material', 'text' => 'Material passt nicht.'], $event->getBlocks()[self::POS][self::S_RIP]);
        static::assertSame([self::POS], array_keys($event->getWarnings()));
        static::assertSame('owner:skips_steps', $event->getWarnings()[self::POS][self::S_PACK]['code']);

        $old = new PositionPathExecuteEvent('move', 'opus', 'opus:1', 'station:x', null, ['userId' => null, 'userName' => null], [], 'e', $context);
        static::assertSame(null, $old->getTargetStation());
        static::assertSame(null, $old->getMoveId());
        $new = new PositionPathExecuteEvent('relocate', 'proba', '', 'station:' . self::S_CHECK, null, ['userId' => null, 'userName' => null], [], 'm', $context,
            ['id' => self::S_CHECK], null, 'm', 'u');
        static::assertSame(self::S_CHECK, $new->getTargetStation()['id']);
        static::assertSame('m', $new->getMoveId());
        static::assertSame('u', $new->getUndoOfMoveId());
        static::assertSame(null, $new->getFromStation());
    }

    /** Shop-Test 25.12.: ohne Abschnitt nimmt eine Station nichts an; Ordo-Station im selben Abschnitt außerhalb des Wegs ebenso. */
    public function testShopTestUnknownSectionAndOrdoStationOutsidePath(): void
    {
        $flat = self::flat($this->targetsFor(self::W_SERVICE, null, [], true));
        $this->assertSame('not_accepted', $flat[self::S_PECUNIA]['blocked']['code'] ?? null);

        $path = $this->path();
        $this->assertSame(true, MoveRules::inPath(self::S_LAMINATE, $path));
        $this->assertSame(false, MoveRules::inPath(self::S_SERVICE . 'x', $path));

        // Position in der Auftragsannahme (Ordo-Weg, Abschnitt service): weitere Ordo-Liste im Abschnitt service, die kein Schritt trägt
        $position = $this->position(['state' => 'awaiting_info']);
        $intake = PathRules::compose($position, []);
        $stock = ['id' => 'bbbbbbbbbbbbbbbbbbbbbbbbbbbb0099', 'name' => 'Lagerprüfung', 'typeKey' => 'ordo.stock_check', 'plugin' => 'ordo', 'kind' => 'flow',
            'position' => 11, 'available' => true, 'acceptsMove' => true, 'typeSection' => 'service'];
        $ws = ['id' => self::W_SERVICE, 'name' => 'Kundenservice', 'position' => 1, 'stationIds' => [$stock['id']], 'moveToAll' => true];
        $targets = MoveRules::targets($position, $intake, [$stock], [$stock['id'] => self::W_SERVICE], [self::W_SERVICE => $ws], $this->ctx());
        $this->assertSame('not_accepted', self::flat($targets)[$stock['id']]['blocked']['code'] ?? null);
    }

    /** 1.52.1 (Shop-Test 25.12.): Grund „Station abgeschaltet“ nicht in der Auswahl, Grund an den Eigentümer ohne Satz, fremde Listen nehmen nichts an. */
    public function testStationOffReasonHiddenAndOwnerReason(): void
    {
        $reasons = [
            ['id' => 'a', 'label' => ['de-DE' => 'Material fehlt'], 'active' => true, 'position' => 10, 'workspaceIds' => null],
            ['id' => 'b', 'label' => ['de-DE' => \Lohndruckerei\Ordo\Core\Ordo\Move\MoveDefaults::REASON_STATION_OFF], 'active' => true, 'position' => 20, 'workspaceIds' => null],
        ];
        $this->assertSame(['a'], array_column(MoveRules::reasonsFor($reasons, []), 'id'));
        try {
            MoveRules::reasonFor('b', $reasons, []);
            $hidden = false;
        } catch (\DomainException) {
            $hidden = true;
        }
        $this->assertSame(true, $hidden);
        $this->assertSame('Material fehlt – Bitte anrufen', MoveRules::ownerReason('Material fehlt', 'Bitte anrufen'));
        $this->assertSame('Bitte anrufen', MoveRules::ownerReason(null, 'Bitte anrufen'));
        $this->assertSame('', MoveRules::ownerReason(null, '  '));
        $this->assertSame(false, str_contains(MoveRules::HINTS[MoveRules::KIND_REROUTE], 'Umleiten'));
    }

    /** 1.53.1: fremde Listen nur mit `addMoveLists` des eigenen Plugins als Ziel. */
    public function testMoveListsAnnouncedByPlugin(): void
    {
        $event = new \Lohndruckerei\Ordo\Core\Ordo\Station\StationTypesCollectEvent();
        $event->addMoveLists(['plugin' => 'proba', 'typeKeys' => ['list:ld.proba.workspace/eingang', 'proba.check', 42]]);
        $this->assertSame('proba', $event->getMoveListPlugin('list:ld.proba.workspace/eingang'));
        $this->assertSame(null, $event->getMoveListPlugin('list:ld.proba.workspace/archiv'));
        $this->assertSame(null, $event->getMoveListPlugin('proba.check'));
    }

    /** 1.53.1 (Pecunia): Quelle auf Bestellebene mit `fromStationId`, Ausweichziel für „Zurück an Absender“. */
    public function testOrderSourceStationAndFirstStation(): void
    {
        $stations = ['p1' => ['id' => 'p1', 'name' => 'Überfällig'], 'p2' => ['id' => 'p2', 'name' => 'Übergabekorb']];
        $this->assertSame(['stationId' => 'p1', 'stationName' => 'Überfällig'], MoveRules::orderSourceStation('p1', ['p2', 'p1'], $stations));
        $this->assertSame(['stationId' => null, 'stationName' => null], MoveRules::orderSourceStation('x9', ['p2', 'p1'], $stations), 'fremde Station');
        $this->assertSame(['stationId' => null, 'stationName' => null], MoveRules::orderSourceStation(null, ['p1'], $stations));
        $this->assertSame('p2', MoveRules::firstStationOf(['gone', 'p2', 'p1'], $stations), 'abgeschaltete/ausgeblendete übersprungen');
        $this->assertSame(null, MoveRules::firstStationOf(['gone'], $stations));
    }

    /**
     * 1.53.4 (Befund Pecunia 25.12.): Vorgabe-Gründe je Arbeitsplatz (Migration 1795004860). Erkennung über Stationen mit Vorrang
     * (Opus-Station in Logistik bzw. beim Chef macht sie nicht zur Produktion), nur unveränderte Gründe, fehlende werden angelegt.
     */
    public function testReasonScopesPerWorkspace(): void
    {
        $chef = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaa0006';
        $workspaces = [
            ['id' => self::W_SERVICE, 'stations' => [['typeKey' => 'list:ld.ordo.workspace/service', 'plugin' => 'ordo'], ['typeKey' => 'ordo.supplier', 'plugin' => 'ordo']]],
            ['id' => self::W_ARTWORK, 'stations' => [['typeKey' => 'list:ld.proba.workspace/eingang', 'plugin' => 'proba']]],
            ['id' => self::W_PROD, 'stations' => [['typeKey' => 'opus.station', 'plugin' => 'opus']]],
            ['id' => self::W_SHIP, 'stations' => [['typeKey' => 'list:ld.ordo.workspace/shipping', 'plugin' => 'ordo'], ['typeKey' => 'opus.station', 'plugin' => 'opus']]],
            ['id' => self::W_ACC, 'stations' => [['typeKey' => 'list:ld.pecunia.workspace/offen', 'plugin' => 'pecunia'], ['typeKey' => 'ordo.handover', 'plugin' => 'ordo']]],
            ['id' => $chef, 'stations' => [['typeKey' => 'list:ld.ordo.workspace/chef', 'plugin' => 'ordo'], ['typeKey' => 'opus.metrics', 'plugin' => 'opus']]],
        ];
        $this->assertSame(MoveDefaults::SHIPPING, MoveDefaults::primaryKind($workspaces[3]['stations']));
        $this->assertSame(MoveDefaults::CHEF, MoveDefaults::primaryKind($workspaces[5]['stations']));
        $this->assertSame(null, MoveDefaults::primaryKind([['typeKey' => 'ordo.statistics', 'plugin' => 'ordo']]));

        $reasons = [];
        foreach (MoveDefaults::REASONS as $index => [$de, $en]) {
            $reasons[] = ['id' => 'r' . $index, 'label' => ['de-DE' => $de, 'en-GB' => $en], 'workspaceIds' => null];
        }
        $reasons[] = ['id' => 'off', 'label' => ['de-DE' => MoveDefaults::REASON_STATION_OFF, 'en-GB' => MoveDefaults::REASON_STATION_OFF_EN], 'workspaceIds' => null];
        $reasons[] = ['id' => 'own', 'label' => ['de-DE' => 'Geklärt', 'en-GB' => 'Sorted'], 'workspaceIds' => null];
        $reasons[1]['label']['en-GB'] = 'Bad data'; // „Daten fehlerhaft“ vom Benutzer geändert
        $reasons[2]['workspaceIds'] = [self::W_SERVICE]; // „Maschine belegt“ schon zugeordnet

        $scopes = MoveDefaults::reasonScopes($reasons, $workspaces);
        $this->assertSame([
            'r0' => [self::W_SERVICE, self::W_PROD, $chef],
            'r5' => [self::W_PROD],
        ], $scopes['update'], 'Rückfrage/Falsche Station überall, geänderte und Station abgeschaltet unberührt');
        $this->assertSame(['Änderungswunsch des Kunden', 'Ware beschädigt', 'Menge fehlt', 'Zahlung unklar', 'Rechnungsangaben falsch'],
            array_column($scopes['insert'], 'de'), '„Geklärt“ gibt es schon (eigener englischer Text)');
        $this->assertSame([self::W_SHIP], $scopes['insert'][1]['workspaceIds']);
        $this->assertSame([self::W_ACC], $scopes['insert'][3]['workspaceIds']);
        $this->assertSame('Payment unclear', $scopes['insert'][3]['en']);

        // Buchhaltung bekommt danach weder „Maschine belegt“ noch „Besseres Druckergebnis“
        $after = array_map(static fn (array $reason): array => ['workspaceIds' => $scopes['update'][$reason['id']] ?? $reason['workspaceIds']]
            + $reason + ['active' => true, 'position' => 0], $reasons);
        $this->assertSame(['Daten fehlerhaft', 'Falsche Station', 'Geklärt', 'Rückfrage beim Kunden'],
            array_map(static fn (array $reason): string => $reason['label']['de-DE'], MoveRules::reasonsFor($after, [self::W_ACC])),
            '„Daten fehlerhaft“ (vom Benutzer geändert) und „Geklärt“ (eigener) bleiben überall');
        // level = order mit mehreren Quellen: Vereinigung
        $this->assertSame(['r0', 'r5'], array_values(array_intersect(['r0', 'r5'],
            array_column(MoveRules::reasonsFor($after, [self::W_ACC, self::W_PROD]), 'id'))));

        // ohne Logistik/Buchhaltung: deren Gründe werden nicht angelegt; zweiter Lauf ändert nichts
        $this->assertSame(['Geklärt', 'Änderungswunsch des Kunden'], array_column(MoveDefaults::reasonScopes([], array_slice($workspaces, 0, 3))['insert'], 'de'));
        $again = array_map(static fn (array $reason): array => ['workspaceIds' => $scopes['update'][$reason['id']] ?? $reason['workspaceIds']] + $reason, $reasons);
        foreach ($scopes['insert'] as $index => $added) {
            $again[] = ['id' => 'n' . $index, 'label' => ['de-DE' => $added['de'], 'en-GB' => $added['en']], 'workspaceIds' => $added['workspaceIds']];
        }
        $this->assertSame(['update' => [], 'insert' => []], MoveDefaults::reasonScopes($again, $workspaces));
    }
}
