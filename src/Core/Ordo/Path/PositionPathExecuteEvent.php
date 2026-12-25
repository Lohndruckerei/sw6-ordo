<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Path;

use Shopware\Core\Framework\Context;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Server-Ereignis `ordo.position_path.execute` (Vertrag 1.22, admin-api.md 5.13.4): Ordo hat Regeln und Rechte geprüft, der
 * Eigentümer des Schritts führt aus. Nur das Plugin, dem `getStepKey()` gehört (`getPlugin()`), antwortet mit `handled()`
 * bzw. `fail()`; danach stoppt das Ereignis.
 *
 * Ab 1.52 („Verschieben“, 5.34.6/5.34.10), nur ergänzt: neue Aktion `relocate` an den Eigentümer der **Zielstation** (die Position
 * soll an dieser Station weiterlaufen; `getTargetKey()` = `station:<ordoStationId>`), dazu `getTargetStation()`, `getFromStation()`
 * (je `{id, typeKey, plugin, name, config, section}` bzw. null), `getMoveId()` und `getUndoOfMoveId()` (gesetzt beim Rückgängig: der
 * Eigentümer stellt den Weg vor dieser Verschiebung genau wieder her oder antwortet mit `fail`). Bei `move`/`back` aus „Verschieben“
 * kommt `getTargetStation()` ebenfalls mit. Beispiel in einem Fach-Plugin:
 *
 *     if ($event->getPlugin() !== 'proba') { return; }
 *     if ($event->getAction() === 'relocate') {
 *         $undo = $event->getUndoOfMoveId();          // null = neue Verschiebung
 *         $station = $event->getTargetStation();      // ['id' => …, 'typeKey' => 'proba.check', …]
 *         // … Position in den Eingang legen bzw. Zustand vor $undo wiederherstellen …
 *         $event->handled();                          // oder $event->fail('Inzwischen begonnen.');
 *     }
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
        // ab 1.52 (5.34.10), optional: bestehende Aufrufer bleiben unverändert
        private readonly ?array $targetStation = null,
        private readonly ?array $fromStation = null,
        private readonly ?string $moveId = null,
        private readonly ?string $undoOfMoveId = null,
    ) {
    }

    /** @return array{id: string, typeKey: string, plugin: ?string, name: string, config: array<string, mixed>, section: ?string}|null */
    public function getTargetStation(): ?array
    {
        return $this->targetStation;
    }

    /** @return array{id: string, typeKey: string, plugin: ?string, name: string, config: array<string, mixed>, section: ?string}|null */
    public function getFromStation(): ?array
    {
        return $this->fromStation;
    }

    public function getMoveId(): ?string
    {
        return $this->moveId;
    }

    public function getUndoOfMoveId(): ?string
    {
        return $this->undoOfMoveId;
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
