<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Service\SupplierDeliveryDateRules as R;
use PHPUnit\Framework\TestCase;

/** G-13: Liefertermin der Lieferantenbestellung nicht in den Betriebsferien (24.12.–03.01., Wochenende frei). */
class SupplierDeliveryDateTest extends TestCase
{
    public function testAdjust(): void
    {
        $work = static function (string $d): bool {
            $weekday = (int) (new \DateTimeImmutable($d))->format('N');

            return $weekday < 6 && !($d >= '2026-12-24' && $d <= '2027-01-03');
        };
        static::assertSame('2026-12-23', R::adjust('2026-12-24', '2026-12-21', $work), 'letzter Arbeitstag davor');
        static::assertSame('2026-12-23', R::adjust('2026-12-31', '2026-12-21', $work));
        static::assertSame('2027-01-04', R::adjust('2026-12-24', '2026-12-23', $work), 'frühestens morgen, sonst danach');
        static::assertSame('2026-12-22', R::adjust('2026-12-22', '2026-12-21', $work), 'Arbeitstag bleibt');
        static::assertSame('2027-01-08', R::adjust('2027-01-09', '2026-12-21', $work), 'Samstag → Freitag');
    }
}
