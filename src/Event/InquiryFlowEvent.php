<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Event;

use Shopware\Core\Content\Flow\Dispatching\Aware\ScalarValuesAware;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Event\EventData\EventDataCollection;
use Shopware\Core\Framework\Event\EventData\MailRecipientStruct;
use Shopware\Core\Framework\Event\EventData\ObjectType;
use Shopware\Core\Framework\Event\FlowEventAware;
use Shopware\Core\Framework\Event\LanguageAware;
use Shopware\Core\Framework\Event\MailAware;
use Shopware\Core\Framework\Event\SalesChannelAware;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Kundenanfragen (E21, Vertrag admin-api.md 1.26, 5.17.6): Flow-Ereignisse `ordo.inquiry.*`. Bewusst **ohne** OrderAware,
 * weil Anfragen auch ohne Bestellung entstehen (Gäste, allgemeine Fragen); die Bestellung steht als `orderId` und
 * `orderNumber` in den Werten unter `inquiry`. Empfänger „Standard“ = Absender der Anfrage.
 */
abstract class InquiryFlowEvent extends Event implements FlowEventAware, MailAware, SalesChannelAware, LanguageAware, ScalarValuesAware
{
    public const VALUE_KEY = 'inquiry';

    /**
     * @param array<string, mixed>  $values
     * @param array<string, string> $recipients E-Mail => Name
     */
    public function __construct(
        private readonly array $values,
        private readonly array $recipients,
        private readonly string $salesChannelId,
        private readonly Context $context,
    ) {
    }

    public static function getAvailableData(): EventDataCollection
    {
        return (new EventDataCollection())->add(self::VALUE_KEY, new ObjectType());
    }

    public function getContext(): Context
    {
        return $this->context;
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
        return [self::VALUE_KEY => $this->values];
    }
}
