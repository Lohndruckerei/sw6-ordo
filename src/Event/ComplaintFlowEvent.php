<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

use Shopware\Core\Checkout\Order\OrderDefinition;
use Shopware\Core\Content\Flow\Dispatching\Aware\ScalarValuesAware;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Event\EventData\EntityType;
use Shopware\Core\Framework\Event\EventData\EventDataCollection;
use Shopware\Core\Framework\Event\EventData\MailRecipientStruct;
use Shopware\Core\Framework\Event\EventData\ObjectType;
use Shopware\Core\Framework\Event\FlowEventAware;
use Shopware\Core\Framework\Event\LanguageAware;
use Shopware\Core\Framework\Event\MailAware;
use Shopware\Core\Framework\Event\OrderAware;
use Shopware\Core\Framework\Event\SalesChannelAware;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Reklamationen (Vertrag admin-api.md 1.10, 5.7.9): Flow-Ereignisse `ordo.complaint.*`. Die Werte stehen unter einem
 * Schlüssel von `getValues()` (`complaint` bzw. `replacement`, VALUE_KEY der Unterklasse) und tragen eine `eventId`.
 * Im Flow Builder mit `order` und diesem Schlüssel; Empfänger „Standard“ = Kunde der Bestellung, bei nicht sichtbaren
 * Reklamationen leer (Shopwares „E-Mail senden“ schickt dann nichts). Der Context ist der der Bestellung
 * (PaymentReminderService::orderContext()): Mail und Daten in der Sprache des Kunden.
 */
abstract class ComplaintFlowEvent extends Event implements FlowEventAware, OrderAware, MailAware, SalesChannelAware, LanguageAware, ScalarValuesAware
{
    public const VALUE_KEY = 'complaint';

    /**
     * @param array<string, mixed> $values
     * @param array<string, string> $recipients E-Mail => Name
     */
    public function __construct(
        private readonly array $values,
        private readonly string $orderId,
        private readonly array $recipients,
        private readonly string $salesChannelId,
        private readonly Context $context,
    ) {
    }

    public static function getAvailableData(): EventDataCollection
    {
        return (new EventDataCollection())
            ->add('order', new EntityType(OrderDefinition::class))
            ->add(static::VALUE_KEY, new ObjectType());
    }

    public function getContext(): Context
    {
        return $this->context;
    }

    public function getOrderId(): string
    {
        return $this->orderId;
    }

    public function getLanguageId(): ?string
    {
        return $this->context->getLanguageId();
    }

    public function getMailStruct(): MailRecipientStruct
    {
        return new MailRecipientStruct($this->recipients);
    }

    public function getSalesChannelId(): string
    {
        return $this->salesChannelId;
    }

    /** @return array<string, mixed> */
    public function getData(): array
    {
        return $this->values;
    }

    /** @return array<string, mixed> */
    public function getValues(): array
    {
        return [static::VALUE_KEY => $this->values];
    }
}
