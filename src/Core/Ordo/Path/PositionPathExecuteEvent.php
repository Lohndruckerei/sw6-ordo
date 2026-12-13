<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Path;

use Shopware\Core\Framework\Context;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Server-Ereignis `ordo.position_path.execute` (Vertrag 1.22, admin-api.md 5.13.4): Ordo hat Regeln und Rechte geprüft, der
 * Eigentümer des Schritts führt aus. Nur das Plugin, dem `getStepKey()` gehört (`getPlugin()`), antwortet mit `handled()`
 * bzw. `fail()`; danach stoppt das Ereignis.
 */
final class PositionPathExecuteEvent extends Event
{
    public const NAME = 'ordo.position_path.execute';

    private bool $handled = false;

    private ?string $error = null;

    /** @var array<string, mixed> */
    private array $result = [];

    /**
     * @param array{userId: ?string, userName: ?string} $actor
     * @param array<string, mixed> $position wie in `ordo.position_path.collect`
     */
    public function __construct(
        private readonly string $action,
        private readonly string $plugin,
        private readonly string $stepKey,
        private readonly ?string $targetKey,
        private readonly ?string $reason,
        private readonly array $actor,
        private readonly array $position,
        private readonly string $eventId,
        private readonly Context $context,
    ) {
    }

    public function getAction(): string
    {
        return $this->action;
    }

    public function getPlugin(): string
    {
        return $this->plugin;
    }

    public function getStepKey(): string
    {
        return $this->stepKey;
    }

    public function getTargetKey(): ?string
    {
        return $this->targetKey;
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

    /** @return array<string, mixed> */
    public function getPosition(): array
    {
        return $this->position;
    }

    /** Kennung des Vorgangs: meldet der Eigentümer ihn mit eigenem Ereignis, fasst Ordo beides zu einem Protokolleintrag zusammen. */
    public function getEventId(): string
    {
        return $this->eventId;
    }

    public function getContext(): Context
    {
        return $this->context;
    }

    /** @param array<string, mixed> $result */
    public function handled(array $result = []): void
    {
        $this->handled = true;
        $this->result = $result;
        $this->stopPropagation();
    }

    public function fail(string $message): void
    {
        $this->error = mb_substr(trim($message), 0, 500) ?: 'Diese Aktion ist gerade nicht möglich.';
        $this->stopPropagation();
    }

    public function isHandled(): bool
    {
        return $this->handled;
    }

    public function getError(): ?string
    {
        return $this->error;
    }

    /** @return array<string, mixed> */
    public function getResult(): array
    {
        return $this->result;
    }
}
