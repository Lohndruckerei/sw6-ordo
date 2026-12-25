<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Move;

/**
 * Merker „eine Verschiebung läuft gerade“ (Vertrag 1.52, admin-api.md 5.34.4/5.34.14): Was während der Ausführung einer Verschiebung,
 * eines Rückgängig oder eines Verlegens beim Abschalten gemeldet wird (Statuswechsel, Aktionen, Ereignisse der Eigentümer), setzt nie
 * `started`, beendet kein Einfrieren und geht als Statuswechsel ohne Flow-Builder-Schnittstelle hinaus. Ein Dienst je Prozess, ohne
 * Abhängigkeiten, damit OrderFileService, PathService und die Hörer ihn nutzen können, ohne MoveService zu kennen.
 */
class MoveExecution
{
    private int $depth = 0;

    /** @var list<string> laufende moveIds (innerste zuletzt) */
    private array $moveIds = [];

    /**
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    public function run(?string $moveId, callable $callback): mixed
    {
        ++$this->depth;
        if ($moveId !== null) {
            $this->moveIds[] = $moveId;
        }
        try {
            return $callback();
        } finally {
            --$this->depth;
            if ($moveId !== null) {
                array_pop($this->moveIds);
            }
        }
    }

    public function isRunning(): bool
    {
        return $this->depth > 0;
    }

    public function currentMoveId(): ?string
    {
        return $this->moveIds === [] ? null : $this->moveIds[\count($this->moveIds) - 1];
    }
}
