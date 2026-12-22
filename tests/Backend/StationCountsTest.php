<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Core\Ordo\Path\StationCountsCollectEvent;
use Lohndruckerei\Ordo\Core\Ordo\Path\StationQueueService;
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
}
