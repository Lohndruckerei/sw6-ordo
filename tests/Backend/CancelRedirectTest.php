<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Service\OrderFileService;
use Lohndruckerei\Ordo\Service\PositionState;
use Lohndruckerei\Ordo\Service\SupplierOrderManager;
use PHPUnit\Framework\TestCase;

/**
 * Schritt Z4 „Ziel zuerst“: Umleiten nach der Bestellung nur mit Storno (Teilstorno, Benutzer 2026-12-02: A).
 */
class CancelRedirectTest extends TestCase
{
    private const L1 = '11111111111111111111111111111111';
    private const L2 = '22222222222222222222222222222222';
    private const L3 = '33333333333333333333333333333333';

    /**
     * @return iterable<string, array{0: ?string, 1: ?string, 2: list<string>, 3: bool}>
     */
    public static function cancelableCases(): iterable
    {
        yield 'bestellt, gesendet' => [PositionState::SUPPLIER_ORDERED, 'sent', [], true];
        yield 'bestellt, Bestellung fehlgeschlagen' => [PositionState::SUPPLIER_ORDERED, 'failed', [], false];
        yield 'bestellt, Bestellung schon storniert' => [PositionState::SUPPLIER_ORDERED, 'cancelled', [], false];
        yield 'Position schon storniert' => [PositionState::SUPPLIER_ORDERED, 'sent', [strtoupper(self::L1)], false];
        yield 'andere Position storniert' => [PositionState::SUPPLIER_ORDERED, 'sent', [self::L2], true];
        yield 'in Produktion (Opus) nicht' => [PositionState::IN_PRODUCTION, 'sent', [], false];
        yield 'freigegeben: normales Umleiten' => [PositionState::RELEASED, 'sent', [], false];
        yield 'versendet' => [PositionState::SHIPPED, 'sent', [], false];
        yield 'ohne Bestellung' => [PositionState::SUPPLIER_ORDERED, null, [], false];
    }

    /**
     * @dataProvider cancelableCases
     *
     * @param list<string> $cancelled
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('cancelableCases')]
    public function testIsCancelable(?string $state, ?string $orderStatus, array $cancelled, bool $expected): void
    {
        static::assertSame($expected, SupplierOrderManager::isCancelable($state, $orderStatus, self::L1, $cancelled));
    }

    public function testPartialCancellation(): void
    {
        static::assertSame(['cancelled' => [self::L2], 'complete' => false], SupplierOrderManager::cancelOutcome([self::L1, self::L2, self::L3], [], [self::L2]));
        static::assertSame(['cancelled' => [self::L1, self::L2], 'complete' => false], SupplierOrderManager::cancelOutcome([self::L1, self::L2, self::L3], [self::L1], [self::L2]));
    }

    public function testLastPositionCancelsWholeOrder(): void
    {
        static::assertSame(['cancelled' => [self::L1], 'complete' => true], SupplierOrderManager::cancelOutcome([self::L1], [], [strtoupper(self::L1)]));
        static::assertSame(['cancelled' => [self::L1, self::L2], 'complete' => true], SupplierOrderManager::cancelOutcome([self::L1, self::L2], [self::L1], [self::L2]));
        static::assertSame(['cancelled' => [], 'complete' => false], SupplierOrderManager::cancelOutcome([], [], [self::L1]));
    }

    public function testBackTransitionExists(): void
    {
        static::assertSame('move_released', SupplierOrderManager::ACTION_BACK);
        static::assertContains([SupplierOrderManager::ACTION_BACK, PositionState::SUPPLIER_ORDERED, PositionState::RELEASED], PositionState::transitions());
    }

    public function testReasonIsRequired(): void
    {
        static::assertSame('Lieferengpass', OrderFileService::requireReason('  Lieferengpass '));
        foreach ([null, '', '   '] as $reason) {
            $thrown = false;
            try {
                OrderFileService::requireReason($reason);
            } catch (\DomainException) {
                $thrown = true;
            }
            static::assertTrue($thrown, var_export($reason, true));
        }
    }

    public function testCancelChannelMail(): void
    {
        $mail = ['channel' => 'mail', 'interfaceId' => 'abc', 'recipients' => ['einkauf@lieferant.test' => 'Einkauf'], 'subject' => 'Storno 10006-COMDATEK', 'html' => '<p>Storno</p>', 'text' => 'Storno'];
        static::assertSame(['manual' => false, 'message' => null, 'mail' => $mail], SupplierOrderManager::cancelChannel($mail));
    }

    public function testCancelChannelManual(): void
    {
        static::assertSame(
            ['manual' => true, 'message' => 'Bestellung lief über das Lieferantenportal.', 'mail' => null],
            SupplierOrderManager::cancelChannel(['available' => false, 'message' => ' Bestellung lief über das Lieferantenportal. ']),
        );
        static::assertSame(
            ['manual' => true, 'message' => 'Bitte im Lieferantenportal stornieren.', 'mail' => null],
            SupplierOrderManager::cancelChannel(['channel' => 'portal', 'interfaceId' => 'abc']),
        );
        static::assertTrue(SupplierOrderManager::cancelChannel(['available' => false])['manual']);
    }

    public function testCancelChannelWithoutPreview(): void
    {
        foreach ([null, false, 'text'] as $preview) {
            static::assertSame(['manual' => false, 'message' => null, 'mail' => null], SupplierOrderManager::cancelChannel($preview));
        }
    }
}
