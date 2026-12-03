<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

use Shopware\Core\Checkout\Order\OrderDefinition;
use Shopware\Core\Content\Flow\Dispatching\Aware\ScalarValuesAware;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Event\EventData\EntityType;
use Shopware\Core\Framework\Event\EventData\EventDataCollection;
use Shopware\Core\Framework\Event\EventData\ObjectType;
use Shopware\Core\Framework\Event\FlowEventAware;
use Shopware\Core\Framework\Event\OrderAware;
use Symfony\Contracts\EventDispatcher\Event;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Gemeinsame Grundlage der Archiv-Ereignisse `ordo.archive.*` (INTEGRATION „Ordo Archiv (Q21)“). Im Flow Builder mit
 * `order` und `archive`; andere Plugins hören lose auf den Namen und lesen `getValues()['archive']`:
 * `{archiveFileId, orderId, lineItemId, kind, version, name, source}` (beim Löschen zusätzlich `rule`).
 */
abstract class ArchiveFileEvent extends Event implements FlowEventAware, OrderAware, ScalarValuesAware
{
    /**
     * @param array{archiveFileId: string, orderId: string, lineItemId: string, kind: string, version: int, name: string, source: string, rule?: string} $archive
     */
    public function __construct(
        private readonly array $archive,
        private readonly Context $context,
    ) {
    }

    /**
     * Unter dem Ereignisnamen (`ordo.archive.*`) senden, nicht nur unter dem Klassennamen: Proba, Opus und der Flow
     * Builder hören auf den Namen (wie `OrderFileService::dispatchTargetChanged`).
     */
    public static function dispatchTo(EventDispatcherInterface $dispatcher, self $event): self
    {
        $dispatcher->dispatch($event, $event->getName());

        return $event;
    }

    public static function getAvailableData(): EventDataCollection
    {
        return (new EventDataCollection())
            ->add('order', new EntityType(OrderDefinition::class))
            ->add('archive', new ObjectType());
    }

    public function getContext(): Context
    {
        return $this->context;
    }

    public function getOrderId(): string
    {
        return $this->archive['orderId'];
    }

    public function getArchiveFileId(): string
    {
        return $this->archive['archiveFileId'];
    }

    public function getLineItemId(): string
    {
        return $this->archive['lineItemId'];
    }

    public function getKind(): string
    {
        return $this->archive['kind'];
    }

    /**
     * @return array<string, mixed>
     */
    public function getArchive(): array
    {
        return $this->archive;
    }

    /**
     * @return array<string, mixed>
     */
    public function getValues(): array
    {
        return ['archive' => $this->archive];
    }
}
