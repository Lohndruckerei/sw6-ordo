<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Subscriber;

use Lohndruckerei\Ordo\Service\SupplierReplyRules;
use Lohndruckerei\Ordo\Service\SupplierReplyService;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Antworten der Lieferanten aus LieferLotse (ab 0.19.0): hört auf `SupplierMessageReceivedEvent` nur über den
 * Klassennamen als String (keine LieferLotse-Klasse geladen). Ohne LieferLotse wird der Listener nie aufgerufen.
 * Ein Fehler in Ordo bricht den Eingang in LieferLotse nie ab (nur Log).
 */
class SupplierReplySubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly SupplierReplyService $replies,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [SupplierReplyRules::EVENT => 'onReply'];
    }

    public function onReply(object $event): void
    {
        try {
            $reply = SupplierReplyRules::fromEvent($event);
            if ($reply === null) {
                $this->logger->warning('Ordo: Lieferanten-Antwort unvollständig oder unbekannter Typ, nicht übernommen.', [
                    'messageId' => $event->messageId ?? null,
                ]);

                return;
            }
            $this->replies->handle($reply);
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Lieferanten-Antwort nicht übernommen.', ['exception' => $e->getMessage()]);
        }
    }
}
