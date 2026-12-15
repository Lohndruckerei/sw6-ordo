<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Core\Ordo\Calendar\WorkCalendar;
use Shopware\Core\Content\Media\MediaService;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * Reklamationen (F29 a, Vertrag admin-api.md 1.10, 5.7): anlegen, ansehen, ändern, kommentieren, Fotos, Statuswechsel
 * mit Historie (`ld_ordo_complaint_history`) und Akte-Protokoll (`complaint_*`). Regeln in ComplaintRules.
 *
 * Akteur (`$actor`): `{type: staff|customer|automatic, userId?, customerId?, name?, owner}`; `owner` ist der Besitzer
 * der Uploads (ComplaintUploadService). Fehler: \OutOfBoundsException (404), \InvalidArgumentException und
 * \DomainException (400 LD_ORDO__INVALID).
 */
class ComplaintService
{
    public const CONFIG_TRANSPORT_DAYS = 'LdOrdo.config.complaintDeadlineTransportDays';
    public const CONFIG_PRINT_DAYS = 'LdOrdo.config.complaintDeadlinePrintDays';
    public const CONFIG_REPLACEMENT_AUTO = 'LdOrdo.config.complaintReplacementAuto';

    /** Anzeigenamen der Schlüssel (5.7.12/5.7.13: `{key, label}` in der Sprache des Context). */
    public const LABELS = [
        'de' => [
            'transport_damage' => 'Transportschaden', 'print_error' => 'Druckfehler', 'wrong_item' => 'Falsche Ware',
            'wrong_quantity' => 'Falsche Menge', 'other' => 'Sonstiges', 'wrong_config' => 'Falsche Konfiguration',
            'reproduction' => 'Neuproduktion', 'price_reduction' => 'Preisnachlass', 'credit_full' => 'Volle Gutschrift',
            'rejected' => 'Abgelehnt',
        ],
        'en' => [
            'transport_damage' => 'Transport damage', 'print_error' => 'Print error', 'wrong_item' => 'Wrong item',
            'wrong_quantity' => 'Wrong quantity', 'other' => 'Other', 'wrong_config' => 'Wrong configuration',
            'reproduction' => 'Reproduction', 'price_reduction' => 'Price reduction', 'credit_full' => 'Full credit',
            'rejected' => 'Rejected',
        ],
    ];

    /** Anzeigenamen der Status für das Protokoll (deutsch, wie die übrigen Protokolltexte). */
    private const STATE_LABELS = [
        'submitted' => 'eingegangen', 'supplier_notified' => 'Lieferant benachrichtigt', 'supplier_decided' => 'Antwort des Lieferanten',
        'in_review' => 'in Prüfung', 'waiting_for_customer' => 'wartet auf Kunden', 'decided' => 'entschieden',
        'executing' => 'in Ausführung', 'resolved' => 'erledigt',
    ];

    private const DATE_FIELDS = [
        'submittedAt' => 'submitted_at', 'supplierNotifiedAt' => 'supplier_notified_at', 'supplierDecidedAt' => 'supplier_decided_at',
        'reviewStartedAt' => 'review_started_at', 'decidedAt' => 'decided_at', 'executionStartedAt' => 'execution_started_at',
        'resolvedAt' => 'resolved_at',
    ];

    public function __construct(
        private readonly Connection $connection,
        private readonly OrderFileService $orderFileService,
        private readonly PositionNumber $positionNumber,
        private readonly ComplaintUploadService $uploads,
        private readonly MediaService $mediaService,
        private readonly SystemConfigService $systemConfig,
        private readonly ?ComplaintNotifier $notifier = null,
        private readonly ?WorkCalendar $calendar = null,
    ) {
    }

    // ------------------------------------------------------------------ Lesen

    /**
     * Auswahl für das Formular (5.7.12 `complaint-options`, 5.7.13 `options`).
     *
     * @return array<string, mixed>
     */
    public function options(string $ordoOrderId, ?string $receivedAt, string $locale): array
    {
        $positions = [];
        foreach ($this->orderPositions($ordoOrderId) as $p) {
            $positions[] = [
                'positionId' => $p['positionId'], 'orderLineItemId' => $p['orderLineItemId'], 'positionNumber' => $p['positionNumber'],
                'label' => $p['label'], 'quantity' => $p['quantity'], 'target' => $p['target'], 'supplierId' => $p['supplierId'],
                'complained' => $p['complained'],
                'complainable' => $p['notComplainableReason'] === null, 'notComplainableReason' => $p['notComplainableReason'],
            ];
        }
        $deadlines = [];
        if ($receivedAt !== null && $receivedAt !== '') {
            foreach (ComplaintRules::PROBLEM_TYPES as $type) {
                $deadlines[] = ['problemType' => $type] + $this->deadline($type, $receivedAt, new \DateTimeImmutable());
            }
        }

        return [
            'positions' => $positions,
            'problemTypes' => $this->keyLabels(ComplaintRules::PROBLEM_TYPES, $locale),
            'proposalTypes' => $this->keyLabels(ComplaintRules::PROPOSAL_TYPES, $locale),
            'deadlineDays' => ['transport' => $this->days(self::CONFIG_TRANSPORT_DAYS, ComplaintRules::DEFAULT_TRANSPORT_DAYS), 'print' => $this->days(self::CONFIG_PRINT_DAYS, ComplaintRules::DEFAULT_PRINT_DAYS)],
            'deadlines' => $deadlines,
            'limits' => [
                'minFiles' => 1, 'maxFiles' => ComplaintRules::MAX_FILES, 'maxFilesTotal' => ComplaintRules::MAX_FILES_TOTAL,
                'maxSize' => ComplaintRules::MAX_SIZE, 'types' => ComplaintRules::EXTENSIONS,
            ],
        ];
    }

    /**
     * Frist für eine Schadensart: `{until, late}` (`until` null = keine Frist).
     *
     * @return array{until: ?string, late: bool}
     */
    public function deadline(string $problemType, string $receivedAt, \DateTimeInterface $submittedAt): array
    {
        $until = ComplaintRules::deadline(
            $problemType,
            $receivedAt,
            $this->days(self::CONFIG_TRANSPORT_DAYS, ComplaintRules::DEFAULT_TRANSPORT_DAYS),
            $this->days(self::CONFIG_PRINT_DAYS, ComplaintRules::DEFAULT_PRINT_DAYS),
            HolidayRules::NATIONWIDE,
            [],
            // Arbeitstage aus dem zentralen Kalender (Vertrag 1.29, 5.19.5); ohne ihn Mo–Fr ohne bundesweite Feiertage
            $this->calendar !== null ? fn (\DateTimeImmutable $date): bool => $this->calendar->isDay($date->format('Y-m-d'), 'work') : null,
        );

        return ['until' => $until, 'late' => ComplaintRules::late($until, $submittedAt)];
    }

    /**
     * Reklamation für den Arbeitsplatz (5.7.12 `GET /complaint/{id}`).
     *
     * @return array<string, mixed>
     */
    public function view(string $complaintId, string $locale = 'de-DE'): array
    {
        $c = $this->row($complaintId);
        $positions = $this->positions($complaintId);
        $suppliers = array_values(array_filter(array_map(static fn (array $p) => $p['target'] === 'supplier' ? $p['supplierId'] : null, $positions)));
        $notices = $this->json($c['supplier_notices']) ?? [];
        $settlement = $this->json($c['settlement']);
        $replacements = [];
        foreach ($positions as $p) {
            if ($p['replacement'] !== null) {
                $replacements[] = ['reference' => $p['reference'], 'orderLineItemId' => $p['orderLineItemId']] + $p['replacement'];
            }
        }
        $currency = $c['currency_iso_code'];

        return [
            'id' => $complaintId,
            'ordoOrderId' => Uuid::fromBytesToHex((string) $c['ordo_order_id']),
            'orderId' => Uuid::fromBytesToHex((string) $c['order_id']),
            'orderNumber' => $c['order_number'] ?? null,
            'number' => $c['number'],
            'state' => $c['state'],
            'customerStatus' => ComplaintRules::customerStatus((string) $c['state'], $c['resolution']),
            'problemType' => $c['problem_type'],
            'problemTypeLabel' => $this->label((string) $c['problem_type'], $locale),
            'description' => $c['description'],
            'receivedAt' => $c['received_at'],
            'deadlineAt' => $c['deadline_at'],
            'late' => (bool) $c['late'],
            'proposalType' => $c['proposal_type'],
            'proposalAmount' => ComplaintRules::money(self::float($c['proposal_amount_net']), self::float($c['proposal_amount_gross']), $currency),
            'proposalPercent' => self::float($c['proposal_percent']),
            'origin' => $c['origin'],
            'channel' => $c['channel'],
            'createdByName' => $c['created_by_name'],
            'createdByCustomerId' => self::hex($c['created_by_customer_id']),
            'createdByUserId' => self::hex($c['created_by_user_id']),
            'visibleToCustomer' => (bool) $c['visible_to_customer'],
            'resolution' => $c['resolution'],
            'decisionReason' => $c['decision_reason'],
            'decisionAmount' => ComplaintRules::money(self::float($c['decision_amount_net']), self::float($c['decision_amount_gross']), $currency),
            'decisionPercent' => self::float($c['decision_percent']),
            'currencyIsoCode' => $currency,
            'decidedByUserId' => self::hex($c['decided_by_user_id']),
            'closeReason' => $c['close_reason'],
            'submittedAt' => $c['submitted_at'], 'supplierNotifiedAt' => $c['supplier_notified_at'],
            'supplierDecidedAt' => $c['supplier_decided_at'], 'reviewStartedAt' => $c['review_started_at'],
            'decidedAt' => $c['decided_at'], 'executionStartedAt' => $c['execution_started_at'], 'resolvedAt' => $c['resolved_at'],
            'stateChangedAt' => $c['state_changed_at'], 'replacementShippedAt' => $c['replacement_shipped_at'],
            'createdAt' => $c['created_at'], 'updatedAt' => $c['updated_at'],
            'positions' => $positions,
            'media' => $this->media($complaintId, false),
            'comments' => $this->comments($complaintId, false),
            'history' => $this->history($complaintId),
            'supplierNotices' => array_values($notices),
            'settlement' => $settlement,
            'damageReports' => $this->json($c['damage_reports']) ?? [],
            'replacements' => $replacements,
            'allowedActions' => ComplaintRules::allowedActions((string) $c['state'], $this->facts($c, $positions, $notices)),
        ];
    }

    /** Akte und Bestellung einer Reklamation (für Rechte- und Kundenprüfung). @return array{ordoOrderId: string, orderId: string} */
    public function owner(string $complaintId): array
    {
        $c = $this->row($complaintId);

        return ['ordoOrderId' => Uuid::fromBytesToHex((string) $c['ordo_order_id']), 'orderId' => Uuid::fromBytesToHex((string) $c['order_id'])];
    }

    /**
     * Datei einer Reklamation (nur wenn sie dazugehört; Kunden nur Dateien sichtbarer Reklamationen).
     *
     * @return array{stream: \Psr\Http\Message\StreamInterface, fileName: string, mimeType: string, size: int}
     */
    public function file(string $complaintId, string $mediaId, Context $context): array
    {
        if (!Uuid::isValid(strtolower($mediaId))) {
            throw new \OutOfBoundsException('Datei nicht gefunden');
        }
        $row = $this->connection->fetchAssociative(
            'SELECT `file_name`, `mime_type`, `size` FROM `ld_ordo_complaint_media` WHERE `complaint_id` = :c AND `media_id` = :m',
            ['c' => Uuid::fromHexToBytes($complaintId), 'm' => Uuid::fromHexToBytes(strtolower($mediaId))]
        );
        if ($row === false) {
            throw new \OutOfBoundsException('Datei nicht gefunden');
        }
        $stream = $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->mediaService->loadFileStream(strtolower($mediaId), $c));

        return ['stream' => $stream, 'fileName' => (string) $row['file_name'], 'mimeType' => (string) $row['mime_type'], 'size' => (int) $row['size']];
    }

    // ------------------------------------------------------------------ Anlegen und ändern

    /**
     * @param array<string, mixed> $payload 5.7.12 `POST /order/{ordoOrderId}/complaint` bzw. 5.7.13 `create`
     * @param array<string, mixed> $actor
     */
    public function create(string $ordoOrderId, array $payload, array $actor, Context $context): string
    {
        $order = $this->order($ordoOrderId);
        $staff = ($actor['type'] ?? null) === 'staff';
        $available = [];
        $byId = [];
        foreach ($this->orderPositions($ordoOrderId) as $p) {
            $available[$p['positionId']] = ['quantity' => $p['quantity'], 'complained' => $p['complained']];
            $byId[$p['positionId']] = $p;
        }
        $quantities = ComplaintRules::positions($payload['positions'] ?? null, $available);
        $problemType = (string) ComplaintRules::key($payload['problemType'] ?? null, ComplaintRules::PROBLEM_TYPES, 'problemType');
        $description = (string) ComplaintRules::text($payload['description'] ?? null, 'description');
        $origin = (string) ComplaintRules::key($staff ? 'staff' : ($payload['origin'] ?? null), ComplaintRules::ORIGINS, 'origin');
        $channel = $staff
            ? (string) ComplaintRules::key($payload['channel'] ?? null, ComplaintRules::CHANNELS, 'channel')
            : $origin;
        $receivedAt = $payload['receivedAt'] ?? null;
        if ($receivedAt === null || $receivedAt === '') {
            if (!$staff) {
                throw new \InvalidArgumentException('Feld „receivedAt“ fehlt.');
            }
            $receivedAt = null;
        } else {
            $receivedAt = ComplaintRules::date($receivedAt)->format('Y-m-d');
        }
        $now = new \DateTimeImmutable();
        $deadline = $receivedAt !== null ? $this->deadline($problemType, $receivedAt, $now) : ['until' => null, 'late' => false];

        $linesNet = 0.0;
        $linesGross = 0.0;
        foreach ($quantities as $positionId => $quantity) {
            $share = $byId[$positionId]['quantity'] > 0 ? $quantity / $byId[$positionId]['quantity'] : 0;
            $linesNet += $byId[$positionId]['totalNet'] * $share;
            $linesGross += $byId[$positionId]['totalGross'] * $share;
        }
        $proposal = $this->proposal($payload['proposal'] ?? null, $linesNet, $linesGross, $staff);

        $uploadIds = \is_array($payload['uploadIds'] ?? null) ? $payload['uploadIds'] : [];
        $files = $this->uploads->claimable($uploadIds, (string) $actor['owner']);
        ComplaintRules::assertFileCount(\count($files), 0, !$staff);
        $visible = $staff ? (bool) ($payload['visibleToCustomer'] ?? true) : true;
        $comment = $staff ? ComplaintRules::text($payload['comment'] ?? null, 'comment', false) : null;

        $complaintId = Uuid::randomHex();
        $stamp = $now->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        $references = [];
        $this->connection->transactional(function () use ($complaintId, $order, $ordoOrderId, $quantities, $byId, $problemType, $description, $receivedAt, $deadline, $proposal, $origin, $channel, $actor, $visible, $stamp, $files, &$references): void {
            $rows = [];
            foreach ($quantities as $positionId => $quantity) {
                $p = $byId[$positionId];
                $counter = 1 + (int) $this->connection->fetchOne(
                    'SELECT COALESCE(MAX(`counter`), 0) FROM `ld_ordo_complaint_position` WHERE `position_id` = :p FOR UPDATE',
                    ['p' => Uuid::fromHexToBytes($positionId)]
                );
                $reference = ComplaintRules::reference($p['positionNumber'] ?? ('?' . ' - ' . ($p['positionIndex'] ?? '?')), $counter);
                $share = $p['quantity'] > 0 ? $quantity / $p['quantity'] : 0;
                $rows[] = [
                    'id' => Uuid::randomBytes(), 'position_id' => Uuid::fromHexToBytes($positionId),
                    'order_line_item_id' => Uuid::fromHexToBytes($p['orderLineItemId']), 'reference' => $reference, 'counter' => $counter,
                    'position_number' => $p['positionNumber'], 'position_index' => $p['positionIndex'], 'label' => $p['label'] !== null ? mb_substr($p['label'], 0, 255) : null,
                    'quantity' => $quantity, 'target' => $p['target'], 'supplier_id' => $p['supplierId'] !== null ? Uuid::fromHexToBytes($p['supplierId']) : null,
                    'line_total_net' => round($p['totalNet'] * $share, 2), 'line_total_gross' => round($p['totalGross'] * $share, 2),
                    'created_at' => $stamp,
                ];
                $references[] = ['reference' => $reference, 'positionIndex' => $p['positionIndex'], 'positionId' => $positionId];
            }
            $this->connection->insert('ld_ordo_complaint', [
                'id' => Uuid::fromHexToBytes($complaintId),
                'ordo_order_id' => Uuid::fromHexToBytes($ordoOrderId),
                'order_id' => Uuid::fromHexToBytes($order['orderId']),
                'order_version_id' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION),
                'number' => ComplaintRules::number($references),
                'problem_type' => $problemType,
                'description' => $description,
                'received_at' => $receivedAt,
                'deadline_at' => $deadline['until'],
                'late' => $deadline['late'] ? 1 : 0,
                'proposal_type' => $proposal['type'],
                'proposal_amount_net' => $proposal['amounts']['net'] ?? null,
                'proposal_amount_gross' => $proposal['amounts']['gross'] ?? null,
                'proposal_percent' => $proposal['percent'],
                'origin' => $origin,
                'channel' => $channel,
                'created_by_customer_id' => isset($actor['customerId']) ? Uuid::fromHexToBytes((string) $actor['customerId']) : null,
                'created_by_user_id' => isset($actor['userId']) ? Uuid::fromHexToBytes((string) $actor['userId']) : null,
                'created_by_name' => isset($actor['name']) ? mb_substr((string) $actor['name'], 0, 255) : null,
                'visible_to_customer' => $visible ? 1 : 0,
                'state' => ComplaintRules::SUBMITTED,
                'currency_id' => $order['currencyId'] !== null ? Uuid::fromHexToBytes($order['currencyId']) : null,
                'currency_iso_code' => $order['currencyIsoCode'],
                'submitted_at' => $stamp,
                'state_changed_at' => $stamp,
                'created_at' => $stamp,
            ]);
            foreach ($rows as $row) {
                $this->connection->insert('ld_ordo_complaint_position', ['complaint_id' => Uuid::fromHexToBytes($complaintId)] + $row);
            }
            $this->insertMedia($complaintId, $files, ($actor['type'] ?? null) === 'customer' ? 'customer' : 'staff', null, $stamp);
            $this->insertHistory($complaintId, null, ComplaintRules::SUBMITTED, $actor, null, 'create', $stamp);
        });
        $this->uploads->markUsed(array_column($files, 'uploadId'));

        $number = ComplaintRules::number($references);
        usort($references, static fn (array $x, array $y): int => ($x['positionIndex'] ?? \PHP_INT_MAX) <=> ($y['positionIndex'] ?? \PHP_INT_MAX));
        $this->orderFileService->log($ordoOrderId, 'complaint_created', \sprintf(
            '%s: Reklamation angelegt (%s, %s)%s',
            $number,
            $this->label($problemType, 'de-DE'),
            implode(', ', array_map(static fn (array $r) => $r['reference'] . ' × ' . $quantities[$r['positionId']], $references)),
            $deadline['late'] ? ' – nach der Meldefrist' : '',
        ), ['complaintId' => $complaintId, 'number' => $number, 'problemType' => $problemType, 'origin' => $origin, 'channel' => $channel,
            'late' => $deadline['late'], 'positions' => $references, 'files' => \count($files)], $context);
        if ($comment !== null) {
            $this->insertComment($complaintId, 'internal', $comment, $actor);
        }
        if ($this->notifier !== null) {
            $row = $this->row($complaintId);
            $this->notifier->tasks($row, ComplaintRules::CREATE, ComplaintRules::SUBMITTED);
            $this->notifier->created($row, $this->positions($complaintId), $context);
        }

        return $complaintId;
    }

    /**
     * Kundenservice ändert Angaben (5.7.12 `update`); Protokoll alt → neu, Frist neu bei `receivedAt`/`problemType`.
     *
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $actor
     */
    public function update(string $complaintId, array $payload, array $actor, Context $context): void
    {
        $c = $this->row($complaintId);
        if ($c['state'] === ComplaintRules::RESOLVED) {
            throw new \DomainException('Erledigte Reklamationen erst wieder öffnen.');
        }
        $set = [];
        $changes = [];
        if (\array_key_exists('problemType', $payload)) {
            $set['problem_type'] = (string) ComplaintRules::key($payload['problemType'], ComplaintRules::PROBLEM_TYPES, 'problemType');
        }
        if (\array_key_exists('description', $payload)) {
            $set['description'] = (string) ComplaintRules::text($payload['description'], 'description');
        }
        if (\array_key_exists('receivedAt', $payload)) {
            $set['received_at'] = $payload['receivedAt'] === null ? null : ComplaintRules::date($payload['receivedAt'])->format('Y-m-d');
        }
        if (\array_key_exists('visibleToCustomer', $payload)) {
            $set['visible_to_customer'] = $payload['visibleToCustomer'] ? 1 : 0;
        }
        if (\array_key_exists('proposal', $payload)) {
            [$net, $gross] = $this->linesTotal($complaintId);
            $proposal = $this->proposal($payload['proposal'], $net, $gross, true);
            $set['proposal_type'] = $proposal['type'];
            $set['proposal_amount_net'] = $proposal['amounts']['net'] ?? null;
            $set['proposal_amount_gross'] = $proposal['amounts']['gross'] ?? null;
            $set['proposal_percent'] = $proposal['percent'];
        }
        if (isset($set['problem_type']) || \array_key_exists('received_at', $set)) {
            $received = \array_key_exists('received_at', $set) ? $set['received_at'] : $c['received_at'];
            $deadline = $received !== null
                ? $this->deadline($set['problem_type'] ?? (string) $c['problem_type'], (string) $received, new \DateTimeImmutable((string) $c['submitted_at']))
                : ['until' => null, 'late' => false];
            $set['deadline_at'] = $deadline['until'];
            $set['late'] = $deadline['late'] ? 1 : 0;
        }
        foreach ($set as $column => $value) {
            $old = $c[$column];
            if ((string) $old !== (string) $value) {
                $changes[$column] = ['from' => $old, 'to' => $value];
            }
        }
        if ($changes === []) {
            return;
        }
        $reason = ComplaintRules::text($payload['reason'] ?? null, 'reason', false, ComplaintRules::MAX_REASON);
        $this->connection->update('ld_ordo_complaint', $set + ['updated_at' => self::now()], ['id' => Uuid::fromHexToBytes($complaintId)]);
        $text = [];
        foreach ($changes as $column => $change) {
            $text[] = $column === 'description' ? 'Beschreibung geändert' : \sprintf('%s: %s → %s', $column, $change['from'] ?? '–', $change['to'] ?? '–');
        }
        $this->orderFileService->log(Uuid::fromBytesToHex((string) $c['ordo_order_id']), 'complaint_updated', \sprintf(
            '%s: %s%s',
            $c['number'],
            implode('; ', $text),
            $reason !== null ? ' – ' . $reason : '',
        ), ['complaintId' => $complaintId, 'changes' => $changes, 'reason' => $reason], $context);
        // auf Transportschaden geändert → Vectura (5.7.8)
        if (($changes['problem_type']['to'] ?? null) === 'transport_damage') {
            $this->notifier?->transportDamage($this->row($complaintId), $this->positions($complaintId), $context);
        }
    }

    /**
     * Kommentar (5.7.5) mit optionalen Dateien.
     *
     * @param array<string, mixed> $actor
     * @param list<mixed>          $uploadIds
     *
     * @return array<string, mixed> Kommentar
     */
    public function comment(string $complaintId, string $visibility, mixed $message, array $uploadIds, array $actor): array
    {
        $this->row($complaintId);
        ComplaintRules::key($visibility, ComplaintRules::VISIBILITIES, 'visibility');
        $text = (string) ComplaintRules::text($message, 'message');
        $files = $this->uploads->claimable($uploadIds, (string) $actor['owner']);
        ComplaintRules::assertFileCount(\count($files), $this->mediaCount($complaintId), false);
        $commentId = $this->insertComment($complaintId, $visibility, $text, $actor);
        $this->insertMedia($complaintId, $files, ($actor['type'] ?? null) === 'customer' ? 'customer' : 'staff', $commentId, self::now());
        $this->uploads->markUsed(array_column($files, 'uploadId'));

        foreach ($this->comments($complaintId, false) as $comment) {
            if ($comment['id'] === $commentId) {
                return $comment;
            }
        }

        return ['id' => $commentId];
    }

    /**
     * Dateien nachreichen (Kundenservice, 5.7.12 `media`).
     *
     * @param list<mixed>          $uploadIds
     * @param array<string, mixed> $actor
     */
    public function addMedia(string $complaintId, array $uploadIds, array $actor, Context $context): void
    {
        $c = $this->row($complaintId);
        $files = $this->uploads->claimable($uploadIds, (string) $actor['owner']);
        if ($files === []) {
            throw new \InvalidArgumentException('Bitte mindestens eine Datei angeben.');
        }
        ComplaintRules::assertFileCount(\count($files), $this->mediaCount($complaintId), false);
        $this->insertMedia($complaintId, $files, ($actor['type'] ?? null) === 'customer' ? 'customer' : 'staff', null, self::now());
        $this->uploads->markUsed(array_column($files, 'uploadId'));
        $this->orderFileService->log(Uuid::fromBytesToHex((string) $c['ordo_order_id']), 'complaint_media_added', \sprintf('%s: %d Datei(en) ergänzt', $c['number'], \count($files)), [
            'complaintId' => $complaintId, 'files' => array_column($files, 'fileName'),
        ], $context);
    }

    // ------------------------------------------------------------------ Statuswechsel

    /** Prüfen beginnen (`review`); mit Lieferanten-Position ohne Mängelrüge nur mit Grund. */
    public function review(string $complaintId, ?string $reason, array $actor, Context $context): void
    {
        $this->move($complaintId, ComplaintRules::REVIEW, $reason, $actor, $context, 'review');
    }

    /** Rückfrage an den Kunden (Nachricht Pflicht, als Kommentar für den Kunden). */
    public function requestInfo(string $complaintId, mixed $message, array $actor, Context $context): void
    {
        $text = (string) ComplaintRules::text($message, 'message');
        $this->move($complaintId, ComplaintRules::REQUEST_INFO, $text, $actor, $context, 'request-info');
        $this->insertComment($complaintId, 'customer', $text, $actor);
        $this->notifier?->infoRequested($this->row($complaintId), $this->positions($complaintId), $text, $context);
    }

    /** Ohne Antwort des Kunden weiter prüfen. */
    public function resume(string $complaintId, ?string $reason, array $actor, Context $context): void
    {
        $this->move($complaintId, ComplaintRules::RESUME, $reason, $actor, $context, 'resume');
    }

    /** Von Hand abschließen (Grund Pflicht, `closeReason`). */
    public function resolve(string $complaintId, ?string $reason, array $actor, Context $context): void
    {
        $this->move($complaintId, ComplaintRules::RESOLVE, $reason, $actor, $context, 'resolve', ['close_reason' => $reason !== null ? mb_substr(trim($reason), 0, 500) : null]);
    }

    /** Wieder öffnen; `resolvedAt` zurück, die Entscheidung bleibt bis zur neuen stehen. */
    public function reopen(string $complaintId, ?string $reason, array $actor, Context $context): void
    {
        $this->move($complaintId, ComplaintRules::REOPEN, $reason, $actor, $context, 'reopen', ['resolved_at' => null, 'close_reason' => null]);
    }

    /**
     * Entscheiden (5.7.12 `decide`). `rejected` schließt sofort (beide Zeitpunkte gespeichert). Ausführung und Kundenmail
     * (`ordo.complaint.decided`) übernimmt ComplaintExecutionService::decide().
     *
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $actor
     */
    public function decide(string $complaintId, array $payload, array $actor, Context $context): void
    {
        $resolution = (string) ComplaintRules::key($payload['resolution'] ?? null, ComplaintRules::RESOLUTIONS, 'resolution');
        $reason = ComplaintRules::text($payload['reason'] ?? null, 'reason');
        [$net, $gross] = $this->linesTotal($complaintId);
        $amounts = ComplaintRules::amounts($payload['amountNet'] ?? null, $payload['amountGross'] ?? null, $net, $gross);
        $value = ComplaintRules::valueFor($resolution, $amounts, $payload['percent'] ?? null, $gross);
        $message = ComplaintRules::text($payload['messageToCustomer'] ?? null, 'messageToCustomer', false);
        if (isset($payload['dueDate']) && $payload['dueDate'] !== null) {
            ComplaintRules::date($payload['dueDate']);
        }
        $userId = $actor['userId'] ?? null;
        $this->move($complaintId, ComplaintRules::DECIDE, $reason, $actor, $context, 'decide', [
            'resolution' => $resolution,
            'decision_reason' => $reason,
            'decision_amount_net' => $value['amounts']['net'] ?? null,
            'decision_amount_gross' => $value['amounts']['gross'] ?? null,
            'decision_percent' => $value['percent'],
            'decided_by_user_id' => \is_string($userId) ? Uuid::fromHexToBytes($userId) : null,
        ], ' (' . $this->label($resolution, 'de-DE') . ')');
        if ($message !== null) {
            $this->insertComment($complaintId, 'customer', $message, $actor);
        }
        if ($resolution === 'rejected') {
            $this->move($complaintId, ComplaintRules::FINISH, $reason, ['type' => 'automatic'] + $actor, $context, 'decide');
        }
    }

    /**
     * Mängelrüge an einen Lieferanten vermerken (`mode: manual`; `send` über LieferLotse folgt in ComplaintSupplierService).
     *
     * @param array<string, mixed> $notice zusätzliche Angaben (recipients, subject …)
     * @param array<string, mixed> $actor
     */
    public function supplierNotified(string $complaintId, string $supplierId, string $mode, ?string $note, array $notice, array $actor, Context $context): void
    {
        $c = $this->row($complaintId);
        $supplierId = strtolower($supplierId);
        $positions = $this->positions($complaintId);
        if (!\in_array($supplierId, array_column(array_filter($positions, static fn (array $p) => $p['target'] === 'supplier'), 'supplierId'), true)) {
            throw new \InvalidArgumentException('Lieferant hat keine Position in dieser Reklamation.');
        }
        $notices = $this->json($c['supplier_notices']) ?? [];
        $notices[$supplierId] = array_merge($notices[$supplierId] ?? [], [
            'supplierId' => $supplierId, 'mode' => $mode, 'sentAt' => (new \DateTimeImmutable())->format(\DATE_ATOM),
            'userId' => $actor['userId'] ?? null, 'note' => $note,
        ], $notice);
        $state = (string) $c['state'];
        $extra = ['supplier_notices' => json_encode($notices, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE)];
        if ($state === ComplaintRules::SUBMITTED) {
            $this->move($complaintId, ComplaintRules::NOTIFY_SUPPLIER, $note, $actor, $context, 'notify-supplier', $extra, null, ['supplierPositions' => true]);
        } elseif (\in_array($state, [ComplaintRules::SUPPLIER_NOTIFIED, ComplaintRules::SUPPLIER_DECIDED], true)) {
            $this->connection->update('ld_ordo_complaint', $extra + ['updated_at' => self::now()], ['id' => Uuid::fromHexToBytes($complaintId)]);
        } else {
            throw new \DomainException(\sprintf('Mängelrüge im Status „%s“ nicht möglich.', $state));
        }
        $this->orderFileService->log(Uuid::fromBytesToHex((string) $c['ordo_order_id']), 'complaint_supplier_notified', \sprintf(
            '%s: Mängelrüge %s%s',
            $c['number'],
            $mode === 'manual' ? 'von Hand gemeldet' : 'gesendet',
            $note !== null ? ' – ' . $note : '',
        ), ['complaintId' => $complaintId, 'supplierId' => $supplierId, 'mode' => $mode] + $notice, $context);
    }

    /**
     * Antwort des Lieferanten eintragen (`supplier-decision`).
     *
     * @param array<string, mixed> $payload {supplierId, result, text, supplierReference?}
     * @param array<string, mixed> $actor
     */
    public function supplierDecision(string $complaintId, array $payload, array $actor, Context $context): void
    {
        $c = $this->row($complaintId);
        $supplierId = \is_string($payload['supplierId'] ?? null) ? strtolower($payload['supplierId']) : '';
        $result = (string) ComplaintRules::key($payload['result'] ?? null, ComplaintRules::SUPPLIER_RESULTS, 'result');
        $text = (string) ComplaintRules::text($payload['text'] ?? null, 'text');
        $reference = ComplaintRules::text($payload['supplierReference'] ?? null, 'supplierReference', false, 128);
        $notices = $this->json($c['supplier_notices']) ?? [];
        if (!isset($notices[$supplierId])) {
            throw new \InvalidArgumentException('Für diesen Lieferanten ist keine Mängelrüge vermerkt.');
        }
        $notices[$supplierId] = array_merge($notices[$supplierId], [
            'result' => $result, 'text' => $text, 'decidedAt' => (new \DateTimeImmutable())->format(\DATE_ATOM), 'supplierReference' => $reference,
            'decidedByUserId' => $actor['userId'] ?? null,
        ]);
        $suppliers = array_column(array_filter($this->positions($complaintId), static fn (array $p) => $p['target'] === 'supplier'), 'supplierId');
        $this->move($complaintId, ComplaintRules::SUPPLIER_DECISION, $text, $actor, $context, 'supplier-decision', [
            'supplier_notices' => json_encode($notices, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE),
        ], ' (' . $result . ')', ['allSuppliersAnswered' => ComplaintRules::suppliersDone($suppliers, $notices, 'decidedAt')]);
        $this->orderFileService->log(Uuid::fromBytesToHex((string) $c['ordo_order_id']), 'complaint_supplier_decided', \sprintf(
            '%s: Antwort des Lieferanten eingetragen (%s)%s – %s',
            $c['number'],
            $result,
            $reference !== null ? ', Nr. ' . $reference : '',
            mb_substr($text, 0, 300),
        ), ['complaintId' => $complaintId, 'supplierId' => $supplierId, 'result' => $result, 'supplierReference' => $reference], $context);
    }

    /** Sprache des Context als Locale (z. B. de-DE) für Anzeigenamen. */
    public function locale(Context $context): string
    {
        try {
            $code = $this->connection->fetchOne(
                'SELECT l.`code` FROM `language` lang JOIN `locale` l ON l.`id` = lang.`locale_id` WHERE lang.`id` = :id',
                ['id' => Uuid::fromHexToBytes($context->getLanguageId())]
            );
        } catch (\Throwable) {
            $code = false;
        }

        return \is_string($code) ? $code : 'de-DE';
    }

    /**
     * Statuswechsel mit Historie, Zeitpunkt des ersten Erreichens, `stateChangedAt` und Protokoll.
     *
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $set   weitere Spalten
     * @param array<string, mixed> $facts für ComplaintRules::next()
     *
     * @return string neuer Status
     */
    public function move(string $complaintId, string $action, ?string $reason, array $actor, Context $context, string $source, array $set = [], ?string $suffix = null, array $facts = []): string
    {
        $c = $this->row($complaintId);
        $positions = $this->positions($complaintId);
        $from = (string) $c['state'];
        $to = ComplaintRules::next($from, $action, $facts + [
            'supplierPositions' => \in_array('supplier', array_column($positions, 'target'), true),
            'reason' => $reason,
            'resolution' => $set['resolution'] ?? $c['resolution'],
        ]);
        $reason = $reason !== null && trim($reason) !== '' ? mb_substr(trim($reason), 0, ComplaintRules::MAX_TEXT) : null;
        $now = self::now();
        if ($to !== $from) {
            $set['state'] = $to;
            $set['state_changed_at'] = $now;
            $field = ComplaintRules::TIMESTAMPS[$to] ?? null;
            if ($field !== null && ($c[self::DATE_FIELDS[$field]] === null || \array_key_exists(self::DATE_FIELDS[$field], $set))) {
                $set[self::DATE_FIELDS[$field]] = $set[self::DATE_FIELDS[$field]] ?? $now;
            }
        }
        $this->connection->transactional(function () use ($complaintId, $set, $from, $to, $actor, $reason, $source, $now): void {
            $this->connection->update('ld_ordo_complaint', $set + ['updated_at' => $now], ['id' => Uuid::fromHexToBytes($complaintId)]);
            if ($to !== $from) {
                $this->insertHistory($complaintId, $from, $to, $actor, $reason, $source, $now);
            }
        });
        if ($to !== $from) {
            $this->orderFileService->log(Uuid::fromBytesToHex((string) $c['ordo_order_id']), 'complaint_state_changed', \sprintf(
                '%s: %s → %s%s%s',
                $c['number'],
                self::STATE_LABELS[$from] ?? $from,
                self::STATE_LABELS[$to] ?? $to,
                $suffix ?? '',
                $reason !== null ? ' – ' . $reason : '',
            ), ['complaintId' => $complaintId, 'number' => $c['number'], 'from' => $from, 'to' => $to, 'action' => $action, 'source' => $source,
                'actorType' => $actor['type'] ?? 'staff', 'reason' => $reason], $context);
        }
        if ($this->notifier !== null) {
            $after = $this->row($complaintId);
            $this->notifier->tasks($after, $action, $to);
            if ($to !== $from) {
                $this->notifier->stateChanged($after, $positions, $from, $to, $reason, $context);
            }
        }

        return $to;
    }

    // ------------------------------------------------------------------ intern

    /** @return array<string, mixed> */
    public function row(string $complaintId): array
    {
        $complaintId = strtolower($complaintId);
        if (!Uuid::isValid($complaintId)) {
            throw new \OutOfBoundsException('Reklamation nicht gefunden');
        }
        $row = $this->connection->fetchAssociative(
            'SELECT c.*, o.`order_number` FROM `ld_ordo_complaint` c
             LEFT JOIN `order` o ON o.`id` = c.`order_id` AND o.`version_id` = c.`order_version_id`
             WHERE c.`id` = :id',
            ['id' => Uuid::fromHexToBytes(strtolower($complaintId))]
        );
        if ($row === false) {
            throw new \OutOfBoundsException('Reklamation nicht gefunden');
        }

        return $row;
    }

    /** @return list<array<string, mixed>> */
    public function positions(string $complaintId): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT * FROM `ld_ordo_complaint_position` WHERE `complaint_id` = :id ORDER BY `position_index`, `reference`',
            ['id' => Uuid::fromHexToBytes(strtolower($complaintId))]
        );

        return array_map(fn (array $r): array => [
            'id' => Uuid::fromBytesToHex((string) $r['id']),
            'positionId' => Uuid::fromBytesToHex((string) $r['position_id']),
            'orderLineItemId' => Uuid::fromBytesToHex((string) $r['order_line_item_id']),
            'reference' => $r['reference'],
            'counter' => (int) $r['counter'],
            'positionNumber' => $r['position_number'],
            'positionIndex' => $r['position_index'] !== null ? (int) $r['position_index'] : null,
            'label' => $r['label'],
            'quantity' => (int) $r['quantity'],
            'target' => $r['target'],
            'supplierId' => self::hex($r['supplier_id']),
            'shipmentIds' => $this->json($r['shipment_ids']) ?? [],
            'replacement' => $this->json($r['replacement']),
            'lineTotalNet' => self::float($r['line_total_net']),
            'lineTotalGross' => self::float($r['line_total_gross']),
        ], $rows);
    }

    /** @return list<array<string, mixed>> */
    public function media(string $complaintId, bool $customerOnly): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT m.*, cm.`visibility` FROM `ld_ordo_complaint_media` m
             LEFT JOIN `ld_ordo_complaint_comment` cm ON cm.`id` = m.`comment_id`
             WHERE m.`complaint_id` = :id ORDER BY m.`uploaded_at`',
            ['id' => Uuid::fromHexToBytes(strtolower($complaintId))]
        );
        $result = [];
        foreach ($rows as $r) {
            if ($customerOnly && $r['visibility'] === 'internal') {
                continue;
            }
            $result[] = [
                'id' => Uuid::fromBytesToHex((string) $r['media_id']), 'fileName' => $r['file_name'], 'mimeType' => $r['mime_type'],
                'size' => (int) $r['size'], 'source' => $r['source'], 'commentId' => self::hex($r['comment_id']), 'uploadedAt' => $r['uploaded_at'],
            ];
        }

        return $result;
    }

    /** @return list<array<string, mixed>> */
    public function comments(string $complaintId, bool $customerOnly): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT * FROM `ld_ordo_complaint_comment` WHERE `complaint_id` = :id' . ($customerOnly ? ' AND `visibility` = \'customer\'' : '') . ' ORDER BY `created_at`',
            ['id' => Uuid::fromHexToBytes(strtolower($complaintId))]
        );

        return array_map(static fn (array $r): array => [
            'id' => Uuid::fromBytesToHex((string) $r['id']),
            'visibility' => $r['visibility'],
            'authorType' => $r['author_type'],
            // dem Kunden nie einen Mitarbeiternamen zeigen (5.7.5)
            'authorName' => $customerOnly && $r['author_type'] !== 'customer' ? 'Lohndruckerei' : $r['author_name'],
            'authorUserId' => $customerOnly ? null : self::hex($r['author_user_id']),
            'authorCustomerId' => self::hex($r['author_customer_id']),
            'message' => $r['message'],
            'createdAt' => $r['created_at'],
        ], $rows);
    }

    /** @return list<array<string, mixed>> */
    public function history(string $complaintId): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT * FROM `ld_ordo_complaint_history` WHERE `complaint_id` = :id ORDER BY `at`, `created_at`',
            ['id' => Uuid::fromHexToBytes(strtolower($complaintId))]
        );

        return array_map(static fn (array $r): array => [
            'fromState' => $r['from_state'], 'toState' => $r['to_state'], 'at' => $r['at'], 'userId' => self::hex($r['user_id']),
            'userName' => $r['user_name'], 'actorType' => $r['actor_type'], 'reason' => $r['reason'], 'source' => $r['source'],
        ], $rows);
    }

    /** Anzeigename eines Schlüssels; unbekannt = der Schlüssel selbst. */
    public function label(string $key, string $locale): string
    {
        return self::LABELS[str_starts_with(strtolower($locale), 'de') ? 'de' : 'en'][$key] ?? $key;
    }

    /** @return list<array{key: string, label: string}> */
    public function keyLabels(array $keys, string $locale): array
    {
        return array_map(fn (string $key): array => ['key' => $key, 'label' => $this->label($key, $locale)], $keys);
    }

    /**
     * Positionen einer Akte mit Menge, Werten und schon offen reklamierter Menge.
     *
     * @return list<array<string, mixed>>
     */
    public function orderPositions(string $ordoOrderId): array
    {
        $ordoOrderId = strtolower($ordoOrderId);
        if (!Uuid::isValid($ordoOrderId)) {
            throw new \OutOfBoundsException('Akte nicht gefunden');
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(p.`id`)) AS `positionId`, LOWER(HEX(p.`order_line_item_id`)) AS `orderLineItemId`, p.`target`,
                    LOWER(HEX(p.`supplier_id`)) AS `supplierId`, li.`label`, li.`quantity`, li.`price`, o.`tax_status` AS `taxStatus`,
                    (SELECT COALESCE(SUM(cp.`quantity`), 0) FROM `ld_ordo_complaint_position` cp
                       JOIN `ld_ordo_complaint` c ON c.`id` = cp.`complaint_id` AND c.`state` != :resolved
                      WHERE cp.`position_id` = p.`id`) AS `complained`,
                    s.`technical_name` AS `state`, st.`technical_name` AS `stage`, st.`area` AS `stageArea`
             FROM `ld_ordo_position` p
             LEFT JOIN `state_machine_state` s ON s.`id` = p.`state_id`
             LEFT JOIN `ld_ordo_stage` st ON st.`id` = p.`stage_id`
             JOIN `order_line_item` li ON li.`id` = p.`order_line_item_id` AND li.`version_id` = :live
             JOIN `order` o ON o.`id` = li.`order_id` AND o.`version_id` = :live
             WHERE p.`ordo_order_id` = :ordo',
            ['ordo' => Uuid::fromHexToBytes(strtolower($ordoOrderId)), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION), 'resolved' => ComplaintRules::RESOLVED]
        );
        $numbers = $this->positionNumber->forPositions(array_column($rows, 'positionId'));
        $result = [];
        foreach ($rows as $r) {
            $price = $this->json($r['price']) ?? [];
            $total = (float) ($price['totalPrice'] ?? 0);
            $tax = array_sum(array_map(static fn ($t) => (float) ($t['tax'] ?? 0), $price['calculatedTaxes'] ?? []));
            $gross = $r['taxStatus'] === 'gross' ? $total : $total + $tax;
            $net = $r['taxStatus'] === 'gross' ? $total - $tax : $total;
            $number = $numbers[$r['positionId']] ?? null;
            $result[] = [
                'positionId' => $r['positionId'], 'orderLineItemId' => $r['orderLineItemId'], 'target' => $r['target'],
                'supplierId' => $r['supplierId'], 'label' => $r['label'], 'quantity' => (int) $r['quantity'],
                'complained' => (int) $r['complained'], 'totalNet' => round($net, 2), 'totalGross' => round($gross, 2),
                'positionNumber' => $number['positionNumber'] ?? null, 'positionIndex' => $number['positionIndex'] ?? null,
                'state' => $r['state'] !== null ? (string) $r['state'] : null,
                'notComplainableReason' => ComplaintRules::notComplainableReason(
                    $r['state'] !== null ? (string) $r['state'] : null, $r['stage'] !== null ? (string) $r['stage'] : null,
                    $r['stageArea'] !== null ? (string) $r['stageArea'] : null, (int) $r['quantity'], (int) $r['complained']
                ),
            ];
        }
        usort($result, static fn (array $a, array $b): int => ($a['positionIndex'] ?? \PHP_INT_MAX) <=> ($b['positionIndex'] ?? \PHP_INT_MAX));

        return $result;
    }

    /** @param array<string, mixed> $actor */
    public function insertComment(string $complaintId, string $visibility, string $message, array $actor): string
    {
        $id = Uuid::randomHex();
        $type = $actor['type'] ?? 'staff';
        $this->connection->insert('ld_ordo_complaint_comment', [
            'id' => Uuid::fromHexToBytes($id),
            'complaint_id' => Uuid::fromHexToBytes(strtolower($complaintId)),
            'visibility' => $visibility,
            'author_type' => $type === 'automatic' ? 'system' : $type,
            'author_user_id' => isset($actor['userId']) ? Uuid::fromHexToBytes((string) $actor['userId']) : null,
            'author_customer_id' => isset($actor['customerId']) ? Uuid::fromHexToBytes((string) $actor['customerId']) : null,
            'author_name' => isset($actor['name']) ? mb_substr((string) $actor['name'], 0, 255) : null,
            'message' => mb_substr($message, 0, ComplaintRules::MAX_TEXT),
            'created_at' => self::now(),
        ]);

        return $id;
    }

    /** @return array{0: float, 1: float} Netto und Brutto der reklamierten Mengen */
    private function linesTotal(string $complaintId): array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT COALESCE(SUM(`line_total_net`), 0) AS `net`, COALESCE(SUM(`line_total_gross`), 0) AS `gross` FROM `ld_ordo_complaint_position` WHERE `complaint_id` = :id',
            ['id' => Uuid::fromHexToBytes(strtolower($complaintId))]
        );

        return [(float) ($row['net'] ?? 0), (float) ($row['gross'] ?? 0)];
    }

    /**
     * @return array{type: ?string, amounts: ?array{net: float, gross: float}, percent: ?float}
     */
    private function proposal(mixed $proposal, float $net, float $gross, bool $staff): array
    {
        if ($proposal === null || $proposal === []) {
            return ['type' => null, 'amounts' => null, 'percent' => null];
        }
        if (!\is_array($proposal)) {
            throw new \InvalidArgumentException('Feld „proposal“ muss ein Objekt sein.');
        }
        $type = (string) ComplaintRules::key($proposal['type'] ?? null, ComplaintRules::PROPOSAL_TYPES, 'proposal.type');
        // Kunden geben netto ein (B2B), der Kundenservice netto oder brutto
        $amounts = ComplaintRules::amounts($proposal['amountNet'] ?? null, $staff ? ($proposal['amountGross'] ?? null) : null, $net, $gross);
        $value = ComplaintRules::valueFor($type, $amounts, $proposal['percent'] ?? null, $gross);

        return ['type' => $type] + $value;
    }

    /** @return array{orderId: string, currencyId: ?string, currencyIsoCode: ?string} */
    private function order(string $ordoOrderId): array
    {
        $ordoOrderId = strtolower($ordoOrderId);
        if (!Uuid::isValid($ordoOrderId)) {
            throw new \OutOfBoundsException('Akte nicht gefunden');
        }
        $row = $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(oo.`order_id`)) AS `orderId`, LOWER(HEX(o.`currency_id`)) AS `currencyId`, cur.`iso_code` AS `iso`
             FROM `ld_ordo_order` oo
             LEFT JOIN `order` o ON o.`id` = oo.`order_id` AND o.`version_id` = :live
             LEFT JOIN `currency` cur ON cur.`id` = o.`currency_id`
             WHERE oo.`id` = :id',
            ['id' => Uuid::fromHexToBytes(strtolower($ordoOrderId)), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)]
        );
        if ($row === false) {
            throw new \OutOfBoundsException('Akte nicht gefunden');
        }

        return ['orderId' => (string) $row['orderId'], 'currencyId' => $row['currencyId'], 'currencyIsoCode' => $row['iso']];
    }

    /**
     * @param list<array{mediaId: string, fileName: string, mimeType: string, size: int}> $files
     */
    private function insertMedia(string $complaintId, array $files, string $source, ?string $commentId, string $stamp): void
    {
        foreach ($files as $file) {
            $this->connection->insert('ld_ordo_complaint_media', [
                'id' => Uuid::randomBytes(),
                'complaint_id' => Uuid::fromHexToBytes(strtolower($complaintId)),
                'media_id' => Uuid::fromHexToBytes($file['mediaId']),
                'comment_id' => $commentId !== null ? Uuid::fromHexToBytes($commentId) : null,
                'source' => $source,
                'file_name' => mb_substr($file['fileName'], 0, 255),
                'mime_type' => $file['mimeType'],
                'size' => $file['size'],
                'uploaded_at' => $stamp,
                'created_at' => $stamp,
            ]);
        }
    }

    /** @param array<string, mixed> $actor */
    private function insertHistory(string $complaintId, ?string $from, string $to, array $actor, ?string $reason, string $source, string $stamp): void
    {
        $this->connection->insert('ld_ordo_complaint_history', [
            'id' => Uuid::randomBytes(),
            'complaint_id' => Uuid::fromHexToBytes(strtolower($complaintId)),
            'from_state' => $from,
            'to_state' => $to,
            'at' => $stamp,
            'user_id' => isset($actor['userId']) ? Uuid::fromHexToBytes((string) $actor['userId']) : null,
            'user_name' => isset($actor['name']) ? mb_substr((string) $actor['name'], 0, 255) : null,
            'actor_type' => \in_array($actor['type'] ?? null, ['staff', 'customer', 'automatic'], true) ? $actor['type'] : 'staff',
            'reason' => $reason,
            'source' => mb_substr($source, 0, 80),
            'created_at' => $stamp,
        ]);
    }

    private function mediaCount(string $complaintId): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM `ld_ordo_complaint_media` WHERE `complaint_id` = :id', ['id' => Uuid::fromHexToBytes(strtolower($complaintId))]);
    }

    /**
     * @param array<string, mixed>       $c
     * @param list<array<string, mixed>> $positions
     *
     * @return array<string, mixed>
     */
    private function facts(array $c, array $positions, array $notices): array
    {
        $suppliers = array_column(array_filter($positions, static fn (array $p) => $p['target'] === 'supplier'), 'supplierId');
        $settlement = $this->json($c['settlement']);

        return [
            'supplierPositions' => $suppliers !== [],
            'allSuppliersNotified' => ComplaintRules::suppliersDone($suppliers, $notices, 'sentAt'),
            'resolution' => $c['resolution'],
            'settled' => \is_array($settlement) && ($settlement['documentId'] ?? $settlement['documentNumber'] ?? null) !== null,
            'replacementRequested' => \count(array_filter($positions, static fn (array $p) => $p['replacement'] !== null && ($p['replacement']['cancelledAt'] ?? null) === null)) > 0,
        ];
    }

    private function days(string $key, int $default): int
    {
        $value = $this->systemConfig->get($key);

        return \is_int($value) || (\is_string($value) && ctype_digit($value)) ? max(0, (int) $value) : $default;
    }

    private function json(mixed $value): ?array
    {
        if (!\is_string($value) || $value === '') {
            return null;
        }
        $decoded = json_decode($value, true);

        return \is_array($decoded) ? $decoded : null;
    }

    private static function hex(mixed $bytes): ?string
    {
        return \is_string($bytes) && \strlen($bytes) === 16 ? Uuid::fromBytesToHex($bytes) : null;
    }

    private static function float(mixed $value): ?float
    {
        return $value === null ? null : round((float) $value, 2);
    }

    private static function now(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(Defaults::STORAGE_DATE_TIME_FORMAT);
    }
}
