<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Core\Ordo\Service6\ChargeRules;
use PHPUnit\Framework\TestCase;

/** Datenservice nachberechnen (E20, Vertrag 1.26, admin-api.md 5.17.4): nur nach Absprache, mit Grund und Obergrenze. */
class ChargeRulesTest extends TestCase
{
    private const VALID = [
        'kind' => 'data_service', 'label' => 'Datenservice: Beschnitt ergänzt', 'minutes' => '20', 'amountNet' => '20',
        'reason' => 'Beschnitt fehlte', 'agreement' => ['channel' => 'phone', 'note' => 'mit Frau Muster'],
    ];

    public function testValidate(): void
    {
        $now = new \DateTimeImmutable('2026-12-14 10:00:00');
        $clean = ChargeRules::validate(self::VALID, 500, $now);
        self::assertSame(20, $clean['minutes']);
        self::assertSame(20.0, $clean['amountNet']);
        self::assertSame(null, $clean['taxRate']);
        self::assertSame('phone', $clean['agreement']['channel']);
        self::assertSame($now->format(\DATE_ATOM), $clean['agreement']['at']);
    }

    public function testRejects(): void
    {
        $now = new \DateTimeImmutable('2026-12-14 10:00:00');
        $cases = [
            'ohne Absprache' => ['agreement' => []],
            'ohne Grund' => ['reason' => ' '],
            'Betrag 0' => ['amountNet' => 0],
            'über Grenze' => ['amountNet' => 500.01],
            'falsche Art' => ['kind' => 'gift'],
            'ohne Text' => ['label' => ''],
            'Absprache in der Zukunft' => ['agreement' => ['channel' => 'mail', 'at' => '2026-12-20']],
        ];
        foreach ($cases as $name => $change) {
            try {
                ChargeRules::validate(array_merge(self::VALID, $change), 500, $now);
                self::fail('keine Ausnahme: ' . $name);
            } catch (\InvalidArgumentException $e) {
                self::assertTrue($e->getMessage() !== '', $name);
            }
        }
    }

    public function testAmounts(): void
    {
        self::assertSame(20.0, ChargeRules::amountFromMinutes(20, 60));
        self::assertSame(14.5, ChargeRules::amountFromMinutes(13, 65));
        self::assertSame(0.0, ChargeRules::amountFromMinutes(0, 60));
        self::assertSame(23.8, ChargeRules::gross(20, 19));
        self::assertSame(21.4, ChargeRules::gross(20, 7));
    }

    public function testInvoiceExists(): void
    {
        self::assertTrue(ChargeRules::isInvoiceExists(new \RuntimeException('invoice_exists')));
        self::assertSame(false, ChargeRules::isInvoiceExists(new \RuntimeException('timeout')));
    }

    public function testRefusal(): void
    {
        self::assertSame(null, \Lohndruckerei\Ordo\Core\Ordo\Service6\ChargeRules::refusal(['status' => 'charged', 'lineItemId' => 'ab']));
        self::assertSame(null, \Lohndruckerei\Ordo\Core\Ordo\Service6\ChargeRules::refusal(null));
        self::assertSame('invoice_exists', \Lohndruckerei\Ordo\Core\Ordo\Service6\ChargeRules::refusal(['status' => 'invoice_exists']));
        self::assertSame('already_paid', \Lohndruckerei\Ordo\Core\Ordo\Service6\ChargeRules::refusal(['status' => 'already_paid']));
    }
}
