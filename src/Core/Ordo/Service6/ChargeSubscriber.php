<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Service6;

use Lohndruckerei\Ordo\Core\Ordo\Path\PathSubscriber;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Optionaler Auslöser aus der Datenprüfung (Vertrag 1.26, 5.17.4): Proba meldet `proba.artwork.data_service_suggested`,
 * Ordo legt die Aufgabe „Datenservice mit dem Kunden abstimmen“ an. Proba berechnet nichts; nur der Name wird abonniert.
 */
class ChargeSubscriber implements EventSubscriberInterface
{
    public const PROBA_SUGGESTED = 'proba.artwork.data_service_suggested';

    public function __construct(
        private readonly ChargeService $charges,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [self::PROBA_SUGGESTED => ['onSuggested', -100]];
    }

    public function onSuggested(object $event): void
    {
        try {
            $data = PathSubscriber::data($event, 'lineItemId');
            if ($data !== null) {
                $this->charges->suggested($data);
            }
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Vorschlag „Datenservice“ aus der Datenprüfung nicht übernommen.', ['exception' => $e->getMessage()]);
        }
    }
}
