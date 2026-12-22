<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Core\Ordo\Insight\ContradictionRules;
use Lohndruckerei\Ordo\Core\Ordo\Insight\ContradictionService;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * E-4a Sicherheitsnetz „Widersprüche“ (Vertrag 1.50, admin-api.md 5.33): Regeln je Partner, Prüfung nur mit vorhandenem
 * Lesedienst, Fehler eines Partners brechen die Prüfung nicht ab.
 */
class ContradictionTest extends TestCase
{
    private const P = ['positionId' => 'p1', 'ordoOrderId' => 'f1', 'orderId' => 'o1', 'lineItemId' => 'l1', 'state' => 'in_production', 'target' => 'internal',
        'label' => 'Banner', 'positionNumber' => '1001 - 1', 'orderNumber' => '1001', 'pickup' => false, 'transactionState' => 'paid'];

    public function testRules(): void
    {
        static::assertTrue(ContradictionRules::productionWithoutJob('in_production', 'internal', false));
        static::assertSame(false, ContradictionRules::productionWithoutJob('in_production', 'internal', true));
        static::assertSame(false, ContradictionRules::productionWithoutJob('in_production', 'supplier', false), 'Lieferant: kein Opus-Arbeitsgang');
        static::assertTrue(ContradictionRules::shippedWithoutShipment('shipped', false, false));
        static::assertSame(false, ContradictionRules::shippedWithoutShipment('delivered', true, false), 'Abholung');
        static::assertSame(false, ContradictionRules::shippedWithoutShipment('in_production', false, false));
        static::assertTrue(ContradictionRules::paidWithOpenClaim('paid', ['settled' => false]));
        static::assertSame(false, ContradictionRules::paidWithOpenClaim('paid', ['settled' => true]));
        static::assertSame(false, ContradictionRules::paidWithOpenClaim('paid', []), 'Pecunia ohne Aussage');
        static::assertSame(false, ContradictionRules::paidWithOpenClaim('open', ['settled' => false]));
        static::assertTrue(ContradictionRules::probaReleasedNotInOrdo('artwork_check', 'approved'));
        static::assertSame(false, ContradictionRules::probaReleasedNotInOrdo('in_production', 'approved'));
        static::assertSame(false, ContradictionRules::probaReleasedNotInOrdo('artwork_check', 'pending'));
        static::assertSame(['l1' => true], ContradictionRules::shippedLineItems([
            ['status' => 'shipped', 'lineItems' => [['orderLineItemId' => 'L1', 'quantity' => 1]]],
            ['status' => 'cancelled', 'lineItems' => [['orderLineItemId' => 'l2']]],
        ]));
        static::assertSame(['label' => '1001 - 1', 'value' => 'Versendet ohne Sendung', 'hint' => 'Vectura',
            'to' => ['name' => 'sw.order.detail', 'params' => ['id' => 'o1'], 'query' => ['ordoPosition' => 'p1']]],
            ContradictionRules::row(['kind' => ContradictionRules::SHIPPED_WITHOUT_SHIPMENT] + self::P, static fn (string $de): string => $de));
    }

    public function testRunWithPartners(): void
    {
        $positions = [
            self::P,
            ['positionId' => 'p2', 'lineItemId' => 'l2', 'state' => 'shipped', 'positionNumber' => '1001 - 2'] + self::P,
            ['positionId' => 'p3', 'lineItemId' => 'l3', 'state' => 'delivered', 'positionNumber' => '1001 - 3'] + self::P,
            ['positionId' => 'p4', 'lineItemId' => 'l4', 'state' => 'artwork_check', 'positionNumber' => '1001 - 4'] + self::P,
        ];
        $opus = new class {
            /** @param list<string> $ids */
            public function forLineItems(array $ids, mixed $context): array
            {
                return [];
            }
        };
        $vectura = new class {
            public function forOrder(string $orderId, mixed $context): array
            {
                return [['status' => 'shipped', 'lineItems' => [['orderLineItemId' => 'l3', 'quantity' => 1]]]];
            }
        };
        $pecunia = new class {
            /** @param list<string> $ids */
            public function forOrders(array $ids): array
            {
                return ['o1' => ['settled' => false]];
            }
        };
        $proba = new class {
            public function forOrder(string $orderId, mixed $context): array
            {
                return ['l4' => ['status' => 'approved']];
            }
        };
        $result = $this->service($positions, $opus, $vectura, $pecunia, $proba, $saved)->run(new \DateTimeImmutable('2026-12-22T02:00:00+00:00'));
        static::assertSame([ContradictionRules::PRODUCTION_WITHOUT_JOB, ContradictionRules::SHIPPED_WITHOUT_SHIPMENT, ContradictionRules::PAID_WITH_OPEN_CLAIM,
            ContradictionRules::PROBA_RELEASED_NOT_IN_ORDO], $result['checks']);
        static::assertSame([['production_without_job', 'p1'], ['shipped_without_shipment', 'p2'], ['paid_with_open_claim', null], ['proba_released_not_in_ordo', 'p4']],
            array_map(static fn (array $i): array => [$i['kind'], $i['positionId']], $result['items']));
        static::assertSame(4, $result['count']);
        static::assertSame('2026-12-22T02:00:00+00:00', $result['checkedAt']);
        static::assertSame($result, $saved, 'gespeichert');
    }

    public function testWithoutPartnersAndFailingPartner(): void
    {
        $failing = new class {
            public function forOrder(string $orderId, mixed $context): array
            {
                throw new \RuntimeException('kaputt');
            }
        };
        $result = $this->service([['state' => 'shipped'] + self::P], null, $failing, null, null, $saved)->run();
        static::assertSame([ContradictionRules::SHIPPED_WITHOUT_SHIPMENT], $result['checks'], 'nur Prüfungen mit Lesedienst');
        // Vectura nicht lesbar: keine Sendung bekannt → Eintrag (der Chef sieht nach), die Prüfung bricht nicht ab
        static::assertSame(1, $result['count']);
    }

    /** @param list<array<string, mixed>> $positions */
    private function service(array $positions, ?object $opus, ?object $vectura, ?object $pecunia, ?object $proba, mixed &$saved): ContradictionService
    {
        $config = (new \ReflectionClass(ConfigStub::class))->newInstanceWithoutConstructor();
        $config->saved = &$saved;
        $connection = (new \ReflectionClass(Connection::class))->newInstanceWithoutConstructor();

        return new class($positions, $connection, $config, new NullLogger(), $opus, $vectura, $pecunia, $proba) extends ContradictionService {
            /** @param list<array<string, mixed>> $rows */
            public function __construct(private readonly array $rows, Connection $c, SystemConfigService $s, NullLogger $l, ?object $o, ?object $v, ?object $p, ?object $pr)
            {
                parent::__construct($c, $s, $l, $o, $v, $p, $pr);
            }

            protected function positions(\DateTimeImmutable $now): array
            {
                return $this->rows;
            }
        };
    }
}

/** Speichert nur, was `set` bekommt (ohne Datenbank). */
class ConfigStub extends SystemConfigService
{
    public mixed $saved = null;

    public function set(string $key, mixed $value, ?string $salesChannelId = null): void
    {
        $this->saved = $value;
    }
}
