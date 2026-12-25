<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Move;

use Lohndruckerei\Ordo\Core\Ordo\Station\StationTypeRegistry;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * Hört auf die Ereignisse, die Fach-Plugins in `ordo.station_types.collect` mit `addStartEvents` („begonnen“, 5.34.4) und
 * `addCustomerEvents` („Kunde muss etwas tun bzw. hat gehandelt“, beendet das Einfrieren, 5.34.14) anmelden. Die Namen kennt Ordo erst
 * zur Laufzeit; deshalb meldet dieser Dienst seine Hörer zu Beginn jeder Anfrage bzw. jedes Konsolenbefehls (auch `messenger:consume`)
 * beim Dispatcher an. Die Namen liegen eine Stunde im Cache (`cache.object`, leert sich mit `cache:clear` und bei Plugin-Updates), damit
 * nicht jede Anfrage alle Plugins fragt. Fehler brechen nie etwas ab (nur Log).
 */
class MoveEventListener implements EventSubscriberInterface
{
    public const CACHE_KEY = 'ld_ordo_move_event_names_v1';
    public const CACHE_TTL = 3600;

    private bool $registered = false;

    /** @var array<string, string> Name => Plugin */
    private array $start = [];

    /** @var array<string, string> Name => Plugin */
    private array $customer = [];

    public function __construct(
        private readonly EventDispatcherInterface $dispatcher,
        private readonly StationTypeRegistry $types,
        private readonly MoveStateService $state,
        private readonly CustomerFreezeService $freeze,
        private readonly MoveExecution $execution,
        private readonly LoggerInterface $logger,
        private readonly ?CacheInterface $cache = null,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['register', 4096],
            ConsoleEvents::COMMAND => ['register', 4096],
        ];
    }

    public function register(): void
    {
        if ($this->registered) {
            return;
        }
        $this->registered = true;
        try {
            $names = $this->names();
        } catch (\Throwable $e) {
            $this->logger->warning('Ordo: Ereignisse für „Verschieben“ nicht angemeldet', ['exception' => $e->getMessage()]);

            return;
        }
        $this->start = $names['start'];
        $this->customer = $names['customer'];
        foreach (array_keys($this->start) as $name) {
            $this->dispatcher->addListener($name, [$this, 'onStartEvent'], -300);
        }
        foreach (array_keys($this->customer) as $name) {
            $this->dispatcher->addListener($name, [$this, 'onCustomerEvent'], -300);
        }
    }

    /**
     * @return array{start: array<string, string>, customer: array<string, string>}
     */
    public function names(): array
    {
        $collect = function (): array {
            $collected = $this->types->collect();

            return ['start' => MoveEventRules::names($collected->getStartEvents()), 'customer' => MoveEventRules::names($collected->getCustomerEvents())];
        };
        if ($this->cache === null) {
            return $collect();
        }

        return $this->cache->get(self::CACHE_KEY, static function (ItemInterface $item) use ($collect): array {
            $item->expiresAfter(self::CACHE_TTL);

            return $collect();
        });
    }

    public function onStartEvent(object $event, string $eventName): void
    {
        if ($this->execution->isRunning()) {
            return;
        }
        try {
            $read = MoveEventRules::read($event, $this->start[$eventName] ?? '');
            if ($read === null) {
                return;
            }
            $positionIds = [...$read['positionIds'], ...$this->state->positionsOfLineItems($read['lineItemIds'])];
            $this->state->markStarted($positionIds, $read);
            // 1.53.7 (5.34.15): für die Warnung „Daran wird gerade gearbeitet“ beim Holen
            $this->state->recordWork($positionIds, $eventName, $this->start[$eventName] ?? '', $read['actor']);
        } catch (\Throwable $e) {
            $this->logger->warning('Ordo: Ereignis „begonnen“ nicht auswertbar', ['event' => $eventName, 'exception' => $e->getMessage()]);
        }
    }

    public function onCustomerEvent(object $event, string $eventName): void
    {
        if ($this->execution->isRunning()) {
            return;
        }
        try {
            $read = MoveEventRules::read($event, $this->customer[$eventName] ?? '');
            if ($read === null) {
                return;
            }
            foreach (array_unique([...$read['positionIds'], ...$this->state->positionsOfLineItems($read['lineItemIds'])]) as $positionId) {
                $this->freeze->end($positionId, FreezeRules::END_CUSTOMER_EVENT, ['eventName' => $eventName]);
            }
        } catch (\Throwable $e) {
            $this->logger->warning('Ordo: Kundenereignis nicht auswertbar', ['event' => $eventName, 'exception' => $e->getMessage()]);
        }
    }
}
