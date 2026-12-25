<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Deviation;

use Lohndruckerei\Ordo\Core\Ordo\Path\PathSubscriber;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Hört auf Opus' `opus.order.deviation_changed` (Vertrag 1.53, admin-api.md 5.35.1; Opus 0.31 §5a) nur über den Namen, ohne Klassen
 * von Opus. Werte wie bei allen `opus.*`-Ereignissen aus `getValues()` (unter `opus` oder direkt). Wirft nie.
 */
class DeviationSubscriber implements EventSubscriberInterface
{
    public const OPUS_DEVIATION_CHANGED = 'opus.order.deviation_changed';

    public function __construct(
        private readonly DeviationService $deviations,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [self::OPUS_DEVIATION_CHANGED => ['onChanged', -100]];
    }

    public function onChanged(object $event): void
    {
        try {
            $data = PathSubscriber::data($event, 'deviation') ?? PathSubscriber::data($event, 'jobId');
            if ($data !== null) {
                $this->deviations->onChanged($data, self::context($event));
            }
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Abweichung aus der Produktion nicht übernommen.', ['exception' => $e->getMessage()]);
        }
    }

    private static function context(object $event): Context
    {
        if (method_exists($event, 'getContext')) {
            try {
                $context = $event->getContext();
                if ($context instanceof Context) {
                    return $context;
                }
            } catch (\Throwable) {
            }
        }

        return Context::createDefaultContext();
    }
}
