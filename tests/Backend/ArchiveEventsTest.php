<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Event\ArchiveDeletedEvent;
use Lohndruckerei\Ordo\Event\ArchiveFileEvent;
use Lohndruckerei\Ordo\Event\ArchiveStoredEvent;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Context;
use Symfony\Component\EventDispatcher\EventDispatcher;

/**
 * Archiv-Ereignisse kommen unter ihrem Namen an (`ordo.archive.stored` / `.deleted`), denn Proba, Opus und der
 * Flow Builder hören auf den Namen (INTEGRATION „Ordo Archiv (Q21)“; Befund Shop-Test 2026-12-03).
 */
class ArchiveEventsTest extends TestCase
{
    private const ARCHIVE = [
        'archiveFileId' => '0190a1b2c3d4e5f60718293a4b5c6d70',
        'orderId' => '0190a1b2c3d4e5f60718293a4b5c6d7e',
        'lineItemId' => '0190a1b2c3d4e5f60718293a4b5c6d7f',
        'kind' => 'artwork',
        'version' => 1,
        'name' => 'Flyer.pdf',
        'source' => 'proba',
    ];

    /**
     * @return iterable<string, array{0: string, 1: class-string<ArchiveFileEvent>}>
     */
    public static function events(): iterable
    {
        yield 'eingeliefert' => ['ordo.archive.stored', ArchiveStoredEvent::class];
        yield 'gelöscht' => ['ordo.archive.deleted', ArchiveDeletedEvent::class];
    }

    /**
     * @dataProvider events
     *
     * @param class-string<ArchiveFileEvent> $class
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('events')]
    public function testListenerByNameReceivesEvent(string $name, string $class): void
    {
        if (!class_exists(EventDispatcher::class) || !class_exists(Context::class)) {
            static::markTestSkipped('ohne Shopware-Autoloader (Symfony EventDispatcher fehlt)');
        }
        $dispatcher = new EventDispatcher();
        $received = [];
        $dispatcher->addListener($name, static function (ArchiveFileEvent $event) use (&$received): void {
            $received[] = $event->getValues()['archive'];
        });

        $event = new $class(self::ARCHIVE + ($class === ArchiveDeletedEvent::class ? ['rule' => 'artwork: 24 Monate ab Abschluss'] : []), Context::createDefaultContext());
        static::assertSame($name, $event->getName());
        ArchiveFileEvent::dispatchTo($dispatcher, $event);

        static::assertSame(1, \count($received));
        static::assertSame(self::ARCHIVE['archiveFileId'], $received[0]['archiveFileId']);
        static::assertSame(self::ARCHIVE['lineItemId'], $received[0]['lineItemId']);
    }

    /**
     * Schutz gegen den Rückfall: Archiv-Dienste senden ihre Ereignisse nur über `ArchiveFileEvent::dispatchTo`.
     */
    public function testServicesDispatchByName(): void
    {
        foreach (glob(\dirname(__DIR__, 2) . '/src/Archive/*.php') ?: [] as $file) {
            $code = (string) file_get_contents($file);
            static::assertSame(0, preg_match('/->dispatch\(\s*new\s+Archive\w*Event/', $code), basename($file) . ': Ereignis ohne Namen gesendet');
        }
        $code = (string) file_get_contents(\dirname(__DIR__, 2) . '/src/Archive/ArchiveService.php');
        static::assertTrue(str_contains($code, 'ArchiveFileEvent::dispatchTo($this->dispatcher, new ArchiveStoredEvent('));
        $code = (string) file_get_contents(\dirname(__DIR__, 2) . '/src/Archive/ArchiveRetention.php');
        static::assertTrue(str_contains($code, 'ArchiveFileEvent::dispatchTo($this->dispatcher, new ArchiveDeletedEvent('));
    }
}
