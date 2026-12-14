<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Service6;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Kundendienst `ordo.inquiry_customer` (E21, Vertrag 1.26, 5.17.6) für Partnerportal und Storefront. Zugehörigkeit wie
 * 5.7.13: eine Bestellung gehört dem Aufrufer, wenn `orderCustomer.customerId` in `$customerIds` liegt; fremde oder
 * unbekannte Bestellungen verhalten sich wie nicht vorhanden (\OutOfBoundsException). Kunden sehen den Status nur als
 * `open`/`answered`/`closed`, nie interne Notizen oder Mitarbeiternamen.
 */
class InquiryCustomerService
{
    public function __construct(
        private readonly Connection $connection,
        private readonly InquiryService $inquiries,
    ) {
    }

    /**
     * @param list<string> $customerIds
     *
     * @return array<string, mixed>
     */
    public function options(?string $orderId, array $customerIds, Context $context, ?string $salesChannelId = null): array
    {
        $orderId = $orderId !== null && $orderId !== '' ? $this->ownOrder($orderId, $customerIds) : null;
        $lang = $this->lang($context);

        return [
            'active' => $this->inquiries->active($salesChannelId),
            'topics' => $this->inquiries->topics($orderId, $lang, $context->getLanguageId(), $salesChannelId),
            'positions' => $orderId !== null ? $this->inquiries->positions($orderId) : [],
            'contact' => $this->inquiries->contact($salesChannelId),
            'limits' => ['messageMin' => InquiryRules::MIN_MESSAGE, 'messageMax' => InquiryRules::MAX_MESSAGE],
        ];
    }

    /**
     * @param list<string>         $customerIds
     * @param array<string, mixed> $input {orderId?, lineItemId?, topic, message, callbackRequested?, phone?, callbackTime?, selfServiceShown?, origin, actor{customerId, name}, email?, salesChannelId?}
     *
     * @return array<string, mixed> Kundenansicht
     */
    public function create(array $customerIds, array $input, Context $context): array
    {
        $lang = $this->lang($context);
        $salesChannelId = \is_string($input['salesChannelId'] ?? null) ? $input['salesChannelId'] : null;
        if (!$this->inquiries->active($salesChannelId)) {
            throw new InquiryInputException($lang === 'en' ? 'Inquiries are currently not possible online. Please call us.' : 'Anfragen sind gerade nicht online möglich. Bitte rufen Sie uns an.', InquiryInputException::INACTIVE);
        }
        $origin = \is_string($input['origin'] ?? null) && \in_array($input['origin'], InquiryRules::ORIGINS, true) ? $input['origin'] : 'storefront';
        $clean = InquiryRules::validate($input, $lang);
        $orderId = \is_string($input['orderId'] ?? null) && $input['orderId'] !== '' ? $this->ownOrder($input['orderId'], $customerIds) : null;
        $actor = \is_array($input['actor'] ?? null) ? $input['actor'] : [];
        $customerId = \is_string($actor['customerId'] ?? null) && \in_array(strtolower($actor['customerId']), $this->ids($customerIds), true) ? strtolower($actor['customerId']) : ($this->ids($customerIds)[0] ?? null);
        $email = \is_string($input['email'] ?? null) ? $input['email'] : $this->customerEmail($customerId);
        if ($this->inquiries->rateLimited($customerId, $email)) {
            throw new InquiryInputException($lang === 'en' ? 'Too many inquiries in a short time. Please call us.' : 'Zu viele Anfragen in kurzer Zeit. Bitte rufen Sie uns an.', InquiryInputException::TOO_MANY);
        }
        $id = $this->inquiries->create($clean, [
            'channel' => $origin, 'orderId' => $orderId, 'customerId' => $customerId, 'email' => $email,
            'name' => \is_string($actor['name'] ?? null) ? $actor['name'] : null, 'salesChannelId' => $salesChannelId,
            'languageId' => $context->getLanguageId(), 'createdBy' => \is_string($actor['name'] ?? null) ? $actor['name'] : null,
        ], $context);

        return $this->view($this->inquiries->row($id), $lang);
    }

    /**
     * Gast-Anfrage (Store-API `POST /store-api/ld-ordo/inquiry`): `email` und `name` Pflicht; die Bestellung wird nur
     * verknüpft, wenn `orderNumber` und `orderEmail` zusammenpassen.
     *
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed>
     */
    public function createGuest(array $input, Context $context, ?string $salesChannelId): array
    {
        $lang = $this->lang($context);
        if (!$this->inquiries->active($salesChannelId)) {
            throw new InquiryInputException($lang === 'en' ? 'Inquiries are currently not possible online. Please call us.' : 'Anfragen sind gerade nicht online möglich. Bitte rufen Sie uns an.', InquiryInputException::INACTIVE);
        }
        $email = \is_string($input['email'] ?? null) ? trim($input['email']) : '';
        if ($email === '' || filter_var($email, \FILTER_VALIDATE_EMAIL) === false) {
            throw new InquiryInputException($lang === 'en' ? 'Please enter a valid e-mail address.' : 'Bitte geben Sie eine gültige E-Mail-Adresse an.', $email === '' ? InquiryInputException::REQUIRED : InquiryInputException::INVALID_VALUE, 'email');
        }
        $name = \is_string($input['name'] ?? null) ? trim($input['name']) : '';
        if ($name === '') {
            throw new InquiryInputException($lang === 'en' ? 'Please enter your name.' : 'Bitte geben Sie Ihren Namen an.', InquiryInputException::REQUIRED, 'name');
        }
        $clean = InquiryRules::validate($input, $lang);
        $clean['lineItemId'] = null;
        if ($this->inquiries->rateLimited(null, $email)) {
            throw new InquiryInputException($lang === 'en' ? 'Too many inquiries in a short time. Please call us.' : 'Zu viele Anfragen in kurzer Zeit. Bitte rufen Sie uns an.', InquiryInputException::TOO_MANY);
        }
        $orderId = $this->inquiries->guestOrder(
            \is_string($input['orderNumber'] ?? null) ? $input['orderNumber'] : null,
            \is_string($input['orderEmail'] ?? null) ? $input['orderEmail'] : null,
        );
        $id = $this->inquiries->create($clean, [
            'channel' => 'storefront', 'orderId' => $orderId, 'customerId' => null, 'email' => $email, 'name' => $name,
            'salesChannelId' => $salesChannelId, 'languageId' => $context->getLanguageId(), 'createdBy' => $name,
        ], $context);
        $view = $this->view($this->inquiries->row($id), $lang);
        unset($view['orderNumber']); // keine Auskunft, ob eine Bestellung erkannt wurde

        return $view;
    }

    /**
     * @param list<string>         $customerIds
     * @param array<string, mixed> $filter status?, page, limit
     *
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function list(array $customerIds, array $filter, Context $context): array
    {
        $ids = $this->ids($customerIds);
        if ($ids === []) {
            return ['items' => [], 'total' => 0];
        }
        $status = \is_string($filter['status'] ?? null) && \in_array($filter['status'], InquiryRules::CUSTOMER_STATUSES, true) ? $filter['status'] : null;
        $result = $this->inquiries->list([
            'customerIds' => $ids,
            'status' => $status,
            'page' => $filter['page'] ?? 1,
            'limit' => min(100, max(1, (int) ($filter['limit'] ?? 25))),
        ]);
        $lang = $this->lang($context);

        return [
            'items' => array_map(fn (array $i): array => $this->view($i, $lang), $result['items']),
            'total' => $result['total'],
        ];
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private function view(array $row, string $lang): array
    {
        return [
            'id' => $row['id'],
            'number' => $row['number'],
            'orderNumber' => $row['orderNumber'] ?? null,
            'topic' => $row['topic'],
            'topicLabel' => InquiryTopic::label((string) $row['topic'], $lang),
            'status' => InquiryRules::customerStatus((string) $row['status']),
            'callbackRequested' => (bool) $row['callbackRequested'],
            'createdAt' => self::iso($row['createdAt'] ?? null),
        ];
    }

    /** @param list<string> $customerIds */
    private function ownOrder(string $orderId, array $customerIds): string
    {
        $ids = $this->ids($customerIds);
        $orderId = strtolower($orderId);
        if (!Uuid::isValid($orderId) || $ids === []) {
            throw new \OutOfBoundsException('Bestellung nicht gefunden');
        }
        $found = $this->connection->fetchOne(
            'SELECT 1 FROM `order_customer` oc WHERE oc.`order_id` = :order AND oc.`order_version_id` = :live AND oc.`customer_id` IN (:customers) LIMIT 1',
            ['order' => Uuid::fromHexToBytes($orderId), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION), 'customers' => Uuid::fromHexToBytesList($ids)],
            ['customers' => ArrayParameterType::BINARY]
        );
        if ($found === false) {
            throw new \OutOfBoundsException('Bestellung nicht gefunden');
        }

        return $orderId;
    }

    private function customerEmail(?string $customerId): ?string
    {
        if ($customerId === null) {
            return null;
        }
        $email = $this->connection->fetchOne('SELECT `email` FROM `customer` WHERE `id` = :id', ['id' => Uuid::fromHexToBytes($customerId)]);

        return \is_string($email) ? $email : null;
    }

    private function lang(Context $context): string
    {
        $code = $this->connection->fetchOne(
            'SELECT l.`code` FROM `language` g JOIN `locale` l ON l.`id` = g.`locale_id` WHERE g.`id` = :id',
            ['id' => Uuid::fromHexToBytes($context->getLanguageId())]
        );

        return \is_string($code) && str_starts_with(strtolower($code), 'en') ? 'en' : 'de';
    }

    /**
     * @param list<mixed> $customerIds
     *
     * @return list<string>
     */
    private function ids(array $customerIds): array
    {
        return array_values(array_unique(array_filter(array_map(static fn ($id) => \is_string($id) ? strtolower($id) : '', $customerIds), [Uuid::class, 'isValid'])));
    }

    private static function iso(mixed $value): ?string
    {
        if (!\is_string($value) || trim($value) === '') {
            return null;
        }
        try {
            return (new \DateTimeImmutable($value, new \DateTimeZone('UTC')))->format(\DATE_ATOM);
        } catch (\Exception) {
            return $value;
        }
    }
}
