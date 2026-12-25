<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Core\Ordo\Move\FreezeRules;
use Lohndruckerei\Ordo\Core\Ordo\Move\MoveEventRules;
use Lohndruckerei\Ordo\Core\Ordo\Move\MoveExecution;
use Lohndruckerei\Ordo\Core\Ordo\Move\MoveRules;
use Lohndruckerei\Ordo\Core\Ordo\Move\MoveSubscriber;
use Lohndruckerei\Ordo\Core\Ordo\Move\RelocateRules;
use Lohndruckerei\Ordo\Core\Ordo\Station\StationService;
use Lohndruckerei\Ordo\Event\PositionStateFlowEvent;
use Lohndruckerei\Ordo\Event\PositionStateInternalEvent;
use Lohndruckerei\Ordo\Event\StationRelocateEvent;
use Lohndruckerei\Ordo\Service\PositionState;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Event\FlowEventAware;

/**
 * „Verschieben“ Etappe 2 (Vertrag 1.52, admin-api.md 5.34.4, 5.34.11, 5.34.14): Einfrieren des Kundenstands, Erkennen von „begonnen“
 * aus Ereignissen der Fach-Plugins, Vorschlag beim Abschalten einer Station, Merker „Verschiebung läuft“, Ereignisse ohne Flow.
 */
class MoveStage2Test extends TestCase
{
    private const POS = '0196000000007000800000000000a001';
    private const POS2 = '0196000000007000800000000000a002';
    private const LINE = '0196000000007000800000000000b001';
    private const MOVE = '0196000000007000800000000000c001';

    // --- Einfrieren (5.34.14) ---------------------------------------------------------------------------------------------------

    public function testFreezesOnlyArtworkServiceAndEarlierSection(): void
    {
        self::assertSame(true, FreezeRules::freezes(MoveRules::KIND_ARTWORK, MoveRules::GROUP_BACK, PositionState::IN_PRODUCTION, false));
        self::assertSame(true, FreezeRules::freezes(MoveRules::KIND_SERVICE, MoveRules::GROUP_HANDOVER, PositionState::IN_PRODUCTION, false));
        self::assertSame(true, FreezeRules::freezes(MoveRules::KIND_RELOCATE, MoveRules::GROUP_BACK, PositionState::READY_TO_SHIP, false), 'Logistik → Produktion');
        self::assertSame(false, FreezeRules::freezes(MoveRules::KIND_RELOCATE, MoveRules::GROUP_HANDOVER, PositionState::IN_PRODUCTION, false), 'nach vorn friert nichts ein');
        self::assertSame(false, FreezeRules::freezes(MoveRules::KIND_MOVE, MoveRules::GROUP_SAME, PositionState::IN_PRODUCTION, false), 'andere Maschine');
        self::assertSame(false, FreezeRules::freezes(MoveRules::KIND_BACK, MoveRules::GROUP_BACK, PositionState::IN_PRODUCTION, false), 'früherer Schritt im selben Abschnitt');
        self::assertSame(false, FreezeRules::freezes(MoveRules::KIND_SERVICE, null, PositionState::IN_PRODUCTION, true), 'nur die erste Verschiebung');
        self::assertSame(false, FreezeRules::freezes(MoveRules::KIND_SERVICE, null, PositionState::SHIPPED, false), 'nichts bei fertigen Positionen');
    }

    public function testSnapshotKeepsCustomerViewAndRankState(): void
    {
        $freeze = FreezeRules::snapshot(['state' => PositionState::ON_HOLD, 'customerStageId' => 'abc', 'customerStageSetAt' => '2026-12-20T10:00:00+00:00',
            'changedAt' => '2026-12-21T08:00:00+00:00'], PositionState::IN_PRODUCTION, self::MOVE, '2026-12-25T09:00:00+00:00');
        self::assertSame(['state', 'customerStageId', 'customerStageSetAt', 'changedAt', 'moveId', 'at', 'rankState'], array_keys($freeze));
        self::assertSame(PositionState::ON_HOLD, $freeze['state'], 'der Kunde sah den älteren Halt');
        self::assertSame(PositionState::IN_PRODUCTION, $freeze['rankState']);
        self::assertSame(PositionState::IN_PRODUCTION, FreezeRules::snapshot(['state' => PositionState::IN_PRODUCTION, 'customerStageId' => null,
            'customerStageSetAt' => null, 'changedAt' => null], null, self::MOVE, 'x')['rankState']);
    }

    public function testEndOnRegularPath(): void
    {
        $freeze = ['state' => PositionState::IN_PRODUCTION, 'rankState' => PositionState::IN_PRODUCTION];
        self::assertSame(null, FreezeRules::endsWith($freeze, PositionState::ARTWORK_CHECK), 'noch zurück');
        self::assertSame(null, FreezeRules::endsWith($freeze, PositionState::RELEASED), 'Freigabe ist noch vor dem eingefrorenen Stand');
        self::assertSame(null, FreezeRules::endsWith($freeze, PositionState::ON_HOLD));
        self::assertSame(FreezeRules::END_REACHED, FreezeRules::endsWith($freeze, PositionState::IN_PRODUCTION));
        self::assertSame(FreezeRules::END_REACHED, FreezeRules::endsWith($freeze, PositionState::READY_TO_SHIP));
        self::assertSame(FreezeRules::END_FINISHED, FreezeRules::endsWith($freeze, PositionState::CANCELLED), 'Storno');
        self::assertSame(FreezeRules::END_FINISHED, FreezeRules::endsWith($freeze, PositionState::SHIPPED), 'Versand');
        // eingefroren im älteren Halt: verglichen wird mit dem Status davor
        $held = ['state' => PositionState::ON_HOLD, 'rankState' => PositionState::RELEASED];
        self::assertSame(null, FreezeRules::endsWith($held, PositionState::ARTWORK_CHECK));
        self::assertSame(FreezeRules::END_REACHED, FreezeRules::endsWith($held, PositionState::RELEASED));
    }

    public function testFlowOnlyWhenTheCustomerReallyMovesOn(): void
    {
        $freeze = ['state' => PositionState::IN_PRODUCTION, 'rankState' => PositionState::IN_PRODUCTION];
        self::assertSame(false, FreezeRules::flowAfterEnd($freeze, PositionState::IN_PRODUCTION), 'gleicher Status: keine doppelte Mail');
        self::assertSame(true, FreezeRules::flowAfterEnd($freeze, PositionState::READY_TO_SHIP));
        self::assertSame(true, FreezeRules::flowAfterEnd($freeze, PositionState::CANCELLED));
    }

    public function testCustomerViewFromFreeze(): void
    {
        $real = ['state' => PositionState::ARTWORK_CHECK, 'changedAt' => '2026-12-25T10:00:00+00:00', 'customerStageId' => 'neu', 'customerStageSetAt' => '2026-12-25T10:00:00+00:00'];
        self::assertSame($real, FreezeRules::customerView($real, null));
        $view = FreezeRules::customerView($real, ['state' => PositionState::IN_PRODUCTION, 'changedAt' => '2026-12-20T08:00:00+00:00', 'customerStageId' => 'alt',
            'customerStageSetAt' => '2026-12-20T08:00:00+00:00', 'moveId' => self::MOVE]);
        self::assertSame(['state' => PositionState::IN_PRODUCTION, 'changedAt' => '2026-12-20T08:00:00+00:00', 'customerStageId' => 'alt',
            'customerStageSetAt' => '2026-12-20T08:00:00+00:00'], $view);
        self::assertSame(null, FreezeRules::customerView($real, ['state' => PositionState::NEW, 'customerStageId' => null])['customerStageId'], 'ohne Kundenstand vorher keiner');
        self::assertSame(null, FreezeRules::decode('null'));
        self::assertSame(null, FreezeRules::decode('kaputt'));
        self::assertSame(['state' => 'new'], FreezeRules::decode('{"state":"new"}'));
    }

    public function testRankFollowsTheRegularPath(): void
    {
        $previous = -1;
        foreach ([PositionState::NEW, PositionState::AWAITING_INFO, PositionState::AWAITING_ARTWORK, PositionState::ARTWORK_CHECK, PositionState::AWAITING_APPROVAL,
            PositionState::AWAITING_PAYMENT, PositionState::RELEASED, PositionState::SUPPLIER_ORDERED, PositionState::IN_PRODUCTION, PositionState::READY_TO_SHIP,
            PositionState::SHIPPED, PositionState::DELIVERED] as $state) {
            self::assertSame(true, FreezeRules::rank($state) > $previous, $state);
            $previous = FreezeRules::rank($state);
        }
        self::assertSame(null, FreezeRules::rank(PositionState::ON_HOLD));
        self::assertSame(null, FreezeRules::rank(PositionState::CANCELLED));
        foreach (array_keys(PositionState::STATES) as $state) {
            self::assertSame(\in_array($state, [PositionState::ON_HOLD, PositionState::CANCELLED], true), FreezeRules::rank($state) === null, $state);
        }
    }

    // --- „begonnen“ aus Ereignissen (5.34.4, 5.34.10) ----------------------------------------------------------------------------

    public function testNamesFromStartEvents(): void
    {
        self::assertSame(['opus.step.started' => 'opus', 'proba.artwork.question' => 'proba'],
            MoveEventRules::names(['opus' => ['opus.step.started'], 'proba' => ['proba.artwork.question', 'opus.step.started', 'ordo.position.moved']]));
    }

    public function testReadToleratesTopLevelAndPluginKey(): void
    {
        $opus = new class(['opus' => ['lineItemId' => strtoupper(self::LINE), 'actor' => ['type' => 'user', 'name' => 'Sepp'], 'eventId' => 'ffffffffffffffffffffffffffffffff']]) {
            public function __construct(private readonly array $values)
            {
            }

            public function getValues(): array
            {
                return $this->values;
            }
        };
        $read = MoveEventRules::read($opus, 'opus');
        self::assertSame([], $read['positionIds']);
        self::assertSame([self::LINE], $read['lineItemIds']);
        self::assertSame('ffffffffffffffffffffffffffffffff', $read['eventId']);

        $proba = new class(['positionId' => self::POS, 'actor' => 'system']) {
            public function __construct(private readonly array $payload)
            {
            }

            public function getPayload(): array
            {
                return $this->payload;
            }
        };
        $read = MoveEventRules::read($proba, 'proba');
        self::assertSame([self::POS], $read['positionIds'], 'getPayload(), wenn getValues() fehlt; positionId vor lineItemId');
        self::assertSame(true, MoveEventRules::isAutomatic($read['actor']));

        self::assertSame(null, MoveEventRules::readValues(['orderId' => self::POS], 'opus'), 'ohne Position zählt es nicht');
        self::assertSame([self::POS, self::POS2], MoveEventRules::readValues(['positionIds' => [self::POS, self::POS2, 'kaputt']], 'x')['positionIds']);
    }

    public function testWhatCountsAsStarted(): void
    {
        $human = ['actor' => ['type' => 'user', 'name' => 'Sepp'], 'moveId' => null, 'eventId' => null];
        self::assertSame(true, MoveEventRules::countsAsStart($human, [self::MOVE]));
        self::assertSame(false, MoveEventRules::countsAsStart(['actor' => ['type' => 'system']] + $human, [self::MOVE]), 'Automatik nie');
        self::assertSame(false, MoveEventRules::countsAsStart(['actor' => 'system'] + $human, [self::MOVE]));
        self::assertSame(false, MoveEventRules::countsAsStart(['moveId' => self::MOVE] + $human, [self::MOVE]), 'meldet die Verschiebung selbst');
        self::assertSame(false, MoveEventRules::countsAsStart(['eventId' => self::MOVE] + $human, [self::MOVE]), 'eventId der Verschiebung');
        self::assertSame(true, MoveEventRules::countsAsStart(['eventId' => self::POS] + $human, [self::MOVE]), 'fremde eventId zählt');
        self::assertSame(true, MoveEventRules::countsAsStart(['actor' => null] + $human, [self::MOVE]), 'ohne Akteur: Mensch');
    }

    public function testExecutionFlagNestsAndResets(): void
    {
        $execution = new MoveExecution();
        self::assertSame(false, $execution->isRunning());
        $inner = $execution->run(self::MOVE, fn () => $execution->run(null, fn () => [$execution->isRunning(), $execution->currentMoveId()]));
        self::assertSame([true, self::MOVE], $inner);
        try {
            $execution->run(self::POS, static function (): void {
                throw new \DomainException('fehlgeschlagen');
            });
        } catch (\DomainException) {
        }
        self::assertSame(false, $execution->isRunning(), 'auch nach einem Fehler zurückgesetzt');
        self::assertSame(null, $execution->currentMoveId());
    }

    // --- Station abschalten mit Verlegen (5.34.11) ------------------------------------------------------------------------------

    public function testSuggestAlternativeThenSameTypeInWorkspace(): void
    {
        $station = ['id' => 's1', 'typeKey' => 'opus.station'];
        $candidates = [
            ['id' => 's1', 'name' => 'Mimaki A', 'typeKey' => 'opus.station'],
            ['id' => 's2', 'name' => 'Roland', 'typeKey' => 'opus.station'],
            ['id' => 's3', 'name' => 'Mimaki B', 'typeKey' => 'opus.station'],
            ['id' => 's4', 'name' => 'Kundenservice', 'typeKey' => 'list:ld.ordo.workspace/service'],
        ];
        self::assertSame(['stationId' => 's3', 'name' => 'Mimaki B'], RelocateRules::suggest($station, $candidates, ['s3'], ['s1', 's2', 's3']), 'dieselbe Arbeit zuerst');
        self::assertSame(['stationId' => 's2', 'name' => 'Roland'], RelocateRules::suggest($station, $candidates, [], ['s4', 's1', 's2', 's3']), 'sonst gleicher Typ im Arbeitsplatz');
        self::assertSame(null, RelocateRules::suggest($station, $candidates, [], ['s1', 's4']), 'sonst kein Vorschlag');
        self::assertSame(['stationId' => 's4', 'name' => 'Kundenservice'], RelocateRules::suggest($station, $candidates, [], ['s1', 's4'], true),
            'Zurück an Absender: notfalls die erste Station des Arbeitsplatzes');
        self::assertSame(null, RelocateRules::suggest($station, $candidates, ['s9'], []), 'abgeschaltete Alternative zählt nicht');
    }

    public function testTargetsSameTypeFirstAndOnlyAccepting(): void
    {
        $targets = RelocateRules::targets(['id' => 's1', 'typeKey' => 'opus.station'], [
            ['id' => 's1', 'name' => 'Mimaki A', 'typeKey' => 'opus.station', 'acceptsMove' => true, 'section' => 'production', 'workspaceNames' => ['Produktion']],
            ['id' => 's4', 'name' => 'Kundenservice', 'typeKey' => 'list:ld.ordo.workspace/service', 'acceptsMove' => true, 'section' => 'service', 'workspaceNames' => ['Kundenservice']],
            ['id' => 's2', 'name' => 'roland', 'typeKey' => 'opus.station', 'acceptsMove' => true, 'section' => 'production', 'workspaceNames' => ['Produktion']],
            ['id' => 's5', 'name' => 'Freigabe', 'typeKey' => 'proba.approval', 'acceptsMove' => false, 'section' => 'artwork', 'workspaceNames' => ['Datenprüfung']],
            // Shop-Test 25.12.: Listen der Buchhaltung (ohne addMoveLists), Ordo-Seiten ohne Abschnitt, Stationen ohne Arbeitsplatz
            ['id' => 's6', 'name' => 'Offene Zahlungen', 'typeKey' => 'list:ld.pecunia.workspace/offen', 'acceptsMove' => false, 'section' => null, 'workspaceNames' => ['Buchhaltung']],
            ['id' => 's7', 'name' => 'Übergabekorb', 'typeKey' => 'ordo.handover', 'acceptsMove' => true, 'section' => null, 'workspaceNames' => ['Buchhaltung']],
            ['id' => 's8', 'name' => 'Eingang', 'typeKey' => 'proba.inbox', 'acceptsMove' => true, 'section' => 'artwork', 'workspaceNames' => []],
        ]);
        self::assertSame(['s2', 's4'], array_column($targets, 'stationId'));
        self::assertSame([true, false], array_column($targets, 'sameType'));
        self::assertSame(['Kundenservice'], $targets[1]['workspaceNames']);
    }

    public function testAcceptsOnlyAcceptingStationsWithSectionAndWorkspace(): void
    {
        $ok = ['acceptsMove' => true, 'section' => 'artwork', 'workspaceNames' => ['Datenprüfung']];
        self::assertSame(true, RelocateRules::accepts($ok));
        self::assertSame(false, RelocateRules::accepts(['acceptsMove' => false] + $ok), 'nimmt nichts an (z. B. fremde Liste ohne addMoveLists)');
        self::assertSame(false, RelocateRules::accepts(['section' => null] + $ok), 'ohne Abschnitt (z. B. Übergabekorb)');
        self::assertSame(false, RelocateRules::accepts(['workspaceNames' => []] + $ok), 'ohne Arbeitsplatz sieht die Arbeit niemand');
        self::assertSame(false, RelocateRules::accepts([]));
    }

    public function testListStationsSwitchOffWithoutBeingEmpty(): void
    {
        self::assertSame(false, StationService::deactivateNeedsEmpty('list:ld.proba.workspace/eingang'), 'fremde Liste');
        self::assertSame(false, StationService::deactivateNeedsEmpty('list:ld.ordo.workspace/artwork'), 'Ordo-Bereich');
        self::assertSame(true, StationService::deactivateNeedsEmpty('proba.inbox'));
        self::assertSame(true, StationService::deactivateNeedsEmpty('opus.station'));
        self::assertSame(true, StationService::deactivateNeedsEmpty('ordo.supplier'));
    }

    public function testListNeverLeavesOrphans(): void
    {
        // l1 = abzuschaltende Liste, s2 = zweite sichtbare Station (aktiv, mit Arbeitsplatz), s3 = ohne Arbeitsplatz/ausgeblendet
        $shown = ['l1', 's2'];
        self::assertSame(['p1'], RelocateRules::orphans('l1', ['p1' => ['l1']], $shown), 'Liste als einziger Ort: gesperrt');
        self::assertSame([], RelocateRules::orphans('l1', ['p1' => ['l1', 's2']], $shown), 'zweite aktive Station mit Arbeitsplatz: frei');
        self::assertSame([], RelocateRules::orphans('l1', ['p1' => ['s2'], 'p2' => ['s9']], $shown), 'Liste nicht im aktuellen Schritt: frei');
        self::assertSame(['p1'], RelocateRules::orphans('l1', ['p1' => ['l1', 's3']], $shown), 'übrige Station nicht sichtbar: gesperrt');
        self::assertSame(['p1', 'p3'], RelocateRules::orphans('l1', ['p1' => ['l1'], 'p2' => ['s2', 'l1'], 'p3' => ['l1', 'l1']], $shown));
        self::assertSame([], RelocateRules::orphans('l1', [], $shown), 'keine offenen Positionen');
        self::assertSame('Hier liegen noch 2 Aufträge, die sonst nirgends erscheinen. Bitte zuerst eine andere Station für diesen Schritt anlegen oder die Aufträge verschieben.',
            RelocateRules::orphanMessage(2));
    }

    public function testDeactivateOnlyWhenEmptyAndWithoutErrors(): void
    {
        self::assertSame(true, RelocateRules::mayDeactivate(true, [], 0));
        self::assertSame(false, RelocateRules::mayDeactivate(false, [], 0), 'nicht verlangt');
        self::assertSame(false, RelocateRules::mayDeactivate(true, [['positionId' => self::POS, 'error' => 'x']], 0), 'Fehler: bleibt aktiv');
        self::assertSame(false, RelocateRules::mayDeactivate(true, [], 2), 'noch Arbeit');
        self::assertSame(false, RelocateRules::mayDeactivate(true, [], null), 'Zähler unbekannt: nie verwaist');
    }

    public function testRelocateEventCollectsAnswers(): void
    {
        $event = new StationRelocateEvent(['id' => 's1'], ['id' => 's2'], 'Station abgeschaltet', ['userId' => null, 'userName' => 'Chef'], Context::createDefaultContext());
        self::assertSame('ordo.station.relocate', StationRelocateEvent::NAME);
        self::assertSame(false, $event->isHandled());
        $event->handled(3, [['positionId' => strtoupper(self::POS), 'error' => '  Job läuft schon  '], 'kaputt']);
        $event->handled(-1);
        self::assertSame(true, $event->isHandled());
        self::assertSame(3, $event->getMoved());
        self::assertSame([['positionId' => self::POS, 'lineItemId' => null, 'error' => 'Job läuft schon']], $event->getFailed());
        self::assertSame(['id' => 's2'], $event->getTargetStation());
        self::assertSame('Chef', $event->getActor()['userName']);
    }

    public function testFrozenStateEventHasSameNameAndValuesButNoFlow(): void
    {
        $values = ['positionId' => self::POS, 'orderId' => self::LINE, 'from' => 'in_production', 'to' => 'artwork_check', 'moveId' => self::MOVE, 'customerFrozen' => true];
        $internal = new PositionStateInternalEvent($values, Context::createDefaultContext());
        self::assertSame(PositionStateFlowEvent::EVENT_NAME, $internal->getName());
        self::assertSame(['position' => $values], $internal->getValues());
        self::assertSame(false, $internal instanceof FlowEventAware, 'Shopware startet keinen Flow, also keine Mail');
        self::assertSame(true, (new PositionStateFlowEvent($values, Context::createDefaultContext())) instanceof FlowEventAware);
    }

    /** Befund Proba-Test 25.12.: Freigabe in Proba (Statuswechsel) bzw. Weitergabe in einem Fach-Plugin schließt die Verschiebung. */
    public function testLeftTargetClosesOnAnyLeave(): void
    {
        $eingang = '01a27a97bf7b7ff3b140e9dc166c9fcb';
        $this->assertSame(false, MoveRules::leftTarget($eingang, ['key' => 'proba:check', 'stationIds' => [$eingang, 'aa']]));
        $this->assertSame(true, MoveRules::leftTarget($eingang, ['key' => 'ordo:handover', 'stationIds' => ['bb']]));
        $this->assertSame(true, MoveRules::leftTarget($eingang, ['key' => 'opus:step:x', 'stationIds' => []]));
        $this->assertSame(false, MoveRules::leftTarget($eingang, null));
        $this->assertSame(false, MoveRules::leftTarget(null, ['stationIds' => ['bb']]));
        $this->assertSame(true, \in_array('proba.artwork.status_changed', MoveSubscriber::LEFT_CHECK_EVENTS, true));
        $events = MoveSubscriber::getSubscribedEvents();
        $this->assertSame(true, isset($events[\Lohndruckerei\Ordo\Event\PositionStateChangedEvent::class]));
    }

    /**
     * Bedingung Umgebung 25.12. (1.53.1): „Lieferant wechseln“ löst den Halt aus einer Verschiebung, beendet das Einfrieren aber nicht
     * pauschal. Kunde sieht „In Produktion“, Rückgabe „Material fehlt“, Wechsel an Comdatek → zurück auf `released` → weiter eingefroren.
     */
    public function testRerouteDoesNotEndFreezeBeforeFrozenStateIsReached(): void
    {
        $freeze = FreezeRules::snapshot(['state' => PositionState::IN_PRODUCTION, 'customerStageId' => 'prod', 'customerStageSetAt' => null,
            'changedAt' => null], null, 'm1', '2026-12-25T10:00:00+00:00');
        self::assertSame(null, FreezeRules::endsWith($freeze, PositionState::RELEASED), 'Halt gelöst, zurück auf freigegeben: Kunde sieht weiter „In Produktion“');
        self::assertSame(null, FreezeRules::endsWith($freeze, PositionState::SUPPLIER_ORDERED), 'beim Lieferanten bestellt: noch vor dem eingefrorenen Stand');
        self::assertSame(FreezeRules::END_REACHED, FreezeRules::endsWith($freeze, PositionState::IN_PRODUCTION), 'erst wieder in Produktion');
        self::assertSame(FreezeRules::END_FINISHED, FreezeRules::endsWith($freeze, PositionState::CANCELLED));
    }
}
