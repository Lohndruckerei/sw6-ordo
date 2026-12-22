<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Service\ConfigFlag;
use Lohndruckerei\Ordo\Service\PositionState;
use Lohndruckerei\Ordo\Service\ProductionStateRules;
use PHPUnit\Framework\TestCase;

/**
 * Probedurchlauf 09.12.: Status interner Positionen aus Opus (Befunde 3, 4) und Schalter aus der Konfiguration (Befund 2).
 */
class ProductionStateTest extends TestCase
{
    public function testStartProduction(): void
    {
        static::assertSame('start_production', ProductionStateRules::action('opus.step.started', 'rip_started', PositionState::RELEASED, 'internal', false));
        static::assertSame('start_production', ProductionStateRules::action('opus.step.finished', 'print_finished', PositionState::RELEASED, 'internal', false));
        static::assertSame(null, ProductionStateRules::action('opus.step.started', 'print_started', PositionState::IN_PRODUCTION, 'internal', false), 'schon in Produktion');
        static::assertSame(null, ProductionStateRules::action('opus.step.started', null, PositionState::ON_HOLD, 'internal', false), 'angehalten bleibt');
        static::assertSame(null, ProductionStateRules::action('opus.step.started', null, PositionState::AWAITING_PAYMENT, 'internal', false), 'nicht freigegeben (Probelauf 260106)');
        static::assertSame(null, ProductionStateRules::action('opus.step.started', null, PositionState::RELEASED, 'supplier', false), 'Lieferant');
        static::assertSame(null, ProductionStateRules::action('opus.step.started', null, PositionState::RELEASED, 'internal', true), 'mit Lieferantenbestellung');
        static::assertSame(null, ProductionStateRules::action('opus.step.started', null, PositionState::RELEASED, null, false), 'Ziel offen');
        static::assertSame(null, ProductionStateRules::action('opus.step.ready', null, PositionState::RELEASED, 'internal', false), 'nur bereit, noch nicht gestartet');
        static::assertSame(null, ProductionStateRules::action('opus.step.blocked', 'data_error', PositionState::RELEASED, 'internal', false));
    }

    public function testReadyToShip(): void
    {
        foreach (['opus.job.finished'] as $event) {
            static::assertSame('ready', ProductionStateRules::action($event, null, PositionState::IN_PRODUCTION, 'internal', false), $event);
            static::assertSame('move_ready_to_ship', ProductionStateRules::action($event, null, PositionState::RELEASED, 'internal', false), $event);
        }
        static::assertSame('ready', ProductionStateRules::action('opus.step.finished', 'shipping_ready', PositionState::IN_PRODUCTION, 'internal', false));
        static::assertSame(null, ProductionStateRules::action('opus.job.finished', null, PositionState::SHIPPED, 'internal', false), 'schon versendet');
        static::assertSame(null, ProductionStateRules::action('opus.job.finished', null, PositionState::READY_TO_SHIP, 'internal', false));
        static::assertSame(null, ProductionStateRules::action('opus.step.collect_waiting', null, PositionState::IN_PRODUCTION, 'internal', false), 'U-2: Bündelung entfällt');
        static::assertSame(true, str_contains(ProductionStateRules::reason('opus.job.finished', null), 'Versand'));
        static::assertSame(true, str_contains(ProductionStateRules::reason('opus.step.started', 'rip_started'), 'rip_started'));
    }

    public function testTransitionsExist(): void
    {
        $allowed = [];
        foreach (PositionState::transitions() as [$action, $from, $to]) {
            $allowed[$action . ':' . $from] = $to;
        }
        static::assertSame(PositionState::IN_PRODUCTION, $allowed['start_production:' . PositionState::RELEASED]);
        static::assertSame(PositionState::READY_TO_SHIP, $allowed['ready:' . PositionState::IN_PRODUCTION]);
        static::assertSame(PositionState::READY_TO_SHIP, $allowed['move_ready_to_ship:' . PositionState::RELEASED]);
    }

    public function testConfigFlag(): void
    {
        foreach ([true, 1, '1', 'true', 'TRUE', ' on ', 'yes'] as $value) {
            static::assertSame(true, ConfigFlag::on($value), var_export($value, true));
        }
        foreach ([false, 0, '0', 'false', '', null, 'nein', []] as $value) {
            static::assertSame(false, ConfigFlag::on($value), var_export($value, true));
        }
    }
}
