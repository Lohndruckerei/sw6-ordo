<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Path;

use Shopware\Core\Framework\Context;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Server-Ereignis `ordo.position_path.collect` (Vertrag 1.22, admin-api.md 5.13.2), einmal je Akte für alle Positionen.
 * Fach-Plugins hören nur auf den Namen (Typ-Hinweis `object`) und melden ihre Schritte mit `addSteps()`:
 *
 *     public static function getSubscribedEvents(): array { return ['ordo.position_path.collect' => ['collect', 10]]; }
 *     public function collect(object $event): void {
 *         foreach ($event->getPositions() as $position) {
 *             $event->addSteps('opus', 'production', $position['positionId'], [
 *                 ['key' => 'opus:step:4711', 'label' => 'Schneiden', 'state' => 'current', 'actions' => ['forward', 'skip'], 'skippable' => true],
 *             ]);
 *         }
 *     }
 *
 * Mehrere Plugins dürfen einen Abschnitt füllen (Reihenfolge der Meldung). Fehlerhafte Schritte verwirft Ordo (PathRules::step()).
 */
final class PositionPathCollectEvent extends Event
{
    public const NAME = 'ordo.position_path.collect';

    /** @var array<string, array<string, list<array<string, mixed>>>> positionId => section => Schritte */
    private array $steps = [];

    /**
     * @param list<array<string, mixed>> $positions `{positionId, lineItemId, state, target, supplierId, goodsIn, onHold, openArtworkRequest}`
     * @param \Closure(string): list<array<string, mixed>> $stations Typ => eingerichtete Ordo-Stationen `{id, name, config}`
     */
    public function __construct(
        private readonly string $orderId,
        private readonly array $positions,
        private readonly \Closure $stations,
        private readonly Context $context,
    ) {
    }

    public function getOrderId(): string
    {
        return $this->orderId;
    }

    /** @return list<array<string, mixed>> */
    public function getPositions(): array
    {
        return $this->positions;
    }

    /** @return list<array{id: string, name: string, config: array<string, mixed>}> */
    public function getStations(string $typeKey): array
    {
        return ($this->stations)($typeKey);
    }

    public function getContext(): Context
    {
        return $this->context;
    }

    /** @param list<array<string, mixed>> $steps */
    public function addSteps(string $plugin, string $section, string $positionId, array $steps): void
    {
        $positionId = strtolower($positionId);
        if (!\in_array($section, PathRules::SECTIONS, true) || !$this->knows($positionId)) {
            return;
        }
        foreach ($steps as $step) {
            if (\is_array($step)) {
                $this->steps[$positionId][$section][] = ['plugin' => strtolower(trim($plugin)) ?: 'unknown'] + $step;
            }
        }
    }

    /** @return array<string, array<string, list<array<string, mixed>>>> */
    public function getSteps(): array
    {
        return $this->steps;
    }

    private function knows(string $positionId): bool
    {
        foreach ($this->positions as $position) {
            if ($position['positionId'] === $positionId) {
                return true;
            }
        }

        return false;
    }
}
