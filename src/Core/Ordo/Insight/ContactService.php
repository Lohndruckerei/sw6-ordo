<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Insight;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Core\Ordo\Service6\InquiryTopic;
use Lohndruckerei\Ordo\Core\Ordo\Service6\TextTemplateRules;
use Lohndruckerei\Ordo\Core\Ordo\Service6\TextTemplateService;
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
        private readonly ?TextTemplateService $textTemplates = null,
    ) {
    }

    /** @return array<string, mixed> */
    public function forOrder(string $orderId, ?string $lineItemId, ?Context $context = null): array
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
            'templates' => $this->templates($lineItemId !== null ? 'position' : 'order', $lang, [
                'salutation' => TextTemplateRules::salutation($order['salutationKey'] ?? null, $order['lastName'] ?? null, $lang),
                'name' => $name,
                'firstName' => $order['firstName'] ?? null,
                'lastName' => $order['lastName'] ?? null,
                'company' => $order['company'] ?? null,
                'customerNumber' => $order['customerNumber'] ?? null,
                'orderNumber' => $orderNumber,
                'position' => ContactRules::positionSuffix($index, $lang),
                'positionNumber' => $index !== null ? PositionNumber::format($orderNumber, $index) : $orderNumber,
                'positionLabel' => $lineItemId !== null ? $this->lineItemLabel($lineItemId) : null,
            ], $context, fn () => ContactRules::templates($lang, $name, $orderNumber, $index)),
            'mailtoMax' => ContactRules::MAILTO_MAX,
        ];
    }

    /**
     * Kontakt für Angebot, Anfrage, Reklamation oder Retoure (Vertrag 1.26, 5.17.3): gleiche Form wie forOrder().
     *
     * @return array<string, mixed>
     */
    public function forContext(string $kind, string $id, ?Context $context = null): array
    {
        if (!Uuid::isValid($id)) {
            throw new \OutOfBoundsException('Nicht gefunden.');
        }
        $bytes = Uuid::fromHexToBytes(strtolower($id));
        switch ($kind) {
            case 'offer':
                return $this->forOffer($bytes, $context);
            case 'complaint':
                $row = $this->connection->fetchAssociative('SELECT LOWER(HEX(`order_id`)) AS orderId, `number` FROM `ld_ordo_complaint` WHERE `id` = :id', ['id' => $bytes]);
                $extra = $row !== false ? ['subjectOverride' => 'Reklamation ' . $row['number']] : null;
                break;
            case 'return':
                $row = $this->tableRow('SELECT LOWER(HEX(`order_id`)) AS orderId, `number` FROM `ld_ordo_return` WHERE `id` = :id', $bytes);
                $extra = $row !== null ? ['returnNumber' => (string) $row['number']] : null;
                break;
            case 'inquiry':
                $row = $this->tableRow('SELECT LOWER(HEX(`order_id`)) AS orderId, `number`, `topic`, `email`, `name`, `phone`, LOWER(HEX(`line_item_id`)) AS lineItemId FROM `ld_ordo_inquiry` WHERE `id` = :id', $bytes);
                if ($row !== null && ($row['orderId'] ?? null) === null) {
                    return $this->forInquiryWithoutOrder($row, $context, strtolower($id));
                }
                $extra = $row !== null ? ['inquiryTopic' => InquiryTopic::label((string) $row['topic'], 'de')] : null;
                break;
            default:
                throw new \OutOfBoundsException('Unbekannter Bezug.');
        }
        if (!\is_array($row ?? null) || $extra === null || !\is_string($row['orderId'] ?? null)) {
            throw new \OutOfBoundsException('Nicht gefunden.');
        }
        $contact = $this->forOrder($row['orderId'], null, $context);
        $order = $this->order($row['orderId']);
        $lang = (string) $contact['lang'];
        if (isset($extra['inquiryTopic'])) {
            $extra['inquiryTopic'] = InquiryTopic::label((string) $row['topic'], $lang);
        }
        $subject = $extra['subjectOverride'] ?? null;
        unset($extra['subjectOverride']);
        if ($kind === 'return') {
            $subject = ($lang === 'en' ? 'Return ' : 'Rücksendung ') . $extra['returnNumber'] . ' – ' . $contact['subject'];
        }
        if ($kind === 'inquiry') {
            $subject = ($lang === 'en' ? 'Your inquiry ' : 'Ihre Anfrage ') . $row['number'] . ' – ' . $contact['subject'];
        }
        $contact['subject'] = $subject ?? $contact['subject'];
        $contact['templates'] = $this->templates($kind, $lang, [
            'salutation' => TextTemplateRules::salutation($order['salutationKey'] ?? null, $order['lastName'] ?? null, $lang),
            'name' => $contact['name'],
            'firstName' => $order['firstName'] ?? null,
            'lastName' => $order['lastName'] ?? null,
            'company' => $contact['company'],
            'customerNumber' => $contact['customerNumber'],
            'orderNumber' => $contact['orderNumber'],
            'positionNumber' => $contact['orderNumber'],
        ] + $extra, $context, static fn () => []);
        $contact[$kind . 'Id'] = strtolower($id);

        return $contact;
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private function forInquiryWithoutOrder(array $row, ?Context $context, string $id): array
    {
        $lang = 'de';
        $phone = $row['phone'] !== null && trim((string) $row['phone']) !== '' ? trim((string) $row['phone']) : null;
        $email = filter_var((string) $row['email'], \FILTER_VALIDATE_EMAIL) !== false ? (string) $row['email'] : null;

        return [
            'inquiryId' => $id,
            'email' => $email,
            'name' => (string) $row['name'],
            'company' => null,
            'phone' => $phone,
            'phoneDial' => ContactRules::dialNumber($phone),
            'customerNumber' => null,
            'orderNumber' => null,
            'positionNumber' => null,
            'subject' => 'Ihre Anfrage ' . $row['number'],
            'lang' => $lang,
            'templates' => $this->templates('inquiry', $lang, [
                'salutation' => TextTemplateRules::salutation(null, null, $lang),
                'name' => (string) $row['name'],
                'inquiryTopic' => InquiryTopic::label((string) $row['topic'], $lang),
            ], $context, static fn () => []),
            'mailtoMax' => ContactRules::MAILTO_MAX,
        ];
    }

    /** @return array<string, mixed> */
    private function forOffer(string $bytes, ?Context $context): array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT o.`number`, o.`email`, o.`valid_until` AS validUntil, o.`customer_name` AS customerName, loc.`code` AS locale,
                    c.`first_name` AS firstName, c.`last_name` AS lastName, c.`company`, c.`customer_number` AS customerNumber,
                    s.`salutation_key` AS salutationKey, a.`phone_number` AS phone
             FROM `ld_ordo_offer` o
             LEFT JOIN `customer` c ON c.`id` = o.`customer_id`
             LEFT JOIN `salutation` s ON s.`id` = c.`salutation_id`
             LEFT JOIN `customer_address` a ON a.`id` = c.`default_billing_address_id`
             LEFT JOIN `language` l ON l.`id` = o.`language_id`
             LEFT JOIN `locale` loc ON loc.`id` = l.`locale_id`
             WHERE o.`id` = :id',
            ['id' => $bytes]
        );
        if ($row === false) {
            throw new \OutOfBoundsException('Angebot nicht gefunden.');
        }
        $lang = ContactRules::lang($row['locale'] !== null ? (string) $row['locale'] : null);
        $name = $row['customerName'] !== null && trim((string) $row['customerName']) !== ''
            ? (string) $row['customerName'] : ContactRules::name($row['company'], $row['firstName'], $row['lastName']);
        $phone = $row['phone'] !== null && trim((string) $row['phone']) !== '' ? trim((string) $row['phone']) : null;
        $email = filter_var((string) $row['email'], \FILTER_VALIDATE_EMAIL) !== false ? (string) $row['email'] : null;
        $validUntil = $row['validUntil'] !== null ? (new \DateTimeImmutable((string) $row['validUntil']))->format($lang === 'en' ? 'd/m/Y' : 'd.m.Y') : null;

        return [
            'offerId' => Uuid::fromBytesToHex($bytes),
            'email' => $email,
            'name' => $name,
            'company' => $row['company'] !== null && trim((string) $row['company']) !== '' ? (string) $row['company'] : null,
            'phone' => $phone,
            'phoneDial' => ContactRules::dialNumber($phone),
            'customerNumber' => $row['customerNumber'] !== null ? (string) $row['customerNumber'] : null,
            'orderNumber' => null,
            'positionNumber' => null,
            'offerNumber' => (string) $row['number'],
            'subject' => ($lang === 'en' ? 'Your quotation ' : 'Ihr Angebot ') . $row['number'],
            'lang' => $lang,
            'templates' => $this->templates('offer', $lang, [
                'salutation' => TextTemplateRules::salutation($row['salutationKey'] ?? null, $row['lastName'] ?? null, $lang),
                'name' => $name,
                'firstName' => $row['firstName'] ?? null,
                'lastName' => $row['lastName'] ?? null,
                'company' => $row['company'] ?? null,
                'customerNumber' => $row['customerNumber'] ?? null,
                'offerNumber' => (string) $row['number'],
                'offerValidUntil' => $validUntil,
            ], $context, static fn () => []),
            'mailtoMax' => ContactRules::MAILTO_MAX,
        ];
    }

    /**
     * @param array<string, string|null> $values
     * @param callable(): list<array<string, mixed>> $fallback
     *
     * @return list<array<string, mixed>>
     */
    private function templates(string $kind, string $lang, array $values, ?Context $context, callable $fallback): array
    {
        if ($this->textTemplates === null) {
            return $fallback();
        }
        $values += [
            'userName' => $context !== null ? $this->orderFileService->userName($context) : null,
            'shopName' => $this->shopName(),
        ];

        return $this->textTemplates->render($kind, $lang, $values);
    }

    private function shopName(): ?string
    {
        try {
            $name = $this->connection->fetchOne(
                'SELECT JSON_UNQUOTE(JSON_EXTRACT(`configuration_value`, \'$._value\')) FROM `system_config`
                 WHERE `configuration_key` = \'core.basicInformation.shopName\' AND `sales_channel_id` IS NULL'
            );
        } catch (\Throwable) {
            return null;
        }

        return \is_string($name) && $name !== '' ? $name : null;
    }

    private function lineItemLabel(string $lineItemId): ?string
    {
        if (!Uuid::isValid($lineItemId)) {
            return null;
        }
        $label = $this->connection->fetchOne(
            'SELECT `label` FROM `order_line_item` WHERE `id` = :id AND `version_id` = :live',
            ['id' => Uuid::fromHexToBytes(strtolower($lineItemId)), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)]
        );

        return \is_string($label) ? $label : null;
    }

    /** Zeile aus einer Tabelle, die es erst ab einer späteren Migration gibt. @return array<string, mixed>|null */
    private function tableRow(string $sql, string $bytes): ?array
    {
        try {
            $row = $this->connection->fetchAssociative($sql, ['id' => $bytes]);
        } catch (\Throwable) {
            return null;
        }

        return $row === false ? null : $row;
    }

    /**
     * Vorschau eines Bausteins (5.17.3) mit den Daten eines echten Bezugs; ohne Bezug mit Beispieldaten.
     *
     * @param array<string, mixed>|null $texts
     *
     * @return array{subject: string|null, body: string, mailtoLength: int}
     */
    public function preview(?array $texts, ?string $templateId, string $kind, ?string $id, ?string $lineItemId, Context $context): array
    {
        if ($this->textTemplates === null) {
            throw new \OutOfBoundsException('Bausteine nicht verfügbar.');
        }
        if ($texts === null) {
            foreach ($this->textTemplates->list() as $template) {
                if ($templateId !== null && $template['id'] === strtolower($templateId)) {
                    $texts = $template['texts'];
                }
            }
        }
        if (!\is_array($texts)) {
            throw new \OutOfBoundsException('Baustein nicht gefunden.');
        }
        $contact = $this->textTemplates->withOverride($texts, function () use ($kind, $id, $lineItemId, $context): array {
            if ($id === null || $id === '') {
                return ['email' => 'kunde@example.de', 'subject' => 'Bestellung 10023 – Pos. 2', 'templates' => $this->textTemplates?->render($kind, 'de', [
                    'salutation' => 'Sehr geehrte Frau Muster', 'name' => 'Muster GmbH', 'firstName' => 'Erika', 'lastName' => 'Muster',
                    'company' => 'Muster GmbH', 'customerNumber' => '10001', 'orderNumber' => '10023', 'position' => ' – Pos. 2',
                    'positionNumber' => '10023 - 2', 'positionLabel' => 'Aufkleber rund 80 mm', 'offerNumber' => 'AN-10012',
                    'offerValidUntil' => '31.12.2026', 'inquiryTopic' => 'Sendung', 'returnNumber' => 'RT-10001',
                    'userName' => $this->orderFileService->userName($context), 'shopName' => $this->shopName(),
                ]) ?? []];
            }

            return \in_array($kind, ['order', 'position'], true) ? $this->forOrder($id, $lineItemId, $context) : $this->forContext($kind, $id, $context);
        });
        $template = $contact['templates'][0] ?? null;
        if (!\is_array($template)) {
            throw new \DomainException('Der Baustein passt nicht zu diesem Bezug oder ist leer.');
        }
        $subject = $template['subject'] ?? null;

        return [
            'subject' => $subject,
            'body' => (string) $template['body'],
            'mailtoLength' => \strlen(ContactRules::mailto((string) ($contact['email'] ?? 'a@b.de'), (string) ($subject ?? $contact['subject'] ?? ''), null))
                + \strlen('&body=' . rawurlencode(str_replace("\n", "\r\n", (string) $template['body']))),
        ];
    }

    /**
     * Protokoll für Angebot, Anfrage, Reklamation, Retoure (5.17.3): mit Bestellung in der Akte, Angebote im Verlauf des Angebots.
     */
    public function logContext(string $kind, string $id, string $channel, ?string $template, Context $context): void
    {
        if (!\in_array($channel, ContactRules::CHANNELS, true)) {
            throw new \InvalidArgumentException('Unbekannter Kanal: mail oder call.');
        }
        if (\in_array($kind, ['order', 'position'], true)) {
            $this->log($id, $channel, null, $template, $context);

            return;
        }
        $contact = $this->forContext($kind, $id, $context);
        $message = $channel === 'mail'
            ? 'Mail an ' . ($contact['email'] ?? '–') . ' in Outlook geöffnet' . ($template !== null && $template !== '' ? ' (Baustein „' . $this->templateLabel($template, $contact) . '“)' : '')
            : 'Anruf ' . ($contact['phone'] ?? '–') . ' über Starface gestartet';
        $entry = ['type' => 'contact_' . $channel, 'at' => (new \DateTimeImmutable())->format(\DATE_ATOM), 'by' => $this->orderFileService->userName($context),
            'message' => $message, 'template' => $template];
        if ($kind === 'offer') {
            $this->connection->executeStatement(
                "UPDATE ld_ordo_offer SET history = JSON_ARRAY_APPEND(COALESCE(history, JSON_ARRAY()), '$', CAST(:entry AS JSON)) WHERE id = :id",
                ['id' => Uuid::fromHexToBytes(strtolower($id)), 'entry' => json_encode($entry, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE)]
            );

            return;
        }
        $table = ['complaint' => 'ld_ordo_complaint', 'return' => 'ld_ordo_return', 'inquiry' => 'ld_ordo_inquiry'][$kind] ?? null;
        if ($table === null) {
            return;
        }
        if ($kind !== 'complaint') {
            $this->connection->executeStatement(
                'UPDATE `' . $table . "` SET history = JSON_ARRAY_APPEND(COALESCE(history, JSON_ARRAY()), '$', CAST(:entry AS JSON)) WHERE id = :id",
                ['id' => Uuid::fromHexToBytes(strtolower($id)), 'entry' => json_encode($entry, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE)]
            );
        }
        $ordoOrderId = $this->connection->fetchOne('SELECT LOWER(HEX(`ordo_order_id`)) FROM `' . $table . '` WHERE `id` = :id', ['id' => Uuid::fromHexToBytes(strtolower($id))]);
        if (\is_string($ordoOrderId) && $ordoOrderId !== '') {
            $this->orderFileService->log($ordoOrderId, 'contact_' . $channel, $message, ['channel' => $channel, $kind . 'Id' => strtolower($id), 'template' => $template], $context);
        }
    }

    /** Protokoll `contact_mail` bzw. `contact_call` in der Akte (ohne Akte: nichts). */
    public function log(string $orderId, string $channel, ?string $lineItemId, ?string $template, Context $context): void
    {
        if (!\in_array($channel, ContactRules::CHANNELS, true)) {
            throw new \InvalidArgumentException('Unbekannter Kanal: mail oder call.');
        }
        $contact = $this->forOrder($orderId, $lineItemId, $context);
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
                    oc.`customer_number` AS customerNumber, sal.`salutation_key` AS salutationKey, ba.`phone_number` AS billingPhone, loc.`code` AS locale,
                    (SELECT da.`phone_number` FROM `order_delivery` d JOIN `order_address` da ON da.`id` = d.`shipping_order_address_id`
                       AND da.`version_id` = d.`version_id`
                     WHERE d.`order_id` = o.`id` AND d.`version_id` = o.`version_id` AND da.`phone_number` IS NOT NULL AND da.`phone_number` <> \'\'
                     LIMIT 1) AS shippingPhone
             FROM `order` o
             LEFT JOIN `order_customer` oc ON oc.`order_id` = o.`id` AND oc.`order_version_id` = o.`version_id`
             LEFT JOIN `salutation` sal ON sal.`id` = oc.`salutation_id`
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
