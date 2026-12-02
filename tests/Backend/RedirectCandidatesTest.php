<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Service\AssignmentService;
use Lohndruckerei\Ordo\Service\PositionState;
use PHPUnit\Framework\TestCase;

/**
 * Schritt Z3 „Ziel zuerst“: Auswahlliste fürs Umleiten in der Akte (Standard zuerst, Lieferanten des Materials bzw.
 * SupplierResolver, INTERN immer wählbar).
 */
class RedirectCandidatesTest extends TestCase
{
    private const A = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private const B = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';
    private const C = 'cccccccccccccccccccccccccccccccc';
    private const INTERN = AssignmentService::INTERNAL_SUPPLIER_ID;

    public function testMaterialSuppliersWithStandardFirstAndInternLast(): void
    {
        $list = AssignmentService::candidateList(self::B, null, [
            ['id' => self::B, 'isDefault' => true, 'priority' => 1],
            ['id' => self::A, 'isDefault' => false, 'priority' => 2],
        ], [self::C => 1], self::INTERN);

        static::assertSame(AssignmentService::CANDIDATES_MATERIAL, $list['source']);
        static::assertSame([self::B, self::A, self::INTERN], array_keys($list['candidates']));
        static::assertSame(['standard' => true, 'mensura' => false, 'materialDefault' => true, 'priority' => 1], $list['candidates'][self::B]);
        static::assertSame(['standard' => false, 'mensura' => false, 'materialDefault' => false, 'priority' => null], $list['candidates'][self::INTERN]);
    }

    public function testMensuraStandardStaysFirstEvenIfNotInMaterialList(): void
    {
        $list = AssignmentService::candidateList(self::C, self::C, [
            ['id' => self::B, 'isDefault' => true, 'priority' => 1],
        ], [], self::INTERN);

        static::assertSame([self::C, self::B, self::INTERN], array_keys($list['candidates']));
        static::assertTrue($list['candidates'][self::C]['standard'] && $list['candidates'][self::C]['mensura']);
    }

    public function testWithoutMaterialResolverCandidates(): void
    {
        $list = AssignmentService::candidateList(self::A, null, [], [self::A => 1, self::C => 3], self::INTERN);

        static::assertSame(AssignmentService::CANDIDATES_RESOLVER, $list['source']);
        static::assertSame([self::A, self::C, self::INTERN], array_keys($list['candidates']));
        static::assertSame(3, $list['candidates'][self::C]['priority']);
    }

    public function testInternAlreadyInMaterialListIsNotDuplicated(): void
    {
        $list = AssignmentService::candidateList(self::INTERN, null, [
            ['id' => strtoupper(self::INTERN), 'isDefault' => true, 'priority' => 1],
            ['id' => self::A, 'isDefault' => false, 'priority' => 2],
        ], [], self::INTERN);

        static::assertSame([self::INTERN, self::A], array_keys($list['candidates']));
    }

    public function testWithoutLieferLotse(): void
    {
        $list = AssignmentService::candidateList(null, null, [], [], null);

        static::assertSame(['source' => AssignmentService::CANDIDATES_NONE, 'candidates' => []], $list);
    }

    public function testRedirectIsOnlyPossibleWhileNotLocked(): void
    {
        static::assertSame([...PositionState::BEFORE_RELEASE, PositionState::RELEASED], AssignmentService::CHANGEABLE);
        static::assertTrue(!\in_array(PositionState::SUPPLIER_ORDERED, AssignmentService::CHANGEABLE, true));
        static::assertTrue(!\in_array(PositionState::IN_PRODUCTION, AssignmentService::CHANGEABLE, true));
    }
}
