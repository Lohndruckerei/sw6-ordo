<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Tests\Backend;

use Lohndruckerei\Ordo\Core\Ordo\Order\OrdoOrderEntity;
use Lohndruckerei\Ordo\Core\Ordo\Position\OrdoPositionEntity;
use Lohndruckerei\Ordo\Event\PositionStateChangedEvent;
use Lohndruckerei\Ordo\Event\PositionStateFlowEvent;
use Lohndruckerei\Ordo\Service\AssignmentService;
use Lohndruckerei\Ordo\Service\OrderFileService;
use Lohndruckerei\Ordo\Service\PositionState;
use Lohndruckerei\Ordo\Service\SupplierOrderManager;
use Lohndruckerei\Ordo\Subscriber\SupplierOrderSubscriber;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityWrittenContainerEvent;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult;
use Shopware\Core\System\StateMachine\Aggregation\StateMachineState\StateMachineStateCollection;
use Shopware\Core\System\StateMachine\Aggregation\StateMachineState\StateMachineStateEntity;
use Shopware\Core\System\StateMachine\StateMachineRegistry;
use Shopware\Core\System\StateMachine\Transition;
use Symfony\Component\EventDispatcher\EventDispatcher;

/**
 * Testbericht F16: Fehler fremder Plugins (Flows, Mails, Listener der Zustandsmaschine) brechen einen gespeicherten
 * Statuswechsel nicht ab – Protokoll und Ordos Folgen laufen, nach außen keine Ausnahme, nur ein Log-Eintrag.
 */
class TransitionFailureTest extends TestCase
{
    private const POSITION = '0196000000007000800000000000f016';
    private const ORDO_ORDER = '0196000000007000800000000000f001';
    private const ORDER = '0196000000007000800000000000f002';
    private const LINE = '0196000000007000800000000000f003';

    public function testFlowListenerThrows(): void
    {
        if (!self::shopware()) {
            return;
        }
        $t = $this->fixture();
        $t->dispatcher->addListener(PositionStateFlowEvent::EVENT_NAME, static function (): void {
            throw new \RuntimeException('Unable to find template "@LdVectura/mail.html.twig"');
        });

        $after = $t->service->transition(self::POSITION, 'release', 'Druckdaten freigegeben', Context::createDefaultContext());

        static::assertSame(PositionState::RELEASED, $after->getStateMachineState()?->getTechnicalName(), 'Wechsel gespeichert');
        static::assertSame([['state_changed', PositionState::AWAITING_PAYMENT, PositionState::RELEASED]], $t->protocol(), 'Protokolleintrag steht');
        static::assertSame([PositionState::RELEASED], $t->changed, 'Ordos Folgen liefen');
        static::assertSame(1, \count($t->logger->records));
        static::assertSame(self::POSITION, $t->logger->records[0]['context']['positionId']);
        static::assertSame('ordo.position.state_changed', $t->logger->records[0]['context']['event']);
        static::assertTrue(str_contains($t->logger->records[0]['context']['exception'], 'LdVectura'), 'Meldung im Log');
    }

    public function testStateMachineListenerThrowsAfterWrite(): void
    {
        if (!self::shopware()) {
            return;
        }
        $t = $this->fixture();
        $t->registry->afterWrite = static function (): void {
            throw new \RuntimeException('Twig: Template fehlt');
        };
        $flows = [];
        $t->dispatcher->addListener(PositionStateFlowEvent::EVENT_NAME, static function (PositionStateFlowEvent $e) use (&$flows): void {
            $flows[] = $e->getPosition()['to'] ?? null;
        });

        $t->service->transition(self::POSITION, 'release', null, Context::createDefaultContext());

        static::assertSame(PositionState::RELEASED, $t->state);
        static::assertSame([['state_changed', PositionState::AWAITING_PAYMENT, PositionState::RELEASED]], $t->protocol(), 'Protokoll trotz Fehler');
        static::assertSame([PositionState::RELEASED], $t->changed, 'Ordos Folgen trotz Fehler');
        static::assertSame([PositionState::RELEASED], $flows, 'Flow-Ereignis trotz Fehler');
        static::assertSame(1, \count($t->logger->records));
    }

    public function testIllegalTransitionStillThrows(): void
    {
        if (!self::shopware()) {
            return;
        }
        $t = $this->fixture();
        $t->registry->beforeWrite = static function (): void {
            throw new \DomainException('Übergang nicht erlaubt');
        };
        $thrown = null;
        try {
            $t->service->transition(self::POSITION, 'start_production', null, Context::createDefaultContext());
        } catch (\DomainException $e) {
            $thrown = $e->getMessage();
        }

        static::assertSame('Übergang nicht erlaubt', $thrown, 'nicht gespeichert: Fehler geht nach außen');
        static::assertSame(PositionState::AWAITING_PAYMENT, $t->state);
        static::assertSame([], $t->protocol());
        static::assertSame([], $t->changed);
        static::assertSame([], $t->logger->records);
    }

    public function testOwnListenerThrowsFlowStillRuns(): void
    {
        if (!self::shopware()) {
            return;
        }
        $t = $this->fixture();
        $t->dispatcher->addListener(PositionStateChangedEvent::class, static function (): void {
            throw new \RuntimeException('Listener kaputt');
        }, -500);
        $flows = 0;
        $t->dispatcher->addListener(PositionStateFlowEvent::EVENT_NAME, static function () use (&$flows): void {
            ++$flows;
        });

        $t->service->transition(self::POSITION, 'release', null, Context::createDefaultContext());

        static::assertSame([PositionState::RELEASED], $t->changed);
        static::assertSame(1, $flows, 'Flow-Ereignis läuft weiter');
        static::assertSame(PositionStateChangedEvent::class, $t->logger->records[0]['context']['event'] ?? null);
    }

    public function testAutoSendFailureDoesNotStopOtherConsequences(): void
    {
        if (!self::shopware()) {
            return;
        }
        $t = $this->fixture();
        $manager = new class extends SupplierOrderManager {
            public function __construct()
            {
            }

            public function autoSend(string $positionId, Context $context): void
            {
                throw new \RuntimeException('LieferLotse: Mail-Template fehlt');
            }
        };
        $logger = TransitionFixture::logger();
        $subscriber = new SupplierOrderSubscriber((new \ReflectionClass(\Doctrine\DBAL\Connection::class))->newInstanceWithoutConstructor(), $manager, $logger);
        // wie im Shop: Senden an den Lieferanten vor Stand und Abschluss (Priorität 0)
        $t->dispatcher->addListener(PositionStateChangedEvent::class, [$subscriber, 'onStateChanged'], 10);

        $t->service->transition(self::POSITION, 'release', null, Context::createDefaultContext());

        static::assertSame([PositionState::RELEASED], $t->changed, 'spätere Listener laufen');
        static::assertSame([], $t->logger->records, 'kein Abbruch des Ereignisses');
        static::assertSame(1, \count($logger->records));
        static::assertSame(self::POSITION, $logger->records[0]['context']['positionId']);
    }

    private static function shopware(): bool
    {
        if (!class_exists(EntityRepository::class) || !class_exists(EventDispatcher::class)) {
            static::markTestSkipped('braucht Shopware');

            return false;
        }

        return true;
    }

    private function fixture(): TransitionFixture
    {
        return new TransitionFixture(self::POSITION, self::ORDO_ORDER, self::ORDER, self::LINE);
    }
}

/** OrderFileService mit Repositorys und Zustandsmaschine im Speicher, echtem Symfony-Dispatcher. */
class TransitionFixture
{
    public string $state = PositionState::AWAITING_PAYMENT;
    /** @var list<array<string, mixed>> */
    public array $events = [];
    /** @var list<?string> */
    public array $changed = [];
    public EventDispatcher $dispatcher;
    /** @var AbstractLogger&object{records: list<array{level: mixed, message: string, context: array<string, mixed>}>} */
    public AbstractLogger $logger;
    public object $registry;
    public OrderFileService $service;

    public function __construct(string $positionId, string $ordoOrderId, string $orderId, string $lineItemId)
    {
        $this->dispatcher = new EventDispatcher();
        $this->logger = self::logger();
        $fixture = $this;
        $this->dispatcher->addListener(PositionStateChangedEvent::class, static function (PositionStateChangedEvent $e) use ($fixture): void {
            $fixture->changed[] = $e->to;
        });

        $positions = new class($fixture, $positionId, $ordoOrderId, $lineItemId) extends EntityRepository {
            public function __construct(private TransitionFixture $f, private string $id, private string $ordoOrderId, private string $lineItemId)
            {
            }

            public function search(Criteria $criteria, Context $context): EntitySearchResult
            {
                $state = new StateMachineStateEntity();
                $state->setId(md5($this->f->state));
                $state->setTechnicalName($this->f->state);
                $position = new OrdoPositionEntity();
                $position->setId($this->id);
                $position->assign(['ordoOrderId' => $this->ordoOrderId, 'orderLineItemId' => $this->lineItemId, 'stateMachineState' => $state]);

                return new EntitySearchResult('ld_ordo_position', 1, new EntityCollection([$position]), null, $criteria, $context);
            }

            public function update(array $data, Context $context): EntityWrittenContainerEvent
            {
                return EntityWrittenContainerEvent::createWithWrittenEvents([], $context, []);
            }
        };
        $orders = new class($ordoOrderId, $orderId) extends EntityRepository {
            public function __construct(private string $id, private string $orderId)
            {
            }

            public function search(Criteria $criteria, Context $context): EntitySearchResult
            {
                $order = new OrdoOrderEntity();
                $order->setId($this->id);
                $order->assign(['orderId' => $this->orderId]);

                return new EntitySearchResult('ld_ordo_order', 1, new EntityCollection([$order]), null, $criteria, $context);
            }
        };
        $events = new class($fixture) extends EntityRepository {
            public function __construct(private TransitionFixture $f)
            {
            }

            public function create(array $data, Context $context): EntityWrittenContainerEvent
            {
                array_push($this->f->events, ...$data);

                return EntityWrittenContainerEvent::createWithWrittenEvents([], $context, []);
            }
        };
        $this->registry = new class($fixture) extends StateMachineRegistry {
            public ?\Closure $beforeWrite = null;
            public ?\Closure $afterWrite = null;

            public function __construct(private TransitionFixture $f)
            {
            }

            public function transition(Transition $transition, Context $context): StateMachineStateCollection
            {
                if ($this->beforeWrite !== null) {
                    ($this->beforeWrite)();
                }
                $this->f->state = PositionState::ACTIONS[$transition->getTransitionName()];
                // wie Shopware: erst gespeichert, dann state_machine.transition / state_enter.* an alle Listener
                if ($this->afterWrite !== null) {
                    ($this->afterWrite)();
                }

                return new StateMachineStateCollection();
            }
        };
        $none = (new \ReflectionClass(EntityRepository::class))->newInstanceWithoutConstructor();
        $assignment = (new \ReflectionClass(AssignmentService::class))->newInstanceWithoutConstructor();
        $this->service = new OrderFileService($none, $orders, $positions, $events, $none, $this->registry, $assignment, $this->dispatcher, $this->logger);
    }

    /** Sammelt Log-Einträge (anonym, damit die Datei ohne Shopware ladbar bleibt). */
    public static function logger(): AbstractLogger
    {
        return new class extends AbstractLogger {
            /** @var list<array{level: mixed, message: string, context: array<string, mixed>}> */
            public array $records = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->records[] = ['level' => $level, 'message' => (string) $message, 'context' => $context];
            }
        };
    }

    /** @return list<array{0: string, 1: ?string, 2: ?string}> */
    public function protocol(): array
    {
        return array_map(static fn (array $e): array => [$e['type'], $e['payload']['from'] ?? null, $e['payload']['to'] ?? null], $this->events);
    }
}
