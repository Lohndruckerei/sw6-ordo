<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * Reklamationen – Ausführung (Vertrag admin-api.md 1.10, 5.7.6, 5.7.7): lose Aufrufe an
 * - LieferLotse `SupplierComplaintService::notify()` (Mängelrüge senden, ab 0.22.0) und Ersatzbestellung
 *   (SupplierOrderManager::sendReplacement(), `setQuantity` ab 0.22.0),
 * - Opus über `ordo.complaint.replacement_requested|cancelled` (nur Namen; ob Opus da ist, sagt ein öffentlicher Dienst),
 * - Pecunia `ComplaintSettlementService::settle()` (1.2).
 * Alle drei als `object` über die Dienst-ID (`on-invalid="null"`) bzw. mit `method_exists`; fehlt ein Plugin oder
 * schlägt der Aufruf fehl, legt Ordo die Aufgabe `complaint_execute` an (von Hand). Die Kundenmail zur Entscheidung
 * geht nach `settle()` mit dem Beleg als Anhang (5.7.10).
 */
class ComplaintExecutionService
{
    public function __construct(
        private readonly ComplaintService $complaints,
        private readonly ComplaintNotifier $notifier,
        private readonly ComplaintProgressService $progress,
        private readonly OrderFileService $orderFileService,
        private readonly SystemConfigService $systemConfig,
        private readonly LoggerInterface $logger,
        private readonly ?SupplierOrderManager $supplierOrders = null,
        /** LieferLotse `SupplierComplaintService` (ab 0.22.0) */
        private readonly ?object $supplierComplaints = null,
        /** Pecunia `ComplaintSettlementService` (1.2) */
        private readonly ?object $settlement = null,
        /** ein öffentlicher Opus-Dienst (JobStatusProvider): nur, ob Opus da ist */
        private readonly ?object $opus = null,
    ) {
    }

    /**
     * Mängelrüge (5.7.6): `manual` vermerkt nur; `send` über LieferLotse. Ohne Empfänger (`manualTask`) bleibt der Status,
     * Aufgabe „telefonisch bzw. im Portal melden“. Fehler → Aufgabe und DomainException (400).
     *
     * @param list<mixed>|null     $mediaIds null = alle Fotos der Reklamation
     * @param array<string, mixed> $actor
     *
     * @return array{sent: bool, manualTask: ?string}
     */
    public function notifySupplier(string $complaintId, string $supplierId, string $mode, ?string $note, ?array $mediaIds, array $actor, Context $context): array
    {
        $complaintId = strtolower($complaintId);
        $supplierId = strtolower($supplierId);
        if ($mode === 'manual') {
            $this->complaints->supplierNotified($complaintId, $supplierId, 'manual', $note, [], $actor, $context);

            return ['sent' => false, 'manualTask' => null];
        }
        if ($mode !== 'send') {
            throw new \InvalidArgumentException('Feld „mode“: send oder manual.');
        }
        if ($this->supplierComplaints === null || !method_exists($this->supplierComplaints, 'notify')) {
            throw new \DomainException('Mängelrüge senden braucht LieferLotse ab 0.22.0 – bitte „von Hand gemeldet“ vermerken.');
        }
        $row = $this->complaints->row($complaintId);
        if (!\in_array($row['state'], [ComplaintRules::SUBMITTED, ComplaintRules::SUPPLIER_NOTIFIED, ComplaintRules::SUPPLIER_DECIDED], true)) {
            throw new \DomainException(\sprintf('Mängelrüge im Status „%s“ nicht möglich.', $row['state']));
        }
        $positions = $this->complaints->positions($complaintId);
        $media = ComplaintExecutionRules::noticeMedia($mediaIds, $this->complaints->media($complaintId, false));
        $request = ComplaintExecutionRules::notifyRequest($row, $positions, $supplierId, $complaintId, Uuid::fromBytesToHex((string) $row['order_id']), $note, $media);

        $result = $this->supplierComplaints->notify($request, $context);
        $success = (bool) ($result->success ?? false);
        $message = (string) ($result->message ?? '');
        $details = \is_array($result->details ?? null) ? $result->details : [];
        if ($success) {
            $this->complaints->supplierNotified($complaintId, $supplierId, 'send', $note, [
                'recipients' => array_values((array) ($details['recipients'] ?? [])),
                'cc' => array_values((array) ($details['cc'] ?? [])),
                'subject' => $details['subject'] ?? null,
                'attachments' => array_values((array) ($details['attachments'] ?? [])),
            ], $actor, $context);
            $this->notifier->resolveTask($row, TaskRules::COMPLAINT_EXECUTE, 'Mängelrüge gesendet');

            return ['sent' => true, 'manualTask' => null];
        }
        if (($details['internal'] ?? false) === true) {
            throw new \DomainException('Der Lieferant ist intern – keine Mängelrüge nötig.');
        }
        $ordoOrderId = Uuid::fromBytesToHex((string) $row['ordo_order_id']);
        if (($details['manualTask'] ?? null) === ComplaintExecutionRules::MANUAL_TASK) {
            $this->notifier->raiseTask($row, TaskRules::COMPLAINT_EXECUTE, 'Mängelrüge telefonisch bzw. im Lieferantenportal melden', ['supplierId' => $supplierId]);
            $this->orderFileService->log($ordoOrderId, 'complaint_supplier_manual', \sprintf('%s: Mängelrüge nicht gesendet (kein Empfänger) – telefonisch bzw. im Lieferantenportal melden', $row['number']),
                ['complaintId' => $complaintId, 'supplierId' => $supplierId, 'message' => $message], $context);

            return ['sent' => false, 'manualTask' => ComplaintExecutionRules::MANUAL_TASK];
        }
        $this->notifier->raiseTask($row, TaskRules::COMPLAINT_EXECUTE, 'Mängelrüge nicht gesendet: ' . mb_substr($message, 0, 200), ['supplierId' => $supplierId]);
        $this->orderFileService->log($ordoOrderId, 'complaint_supplier_failed', \sprintf('%s: Mängelrüge nicht gesendet – %s', $row['number'], $message),
            ['complaintId' => $complaintId, 'supplierId' => $supplierId, 'message' => $message], $context);
        throw new \DomainException('Mängelrüge nicht gesendet: ' . ($message !== '' ? $message : 'LieferLotse meldet einen Fehler.'));
    }

    /**
     * Entscheiden (5.7.12 `decide`) samt Ausführung: Ersatz nach Einstellung bzw. `startReplacement`, Regulierung über
     * Pecunia, danach die Kundenmail (mit Beleg). Ein vorher angeforderter Ersatz wird bei anderer Entscheidung
     * zurückgenommen.
     *
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $actor
     */
    public function decide(string $complaintId, array $payload, array $actor, Context $context): void
    {
        $complaintId = strtolower($complaintId);
        $this->complaints->decide($complaintId, $payload, $actor, $context);
        $row = $this->complaints->row($complaintId);
        $resolution = (string) $row['resolution'];
        if ($resolution !== 'reproduction') {
            $this->cancelReplacements($complaintId, 'Neu entschieden: ' . $resolution, $context);
        }
        $document = null;
        if ($resolution === 'reproduction') {
            $start = \array_key_exists('startReplacement', $payload) && $payload['startReplacement'] !== null
                ? (bool) $payload['startReplacement']
                : ConfigFlag::on($this->systemConfig->get(ComplaintService::CONFIG_REPLACEMENT_AUTO));
            if ($start) {
                $this->startReplacement($complaintId, null, \is_string($payload['dueDate'] ?? null) ? substr($payload['dueDate'], 0, 10) : null, $actor, $context);
            } else {
                // B1 (Testtag 20.12.): entschieden, aber noch kein Ersatz angefordert → sichtbare Aufgabe statt Sackgasse
                $this->notifier->raiseTask($row, TaskRules::COMPLAINT_EXECUTE, 'Neuproduktion anstoßen (Ersatz noch nicht angefordert)', ['step' => 'replacement_start']);
            }
        } elseif (\in_array($resolution, ComplaintExecutionRules::SETTLE_TYPES, true)) {
            $document = $this->settle($complaintId, $context);
        }
        $message = \is_string($payload['messageToCustomer'] ?? null) && trim($payload['messageToCustomer']) !== '' ? trim($payload['messageToCustomer']) : null;
        $dueDate = $resolution === 'reproduction' && \is_string($payload['dueDate'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}/', $payload['dueDate']) === 1
            ? substr($payload['dueDate'], 0, 10) : null;
        $this->notifier->decided($this->complaints->row($complaintId), $this->complaints->positions($complaintId), $message, $context, $document, $dueDate);
    }

    /**
     * „Neuproduktion anstoßen“ (5.7.7): je Position `replacement_requested`; interne Positionen produziert Opus
     * (ohne Opus Aufgabe), Lieferanten-Positionen bestellt Ordo als Ersatzbestellung (ohne LieferLotse bzw. bei Fehler
     * Aufgabe). `decided` → `executing`.
     *
     * @param array<string, mixed> $actor
     *
     * @return int Anzahl angeforderter Positionen
     */
    public function startReplacement(string $complaintId, ?string $reason, ?string $dueDate, array $actor, Context $context): int
    {
        $complaintId = strtolower($complaintId);
        $row = $this->complaints->row($complaintId);
        if ($row['resolution'] !== 'reproduction' || !\in_array($row['state'], [ComplaintRules::DECIDED, ComplaintRules::EXECUTING], true)) {
            throw new \DomainException('Neuproduktion nur bei entschiedener Reklamation mit „Neuproduktion“.');
        }
        $positions = array_values(array_filter($this->complaints->positions($complaintId), static fn (array $p): bool => !ComplaintExecutionRules::replacementActive($p['replacement'] ?? null)));
        if ($positions === []) {
            throw new \DomainException('Der Ersatz ist schon angestoßen.');
        }
        $orderId = Uuid::fromBytesToHex((string) $row['order_id']);
        $ordoOrderId = Uuid::fromBytesToHex((string) $row['ordo_order_id']);
        $now = (new \DateTimeImmutable())->format(\DATE_ATOM);
        $bySupplier = [];
        $manual = [];
        foreach ($positions as $p) {
            $replacement = ['kind' => ComplaintExecutionRules::KIND_OPUS, 'requestedAt' => $now, 'dueDate' => $dueDate, 'shipmentIds' => [], 'trackingCodes' => []];
            $internal = $p['target'] !== 'supplier' || $p['supplierId'] === null;
            if ($internal && $this->opus === null) {
                $replacement['kind'] = ComplaintExecutionRules::KIND_MANUAL;
                $manual[] = $p['reference'] . ' (Neuproduktion intern, Opus fehlt)';
            }
            if (!$internal) {
                $replacement['kind'] = ComplaintExecutionRules::KIND_SUPPLIER;
                $bySupplier[$p['supplierId']][] = $p;
            }
            $this->progress->saveReplacement($p['id'], $replacement);
            $this->notifier->replacement(false, $row, ComplaintExecutionRules::replacementRequested($row, $p, $complaintId, $orderId, Uuid::randomHex(), $reason, $dueDate, $now), $context);
        }
        foreach ($bySupplier as $supplierId => $own) {
            $quantities = [];
            foreach ($own as $p) {
                $quantities[strtolower($p['orderLineItemId'])] = (int) $p['quantity'];
            }
            try {
                if ($this->supplierOrders === null) {
                    throw new \DomainException('LieferLotse fehlt');
                }
                $sent = $this->supplierOrders->sendReplacement($ordoOrderId, (string) $supplierId, $quantities, $complaintId, $own[0]['reference'], $context);
                $ok = $sent['success'];
                $error = $sent['message'];
            } catch (\Throwable $e) {
                $sent = null;
                $ok = false;
                $error = $e->getMessage();
            }
            foreach ($own as $p) {
                $this->progress->saveReplacement($p['id'], [
                    'kind' => $ok ? ComplaintExecutionRules::KIND_SUPPLIER : ComplaintExecutionRules::KIND_MANUAL,
                    'supplierOrderId' => $sent['id'] ?? null,
                    'supplierOrderNumber' => $sent['number'] ?? null,
                    'requestedAt' => $now, 'dueDate' => $dueDate, 'shipmentIds' => [], 'trackingCodes' => [],
                ]);
            }
            if (!$ok) {
                $manual[] = \sprintf('%s (Ersatz beim Lieferanten bestellen: %s)', $own[0]['reference'], mb_substr((string) $error, 0, 200));
            }
        }
        if ($manual !== []) {
            $this->notifier->raiseTask($row, TaskRules::COMPLAINT_EXECUTE, 'Ersatz von Hand anstoßen – ' . implode('; ', $manual));
        } else {
            // B1: Ersatz ist bei Opus bzw. beim Lieferanten; eine offene „Neuproduktion anstoßen“ bzw. „… prüfen“ ist erledigt
            $this->notifier->resolveTask($row, TaskRules::COMPLAINT_EXECUTE, 'Neuproduktion angestoßen');
        }
        $this->orderFileService->log($ordoOrderId, 'complaint_replacement_requested', \sprintf(
            '%s: Neuproduktion angestoßen (%s)%s',
            $row['number'],
            implode(', ', array_map(static fn (array $p): string => $p['reference'] . ' × ' . $p['quantity'], $positions)),
            $manual !== [] ? ' – von Hand: ' . implode('; ', $manual) : '',
        ), ['complaintId' => $complaintId, 'references' => array_column($positions, 'reference'), 'dueDate' => $dueDate, 'manual' => $manual], $context);
        if ($row['state'] === ComplaintRules::DECIDED) {
            $this->complaints->move($complaintId, ComplaintRules::EXECUTE, $reason, $actor, $context, 'replacement');
        }

        return \count($positions);
    }

    /**
     * Ersatz zurücknehmen (5.7.7): je noch nicht versendetem Ersatz `replacement_cancelled` (Opus storniert einen noch
     * nicht gestarteten Job), Ersatzbestellungen beim Lieferanten nur als Aufgabe „stornieren“.
     *
     * @return int Anzahl zurückgenommener Positionen
     */
    public function cancelReplacements(string $complaintId, string $reason, Context $context): int
    {
        $complaintId = strtolower($complaintId);
        $row = $this->complaints->row($complaintId);
        $now = (new \DateTimeImmutable())->format(\DATE_ATOM);
        $count = 0;
        $supplierOrders = [];
        foreach ($this->complaints->positions($complaintId) as $p) {
            $replacement = $p['replacement'] ?? null;
            if (!ComplaintExecutionRules::replacementOpen($replacement)) {
                continue;
            }
            $this->progress->saveReplacement($p['id'], ['cancelledAt' => $now] + $replacement);
            $this->notifier->replacement(true, $row, ComplaintExecutionRules::replacementCancelled($p, $complaintId, Uuid::randomHex(), $reason), $context);
            if (($replacement['kind'] ?? null) === ComplaintExecutionRules::KIND_SUPPLIER && ($replacement['supplierOrderNumber'] ?? null) !== null) {
                $supplierOrders[] = $replacement['supplierOrderNumber'];
            }
            ++$count;
        }
        if ($count === 0) {
            return 0;
        }
        if ($supplierOrders !== []) {
            $this->notifier->raiseTask($row, TaskRules::COMPLAINT_EXECUTE, 'Ersatzbestellung beim Lieferanten stornieren: ' . implode(', ', array_unique($supplierOrders)));
        }
        $this->orderFileService->log(Uuid::fromBytesToHex((string) $row['ordo_order_id']), 'complaint_replacement_cancelled', \sprintf('%s: Ersatz zurückgenommen – %s', $row['number'], $reason),
            ['complaintId' => $complaintId, 'positions' => $count, 'supplierOrders' => $supplierOrders], $context);

        return $count;
    }

    /** Von Hand abschließen; ein noch nicht versendeter Ersatz wird zurückgenommen. */
    public function resolve(string $complaintId, ?string $reason, array $actor, Context $context): void
    {
        $this->complaints->resolve($complaintId, $reason, $actor, $context);
        $this->cancelReplacements($complaintId, 'Reklamation abgeschlossen' . ($reason !== null ? ': ' . trim($reason) : ''), $context);
    }

    /**
     * Regulierung über Pecunia (5.7.7) – nach `decide` bzw. „Regulierung anstoßen“. Ohne Pecunia bzw. bei einer Exception
     * bleibt die Reklamation `decided`, Aufgabe `complaint_execute`; `null`.
     *
     * @return array<string, mixed>|null gespeichertes `settlement`
     */
    public function settle(string $complaintId, Context $context): ?array
    {
        $complaintId = strtolower($complaintId);
        $row = $this->complaints->row($complaintId);
        $args = ComplaintExecutionRules::settleArgs($row, $this->complaints->positions($complaintId));
        if ($args === null || !\in_array($row['state'], [ComplaintRules::DECIDED, ComplaintRules::EXECUTING], true)) {
            throw new \DomainException('Regulierung nur bei entschiedener Reklamation mit Preisnachlass bzw. Gutschrift.');
        }
        $ordoOrderId = Uuid::fromBytesToHex((string) $row['ordo_order_id']);
        if ($this->settlement === null || !method_exists($this->settlement, 'settle')) {
            $this->notifier->raiseTask($row, TaskRules::COMPLAINT_EXECUTE, 'Von Hand regulieren (Pecunia fehlt)');
            $this->orderFileService->log($ordoOrderId, 'complaint_settle_manual', \sprintf('%s: Regulierung von Hand (Pecunia nicht installiert)', $row['number']), ['complaintId' => $complaintId], $context);

            return null;
        }
        try {
            $result = $this->settlement->settle(
                $complaintId,
                Uuid::fromBytesToHex((string) $row['order_id']),
                $args['positions'],
                $args['type'],
                $args['amount'],
                $args['percent'],
                $args['reason'],
                $context,
                $args['complaintNumber'],
            );
        } catch (\Throwable $e) {
            $this->logger->warning('Ordo: Regulierung über Pecunia fehlgeschlagen', ['complaint' => $row['number'], 'exception' => $e->getMessage()]);
            $this->notifier->raiseTask($row, TaskRules::COMPLAINT_EXECUTE, 'Regulierung fehlgeschlagen – von Hand regulieren bzw. erneut anstoßen: ' . mb_substr($e->getMessage(), 0, 200));
            $this->orderFileService->log($ordoOrderId, 'complaint_settle_failed', \sprintf('%s: Regulierung fehlgeschlagen – %s', $row['number'], $e->getMessage()),
                ['complaintId' => $complaintId] + $args, $context);

            return null;
        }

        return $this->progress->applySettlement($complaintId, \is_array($result) ? $result : [], 'settle', $context);
    }
}
