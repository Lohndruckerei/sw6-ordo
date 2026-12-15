<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Service6;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Core\Ordo\Calendar\WorkCalendar;
use Lohndruckerei\Ordo\Event\InquiryAnsweredEvent;
use Lohndruckerei\Ordo\Event\InquiryClosedEvent;
use Lohndruckerei\Ordo\Event\InquiryCreatedEvent;
use Lohndruckerei\Ordo\Event\InquiryFlowEvent;
use Lohndruckerei\Ordo\Migration\Migration1795003300Inquiry;
use Lohndruckerei\Ordo\Service\CustomerProgressLoader;
use Lohndruckerei\Ordo\Service\OrderFileService;
use Lohndruckerei\Ordo\Service\PositionNumber;
use Lohndruckerei\Ordo\Service\TaskService;
use Psr\Log\LoggerInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Api\Context\SystemSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\NumberRange\ValueGenerator\NumberRangeValueGeneratorInterface;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Kundenanfragen (E21, Vertrag admin-api.md 1.26, 5.17.6): Anfrage anlegen (Kunde, Gast, Kundenservice), Aufgabe
 * `customer_inquiry`, Protokoll in Anfrage und Akte, Ereignisse `ordo.inquiry.*`, Liste und Detail für die Station.
 * Zugehörigkeit prüft der Kundendienst (InquiryCustomerService); hier wird nur angelegt und gelesen.
 */
class InquiryService
{
    public const TASK_TYPE = 'customer_inquiry';
    public const CONFIG = 'LdOrdo.config.';

    public function __construct(
        private readonly Connection $connection,
        private readonly NumberRangeValueGeneratorInterface $numberRange,
        private readonly SystemConfigService $config,
        private readonly OrderFileService $orderFiles,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly LoggerInterface $logger,
        private readonly ?TaskService $tasks = null,
        private readonly ?CustomerProgressLoader $progress = null,
        private readonly ?WorkCalendar $calendar = null,
    ) {
    }

    public function active(?string $salesChannelId = null): bool
    {
        $value = $this->config->get(self::CONFIG . 'inquiryActive', $salesChannelId);

        return $value === null || (bool) $value;
    }

    /** @return array{phone: ?string, phoneDial: ?string, email: ?string, hours: ?string} */
    public function contact(?string $salesChannelId = null): array
    {
        $phone = $this->configText('inquiryPhone', $salesChannelId);
        $email = $this->config->getString('core.basicInformation.email', $salesChannelId);

        return [
            'phone' => $phone,
            'phoneDial' => $phone !== null ? (preg_replace('/[^0-9+]/', '', $phone) ?: null) : null,
            'email' => $email !== '' ? $email : null,
            'hours' => $this->configText('inquiryHours', $salesChannelId),
        ];
    }

    public function pickupInfo(?string $salesChannelId = null): ?string
    {
        return $this->configText('pickupInfo', $salesChannelId);
    }

    /**
     * Selbstbedienungs-Hinweise je Thema für eine Bestellung (oder ohne Bestellung).
     *
     * @return list<array{key: string, label: string, selfService: array<string, mixed>|null}>
     */
    public function topics(?string $orderId, string $lang, ?string $languageId, ?string $salesChannelId): array
    {
        $progress = null;
        if ($orderId !== null && $this->progress !== null) {
            $progress = $this->progress->load([$orderId], $languageId ?? Defaults::LANGUAGE_SYSTEM)[$orderId] ?? null;
        }
        $pickup = $this->pickupInfo($salesChannelId);
        $topics = [];
        foreach (array_keys(InquiryTopic::TOPICS) as $key) {
            $topics[] = ['key' => $key, 'label' => InquiryTopic::label($key, $lang), 'selfService' => InquiryRules::selfService($key, $progress, $pickup, $lang)];
        }

        return $topics;
    }

    /** @return list<array{lineItemId: string, positionNumber: ?string, label: string}> */
    public function positions(string $orderId): array
    {
        $rows = $this->connection->fetchAllAssociative(
            "SELECT LOWER(HEX(li.`id`)) AS lineItemId, li.`label`, li.`position`, o.`order_number` AS orderNumber
             FROM `order_line_item` li
             JOIN `order` o ON o.`id` = li.`order_id` AND o.`version_id` = li.`order_version_id`
             WHERE li.`order_id` = :order AND li.`order_version_id` = :live AND li.`parent_id` IS NULL AND li.`type` <> 'promotion'
             ORDER BY li.`position`",
            ['order' => Uuid::fromHexToBytes($orderId), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)]
        );

        return array_map(static fn (array $r): array => [
            'lineItemId' => (string) $r['lineItemId'],
            'positionNumber' => PositionNumber::format((string) $r['orderNumber'], PositionNumber::index($r['position'])),
            'label' => (string) $r['label'],
        ], $rows);
    }

    /** Zu viele Anfragen in der letzten Stunde (je Kunde bzw. Mail-Adresse)? */
    public function rateLimited(?string $customerId, ?string $email): bool
    {
        $since = (new \DateTimeImmutable('-1 hour', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.v');
        $count = 0;
        if ($customerId !== null && Uuid::isValid($customerId)) {
            $count = max($count, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM `ld_ordo_inquiry` WHERE `customer_id` = :c AND `created_at` >= :since', ['c' => Uuid::fromHexToBytes($customerId), 'since' => $since]));
        }
        if ($email !== null && $email !== '') {
            $count = max($count, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM `ld_ordo_inquiry` WHERE `email` = :e AND `created_at` >= :since', ['e' => mb_strtolower($email), 'since' => $since]));
        }

        return $count >= InquiryRules::RATE_LIMIT;
    }

    /**
     * Legt die Anfrage an. `$meta`: channel, orderId?, customerId?, email?, name?, salesChannelId?, languageId?, createdBy?.
     *
     * @param array{topic: string, message: string, callbackRequested: bool, phone: ?string, callbackTime: ?string, selfServiceShown: ?string, lineItemId: ?string} $input
     * @param array<string, mixed> $meta
     */
    public function create(array $input, array $meta, Context $context): string
    {
        $channel = (string) ($meta['channel'] ?? 'manual');
        if (!\in_array($channel, InquiryRules::CHANNELS, true)) {
            throw new \InvalidArgumentException('Unbekannter Kanal.');
        }
        $orderId = \is_string($meta['orderId'] ?? null) && Uuid::isValid($meta['orderId']) ? strtolower($meta['orderId']) : null;
        $order = $orderId !== null ? $this->order($orderId) : null;
        if ($orderId !== null && $order === null) {
            throw new \OutOfBoundsException('Bestellung nicht gefunden.');
        }
        $lineItemId = $input['lineItemId'];
        if ($lineItemId !== null && ($orderId === null || !\in_array($lineItemId, array_column($this->positions($orderId), 'lineItemId'), true))) {
            throw new InquiryInputException('Die Position gehört nicht zu dieser Bestellung.', InquiryInputException::INVALID_VALUE, 'lineItemId');
        }
        $email = \is_string($meta['email'] ?? null) && filter_var(trim($meta['email']), \FILTER_VALIDATE_EMAIL) !== false ? mb_strtolower(trim($meta['email'])) : ($order['email'] ?? null);
        $name = \is_string($meta['name'] ?? null) && trim($meta['name']) !== '' ? mb_substr(trim($meta['name']), 0, 255) : ($order['name'] ?? null);
        $salesChannelId = \is_string($meta['salesChannelId'] ?? null) ? $meta['salesChannelId'] : ($order['salesChannelId'] ?? null);
        $languageId = \is_string($meta['languageId'] ?? null) ? $meta['languageId'] : ($order['languageId'] ?? null);
        $customerId = \is_string($meta['customerId'] ?? null) && Uuid::isValid($meta['customerId']) ? strtolower($meta['customerId']) : ($order['customerId'] ?? null);

        $id = Uuid::randomHex();
        $number = $this->numberRange->getValue(Migration1795003300Inquiry::NUMBER_RANGE, $context, $salesChannelId);
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $createdBy = \is_string($meta['createdBy'] ?? null) ? $meta['createdBy'] : ($this->orderFiles->userName($context) ?? $name);
        $this->connection->insert('ld_ordo_inquiry', [
            'id' => Uuid::fromHexToBytes($id),
            'number' => $number,
            'order_id' => $orderId !== null ? Uuid::fromHexToBytes($orderId) : null,
            'ordo_order_id' => isset($order['ordoOrderId']) ? Uuid::fromHexToBytes($order['ordoOrderId']) : null,
            'line_item_id' => $lineItemId !== null ? Uuid::fromHexToBytes($lineItemId) : null,
            'customer_id' => $customerId !== null ? Uuid::fromHexToBytes($customerId) : null,
            'sales_channel_id' => $salesChannelId !== null && Uuid::isValid($salesChannelId) ? Uuid::fromHexToBytes($salesChannelId) : null,
            'language_id' => $languageId !== null && Uuid::isValid($languageId) ? Uuid::fromHexToBytes($languageId) : null,
            'email' => $email,
            'name' => $name,
            'phone' => $input['phone'],
            'topic' => $input['topic'],
            'message' => $input['message'],
            'callback_requested' => $input['callbackRequested'] ? 1 : 0,
            'callback_time' => $input['callbackTime'],
            'channel' => $channel,
            'self_service_shown' => $input['selfServiceShown'],
            'status' => InquiryRules::STATUS_OPEN,
            'history' => json_encode([$this->entry('inquiry_created', 'Anfrage eingegangen (' . $channel . ')', $createdBy)], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE),
            'created_by' => $createdBy !== null ? mb_substr($createdBy, 0, 255) : null,
            'created_at' => $now->format('Y-m-d H:i:s.v'),
        ]);

        $hours = (int) ($this->config->get(self::CONFIG . 'inquiryAnswerHours', $salesChannelId) ?? 0);
        $due = InquiryRules::dueAt(
            new \DateTimeImmutable(),
            $hours > 0 ? $hours : InquiryRules::DEFAULT_ANSWER_HOURS,
            $this->calendar !== null ? fn (\DateTimeImmutable $at): bool => $this->calendar->isDay($at, 'work') : null,
        );
        $message = InquiryRules::taskMessage($number, $input['topic'], $input['callbackRequested'], $name);
        if ($this->tasks !== null) {
            try {
                $taskId = $this->tasks->createManual(self::TASK_TYPE, $order['ordoOrderId'] ?? null, null, ['sourceRef' => $id, 'dueAt' => $due, 'area' => 'service'],
                    ['inquiryId' => $id, 'number' => $number, 'topic' => $input['topic'], 'callback' => $input['callbackRequested']], $message, $context, 'inquiry:' . $id);
                $this->connection->update('ld_ordo_inquiry', ['task_id' => Uuid::fromHexToBytes($taskId)], ['id' => Uuid::fromHexToBytes($id)]);
            } catch (\Throwable $e) {
                $this->logger->error('Ordo: Aufgabe zur Kundenanfrage nicht angelegt.', ['inquiry' => $number, 'exception' => $e->getMessage()]);
            }
        }
        if (isset($order['ordoOrderId'])) {
            $this->orderFiles->log($order['ordoOrderId'], 'inquiry_created', $message, ['inquiryId' => $id, 'number' => $number, 'topic' => $input['topic'], 'channel' => $channel], $context);
        }
        $this->dispatch(InquiryCreatedEvent::class, $id, $due, true);

        return $id;
    }

    /**
     * Statuswechsel durch den Kundenservice; `answered`/`closed` erledigen die Aufgabe.
     */
    public function setState(string $id, string $status, ?string $answerChannel, ?string $note, Context $context): void
    {
        $row = $this->row($id);
        $change = InquiryRules::transition((string) $row['status'], $status, $answerChannel);
        $user = $this->orderFiles->userName($context);
        $final = \in_array($change['status'], [InquiryRules::STATUS_ANSWERED, InquiryRules::STATUS_CLOSED], true);
        $note = $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 2000) : null;
        $text = 'Status: ' . $row['status'] . ' → ' . $change['status'] . ($change['answerChannel'] !== null ? ' (Antwort: ' . $change['answerChannel'] . ')' : '') . ($note !== null ? ' – ' . $note : '');
        $this->connection->executeStatement(
            "UPDATE `ld_ordo_inquiry` SET `status` = :status, `answer_channel` = COALESCE(:answer, `answer_channel`), `note` = COALESCE(:note, `note`),
                `closed_at` = :closedAt, `closed_by` = :closedBy, `updated_at` = :now,
                `history` = JSON_ARRAY_APPEND(COALESCE(`history`, JSON_ARRAY()), '$', CAST(:entry AS JSON))
             WHERE `id` = :id",
            [
                'status' => $change['status'], 'answer' => $change['answerChannel'], 'note' => $note,
                'closedAt' => $final ? (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.v') : null,
                'closedBy' => $final ? $user : null,
                'now' => (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.v'),
                'entry' => json_encode($this->entry('inquiry_state_changed', $text, $user), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE),
                'id' => Uuid::fromHexToBytes(strtolower($id)),
            ]
        );
        if ($row['ordoOrderId'] !== null) {
            $this->orderFiles->log((string) $row['ordoOrderId'], 'inquiry_state_changed', $row['number'] . ': ' . $text, ['inquiryId' => strtolower($id), 'status' => $change['status'], 'answerChannel' => $change['answerChannel']], $context);
        }
        if ($final) {
            $this->tasks?->resolveByRef(self::TASK_TYPE, 'source', strtolower($id), 'Anfrage ' . ($change['status'] === InquiryRules::STATUS_ANSWERED ? 'beantwortet' : 'geschlossen'));
            $this->dispatch($change['status'] === InquiryRules::STATUS_ANSWERED ? InquiryAnsweredEvent::class : InquiryClosedEvent::class, strtolower($id), null, false);
        }
    }

    /** Verknüpft eine Retoure mit der Anfrage (5.17.6 `POST /inquiry/{id}/return`). */
    public function linkReturn(string $id, string $returnId, Context $context): void
    {
        $this->connection->executeStatement(
            "UPDATE `ld_ordo_inquiry` SET `return_id` = :ret, `updated_at` = :now,
                `history` = JSON_ARRAY_APPEND(COALESCE(`history`, JSON_ARRAY()), '$', CAST(:entry AS JSON)) WHERE `id` = :id",
            ['ret' => Uuid::fromHexToBytes($returnId), 'now' => (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.v'),
                'entry' => json_encode($this->entry('return_created', 'Retoure angelegt', $this->orderFiles->userName($context)), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE),
                'id' => Uuid::fromHexToBytes(strtolower($id))]
        );
    }

    /**
     * Liste für die Station: offen zuerst, Rückrufe vor anderen, älteste zuerst.
     *
     * @param array<string, mixed> $filter status (open = offen und in Bearbeitung), topic, term, orderId, customerIds, page, limit
     *
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function list(array $filter): array
    {
        $where = ['1 = 1'];
        $params = [];
        $types = [];
        $status = \is_string($filter['status'] ?? null) ? $filter['status'] : '';
        if ($status === 'open') {
            $where[] = "i.`status` IN ('open', 'in_progress')";
        } elseif (\in_array($status, InquiryRules::STATUSES, true)) {
            $where[] = 'i.`status` = :status';
            $params['status'] = $status;
        }
        if (\is_string($filter['topic'] ?? null) && InquiryTopic::valid($filter['topic'])) {
            $where[] = 'i.`topic` = :topic';
            $params['topic'] = $filter['topic'];
        }
        if (\is_string($filter['orderId'] ?? null) && Uuid::isValid($filter['orderId'])) {
            $where[] = 'i.`order_id` = :order';
            $params['order'] = Uuid::fromHexToBytes(strtolower($filter['orderId']));
        }
        if (isset($filter['customerIds']) && \is_array($filter['customerIds'])) {
            $where[] = 'i.`customer_id` IN (:customers)';
            $params['customers'] = Uuid::fromHexToBytesList($filter['customerIds']);
            $types['customers'] = ArrayParameterType::BINARY;
        }
        $term = \is_string($filter['term'] ?? null) ? trim($filter['term']) : '';
        if ($term !== '') {
            $where[] = '(i.`number` LIKE :term OR i.`name` LIKE :term OR i.`email` LIKE :term OR o.`order_number` LIKE :term OR i.`message` LIKE :term)';
            $params['term'] = '%' . addcslashes($term, '%_\\') . '%';
        }
        $limit = max(1, min(200, (int) ($filter['limit'] ?? 50)));
        $page = max(1, (int) ($filter['page'] ?? 1));
        $from = 'FROM `ld_ordo_inquiry` i LEFT JOIN `order` o ON o.`id` = i.`order_id` AND o.`version_id` = :live WHERE ' . implode(' AND ', $where);
        $params['live'] = Uuid::fromHexToBytes(Defaults::LIVE_VERSION);
        $total = (int) $this->connection->fetchOne('SELECT COUNT(*) ' . $from, $params, $types);
        $rows = $this->connection->fetchAllAssociative(
            'SELECT ' . self::COLUMNS . ', o.`order_number` AS orderNumber ' . $from
            . " ORDER BY (i.`status` IN ('open', 'in_progress')) DESC, i.`callback_requested` DESC, i.`created_at` " . ($status === 'open' || $status === '' ? 'ASC' : 'DESC')
            . ' LIMIT ' . $limit . ' OFFSET ' . (($page - 1) * $limit),
            $params,
            $types
        );

        return ['items' => array_map(fn (array $r): array => $this->item($r), $rows), 'total' => $total];
    }

    /** @return array<string, mixed> Anfrage mit Selbstbedienungs-Hinweis, Positionen und Protokoll */
    public function detail(string $id): array
    {
        $row = $this->row($id);
        $item = $this->item($row);
        $history = json_decode((string) ($row['history'] ?? '[]'), true);
        $item['history'] = \is_array($history) ? array_reverse($history) : [];
        $item['selfService'] = InquiryRules::selfService((string) $row['topic'],
            $row['orderId'] !== null && $this->progress !== null ? ($this->progress->load([(string) $row['orderId']], Defaults::LANGUAGE_SYSTEM)[(string) $row['orderId']] ?? null) : null,
            $this->pickupInfo(), 'de');
        $item['positionLabel'] = null;
        if ($row['orderId'] !== null && $row['lineItemId'] !== null) {
            foreach ($this->positions((string) $row['orderId']) as $p) {
                if ($p['lineItemId'] === $row['lineItemId']) {
                    $item['positionLabel'] = trim(($p['positionNumber'] ?? '') . ' ' . $p['label']);
                }
            }
        }

        return $item;
    }

    /** @return array<string, mixed> */
    public function row(string $id): array
    {
        if (!Uuid::isValid($id)) {
            throw new \OutOfBoundsException('Anfrage nicht gefunden.');
        }
        $row = $this->connection->fetchAssociative(
            'SELECT ' . self::COLUMNS . ', i.`history`, o.`order_number` AS orderNumber
             FROM `ld_ordo_inquiry` i LEFT JOIN `order` o ON o.`id` = i.`order_id` AND o.`version_id` = :live WHERE i.`id` = :id',
            ['id' => Uuid::fromHexToBytes(strtolower($id)), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)]
        );
        if ($row === false) {
            throw new \OutOfBoundsException('Anfrage nicht gefunden.');
        }

        return $row;
    }

    /**
     * Bestellung für eine Gast-Anfrage: nur wenn Bestellnummer **und** Mail-Adresse zusammenpassen, sonst null
     * (keine Auskunft über fremde Bestellungen).
     */
    public function guestOrder(?string $orderNumber, ?string $orderEmail): ?string
    {
        if ($orderNumber === null || trim($orderNumber) === '' || $orderEmail === null || trim($orderEmail) === '') {
            return null;
        }
        $id = $this->connection->fetchOne(
            'SELECT LOWER(HEX(o.`id`)) FROM `order` o JOIN `order_customer` oc ON oc.`order_id` = o.`id` AND oc.`order_version_id` = o.`version_id`
             WHERE o.`order_number` = :number AND o.`version_id` = :live AND LOWER(oc.`email`) = :email LIMIT 1',
            ['number' => trim($orderNumber), 'email' => mb_strtolower(trim($orderEmail)), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)]
        );

        return \is_string($id) ? $id : null;
    }

    private const COLUMNS = "LOWER(HEX(i.`id`)) AS id, i.`number`, LOWER(HEX(i.`order_id`)) AS orderId, LOWER(HEX(i.`ordo_order_id`)) AS ordoOrderId,
        LOWER(HEX(i.`line_item_id`)) AS lineItemId, LOWER(HEX(i.`customer_id`)) AS customerId, i.`email`, i.`name`, i.`phone`, i.`topic`, i.`message`,
        i.`callback_requested` AS callbackRequested, i.`callback_time` AS callbackTime, i.`channel`, i.`self_service_shown` AS selfServiceShown, i.`status`,
        i.`answer_channel` AS answerChannel, i.`note`, LOWER(HEX(i.`task_id`)) AS taskId, LOWER(HEX(i.`return_id`)) AS returnId, i.`created_by` AS createdBy,
        i.`closed_at` AS closedAt, i.`closed_by` AS closedBy, i.`created_at` AS createdAt, i.`updated_at` AS updatedAt,
        LOWER(HEX(i.`sales_channel_id`)) AS salesChannelId, LOWER(HEX(i.`language_id`)) AS languageId";

    /** @param array<string, mixed> $r @return array<string, mixed> */
    private function item(array $r): array
    {
        $due = null;
        if ($r['taskId'] !== null) {
            $due = $this->connection->fetchOne("SELECT `due_at` FROM `ld_ordo_task` WHERE `id` = :id AND `status` = 'open'", ['id' => Uuid::fromHexToBytes((string) $r['taskId'])]);
        }

        return [
            'id' => $r['id'], 'number' => $r['number'], 'orderId' => $r['orderId'], 'ordoOrderId' => $r['ordoOrderId'], 'orderNumber' => $r['orderNumber'] ?? null,
            'lineItemId' => $r['lineItemId'], 'customerId' => $r['customerId'], 'email' => $r['email'], 'name' => $r['name'], 'phone' => $r['phone'],
            'topic' => $r['topic'], 'topicLabel' => InquiryTopic::label((string) $r['topic']), 'message' => $r['message'],
            'callbackRequested' => (bool) $r['callbackRequested'], 'callbackTime' => $r['callbackTime'], 'channel' => $r['channel'],
            'selfServiceShown' => $r['selfServiceShown'], 'status' => $r['status'], 'answerChannel' => $r['answerChannel'], 'note' => $r['note'],
            'taskId' => $r['taskId'], 'returnId' => $r['returnId'], 'createdBy' => $r['createdBy'], 'closedAt' => $r['closedAt'], 'closedBy' => $r['closedBy'],
            'createdAt' => $r['createdAt'], 'updatedAt' => $r['updatedAt'], 'dueAt' => \is_string($due) ? $due : null,
            'overdue' => \is_string($due) && $due < (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s'),
        ];
    }

    /** @return array{ordoOrderId: ?string, email: ?string, name: ?string, salesChannelId: string, languageId: string, customerId: ?string, orderNumber: string}|null */
    private function order(string $orderId): ?array
    {
        $row = $this->connection->fetchAssociative(
            "SELECT LOWER(HEX(oo.`id`)) AS ordoOrderId, oc.`email`, TRIM(CONCAT(COALESCE(oc.`first_name`, ''), ' ', COALESCE(oc.`last_name`, ''))) AS name,
                LOWER(HEX(o.`sales_channel_id`)) AS salesChannelId, LOWER(HEX(o.`language_id`)) AS languageId, LOWER(HEX(oc.`customer_id`)) AS customerId, o.`order_number` AS orderNumber
             FROM `order` o
             LEFT JOIN `order_customer` oc ON oc.`order_id` = o.`id` AND oc.`order_version_id` = o.`version_id`
             LEFT JOIN `ld_ordo_order` oo ON oo.`order_id` = o.`id`
             WHERE o.`id` = :id AND o.`version_id` = :live",
            ['id' => Uuid::fromHexToBytes($orderId), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)]
        );

        return $row === false ? null : $row;
    }

    /** @param class-string<InquiryFlowEvent> $class */
    private function dispatch(string $class, string $id, ?\DateTimeImmutable $due, bool $mail): void
    {
        try {
            $row = $this->row($id);
            $salesChannelId = $row['salesChannelId'] ?? null;
            if (!\is_string($salesChannelId) || $salesChannelId === '') {
                $salesChannelId = (string) $this->connection->fetchOne('SELECT LOWER(HEX(`id`)) FROM `sales_channel` WHERE `type_id` = :type AND `active` = 1 LIMIT 1',
                    ['type' => Uuid::fromHexToBytes(Defaults::SALES_CHANNEL_TYPE_STOREFRONT)]);
            }
            $languageId = \is_string($row['languageId'] ?? null) && $row['languageId'] !== '' ? $row['languageId'] : Defaults::LANGUAGE_SYSTEM;
            $lang = str_starts_with(strtolower((string) $this->connection->fetchOne(
                'SELECT l.`code` FROM `language` g JOIN `locale` l ON l.`id` = g.`locale_id` WHERE g.`id` = :id', ['id' => Uuid::fromHexToBytes($languageId)]
            )), 'en') ? 'en' : 'de';
            $contact = $this->contact($salesChannelId);
            $values = [
                'id' => $row['id'], 'number' => $row['number'], 'orderId' => $row['orderId'], 'orderNumber' => $row['orderNumber'] ?? null, 'name' => $row['name'],
                'email' => $row['email'], 'phone' => $row['phone'], 'topic' => $row['topic'], 'topicLabel' => InquiryTopic::label((string) $row['topic'], $lang),
                'message' => $row['message'], 'callbackRequested' => (bool) $row['callbackRequested'], 'callbackTime' => $row['callbackTime'], 'channel' => $row['channel'],
                'status' => $row['status'], 'answerChannel' => $row['answerChannel'], 'answerUntil' => $due?->format('Y-m-d'),
                'contactPhone' => $contact['phone'], 'contactHours' => $contact['hours'],
                'shopName' => (string) ($this->connection->fetchOne('SELECT `name` FROM `sales_channel_translation` WHERE `sales_channel_id` = :id ORDER BY (`language_id` = :lang) DESC LIMIT 1',
                    ['id' => Uuid::fromHexToBytes($salesChannelId), 'lang' => Uuid::fromHexToBytes($languageId)]) ?: ''),
            ];
            // Mails nur an Kunden, die selbst geschrieben haben (nicht bei Anrufen, die der Kundenservice erfasst)
            $recipients = $mail && \is_string($row['email']) && $row['email'] !== '' && \in_array($row['channel'], InquiryRules::ORIGINS, true) ? [$row['email'] => (string) ($row['name'] ?? $row['email'])] : [];
            $context = new Context(new SystemSource(), [], Defaults::CURRENCY, array_values(array_unique([$languageId, Defaults::LANGUAGE_SYSTEM])));
            $this->dispatcher->dispatch(new $class($values, $recipients, $salesChannelId, $context), $class::EVENT_NAME);
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Ereignis zur Kundenanfrage nicht ausgelöst.', ['inquiry' => $id, 'event' => $class, 'exception' => $e->getMessage()]);
        }
    }

    /** @return array<string, mixed> */
    private function entry(string $type, string $message, ?string $by): array
    {
        return ['type' => $type, 'at' => (new \DateTimeImmutable())->format(\DATE_ATOM), 'by' => $by, 'message' => $message];
    }

    private function configText(string $key, ?string $salesChannelId): ?string
    {
        $value = $this->config->get(self::CONFIG . $key, $salesChannelId);

        return \is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
