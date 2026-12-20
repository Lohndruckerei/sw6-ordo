<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Subscriber;

use Lohndruckerei\Ordo\Service\ComplaintProgressService;
use Lohndruckerei\Ordo\Service\StageEvents;
use Shopware\Core\Framework\Context;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Reklamationen (Vertrag admin-api.md 1.10, 5.7.9): hört nur auf Namen bzw. Klassennamen als String, ohne Klassen der
 * anderen Plugins – Opus (`opus.*` mit `complaintId`), Vectura (Sendungen mit `complaintId`, Schadensmeldung) und
 * Pecunia (Regulierung, Erstattung). Ohne das jeweilige Plugin kommen die Ereignisse nie. Wirft nie
 * (ComplaintProgressService fängt alles ab).
 */
class ComplaintSubscriber implements EventSubscriberInterface
{
    public const OPUS = ['opus.job.created', 'opus.job.started', 'opus.job.finished', 'opus.job.cancelled', 'opus.step.blocked', 'opus.step.problem_reported', 'opus.step.unblocked'];
    public const PECUNIA = ['pecunia.complaint.settled', 'pecunia.refund.released', 'pecunia.refund.completed'];
    public const VECTURA_DAMAGE_CLASS = 'Lohndruckerei\Vectura\Event\DamageReportedEvent';

    public function __construct(private readonly ComplaintProgressService $progress)
    {
    }

    public static function getSubscribedEvents(): array
    {
        $events = [];
        foreach (self::OPUS as $name) {
            $events[$name] = ['onOpus', -100];
        }
        foreach (self::PECUNIA as $name) {
            $events[$name] = ['onPecunia', -100];
        }
        $events[StageEvents::VECTURA_EVENT_CLASS] = ['onVectura', -100];
        $events[self::VECTURA_DAMAGE_CLASS] = ['onDamage', -100];

        return $events;
    }

    public function onOpus(object $event, string $eventName = ''): void
    {
        $name = $eventName !== '' ? $eventName : (method_exists($event, 'getName') ? (string) $event->getName() : '');
        $this->progress->onOpus($name, self::values($event), self::context($event));
    }

    public function onPecunia(object $event, string $eventName = ''): void
    {
        $name = $eventName !== '' ? $eventName : (method_exists($event, 'getName') ? (string) $event->getName() : '');
        $this->progress->onPecunia($name, self::values($event), self::context($event));
    }

    public function onVectura(object $event): void
    {
        $key = method_exists($event, 'getKey') ? $event->getKey() : null;
        if (\is_string($key)) {
            $this->progress->onVectura($key, self::values($event), self::context($event));
        }
    }

    public function onDamage(object $event): void
    {
        $this->progress->onDamage(self::values($event), self::context($event));
    }

    /**
     * Nutzlast: `getPayload()`, sonst `getValues()`; liegt `complaintId` eine Ebene tiefer (z. B. `['damage' => …]`), diese.
     *
     * @return array<string, mixed>
     */
    public static function values(object $event): array
    {
        $values = null;
        foreach (['getPayload', 'getValues'] as $method) {
            if (method_exists($event, $method)) {
                try {
                    $values = $event->{$method}();
                } catch (\Throwable) {
                    $values = null;
                }
                if (\is_array($values)) {
                    break;
                }
            }
        }
        if (!\is_array($values)) {
            return [];
        }
        if (\array_key_exists('complaintId', $values) || isset($values['shipmentGroup'])) {
            return $values;
        }
        foreach ($values as $value) {
            if (\is_array($value) && \array_key_exists('complaintId', $value)) {
                return $value;
            }
        }

        return $values;
    }

    private static function context(object $event): Context
    {
        if (method_exists($event, 'getContext')) {
            try {
                $context = $event->getContext();
                if ($context instanceof Context) {
                    return $context;
                }
            } catch (\Throwable) {
            }
        }

        return Context::createDefaultContext();
    }
}
