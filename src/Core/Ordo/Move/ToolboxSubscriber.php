<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Move;

use Lohndruckerei\Ordo\Core\Ordo\Position\OrdoPositionEntity;
use Lohndruckerei\Ordo\Core\Ordo\Task\OrdoTaskEntity;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityLoadedEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Werkzeugkasten in Ordos Listen (Vertrag 1.53.7, admin-api.md 5.34.15): setzt `moveButton` und `returnButton` an Positionen
 * (Arbeitsplatz-Karten, `lo-workspace`) und an Aufgaben mit Position (`lo-task-list`), wenn die Admin-Oberfläche sie über die DAL-Suche
 * liest. Nur für Admin-Benutzer und nur bei den DAL-Routen dieser Entities (interne Ladevorgänge rechnen nichts). Eine Berechnung je
 * Ladevorgang für alle Zeilen (MoveService::toolboxFor()); Fehler stören das Lesen nicht.
 */
class ToolboxSubscriber implements EventSubscriberInterface
{
    /** Routen der DAL-API, bei denen gerechnet wird */
    public const ROUTES = [
        'api.ld_ordo_position.search', 'api.ld_ordo_position.list', 'api.ld_ordo_position.detail',
        'api.ld_ordo_task.search', 'api.ld_ordo_task.list', 'api.ld_ordo_task.detail',
    ];

    private bool $running = false;

    public function __construct(
        private readonly \Closure $moves,
        private readonly RequestStack $requests,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return ['ld_ordo_position.loaded' => 'onLoaded', 'ld_ordo_task.loaded' => 'onLoaded'];
    }

    public function onLoaded(EntityLoadedEvent $event): void
    {
        if ($this->running || !$event->getContext()->getSource() instanceof AdminApiSource || !self::applies($this->requests->getMainRequest()?->attributes->get('_route'))) {
            return;
        }
        $rows = [];
        foreach ($event->getEntities() as $entity) {
            $positionId = match (true) {
                $entity instanceof OrdoPositionEntity => $entity->getId(),
                $entity instanceof OrdoTaskEntity => $entity->getPositionId(),
                default => null,
            };
            if (\is_string($positionId) && $positionId !== '') {
                $rows[] = [$entity, strtolower($positionId)];
            }
        }
        if ($rows === []) {
            return;
        }
        // MoveService lädt selbst Positionen (Weg, Akte): nicht erneut rechnen
        $this->running = true;
        try {
            $moves = ($this->moves)();
            $boxes = $moves instanceof MoveService ? $moves->toolboxFor(array_values(array_unique(array_column($rows, 1))), $event->getContext()) : [];
            foreach ($rows as [$entity, $positionId]) {
                $box = $boxes[$positionId] ?? MoveInfoService::noToolbox();
                $entity->setMoveButton($box['moveButton']);
                $entity->setReturnButton($box['returnButton']);
            }
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Werkzeugkasten in der Liste nicht gesetzt', ['exception' => $e->getMessage()]);
        } finally {
            $this->running = false;
        }
    }

    /** Nur die DAL-Routen der Position bzw. Aufgabe (rein, getestet). */
    public static function applies(mixed $route): bool
    {
        return \is_string($route) && \in_array($route, self::ROUTES, true);
    }
}
