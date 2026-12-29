<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Service\OrdoAcl;
use Lohndruckerei\Ordo\Service\PositionStageProvider;
use Lohndruckerei\Ordo\Service\PositionState;
use Lohndruckerei\Ordo\Service\StageCatalog;
use Lohndruckerei\Ordo\Service\StageEvents;
use Lohndruckerei\Ordo\Service\StageRules;
use PHPUnit\Framework\TestCase;

/**
 * Statuskatalog und Stand je Position (KONZEPT E25, Vertrag admin-api.md 5.2). Opus- und Vectura-Ereignisse mit
 * nachgebauten Payloads aus deren Verträgen (Opus contract/positionsstatus 0.6, Vectura docs/contract/sendungen.md
 * schema 1), Proba nach INTEGRATION.md (`proba.artwork.status_changed`).
 */
class StageTest extends TestCase
{
    private const ORDER = '0196000000007000800000000000c061';
    private const LINE = '0196000000007000800000000000d061';
    private const LINE2 = '0196000000007000800000000000d062';
    private const POSITION = '0196000000007000800000000000f061';

    /** Opus 0.6 fixtures/events/v06/step-started-laminieren.json */
    private const OPUS_STARTED = [
        'name' => 'opus.step.started',
        'occurredAt' => '2026-11-30T10:42:00+01:00',
        'actor' => ['type' => 'user', 'name' => 'Max Muster', 'userId' => '0196000000007000800000000000e001'],
        'jobId' => '0196000000007000800000000000a001',
        'jobNumber' => '10061-1',
        'orderId' => self::ORDER,
        'lineItemId' => self::LINE,
        'lineItemLabel' => 'Folie 500 × 300 mm, 50 Stück, glänzend laminiert, Freiformschnitt',
        'jobStatus' => 'in_progress',
        'stepId' => '0196000000007000800000000000b104',
        'stationId' => '01960000000070008000000000005104',
        'stationName' => 'Laminieren',
        'statusKey' => 'lamination_started',
        'statusLabel' => 'Wird laminiert',
        'blockReason' => null,
        'blockReasonCode' => null,
        'customerActionRequired' => null,
        'note' => null,
        'skipReason' => null,
        'cancelReason' => null,
        'cancelReasonCode' => null,
        'haltedStepId' => null,
    ];

    /** Vectura schema 1, Abschnitt 3 (Inhalt gleich für alle Schlüssel) */
    private const VECTURA_SHIPPED = [
        'schema' => 1,
        'eventId' => '0196000000007000800000000000aa01',
        'key' => 'ld_vectura.shipment.shipped',
        'orderId' => self::ORDER, 'orderNumber' => '10061',
        'orderDeliveryId' => '0196000000007000800000000000aa02', 'shipmentId' => '0196000000007000800000000000aa03', 'groupKey' => 'internal',
        'sourceKey' => 'internal',
        'lineItems' => [['orderLineItemId' => self::LINE, 'quantity' => 2], ['orderLineItemId' => self::LINE2, 'quantity' => 1]],
        'carrierKey' => 'dhl',
        'trackingCodes' => ['00340434'], 'trackingUrls' => ['https://dhl.test/00340434'],
        'occurredAt' => '2026-12-03T14:05:00+00:00',
        'origin' => 'label', 'externalId' => null,
        'actorType' => 'integration', 'actorUserId' => null, 'actorName' => 'Opus',
        'reasonCode' => null, 'reason' => null, 'customerActionRequired' => null,
    ];

    // ------------------------------------------------------------------ Katalog

    public function testSeedIsConsistent(): void
    {
        $areas = [];
        foreach (StageCatalog::STAGES as $name => [$area, $visibility, $de, $en, , , $icon, $colorKey]) {
            static::assertTrue(StageCatalog::isColorKey($colorKey), 'colorKey ' . $name);
            static::assertTrue($icon === null || preg_match('/^regular-[a-z-]+$/', $icon) === 1, 'Icon-Schlüssel ' . $name);
            static::assertTrue(StageCatalog::isTechnicalName($name), $name);
            static::assertTrue(StageCatalog::isArea($area), $name);
            static::assertContains($visibility, StageCatalog::VISIBILITIES, $name);
            static::assertTrue($de !== '' && $en !== '', $name);
            $areas[$area] = true;
        }
        static::assertSame(StageCatalog::AREAS, array_keys($areas), 'jeder Bereich hat Stände, in der Reihenfolge der Leiste');

        $slots = [];
        foreach (StageCatalog::TRIGGERS as [$event, $key, $stage]) {
            static::assertArrayHasKey($stage, StageCatalog::STAGES, $stage);
            static::assertTrue(StageEvents::isKnown($event), 'Ordo hört auf ' . $event);
            $slot = $event . '|' . ($key ?? '');
            static::assertSame(false, isset($slots[$slot]), 'doppelter Auslöser ' . $slot);
            $slots[$slot] = true;
        }
    }

    public function testSeedFollowsTheUsersList(): void
    {
        $names = static fn (string $area): array => array_values(array_map(
            static fn (array $s): string => $s[2],
            array_filter(StageCatalog::STAGES, static fn (array $s): bool => $s[0] === $area && $s[1] === StageCatalog::CUSTOMER)
        ));
        // ab 1.1 (E30) „Wartet auf Zahlung“ direkt nach dem Eingang
        static::assertSame(['Eingang Ihrer Bestellung', 'Wartet auf Zahlung', 'Zahlung eingegangen', 'Prüfung Ihrer Bestellung', 'Rückfrage', 'In Klärung', 'Nachbestellung'], $names('order'));
        static::assertSame(['Eingang Druckvorstufe', 'Prüfung', 'Druckfreigabe', 'Druckdaten freigegeben', 'Warten auf neue Daten', 'Fehler', 'Rückfrage', 'In Klärung'], $names('prepress'));
        static::assertSame(['Produktion', 'Rastern/Vorstufe', 'Im Druck', 'Laminieren', 'Zuschnitt'], $names('production'));
        // ab Opus 0.12 „Abholbereit“ nach der Übergabe (kundensichtbar), „Wartet auf andere Positionen“ nur intern
        static::assertSame(['Übergabe an Versand', 'Abholbereit', 'Teilweise versendet', 'Komplett versendet'], $names('shipping'));
        static::assertSame(['Abgeschlossen'], $names('done'));
        static::assertSame(StageCatalog::INTERNAL, StageCatalog::STAGES['shipping_packing'][1]);
        static::assertSame(['shipping_packing', 'shipping_collect_waiting', 'shipping_handover', 'shipping_pickup_ready', 'shipping_partially_shipped', 'shipping_shipped'], array_keys(array_filter(StageCatalog::STAGES, static fn (array $s): bool => $s[0] === 'shipping')),
            'Versand: Verpackung (intern), Sammeln (intern), Übergabe, Abholbereit, Versendet – kein Zustellstatus (Vectura f1)');
        static::assertSame(StageCatalog::INTERNAL, StageCatalog::STAGES['shipping_collect_waiting'][1]);
        foreach (StageCatalog::TRIGGERS as [$event]) {
            static::assertSame(false, \in_array($event, ['ld_vectura.shipment.packed', 'ld_vectura.shipment.in_transit', 'ld_vectura.shipment.delivered', 'ld_vectura.shipment.exception', 'ld_vectura.shipment.cancelled'], true), 'nicht vorbelegt: ' . $event);
        }
        static::assertSame(['opus.step.started', 'packing_started'], [StageCatalog::TRIGGERS[array_search('shipping_packing', array_column(StageCatalog::TRIGGERS, 2), true)][0], StageCatalog::TRIGGERS[array_search('shipping_packing', array_column(StageCatalog::TRIGGERS, 2), true)][1]]);
        foreach (['ld_vectura.shipment.packed', 'ld_vectura.shipment.in_transit', 'ld_vectura.shipment.delivered', 'ld_vectura.shipment.exception', 'ld_vectura.shipment.cancelled'] as $name) {
            static::assertTrue(StageEvents::isKnown($name), 'der Betrieb kann ' . $name . ' selbst anlegen');
        }
        static::assertSame(StageCatalog::INTERNAL, StageCatalog::STAGES['prepress_manual_review'][1]);
    }

    public function testProbaMappingFromTheTask(): void
    {
        $map = [];
        foreach (StageCatalog::TRIGGERS as [$event, $key, $stage]) {
            if ($event === 'proba.artwork.status_changed') {
                $map[$key] = $stage;
            }
        }
        static::assertSame('prepress_check', $map['checking']);
        static::assertSame('prepress_awaiting_data', $map['customer_action']);
        static::assertSame('prepress_question', $map['question']);
        static::assertSame('prepress_approval', $map['awaiting_approval']);
        static::assertSame('prepress_approved', $map['approved'], 'ab 1.19: nach der Freigabe nicht mehr „Bitte freigeben“');
        static::assertSame('prepress_clarification', $map['exchange_requested']);
        static::assertSame('production', $map['released']);
        static::assertSame(StageCatalog::INTERNAL, StageCatalog::STAGES[$map['manual_review']][1], 'manual_review nur intern');
    }

    /** Vertrag 1.34 (Testtag 15.12., 2610000): Proba-Fortschritt überschreibt „Wartet auf Zahlung“ beim Kunden nicht. */
    public function testHoldForPayment(): void
    {
        $unpaid = PositionState::AWAITING_PAYMENT;
        static::assertSame(true, StageRules::holdForPayment($unpaid, 'order_awaiting_payment', 'prepress_manual_review'));
        static::assertSame(true, StageRules::holdForPayment($unpaid, 'order_awaiting_payment', 'prepress_check'));
        static::assertSame(true, StageRules::holdForPayment($unpaid, 'order_awaiting_payment', 'prepress_approved'));
        static::assertSame(false, StageRules::holdForPayment($unpaid, 'order_awaiting_payment', 'prepress_awaiting_data'), 'Kunde muss handeln');
        static::assertSame(false, StageRules::holdForPayment($unpaid, 'order_awaiting_payment', 'prepress_approval'), 'Kundenfreigabe zeigen');
        static::assertSame(false, StageRules::holdForPayment($unpaid, 'order_awaiting_payment', 'payment_received'));
        static::assertSame(false, StageRules::holdForPayment(PositionState::RELEASED, 'order_awaiting_payment', 'prepress_check'), 'nach der Zahlung');
        static::assertSame(false, StageRules::holdForPayment($unpaid, 'order_received', 'prepress_check'), 'nur über „Wartet auf Zahlung“');
        foreach (StageRules::HELD_WHILE_UNPAID as $name) {
            static::assertSame(true, isset(StageCatalog::STAGES[$name]), $name);
        }
    }

    /** N23 (Umgebung 29.12., 2610117): nach dem Zahlungstor sieht der Kunde den passenden Stand statt „Wartet auf Zahlung“. */
    public function testAfterPaymentHold(): void
    {
        $wait = 'order_awaiting_payment';
        static::assertSame('', StageRules::afterPaymentHold(PositionState::AWAITING_ARTWORK, $wait, $wait, 'customer'), 'Datei fehlt: Kundenstufe zeigt Hochladen');
        static::assertSame('', StageRules::afterPaymentHold(PositionState::AWAITING_ARTWORK, $wait, 'prepress_check', 'customer'), 'Handlung vor altem Stand');
        static::assertSame('prepress_awaiting_data', StageRules::afterPaymentHold(PositionState::ARTWORK_REJECTED, $wait, $wait, 'customer'));
        static::assertSame('prepress_approval', StageRules::afterPaymentHold(PositionState::AWAITING_APPROVAL, $wait, 'prepress_check', 'customer'));
        static::assertSame('order_question', StageRules::afterPaymentHold(PositionState::AWAITING_INFO, $wait, null, null));
        static::assertSame('prepress_check', StageRules::afterPaymentHold(PositionState::ARTWORK_CHECK, $wait, 'prepress_manual_review', 'internal'), 'Ersatzstand');
        static::assertSame('prepress_approved', StageRules::afterPaymentHold(PositionState::RELEASED, $wait, 'prepress_approved', 'customer'), 'zurückgehaltener Stand');
        static::assertSame('prepress_approved', StageRules::afterPaymentHold(PositionState::RELEASED, $wait, $wait, 'customer'), 'nach Status');
        static::assertSame('prepress_check', StageRules::afterPaymentHold(PositionState::ARTWORK_CHECK, $wait, $wait, 'customer'));
        static::assertSame(null, StageRules::afterPaymentHold(PositionState::AWAITING_PAYMENT, $wait, $wait, 'customer'), 'wartet weiter');
        static::assertSame(null, StageRules::afterPaymentHold(PositionState::AWAITING_ARTWORK, 'payment_received', $wait, 'customer'), 'Kunde sieht schon anderes');
        static::assertSame(null, StageRules::afterPaymentHold(PositionState::ON_HOLD, $wait, $wait, 'customer'), 'angehalten');
        static::assertSame(null, StageRules::afterPaymentHold(PositionState::CANCELLED, $wait, $wait, 'customer'), 'storniert');
        foreach ([...array_filter(StageRules::AFTER_PAYMENT_ACTION), ...StageRules::AFTER_PAYMENT_STATE] as $name) {
            static::assertSame(StageCatalog::CUSTOMER, StageCatalog::STAGES[$name][1] ?? null, $name . ' ist ein Kundenstand im Katalog');
        }
    }

    /** Vertrag 1.19: Ersatzstand für den Kunden bei internen Ständen. */
    public function testCustomerStandIn(): void
    {
        static::assertSame('prepress_check', StageRules::standInName(StageCatalog::INTERNAL, 'prepress_manual_review'));
        static::assertSame(null, StageRules::standInName(StageCatalog::CUSTOMER, 'prepress_manual_review'), 'nur interne Stände');
        static::assertSame(null, StageRules::standInName(StageCatalog::INTERNAL, 'shipping_packing'), 'Verpackung: letzter sichtbarer bleibt');
        static::assertSame(null, StageRules::standInName(StageCatalog::INTERNAL, null));
        foreach (StageRules::CUSTOMER_STAND_IN as $internal => $standIn) {
            static::assertSame(StageCatalog::INTERNAL, StageCatalog::STAGES[$internal][1], $internal);
            static::assertSame(StageCatalog::CUSTOMER, StageCatalog::STAGES[$standIn][1], $standIn);
        }
        $check = ['id' => 'c', 'active' => true, 'visibility' => StageCatalog::CUSTOMER];
        static::assertSame(true, StageRules::useStandIn($check, 'a'));
        static::assertSame(false, StageRules::useStandIn($check, 'c'), 'Kunde sieht ihn schon');
        static::assertSame(false, StageRules::useStandIn(['active' => false] + $check, 'a'), 'inaktiv');
        static::assertSame(false, StageRules::useStandIn(['visibility' => StageCatalog::INTERNAL] + $check, 'a'), 'vom Betrieb intern gestellt');
        static::assertSame(false, StageRules::useStandIn(null, 'a'), 'gelöscht');
        static::assertSame('success', StageCatalog::STAGES['prepress_approved'][7]);
        $prepress = array_keys(array_filter(StageCatalog::STAGES, static fn (array $s): bool => $s[0] === StageCatalog::AREA_PREPRESS));
        static::assertSame(array_search('prepress_approval', $prepress, true) + 1, array_search('prepress_approved', $prepress, true), 'direkt nach Druckfreigabe');
    }

    /** Generalprobe 260163: Freigabe → neue Datei → neuer Abzug → Freigabe. */
    public function testRejectAndApproveCustomerStage(): void
    {
        $sim = new StageSimulation();
        $sim->state = PositionState::AWAITING_APPROVAL;
        $sim->event('proba.artwork.status_changed', 'awaiting_approval');
        static::assertSame(['prepress_approval', 'prepress_approval'], $sim->now());
        $sim->event('proba.artwork.status_changed', 'manual_review');
        static::assertSame(['prepress_manual_review', 'prepress_check'], $sim->now(), 'neue Datei: Kunde sieht „Prüfung“');
        $sim->event('proba.artwork.status_changed', 'awaiting_approval');
        static::assertSame(['prepress_approval', 'prepress_approval'], $sim->now());
        $sim->event('proba.artwork.status_changed', 'approved');
        static::assertSame(['prepress_approved', 'prepress_approved'], $sim->now(), 'Freigabe erteilt');
        $sim->event('ordo.position.state_changed', PositionState::SUPPLIER_ORDERED);
        static::assertSame(['production', 'production'], $sim->now());
    }

    public function testNoTriggerThatWouldUndoAStationStage(): void
    {
        foreach (StageCatalog::TRIGGERS as [$event, $key]) {
            static::assertSame(false, $event === 'opus.job.started', 'opus.job.started kommt nach opus.step.started');
            static::assertSame(false, $event === StageEvents::ORDO_STATE_CHANGED && $key === PositionState::IN_PRODUCTION, 'in_production folgt opus.job.started');
        }
    }

    public function testCatalogViolations(): void
    {
        $ok = ['technical_name' => 'production_uv', 'visibility' => 'customer', 'area' => 'production', 'color_key' => 'progress'];
        static::assertSame([], StageRules::catalogViolations($ok, true, null));
        static::assertSame(['technicalName', 'visibility', 'area', 'colorKey'], array_keys(StageRules::catalogViolations(
            ['technical_name' => 'Im Druck', 'visibility' => 'kunde', 'area' => 'lager', 'color_key' => '#1a7f37'], true, null
        )), 'kein Hex-Wert, nur semantische Farbe');
        static::assertSame([], StageRules::catalogViolations(['icon' => 'regular-truck'], false, null), 'Teil-Update ohne Pflichtfelder');
        static::assertArrayHasKey('colorKey', StageRules::catalogViolations(['color_key' => 'rot'], false, null));
        static::assertSame([], StageRules::catalogViolations(['technical_name' => 'x', 'visibility' => 'customer', 'area' => 'order'], true, null), 'ohne colorKey: Vorgabe neutral');
        static::assertSame([], StageRules::catalogViolations(['technical_name' => 'done'], false, 'done'));
        static::assertArrayHasKey('technicalName', StageRules::catalogViolations(['technical_name' => 'fertig'], false, 'done'));
        static::assertArrayHasKey('area', StageRules::catalogViolations(['technical_name' => 'x', 'visibility' => 'customer'], true, null));
    }

    // ------------------------------------------------------------------ Regeln

    public function testPickStage(): void
    {
        $t = static fn (?string $key, string $stage, bool $active = true, bool $stageActive = true): array => ['matchKey' => $key, 'active' => $active, 'stageId' => $stage, 'stageActive' => $stageActive];

        static::assertSame('lam', StageRules::pickStage([$t(null, 'prod'), $t('lamination_started', 'lam')], 'lamination_started'));
        static::assertSame('prod', StageRules::pickStage([$t(null, 'prod'), $t('lamination_started', 'lam')], 'unbekannt'), 'unbekannter Schlüssel → Rückfall');
        static::assertSame('prod', StageRules::pickStage([$t(null, 'prod'), $t('lamination_started', 'lam')], null));
        static::assertSame('prod', StageRules::pickStage([$t(null, 'prod'), $t('lamination_started', 'lam', false)], 'lamination_started'), 'inaktiver Auslöser zählt nicht');
        static::assertSame(null, StageRules::pickStage([$t(null, 'prod'), $t('lamination_started', 'lam', true, false)], 'lamination_started'), 'inaktiver Stand: nichts, kein Rückfall');
        static::assertSame(null, StageRules::pickStage([$t('checking', 'check')], 'question'));
        static::assertSame(null, StageRules::pickStage([], 'x'));
        static::assertSame('check', StageRules::pickStage([$t(' checking ', 'check')], 'checking'));
    }

    public function testAutomaticSkip(): void
    {
        $at = new \DateTimeImmutable('2026-12-03T10:00:00.500+00:00');
        $position = ['stageId' => 'check', 'area' => 'prepress', 'setAt' => $at, 'state' => PositionState::ARTWORK_CHECK, 'seenEventIds' => []];
        $prod = ['stageId' => 'prod', 'area' => 'production'];

        static::assertSame(null, StageRules::automaticSkip($position, $prod, null, null));
        static::assertSame(StageRules::SKIP_SAME, StageRules::automaticSkip($position, ['stageId' => 'check', 'area' => 'prepress'], null, null));
        static::assertSame(StageRules::SKIP_DUPLICATE, StageRules::automaticSkip(['seenEventIds' => ['e1']] + $position, $prod, 'e1', null));
        static::assertSame(null, StageRules::automaticSkip(['seenEventIds' => ['e1']] + $position, $prod, 'e2', null));
        static::assertSame(StageRules::SKIP_OUTDATED, StageRules::automaticSkip($position, $prod, null, new \DateTimeImmutable('2026-12-03T10:59:59+01:00')));
        static::assertSame(StageRules::SKIP_OUTDATED, StageRules::automaticSkip($position, $prod, null, new \DateTimeImmutable('2026-12-03T11:00:00.499+01:00')), '1 ms früher ist veraltet');
        static::assertSame(null, StageRules::automaticSkip($position, $prod, null, new \DateTimeImmutable('2026-12-03T11:00:00.500+01:00')), 'gleiche Zeit (andere Zeitzone) ist nicht veraltet');
        static::assertSame(StageRules::SKIP_DONE, StageRules::automaticSkip(['stageId' => 'done', 'area' => 'done'] + $position, $prod, null, null));
        static::assertSame(StageRules::SKIP_BACK_TO_ORDER, StageRules::automaticSkip($position, ['stageId' => 'paid', 'area' => 'order'], null, null));
        static::assertSame(null, StageRules::automaticSkip(['stageId' => 'received', 'area' => 'order'] + $position, ['stageId' => 'paid', 'area' => 'order'], null, null));
        static::assertSame(null, StageRules::automaticSkip(['stageId' => null, 'area' => null, 'setAt' => null] + $position, ['stageId' => 'paid', 'area' => 'order'], null, null));
        static::assertSame(StageRules::SKIP_CANCELLED, StageRules::automaticSkip(['state' => PositionState::CANCELLED] + $position, $prod, null, null));
        $received = ['stageId' => 'received', 'area' => 'order', 'technicalName' => StageRules::RECEIVED_STAGE];
        static::assertSame(StageRules::SKIP_ALREADY_STARTED, StageRules::automaticSkip(['stageId' => 'awaiting', 'area' => 'order', 'state' => PositionState::AWAITING_PAYMENT] + $position, $received, null, null), 'Vorkasse: „Wartet auf Zahlung“ bleibt (260106)');
        static::assertSame(null, StageRules::automaticSkip(['stageId' => null, 'area' => null, 'setAt' => null] + $position, $received, null, null), 'Eingang als erster Stand');
        static::assertSame(null, StageRules::automaticSkip(['stageId' => 'prod', 'area' => 'production'] + $position, ['stageId' => 'error', 'area' => 'prepress'], null, null), 'Datenfehler in der Produktion darf zurück in die Druckvorstufe');
    }

    /** Regel 7 (Vertrag 1.4): kein Rücksprung nach dem Versand (Opus-Test 10011/10350). */
    public function testNoStepBackAfterShipping(): void
    {
        $later = new \DateTimeImmutable('2026-12-05T10:00:10+00:00');
        $shipped = ['stageId' => 's-shipping_shipped', 'technicalName' => 'shipping_shipped', 'area' => 'shipping', 'setAt' => new \DateTimeImmutable('2026-12-05T10:00:00+00:00'),
            'state' => PositionState::IN_PRODUCTION, 'seenEventIds' => []];
        $t = static fn (string $name): array => ['stageId' => 's-' . $name, 'technicalName' => $name, 'area' => StageCatalog::STAGES[$name][0] ?? 'shipping'];

        // Stand „Versendet“ (interne Position, technisch noch in Produktion): neueres opus.job.finished setzt nicht zurück
        foreach (['shipping_handover', 'shipping_packing', 'shipping_collect_waiting', 'shipping_pickup_ready', 'production_cutting', 'prepress_error'] as $back) {
            static::assertSame(StageRules::SKIP_AFTER_SHIPPED, StageRules::automaticSkip($shipped, $t($back), null, $later), $back);
        }
        static::assertSame(null, StageRules::automaticSkip($shipped, $t('done'), null, $later), 'Abschluss bleibt erlaubt');
        // „Abholbereit“ ist auch ein End-Stand: nur noch Versendet oder Abschluss
        $pickup = ['stageId' => 's-shipping_pickup_ready', 'technicalName' => 'shipping_pickup_ready'] + $shipped;
        static::assertSame(StageRules::SKIP_AFTER_SHIPPED, StageRules::automaticSkip($pickup, $t('shipping_handover'), null, $later));
        static::assertSame(null, StageRules::automaticSkip($pickup, $t('shipping_shipped'), null, $later));
        // technisch versendet/zugestellt, Stand noch früher: nur Versendet oder Abschluss
        foreach ([PositionState::SHIPPED, PositionState::DELIVERED] as $state) {
            $handover = ['stageId' => 's-shipping_handover', 'technicalName' => 'shipping_handover', 'state' => $state] + $shipped;
            static::assertSame(StageRules::SKIP_AFTER_SHIPPED, StageRules::automaticSkip($handover, $t('shipping_packing'), null, $later), $state);
            static::assertSame(StageRules::SKIP_AFTER_SHIPPED, StageRules::automaticSkip($handover, $t('shipping_pickup_ready'), null, $later), $state);
            static::assertSame(null, StageRules::automaticSkip($handover, $t('shipping_shipped'), null, $later), $state);
            static::assertSame(null, StageRules::automaticSkip($handover, $t('done'), null, $later), $state);
            // alte Aufrufe ohne technische Namen: der Status reicht
            static::assertSame(StageRules::SKIP_AFTER_SHIPPED, StageRules::automaticSkip(['state' => $state, 'stageId' => 'x', 'area' => 'production', 'setAt' => null, 'seenEventIds' => []], ['stageId' => 'y', 'area' => 'shipping'], null, null));
        }
        // vor dem Versand im Versand hin und her: erlaubt (Wartet ↔ Verpackung, Übergabe)
        $packing = ['stageId' => 's-shipping_collect_waiting', 'technicalName' => 'shipping_collect_waiting'] + $shipped;
        static::assertSame(null, StageRules::automaticSkip($packing, $t('shipping_packing'), null, $later));
        static::assertSame(null, StageRules::automaticSkip(['technicalName' => 'shipping_handover', 'stageId' => 'h'] + $shipped, $t('shipping_packing'), null, $later));
        // Reihenfolge: Storno und Doppel zuerst
        static::assertSame(StageRules::SKIP_SAME, StageRules::automaticSkip($shipped, $t('shipping_shipped'), null, $later));
        static::assertSame(StageRules::SKIP_CANCELLED, StageRules::automaticSkip(['state' => PositionState::CANCELLED] + $shipped, $t('shipping_handover'), null, $later));

        // Ablauf 10011/10350: Vectura „Versendet“, 10 s später opus.job.finished
        $sim = new StageSimulation();
        $sim->event('opus.step.started', 'packing_started');
        $sim->event('ld_vectura.shipment.shipped', null);
        $sim->event('opus.job.finished', null);
        $sim->event('opus.step.finished', 'shipping_ready');
        $sim->event('ld_vectura.pickup.ready', null);
        static::assertSame(['shipping_shipped', 'shipping_shipped'], $sim->now(), 'bleibt Versendet');
        $sim->state = PositionState::SHIPPED;
        $sim->event('ordo.position.state_changed', PositionState::READY_TO_SHIP);
        $sim->event('ordo.order.completed', null);
        static::assertSame(['shipping_packing', 'shipping_shipped', 'done'], $sim->log);
    }

    /** Teilversand (KONZEPT E34, Vertrag 1.5): „Teilweise versendet“ ist ein End-Stand für Regel 7, Auslöser mit `partial`. */
    public function testPartiallyShipped(): void
    {
        static::assertSame([StageCatalog::AREA_SHIPPING, StageCatalog::CUSTOMER, 'Teilweise versendet', 'Partially shipped'], \array_slice(StageCatalog::STAGES['shipping_partially_shipped'], 0, 4));
        static::assertContains(['ld_vectura.shipment.shipped', StageCatalog::KEY_PARTIAL, 'shipping_partially_shipped'], StageCatalog::TRIGGERS);
        static::assertSame([['ld_vectura.shipment.shipped', StageCatalog::KEY_PARTIAL, 'shipping_partially_shipped']],
            array_map(static fn (array $e, string $stage): array => [$e[0], $e[1], $stage], StageCatalog::PARTIAL_SHIPPING, array_keys(StageCatalog::PARTIAL_SHIPPING)));
        static::assertSame(StageEvents::VECTURA_SHIPPED, StageCatalog::PARTIAL_SHIPPING['shipping_partially_shipped'][0]);
        static::assertContains('shipping_partially_shipped', StageRules::SHIPPING_END_STAGES);

        $t = static fn (string $name): array => ['stageId' => 's-' . $name, 'technicalName' => $name, 'area' => StageCatalog::STAGES[$name][0]];
        $partial = ['stageId' => 's-shipping_partially_shipped', 'technicalName' => 'shipping_partially_shipped', 'area' => 'shipping', 'setAt' => null,
            'state' => PositionState::IN_PRODUCTION, 'seenEventIds' => []];
        foreach (['shipping_handover', 'shipping_packing', 'shipping_collect_waiting', 'shipping_pickup_ready', 'production_cutting'] as $back) {
            static::assertSame(StageRules::SKIP_AFTER_SHIPPED, StageRules::automaticSkip($partial, $t($back), null, null), $back);
        }
        static::assertSame(null, StageRules::automaticSkip($partial, $t('shipping_shipped'), null, null), 'Rest versendet → Versendet');
        static::assertSame(null, StageRules::automaticSkip($partial, $t('done'), null, null));
        static::assertSame(StageRules::SKIP_SAME, StageRules::automaticSkip($partial, $t('shipping_partially_shipped'), null, null), 'zweite Teilmenge: kein neuer Eintrag');
        // vom Versendet-Stand nicht zurück auf Teilweise (z. B. verspätete Teilmeldung)
        $shipped = ['stageId' => 's-shipping_shipped', 'technicalName' => 'shipping_shipped'] + $partial;
        static::assertSame(StageRules::SKIP_AFTER_SHIPPED, StageRules::automaticSkip($shipped, $t('shipping_partially_shipped'), null, null));

        // Ablauf: Verpackung, erste Teilmenge, Opus meldet fertig, Rest
        $sim = new StageSimulation();
        $sim->event('opus.step.started', 'packing_started');
        $sim->event('ld_vectura.shipment.shipped', StageCatalog::KEY_PARTIAL);
        static::assertSame(['shipping_partially_shipped', 'shipping_partially_shipped'], $sim->now(), 'kundensichtbar');
        $sim->event('opus.job.finished', null);
        $sim->event('ld_vectura.shipment.shipped', StageCatalog::KEY_PARTIAL);
        static::assertSame('shipping_partially_shipped', $sim->now()[0], 'bleibt Teilweise versendet');
        $sim->event('ld_vectura.shipment.shipped', null);
        static::assertSame(['shipping_packing', 'shipping_partially_shipped', 'shipping_shipped'], $sim->log);
    }

    /**
     * Opus (Auskunft Opus Kern): step.finished und step.ready mit gleicher Zeit, dann step.started +1 ms – alle drei greifen.
     * Ordo speichert als Zeit des Stands die Ereigniszeit (StageService::apply), nicht die Verarbeitungszeit.
     */
    public function testOpusSequenceWithEqualAndOneMillisecondTimes(): void
    {
        $position = ['stageId' => 'laminating', 'area' => 'production', 'setAt' => new \DateTimeImmutable('2026-11-30T09:42:00.000Z'), 'state' => PositionState::IN_PRODUCTION, 'seenEventIds' => []];
        $events = [
            ['opus.step.finished', 'laminated', '2026-11-30T10:45:00.120+01:00'],
            ['opus.step.ready', 'ready_cut', '2026-11-30T10:45:00.120+01:00'],
            ['opus.step.started', 'cutting', '2026-11-30T10:45:00.121+01:00'],
        ];
        $applied = [];
        foreach ($events as [$name, $stage, $at]) {
            $occurredAt = new \DateTimeImmutable($at);
            if (StageRules::automaticSkip($position, ['stageId' => $stage, 'area' => 'production'], null, $occurredAt) === null) {
                $applied[] = $name;
                // wie StageService::write: stage_set_at = occurredAt in UTC
                $position = ['stageId' => $stage, 'setAt' => $occurredAt->setTimezone(new \DateTimeZone('UTC'))] + $position;
            }
        }
        static::assertSame(['opus.step.finished', 'opus.step.ready', 'opus.step.started'], $applied);
        static::assertSame('cutting', $position['stageId']);
        static::assertSame(StageRules::SKIP_OUTDATED, StageRules::automaticSkip($position, ['stageId' => 'late', 'area' => 'production'], null, new \DateTimeImmutable('2026-11-30T10:45:00.120+01:00')), 'danach ist die ältere Zeit veraltet');
        static::assertSame(StageRules::millis(new \DateTimeImmutable('2026-11-30T09:45:00.121Z')), StageRules::millis(new \DateTimeImmutable('2026-11-30T10:45:00.121+01:00')), 'Zeitzone egal');
        static::assertSame(1, StageRules::millis(new \DateTimeImmutable('2026-11-30T09:45:00.121Z')) - StageRules::millis(new \DateTimeImmutable('2026-11-30T09:45:00.120Z')));
    }

    public function testManualRules(): void
    {
        $active = ['active' => true];
        static::assertSame('Kunde hat angerufen', StageRules::assertManual($active, 'a', 'b', ' Kunde hat angerufen '));
        foreach ([
            [$active, 'a', 'b', ' ', 'Bitte einen Grund angeben.'],
            [$active, 'a', 'b', null, 'Bitte einen Grund angeben.'],
            [$active, 'a', 'b', str_repeat('x', 501), 'Der Grund darf höchstens 500 Zeichen lang sein.'],
            [null, 'a', 'b', 'Grund', 'Unbekannter Stand.'],
            [['active' => false], 'a', 'b', 'Grund', 'Dieser Stand ist nicht aktiv.'],
            [$active, 'b', 'b', 'Grund', 'Dieser Stand ist schon gesetzt.'],
        ] as [$stage, $current, $target, $reason, $message]) {
            try {
                StageRules::assertManual($stage, $current, $target, $reason);
                static::assertSame($message, 'keine Ausnahme');
            } catch (\InvalidArgumentException $e) {
                static::assertSame($message, $e->getMessage());
            }
        }
        static::assertTrue(StageRules::customerChanged(StageCatalog::CUSTOMER));
        static::assertSame(false, StageRules::customerChanged(StageCatalog::INTERNAL));
    }

    // ------------------------------------------------------------------ Ereignisse lesen

    public function testOpusEventFromContract(): void
    {
        $read = StageEvents::read('opus.step.started', self::opus(self::OPUS_STARTED));
        static::assertSame('opus.step.started', $read['eventName']);
        static::assertSame('lamination_started', $read['matchKey']);
        static::assertSame([self::LINE], $read['lineItemIds']);
        static::assertSame([], $read['orderIds']);
        static::assertSame('2026-11-30T10:42:00+01:00', $read['meta']['occurredAt']);
        static::assertSame(['type' => 'user', 'name' => 'Max Muster', 'userId' => '0196000000007000800000000000e001'], $read['meta']['actor']);
        static::assertSame(null, $read['meta']['eventId']);

        $blocked = StageEvents::read('opus.step.blocked', self::opus(['name' => 'opus.step.blocked', 'statusKey' => null, 'blockReasonCode' => 'data_error',
            'blockReason' => 'Schrift nicht eingebettet', 'customerActionRequired' => true] + self::OPUS_STARTED));
        static::assertSame('data_error', $blocked['matchKey']);
        static::assertSame('Schrift nicht eingebettet', $blocked['meta']['reason']);

        $cancelled = StageEvents::read('opus.job.cancelled', self::opus(['name' => 'opus.job.cancelled', 'statusKey' => null, 'cancelReasonCode' => 'target_changed',
            'cancelReason' => 'Umgeleitet an Druckerei Muster: Maschine defekt'] + self::OPUS_STARTED));
        static::assertSame('target_changed', $cancelled['matchKey']);

        $finished = StageEvents::read('opus.job.finished', self::opus(['name' => 'opus.job.finished', 'statusKey' => null] + self::OPUS_STARTED));
        static::assertSame(null, $finished['matchKey']);
        static::assertSame([self::LINE], $finished['lineItemIds']);
    }

    /**
     * Opus 0.8 Umleiten (sw6-opus main 61a321a, Kopie in tests/fixtures/opus-0.8): nur Protokoll je Position, kein Stand.
     */
    public function testOpusRerouted(): void
    {
        $dir = \dirname(__DIR__) . '/fixtures/opus-0.8/';
        $reprint = json_decode((string) file_get_contents($dir . 'step-rerouted-reprint.json'), true);
        $dataCheck = json_decode((string) file_get_contents($dir . 'step-rerouted-data-check.json'), true);
        static::assertSame(false, StageEvents::isKnown('opus.step.rerouted'), 'kein Auslöser: Umleiten setzt nie einen Stand');
        static::assertContains(StageEvents::OPUS_REROUTED, StageEvents::NAMES, 'Ordo hört trotzdem darauf (Protokoll)');
        static::assertSame(null, StageEvents::read('opus.step.rerouted', self::opus($reprint)), 'kein Stand aus dem Umleiten');
        static::assertSame(null, StageEvents::readRerouted('opus.step.started', self::opus($reprint)), 'nur opus.step.rerouted');

        $read = StageEvents::readRerouted('opus.step.rerouted', self::opus($reprint));
        static::assertSame([$reprint['lineItemId']], $read['lineItemIds']);
        static::assertSame('Verschoben von Laminieren nach Druck: Neu drucken: Laminat wellt', $read['message']);
        static::assertSame([
            'eventId' => '01960000000070008000000000009801', 'name' => 'opus.step.rerouted', 'occurredAt' => '2026-11-30T11:05:00+01:00',
            'actor' => ['type' => 'user', 'name' => 'Max Muster', 'userId' => '0196000000007000800000000000e001'],
            'jobId' => '0196000000007000800000000000a001', 'jobNumber' => '10061-1',
            'stepId' => '0196000000007000800000000000b104', 'fromStepId' => '0196000000007000800000000000b104', 'stationId' => '01960000000070008000000000005104', 'stationName' => 'Laminieren',
            'toStepId' => '0196000000007000800000000000b108', 'toStationId' => '01960000000070008000000000005103', 'toStationName' => 'Druck',
            'reasonCode' => 'reprint', 'reason' => 'Neu drucken: Laminat wellt', 'toDataCheck' => false,
            'fromStatusKey' => 'lamination_started', 'toStatusKey' => 'print_started', 'versionId' => '0196000000007000800000000000aa61',
            'newStepIds' => ['0196000000007000800000000000b108', '0196000000007000800000000000b109'], 'skippedStepIds' => [],
        ], $read['payload']);

        $check = StageEvents::readRerouted('opus.step.rerouted', self::opus($dataCheck));
        static::assertSame('Verschoben von Laminieren nach Datenprüfung: Daten fehlerhaft: Schnittkontur fehlt, Kunde liefert neu', $check['message']);
        static::assertSame(true, $check['payload']['toDataCheck']);
        static::assertSame('data_error', $check['payload']['reasonCode']);
        static::assertSame(4, \count($check['payload']['newStepIds']));
        static::assertSame('01960000000070008000000000009802', $check['payload']['eventId'], 'eventId je Ereignis');
        static::assertSame('0196000000007000800000000000b104', $check['payload']['stepId'], 'Ausgangsschritt aus reroute.fromStepId');
        $older = $reprint;
        unset($older['eventId'], $older['reroute']['fromStepId'], $older['reroute']['versionId']);
        static::assertSame(['eventId' => null, 'stepId' => '0196000000007000800000000000b104', 'fromStepId' => null, 'versionId' => null],
            array_intersect_key(StageEvents::readRerouted('opus.step.rerouted', self::opus($older))['payload'], ['eventId' => 1, 'stepId' => 1, 'fromStepId' => 1, 'versionId' => 1]), 'Stand 9a46549: ohne eventId, fromStepId, versionId');
        static::assertSame(null, StageEvents::read('opus.step.rerouted', self::opus($dataCheck)), 'Stand bei toDataCheck kommt von Proba');

        static::assertSame('opus-e1', StageEvents::readRerouted('opus.step.rerouted', self::opus(['eventId' => ' opus-e1 '] + $reprint))['payload']['eventId'], 'eventId, wenn Opus sie mitschickt');
        static::assertSame(null, StageEvents::readRerouted('opus.step.rerouted', self::opus(['lineItemId' => null] + $reprint)), 'ohne Position kein Eintrag');
        $bare = StageEvents::readRerouted('opus.step.rerouted', self::opus(['name' => 'opus.step.rerouted', 'lineItemId' => self::LINE, 'note' => 'Folie gerissen']));
        static::assertSame('Verschoben: Folie gerissen', $bare['message'], 'fehlende Teile entfallen, Hinweis als Grund');
        static::assertSame(['eventId' => null, 'actor' => null, 'toDataCheck' => false, 'newStepIds' => []],
            array_intersect_key($bare['payload'], ['eventId' => 1, 'actor' => 1, 'toDataCheck' => 1, 'newStepIds' => 1]));
        static::assertSame('Verschoben von A nach B', StageEvents::reroutedMessage('A', 'B', null));

        $status = json_decode((string) file_get_contents($dir . 'for-order-rerouted.json'), true);
        static::assertSame(true, $status[0]['offRoute'], 'Opus JobStatusProvider 0.8 hat offRoute; Ordo liest den Provider nicht, leitet aus opus_rerouted ab');
    }

    /**
     * Alle Ereignisse aus Opus `docs/contract/fixtures/events/v06` (Kopie in tests/fixtures/opus-0.6), wie sie
     * `getValues()['opus']` liefert.
     */
    public function testRealOpusEvents(): void
    {
        $files = glob(\dirname(__DIR__) . '/fixtures/opus-0.6/*.json') ?: [];
        static::assertSame(10, \count($files), 'Opus-Beispielfälle 0.6');
        $names = [];
        foreach ($files as $file) {
            $values = json_decode((string) file_get_contents($file), true);
            $name = $values['name'];
            $names[$name] = true;
            static::assertTrue(StageEvents::isKnown($name), 'Ordo hört auf ' . $name);
            $read = StageEvents::read($name, self::opus($values));
            static::assertSame($name, $read['eventName'], basename($file));
            static::assertSame([$values['lineItemId']], $read['lineItemIds'], basename($file));
            static::assertSame($values['occurredAt'], $read['meta']['occurredAt'], basename($file));
            static::assertSame($values['actor']['type'], $read['meta']['actor']['type'], basename($file));
            $expected = match (true) {
                \in_array($name, ['opus.step.blocked', 'opus.step.unblocked', 'opus.step.problem_reported'], true) => $values['blockReasonCode'],
                $name === 'opus.job.cancelled' => $values['cancelReasonCode'],
                default => $values['statusKey'],
            };
            static::assertSame($expected, $read['matchKey'], basename($file));
        }
        static::assertArrayHasKey('opus.step.problem_reported', $names);

        $problem = StageEvents::read('opus.step.problem_reported', self::opus(json_decode((string) file_get_contents(\dirname(__DIR__) . '/fixtures/opus-0.6/step-problem-reported-data-error.json'), true)));
        static::assertSame('data_error', $problem['matchKey']);
        static::assertSame('Datenfehler: Schnittkontur fehlt', $problem['meta']['reason']);

        // kommt direkt nach opus.step.blocked mit denselben Werten: ohne eigenen Auslöser kein zweiter Wechsel
        $sim = new StageSimulation();
        $sim->event('opus.step.started', 'lamination_started');
        $sim->event('opus.step.blocked', 'data_error');
        $sim->event('opus.step.problem_reported', 'data_error');
        static::assertSame(['production_laminating', 'prepress_error'], $sim->log);
        $sim->event('opus.step.blocked', 'exchange');
        static::assertSame('prepress_error', $sim->now()[0], 'Datentausch: Stand kommt von Proba, nicht von Opus');
        foreach (StageCatalog::TRIGGERS as [$event]) {
            static::assertSame(false, $event === 'opus.step.problem_reported', 'kein Auslöser für problem_reported');
        }

        // Opus 0.14: Systemgrund data_missing (REKLA-/ND-Job ohne freigegebene Daten) → kein Stand, kein prepress_error
        $missing = StageEvents::read('opus.step.blocked', self::opus(['name' => 'opus.step.blocked', 'statusKey' => null, 'blockReasonCode' => 'data_missing',
            'blockReason' => 'Daten noch nicht freigegeben', 'customerActionRequired' => false] + self::OPUS_STARTED));
        static::assertSame('data_missing', $missing['matchKey']);
        foreach (StageCatalog::TRIGGERS as [$event, $key]) {
            static::assertSame(false, $event === 'opus.step.blocked' && $key === 'data_missing', 'kein Auslöser für data_missing');
        }
        $sim = new StageSimulation();
        $sim->event('opus.step.started', 'lamination_started');
        $sim->event('opus.step.blocked', 'data_missing');
        static::assertSame(['production_laminating'], $sim->log);
    }

    public function testVecturaEventFromContract(): void
    {
        // PHP-Ereignis ShipmentStatusEvent (getKey/getPayload), Ordo hört auf den Klassennamen als String
        $event = new class(self::VECTURA_SHIPPED) {
            public function __construct(private readonly array $payload)
            {
            }

            public function getKey(): string
            {
                return $this->payload['key'];
            }

            public function getPayload(): array
            {
                return $this->payload;
            }
        };
        $read = StageEvents::read(StageEvents::VECTURA_EVENT_CLASS, $event);
        static::assertSame('ld_vectura.shipment.shipped', $read['eventName']);
        static::assertSame([self::LINE, self::LINE2], $read['lineItemIds']);
        static::assertSame(null, $read['matchKey']);
        static::assertSame('0196000000007000800000000000aa01', $read['meta']['eventId']);
        static::assertSame(['type' => 'integration', 'name' => 'Opus', 'userId' => null], $read['meta']['actor']);
        static::assertSame(['00340434'], $read['meta']['trackingCodes'], 'Sendungsnummer aus dem Ereignis');
        static::assertSame(['A', 'B'], StageEvents::trackingCodes([' A ', '', 'B', 'A', 7, null]));
        static::assertSame(['X'], StageEvents::trackingCodes('["X"]'), 'JSON aus order_delivery.tracking_codes');
        static::assertSame([], StageEvents::trackingCodes(null));
        static::assertSame(20, \count(StageEvents::trackingCodes(array_map('strval', range(1, 30)))));

        // gleichnamiges Flow-Ereignis: gleicher Inhalt, nur über getValues()
        $flow = self::values(['shipment' => ['key' => 'ld_vectura.shipment.cancelled', 'reasonCode' => 'wrong_address', 'reason' => 'Adresse unbekannt', 'customerActionRequired' => true] + self::VECTURA_SHIPPED]);
        $read = StageEvents::read('ld_vectura.shipment.cancelled', $flow);
        static::assertSame('wrong_address', $read['matchKey']);
        static::assertSame('Adresse unbekannt', $read['meta']['reason']);

        static::assertSame(null, StageEvents::read(StageEvents::VECTURA_EVENT_CLASS, new \stdClass()), 'ohne getKey nichts');
    }

    public function testProbaShopwareAndOrdoEvents(): void
    {
        $proba = new class {
            public function getArtwork(): array
            {
                return ['id' => 'x', 'lineItemId' => strtoupper(StageTest::line()), 'orderId' => StageTest::order(), 'status' => 'checking',
                    'previousStatus' => 'in_work', 'reason' => null, 'actor' => 'system', 'actorType' => 'system'];
            }
        };
        $read = StageEvents::read('proba.artwork.status_changed', $proba);
        static::assertSame('checking', $read['matchKey']);
        static::assertSame([self::LINE], $read['lineItemIds'], 'IDs klein');
        static::assertSame(['type' => 'system', 'name' => null, 'userId' => null], $read['meta']['actor']);

        $paid = new class {
            public function getOrderId(): string
            {
                return StageTest::order();
            }
        };
        $read = StageEvents::read('state_enter.order_transaction.state.paid', $paid);
        static::assertSame([], $read['lineItemIds']);
        static::assertSame([self::ORDER], $read['orderIds'], 'Shopware: alle Positionen der Bestellung');

        $state = new class {
            public string $positionId = StageTest::POSITION_ID;
            public ?string $to = 'shipped';
        };
        $read = StageEvents::read(StageEvents::ORDO_STATE_CHANGED, $state);
        static::assertSame([self::POSITION], $read['positionIds']);
        static::assertSame('shipped', $read['matchKey']);

        static::assertSame(null, StageEvents::read('proba.artwork.uploaded', $proba), 'nicht im Katalog');
        static::assertSame(null, StageEvents::read('opus.step.started', new \stdClass()), 'ohne Position nichts');
        static::assertSame(null, StageEvents::read('opus.step.started', self::opus(['lineItemId' => 'kaputt', 'orderId' => null] + self::OPUS_STARTED)));
    }

    public function testPartnerportalEvents(): void
    {
        $payload = ['eventId' => 'pp-1', 'name' => 'ld_partnerportal.reorder.placed', 'orderId' => self::ORDER, 'lineItemIds' => [self::LINE2],
            'actorType' => 'customer', 'actor' => 'Erika Muster', 'occurredAt' => '2026-12-03T15:00:00+01:00', 'data' => ['sourceOrderNumber' => '10042']];
        $read = StageEvents::read('ld_partnerportal.reorder.placed', self::payload($payload));
        static::assertSame([self::LINE2], $read['lineItemIds']);
        static::assertSame([], $read['orderIds']);
        static::assertSame('pp-1', $read['meta']['eventId']);
        static::assertSame(['type' => 'customer', 'name' => 'Erika Muster', 'userId' => null], $read['meta']['actor']);

        $whole = StageEvents::read('ld_partnerportal.reorder.placed', self::payload(['lineItemIds' => []] + $payload));
        static::assertSame([], $whole['lineItemIds']);
        static::assertSame([self::ORDER], $whole['orderIds'], 'leer = ganze Bestellung');

        $sim = new StageSimulation();
        $sim->event('ld_partnerportal.reorder.placed', null);
        static::assertSame(['order_reorder', 'order_reorder'], $sim->now(), 'Nachbestellung, kundensichtbar');

        // Kommission und Referenz: nur Protokoll, nie Stand
        static::assertSame(null, StageEvents::read('ld_partnerportal.commission.changed', self::payload($payload)));
        $protocol = StageEvents::readProtocol('ld_partnerportal.commission.changed', self::payload(['name' => 'ld_partnerportal.commission.changed', 'data' => ['old' => 'A', 'new' => 'B']] + $payload));
        static::assertSame('partnerportal_commission_changed', $protocol['type']);
        static::assertSame(self::ORDER, $protocol['orderId']);
        static::assertSame(['eventId' => 'pp-1', 'name' => 'ld_partnerportal.commission.changed', 'lineItemIds' => [self::LINE2], 'actorType' => 'customer',
            'actor' => 'Erika Muster', 'occurredAt' => '2026-12-03T15:00:00+01:00', 'data' => ['old' => 'A', 'new' => 'B']], $protocol['payload']);
        static::assertSame('partnerportal_reference_changed', StageEvents::readProtocol('ld_partnerportal.order.reference_changed', self::payload($payload))['type']);
        static::assertSame(null, StageEvents::readProtocol('ld_partnerportal.reorder.placed', self::payload($payload)), 'Nachbestellung ist kein reines Protokoll');
        static::assertSame(null, StageEvents::readProtocol('ld_partnerportal.commission.changed', self::payload(['orderId' => null] + $payload)));
        foreach (array_keys(StageEvents::PROTOCOL_ONLY) as $name) {
            static::assertSame(false, StageEvents::isKnown($name), 'kein Auslöser für ' . $name);
        }
    }

    public function testOrderStageAndVisibility(): void
    {
        $stage = static fn (string $key, string $area, int $sort): array => ['id' => $key, 'key' => $key, 'name' => $key, 'customerText' => null, 'area' => $area,
            'sort' => $sort, 'colorKey' => 'info', 'icon' => null, 'visibility' => 'customer', 'since' => null, 'source' => 'manual'];
        $shipped = $stage('shipping_shipped', 'shipping', 30);
        $check = $stage('prepress_check', 'prepress', 20);
        $received = $stage('prepress_received', 'prepress', 10);
        static::assertSame($received, PositionStageProvider::orderStage([$shipped, $check, null, $received]), 'kleinster Bereich, dann kleinstes sort');
        static::assertSame($shipped, PositionStageProvider::orderStage([null, $shipped]));
        static::assertSame(null, PositionStageProvider::orderStage([null]));
        static::assertSame(null, PositionStageProvider::orderStage([]));

        static::assertSame('customer', PositionStageProvider::visibility('customer'));
        static::assertSame('internal', PositionStageProvider::visibility('internal'));
        try {
            PositionStageProvider::visibility('all');
            static::assertSame('Ausnahme', 'keine');
        } catch (\InvalidArgumentException) {
            static::assertTrue(true);
        }
        static::assertSame('manual', PositionStageProvider::source(null));
        static::assertSame('opus.step.started', PositionStageProvider::source('opus.step.started'));

        $present = PositionStageProvider::present(['id' => 'x', 'key' => 'done', 'technicalName' => 'done', 'name' => 'Abgeschlossen', 'customerText' => ' ', 'area' => 'done',
            'sort' => 10, 'colorKey' => 'success', 'icon' => 'regular-check-circle', 'visibility' => 'customer', 'active' => true], '2026-12-03T10:00:00+00:00', 'manual');
        static::assertSame(['id', 'key', 'name', 'customerText', 'area', 'sort', 'colorKey', 'icon', 'visibility', 'since', 'source', 'trackingCodes'], array_keys($present), 'Felder laut Vertrag');
        static::assertSame(null, $present['customerText'], 'leerer Kundentext → null');
        static::assertSame([], $present['trackingCodes']);
        static::assertSame(['1Z'], PositionStageProvider::present(['area' => 'shipping'] + $shipped, null, 'manual', ['1Z'])['trackingCodes']);
        static::assertSame([], PositionStageProvider::present($check, null, 'manual', ['1Z'])['trackingCodes'], 'nur Versand und Abgeschlossen');

        $lines = [self::LINE => self::ORDER, self::LINE2 => self::ORDER];
        static::assertSame([self::LINE => ['E-1'], self::LINE2 => ['D-1', 'S-1']], PositionStageProvider::mergeTracking($lines,
            [self::LINE => ['E-1']], [self::LINE => ['D-1'], self::LINE2 => ['D-1']], [self::ORDER => ['S-1', 'D-1']]), 'Ereignis vor Lieferung und Lieferant');
        static::assertSame([self::LINE => [], self::LINE2 => []], PositionStageProvider::mergeTracking($lines, [], [], []));
        static::assertSame([self::LINE => ['L-1'], self::LINE2 => ['L-2']], PositionStageProvider::mergeTracking($lines, [], [],
            [self::ORDER => ['S-1']], [self::LINE2 => ['L-2'], self::LINE => ['L-1']]), 'ab 0.8 je Position, ohne Bestellnummern');
        // Shop-Test 10012: Vectura schreibt alle Nummern in eine Lieferung für beide Positionen, lineItemTracking je Position
        static::assertSame([self::LINE => ['A1', 'A2'], self::LINE2 => ['B1']], PositionStageProvider::mergeTracking($lines, [],
            [self::LINE => ['A1', 'A2', 'B1'], self::LINE2 => ['A1', 'A2', 'B1']], [self::ORDER => ['A1', 'A2', 'B1']],
            [self::LINE => ['A1', 'A2'], self::LINE2 => ['B1']]), 'nur die Nummern der Position, nicht die der Lieferung');
        static::assertSame([self::LINE => ['A1', 'A2'], self::LINE2 => ['A1', 'A2', 'B1']], PositionStageProvider::mergeTracking($lines, [],
            [self::LINE => ['A1', 'A2', 'B1'], self::LINE2 => ['A1', 'A2', 'B1']], [], [self::LINE => ['A1', 'A2'], self::LINE2 => []]),
            'Position ohne lineItemTracking-Nummern: wie bisher aus der Lieferung');
        static::assertSame([self::LINE => ['E-1'], self::LINE2 => ['B1']], PositionStageProvider::mergeTracking($lines, [self::LINE => ['E-1']],
            [], [], [self::LINE => ['A1'], self::LINE2 => ['B1']]), 'Ereignis geht weiter vor');
    }

    public function testStateFlowEventIsDispatchedAfterTheTransition(): void
    {
        $source = (string) file_get_contents(\dirname(__DIR__, 2) . '/src/Service/OrderFileService.php');
        $internal = strpos($source, 'new PositionStateChangedEvent(');
        $flow = strpos($source, 'new PositionStateFlowEvent(');
        $log = strpos($source, "'state_changed', \$reason ?: null");
        static::assertTrue($internal !== false && $flow !== false && $log !== false && $log < $internal && $internal < $flow, 'nach Protokoll und internem Ereignis');
        static::assertTrue(str_contains($source, '$this->dispatcher->dispatch($event, $event->getName());'), 'unter dem Namen gesendet');
        $flowCollector = (string) file_get_contents(\dirname(__DIR__, 2) . '/src/Subscriber/FlowEventCollectorSubscriber.php');
        static::assertTrue(str_contains($flowCollector, 'PositionStateFlowEvent::class'), 'im Flow Builder');
    }

    public function testStateFlowEventWithShopware(): void
    {
        if (!interface_exists(\Shopware\Core\Framework\Event\FlowEventAware::class)) {
            static::markTestSkipped('braucht Shopware');
        }
        $values = ['positionId' => self::POSITION, 'lineItemId' => self::LINE, 'orderId' => self::ORDER, 'from' => 'in_production', 'to' => 'cancelled',
            'reason' => 'Kunde storniert', 'actor' => 'Max Muster'];
        $event = new \Lohndruckerei\Ordo\Event\PositionStateFlowEvent($values, \Shopware\Core\Framework\Context::createDefaultContext());
        static::assertSame('ordo.position.state_changed', $event->getName());
        static::assertSame(StageEvents::ORDO_STATE_CHANGED, $event->getName(), 'gleicher Name wie der Auslöser im Katalog');
        static::assertTrue($event instanceof \Shopware\Core\Framework\Event\FlowEventAware && $event instanceof \Shopware\Core\Framework\Event\OrderAware
            && $event instanceof \Shopware\Core\Content\Flow\Dispatching\Aware\ScalarValuesAware);
        static::assertSame(self::ORDER, $event->getOrderId());
        static::assertSame(['position' => $values], $event->getValues());
        static::assertArrayHasKey('position', \Lohndruckerei\Ordo\Event\PositionStateFlowEvent::getAvailableData()->toArray());

        // so hört Opus zu: nur nach Namen, getValues()['position']['to']
        $dispatcher = new \Symfony\Component\EventDispatcher\EventDispatcher();
        $seen = null;
        $dispatcher->addListener('ordo.position.state_changed', static function (object $e) use (&$seen): void {
            $seen = $e->getValues()['position']['to'];
        });
        $dispatcher->dispatch($event, $event->getName());
        static::assertSame('cancelled', $seen);

        // der Stand-Hörer nimmt den Namen nicht doppelt an (er hört auf das interne Ereignis)
        static::assertSame(false, isset(\Lohndruckerei\Ordo\Subscriber\StageSubscriber::getSubscribedEvents()['ordo.position.state_changed']));
        foreach (array_keys(StageEvents::PROTOCOL_ONLY) as $name) {
            static::assertSame(['onProtocolEvent', -200], \Lohndruckerei\Ordo\Subscriber\StageSubscriber::getSubscribedEvents()[$name]);
        }
    }

    public const POSITION_ID = self::POSITION;

    public static function line(): string
    {
        return self::LINE;
    }

    public static function order(): string
    {
        return self::ORDER;
    }

    /**
     * Ablauf über den vorbelegten Katalog: so verhält sich StageService::apply mit den Regeln oben (ohne Datenbank).
     */
    public function testSeedFlowThroughAPosition(): void
    {
        $sim = new StageSimulation();
        $sim->event('checkout.order.placed', null);
        static::assertSame(['order_received', 'order_received'], $sim->now());
        $sim->event('proba.artwork.status_changed', 'checking');
        $sim->event('proba.artwork.status_changed', 'manual_review');
        static::assertSame(['prepress_manual_review', 'prepress_check'], $sim->now(), 'intern: Kunde sieht weiter „Prüfung“');
        $sim->event('state_enter.order_transaction.state.paid', null);
        static::assertSame('prepress_manual_review', $sim->now()[0], 'Zahlung setzt nicht zurück');
        $sim->event('proba.artwork.status_changed', 'released');
        $sim->event('opus.step.started', 'lamination_started');
        $sim->event('ordo.position.state_changed', PositionState::IN_PRODUCTION);
        $sim->event('opus.job.started', 'lamination_started');
        static::assertSame(['production_laminating', 'production_laminating'], $sim->now());
        $sim->event('opus.step.started', 'uv_druck');
        static::assertSame('production', $sim->now()[0], 'unbekannter Stationsschlüssel → Produktion');
        $sim->event('opus.step.blocked', 'data_error');
        static::assertSame('prepress_error', $sim->now()[0]);
        $sim->event('opus.step.started', 'cutting_started');
        $sim->event('ld_vectura.shipment.packed', null);
        static::assertSame('production_cutting', $sim->now()[0], 'packed: nicht in Vectura schema 1, ohne Auslöser');
        $sim->event('opus.step.started', 'packing_started');
        static::assertSame(['shipping_packing', 'production_cutting'], $sim->now(), 'Verpackung von Opus, intern');
        $sim->event('opus.job.finished', null);
        static::assertSame(['shipping_handover', 'shipping_handover'], $sim->now());
        $sim->event('ld_vectura.shipment.shipped', null);
        $sim->event('ordo.position.state_changed', PositionState::SHIPPED);
        $sim->event('ld_vectura.shipment.delivered', null);
        static::assertSame(['shipping_shipped', 'shipping_shipped'], $sim->now(), 'Zustellung von Vectura setzt keinen Stand');
        $sim->event('ordo.position.state_changed', PositionState::DELIVERED);
        $sim->event('opus.step.started', 'print_started');
        static::assertSame(['done', 'done'], $sim->now(), 'nach Abschluss keine Automatik mehr');
        static::assertSame(['order_received', 'prepress_check', 'prepress_manual_review', 'production', 'production_laminating', 'production',
            'prepress_error', 'production_cutting', 'shipping_packing', 'shipping_handover', 'shipping_shipped', 'done'], $sim->log, 'ein Protokolleintrag je Änderung');
    }

    /** Opus 0.12 Sammelversand: „Wartet auf andere Positionen“ (intern) und „Abholbereit“ (Kunde) mit Auslösern. */
    public function testOpusShippingStages(): void
    {
        static::assertSame([StageCatalog::AREA_SHIPPING, StageCatalog::INTERNAL, 'Wartet auf andere Positionen', 'Waiting for other items', null, null, 'regular-hourglass', 'neutral'],
            StageCatalog::STAGES['shipping_collect_waiting']);
        static::assertSame([StageCatalog::AREA_SHIPPING, StageCatalog::CUSTOMER, 'Abholbereit', 'Ready for pickup'], \array_slice(StageCatalog::STAGES['shipping_pickup_ready'], 0, 4));
        foreach (StageCatalog::OPUS_SHIPPING as $stage => [$event, $key]) {
            static::assertContains([$event, $key, $stage], StageCatalog::TRIGGERS, $stage);
            static::assertTrue(StageEvents::isKnown($event), $event);
            static::assertContains($event, StageEvents::VECTURA);
        }
        // U-2 (5.32): Opus bündelt nicht mehr – keine Auslöser auf opus.step.collect_waiting / opus.shipment.pickup_ready
        foreach (StageCatalog::TRIGGERS as [$event]) {
            static::assertSame(false, \in_array($event, ['opus.step.collect_waiting', 'opus.shipment.pickup_ready'], true), $event);
        }
        static::assertSame(false, \in_array('opus.shipment.pickup_ready', StageEvents::NAMES, true));

        // Vectura „Abholbereit“: der Stand gilt für die genannten Positionen
        $pickup = new class {
            public function getOrderId(): string
            {
                return '0196000000007000800000000000a001';
            }

            public function getValues(): array
            {
                return ['positions' => [['orderLineItemId' => '0196000000007000800000000000b001', 'quantity' => 1], ['orderLineItemId' => '0196000000007000800000000000B003', 'quantity' => 2]],
                    'source' => 'vectura', 'complaintId' => null];
            }
        };
        $read = StageEvents::read(StageEvents::VECTURA_PICKUP_READY, $pickup);
        static::assertSame(['0196000000007000800000000000b001', '0196000000007000800000000000b003'], $read['lineItemIds'] ?? null);
    }

    /** Opus 2026-12-04: Entgittern, Übertragungspapier, Sortieren – Produktion, nur intern, mit Auslöser, nach dem Zuschnitt. */
    public function testOpusFinishingStages(): void
    {
        $production = array_keys(array_filter(StageCatalog::STAGES, static fn (array $s): bool => $s[0] === StageCatalog::AREA_PRODUCTION));
        static::assertSame(['production', 'production_rip', 'production_printing', 'production_laminating', 'production_cutting',
            'production_weeding', 'production_application_tape', 'production_sorting'], $production, 'nach Laminieren/Zuschnitt, vor Verpacken (Versand)');
        foreach ([
            'production_weeding' => ['weeding_started', 'Wird entgittert', 'Weeding'],
            'production_application_tape' => ['application_tape_started', 'Übertragungspapier wird aufgebracht', 'Application tape'],
            'production_sorting' => ['sorting_started', 'Wird sortiert', 'Sorting'],
        ] as $stage => [$key, $de, $en]) {
            static::assertSame([StageCatalog::AREA_PRODUCTION, StageCatalog::INTERNAL, $de, $en, null, null], \array_slice(StageCatalog::STAGES[$stage], 0, 6), $stage);
            static::assertSame('neutral', StageCatalog::STAGES[$stage][7], 'interne Stände neutral');
            static::assertContains(['opus.step.started', $key, $stage], StageCatalog::TRIGGERS, $key);
            static::assertSame($key, StageCatalog::OPUS_FINISHING[$stage], 'Migration kennt ' . $key);
            foreach (['de-DE' => $de, 'en-GB' => $en] as $locale => $label) {
                $snippets = json_decode((string) file_get_contents(\dirname(__DIR__, 2) . "/src/Resources/app/administration/src/snippet/$locale.json"), true);
                static::assertSame($label, $snippets['ld-ordo']['stages']['opusStepStarted'][$key] ?? null, $locale . ' ' . $key);
            }
        }

        // Ablauf: der Kunde sieht weiter „Zuschnitt“, intern wandert der Stand mit
        $sim = new StageSimulation();
        $sim->event('opus.step.started', 'cutting_started');
        $sim->event('opus.step.started', 'weeding_started');
        static::assertSame(['production_weeding', 'production_cutting'], $sim->now());
        $sim->event('opus.step.started', 'application_tape_started');
        static::assertSame(['production_application_tape', 'production_cutting'], $sim->now());
        $sim->event('opus.step.started', 'sorting_started');
        static::assertSame(['production_sorting', 'production_cutting'], $sim->now());
        $sim->event('opus.step.started', 'packing_started');
        static::assertSame(['shipping_packing', 'production_cutting'], $sim->now());

        // Migration für bestehende Kataloge: Positionen
        $positions = [StageCatalog::class, 'insertPositions'];
        static::assertSame([51, 52, 53], $positions(50, [10, 20, 30, 40, 50], 3), 'direkt nach dem Zuschnitt');
        static::assertSame([62, 72, 82], $positions(50, [10, 50, 52], 3), 'Platz belegt: ans Ende, nichts verschieben');
        static::assertSame([30], $positions(null, [10, 20], 1), 'ohne Zuschnitt/Laminieren: ans Ende');
        static::assertSame([10, 20], $positions(null, [], 2));
        static::assertSame([], $positions(50, [50], 0));
        $migration = (string) file_get_contents(\dirname(__DIR__, 2) . '/src/Migration/Migration1795001000StageOpusFinishing.php');
        static::assertTrue(str_contains($migration, 'return 1795001000;'));
        static::assertSame(0, preg_match('/->(update|delete)\(|UPDATE `ld_ordo_stage|DELETE /i', $migration), 'überschreibt und löscht nichts');
    }

    // ------------------------------------------------------------------ Rechte, Tabellen, Verdrahtung

    public function testPermissions(): void
    {
        foreach (OrdoAcl::ROLES as $name => [, $keys]) {
            static::assertContains(OrdoAcl::STAGE, $keys, $name);
        }
        foreach (['ld_ordo_stage:read', 'ld_ordo_stage_translation:read', 'ld_ordo_stage_trigger:read'] as $privilege) {
            static::assertContains($privilege, OrdoAcl::PRIVILEGES[OrdoAcl::VIEWER], $privilege);
        }
        static::assertContains('ld_ordo_stage:delete', OrdoAcl::PRIVILEGES[OrdoAcl::ADMIN]);
        static::assertContains('ld_ordo_stage_trigger:create', OrdoAcl::PRIVILEGES[OrdoAcl::ADMIN]);
        static::assertSame(false, \in_array('ld_ordo_stage:update', OrdoAcl::PRIVILEGES[OrdoAcl::STAGE], true), 'Stand setzen pflegt nicht den Katalog');

        $acl = (string) file_get_contents(\dirname(__DIR__, 2) . '/src/Resources/app/administration/src/module/ld-ordo/acl/index.js');
        static::assertTrue(str_contains($acl, "stage: { privileges: [], dependencies: ['ld_ordo.viewer'] }"), 'acl/index.js: Recht stage');
        foreach ([...OrdoAcl::PRIVILEGES[OrdoAcl::ADMIN], 'ld_ordo_stage:read', 'ld_ordo_stage_trigger:read'] as $privilege) {
            static::assertTrue(str_contains($acl, "'" . $privilege . "'"), 'acl/index.js: ' . $privilege);
        }
    }

    public function testTablesMigrationAndWiring(): void
    {
        $root = \dirname(__DIR__, 2);
        $plugin = (string) file_get_contents($root . '/src/LdOrdo.php');
        static::assertSame(1, preg_match("/'ld_ordo_position', 'ld_ordo_stage_trigger', 'ld_ordo_stage_translation', 'ld_ordo_stage'/", $plugin), 'Stände nach den Positionen löschen (Fremdschlüssel)');

        $migration = (string) file_get_contents($root . '/src/Migration/Migration1795000700StageCatalog.php');
        static::assertTrue(str_contains($migration, 'return 1795000700;'));
        static::assertTrue(str_contains($migration, "SELECT COUNT(*) FROM `ld_ordo_stage`"), 'Vorbelegung nur in leeren Katalog');
        static::assertTrue(str_contains($migration, 'UNIQUE KEY `uniq.ld_ordo_stage_trigger.event` (`event_name`, `match_slot`)'));
        static::assertTrue(str_contains($migration, 'ON DELETE RESTRICT'), 'Stand mit Positionen nicht löschbar');

        $services = (string) file_get_contents($root . '/src/Resources/config/services.xml');
        foreach (['StageService', 'StageSubscriber', 'StageCatalogValidator', 'PositionStageProvider" public="true"', 'StageController', 'OrdoStageDefinition', 'OrdoStageTriggerDefinition', 'OrdoStageTranslationDefinition'] as $needle) {
            static::assertTrue(str_contains($services, $needle), 'services.xml: ' . $needle);
        }

        $subscriber = (string) file_get_contents($root . '/src/Subscriber/StageSubscriber.php');
        static::assertTrue(str_contains($subscriber, 'StageEvents::NAMES') && str_contains($subscriber, 'StageEvents::VECTURA_EVENT_CLASS'));
        static::assertSame(0, preg_match('/^use Lohndruckerei\\\\(Proba|Opus|Vectura)\\\\/m', $subscriber), 'keine Klassen anderer Plugins');

        $flow = (string) file_get_contents($root . '/src/Subscriber/FlowEventCollectorSubscriber.php');
        static::assertTrue(str_contains($flow, 'PositionStageChangedEvent::class'), 'Flow Builder kennt ordo.position.stage_changed');
    }

    /** Abschluss: alle Positionen in PositionState::FINISHED → „Abgeschlossen“ über `ordo.order.completed`. */
    public function testOrderCompletedTrigger(): void
    {
        static::assertTrue(StageEvents::isKnown(StageEvents::ORDO_ORDER_COMPLETED));
        static::assertSame('ordo.order.completed', StageEvents::ORDO_ORDER_COMPLETED);
        static::assertTrue(\in_array(['ordo.order.completed', null, 'done'], StageCatalog::TRIGGERS, true));
        static::assertTrue(\in_array(['ordo.position.state_changed', PositionState::DELIVERED, 'done'], StageCatalog::TRIGGERS, true), 'delivered bleibt');
        static::assertSame([PositionState::SHIPPED, PositionState::DELIVERED, PositionState::CANCELLED], PositionState::FINISHED);

        $root = \dirname(__DIR__, 2);
        if (interface_exists(\Symfony\Component\EventDispatcher\EventSubscriberInterface::class)) {
            static::assertSame(false, isset(\Lohndruckerei\Ordo\Subscriber\StageSubscriber::getSubscribedEvents()[StageEvents::ORDO_ORDER_COMPLETED]), 'kein Ereignis, nur Auslöser');
            $sub = \Lohndruckerei\Ordo\Subscriber\ArchiveCompletionSubscriber::getSubscribedEvents();
            static::assertSame(['onStateChanged', -300], $sub[\Lohndruckerei\Ordo\Event\PositionStateChangedEvent::class], 'nach dem Stand aus dem Statuswechsel (-200)');
        } else {
            static::assertTrue(str_contains((string) file_get_contents($root . '/src/Subscriber/ArchiveCompletionSubscriber.php'), "['onStateChanged', -300]"), 'nach dem Stand aus dem Statuswechsel (-200)');
            static::assertTrue(str_contains((string) file_get_contents($root . '/src/Subscriber/StageSubscriber.php'), 'StageEvents::ORDO_ORDER_COMPLETED]'), 'kein Ereignis, nur Auslöser');
        }
        $services = (string) file_get_contents($root . '/src/Resources/config/services.xml');
        static::assertSame(1, preg_match('#ArchiveCompletionSubscriber">\s*<argument[^>]*ArchiveRetention"/>\s*<argument[^>]*logger"/>\s*<argument[^>]*StageService"/>#', $services), 'StageService verdrahtet');
        $migration = (string) file_get_contents($root . '/src/Migration/Migration1795000800StageOrderCompleted.php');
        static::assertTrue(str_contains($migration, 'return 1795000800;') && str_contains($migration, "technical_name = 'done'"));

        // Regeln: stornierte Positionen bekommen nichts, abgeschlossene bleiben, Versand → Abgeschlossen geht
        $done = ['stageId' => 'done', 'area' => StageCatalog::AREA_DONE];
        $position = ['stageId' => 'shipped', 'area' => StageCatalog::AREA_SHIPPING, 'setAt' => null, 'state' => PositionState::SHIPPED, 'seenEventIds' => []];
        static::assertSame(null, StageRules::automaticSkip($position, $done, null, null));
        static::assertSame(StageRules::SKIP_CANCELLED, StageRules::automaticSkip(['stageId' => null, 'area' => null, 'state' => PositionState::CANCELLED] + $position, $done, null, null));
        static::assertSame(StageRules::SKIP_SAME, StageRules::automaticSkip(['stageId' => 'done', 'area' => StageCatalog::AREA_DONE] + $position, $done, null, null));
        static::assertSame(true, \Lohndruckerei\Ordo\Archive\ArchiveRetention::isComplete(3, 3));
        static::assertSame(false, \Lohndruckerei\Ordo\Archive\ArchiveRetention::isComplete(3, 2), 'Teilversand');
    }

    public function testStageChangedEventWithShopware(): void
    {
        if (!interface_exists(\Shopware\Core\Framework\Event\FlowEventAware::class)) {
            static::markTestSkipped('braucht Shopware');
        }
        $values = ['positionId' => self::POSITION, 'lineItemId' => self::LINE, 'orderId' => self::ORDER, 'stageId' => 'x', 'technicalName' => 'done'];
        $event = new \Lohndruckerei\Ordo\Event\PositionStageChangedEvent($values, \Shopware\Core\Framework\Context::createDefaultContext());
        static::assertSame('ordo.position.stage_changed', $event->getName());
        static::assertSame(self::ORDER, $event->getOrderId());
        static::assertSame(['stage' => $values], $event->getValues());

        $events = \Lohndruckerei\Ordo\Subscriber\StageSubscriber::getSubscribedEvents();
        foreach ([...StageEvents::PROBA, ...StageEvents::OPUS, ...StageEvents::VECTURA, 'state_enter.order_transaction.state.paid', StageEvents::VECTURA_EVENT_CLASS,
            \Shopware\Core\Checkout\Cart\Event\CheckoutOrderPlacedEvent::class, \Lohndruckerei\Ordo\Event\PositionStateChangedEvent::class] as $name) {
            static::assertArrayHasKey($name, $events, $name);
        }
        static::assertSame(false, isset($events['checkout.order.placed']), 'Shopware sendet die Bestellung unter dem Klassennamen');
        static::assertSame(['onRerouted', -200], $events['opus.step.rerouted'], 'Umleiten nur ins Protokoll');
    }

    public function testLanguageChain(): void
    {
        if (!class_exists(\Shopware\Core\Defaults::class)) {
            static::markTestSkipped('braucht Shopware (Uuid)');
        }
        $de = str_repeat('d', 32);
        static::assertSame([$de, \Shopware\Core\Defaults::LANGUAGE_SYSTEM], PositionStageProvider::chain([strtoupper($de), 'kaputt']));
        $texts = [$de => [' ', null], \Shopware\Core\Defaults::LANGUAGE_SYSTEM => ['Prüfung', 'Wir prüfen.']];
        static::assertSame('Prüfung', PositionStageProvider::pick($texts, PositionStageProvider::chain([$de]), 0), 'leerer Text → Rückfall');
        static::assertSame('Wir prüfen.', PositionStageProvider::pick($texts, PositionStageProvider::chain([$de]), 1));
        static::assertSame(null, PositionStageProvider::pick([], [$de], 0));
    }

    private static function payload(array $payload): object
    {
        return new class($payload) {
            public function __construct(private readonly array $payload)
            {
            }

            public function getPayload(): array
            {
                return $this->payload;
            }
        };
    }

    private static function opus(array $values): object
    {
        return self::values(['opus' => $values]);
    }

    private static function values(array $values): object
    {
        return new class($values) {
            public function __construct(private readonly array $values)
            {
            }

            public function getValues(): array
            {
                return $this->values;
            }
        };
    }
}

/**
 * Eine Position im Speicher, die Ereignisse mit dem vorbelegten Katalog und den Regeln von StageService::apply verarbeitet.
 */
final class StageSimulation
{
    public ?string $stage = null;
    public ?string $customer = null;
    /** technischer Positionsstatus (Regel 7) */
    public string $state = PositionState::IN_PRODUCTION;
    /** @var list<string> */
    public array $log = [];

    public function event(string $eventName, ?string $matchKey): void
    {
        $triggers = [];
        foreach (StageCatalog::TRIGGERS as [$event, $key, $stage]) {
            if ($event === $eventName) {
                $triggers[] = ['matchKey' => $key, 'active' => true, 'stageId' => $stage, 'stageActive' => true];
            }
        }
        $target = StageRules::pickStage($triggers, $matchKey);
        if ($target === null) {
            return;
        }
        $position = ['stageId' => $this->stage, 'area' => $this->stage !== null ? StageCatalog::STAGES[$this->stage][0] : null, 'setAt' => null,
            'state' => $this->state, 'seenEventIds' => [], 'technicalName' => $this->stage];
        if (StageRules::automaticSkip($position, ['stageId' => $target, 'area' => StageCatalog::STAGES[$target][0], 'technicalName' => $target], null, null) !== null) {
            return;
        }
        $this->stage = $target;
        if (StageRules::customerChanged(StageCatalog::STAGES[$target][1])) {
            $this->customer = $target;
        } elseif (($standIn = StageRules::standInName(StageCatalog::STAGES[$target][1], $target)) !== null
            && StageRules::useStandIn(['id' => $standIn, 'active' => true, 'visibility' => StageCatalog::STAGES[$standIn][1]], $this->customer)) {
            $this->customer = $standIn;
        }
        $this->log[] = $target;
    }

    /** @return array{0: ?string, 1: ?string} aktueller und kundensichtbarer Stand */
    public function now(): array
    {
        return [$this->stage, $this->customer];
    }
}
