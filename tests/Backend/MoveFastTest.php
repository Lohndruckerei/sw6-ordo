<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Core\Ordo\Move\MoveInfoService;
use Lohndruckerei\Ordo\Core\Ordo\Move\MoveService;
use Lohndruckerei\Ordo\Core\Ordo\Path\StationCountService;
use Lohndruckerei\Ordo\Core\Ordo\Station\StationService;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Api\Context\SystemSource;
use Shopware\Core\Framework\Context;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;

/**
 * Vertrag 1.53.6: `move-targets` schneller ohne andere Antwort (Zähler je Anfrage einmal und kurz im Cache, Stationen nur einmal gelesen),
 * `canMove` und `moveIn.toStationId`/`toStationName` im Lesedienst `ordo.move_info` (eine Abfrage für alle Positionen).
 */
class MoveFastTest extends TestCase
{
    private const A = 'cccccccccccccccccccccccccccc0001';
    private const B = 'cccccccccccccccccccccccccccc0002';
    private const C = 'cccccccccccccccccccccccccccc0003';
    private const P1 = 'dddddddddddddddddddddddddddd0001';
    private const P2 = 'dddddddddddddddddddddddddddd0002';
    private const USER = 'eeeeeeeeeeeeeeeeeeeeeeeeeeee0001';

    private static function ready(): void
    {
        if (!class_exists(Connection::class) || !class_exists(Context::class) || !class_exists(TagAwareAdapter::class)) {
            self::markTestSkipped('Shopware fehlt');
        }
    }

    /** Objekt ohne Konstruktor, Eigenschaften im Scope der Klasse setzen (auch readonly) */
    private static function make(string $class, array $properties): object
    {
        $object = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
        foreach ($properties as $name => $value) {
            $owner = new \ReflectionProperty($object, $name);
            (function () use ($name, $value): void {
                $this->{$name} = $value;
            })->bindTo($object, $owner->getDeclaringClass()->getName())();
        }

        return $object;
    }

    private static function call(object $object, string $method, mixed ...$args): mixed
    {
        return (new \ReflectionMethod($object, $method))->invoke($object, ...$args);
    }

    private static function moves(MoveFastCounts $counts, ?TagAwareAdapter $cache, Context $context): MoveService
    {
        $stations = [];
        foreach ([self::A, self::B, self::C] as $id) {
            $stations[$id] = ['id' => $id, 'plugin' => 'proba', 'typeKey' => 'proba.check'];
        }
        $moves = self::make(MoveService::class, ['counts' => $counts, 'logger' => new NullLogger(), 'cache' => $cache]);
        (function () use ($context, $stations): void {
            $this->base = ['context' => $context, 'chef' => false, 'stationsById' => $stations, 'waiting' => []];
        })->bindTo($moves, MoveService::class)();

        return $moves;
    }

    private static function user(): Context
    {
        $source = new AdminApiSource(self::USER);
        $source->setPermissions(['ld_ordo.move']);

        return new Context($source);
    }

    public function testWaitingCountedOncePerRequestWithSameAnswer(): void
    {
        self::ready();
        $context = self::user();
        $counts = new MoveFastCounts();
        $moves = self::moves($counts, null, $context);
        // B ohne Zahl (null), C ohne Antwort (fehlt) – wie vorher: `waiting` null
        static::assertSame([self::A => 4, self::B => null], self::call($moves, 'waiting', [self::A, self::B], $context));
        static::assertSame([self::B => null], self::call($moves, 'waiting', [self::B, self::C], $context), 'C ohne Antwort fehlt weiter');
        static::assertSame([[self::A, self::B], [self::C]], $counts->asked, 'jede Station nur einmal gezählt (vorher je Position alle neu)');
        static::assertSame([self::A => 4, self::B => null], self::call($moves, 'waiting', [self::A, self::B, self::C], $context));
        static::assertSame(2, \count($counts->asked), 'dritter Aufruf ganz ohne Zählen');
    }

    public function testWaitingCachedPerUserAndRefreshedAfterMove(): void
    {
        self::ready();
        $context = self::user();
        $cache = new TagAwareAdapter(new ArrayAdapter());
        $counts = new MoveFastCounts();
        self::call(self::moves($counts, $cache, $context), 'waiting', [self::A, self::B], $context);
        // nächste Anfrage (neuer Dienst, gleicher Benutzer): aus dem Cache, gleiche Zahlen
        $second = self::moves($counts, $cache, $context);
        static::assertSame([self::A => 4, self::B => null], self::call($second, 'waiting', [self::A, self::B], $context));
        static::assertSame(1, \count($counts->asked), 'aus dem Cache');
        // anderer Benutzer zählt selbst
        $other = new AdminApiSource('eeeeeeeeeeeeeeeeeeeeeeeeeeee0002');
        $otherContext = new Context($other);
        self::call(self::moves($counts, $cache, $otherContext), 'waiting', [self::A], $otherContext);
        static::assertSame(2, \count($counts->asked), 'je Benutzer eigener Eintrag');
        // nach einer Verschiebung zählt Ordo neu
        self::call($second, 'forgetWaiting');
        self::call(self::moves($counts, $cache, $context), 'waiting', [self::A], $context);
        static::assertSame(3, \count($counts->asked), 'nach eigener Verschiebung frisch');
        static::assertSame(20, MoveService::WAITING_TTL);
    }

    public function testStationsReadOncePerReadingScope(): void
    {
        self::ready();
        $connection = (new \ReflectionClass(MoveFastConnection::class))->newInstanceWithoutConstructor();
        $stations = self::make(StationService::class, ['connection' => $connection]);
        $stations->stationById(self::A);
        $stations->stationById(self::B);
        static::assertSame(2, $connection->stationQueries, 'ohne remember() wie bisher je Aufruf');
        $found = $stations->remember(static function () use ($stations): ?array {
            $stations->stationById(self::A);
            $stations->remember(static fn () => $stations->stationById(self::B));

            return $stations->stationById(self::A);
        });
        static::assertSame(3, $connection->stationQueries, 'in remember() einmal, auch verschachtelt');
        static::assertSame('Prüfen', $found['name']);
        $stations->stationById(self::A);
        static::assertSame(4, $connection->stationQueries, 'danach wieder frisch');
    }

    public function testCanMoveInMoveInfoOneCallForAllPositions(): void
    {
        self::ready();
        $connection = (new \ReflectionClass(MoveFastConnection::class))->newInstanceWithoutConstructor();
        $fake = (new \ReflectionClass(MoveFastMoves::class))->newInstanceWithoutConstructor();
        $info = new MoveInfoService($connection, (new \ReflectionClass(StationService::class))->newInstanceWithoutConstructor(), new NullLogger(),
            static fn (): MoveService => $fake);
        $context = self::user();
        $result = $info->forPositions([self::P1, self::P2, 'kaputt'], $context);
        static::assertSame(true, $result[self::P1]['canMove']);
        static::assertSame(false, $result[self::P2]['canMove'], 'fehlt in canMoveFor → false');
        static::assertSame([[self::P1, self::P2]], $fake->asked, 'ein Aufruf für alle bekannten Positionen');
        static::assertSame(['moveIn', 'frozen', 'canMove', 'moveButton', 'returnButton', 'moveOut'], array_keys($result[self::P1]));
        static::assertSame('move', $result[self::P1]['moveButton']['mode']);
        static::assertSame('none', $result[self::P2]['moveButton']['mode'], 'fehlt im Werkzeugkasten → grau');
        static::assertSame(false, $result[self::P2]['returnButton']['enabled']);
        $lines = $info->forLineItems(['ffffffffffffffffffffffffffff0001'], $context);
        static::assertSame(['positionId' => self::P1, 'moveIn' => null, 'frozen' => false, 'canMove' => true], array_intersect_key($lines['ffffffffffffffffffffffffffff0001'],
            array_flip(['positionId', 'moveIn', 'frozen', 'canMove'])));
        // ohne Kontext (fremde Listen): false, MoveService wird nicht gefragt
        $fake->asked = [];
        static::assertSame(false, $info->forPositions([self::P1])[self::P1]['canMove']);
        static::assertSame([], $fake->asked);
    }

    public function testCanMoveForWithoutUserIsFalse(): void
    {
        self::ready();
        $moves = self::make(MoveService::class, []);
        static::assertSame([self::P1 => false], $moves->canMoveFor([self::P1, 'kaputt'], new Context(new AdminApiSource(null))));
        static::assertSame([self::P1 => false], $moves->canMoveFor([self::P1], new Context(new SystemSource())), 'Automatik ist kein Benutzer');
        static::assertSame([], $moves->canMoveFor([], self::user()));
    }

    public function testMoveInCarriesTargetStation(): void
    {
        self::ready();
        $connection = (new \ReflectionClass(MoveFastConnection::class))->newInstanceWithoutConstructor();
        $connection->moves = [[
            'id' => 'aaaaaaaaaaaaaaaaaaaaaaaaaaaa1001', 'positionId' => self::P1, 'state' => 'open', 'level' => 'position', 'userId' => self::USER,
            'fromStationId' => self::C, 'fromStationName' => 'Kundenservice', 'fromWorkspaceName' => 'Kundenservice',
            'toStationId' => self::A, 'toStationName' => 'Zu versenden', 'returnOfMoveId' => 'aaaaaaaaaaaaaaaaaaaaaaaaaaaa1000',
            'reasonLabel' => null, 'text' => '', 'userName' => 'Heiner', 'execution' => '{"kind":"restore"}', 'createdAt' => null,
        ]];
        $admin = new AdminApiSource(null);
        $admin->setIsAdmin(true);
        $info = new MoveInfoService($connection, (new \ReflectionClass(StationService::class))->newInstanceWithoutConstructor(), new NullLogger());
        $moveIn = $info->forPositions([self::P1], new Context($admin))[self::P1]['moveIn'];
        static::assertSame(self::A, $moveIn['toStationId'], 'Rückgabe: Ziel ist die Ursprungsstation');
        static::assertSame('Zu versenden', $moveIn['toStationName']);
        static::assertSame('aaaaaaaaaaaaaaaaaaaaaaaaaaaa1000', $moveIn['returnOfMoveId']);
        static::assertSame(false, $moveIn['canUndo'], 'Rückgabe mit wiederhergestelltem Stand ist nicht rückgängig zu machen');
        static::assertSame(true, $moveIn['canReturn']);
    }
}

if (class_exists(Connection::class)) {
    /** Antworten für StationService (Stationen) und MoveInfoService (Positionen, Verschiebungen); zählt Stations-Abfragen. */
    class MoveFastConnection extends Connection
    {
        public int $stationQueries = 0;

        /** @var list<array<string, mixed>> */
        public array $moves = [];

        public function fetchAllAssociative(string $query, array $params = [], array $types = []): array
        {
            if (str_contains($query, 'FROM `ld_ordo_station`')) {
                ++$this->stationQueries;
                $row = static fn (string $id, string $name): array => ['id' => $id, 'type_key' => 'proba.check', 'plugin' => 'proba', 'name' => $name, 'short_name' => null,
                    'icon' => null, 'color' => null, 'kind' => 'flow', 'config' => null, 'active' => 1, 'hidden' => 0, 'hide_when_empty' => 0, 'position' => 1];

                return [$row('cccccccccccccccccccccccccccc0001', 'Prüfen'), $row('cccccccccccccccccccccccccccc0002', 'Eingang')];
            }

            return str_contains($query, 'FROM `ld_ordo_move`') ? $this->moves : [];
        }

        public function fetchAllKeyValue(string $query, array $params = [], array $types = []): array
        {
            if (str_contains($query, '`order_line_item_id` IN')) {
                return ['ffffffffffffffffffffffffffff0001' => 'dddddddddddddddddddddddddddd0001'];
            }

            // bekannte Positionen (customer_freeze)
            return ['dddddddddddddddddddddddddddd0001' => 0, 'dddddddddddddddddddddddddddd0002' => 1];
        }
    }

    /** Zähler der Stationen: A = 4, B ohne Zahl, C ohne Antwort; merkt sich jede Frage. */
    class MoveFastCounts extends StationCountService
    {
        /** @var list<list<string>> */
        public array $asked = [];

        public function __construct()
        {
        }

        public function countStations(array $stations, Context $context): array
        {
            $this->asked[] = array_keys($stations);
            $all = ['cccccccccccccccccccccccccccc0001' => ['todo' => 4], 'cccccccccccccccccccccccccccc0002' => ['todo' => null]];

            return array_intersect_key($all, $stations);
        }
    }

    /** canMoveFor(): nur P1 darf; merkt sich jede Frage. */
    class MoveFastMoves extends MoveService
    {
        /** @var list<list<string>> */
        public array $asked = [];

        public function canMoveFor(array $positionIds, Context $context): array
        {
            $this->asked[] = $positionIds;

            return ['dddddddddddddddddddddddddddd0001' => true];
        }

        /** 1.53.7: canMove, moveButton, returnButton in einem Aufruf */
        public function toolboxFor(array $positionIds, Context $context): array
        {
            $this->asked[] = $positionIds;

            return ['dddddddddddddddddddddddddddd0001' => ['canMove' => true,
                'moveButton' => ['mode' => 'move', 'text' => 'Verschieben', 'reason' => null],
                'returnButton' => ['enabled' => false, 'text' => 'Zurückgeben', 'reason' => 'Kam nicht von einer anderen Station.', 'target' => null]]];
        }
    }
}
