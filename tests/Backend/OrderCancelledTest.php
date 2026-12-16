<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Service\PositionState;
use Lohndruckerei\Ordo\Subscriber\OrderCancelledSubscriber;
use PHPUnit\Framework\TestCase;

/** Testtag B19: Storno der Shopware-Bestellung storniert nur offene Positionen. */
class OrderCancelledTest extends TestCase
{
    public function testPositionsToCancel(): void
    {
        static::assertSame(['a', 'b', 'e'], OrderCancelledSubscriber::positionsToCancel([
            'a' => PositionState::IN_PRODUCTION,
            'b' => PositionState::ON_HOLD,
            'c' => PositionState::SHIPPED,
            'd' => PositionState::CANCELLED,
            'e' => PositionState::RELEASED,
            'f' => PositionState::DELIVERED,
            'g' => null,
        ]));
        static::assertSame([], OrderCancelledSubscriber::positionsToCancel([]));
    }
}
