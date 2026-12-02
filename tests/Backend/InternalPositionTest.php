<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Service\AssignmentService;
use Lohndruckerei\Ordo\Service\SupplierOrderManager;
use PHPUnit\Framework\TestCase;

/**
 * Schritt Z2 „Ziel zuerst“: interne Positionen kommen in keine Lieferantenbestellung (plan, send, autoSend).
 */
class InternalPositionTest extends TestCase
{
    private const SUPPLIER = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private const HALL = 'eeeeeeeeeeeeeeeeeeeeeeeeeeeeeeee';

    /**
     * @return iterable<string, array{0: ?string, 1: ?string, 2: array<string, true>, 3: bool}>
     */
    public static function cases(): iterable
    {
        $internal = [AssignmentService::INTERNAL_SUPPLIER_ID => true, self::HALL => true];

        yield 'Lieferant' => [AssignmentService::TARGET_SUPPLIER, self::SUPPLIER, $internal, false];
        yield 'Ziel intern mit INTERN' => [AssignmentService::TARGET_INTERNAL, AssignmentService::INTERNAL_SUPPLIER_ID, $internal, true];
        yield 'Ziel intern ohne Lieferant (ohne LieferLotse)' => [AssignmentService::TARGET_INTERNAL, null, [], true];
        yield 'alte Zuteilung: Ziel supplier, Lieferant intern' => [AssignmentService::TARGET_SUPPLIER, self::HALL, $internal, true];
        yield 'Großschreibung' => [AssignmentService::TARGET_SUPPLIER, strtoupper(self::HALL), $internal, true];
        yield 'ohne LieferLotse bleibt Lieferant' => [AssignmentService::TARGET_SUPPLIER, self::HALL, [], false];
        yield 'Ziel offen' => [null, null, $internal, false];
    }

    /**
     * @dataProvider cases
     *
     * @param array<string, true> $internalIds
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('cases')]
    public function testIsInternalPosition(?string $target, ?string $supplierId, array $internalIds, bool $expected): void
    {
        static::assertSame($expected, SupplierOrderManager::isInternalPosition($target, $supplierId, $internalIds));
    }

    public function testInternalIdsFromSuppliers(): void
    {
        static::assertSame([self::HALL => true], SupplierOrderManager::internalIds([
            self::SUPPLIER => ['name' => 'Druckerei A', 'number' => '10001', 'active' => true, 'internal' => false],
            strtoupper(self::HALL) => ['name' => 'Eigene Halle', 'number' => '90000', 'active' => true, 'internal' => true],
            'ffffffffffffffffffffffffffffffff' => ['name' => 'alt'],
        ]));
        static::assertSame([], SupplierOrderManager::internalIds([]));
    }
}
