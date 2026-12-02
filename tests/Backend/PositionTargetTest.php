<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Service\AssignmentService;
use Lohndruckerei\Ordo\Service\PositionState;
use Lohndruckerei\Ordo\Service\PositionTargetProvider;
use PHPUnit\Framework\TestCase;

/**
 * Schritt Z1 „Ziel zuerst“: Reihenfolge des Standards (KONZEPT E20) und Ziel je Position für Proba/Opus
 * (PositionTargetProvider, Annahmen des Benutzers 2026-12-02).
 */
class PositionTargetTest extends TestCase
{
    private const MENSURA = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private const MATERIAL = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';
    private const RESOLVER = 'cccccccccccccccccccccccccccccccc';
    private const OTHER = 'dddddddddddddddddddddddddddddddd';

    /**
     * @return iterable<string, array{0: ?string, 1: ?string, 2: ?string, 3: ?array{supplierId: string, source: string}}>
     */
    public static function chooseCases(): iterable
    {
        yield 'Mensura zuerst' => [self::MENSURA, self::MATERIAL, self::RESOLVER, ['supplierId' => self::MENSURA, 'source' => AssignmentService::SOURCE_MENSURA]];
        yield 'dann Standard des Materials' => [null, self::MATERIAL, self::RESOLVER, ['supplierId' => self::MATERIAL, 'source' => AssignmentService::SOURCE_LIEFERLOTSE]];
        yield 'dann SupplierResolver' => [null, null, self::RESOLVER, ['supplierId' => self::RESOLVER, 'source' => AssignmentService::SOURCE_LIEFERLOTSE]];
        yield 'leere Werte zählen nicht' => ['', '', self::RESOLVER, ['supplierId' => self::RESOLVER, 'source' => AssignmentService::SOURCE_LIEFERLOTSE]];
        yield 'nichts → Ziel offen' => [null, null, null, null];
        yield 'ohne Mensura und LieferLotse' => [null, null, null, null];
        yield 'Großschreibung wird normalisiert' => [strtoupper(self::MENSURA), null, null, ['supplierId' => self::MENSURA, 'source' => AssignmentService::SOURCE_MENSURA]];
    }

    /**
     * @dataProvider chooseCases
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('chooseCases')]
    public function testChoose(?string $mensura, ?string $material, ?string $resolver, ?array $expected): void
    {
        static::assertSame($expected, AssignmentService::choose($mensura, $material, $resolver));
    }

    public function testInternalSupplierMeansTargetInternal(): void
    {
        static::assertSame(AssignmentService::TARGET_INTERNAL, AssignmentService::targetFor(true));
        static::assertSame(AssignmentService::TARGET_SUPPLIER, AssignmentService::targetFor(false));
        static::assertSame('fb8d3cd2c98a7e4dbdbd07537038621a', AssignmentService::INTERNAL_SUPPLIER_ID);
    }

    /**
     * @return iterable<string, array{0: array<int, mixed>, 1: ?array<string, mixed>}>
     */
    public static function describeCases(): iterable
    {
        $base = ['supplierId' => self::MENSURA, 'supplierName' => 'Druckerei A', 'internal' => false, 'redirected' => false, 'source' => AssignmentService::SOURCE_MENSURA, 'locked' => false];

        // target, supplierId, name, supplierInternal, source, state, standard => Ergebnis
        yield 'Ziel offen' => [[null, null, null, false, null, PositionState::NEW, null], null];
        yield 'unbekanntes Ziel' => [['opus', self::MENSURA, 'A', false, AssignmentService::SOURCE_MENSURA, PositionState::NEW, self::MENSURA], null];
        yield 'automatisch aus Mensura' => [[AssignmentService::TARGET_SUPPLIER, self::MENSURA, 'Druckerei A', false, AssignmentService::SOURCE_MENSURA, PositionState::NEW, null], $base];
        yield 'freigegeben ist noch änderbar' => [[AssignmentService::TARGET_SUPPLIER, self::MENSURA, 'Druckerei A', false, AssignmentService::SOURCE_MENSURA, PositionState::RELEASED, null], $base];
        yield 'bestellt ist gesperrt' => [[AssignmentService::TARGET_SUPPLIER, self::MENSURA, 'Druckerei A', false, AssignmentService::SOURCE_MENSURA, PositionState::SUPPLIER_ORDERED, null], ['locked' => true] + $base];
        yield 'intern über Ziel' => [[AssignmentService::TARGET_INTERNAL, AssignmentService::INTERNAL_SUPPLIER_ID, 'INTERN', false, AssignmentService::SOURCE_LIEFERLOTSE, PositionState::NEW, null],
            ['supplierId' => AssignmentService::INTERNAL_SUPPLIER_ID, 'supplierName' => 'INTERN', 'internal' => true, 'source' => AssignmentService::SOURCE_LIEFERLOTSE] + $base];
        yield 'intern über Lieferant' => [[AssignmentService::TARGET_SUPPLIER, self::OTHER, 'Eigene Halle', true, AssignmentService::SOURCE_MENSURA, PositionState::NEW, null],
            ['supplierId' => self::OTHER, 'supplierName' => 'Eigene Halle', 'internal' => true] + $base];
        yield 'von Hand umgeleitet' => [[AssignmentService::TARGET_SUPPLIER, self::OTHER, 'Druckerei B', false, AssignmentService::SOURCE_MANUAL, PositionState::NEW, self::MENSURA],
            ['supplierId' => self::OTHER, 'supplierName' => 'Druckerei B', 'redirected' => true, 'source' => AssignmentService::SOURCE_MANUAL] + $base];
        yield 'von Hand, aber Standard bestätigt' => [[AssignmentService::TARGET_SUPPLIER, self::MENSURA, 'Druckerei A', false, AssignmentService::SOURCE_MANUAL, PositionState::NEW, self::MENSURA],
            ['source' => AssignmentService::SOURCE_MANUAL] + $base];
        yield 'von Hand ohne Standard' => [[AssignmentService::TARGET_SUPPLIER, self::MENSURA, 'Druckerei A', false, AssignmentService::SOURCE_MANUAL, PositionState::NEW, null],
            ['redirected' => true, 'source' => AssignmentService::SOURCE_MANUAL] + $base];
        yield 'automatisch anders als Standard heißt nicht umgeleitet' => [[AssignmentService::TARGET_SUPPLIER, self::MENSURA, 'Druckerei A', false, AssignmentService::SOURCE_LIEFERLOTSE, PositionState::NEW, self::OTHER],
            ['source' => AssignmentService::SOURCE_LIEFERLOTSE] + $base];
    }

    /**
     * @dataProvider describeCases
     *
     * @param array<int, mixed> $args
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('describeCases')]
    public function testDescribe(array $args, ?array $expected): void
    {
        $actual = PositionTargetProvider::describe(...$args);
        if ($expected !== null && $actual !== null) {
            ksort($expected);
            ksort($actual);
        }
        static::assertSame($expected, $actual);
    }

    public function testLockedFollowsChangeableStates(): void
    {
        foreach (array_keys(PositionState::STATES) as $state) {
            $described = PositionTargetProvider::describe(AssignmentService::TARGET_SUPPLIER, self::MENSURA, null, false, AssignmentService::SOURCE_MENSURA, $state, null);
            static::assertSame(!\in_array($state, AssignmentService::CHANGEABLE, true), $described['locked'] ?? null, $state);
        }
    }
}
