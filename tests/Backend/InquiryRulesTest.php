<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Core\Ordo\Service6\InquiryInputException;
use Lohndruckerei\Ordo\Core\Ordo\Service6\InquiryRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Kundenanfragen (E21, Vertrag 1.26, admin-api.md 5.17.6): Eingabe, Status, Fälligkeit, Selbstbedienung. */
class InquiryRulesTest extends TestCase
{
    public function testValidateCleansInput(): void
    {
        $clean = InquiryRules::validate(['topic' => 'status', 'message' => "  Wann kommt die Ware?\r\n ", 'callbackRequested' => '1',
            'phone' => '0711 / 123-45', 'callbackTime' => 'vormittags', 'selfServiceShown' => 'progress', 'lineItemId' => str_repeat('A', 32)]);
        self::assertSame('status', $clean['topic']);
        self::assertSame('Wann kommt die Ware?', $clean['message']);
        self::assertTrue($clean['callbackRequested']);
        self::assertSame('0711 / 123-45', $clean['phone']);
        self::assertSame('progress', $clean['selfServiceShown']);
        self::assertSame(str_repeat('a', 32), $clean['lineItemId']);
        self::assertSame(null, InquiryRules::validate(['topic' => 'other', 'message' => '0123456789', 'selfServiceShown' => 'hack'])['selfServiceShown']);
    }

    /** @return iterable<string, array{array<string, mixed>, string, string}> */
    public static function invalid(): iterable
    {
        yield 'ohne Thema' => [['message' => 'lang genug hier'], InquiryInputException::REQUIRED, 'topic'];
        yield 'unbekanntes Thema' => [['topic' => 'x', 'message' => 'lang genug hier'], InquiryInputException::INVALID_VALUE, 'topic'];
        yield 'zu kurz' => [['topic' => 'other', 'message' => 'kurz'], InquiryInputException::MESSAGE_TOO_SHORT, 'message'];
        yield 'leer' => [['topic' => 'other', 'message' => ''], InquiryInputException::REQUIRED, 'message'];
        yield 'zu lang' => [['topic' => 'other', 'message' => str_repeat('a', 5001)], InquiryInputException::MESSAGE_TOO_LONG, 'message'];
        yield 'Rückruf ohne Telefon' => [['topic' => 'other', 'message' => 'bitte zurückrufen', 'callbackRequested' => true], InquiryInputException::REQUIRED, 'phone'];
        yield 'Telefon mit Buchstaben' => [['topic' => 'other', 'message' => 'bitte zurückrufen', 'phone' => 'abc<script>'], InquiryInputException::INVALID_VALUE, 'phone'];
    }

    #[DataProvider('invalid')]
    public function testValidateRejects(array $input, string $code, string $field): void
    {
        try {
            InquiryRules::validate($input);
            self::fail('keine Ausnahme');
        } catch (InquiryInputException $e) {
            self::assertSame($code, $e->getErrorCode());
            self::assertSame($field, $e->getField());
        }
    }

    public function testCustomerStatusAndTransition(): void
    {
        self::assertSame('open', InquiryRules::customerStatus('in_progress'));
        self::assertSame('answered', InquiryRules::customerStatus('answered'));
        self::assertSame(['status' => 'in_progress', 'answerChannel' => null], InquiryRules::transition('open', 'in_progress', 'phone'));
        self::assertSame(['status' => 'answered', 'answerChannel' => 'phone'], InquiryRules::transition('open', 'answered', 'phone'));
        try {
            InquiryRules::transition('open', 'closed', null);
            self::fail('keine Ausnahme');
        } catch (\InvalidArgumentException $e) {
            self::assertTrue(str_contains($e->getMessage(), 'geantwortet'));
        }
    }

    public function testTransitionSameStatus(): void
    {
        try {
            InquiryRules::transition('open', 'open', null);
            self::fail('keine Ausnahme');
        } catch (\DomainException $e) {
            self::assertTrue($e instanceof \DomainException);
        }
    }

    public function testDueAtSkipsWeekend(): void
    {
        $friday = new \DateTimeImmutable('2026-12-11 10:00:00');
        self::assertSame('2026-12-14 10:00', InquiryRules::dueAt($friday, 24)->format('Y-m-d H:i'));
        $tuesday = new \DateTimeImmutable('2026-12-15 10:00:00');
        self::assertSame('2026-12-16 10:00', InquiryRules::dueAt($tuesday, 24)->format('Y-m-d H:i'));
        $saturday = new \DateTimeImmutable('2026-12-12 15:00:00');
        self::assertSame('2026-12-14 12:00', InquiryRules::dueAt($saturday, 4)->format('Y-m-d H:i'));
    }

    public function testSelfService(): void
    {
        $progress = ['positions' => [
            ['label' => 'Flyer', 'action' => ['type' => 'upload', 'url' => 'https://proba/u/1'], 'tracking' => []],
            ['label' => 'Plakat', 'action' => ['type' => 'none', 'url' => null], 'tracking' => [['code' => '123', 'carrier' => 'DHL', 'url' => 'https://dhl/123']]],
            ['label' => 'Karte', 'action' => ['type' => 'none', 'url' => null], 'tracking' => [['code' => '123', 'carrier' => 'DHL', 'url' => 'https://dhl/123']]],
        ]];
        self::assertSame('progress', InquiryRules::selfService('status', $progress, null)['type'] ?? null);
        self::assertSame(null, InquiryRules::selfService('status', null, null));
        $upload = InquiryRules::selfService('artwork', $progress, null);
        self::assertSame('upload', $upload['type'] ?? null);
        self::assertSame([['label' => 'Flyer', 'url' => 'https://proba/u/1']], $upload['links'] ?? null);
        self::assertSame(null, InquiryRules::selfService('approval', $progress, null));
        $tracking = InquiryRules::selfService('shipment', $progress, null, 'en');
        self::assertSame(1, \count($tracking['links'] ?? []));
        self::assertSame('Your shipment can be tracked here.', $tracking['text'] ?? null);
        self::assertSame(null, InquiryRules::selfService('pickup', $progress, '  '));
        // Runde 36, S6-3 b: Abholhinweis nur, wenn alles abholbereit ist
        self::assertSame(null, InquiryRules::selfService('pickup', null, 'Mo–Fr 9–16 Uhr'));
        self::assertSame(null, InquiryRules::selfService('pickup', $progress, 'Mo–Fr 9–16 Uhr'));
        $ready = ['stage' => 'in_production', 'customerStage' => ['technicalName' => 'shipping_pickup_ready']];
        $notReady = ['stage' => 'in_production', 'customerStage' => ['technicalName' => 'production_printing']];
        self::assertSame('Mo–Fr 9–16 Uhr', InquiryRules::selfService('pickup', ['positions' => [$ready, ['stage' => 'cancelled', 'customerStage' => null]]], ' Mo–Fr 9–16 Uhr ')['text'] ?? null);
        self::assertSame(null, InquiryRules::selfService('pickup', ['positions' => [$ready, $notReady]], 'Mo–Fr 9–16 Uhr'));
        self::assertSame(null, InquiryRules::selfService('pickup', ['positions' => [$ready, ['stage' => 'in_production', 'customerStage' => null]]], 'x'));
        self::assertSame(true, InquiryRules::pickupReady([$ready, ['stage' => 'shipped', 'customerStage' => null]]));
        self::assertSame(false, InquiryRules::pickupReady([['stage' => 'shipped', 'customerStage' => null]]));
        self::assertSame('offer', InquiryRules::selfService('offer', null, null)['type'] ?? null);
        self::assertSame(null, InquiryRules::selfService('cancel', $progress, 'x'));
    }

    public function testTaskMessage(): void
    {
        self::assertSame('Rückruf: AF-10001 – Sendung (Max Muster)', InquiryRules::taskMessage('AF-10001', 'shipment', true, 'Max Muster'));
        self::assertSame('Kundenanfrage: AF-10002 – Sonstiges', InquiryRules::taskMessage('AF-10002', 'other', false, null));
    }
}
