<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Insight;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Service\OrderFileService;
use Lohndruckerei\Ordo\Service\PositionNumber;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Kontaktdaten für die Knöpfe „Mail“ (Outlook, `mailto:`) und „Anrufen“ (Starface, `tel:`), Vertrag 1.25, 5.16.3.
 * Shopware verschickt hier nichts; Ordo protokolliert nur, wer wann Kontakt aufgenommen hat.
 */
class ContactService
{
    public function __construct(
        private readonly Connection $connection,
        private readonly OrderFileService $orderFileService,
        private readonly ?PositionNumber $positionNumber = null,
    ) {
    }

    /** @return array<string, mixed> */
    public function forOrder(string $orderId, ?string $lineItemId): array
    {
        $order = $this->order($orderId);
        $lang = ContactRules::lang($order['locale'] !== null ? (string) $order['locale'] : null);
        $index = $lineItemId !== null ? $this->positionIndex($orderId, $lineItemId) : null;
        $orderNumber = (string) $order['orderNumber'];
        $name = ContactRules::name($order['company'], $order['firstName'], $order['lastName']);
        $phone = trim((string) ($order['billingPhone'] ?? '')) !== '' ? (string) $order['billingPhone'] : ($order['shippingPhone'] ?? null);
        $email = filter_var((string) $order['email'], \FILTER_VALIDATE_EMAIL) !== false ? (string) $order['email'] : null;

        return [
            'orderId' => strtolower($orderId),
            'email' => $email,
            'name' => $name,
            'company' => $order['company'] !== null && trim((string) $order['company']) !== '' ? (string) $order['company'] : null,
            'phone' => $phone !== null && trim((string) $phone) !== '' ? trim((string) $phone) : null,
            'phoneDial' => ContactRules::dialNumber($phone !== null ? (string) $phone : null),
            'customerNumber' => $order['customerNumber'] !== null ? (string) $order['customerNumber'] : null,
            'orderNumber' => $orderNumber,
            'positionNumber' => $index !== null ? PositionNumber::format($orderNumber, $index) : null,
            'subject' => ContactRules::subject($orderNumber, $index, $lang),
            'lang' => $lang,
            'templates' => ContactRules::templates($lang, $name, $orderNumber, $index),
            'mailtoMax' => ContactRules::MAILTO_MAX,
        ];
    }

    /** Protokoll `contact_mail` bzw. `contact_call` in der Akte (ohne Akte: nichts). */
    public function log(string $orderId, string $channel, ?string $lineItemId, ?string $template, Context $context): void
    {
        if (!\in_array($channel, ContactRules::CHANNELS, true)) {
            throw new \InvalidArgumentException('Unbekannter Kanal: mail oder call.');
        }
        $contact = $this->forOrder($orderId, $lineItemId);
        $ordoOrderId = $this->connection->fetchOne('SELECT LOWER(HEX(`id`)) FROM `ld_ordo_order` WHERE `order_id` = :id',
            ['id' => Uuid::fromHexToBytes(strtolower($orderId))]);
        if (!\is_string($ordoOrderId) || $ordoOrderId === '') {
            return;
        }
        $positionId = $lineItemId !== null && Uuid::isValid($lineItemId) ? $this->connection->fetchOne(
            'SELECT LOWER(HEX(`id`)) FROM `ld_ordo_position` WHERE `order_line_item_id` = :id',
            ['id' => Uuid::fromHexToBytes(strtolower($lineItemId))]
        ) : null;
        $message = $channel === 'mail'
            ? 'Mail an ' . ($contact['email'] ?? '–') . ' in Outlook geöffnet' . ($template !== null && $template !== '' ? ' (Baustein „' . $this->templateLabel($template, $contact) . '“)' : '')
            : 'Anruf ' . ($contact['phone'] ?? '–') . ' über Starface gestartet';
        $this->orderFileService->log($ordoOrderId, 'contact_' . $channel, $message, [
            'channel' => $channel, 'email' => $channel === 'mail' ? $contact['email'] : null,
            'phone' => $channel === 'call' ? $contact['phoneDial'] : null, 'template' => $template,
        ], $context, \is_string($positionId) && $positionId !== '' ? $positionId : null);
    }

    /** @param array<string, mixed> $contact */
    private function templateLabel(string $key, array $contact): string
    {
        foreach ($contact['templates'] as $template) {
            if ($template['key'] === $key) {
                return $template['label'];
            }
        }

        return $key;
    }

    /** @return array<string, mixed> */
    private function order(string $orderId): array
    {
        if (!Uuid::isValid($orderId)) {
            throw new \OutOfBoundsException('Bestellung nicht gefunden.');
        }
        $row = $this->connection->fetchAssociative(
            'SELECT o.`order_number` AS orderNumber, oc.`email`, oc.`first_name` AS firstName, oc.`last_name` AS lastName, oc.`company`,
                    oc.`customer_number` AS customerNumber, ba.`phone_number` AS billingPhone, loc.`code` AS locale,
                    (SELECT da.`phone_number` FROM `order_delivery` d JOIN `order_address` da ON da.`id` = d.`shipping_order_address_id`
                       AND da.`version_id` = d.`version_id`
                     WHERE d.`order_id` = o.`id` AND d.`version_id` = o.`version_id` AND da.`phone_number` IS NOT NULL AND da.`phone_number` <> \'\'
                     LIMIT 1) AS shippingPhone
             FROM `order` o
             LEFT JOIN `order_customer` oc ON oc.`order_id` = o.`id` AND oc.`order_version_id` = o.`version_id`
             LEFT JOIN `order_address` ba ON ba.`id` = o.`billing_address_id` AND ba.`version_id` = o.`version_id`
             LEFT JOIN `language` l ON l.`id` = o.`language_id`
             LEFT JOIN `locale` loc ON loc.`id` = l.`locale_id`
             WHERE o.`id` = :id AND o.`version_id` = :live',
            ['id' => Uuid::fromHexToBytes(strtolower($orderId)), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)]
        );
        if ($row === false) {
            throw new \OutOfBoundsException('Bestellung nicht gefunden.');
        }

        return $row;
    }

    private function positionIndex(string $orderId, string $lineItemId): ?int
    {
        if (!Uuid::isValid($lineItemId)) {
            return null;
        }
        $positionId = $this->connection->fetchOne(
            'SELECT LOWER(HEX(p.`id`)) FROM `ld_ordo_position` p JOIN `ld_ordo_order` oo ON oo.`id` = p.`ordo_order_id`
             WHERE p.`order_line_item_id` = :line AND oo.`order_id` = :order',
            ['line' => Uuid::fromHexToBytes(strtolower($lineItemId)), 'order' => Uuid::fromHexToBytes(strtolower($orderId))]
        );
        if (\is_string($positionId) && $positionId !== '' && $this->positionNumber !== null) {
            return $this->positionNumber->forPositions([$positionId])[$positionId]['positionIndex'] ?? null;
        }
        $position = $this->connection->fetchOne(
            'SELECT `position` FROM `order_line_item` WHERE `id` = :id AND `version_id` = :live AND `order_id` = :order',
            ['id' => Uuid::fromHexToBytes(strtolower($lineItemId)), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION),
                'order' => Uuid::fromHexToBytes(strtolower($orderId))]
        );

        return PositionNumber::index($position);
    }
}
