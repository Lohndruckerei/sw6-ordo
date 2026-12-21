<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Core\Ordo\Insight\DunningHintService;
use Lohndruckerei\Ordo\Service\OrderFileService;
use Lohndruckerei\Ordo\Service\TaskService;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/** G-36 (Gesamttest 21.12., Vertrag 1.43, 5.26): Mahnstand der Rechnung über Pecunias `forOrders` (ab Zahlungsalltag 1.3), lose. */
class InvoiceDunningTest extends TestCase
{
    private const ORDO = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private const ORDER = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

    public function testForOrders(): void
    {
        $pecunia = new class() {
            /** @var list<list<string>> */
            public array $calls = [];

            public function forCustomers(array $ids): array
            {
                return [];
            }

            public function forOrders(array $ids): array
            {
                $this->calls[] = $ids;

                return [InvoiceDunningTest::order() => ['invoiceNumber' => '1016', 'state' => 'open', 'closed' => false, 'level' => 2, 'levelName' => '1. Mahnung',
                    'kind' => 'notice', 'feeTotal' => 2.5, 'dunningBlocked' => true, 'blockReason' => 'Kunde klärt', 'secret' => 'x']];
            }
        };
        $service = $this->service($pecunia);
        if ($service === null) {
            self::markTestSkipped('Shopware fehlt');
        }
        self::assertTrue($service->invoiceAvailable());
        $row = $service->invoiceForOrdoOrder(strtoupper(self::ORDO));
        self::assertSame([[self::ORDER]], $pecunia->calls);
        self::assertSame('1. Mahnung', $row['levelName'] ?? null);
        self::assertSame(true, $row['dunningBlocked'] ?? null);
        self::assertSame(false, \array_key_exists('secret', $row ?? []));
        self::assertSame(null, $service->invoiceForOrdoOrder('kein-hex'));
    }

    public function testOhnePecunia13(): void
    {
        $old = new class() {
            public function forCustomers(array $ids): array
            {
                return [];
            }
        };
        $throws = new class() {
            public function forOrders(array $ids): array
            {
                throw new \RuntimeException('kaputt');
            }
        };
        foreach ([null, $old, $throws] as $pecunia) {
            $service = $this->service($pecunia);
            if ($service === null) {
                self::markTestSkipped('Shopware fehlt');
            }
            self::assertSame(null, $service->invoiceForOrdoOrder(self::ORDO));
        }
        self::assertSame(false, $this->service($old)?->invoiceAvailable());
    }

    public static function order(): string
    {
        return self::ORDER;
    }

    private function service(?object $pecunia): ?DunningHintService
    {
        if (!class_exists(Connection::class) || !class_exists(NullLogger::class)) {
            return null;
        }
        $connection = (new \ReflectionClass(InvoiceDunningConnection::class))->newInstanceWithoutConstructor();
        $tasks = (new \ReflectionClass(TaskService::class))->newInstanceWithoutConstructor();
        $files = (new \ReflectionClass(OrderFileService::class))->newInstanceWithoutConstructor();

        return new DunningHintService($connection, $tasks, $files, new NullLogger(), $pecunia);
    }
}

if (class_exists(Connection::class)) {
    /** Liefert zu jeder Akte die Bestellung ORDER. */
    class InvoiceDunningConnection extends Connection
    {
        public function fetchOne(string $query, array $params = [], array $types = []): mixed
        {
            return InvoiceDunningTest::order();
        }
    }
}
