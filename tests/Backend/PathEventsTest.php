<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Core\Ordo\Path\PathSubscriber;
use Lohndruckerei\Ordo\Core\Ordo\Path\StationQueueService;
use PHPUnit\Framework\TestCase;

/**
 * Stationen Stufe 2 (Vertrag 1.22, 5.13.6/5.13.9): Problem-Meldung aus Opus (Werte unter `opus`) und ein Protokolleintrag je Vorgang
 * über die eventId (Ordos `path_*` und das Ereignis des Eigentümers mit Ordos eventId).
 */
class PathEventsTest extends TestCase
{
    private const WS = '0196000000007000800000000000b001';

    public function testOpusProblemValuesUnderOpus(): void
    {
        $values = PathSubscriber::problemValues(['opus' => ['text' => ' Papier fehlt ', 'holdJob' => true, 'workspaceId' => strtoupper(self::WS)]]);
        $this->assertSame('Papier fehlt', $values['text']);
        $this->assertTrue($values['holdJob']);
        $this->assertSame(self::WS, $values['workspaceId']);
    }

    public function testProblemValuesFallbacks(): void
    {
        $this->assertSame('alt', PathSubscriber::problemValues(['data' => ['note' => 'alt']])['text']);
        $this->assertSame('oben', PathSubscriber::problemValues(['text' => 'oben'])['text']);
        $values = PathSubscriber::problemValues(['opus' => ['blockReasonCode' => 'material']], 'Grund aus Meta');
        $this->assertSame('Grund aus Meta', $values['text']);
        $this->assertSame(false, $values['holdJob']);
        $this->assertSame(null, $values['workspaceId']);
        $this->assertSame('Problem gemeldet (Opus)', PathSubscriber::problemValues([])['text']);
    }

    public function testOnePerEventKeepsOrdoPathEntry(): void
    {
        $rows = [
            ['id' => 'a', 'type' => 'stage_changed_automatic', 'positionId' => 'p1', 'payload' => ['eventId' => 'e1']],
            ['id' => 'b', 'type' => 'path_left', 'positionId' => 'p1', 'payload' => ['eventId' => 'e1']],
            ['id' => 'c', 'type' => 'path_skipped', 'positionId' => 'p1', 'payload' => ['eventId' => 'e1']],
            ['id' => 'd', 'type' => 'note', 'positionId' => null, 'payload' => []],
            ['id' => 'e', 'type' => 'stage_changed_automatic', 'positionId' => 'p2', 'payload' => ['eventId' => 'e1']],
            ['id' => 'f', 'type' => 'opus_rerouted', 'positionId' => 'p1', 'payload' => ['eventId' => 'e2']],
        ];
        $ids = array_column(StationQueueService::onePerEvent($rows), 'id');
        $this->assertSame(['c', 'd', 'e', 'f'], $ids);
    }

    public function testOnePerEventWithoutOrdoEntryKeepsFirst(): void
    {
        $rows = [
            ['id' => 'a', 'type' => 'path_left', 'positionId' => 'p1', 'payload' => ['eventId' => 'e1']],
            ['id' => 'b', 'type' => 'opus_rerouted', 'positionId' => 'p1', 'payload' => ['eventId' => 'e1']],
        ];
        $this->assertSame(['a'], array_column(StationQueueService::onePerEvent($rows), 'id'));
    }
}
