<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Path;

use Lohndruckerei\Ordo\Service\StageEvents;
use Lohndruckerei\Ordo\Service\TaskRules;
use Lohndruckerei\Ordo\Service\TaskService;
use Psr\Log\LoggerInterface;
use Shopware\Core\Content\Flow\Dispatching\Aware\ScalarValuesAware;
use Shopware\Core\Framework\Context;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Antworten der Fach-Plugins zum Auftragsweg (Vertrag 1.22): Entscheidung der Datenprüfung über eine Anfrage
 * (`proba.artwork.request_decided`, 5.13.5) und „Problem melden“ aus Opus' eigenem Dialog (`opus.step.problem_reported`,
 * 5.13.3: Ordo legt die Aufgabe daraus an, nie doppelt). Lose über die Namen; Fehler brechen nie das fremde Plugin ab.
 */
class PathSubscriber implements EventSubscriberInterface
{
    public const PROBA_DECIDED = 'proba.artwork.request_decided';
    public const OPUS_PROBLEM = 'opus.step.problem_reported';

    public function __construct(
        private readonly PathService $pathService,
        private readonly TaskService $taskService,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            self::PROBA_DECIDED => ['onRequestDecided', -100],
            self::OPUS_PROBLEM => ['onOpusProblem', -100],
        ];
    }

    public function onRequestDecided(object $event): void
    {
        try {
            $data = self::data($event, 'requestId');
            if ($data !== null) {
                $this->pathService->requestDecided($data);
            }
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Entscheidung der Datenprüfung nicht ausgewertet.', ['exception' => $e->getMessage()]);
        }
    }

    /** Aufgabe `problem` je Position aus Opus' Problem-Dialog; mit `holdJob` angehalten (S-OP-3 c). */
    public function onOpusProblem(object $event, string $eventName = self::OPUS_PROBLEM): void
    {
        try {
            $read = StageEvents::read($eventName, $event);
            if ($read === null || $read['positionIds'] === []) {
                return;
            }
            $data = self::data($event, null) ?? [];
            $inner = \is_array($data['data'] ?? null) ? $data['data'] : $data;
            $text = PathService::text($inner['text'] ?? $inner['note'] ?? $inner['blockReasonText'] ?? $read['meta']['reason'] ?? null, 5000)
                ?? 'Problem gemeldet (Opus)';
            $holdJob = (bool) ($inner['holdJob'] ?? false);
            $workspaceId = $inner['workspaceId'] ?? null;
            $eventId = $read['meta']['eventId'] ?? null;
            $context = Context::createDefaultContext();
            foreach ($read['positionIds'] as $positionId) {
                // dieselbe Meldung nur einmal (eventId)
                if ($eventId !== null && (($this->taskService->openOfPosition(TaskRules::PROBLEM, $positionId)['data']['opusEventId'] ?? null) === $eventId)) {
                    continue;
                }
                $this->pathService->problemFromOwner($positionId, $text, $workspaceId, $holdJob, ['opusEventId' => $eventId, 'plugin' => 'opus'], $context);
            }
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Problem-Meldung aus Opus nicht übernommen.', ['exception' => $e->getMessage()]);
        }
    }

    /**
     * Werte eines fremden Ereignisses: `getValues()` (ScalarValuesAware), sonst `getPayload()`; mit `$key` das erste Array, das ihn enthält.
     *
     * @return array<string, mixed>|null
     */
    public static function data(object $event, ?string $key): ?array
    {
        $values = null;
        if ($event instanceof ScalarValuesAware || method_exists($event, 'getValues')) {
            $values = $event->getValues();
        } elseif (method_exists($event, 'getPayload')) {
            $values = $event->getPayload();
        }
        if (!\is_array($values)) {
            return null;
        }
        if ($key === null || \array_key_exists($key, $values)) {
            return $values;
        }
        foreach ($values as $value) {
            if (\is_array($value) && \array_key_exists($key, $value)) {
                return $value;
            }
        }

        return null;
    }
}
