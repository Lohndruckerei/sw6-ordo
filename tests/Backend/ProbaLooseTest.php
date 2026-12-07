<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Service\ArtworkSync;
use Lohndruckerei\Ordo\Service\OrderFileService;
use Lohndruckerei\Ordo\Service\PaymentClearance;
use Lohndruckerei\Ordo\Service\TaskService;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;

/**
 * Nachtprüfung 2026-12-06: Proba nur lose (`?object` + method_exists wie Vectura/Pecunia). Ohne Proba lauffähig, ein
 * fremdes Objekt (veralteter Container) gilt als „Proba fehlt“ statt TypeError; mit passender Schnittstelle wie bisher.
 */
class ProbaLooseTest extends TestCase
{
    public function testWithoutProba(): void
    {
        if (!class_exists(EntityRepository::class) || !class_exists(NullLogger::class)) {
            static::markTestSkipped('braucht Shopware (EntityRepository)');
        }
        static::assertSame(false, class_exists('Lohndruckerei\\Proba\\Service\\ArtworkStatusProvider', false), 'Proba ist im Test nicht geladen');

        static::assertSame(false, $this->task(null, null)->isApprovalRestartAvailable(), 'ohne Proba');
        static::assertSame(false, $this->task(new \stdClass(), new \stdClass())->isApprovalRestartAvailable(), 'fremdes Objekt: kein TypeError, gilt als fehlend');
        $reminders = new class () {
            public array $calls = [];

            public function restart(string $artworkId, ?string $reason, mixed $context): void
            {
                $this->calls[] = $artworkId;
            }
        };
        static::assertSame(true, $this->task(null, $reminders)->isApprovalRestartAvailable(), 'mit passender Schnittstelle');

        static::assertSame(false, $this->sync(null)->available(), 'ArtworkSync ohne Proba');
        static::assertSame(false, $this->sync(new \stdClass())->available(), 'ArtworkSync fremdes Objekt');
        $provider = new class () {
            public function forOrder(string $orderId, mixed $context): array
            {
                return [];
            }
        };
        static::assertSame(true, $this->sync($provider)->available(), 'ArtworkSync mit forOrder');
        // ohne Proba: Abgleich tut nichts und wirft nicht
        $this->task(null, null)->syncArtwork(str_repeat('a', 32));
        static::assertTrue(true);
    }

    private function task(?object $provider, ?object $reminders): TaskService
    {
        return new TaskService($this->blank(EntityRepository::class), $this->blank(Connection::class), $this->blank(OrderFileService::class), new NullLogger(), $provider, $reminders);
    }

    private function sync(?object $provider): ArtworkSync
    {
        return new ArtworkSync($this->blank(Connection::class), $this->blank(OrderFileService::class), new NullLogger(), $this->blank(PaymentClearance::class), $provider);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function blank(string $class): object
    {
        return (new \ReflectionClass($class))->newInstanceWithoutConstructor();
    }
}
