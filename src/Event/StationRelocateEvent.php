<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

use Shopware\Core\Framework\Context;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Server-Ereignis `ordo.station.relocate` (Vertrag 1.52, admin-api.md 5.34.11): Eine Station wird abgeschaltet, auf der noch Arbeit liegt,
 * und ihr Typ hat sich mit `addRelocator` angemeldet. Der Eigentümer verlegt seine wartende Arbeit selbst nach `getTargetStation()` und
 * antwortet mit `handled($moved, $failed)`; Ordo verschiebt dann nicht zusätzlich je Position. Hörer nutzen nur den Namen.
 *
 * Stationen in der Form `{id, typeKey, plugin, name, config, section}`; `getActor()` `{userId, userName}`; `$failed` als Liste
 * `{positionId?, lineItemId?, error}`.
 */
class StationRelocateEvent extends Event
{
    public const NAME = 'ordo.station.relocate';

    private bool $handled = false;

    private int $moved = 0;

    /** @var list<array<string, mixed>> */
    private array $failed = [];

    /**
     * @param array<string, mixed> $station
     * @param array<string, mixed> $targetStation
     * @param array{userId: ?string, userName: ?string} $actor
     */
    public function __construct(
        private readonly array $station,
        private readonly array $targetStation,
        private readonly ?string $reason,
        private readonly array $actor,
        private readonly Context $context,
    ) {
    }

    /** @return array<string, mixed> */
    public function getStation(): array
    {
        return $this->station;
    }

    /** @return array<string, mixed> */
    public function getTargetStation(): array
    {
        return $this->targetStation;
    }

    public function getReason(): ?string
    {
        return $this->reason;
    }

    /** @return array{userId: ?string, userName: ?string} */
    public function getActor(): array
    {
        return $this->actor;
    }

    public function getContext(): Context
    {
        return $this->context;
    }

    /** @param list<array<string, mixed>> $failed */
    public function handled(int $moved, array $failed = []): void
    {
        $this->handled = true;
        $this->moved += max(0, $moved);
        foreach ($failed as $entry) {
            if (\is_array($entry)) {
                $this->failed[] = [
                    'positionId' => \is_string($entry['positionId'] ?? null) ? strtolower($entry['positionId']) : null,
                    'lineItemId' => \is_string($entry['lineItemId'] ?? null) ? strtolower($entry['lineItemId']) : null,
                    'error' => mb_substr(trim((string) ($entry['error'] ?? 'Nicht verschoben.')), 0, 500) ?: 'Nicht verschoben.',
                ];
            }
        }
    }

    public function isHandled(): bool
    {
        return $this->handled;
    }

    public function getMoved(): int
    {
        return $this->moved;
    }

    /** @return list<array<string, mixed>> */
    public function getFailed(): array
    {
        return $this->failed;
    }
}
