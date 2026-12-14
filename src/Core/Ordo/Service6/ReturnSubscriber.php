<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Service6;

use Lohndruckerei\Ordo\Core\Ordo\Path\PathSubscriber;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Rückmeldungen der Partner zur Retoure (Vertrag 1.26, 5.17.5), nur über Ereignisnamen (lose): Vectura
 * `vectura.return.received` / `vectura.return.in_transit` (`returnId`), Pecunia `pecunia.complaint.settled` /
 * `pecunia.refund.completed` mit der Retouren-ID als `complaintId`. Fremde IDs (Reklamationen) werden übergangen.
 */
class ReturnSubscriber implements EventSubscriberInterface
{
    public const VECTURA = ['vectura.return.received', 'vectura.return.in_transit'];
    public const PECUNIA = ['pecunia.complaint.settled', 'pecunia.refund.completed'];

    public function __construct(
        private readonly ReturnService $returns,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        $events = [];
        foreach (self::VECTURA as $name) {
            $events[$name] = ['onVectura', -110];
        }
        foreach (self::PECUNIA as $name) {
            $events[$name] = ['onPecunia', -110];
        }

        return $events;
    }

    public function onVectura(object $event, string $eventName = ''): void
    {
        $this->safely($eventName, function () use ($event, $eventName): void {
            $data = PathSubscriber::data($event, 'returnId');
            if ($data !== null) {
                $this->returns->onVectura(self::name($event, $eventName), $data, self::context($event));
            }
        });
    }

    public function onPecunia(object $event, string $eventName = ''): void
    {
        $this->safely($eventName, function () use ($event, $eventName): void {
            $data = PathSubscriber::data($event, 'complaintId') ?? PathSubscriber::data($event, 'returnId');
            if ($data !== null) {
                $this->returns->onPecunia(self::name($event, $eventName), $data, self::context($event));
            }
        });
    }

    private function safely(string $name, callable $action): void
    {
        try {
            $action();
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Rückmeldung zur Retoure nicht übernommen.', ['event' => $name, 'exception' => $e->getMessage()]);
        }
    }

    private static function name(object $event, string $eventName): string
    {
        return $eventName !== '' ? $eventName : (method_exists($event, 'getName') ? (string) $event->getName() : '');
    }

    private static function context(object $event): Context
    {
        if (method_exists($event, 'getContext')) {
            $context = $event->getContext();
            if ($context instanceof Context) {
                return $context;
            }
        }

        return Context::createDefaultContext();
    }
}
