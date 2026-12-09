<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Kundendienst für Reklamationen (Vertrag admin-api.md 1.10, 5.7.13), öffentlich als `ordo.complaint_customer` für
 * Partnerportal und Storefront. Zugehörigkeit wie Proba: eine Bestellung gehört dem Aufrufer, wenn
 * `orderCustomer.customerId` in `$customerIds` liegt; fremde, unbekannte oder nicht sichtbare Reklamationen verhalten
 * sich wie nicht vorhanden (\OutOfBoundsException). Rechte, Bereich und Konto prüft der Aufrufer.
 *
 * Kundenansicht: Status fertig zugeordnet (`customerStatus`), keine internen Kommentare, keine Mitarbeiternamen, keine
 * Lieferanten, keine Preise außer Vorschlag und Regulierung.
 */
class ComplaintCustomerService
{
    public const MIN_DESCRIPTION = 10;

    /** customerStatus als SQL (5.7.2), für Liste und Filter. */
    private const CUSTOMER_STATUS_SQL = "CASE
        WHEN c.`state` = 'submitted' THEN 'submitted'
        WHEN c.`state` = 'waiting_for_customer' THEN 'waiting_for_customer'
        WHEN c.`state` IN ('decided', 'executing') AND c.`resolution` = 'rejected' THEN 'rejected'
        WHEN c.`state` IN ('decided', 'executing') THEN 'accepted'
        WHEN c.`state` = 'resolved' AND c.`resolution` = 'rejected' THEN 'rejected'
        WHEN c.`state` = 'resolved' THEN 'resolved'
        ELSE 'in_review' END";

    public const CUSTOMER_STATUSES = ['submitted', 'in_review', 'waiting_for_customer', 'accepted', 'rejected', 'resolved'];

    public function __construct(
        private readonly Connection $connection,
        private readonly ComplaintService $complaints,
        private readonly ComplaintUploadService $uploads,
    ) {
    }

    /**
     * @param list<string> $customerIds
     *
     * @return array<string, mixed>
     */
    public function options(string $orderId, array $customerIds, Context $context, ?string $receivedAt = null): array
    {
        $ordoOrderId = $this->ordoOrderId($orderId, $customerIds);
        $locale = $this->complaints->locale($context);
        $options = $this->complaints->options($ordoOrderId, $receivedAt, $locale);
        $german = str_starts_with(strtolower($locale), 'de');

        return [
            'positions' => array_map(static fn (array $p): array => [
                'orderLineItemId' => $p['orderLineItemId'], 'positionNumber' => $p['positionNumber'], 'label' => $p['label'],
                'quantity' => $p['quantity'], 'complained' => $p['complained'],
                'complainable' => $p['complainable'], 'notComplainableReason' => $p['notComplainableReason'],
            ], $options['positions']),
            'problemTypes' => $options['problemTypes'],
            'proposalTypes' => $options['proposalTypes'],
            'deadlines' => $options['deadlines'],
            'limits' => $options['limits'],
            'photoHint' => $german
                ? 'Je mehr Fotos, umso besser: bitte den Fehler, die ganze Ware und bei Transportschäden auch die Verpackung fotografieren.'
                : 'The more photos, the better: please photograph the defect, the whole item and, for transport damage, the packaging.',
        ];
    }

    /** @return array{until: ?string, late: bool} */
    public function deadline(string $problemType, string $receivedAt, Context $context): array
    {
        return $this->complaints->deadline($problemType, $receivedAt, new \DateTimeImmutable());
    }

    /**
     * @param list<string>         $customerIds
     * @param array<string, mixed> $file {fileName, size, mimeType?}
     *
     * @return array{uploadId: string, chunkSize: int, chunks: int}
     */
    public function uploadStart(array $customerIds, array $file): array
    {
        return $this->uploads->start($file, ComplaintUploadService::customerOwner($this->ids($customerIds)));
    }

    /**
     * @param list<string> $customerIds
     *
     * @return array{received: int, missing: list<int>}
     */
    public function uploadChunk(string $uploadId, int $index, string $bytes, array $customerIds): array
    {
        $stream = fopen('php://temp', 'w+b');
        if ($stream === false) {
            throw new \RuntimeException('Temporärer Speicher nicht verfügbar');
        }
        try {
            fwrite($stream, $bytes);
            rewind($stream);

            return $this->uploads->chunk(strtolower($uploadId), $index, $stream, ComplaintUploadService::customerOwner($this->ids($customerIds)));
        } finally {
            fclose($stream);
        }
    }

    /**
     * @param list<string> $customerIds
     *
     * @return array{uploadId: string, fileName: string, size: int, mimeType: string}
     */
    public function uploadComplete(string $uploadId, array $customerIds): array
    {
        return $this->uploads->complete(strtolower($uploadId), ComplaintUploadService::customerOwner($this->ids($customerIds)), Context::createDefaultContext());
    }

    /**
     * @param list<string>         $customerIds
     * @param array<string, mixed> $input {orderId, positions[{orderLineItemId, quantity}], problemType, description, receivedAt,
     *                                    proposal?{type, amountNet?|percent?}, uploadIds[], origin portal|storefront, actor{customerId, name}}
     *
     * @return array<string, mixed> Kundenansicht
     */
    public function create(array $customerIds, array $input, Context $context): array
    {
        $ids = $this->ids($customerIds);
        $orderId = \is_string($input['orderId'] ?? null) ? strtolower($input['orderId']) : '';
        $ordoOrderId = $this->ordoOrderId($orderId, $ids);
        $origin = (string) ComplaintRules::key($input['origin'] ?? null, ['portal', 'storefront'], 'origin');
        $actor = \is_array($input['actor'] ?? null) ? $input['actor'] : [];
        $actorCustomerId = \is_string($actor['customerId'] ?? null) ? strtolower($actor['customerId']) : null;
        if ($actorCustomerId === null || !\in_array($actorCustomerId, $ids, true)) {
            throw new ComplaintInputException('Feld „actor.customerId“ gehört nicht zum Konto.', ComplaintInputException::ACTOR_FOREIGN, 'actor.customerId');
        }
        $name = ComplaintRules::text($actor['name'] ?? null, 'actor.name', true, 255);

        $description = (string) ComplaintRules::text($input['description'] ?? null, 'description');
        if (mb_strlen($description) < self::MIN_DESCRIPTION) {
            throw new ComplaintInputException(\sprintf('Bitte den Fehler mit mindestens %d Zeichen beschreiben.', self::MIN_DESCRIPTION), ComplaintInputException::DESCRIPTION_TOO_SHORT, 'description');
        }
        $received = ComplaintRules::date($input['receivedAt'] ?? null, 'receivedAt');
        $today = new \DateTimeImmutable('today', new \DateTimeZone(ComplaintRules::TIMEZONE));
        if ($received > $today) {
            throw new ComplaintInputException('„Erhalten am“ darf nicht in der Zukunft liegen.', ComplaintInputException::RECEIVED_IN_FUTURE, 'receivedAt');
        }
        $orderDate = $this->connection->fetchOne(
            'SELECT `order_date` FROM `order` WHERE `id` = :id AND `version_id` = :live',
            ['id' => Uuid::fromHexToBytes($orderId), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)]
        );
        if (\is_string($orderDate) && $received->format('Y-m-d') < substr($orderDate, 0, 10)) {
            throw new ComplaintInputException('„Erhalten am“ liegt vor dem Bestelldatum.', ComplaintInputException::RECEIVED_BEFORE_ORDER, 'receivedAt');
        }

        // Positionen kommen als orderLineItemId
        $byLineItem = [];
        $reasons = [];
        foreach ($this->complaints->orderPositions($ordoOrderId) as $p) {
            $byLineItem[$p['orderLineItemId']] = $p['positionId'];
            $reasons[$p['orderLineItemId']] = $p['notComplainableReason'] ?? null;
        }
        $positions = [];
        foreach (array_values(\is_array($input['positions'] ?? null) ? $input['positions'] : []) as $n => $row) {
            $lineItemId = \is_array($row) && \is_string($row['orderLineItemId'] ?? null) ? strtolower($row['orderLineItemId']) : '';
            if (!isset($byLineItem[$lineItemId])) {
                throw new ComplaintInputException('Position gehört nicht zu dieser Bestellung.', ComplaintInputException::POSITION_UNKNOWN, "positions.$n.orderLineItemId");
            }
            if ($reasons[$lineItemId] !== null) {
                throw new ComplaintInputException(self::notComplainableText($reasons[$lineItemId]), ComplaintInputException::POSITION_NOT_COMPLAINABLE, "positions.$n.orderLineItemId");
            }
            $positions[] = ['positionId' => $byLineItem[$lineItemId], 'quantity' => $row['quantity'] ?? null];
        }
        $proposal = $input['proposal'] ?? null;
        if (\is_array($proposal)) {
            unset($proposal['amountGross']); // Kunden geben netto ein
        }

        try {
            $complaintId = $this->complaints->create($ordoOrderId, [
            'positions' => $positions,
            'problemType' => $input['problemType'] ?? null,
            'description' => $description,
            'receivedAt' => $received->format('Y-m-d'),
            'origin' => $origin,
            'proposal' => $proposal,
            'uploadIds' => \is_array($input['uploadIds'] ?? null) ? $input['uploadIds'] : [],
        ], [
            'type' => 'customer', 'customerId' => $actorCustomerId, 'name' => $name,
            'owner' => ComplaintUploadService::customerOwner($ids),
        ], $context);
        } catch (ComplaintInputException $e) {
            // Kundensicht: Positionen heißen orderLineItemId
            $field = $e->getField();
            throw $field !== null && str_ends_with($field, '.positionId') ? $e->withField(substr($field, 0, -\strlen('positionId')) . 'orderLineItemId') : $e;
        }

        return $this->view($complaintId, $ids, $context);
    }

    public static function notComplainableText(string $reason): string
    {
        return match ($reason) {
            ComplaintRules::NOT_COMPLAINABLE_CANCELLED => 'Diese Position ist storniert und kann nicht reklamiert werden.',
            ComplaintRules::FULLY_COMPLAINED => 'Diese Position ist schon vollständig reklamiert.',
            default => 'Diese Position ist noch nicht versendet und kann noch nicht reklamiert werden.',
        };
    }

    /**
     * @param list<string>         $customerIds
     * @param array<string, mixed> $filter {status?, page?, limit?}
     *
     * @return array{items: list<array<string, mixed>>, total: int, page: int, limit: int}
     */
    public function list(array $customerIds, array $filter, Context $context): array
    {
        $ids = $this->ids($customerIds);
        $page = max(1, (int) ($filter['page'] ?? 1));
        $limit = min(100, max(1, (int) ($filter['limit'] ?? 25)));
        $status = $filter['status'] ?? null;
        if ($status !== null && $status !== '' && !\in_array($status, self::CUSTOMER_STATUSES, true)) {
            throw new \InvalidArgumentException('Filter „status“: erlaubt sind ' . implode(', ', self::CUSTOMER_STATUSES) . '.');
        }
        $where = 'c.`visible_to_customer` = 1 AND oc.`customer_id` IN (:customers)';
        $params = ['customers' => Uuid::fromHexToBytesList($ids), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)];
        if (\is_string($status) && $status !== '') {
            $where .= ' AND (' . self::CUSTOMER_STATUS_SQL . ') = :status';
            $params['status'] = $status;
        }
        $from = 'FROM `ld_ordo_complaint` c
                 JOIN `order_customer` oc ON oc.`order_id` = c.`order_id` AND oc.`version_id` = :live
                 LEFT JOIN `order` o ON o.`id` = c.`order_id` AND o.`version_id` = :live
                 WHERE ' . $where;
        $types = ['customers' => ArrayParameterType::BINARY];
        $total = (int) $this->connection->fetchOne('SELECT COUNT(DISTINCT c.`id`) ' . $from, $params, $types);
        $rows = $this->connection->fetchAllAssociative(
            'SELECT DISTINCT LOWER(HEX(c.`id`)) AS `id`, c.`number`, LOWER(HEX(c.`order_id`)) AS `orderId`, o.`order_number` AS `orderNumber`,
                    (' . self::CUSTOMER_STATUS_SQL . ') AS `customerStatus`, c.`late`, c.`created_at` AS `createdAt`, c.`updated_at` AS `updatedAt`
             ' . $from . ' ORDER BY c.`created_at` DESC LIMIT ' . $limit . ' OFFSET ' . (($page - 1) * $limit),
            $params,
            $types
        );
        $positions = [];
        if ($rows !== []) {
            foreach ($this->connection->fetchAllAssociative(
                'SELECT LOWER(HEX(`complaint_id`)) AS `complaintId`, `reference`, `label` FROM `ld_ordo_complaint_position`
                 WHERE `complaint_id` IN (:ids) ORDER BY `position_index`, `reference`',
                ['ids' => Uuid::fromHexToBytesList(array_column($rows, 'id'))],
                ['ids' => ArrayParameterType::BINARY]
            ) as $p) {
                $positions[$p['complaintId']][] = ['reference' => $p['reference'], 'label' => $p['label']];
            }
        }
        $items = array_map(static fn (array $r): array => [
            'id' => $r['id'], 'number' => $r['number'], 'orderId' => $r['orderId'], 'orderNumber' => $r['orderNumber'],
            'customerStatus' => $r['customerStatus'], 'late' => (bool) $r['late'],
            'nextAction' => $r['customerStatus'] === 'waiting_for_customer' ? 'reply' : null,
            'positions' => $positions[$r['id']] ?? [], 'createdAt' => self::iso($r['createdAt']), 'updatedAt' => self::iso($r['updatedAt']),
        ], $rows);

        return ['items' => $items, 'total' => $total, 'page' => $page, 'limit' => $limit];
    }

    /**
     * Kundenansicht (5.7.13 `view`).
     *
     * @param list<string> $customerIds
     *
     * @return array<string, mixed>
     */
    public function view(string $complaintId, array $customerIds, Context $context): array
    {
        $this->assertOwner($complaintId, $customerIds);
        $locale = $this->complaints->locale($context);
        $v = $this->complaints->view(strtolower($complaintId), $locale);
        $settlement = \is_array($v['settlement']) ? $v['settlement'] : null;
        $resolution = $v['resolution'] !== null && \in_array($v['state'], [ComplaintRules::DECIDED, ComplaintRules::EXECUTING, ComplaintRules::RESOLVED], true)
            ? ['key' => $v['resolution'], 'label' => $this->complaints->label((string) $v['resolution'], $locale)]
            : null;
        $shownDecision = $resolution !== null;

        return [
            'id' => $v['id'],
            'number' => $v['number'],
            'orderId' => $v['orderId'],
            'orderNumber' => $v['orderNumber'],
            'customerStatus' => $v['customerStatus'],
            'deadline' => ['until' => $v['deadlineAt'], 'late' => $v['late']],
            'problemType' => ['key' => $v['problemType'], 'label' => $v['problemTypeLabel']],
            'proposal' => $v['proposalType'] !== null ? [
                'key' => $v['proposalType'], 'label' => $this->complaints->label((string) $v['proposalType'], $locale),
                'amount' => $v['proposalAmount'], 'percent' => $v['proposalPercent'],
            ] : null,
            'receivedAt' => $v['receivedAt'],
            'description' => $v['description'],
            'resolution' => $resolution,
            'decisionAmount' => $shownDecision ? $v['decisionAmount'] : null,
            'decisionPercent' => $shownDecision ? $v['decisionPercent'] : null,
            'settlement' => $settlement !== null ? [
                'documentNumber' => $settlement['documentNumber'] ?? null,
                'amount' => ComplaintRules::money(
                    isset($settlement['amountNet']) ? (float) $settlement['amountNet'] : null,
                    isset($settlement['amountGross']) ? (float) $settlement['amountGross'] : null,
                    $settlement['currencyIsoCode'] ?? $v['currencyIsoCode'],
                ),
                'refund' => $settlement['refund'] ?? null,
                'refundState' => $settlement['refundState'] ?? null,
            ] : null,
            'replacements' => array_map(static fn (array $r): array => [
                'reference' => $r['reference'], 'shippedAt' => $r['shippedAt'] ?? null, 'trackingCodes' => $r['trackingCodes'] ?? [],
            ], array_values(array_filter($v['replacements'], static fn (array $r) => ($r['cancelledAt'] ?? null) === null))),
            'positions' => array_map(static fn (array $p): array => [
                'orderLineItemId' => $p['orderLineItemId'], 'positionNumber' => $p['positionNumber'], 'reference' => $p['reference'],
                'label' => $p['label'], 'quantity' => $p['quantity'],
            ], $v['positions']),
            'comments' => array_map(static fn (array $c): array => [
                'id' => $c['id'], 'message' => $c['message'], 'createdAt' => self::iso($c['createdAt']),
                'author' => $c['authorType'] === 'customer' ? ($c['authorName'] ?? '') : 'Lohndruckerei',
                'authorType' => $c['authorType'] === 'customer' ? 'customer' : 'staff',
            ], $this->complaints->comments($v['id'], true)),
            'media' => array_map(static fn (array $m): array => [
                'id' => $m['id'], 'fileName' => $m['fileName'], 'mimeType' => $m['mimeType'], 'size' => $m['size'], 'uploadedAt' => self::iso($m['uploadedAt']),
            ], $this->customerMedia($v['id'])),
            'createdBy' => $v['origin'] === 'staff' ? (str_starts_with(strtolower($locale), 'de') ? 'Kundenservice' : 'Customer service') : $v['createdByName'],
            'origin' => $v['origin'],
            'createdAt' => self::iso($v['createdAt']),
            'updatedAt' => self::iso($v['updatedAt']),
            'nextAction' => $v['state'] === ComplaintRules::WAITING_FOR_CUSTOMER ? 'reply' : null,
        ];
    }

    /**
     * Antwort auf eine Rückfrage: Text und Fotos, nur in `waiting_for_customer`; danach wieder `in_review`.
     *
     * @param list<string>         $customerIds
     * @param array<string, mixed> $input {message, uploadIds[], actor?{customerId, name}}
     *
     * @return array<string, mixed> Kundenansicht
     */
    public function reply(string $complaintId, array $customerIds, array $input, Context $context): array
    {
        $ids = $this->ids($customerIds);
        $this->assertOwner($complaintId, $ids);
        $complaintId = strtolower($complaintId);
        $row = $this->complaints->row($complaintId);
        if ($row['state'] !== ComplaintRules::WAITING_FOR_CUSTOMER) {
            throw new \DomainException('Antworten ist nur bei einer offenen Rückfrage möglich.');
        }
        $actor = \is_array($input['actor'] ?? null) ? $input['actor'] : [];
        $actorCustomerId = \is_string($actor['customerId'] ?? null) && \in_array(strtolower($actor['customerId']), $ids, true) ? strtolower($actor['customerId']) : $ids[0];
        $who = [
            'type' => 'customer', 'customerId' => $actorCustomerId,
            'name' => \is_string($actor['name'] ?? null) ? mb_substr(trim($actor['name']), 0, 255) : null,
            'owner' => ComplaintUploadService::customerOwner($ids),
        ];
        $this->complaints->comment($complaintId, 'customer', $input['message'] ?? null, \is_array($input['uploadIds'] ?? null) ? $input['uploadIds'] : [], $who);
        $this->complaints->move($complaintId, ComplaintRules::CUSTOMER_REPLY, null, $who, $context, 'customer-reply');

        return $this->view($complaintId, $ids, $context);
    }

    /**
     * Datei der Kundenansicht.
     *
     * @param list<string> $customerIds
     *
     * @return array{stream: \Psr\Http\Message\StreamInterface, fileName: string, mimeType: string, size: int}
     */
    public function media(string $complaintId, string $mediaId, array $customerIds, Context $context): array
    {
        $this->assertOwner($complaintId, $customerIds);
        if (!\is_string($mediaId) || !\in_array(strtolower($mediaId), array_column($this->customerMedia(strtolower($complaintId)), 'id'), true)) {
            throw new \OutOfBoundsException('Datei nicht gefunden');
        }

        return $this->complaints->file(strtolower($complaintId), $mediaId, $context);
    }

    /**
     * Dateien für den Kunden: eigene und solche an `customer`-Kommentaren des Kundenservice.
     *
     * @return list<array<string, mixed>>
     */
    private function customerMedia(string $complaintId): array
    {
        return array_values(array_filter(
            $this->complaints->media($complaintId, true),
            static fn (array $m) => $m['source'] === 'customer' || $m['commentId'] !== null,
        ));
    }

    /** @param list<string> $customerIds */
    private function assertOwner(string $complaintId, array $customerIds): void
    {
        $ids = $this->ids($customerIds);
        $complaintId = strtolower($complaintId);
        if (!Uuid::isValid($complaintId) || $ids === []) {
            throw new \OutOfBoundsException('Reklamation nicht gefunden');
        }
        $found = $this->connection->fetchOne(
            'SELECT 1 FROM `ld_ordo_complaint` c
             JOIN `order_customer` oc ON oc.`order_id` = c.`order_id` AND oc.`version_id` = :live
             WHERE c.`id` = :id AND c.`visible_to_customer` = 1 AND oc.`customer_id` IN (:customers) LIMIT 1',
            ['id' => Uuid::fromHexToBytes(strtolower($complaintId)), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION), 'customers' => Uuid::fromHexToBytesList($ids)],
            ['customers' => ArrayParameterType::BINARY]
        );
        if ($found === false) {
            throw new \OutOfBoundsException('Reklamation nicht gefunden');
        }
    }

    /** @param list<string> $customerIds */
    private function ordoOrderId(string $orderId, array $customerIds): string
    {
        $ids = $this->ids($customerIds);
        $orderId = strtolower($orderId);
        if (!Uuid::isValid($orderId) || $ids === []) {
            throw new \OutOfBoundsException('Bestellung nicht gefunden');
        }
        $ordoOrderId = $this->connection->fetchOne(
            'SELECT LOWER(HEX(oo.`id`)) FROM `ld_ordo_order` oo
             JOIN `order_customer` oc ON oc.`order_id` = oo.`order_id` AND oc.`version_id` = :live
             WHERE oo.`order_id` = :order AND oc.`customer_id` IN (:customers) LIMIT 1',
            ['order' => Uuid::fromHexToBytes(strtolower($orderId)), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION), 'customers' => Uuid::fromHexToBytesList($ids)],
            ['customers' => ArrayParameterType::BINARY]
        );
        if (!\is_string($ordoOrderId)) {
            throw new \OutOfBoundsException('Bestellung nicht gefunden');
        }

        return $ordoOrderId;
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

    /**
     * Zeitpunkt aus der Datenbank (UTC, „2026-12-09 13:04:48.381“) als ISO 8601 mit Zeitzone („2026-12-09T13:04:48+00:00“),
     * wie die übrigen Zeitfelder des Kundendienstes (5.7.13). Schon formatierte Werte bleiben, wie sie sind.
     */
    public static function iso(mixed $value): ?string
    {
        if (!\is_string($value) || trim($value) === '') {
            return null;
        }
        if (str_contains($value, 'T')) {
            return $value;
        }
        try {
            return (new \DateTimeImmutable($value, new \DateTimeZone('UTC')))->format(\DATE_ATOM);
        } catch (\Exception) {
            return $value;
        }
    }
}
