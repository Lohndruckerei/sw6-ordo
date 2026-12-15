<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Path;

use Lohndruckerei\Ordo\Service\StageEvents;
use Lohndruckerei\Ordo\Service\TaskRules;
use Lohndruckerei\Ordo\Service\TaskService;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Shopware\Core\Content\Flow\Dispatching\Aware\ScalarValuesAware;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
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
    public const OPUS_UNBLOCKED = 'opus.step.unblocked';

    public function __construct(
        private readonly PathService $pathService,
        private readonly TaskService $taskService,
        private readonly LoggerInterface $logger,
        private readonly Connection $connection,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            self::PROBA_DECIDED => ['onRequestDecided', -100],
            self::OPUS_PROBLEM => ['onOpusProblem', -100],
            self::OPUS_UNBLOCKED => ['onOpusUnblocked', -100],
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
            // Opus-Ereignisse nennen Bestellpositionen (`lineItemIds`), nicht Ordo-Positionen
            $positionIds = $read === null ? [] : ($read['positionIds'] !== [] ? $read['positionIds'] : $this->positionsOf($read['lineItemIds']));
            if ($positionIds === []) {
                return;
            }
            $problem = self::problemValues(self::data($event, null) ?? [], $read['meta']['reason'] ?? null);
            $text = $problem['text'];
            $holdJob = $problem['holdJob'];
            $workspaceId = $problem['workspaceId'];
            $eventId = $read['meta']['eventId'] ?? null;
            $context = Context::createDefaultContext();
            foreach ($positionIds as $positionId) {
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

    /** Ab 1.36: „Problem gelöst, freigeben“ in Opus erledigt die Problem-Aufgabe aus Opus und hebt den Halt auf. */
    public function onOpusUnblocked(object $event, string $eventName = self::OPUS_UNBLOCKED): void
    {
        try {
            $read = StageEvents::read($eventName, $event);
            $positionIds = $read === null ? [] : ($read['positionIds'] !== [] ? $read['positionIds'] : $this->positionsOf($read['lineItemIds']));
            $note = $read['meta']['reason'] ?? null;
            $context = Context::createDefaultContext();
            foreach ($positionIds as $positionId) {
                $this->pathService->problemResolvedByOwner($positionId, 'opus', \is_string($note) ? $note : null, $context);
            }
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Freigabe aus Opus nicht übernommen.', ['exception' => $e->getMessage()]);
        }
    }

    /**
     * Ordo-Positionen zu Bestellpositionen.
     *
     * @param list<string> $lineItemIds
     *
     * @return list<string>
     */
    private function positionsOf(array $lineItemIds): array
    {
        $ids = array_values(array_filter($lineItemIds, [Uuid::class, 'isValid']));
        if ($ids === []) {
            return [];
        }

        return array_values(array_map('strval', $this->connection->fetchFirstColumn(
            'SELECT LOWER(HEX(`id`)) FROM `ld_ordo_position` WHERE `order_line_item_id` IN (:ids)',
            ['ids' => Uuid::fromHexToBytesList($ids)],
            ['ids' => ArrayParameterType::BINARY],
        )));
    }

    /**
     * Angaben einer Problem-Meldung aus Opus (`opus.step.problem_reported`): Opus-Ereignisse liefern ihre Werte unter `opus`
     * (`getValues()['opus']`), ältere bzw. andere Quellen unter `data` oder auf oberster Ebene.
     *
     * @param array<string, mixed> $values
     *
     * @return array{text: string, holdJob: bool, workspaceId: ?string}
     */
    public static function problemValues(array $values, mixed $fallbackReason = null): array
    {
        $inner = $values;
        foreach (['opus', 'data'] as $key) {
            if (\is_array($values[$key] ?? null)) {
                $inner = $values[$key];
                break;
            }
        }
        $workspaceId = $inner['workspaceId'] ?? null;

        return [
            'text' => PathService::text($inner['text'] ?? $inner['note'] ?? $inner['blockReasonText'] ?? $fallbackReason, 5000) ?? 'Problem gemeldet (Opus)',
            'holdJob' => (bool) ($inner['holdJob'] ?? false),
            'workspaceId' => \is_string($workspaceId) && $workspaceId !== '' ? strtolower($workspaceId) : null,
        ];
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
