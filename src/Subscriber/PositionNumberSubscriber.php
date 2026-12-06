<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Subscriber;

use Lohndruckerei\Ordo\Core\Ordo\Position\OrdoPositionEntity;
use Lohndruckerei\Ordo\Service\PositionNumber;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityLoadedEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Setzt „Best.-Nr. - Pos.“ (`positionNumber`, `positionIndex`) an jeder gelesenen Ordo-Position, auch als Assoziation
 * (F27 a, Vertrag 1.9, 5.6). Eine Abfrage je Ladevorgang; Fehler stören das Lesen nicht.
 */
class PositionNumberSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly PositionNumber $positionNumber,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return ['ld_ordo_position.loaded' => 'onLoaded'];
    }

    public function onLoaded(EntityLoadedEvent $event): void
    {
        $positions = array_filter($event->getEntities(), static fn ($e): bool => $e instanceof OrdoPositionEntity && $e->getPositionNumber() === null);
        if ($positions === []) {
            return;
        }
        try {
            $numbers = $this->positionNumber->forPositions(array_map(static fn (OrdoPositionEntity $p): string => $p->getId(), array_values($positions)));
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Positionsnummern nicht gelesen', ['exception' => $e->getMessage()]);

            return;
        }
        foreach ($positions as $position) {
            $number = $numbers[strtolower($position->getId())] ?? null;
            if ($number !== null) {
                $position->setPositionNumber($number['positionNumber']);
                $position->setPositionIndex($number['positionIndex']);
            }
        }
    }
}
