<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Service6;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Event\ReturnApprovedEvent;
use Lohndruckerei\Ordo\Event\ReturnCreatedEvent;
use Lohndruckerei\Ordo\Event\ReturnDecidedEvent;
use Lohndruckerei\Ordo\Event\ReturnFlowEvent;
use Lohndruckerei\Ordo\Event\ReturnLabelSentEvent;
use Lohndruckerei\Ordo\Event\ReturnReceivedEvent;
use Lohndruckerei\Ordo\Event\ReturnResolvedEvent;
use Lohndruckerei\Ordo\Migration\Migration1795003500Return;
use Lohndruckerei\Ordo\Service\ComplaintExecutionRules;
use Lohndruckerei\Ordo\Service\ComplaintRules;
use Lohndruckerei\Ordo\Service\OrderFileService;
use Lohndruckerei\Ordo\Service\OrderContext;
use Lohndruckerei\Ordo\Service\PositionNumber;
use Lohndruckerei\Ordo\Service\PositionState;
use Lohndruckerei\Ordo\Service\TaskRules;
use Lohndruckerei\Ordo\Service\TaskService;
use Psr\Log\LoggerInterface;
use Shopware\Core\Content\Flow\Dispatching\Action\SendMailAction;
use Shopware\Core\Content\Media\MediaService;
use Shopware\Core\Content\MailTemplate\Subscriber\MailSendSubscriberConfig;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\NumberRange\ValueGenerator\NumberRangeValueGeneratorInterface;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Retouren (E14, Vertrag 1.26, 5.17.5): Vorgang an der Akte. Rücksendeschein und Eingang über Vectura (lose,
 * `vectura.return_label`, Ereignisse `vectura.return.*`), Erstattung über Pecunia `settle()` mit `caseType` `return`
 * (lose). Ohne Partner läuft alles von Hand über Aufgaben. Jede Änderung steht im Verlauf der Retoure und im Protokoll.
 */
class ReturnService
{
    public const CONFIG = 'LdOrdo.config.';
    public const LABEL_MAX_SIZE = 5 * 1024 * 1024;

    public function __construct(
        private readonly Connection $connection,
        private readonly NumberRangeValueGeneratorInterface $numberRange,
        private readonly SystemConfigService $config,
        private readonly OrderFileService $orderFiles,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly LoggerInterface $logger,
        private readonly ?TaskService $tasks = null,
        private readonly ?MediaService $mediaService = null,
        /** Vectura `vectura.return_label` (lose) */
        private readonly ?object $vecturaLabel = null,
        /** Pecunia `ComplaintSettlementService` (lose) */
        private readonly ?object $settlement = null,
    ) {
    }

    /**
     * @param array<string, mixed> $filter state (open = alle offenen), term, page, limit
     *
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function list(array $filter): array
    {
        $where = ['1 = 1'];
        $params = ['live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)];
        $state = \is_string($filter['state'] ?? null) ? $filter['state'] : '';
        if ($state === 'open') {
            $where[] = "r.`state` IN ('" . implode("', '", ReturnRules::OPEN_STATES) . "')";
        } elseif (\in_array($state, ReturnRules::STATES, true)) {
            $where[] = 'r.`state` = :state';
            $params['state'] = $state;
        }
        $term = \is_string($filter['term'] ?? null) ? trim($filter['term']) : '';
        if ($term !== '') {
            $where[] = "(r.`number` LIKE :term OR o.`order_number` LIKE :term OR CONCAT(oc.`first_name`, ' ', oc.`last_name`) LIKE :term OR oc.`company` LIKE :term)";
            $params['term'] = '%' . addcslashes($term, '%_\\') . '%';
        }
        $limit = max(1, min(200, (int) ($filter['limit'] ?? 50)));
        $page = max(1, (int) ($filter['page'] ?? 1));
        $from = 'FROM `ld_ordo_return` r
            LEFT JOIN `order` o ON o.`id` = r.`order_id` AND o.`version_id` = :live
            LEFT JOIN `order_customer` oc ON oc.`order_id` = o.`id` AND oc.`order_version_id` = o.`version_id`
            WHERE ' . implode(' AND ', $where);
        $total = (int) $this->connection->fetchOne('SELECT COUNT(*) ' . $from, $params);
        $order = "FIELD(r.`state`, 'received', 'requested', 'decided', 'approved', 'label_sent', 'resolved', 'rejected', 'cancelled'), r.`created_at`";
        $rows = $this->connection->fetchAllAssociative('SELECT ' . self::COLUMNS . ' ' . $from . ' ORDER BY ' . $order . ' LIMIT ' . $limit . ' OFFSET ' . (($page - 1) * $limit), $params);

        return ['items' => array_map(fn (array $r): array => $this->item($r), $rows), 'total' => $total];
    }

    /** @return array<string, mixed> */
    public function detail(string $id): array
    {
        $row = $this->row($id);
        $item = $this->item($row);
        $history = json_decode((string) ($row['history'] ?? '[]'), true);
        $item['history'] = \is_array($history) ? array_reverse($history) : [];
        $item['vectura'] = $this->vecturaLabel !== null && method_exists($this->vecturaLabel, 'create');
        $item['pecunia'] = $this->settlement !== null && method_exists($this->settlement, 'settle');
        $item['replacementConflicts'] = ReturnRules::replacementConflicts($item['positions'], $this->replaced($row));

        return $item;
    }

    /** @return list<array<string, mixed>> Retouren der Akte */
    public function forOrder(string $ordoOrderId): array
    {
        if (!Uuid::isValid($ordoOrderId)) {
            throw new \OutOfBoundsException('Akte nicht gefunden.');
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT ' . self::COLUMNS . ' FROM `ld_ordo_return` r
             LEFT JOIN `order` o ON o.`id` = r.`order_id` AND o.`version_id` = :live
             LEFT JOIN `order_customer` oc ON oc.`order_id` = o.`id` AND oc.`order_version_id` = o.`version_id`
             WHERE r.`ordo_order_id` = :id ORDER BY r.`created_at` DESC',
            ['id' => Uuid::fromHexToBytes(strtolower($ordoOrderId)), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)]
        );

        return array_map(fn (array $r): array => $this->item($r), $rows);
    }

    /**
     * Positionen, die zurückgemeldet werden können (für den Dialog „Retoure anlegen“).
     *
     * @return list<array<string, mixed>>
     */
    public function options(string $orderId): array
    {
        return array_values(array_map(static fn (string $id, array $p): array => ['orderLineItemId' => $id] + $p, array_keys($this->available($orderId)), $this->available($orderId)));
    }

    /**
     * @param array<string, mixed> $input {orderId, positions[{orderLineItemId, quantity}], reason, note?, complaintId?, inquiryId?}
     */
    public function create(array $input, Context $context): string
    {
        $orderId = \is_string($input['orderId'] ?? null) && Uuid::isValid($input['orderId']) ? strtolower($input['orderId']) : null;
        if ($orderId === null) {
            throw new \InvalidArgumentException('Bitte die Bestellung angeben.');
        }
        $ordoOrderId = $this->connection->fetchOne('SELECT LOWER(HEX(`id`)) FROM `ld_ordo_order` WHERE `order_id` = :id', ['id' => Uuid::fromHexToBytes($orderId)]);
        if (!\is_string($ordoOrderId)) {
            throw new \OutOfBoundsException('Zu dieser Bestellung gibt es keine Ordo-Akte.');
        }
        $reason = \is_string($input['reason'] ?? null) && \in_array($input['reason'], ReturnRules::REASONS, true) ? $input['reason'] : null;
        if ($reason === null) {
            throw new \InvalidArgumentException('Bitte den Grund wählen (Widerruf, Falschlieferung, aus Reklamation, Kulanz, Sonstiges).');
        }
        $positions = ReturnRules::positions($input['positions'] ?? null, $this->available($orderId));
        $note = \is_string($input['note'] ?? null) && trim($input['note']) !== '' ? mb_substr(trim($input['note']), 0, ReturnRules::MAX_NOTE) : null;
        $complaintId = $this->optionalRef($input['complaintId'] ?? null, 'ld_ordo_complaint');
        $inquiryId = $this->optionalRef($input['inquiryId'] ?? null, 'ld_ordo_inquiry');
        $salesChannelId = (string) $this->connection->fetchOne('SELECT LOWER(HEX(`sales_channel_id`)) FROM `order` WHERE `id` = :id AND `version_id` = :live',
            ['id' => Uuid::fromHexToBytes($orderId), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)]);

        $id = Uuid::randomHex();
        $number = $this->numberRange->getValue(Migration1795003500Return::NUMBER_RANGE, $context, $salesChannelId !== '' ? $salesChannelId : null);
        $user = $this->orderFiles->userName($context);
        $hint = ReturnRules::customHint($positions, $reason);
        $this->connection->insert('ld_ordo_return', [
            'id' => Uuid::fromHexToBytes($id),
            'number' => $number,
            'ordo_order_id' => Uuid::fromHexToBytes($ordoOrderId),
            'order_id' => Uuid::fromHexToBytes($orderId),
            'complaint_id' => $complaintId !== null ? Uuid::fromHexToBytes($complaintId) : null,
            'inquiry_id' => $inquiryId !== null ? Uuid::fromHexToBytes($inquiryId) : null,
            'positions' => json_encode($positions, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE),
            'reason' => $reason,
            'note' => $note,
            'state' => ReturnRules::REQUESTED,
            'history' => json_encode([self::entry('return_created', 'Retoure angelegt (' . $reason . ')' . ($hint !== null ? ' – ' . $hint : ''), $user)], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE),
            'created_by' => $user,
            'created_at' => self::now(),
        ]);
        $text = \sprintf('%s angelegt: %s', $number, implode(', ', array_map(static fn (array $p): string => $p['label'] . ' × ' . $p['quantity'], $positions)));
        $this->orderFiles->log($ordoOrderId, 'return_created', $text . ($hint !== null ? ' – ' . $hint : ''), ['returnId' => $id, 'number' => $number, 'reason' => $reason, 'positions' => $positions, 'complaintId' => $complaintId, 'inquiryId' => $inquiryId], $context);
        $this->task(TaskRules::RETURN_REVIEW, $ordoOrderId, $id, 'Retoure prüfen: ' . $number . ($hint !== null ? ' (' . $hint . ')' : ''), $context);
        $this->dispatch(ReturnCreatedEvent::class, $id, $context, false);

        return $id;
    }

    /** Rücksendung annehmen: `auto` (Vectura), `manual` (Schein von Hand hochladen), `none` (Kunde schickt selbst). */
    public function approve(string $id, string $mode, ?string $note, Context $context): void
    {
        if (!\in_array($mode, ReturnRules::LABEL_MODES, true)) {
            throw new \InvalidArgumentException('Bitte wählen, wie der Rücksendeschein entsteht (automatisch, von Hand, ohne Schein).');
        }
        $row = $this->row($id);
        ReturnRules::assertMove((string) $row['state'], ReturnRules::APPROVED);
        $this->connection->update('ld_ordo_return', ['label_mode' => $mode], ['id' => Uuid::fromHexToBytes($row['id'])]);
        $this->move($row, ReturnRules::APPROVED, 'Rücksendung angenommen (' . ['auto' => 'Schein über Vectura', 'manual' => 'Schein von Hand', 'none' => 'Kunde schickt selbst'][$mode] . ')' . ($note !== null && trim($note) !== '' ? ': ' . trim($note) : ''), $context);
        $this->resolveTask(TaskRules::RETURN_REVIEW, $row['id'], 'Retoure angenommen');
        $this->dispatch(ReturnApprovedEvent::class, $row['id'], $context, true);
        if ($mode === 'manual') {
            $this->task(TaskRules::RETURN_LABEL, (string) $row['ordoOrderId'], $row['id'], 'Rücksendeschein von Hand erstellen und hochladen: ' . $row['number'], $context);
        } elseif ($mode === 'auto') {
            $this->requestLabel($this->row($id), $context);
        }
    }

    /** Rücksendeschein über Vectura; Fehler bzw. `manual` → Aufgabe `return_label`. */
    public function requestLabel(array $row, Context $context): void
    {
        if ($this->vecturaLabel === null || !method_exists($this->vecturaLabel, 'create')) {
            $this->task(TaskRules::RETURN_LABEL, (string) $row['ordoOrderId'], $row['id'], 'Rücksendeschein von Hand erstellen (Vectura nicht aktiv): ' . $row['number'], $context);
            $this->history($row['id'], 'return_label_manual', 'Vectura nicht aktiv – Rücksendeschein von Hand', $context);

            return;
        }
        $positions = json_decode((string) $row['positions'], true) ?: [];
        try {
            $result = $this->vecturaLabel->create([
                'returnId' => $row['id'], 'returnNumber' => $row['number'], 'orderId' => $row['orderId'],
                'positions' => array_map(static fn (array $p): array => ['orderLineItemId' => $p['orderLineItemId'], 'quantity' => (int) $p['quantity']], $positions),
                'addressId' => $this->deliveryAddressId((string) $row['orderId']),
                'note' => $row['note'],
            ], $context);
        } catch (\Throwable $e) {
            $result = ['success' => false, 'error' => $e->getMessage()];
        }
        $result = \is_array($result) ? $result : [];
        if (($result['success'] ?? false) === true && empty($result['manual'])) {
            $label = [
                'shipmentId' => self::str($result['shipmentId'] ?? null), 'carrier' => self::str($result['carrier'] ?? null),
                'carrierName' => self::str($result['carrierName'] ?? null),
                'trackingCode' => self::str($result['trackingCode'] ?? null), 'documentId' => self::str($result['documentId'] ?? null),
                'mediaId' => self::str($result['mediaId'] ?? null), 'createdAt' => (new \DateTimeImmutable())->format(\DATE_ATOM), 'manual' => false,
            ];
            $this->labelSent($row, $label, $context);

            return;
        }
        $error = self::str($result['error'] ?? null) ?? 'Vectura hat keinen Schein erstellt.';
        $this->history($row['id'], 'return_label_failed', 'Rücksendeschein nicht automatisch erstellt: ' . $error, $context);
        $this->task(TaskRules::RETURN_LABEL, (string) $row['ordoOrderId'], $row['id'], 'Rücksendeschein von Hand erstellen: ' . $row['number'] . ' – ' . mb_substr($error, 0, 200), $context);
    }

    /** Rücksendeschein von Hand (PDF/PNG ≤ 5 MB, privater Ordner „Ordo Retouren“). */
    public function labelUpload(string $id, string $content, string $fileName, ?string $carrier, ?string $trackingCode, Context $context): void
    {
        $row = $this->row($id);
        ReturnRules::assertMove((string) $row['state'], ReturnRules::LABEL_SENT);
        if ($this->mediaService === null) {
            throw new \InvalidArgumentException('Dateien können gerade nicht gespeichert werden.');
        }
        if ($content === '' || \strlen($content) > self::LABEL_MAX_SIZE) {
            throw new \InvalidArgumentException('Der Rücksendeschein muss eine Datei bis 5 MB sein.');
        }
        $type = ComplaintRules::fileType(substr($content, 0, 16));
        if (!\in_array($type, ['pdf', 'png'], true)) {
            throw new \InvalidArgumentException('Erlaubt sind PDF und PNG (am Inhalt geprüft).');
        }
        $base = preg_replace('/[^\w\-]+/u', '_', pathinfo($fileName, \PATHINFO_FILENAME) ?: 'ruecksendeschein') ?? 'ruecksendeschein';
        $mediaId = $context->scope(Context::SYSTEM_SCOPE, fn (Context $c): string => $this->mediaService->saveFile(
            $content, $type, ComplaintRules::MIME[$type], mb_substr($base, 0, 150) . '_' . substr(Uuid::randomHex(), 0, 8), $c,
            Migration1795003500Return::MEDIA_FOLDER_ENTITY, null, true,
        ));
        $this->labelSent($row, [
            'shipmentId' => null, 'carrier' => self::str($carrier), 'carrierName' => self::str($carrier), 'trackingCode' => self::str($trackingCode), 'documentId' => null,
            'mediaId' => $mediaId, 'fileName' => mb_substr($fileName, 0, 255), 'createdAt' => (new \DateTimeImmutable())->format(\DATE_ATOM), 'manual' => true,
        ], $context);
    }

    /** Ware eingegangen (von Hand oder `vectura.return.received`). */
    public function received(string $id, mixed $condition, mixed $note, mixed $receivedAt, Context $context, ?string $by = null): void
    {
        $row = $this->row($id);
        if (!\is_string($condition) || !\in_array($condition, ReturnRules::CONDITIONS, true)) {
            throw new \InvalidArgumentException('Bitte den Zustand der Ware wählen (in Ordnung, beschädigt, unvollständig).');
        }
        ReturnRules::assertMove((string) $row['state'], ReturnRules::RECEIVED);
        $at = (new \DateTimeImmutable())->format(\DATE_ATOM);
        if (\is_string($receivedAt) && trim($receivedAt) !== '') {
            try {
                $at = (new \DateTimeImmutable($receivedAt))->format(\DATE_ATOM);
            } catch (\Exception) {
                throw new \InvalidArgumentException('Ungültiges Eingangsdatum.');
            }
        }
        $receipt = ['receivedAt' => $at, 'by' => $by ?? $this->orderFiles->userName($context), 'condition' => $condition,
            'note' => \is_string($note) && trim($note) !== '' ? mb_substr(trim($note), 0, 1000) : null];
        $this->connection->update('ld_ordo_return', ['receipt' => json_encode($receipt, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE)], ['id' => Uuid::fromHexToBytes($row['id'])]);
        $conditionText = ['ok' => 'in Ordnung', 'damaged' => 'beschädigt', 'incomplete' => 'unvollständig'][$condition];
        $this->move($row, ReturnRules::RECEIVED, 'Ware eingegangen, ' . $conditionText . ($receipt['note'] !== null ? ': ' . $receipt['note'] : ''), $context);
        $this->resolveTask(TaskRules::RETURN_LABEL, $row['id'], 'Ware eingegangen');
        $this->resolveTask(TaskRules::RETURN_REVIEW, $row['id'], 'Ware eingegangen');
        $this->task(TaskRules::RETURN_DECIDE, (string) $row['ordoOrderId'], $row['id'], 'Retoure entscheiden: ' . $row['number'] . ' (Ware ' . $conditionText . ')', $context);
        $this->dispatch(ReturnReceivedEvent::class, $row['id'], $context, false);
    }

    /** Ergebnis festlegen; Erstattung über Pecunia. `customerNote` (1.51) nur bei `none`: Begründung für den Kunden in der Abschlussmail, mehr als 1000 Zeichen → Fehler (W-35). */
    public function decide(string $id, array $input, Context $context): void
    {
        $row = $this->row($id);
        ReturnRules::assertMove((string) $row['state'], ReturnRules::DECIDED);
        $decision = ReturnRules::decision($input['resolution'] ?? null, $input['amountNet'] ?? null, $input['percent'] ?? null, $input['note'] ?? null);
        // W-35: vor jeder Änderung prüfen (zu lang → Fehler, nichts gespeichert)
        $customerNote = ReturnRules::customerNote($decision['resolution'], $input['customerNote'] ?? null);
        $positions = json_decode((string) $row['positions'], true) ?: [];
        // G-35: Ersatz und Geld für dasselbe Stück nur mit ausdrücklicher Bestätigung
        $refundQuantities = ReturnRules::needsSettlement($decision['resolution']) ? ReturnRules::refundQuantities($input['refundQuantities'] ?? null, $positions) : null;
        $conflicts = ReturnRules::replacementConflicts($positions, $this->replaced($row), $refundQuantities);
        ReturnRules::assertNoDoubleSettlement($decision['resolution'], $conflicts, $input['confirmDoubleSettlement'] ?? null);
        $amount = null;
        if ($decision['amountNet'] !== null) {
            $rate = $this->taxRate((string) $row['orderId'], $positions);
            $amount = ['net' => $decision['amountNet'], 'gross' => round($decision['amountNet'] * (1 + $rate / 100), 2), 'percent' => null];
        } elseif ($decision['percent'] !== null) {
            $amount = ['net' => null, 'gross' => null, 'percent' => $decision['percent']];
        }
        if ($refundQuantities !== null && array_filter($positions, static fn (array $p): bool => $refundQuantities[$p['orderLineItemId']] < (int) $p['quantity']) !== []) {
            $amount = ($amount ?? ['net' => null, 'gross' => null, 'percent' => null]) + ['quantities' => $refundQuantities];
        }
        $overlap = array_filter($conflicts, static fn (array $c): bool => $c['overlap'] > 0);
        if ($overlap !== [] && ReturnRules::needsSettlement($decision['resolution'])) {
            $text = 'Erstattung trotz Ersatz ausdrücklich bestätigt: ' . implode(', ', array_map(
                static fn (array $c): string => \sprintf('%s (%d ersetzt: %s)', $c['label'], $c['replaced'], implode(', ', $c['sources'])), $overlap));
            $this->history($row['id'], 'return_double_settlement', $text, $context);
            $this->orderFiles->log((string) $row['ordoOrderId'], 'return_double_settlement', $row['number'] . ': ' . $text, ['returnId' => $row['id'], 'conflicts' => array_values($overlap)], $context);
        }
        $this->connection->update('ld_ordo_return', [
            'resolution' => $decision['resolution'],
            'customer_note' => $customerNote,
            'amount' => $amount !== null ? json_encode($amount, \JSON_THROW_ON_ERROR) : null,
        ], ['id' => Uuid::fromHexToBytes($row['id'])]);
        $labels = ['refund_full' => 'ganz erstatten', 'refund_partial' => 'teilweise erstatten', 'replacement' => 'Ersatz', 'none' => 'nichts erstatten'];
        $this->move($row, ReturnRules::DECIDED, 'Entschieden: ' . $labels[$decision['resolution']] . ' – ' . $decision['note']
            . ($customerNote !== null ? ' · Für den Kunden: ' . $customerNote : ''), $context);
        $this->resolveTask(TaskRules::RETURN_DECIDE, $row['id'], 'Retoure entschieden');
        $this->dispatch(ReturnDecidedEvent::class, $row['id'], $context, false);
        if (ReturnRules::needsSettlement($decision['resolution'])) {
            $this->settle($row['id'], $context);
        } else {
            $this->resolve($this->row($row['id']), 'Abgeschlossen (' . $labels[$decision['resolution']] . ')', $context, null);
            if ($decision['resolution'] === 'replacement') {
                // B1 (Testtag 20.12., 1.40): „Ersatz“ schließt die Retoure, der Ersatz selbst braucht aber jemanden, der ihn veranlasst
                $this->task(TaskRules::RETURN_REPLACEMENT, (string) $row['ordoOrderId'], $row['id'],
                    'Ersatz zur Retoure ' . $row['number'] . ' veranlassen (z. B. Nachbestellung anlegen) – ' . $decision['note'], $context);
            }
        }
    }

    /** Erstattung über Pecunia anstoßen (idempotent über die Retouren-ID). */
    public function settle(string $id, Context $context): void
    {
        $row = $this->row($id);
        if ($row['state'] !== ReturnRules::DECIDED || !ReturnRules::needsSettlement((string) $row['resolution'])) {
            throw new \DomainException('Erstatten nur bei entschiedener Retoure mit Erstattung.');
        }
        if ($this->settlement === null || !method_exists($this->settlement, 'settle')) {
            $this->task(TaskRules::RETURN_REFUND_OPEN, (string) $row['ordoOrderId'], $row['id'], 'Erstattung von Hand: ' . $row['number'] . ' (Pecunia nicht aktiv)', $context);
            $this->history($row['id'], 'return_settle_manual', 'Erstattung von Hand (Pecunia nicht aktiv)', $context);

            return;
        }
        $positions = json_decode((string) $row['positions'], true) ?: [];
        $args = ReturnRules::settleArgs((string) $row['resolution'], $positions, json_decode((string) ($row['amount'] ?? 'null'), true) ?: []);
        $reason = 'Retoure ' . $row['number'];
        try {
            $params = [$row['id'], (string) $row['orderId'], $args['positions'], $args['type'], $args['amount'], $args['percent'], $reason, $context, (string) $row['number']];
            if ((new \ReflectionMethod($this->settlement, 'settle'))->getNumberOfParameters() >= 10) {
                $params[] = 'return';
            }
            $result = $this->settlement->settle(...$params);
        } catch (\Throwable $e) {
            $this->logger->warning('Ordo: Erstattung der Retoure über Pecunia fehlgeschlagen', ['return' => $row['number'], 'exception' => $e->getMessage()]);
            $this->history($row['id'], 'return_settle_failed', 'Erstattung fehlgeschlagen: ' . $e->getMessage(), $context);
            $this->task(TaskRules::RETURN_REFUND_OPEN, (string) $row['ordoOrderId'], $row['id'], 'Erstattung fehlgeschlagen – von Hand bzw. erneut anstoßen: ' . $row['number'], $context);

            return;
        }
        $this->applySettlement($row['id'], \is_array($result) ? $result : [], 'settle', $context);
    }

    /** Ablehnen, abbrechen oder (ohne Pecunia) von Hand abschließen. */
    public function setState(string $id, mixed $state, mixed $reason, Context $context): void
    {
        $row = $this->row($id);
        $reason = \is_string($reason) ? trim($reason) : '';
        if (!\in_array($state, [ReturnRules::REJECTED, ReturnRules::CANCELLED, ReturnRules::RESOLVED], true)) {
            throw new \InvalidArgumentException('Erlaubt sind ablehnen, abbrechen und abschließen.');
        }
        if ($reason === '') {
            throw new \InvalidArgumentException('Bitte einen Grund angeben.');
        }
        if ($state === ReturnRules::RESOLVED) {
            ReturnRules::assertMove((string) $row['state'], ReturnRules::RESOLVED);
            $this->resolve($row, 'Von Hand abgeschlossen: ' . $reason, $context, null);

            return;
        }
        ReturnRules::assertMove((string) $row['state'], (string) $state);
        $this->move($row, (string) $state, ($state === ReturnRules::REJECTED ? 'Abgelehnt: ' : 'Abgebrochen: ') . $reason, $context);
        foreach ([TaskRules::RETURN_REVIEW, TaskRules::RETURN_LABEL, TaskRules::RETURN_DECIDE] as $type) {
            $this->resolveTask($type, $row['id'], 'Retoure ' . ($state === ReturnRules::REJECTED ? 'abgelehnt' : 'abgebrochen'));
        }
    }

    /**
     * Rückmeldung von Pecunia (`pecunia.complaint.settled`, `pecunia.refund.completed`) zu einer Retoure; andere IDs
     * werden übergangen (gehören zur Reklamation).
     *
     * @param array<string, mixed> $values
     */
    public function onPecunia(string $name, array $values, Context $context): void
    {
        $id = \is_string($values['complaintId'] ?? null) ? strtolower($values['complaintId']) : (\is_string($values['returnId'] ?? null) ? strtolower($values['returnId']) : null);
        // Pecunia gibt `caseType` mit (Zusage 14.12.); fehlt es (ältere Pecunia), entscheidet die ID in ld_ordo_return.
        $caseType = \is_string($values['caseType'] ?? null) ? $values['caseType'] : null;
        if ($id === null || ($caseType !== null && $caseType !== 'return') || !Uuid::isValid($id) || !$this->exists($id)) {
            return;
        }
        if ($name === 'pecunia.complaint.settled') {
            $this->applySettlement($id, $values, $name, $context);

            return;
        }
        if ($name === 'pecunia.refund.completed') {
            $row = $this->row($id);
            $settlement = json_decode((string) ($row['settlement'] ?? 'null'), true) ?: [];
            $settlement['refundState'] = 'done';
            $settlement['refundMethod'] = \is_string($values['method'] ?? null) ? $values['method'] : null;
            $settlement['refundedAt'] = (new \DateTimeImmutable())->format(\DATE_ATOM);
            $this->connection->update('ld_ordo_return', ['settlement' => json_encode($settlement, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE)], ['id' => Uuid::fromHexToBytes($id)]);
            $this->resolveTask(TaskRules::RETURN_REFUND_OPEN, $id, 'Erstattung erledigt');
            if ($row['state'] === ReturnRules::DECIDED) {
                $this->resolve($this->row($id), 'Erstattung durchgeführt', $context, $settlement);
            }
        }
    }

    /**
     * Rückmeldung von Vectura (`vectura.return.received` bzw. `vectura.return.in_transit`).
     *
     * @param array<string, mixed> $values
     */
    public function onVectura(string $name, array $values, Context $context): void
    {
        $id = \is_string($values['returnId'] ?? null) ? strtolower($values['returnId']) : null;
        if ($id === null || !Uuid::isValid($id) || !$this->exists($id)) {
            return;
        }
        if ($name === 'vectura.return.in_transit') {
            $this->history($id, 'return_in_transit', 'Rücksendung unterwegs' . (\is_string($values['trackingCode'] ?? null) ? ' (' . $values['trackingCode'] . ')' : ''), $context);

            return;
        }
        $row = $this->row($id);
        if (!ReturnRules::canMove((string) $row['state'], ReturnRules::RECEIVED)) {
            $this->history($id, 'return_received_late', 'Eingang aus Vectura gemeldet, Retoure ist schon „' . $row['state'] . '“', $context);
            // B1 (1.40): Ware kommt nach Abschluss an – jemand muss sie ansehen (Erstattung, Ersatz, zurücksenden)
            $this->task(TaskRules::RETURN_REVIEW, (string) $row['ordoOrderId'], $id,
                'Ware zur Retoure ' . $row['number'] . ' nach Abschluss eingegangen (Retoure „' . $row['state'] . '“) – prüfen', $context);

            return;
        }
        $actor = \is_array($values['actor'] ?? null) ? ($values['actor']['name'] ?? null) : null;
        $condition = \is_string($values['condition'] ?? null) && \in_array($values['condition'], ReturnRules::CONDITIONS, true) ? $values['condition'] : 'ok';
        $this->received($id, $condition, $values['note'] ?? null, $values['receivedAt'] ?? null, $context, \is_string($actor) ? $actor . ' (Vectura)' : 'Vectura');
    }

    /**
     * G-35: Ersatz je Bestellposition derselben Bestellung – Reklamationen mit Neuproduktion (Ersatz nicht
     * zurückgenommen; ohne angestoßenen Ersatz nur, solange die Reklamation entschieden bzw. in Ausführung ist) und
     * andere Retouren mit Ergebnis „Ersatz“.
     *
     * @param array<string, mixed> $row
     *
     * @return array<string, list<array{quantity: int, source: string}>>
     */
    private function replaced(array $row): array
    {
        $result = [];
        $rows = $this->connection->fetchAllAssociative(
            "SELECT LOWER(HEX(cp.`order_line_item_id`)) AS lineItemId, cp.`quantity`, cp.`replacement`, c.`number`, c.`state`
             FROM `ld_ordo_complaint_position` cp JOIN `ld_ordo_complaint` c ON c.`id` = cp.`complaint_id`
             WHERE c.`order_id` = :order AND c.`resolution` = 'reproduction'",
            ['order' => Uuid::fromHexToBytes((string) $row['orderId'])]
        );
        foreach ($rows as $r) {
            $replacement = \is_string($r['replacement']) ? json_decode($r['replacement'], true) : null;
            $active = \is_array($replacement)
                ? ComplaintExecutionRules::replacementActive($replacement)
                : \in_array($r['state'], [ComplaintRules::DECIDED, ComplaintRules::EXECUTING], true);
            if ($active) {
                $result[(string) $r['lineItemId']][] = ['quantity' => (int) $r['quantity'], 'source' => 'Neuproduktion ' . $r['number']];
            }
        }
        $returns = $this->connection->fetchAllAssociative(
            "SELECT `number`, `positions` FROM `ld_ordo_return` WHERE `order_id` = :order AND `id` <> :id AND `resolution` = 'replacement' AND `state` NOT IN ('rejected', 'cancelled')",
            ['order' => Uuid::fromHexToBytes((string) $row['orderId']), 'id' => Uuid::fromHexToBytes((string) $row['id'])]
        );
        foreach ($returns as $r) {
            foreach (json_decode((string) $r['positions'], true) ?: [] as $p) {
                $result[strtolower((string) $p['orderLineItemId'])][] = ['quantity' => (int) $p['quantity'], 'source' => 'Ersatz zur Retoure ' . $r['number']];
            }
        }
        if ($result === []) {
            return $result;
        }

        // G-35 Feinheit: Frühere Retouren derselben Bestellung (nicht abgelehnt/storniert, nicht selbst „Ersatz“) haben
        // den Ersatz für ihre Menge schon verbraucht; nur der Rest sperrt diese Retoure.
        $earlier = $this->connection->fetchAllAssociative(
            "SELECT `positions` FROM `ld_ordo_return` WHERE `order_id` = :order AND `id` <> :id AND `created_at` < :created
               AND `state` NOT IN ('rejected', 'cancelled') AND (`resolution` IS NULL OR `resolution` <> 'replacement')",
            ['order' => Uuid::fromHexToBytes((string) $row['orderId']), 'id' => Uuid::fromHexToBytes((string) $row['id']), 'created' => (string) $row['createdAt']]
        );
        $consumed = [];
        foreach ($earlier as $r) {
            foreach (json_decode((string) $r['positions'], true) ?: [] as $p) {
                $key = strtolower((string) $p['orderLineItemId']);
                $consumed[$key] = ($consumed[$key] ?? 0) + (int) $p['quantity'];
            }
        }

        return ReturnRules::consumeReplaced($result, $consumed);
    }

    /** @return array<string, mixed> */
    public function row(string $id): array
    {
        if (!Uuid::isValid($id)) {
            throw new \OutOfBoundsException('Retoure nicht gefunden.');
        }
        $row = $this->connection->fetchAssociative(
            'SELECT ' . self::COLUMNS . ', r.`history` FROM `ld_ordo_return` r
             LEFT JOIN `order` o ON o.`id` = r.`order_id` AND o.`version_id` = :live
             LEFT JOIN `order_customer` oc ON oc.`order_id` = o.`id` AND oc.`order_version_id` = o.`version_id`
             WHERE r.`id` = :id',
            ['id' => Uuid::fromHexToBytes(strtolower($id)), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)]
        );
        if ($row === false) {
            throw new \OutOfBoundsException('Retoure nicht gefunden.');
        }

        return $row;
    }

    private const COLUMNS = "LOWER(HEX(r.`id`)) AS id, r.`number`, LOWER(HEX(r.`ordo_order_id`)) AS ordoOrderId, LOWER(HEX(r.`order_id`)) AS orderId,
        LOWER(HEX(r.`complaint_id`)) AS complaintId, LOWER(HEX(r.`inquiry_id`)) AS inquiryId, r.`positions`, r.`reason`, r.`note`, r.`state`,
        r.`label_mode` AS labelMode, r.`label`, r.`receipt`, r.`resolution`, r.`customer_note` AS customerNote, r.`amount`, r.`settlement`, r.`created_by` AS createdBy,
        r.`created_at` AS createdAt, r.`updated_at` AS updatedAt, o.`order_number` AS orderNumber,
        TRIM(CONCAT(COALESCE(oc.`company`, ''), IF(oc.`company` IS NULL OR oc.`company` = '', '', ' · '), COALESCE(oc.`first_name`, ''), ' ', COALESCE(oc.`last_name`, ''))) AS customerName";

    /** @param array<string, mixed> $r @return array<string, mixed> */
    private function item(array $r): array
    {
        $json = static fn (mixed $v): mixed => \is_string($v) ? json_decode($v, true) : null;
        $positions = $json($r['positions']) ?: [];

        return [
            'id' => $r['id'], 'number' => $r['number'], 'ordoOrderId' => $r['ordoOrderId'], 'orderId' => $r['orderId'], 'orderNumber' => $r['orderNumber'],
            'customerName' => $r['customerName'], 'complaintId' => $r['complaintId'], 'inquiryId' => $r['inquiryId'], 'positions' => $positions,
            'reason' => $r['reason'], 'note' => $r['note'], 'state' => $r['state'], 'labelMode' => $r['labelMode'], 'label' => $json($r['label']),
            'receipt' => $json($r['receipt']), 'resolution' => $r['resolution'], 'customerNote' => $r['customerNote'] ?? null, 'amount' => $json($r['amount']), 'settlement' => $json($r['settlement']),
            'customHint' => ReturnRules::customHint($positions, (string) $r['reason']),
            'createdBy' => $r['createdBy'], 'createdAt' => $r['createdAt'], 'updatedAt' => $r['updatedAt'],
        ];
    }

    /**
     * Rückmeldefähige Positionen: versendete bzw. zugestellte Menge minus schon zurückgemeldete (offene und erledigte
     * Retouren, ohne abgelehnte/abgebrochene). Ohne Ordo-Position zählt die bestellte Menge.
     *
     * @return array<string, array{label: string, positionNumber: ?string, quantity: int, returned: int, custom: bool}>
     */
    private function available(string $orderId): array
    {
        $rows = $this->connection->fetchAllAssociative(
            "SELECT LOWER(HEX(li.`id`)) AS id, li.`label`, li.`quantity`, li.`position`, o.`order_number` AS orderNumber, s.`technical_name` AS state
             FROM `order_line_item` li
             JOIN `order` o ON o.`id` = li.`order_id` AND o.`version_id` = li.`order_version_id`
             LEFT JOIN `ld_ordo_position` p ON p.`order_line_item_id` = li.`id` AND p.`order_line_item_version_id` = li.`version_id`
             LEFT JOIN `state_machine_state` s ON s.`id` = p.`state_id`
             WHERE li.`order_id` = :order AND li.`order_version_id` = :live AND li.`parent_id` IS NULL AND li.`type` NOT IN ('promotion', 'custom', 'credit')
             ORDER BY li.`position`",
            ['order' => Uuid::fromHexToBytes($orderId), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)]
        );
        $returned = [];
        foreach ($this->connection->fetchFirstColumn("SELECT `positions` FROM `ld_ordo_return` WHERE `order_id` = :order AND `state` NOT IN ('rejected', 'cancelled')", ['order' => Uuid::fromHexToBytes($orderId)]) as $json) {
            foreach (json_decode((string) $json, true) ?: [] as $p) {
                $returned[$p['orderLineItemId']] = ($returned[$p['orderLineItemId']] ?? 0) + (int) $p['quantity'];
            }
        }
        $custom = $this->customLineItems($orderId);
        $result = [];
        foreach ($rows as $r) {
            $shipped = $r['state'] === null || \in_array($r['state'], [PositionState::SHIPPED, PositionState::DELIVERED], true);
            $result[(string) $r['id']] = [
                'label' => (string) $r['label'],
                'positionNumber' => PositionNumber::format((string) $r['orderNumber'], PositionNumber::index($r['position'])),
                'quantity' => $shipped ? (int) $r['quantity'] : 0,
                'returned' => $returned[(string) $r['id']] ?? 0,
                'custom' => isset($custom[(string) $r['id']]),
            ];
        }

        return $result;
    }

    /** @return array<string, true> Bestellpositionen mit Mensura-Konfiguration (individuell gefertigt) */
    private function customLineItems(string $orderId): array
    {
        try {
            $ids = $this->connection->fetchFirstColumn(
                'SELECT LOWER(HEX(m.`order_line_item_id`)) FROM `ld_mensura_order_line_item` m JOIN `order_line_item` li ON li.`id` = m.`order_line_item_id` WHERE li.`order_id` = :order',
                ['order' => Uuid::fromHexToBytes($orderId)]
            );
        } catch (\Throwable) {
            return [];
        }

        return array_fill_keys(array_map('strval', $ids), true);
    }

    /** @param list<array<string, mixed>> $positions */
    private function taxRate(string $orderId, array $positions): float
    {
        $ids = array_column($positions, 'orderLineItemId');
        $rate = 0.0;
        foreach ($this->connection->fetchAllKeyValue('SELECT LOWER(HEX(`id`)), `price` FROM `order_line_item` WHERE `order_id` = :order AND `order_version_id` = :live',
            ['order' => Uuid::fromHexToBytes($orderId), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)]) as $id => $price) {
            if (\in_array((string) $id, $ids, true)) {
                $decoded = json_decode((string) $price, true);
                $rate = max($rate, (float) ($decoded['calculatedTaxes'][0]['taxRate'] ?? 0));
            }
        }

        return $rate;
    }

    private function deliveryAddressId(string $orderId): ?string
    {
        $id = $this->connection->fetchOne(
            'SELECT LOWER(HEX(`shipping_order_address_id`)) FROM `order_delivery` WHERE `order_id` = :order AND `order_version_id` = :live ORDER BY `created_at` LIMIT 1',
            ['order' => Uuid::fromHexToBytes($orderId), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)]
        );

        return \is_string($id) ? $id : null;
    }

    /** @param array<string, mixed> $label */
    private function labelSent(array $row, array $label, Context $context): void
    {
        $this->connection->update('ld_ordo_return', ['label' => json_encode($label, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE)], ['id' => Uuid::fromHexToBytes($row['id'])]);
        $this->move($row, ReturnRules::LABEL_SENT, 'Rücksendeschein an den Kunden' . ($label['trackingCode'] !== null ? ' (' . trim(($label['carrier'] ?? '') . ' ' . $label['trackingCode']) . ')' : '') . ($label['manual'] ? ', von Hand' : ', über Vectura'), $context);
        $this->resolveTask(TaskRules::RETURN_LABEL, $row['id'], 'Rücksendeschein verschickt');
        $this->dispatch(ReturnLabelSentEvent::class, $row['id'], $context, true, $label['documentId'] ?? null, $label['mediaId'] ?? null);
    }

    /** @param array<string, mixed> $result */
    private function applySettlement(string $id, array $result, string $source, Context $context): void
    {
        $row = $this->row($id);
        $str = static fn (mixed $v): ?string => \is_string($v) && $v !== '' ? $v : null;
        $settlement = [
            'documentId' => $str($result['documentId'] ?? null), 'documentNumber' => $str($result['documentNumber'] ?? null),
            'amountGross' => is_numeric($result['amountGross'] ?? null) ? round((float) $result['amountGross'], 2) : null,
            'amountNet' => is_numeric($result['amountNet'] ?? null) ? round((float) $result['amountNet'], 2) : null,
            'currencyIsoCode' => $str($result['currencyIsoCode'] ?? null), 'refund' => $str($result['refund'] ?? null),
            'refundState' => $str($result['refundState'] ?? null) ?? 'done', 'settledAt' => (new \DateTimeImmutable())->format(\DATE_ATOM),
        ];
        $stored = json_decode((string) ($row['settlement'] ?? 'null'), true);
        if (\is_array($stored) && ($stored['documentId'] ?? null) === $settlement['documentId'] && ($stored['amountGross'] ?? null) === $settlement['amountGross']) {
            return; // Pecunia meldet `pecunia.complaint.settled` schon innerhalb von settle(): nur einmal übernehmen
        }
        $this->connection->update('ld_ordo_return', ['settlement' => json_encode($settlement, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE), 'updated_at' => self::now()], ['id' => Uuid::fromHexToBytes($id)]);
        $text = \sprintf('Erstattung gebucht%s%s', $settlement['documentNumber'] !== null ? ' (Gutschrift ' . $settlement['documentNumber'] . ')' : '',
            $settlement['amountGross'] !== null ? \sprintf(', %.2f %s brutto', $settlement['amountGross'], $settlement['currencyIsoCode'] ?? '') : '');
        $this->history($id, 'return_settled', $text, $context);
        $this->orderFiles->log((string) $row['ordoOrderId'], 'return_settled', $row['number'] . ': ' . $text, ['returnId' => $id, 'source' => $source] + $settlement, $context);
        if ($settlement['refundState'] === 'done') {
            $this->resolveTask(TaskRules::RETURN_REFUND_OPEN, $id, 'Erstattung erledigt');
            $this->resolve($this->row($id), 'Erstattung erledigt', $context, $settlement);
        } else {
            $this->task(TaskRules::RETURN_REFUND_OPEN, (string) $row['ordoOrderId'], $id, \sprintf('Erstattung offen: %s (%s)', $row['number'], $settlement['refund'] ?? '–'), $context);
        }
    }

    /** @param array<string, mixed>|null $settlement */
    private function resolve(array $row, string $text, Context $context, ?array $settlement): void
    {
        if (!ReturnRules::canMove((string) $row['state'], ReturnRules::RESOLVED)) {
            return;
        }
        $this->move($row, ReturnRules::RESOLVED, $text, $context);
        $this->resolveTask(TaskRules::RETURN_REFUND_OPEN, $row['id'], 'Retoure abgeschlossen');
        $documentId = \is_string($settlement['documentId'] ?? null) ? strtolower($settlement['documentId']) : null;
        $this->dispatch(ReturnResolvedEvent::class, $row['id'], $context, true, $documentId, null);
    }

    private function move(array $row, string $to, string $text, Context $context): void
    {
        $from = (string) $row['state'];
        $this->connection->executeStatement(
            "UPDATE `ld_ordo_return` SET `state` = :state, `updated_at` = :now, `history` = JSON_ARRAY_APPEND(COALESCE(`history`, JSON_ARRAY()), '$', CAST(:entry AS JSON)) WHERE `id` = :id",
            ['state' => $to, 'now' => self::now(), 'id' => Uuid::fromHexToBytes($row['id']),
                'entry' => json_encode(self::entry('return_state_changed', $text, $this->orderFiles->userName($context)) + ['from' => $from, 'to' => $to], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE)]
        );
        $this->orderFiles->log((string) $row['ordoOrderId'], 'return_state_changed', $row['number'] . ': ' . $text, ['returnId' => $row['id'], 'from' => $from, 'to' => $to], $context);
    }

    private function history(string $id, string $type, string $text, Context $context): void
    {
        $this->connection->executeStatement(
            "UPDATE `ld_ordo_return` SET `updated_at` = :now, `history` = JSON_ARRAY_APPEND(COALESCE(`history`, JSON_ARRAY()), '$', CAST(:entry AS JSON)) WHERE `id` = :id",
            ['now' => self::now(), 'id' => Uuid::fromHexToBytes(strtolower($id)), 'entry' => json_encode(self::entry($type, $text, $this->orderFiles->userName($context)), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE)]
        );
    }

    private function task(string $type, string $ordoOrderId, string $returnId, string $message, Context $context): void
    {
        try {
            $this->tasks?->createManual($type, $ordoOrderId, null, ['sourceRef' => $returnId], ['returnId' => $returnId], $message, $context, $type . ':' . $returnId);
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Aufgabe zur Retoure nicht angelegt.', ['type' => $type, 'return' => $returnId, 'exception' => $e->getMessage()]);
        }
    }

    private function resolveTask(string $type, string $returnId, string $reason): void
    {
        $this->tasks?->resolveByRef($type, 'source', $returnId, $reason);
    }

    private function exists(string $id): bool
    {
        return $this->connection->fetchOne('SELECT 1 FROM `ld_ordo_return` WHERE `id` = :id', ['id' => Uuid::fromHexToBytes($id)]) !== false;
    }

    private function optionalRef(mixed $value, string $table): ?string
    {
        if (!\is_string($value) || $value === '') {
            return null;
        }
        $value = strtolower($value);
        if (!Uuid::isValid($value) || $this->connection->fetchOne('SELECT 1 FROM `' . $table . '` WHERE `id` = :id', ['id' => Uuid::fromHexToBytes($value)]) === false) {
            throw new \InvalidArgumentException('Unbekannter Bezug (Reklamation bzw. Anfrage).');
        }

        return $value;
    }

    /** @param class-string<ReturnFlowEvent> $class */
    private function dispatch(string $class, string $id, Context $context, bool $mail, ?string $documentId = null, ?string $mediaId = null): void
    {
        try {
            $row = $this->row($id);
            $order = $this->connection->fetchAssociative(
                'SELECT LOWER(HEX(ord.id)) AS orderId, LOWER(HEX(ord.sales_channel_id)) AS salesChannelId, LOWER(HEX(ord.language_id)) AS languageId,
                    LOWER(HEX(ord.currency_id)) AS currencyId, ord.currency_factor AS currencyFactor, ord.rule_ids AS ruleIds, ord.item_rounding AS itemRounding,
                    ord.tax_status AS taxStatus, oc.email AS email, oc.first_name AS firstName, oc.last_name AS lastName
                 FROM `order` ord LEFT JOIN order_customer oc ON oc.order_id = ord.id AND oc.order_version_id = ord.version_id
                 WHERE ord.id = :id AND ord.version_id = :live',
                ['id' => Uuid::fromHexToBytes((string) $row['orderId']), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)]
            );
            if ($order === false) {
                return;
            }
            $order['ruleIds'] = \is_string($order['ruleIds']) ? (json_decode($order['ruleIds'], true) ?: null) : null;
            $order['itemRounding'] = \is_string($order['itemRounding']) ? (json_decode($order['itemRounding'], true) ?: null) : null;
            $item = $this->item($row);
            $label = $item['label'] ?? [];
            $settlement = $item['settlement'] ?? [];
            $values = [
                'id' => $item['id'], 'number' => $item['number'], 'orderId' => $item['orderId'], 'state' => $item['state'], 'reason' => $item['reason'],
                'positions' => $item['positions'], 'labelMode' => $item['labelMode'], 'returnAddress' => $this->returnAddress($order['salesChannelId']),
                'carrier' => $label['carrier'] ?? null, 'carrierName' => $label['carrierName'] ?? null, 'trackingCode' => $label['trackingCode'] ?? null, 'resolution' => $item['resolution'], 'customerNote' => $item['customerNote'],
                'amountGross' => $settlement['amountGross'] ?? ($item['amount']['gross'] ?? null), 'currencyIsoCode' => $settlement['currencyIsoCode'] ?? null,
                'documentNumber' => $settlement['documentNumber'] ?? null, 'complaintId' => $item['complaintId'], 'inquiryId' => $item['inquiryId'],
                'eventId' => Uuid::randomHex(),
            ];
            $recipients = $mail && \is_string($order['email']) && $order['email'] !== '' ? [$order['email'] => trim($order['firstName'] . ' ' . $order['lastName'])] : [];
            $eventContext = OrderContext::of($order, $context);
            if ($documentId !== null || $mediaId !== null) {
                $eventContext = clone $eventContext;
                $eventContext->addExtension(SendMailAction::MAIL_CONFIG_EXTENSION, new MailSendSubscriberConfig(false, $documentId !== null ? [$documentId] : [], $mediaId !== null ? [$mediaId] : []));
            }
            $event = new $class($values, $order['orderId'], $recipients, $order['salesChannelId'], $eventContext);
            $this->dispatcher->dispatch($event, $event->getName());
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Ereignis der Retoure fehlgeschlagen (Retoure ist gespeichert)', ['event' => $class, 'return' => $id, 'exception' => $e->getMessage()]);
        }
    }

    private function returnAddress(?string $salesChannelId): ?string
    {
        $value = $this->config->get(self::CONFIG . 'returnAddress', $salesChannelId);

        return \is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /** @return array<string, mixed> */
    private static function entry(string $type, string $message, ?string $by): array
    {
        return ['type' => $type, 'at' => (new \DateTimeImmutable())->format(\DATE_ATOM), 'by' => $by, 'message' => $message];
    }

    private static function str(mixed $value): ?string
    {
        return \is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private static function now(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.v');
    }
}
