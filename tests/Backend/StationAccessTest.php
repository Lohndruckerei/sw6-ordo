<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Core\Ordo\Station\StationAccess;
use PHPUnit\Framework\TestCase;

/** Lesedienst `ordo.station_access` (Vertrag 1.35, 5.21): je Station einmal, `edit` aus einem Arbeitsplatz zum Bearbeiten. */
class StationAccessTest extends TestCase
{
    public function testFlatten(): void
    {
        $press = ['id' => 's1', 'plugin' => 'LdOpus', 'typeKey' => 'opus.station', 'kind' => 'flow', 'name' => 'Presse', 'config' => ['opusStationIds' => ['m1']]];
        $pack = ['id' => 's2', 'plugin' => 'LdOpus', 'typeKey' => 'opus.station', 'kind' => 'flow', 'name' => 'Verpackung', 'config' => ['opusStationIds' => ['m2']]];
        $list = StationAccess::flatten([
            ['id' => 'w1', 'mode' => 'view', 'stations' => [$press, $pack]],
            ['id' => 'w2', 'mode' => 'edit', 'stations' => [$pack]],
        ]);
        static::assertSame(2, \count($list));
        static::assertSame(['s1', false, 'w1', ['w1']], [$list[0]['id'], $list[0]['edit'], $list[0]['workspaceId'], $list[0]['workspaceIds']]);
        static::assertSame(['s2', true, 'w2', ['w1', 'w2']], [$list[1]['id'], $list[1]['edit'], $list[1]['workspaceId'], $list[1]['workspaceIds']]);
        static::assertSame(['opusStationIds' => ['m2']], $list[1]['config']);
        static::assertSame([], StationAccess::flatten([]));
    }
}
