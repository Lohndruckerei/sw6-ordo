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
 * Zahlungserinnerungen (KONZEPT E32, Vertrag admin-api.md 1.2, 5.4): Mitteilung an den Kunden einer Bestellung. Im Flow
 * Builder mit `order` und `reminder` (`{orderId, ordoOrderId, eventId, occurredAt, level, final, manual, daysSinceOrder,
 * actor}`); Empfänger „Standard“ = Kunde der Bestellung. Den Text liefern die Shopware-Mail-Vorlagen der mitgelieferten Flows.
 * Der Kontext ist der der Bestellung (PaymentReminderService::orderContext()): Mail und Daten in der Sprache des Kunden.
 */
abstract class PaymentNoticeEvent extends Event implements FlowEventAware, OrderAware, MailAware, SalesChannelAware, LanguageAware, ScalarValuesAware
{
    /**
     * @param array<string, mixed> $reminder
     * @param array<string, string> $recipients E-Mail => Name
     */
    public function __construct(
        private readonly array $reminder,
        private readonly array $recipients,
        private readonly string $salesChannelId,
        private readonly Context $context,
    ) {
    }

    public static function getAvailableData(): EventDataCollection
    {
        return (new EventDataCollection())
            ->add('order', new EntityType(OrderDefinition::class))
            ->add('reminder', new ObjectType());
    }

    public function getContext(): Context
    {
        return $this->context;
    }

    public function getOrderId(): string
    {
        return (string) $this->reminder['orderId'];
    }

    /** Sprache der Bestellung (erste der languageIdChain), für Mail-Vorlage und Daten im Flow. */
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

    /**
     * @return array<string, mixed>
     */
    public function getReminder(): array
    {
        return $this->reminder;
    }

    /**
     * @return array<string, mixed>
     */
    public function getValues(): array
    {
        return ['reminder' => $this->reminder];
    }
}
