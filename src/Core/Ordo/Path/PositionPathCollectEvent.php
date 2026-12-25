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
 *
 * Ab 1.52 („Verschieben“, 5.34.10), nur ergänzt:
 * - Schritt-Feld `alternatives`: Ordo-Stations-IDs, die dieselbe Arbeit machen (Gruppe „Gleiche Arbeit, andere Maschine“, nie gesperrt).
 * - `blockTarget()` / `warnTarget()`: Sperre bzw. Warnung aus Fachsicht für ein Ziel (jedes Plugin für Stationen seiner eigenen Typen).
 * - `setStationSection()`: Abschnitt je Station (z. B. Opus meldet seine Verpackungs-Station als `shipping`).
 *
 *     $event->addSteps('opus', 'production', $id, [['key' => 'opus:step:4711', 'label' => 'Drucken', 'state' => 'current',
 *         'alternatives' => [$ordoStationMimakiB, $ordoStationRoland]]]);
 *     $event->warnTarget($id, $ordoStationRoland, 'capability', 'Kann kein Weiß.');
 *     $event->blockTarget($id, $ordoStationLaminator, 'material', 'Material passt nicht.');
 *     $event->setStationSection($ordoStationVerpackung, 'shipping');
 */
final class PositionPathCollectEvent extends Event
{
    public const NAME = 'ordo.position_path.collect';

    /** @var array<string, array<string, list<array<string, mixed>>>> positionId => section => Schritte */
    private array $steps = [];

    /** @var array<string, array<string, array{code: string, text: string}>> positionId => stationId => Sperre (ab 1.52) */
    private array $blocks = [];

    /** @var array<string, array<string, array{code: string, text: string}>> positionId => stationId => Warnung (ab 1.52) */
    private array $warnings = [];

    /** @var array<string, string> stationId => Abschnitt (ab 1.52) */
    private array $stationSections = [];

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

    /**
     * Eingerichtete Ordo-Stationen eines Typs; ab 1.52 mit `section` (Stand nach den bisherigen Meldungen von `setStationSection`,
     * sonst Abschnitt des Typs oder null).
     *
     * @return list<array{id: string, name: string, config: array<string, mixed>, section: ?string}>
     */
    public function getStations(string $typeKey): array
    {
        return array_map(fn (array $station): array => ['section' => $this->stationSections[$station['id']] ?? $station['section'] ?? null] + $station,
            ($this->stations)($typeKey));
    }

    /** Ab 1.52 (5.34.10): Ziel aus Fachsicht sperren (`owner:<code>`); nie für Stationen derselben Arbeit (Ordo sperrt `alternatives` nie). */
    public function blockTarget(string $positionId, string $stationId, string $code, string $text): void
    {
        $this->mark($this->blocks, $positionId, $stationId, $code, $text);
    }

    /** Ab 1.52 (5.34.10): Warnung zu einem Ziel, wählbar nach Bestätigung (`confirmWarnings`). */
    public function warnTarget(string $positionId, string $stationId, string $code, string $text): void
    {
        $this->mark($this->warnings, $positionId, $stationId, $code, $text);
    }

    /** Ab 1.52 (5.34.10): Abschnitt einer einzelnen Station (überschreibt `section` des Typs). */
    public function setStationSection(string $stationId, string $section): void
    {
        $stationId = strtolower(trim($stationId));
        if ($stationId !== '' && \in_array($section, PathRules::SECTIONS, true)) {
            $this->stationSections[$stationId] = $section;
        }
    }

    /** @return array<string, array<string, array{code: string, text: string}>> */
    public function getBlocks(): array
    {
        return $this->blocks;
    }

    /** @return array<string, array<string, array{code: string, text: string}>> */
    public function getWarnings(): array
    {
        return $this->warnings;
    }

    /** @return array<string, string> */
    public function getStationSections(): array
    {
        return $this->stationSections;
    }

    /** @param array<string, array<string, array{code: string, text: string}>> $list */
    private function mark(array &$list, string $positionId, string $stationId, string $code, string $text): void
    {
        $positionId = strtolower(trim($positionId));
        $stationId = strtolower(trim($stationId));
        $code = strtolower((string) preg_replace('/[^a-z0-9_]/i', '', $code));
        $text = mb_substr(trim($text), 0, 200);
        if ($stationId === '' || $code === '' || $text === '' || !$this->knows($positionId) || isset($list[$positionId][$stationId])) {
            return;
        }
        $list[$positionId][$stationId] = ['code' => 'owner:' . $code, 'text' => $text];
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
