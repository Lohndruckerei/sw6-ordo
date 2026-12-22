<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Core\Ordo\Path\StationCountsCollectEvent;
use Lohndruckerei\Ordo\Core\Ordo\Path\StationQueueService;
use Lohndruckerei\Ordo\Service\PositionState;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Context;

/** Zählvertrag 1.44 (admin-api.md 5.27): „zu tun“/„Info“ je Station, Ordo sammelt nur ein. */
class StationCountsTest extends TestCase
{
    public function testNumbersKeepCountForOlderCallers(): void
    {
        self::assertSame(['count' => 3, 'warn' => 1, 'todo' => 3, 'info' => 4], StationQueueService::numbers(3, 4, 1));
        // Warnung nie über „zu tun“ hinaus, unbekannt bleibt unbekannt (nie 0)
        self::assertSame(['count' => 0, 'warn' => 0, 'todo' => 0, 'info' => 5], StationQueueService::numbers(0, 5, 2));
        self::assertSame(['count' => null, 'warn' => 0, 'todo' => null, 'info' => 0], StationQueueService::numbers(null, -1, 3));
    }

    public function testEventAcceptsOnlyKnownStations(): void
    {
        $event = new StationCountsCollectEvent([
            ['id' => 'aa', 'plugin' => 'proba', 'typeKey' => 'proba.inbox', 'config' => []],
            ['id' => 'bb', 'plugin' => 'vectura', 'typeKey' => 'list:ld.vectura.dispatch/done', 'config' => []],
        ], Context::createDefaultContext(), null, new \DateTimeZone('Europe/Berlin'));
        $event->setCount('AA', 2, 7, 5);
        $event->setCount('bb', 0, 12);
        $event->setCount('cc', 9, 9);   // fremde Station: verworfen

        self::assertSame([
            'aa' => ['todo' => 2, 'info' => 7, 'warn' => 2],
            'bb' => ['todo' => 0, 'info' => 12, 'warn' => 0],
        ], $event->getCounts());
        self::assertSame(StationCountsCollectEvent::NAME, 'ordo.station_counts.collect');
    }

    /** Volltest 3 W-4: Wartezustände in der Auftragsannahme sind Info, keine Arbeit. */
    public function testServiceWaitingStatesAreNoWork(): void
    {
        foreach ([PositionState::AWAITING_PAYMENT, PositionState::AWAITING_INFO, PositionState::SUPPLIER_ORDERED] as $state) {
            self::assertSame(false, PositionState::isAreaTodo('service', $state, 'internal'), $state);
            self::assertSame(false, PositionState::isAreaTodo('service', $state, 'supplier'), $state);
        }
        // „Für Produktion frei“: intern wartet der Kundenservice auf die Produktion, beim Lieferanten bestellt er selbst
        self::assertSame(false, PositionState::isAreaTodo('service', PositionState::RELEASED, 'internal'));
        self::assertSame(false, PositionState::isAreaTodo('service', PositionState::RELEASED, null));
        self::assertSame(true, PositionState::isAreaTodo('service', PositionState::RELEASED, 'supplier'));
        self::assertSame(true, PositionState::isAreaTodo('service', PositionState::NEW, 'internal'));
        self::assertSame(true, PositionState::isAreaTodo('service', PositionState::ON_HOLD, 'internal'));
        // andere Bereiche unverändert: freigegeben ist in der Produktion Arbeit
        self::assertSame(true, PositionState::isAreaTodo('production', PositionState::RELEASED, 'internal'));
        self::assertSame(true, PositionState::isAreaTodo('artwork', PositionState::ARTWORK_CHECK, 'internal'));
        // jeder Wartezustand gehört auch zum Bereich (sonst wäre die Regel wirkungslos)
        foreach (PositionState::AREA_WAITING as $area => $states) {
            self::assertSame([], array_values(array_diff($states, PositionState::AREAS[$area])), $area);
        }
    }
}
