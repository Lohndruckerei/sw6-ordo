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

    /**
     * E-Mail (LieferLotse 0.18.0 `previewCancel`): Ordo sendet, `mail` ist die Vorschau.
     */
    public function testCancelChannelMail(): void
    {
        $mail = [
            'available' => true, 'message' => null, 'interfaceId' => 'abc', 'interfaceName' => 'Bestellung per Mail', 'channel' => 'email',
            'recipients' => ['einkauf@lieferant.test'], 'cc' => [], 'senderName' => 'Lohndruckerei', 'subject' => 'Storno 10006-NORD-1',
            'html' => '<p>Storno</p>', 'text' => 'Storno', 'mailTemplateId' => 'tpl',
        ];
        $channel = SupplierOrderManager::cancelChannel($mail);
        static::assertSame(SupplierOrderManager::CANCEL_SEND, $channel['mode']);
        static::assertSame(false, $channel['manual']);
        static::assertSame(null, $channel['message']);
        static::assertSame($mail, $channel['mail']);
        static::assertSame(null, $channel['phone']);
    }

    /**
     * Portal: `available: true`, aber `manualTask: cancel_order` – Ordo sendet nicht und schaltet nicht um.
     */
    public function testCancelChannelPortalIsManualDespiteAvailable(): void
    {
        $channel = SupplierOrderManager::cancelChannel([
            'available' => true, 'message' => null, 'interfaceId' => 'abc', 'interfaceName' => 'COMDATEK Portal', 'channel' => 'portal_manual',
            'manualTask' => 'cancel_order', 'portalUrl' => 'https://portal.comdatek.test', 'path' => 'COMDATEK/ausgang/10006-COMDATEK-2_storno.txt', 'text' => 'STORNO 10006-COMDATEK-2',
        ]);
        static::assertSame(SupplierOrderManager::CANCEL_PORTAL, $channel['mode']);
        static::assertTrue($channel['manual']);
        static::assertSame(null, $channel['mail']);
        static::assertSame('Bitte im Lieferantenportal stornieren.', $channel['message']);
        static::assertSame('https://portal.comdatek.test', $channel['portalUrl']);
        static::assertSame('COMDATEK/ausgang/10006-COMDATEK-2_storno.txt', $channel['path']);
        static::assertSame('STORNO 10006-COMDATEK-2', $channel['text']);
        // Weg Portal ohne Aufgabe: trotzdem von Hand
        static::assertSame(SupplierOrderManager::CANCEL_PORTAL, SupplierOrderManager::cancelChannel(['available' => true, 'channel' => 'portal_manual'])['mode']);
    }

    /**
     * Telefon (FTP/SFTP/API oder ohne Schnittstelle): Nummer zeigen, nichts umschalten.
     */
    public function testCancelChannelPhone(): void
    {
        $channel = SupplierOrderManager::cancelChannel([
            'available' => false, 'message' => 'Storno für diesen Weg nicht verfügbar – bitte telefonisch stornieren.',
            'interfaceId' => 'abc', 'interfaceName' => 'SFTP', 'channel' => 'sftp',
            'manualTask' => 'cancel_by_phone', 'manualRequired' => true, 'phone' => ' +49 711 123456 ',
        ]);
        static::assertSame(SupplierOrderManager::CANCEL_PHONE, $channel['mode']);
        static::assertTrue($channel['manual']);
        static::assertSame('Storno für diesen Weg nicht verfügbar – bitte telefonisch stornieren.', $channel['message']);
        static::assertSame('+49 711 123456', $channel['phone']);
        static::assertSame(null, $channel['mail']);
        static::assertSame(null, SupplierOrderManager::cancelChannel(['manualTask' => 'cancel_by_phone', 'phone' => null])['phone']);
        static::assertSame('Bitte telefonisch stornieren.', SupplierOrderManager::cancelChannel(['manualTask' => 'cancel_by_phone'])['message']);
    }

    /**
     * `available: false` ohne Aufgabe (inaktiv, kein Empfänger, Vorschau-Fehler) oder unbekannte Aufgabe: gesperrt.
     */
    public function testCancelChannelBlocked(): void
    {
        $channel = SupplierOrderManager::cancelChannel(['available' => false, 'message' => ' Der Lieferant ist inaktiv. ']);
        static::assertSame(SupplierOrderManager::CANCEL_BLOCKED, $channel['mode']);
        static::assertTrue($channel['manual']);
        static::assertSame('Der Lieferant ist inaktiv.', $channel['message']);
        static::assertSame('Storno über den LieferLotse nicht möglich.', SupplierOrderManager::cancelChannel(['available' => false])['message']);
        static::assertSame(SupplierOrderManager::CANCEL_BLOCKED, SupplierOrderManager::cancelChannel(['available' => true, 'manualTask' => 'call_someone'])['mode']);
        static::assertSame(SupplierOrderManager::CANCEL_BLOCKED, SupplierOrderManager::cancelChannel(['available' => true, 'manualRequired' => true])['mode']);
    }

    /**
     * `details` eines fehlgeschlagenen `cancel()` (TransportResult) lassen sich genauso einordnen.
     */
    public function testCancelFailureDetails(): void
    {
        $portal = SupplierOrderManager::cancelChannel(['manual' => true, 'manualRequired' => true, 'manualTask' => 'cancel_order', 'portalUrl' => 'https://portal.test', 'path' => 'X/ausgang/a_storno.txt']);
        static::assertSame(SupplierOrderManager::CANCEL_PORTAL, $portal['mode']);
        static::assertSame('X/ausgang/a_storno.txt', $portal['path']);
        // Mail-Fehler ohne Details: kein manueller Weg bekannt
        static::assertSame(SupplierOrderManager::CANCEL_SEND, SupplierOrderManager::cancelChannel([])['mode']);
    }

    public function testPortalTextWithoutPlaceholderReason(): void
    {
        $text = "STORNO – bitte im Lieferantenportal stornieren\n\nBestellung: 10006-COMDATEK-2\n\nPositionen:\n- 100 x Flyer A5\n\nGrund: (Grund folgt)\n";
        static::assertSame("STORNO – bitte im Lieferantenportal stornieren\n\nBestellung: 10006-COMDATEK-2\n\nPositionen:\n- 100 x Flyer A5\n", SupplierOrderManager::withoutPreviewReason($text));
        static::assertSame(null, SupplierOrderManager::withoutPreviewReason(null));
    }
}
