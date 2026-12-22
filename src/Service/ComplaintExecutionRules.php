<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

/**
 * Reklamationen – Ausführung (Vertrag admin-api.md 1.10, 5.7.6–5.7.8): reine Regeln ohne Shopware für die losen
 * Aufrufe an LieferLotse (Mängelrüge, Ersatzbestellung), Opus (Ersatz anfordern/zurücknehmen), Pecunia (Regulierung)
 * und Vectura (Schaden, Ersatzsendung). Gespeichert und aufgerufen wird in ComplaintExecutionService.
 */
final class ComplaintExecutionRules
{
    /** Fotos einer Mängelrüge zusammen höchstens (LieferLotse SupplierComplaintService::MAX_ATTACHMENT_BYTES). */
    public const MAX_NOTICE_BYTES = 15 * 1024 * 1024;

    public const KIND_OPUS = 'opus';
    public const KIND_SUPPLIER = 'supplier';
    public const KIND_MANUAL = 'manual';

    /** LieferLotse `manualTask` ohne Empfänger. */
    public const MANUAL_TASK = 'complaint_by_phone_or_portal';

    public const SETTLE_TYPES = ['price_reduction', 'credit_full'];

    /** Pecunia `refundState`. */
    public const REFUND_DONE = 'done';
    /** Pecunias Regulierungsseite (ab 0.8.0); nur verlinken, wenn die Route im Admin existiert */
    public const RELEASE_ROUTE = 'ld.pecunia.settlement';

    private function __construct()
    {
    }

    /**
     * Anfrage an LieferLotse `notify()` für einen Lieferanten (5.7.6).
     *
     * @param array<string, mixed>       $row       ComplaintService::row()
     * @param list<array<string, mixed>> $positions ComplaintService::positions()
     * @param list<string>               $mediaIds
     *
     * @return array<string, mixed>
     */
    public static function notifyRequest(array $row, array $positions, string $supplierId, string $complaintId, string $orderId, ?string $note, array $mediaIds): array
    {
        $own = array_values(array_filter($positions, static fn (array $p): bool => $p['target'] === 'supplier' && $p['supplierId'] === strtolower($supplierId)));
        if ($own === []) {
            throw new \InvalidArgumentException('Lieferant hat keine Position in dieser Reklamation.');
        }
        $text = trim((string) $row['description']);
        if ($note !== null && trim($note) !== '') {
            $text .= "\n\n" . trim($note);
        }

        return [
            'supplierId' => strtolower($supplierId),
            'orderId' => $orderId,
            'reference' => $own[0]['reference'],
            'complaintId' => $complaintId,
            'positions' => array_map(static fn (array $p): array => [
                'orderLineItemId' => $p['orderLineItemId'],
                'quantity' => $p['quantity'],
                'positionReference' => $p['positionNumber'],
                'label' => $p['label'],
            ], $own),
            'problemType' => (string) $row['problem_type'],
            'text' => $text,
            'mediaIds' => array_values($mediaIds),
            'deadline' => \is_string($row['deadline_at'] ?? null) && $row['deadline_at'] !== '' ? substr($row['deadline_at'], 0, 10) : null,
        ];
    }

    /**
     * Fotos für die Mängelrüge: nur Fotos dieser Reklamation, zusammen höchstens 15 MB (sonst 400).
     *
     * @param list<mixed>                                         $wanted  mediaIds der Anfrage (null = alle)
     * @param list<array{id: string, size: int, mimeType: string}> $media  ComplaintService::media()
     *
     * @return list<string>
     */
    public static function noticeMedia(?array $wanted, array $media): array
    {
        $byId = [];
        foreach ($media as $m) {
            $byId[strtolower($m['id'])] = (int) $m['size'];
        }
        $ids = $wanted === null ? array_keys($byId) : array_values(array_unique(array_map(static fn ($id) => strtolower((string) $id), $wanted)));
        $total = 0;
        foreach ($ids as $id) {
            if (!isset($byId[$id])) {
                throw new \InvalidArgumentException('Foto gehört nicht zu dieser Reklamation.');
            }
            $total += $byId[$id];
        }
        if ($total > self::MAX_NOTICE_BYTES) {
            throw new \InvalidArgumentException('Die Fotos sind zusammen größer als 15 MB. Bitte weniger oder kleinere Fotos auswählen.');
        }

        return $ids;
    }

    /**
     * Werte von `ordo.complaint.replacement_requested` je Position (5.7.9).
     *
     * @param array<string, mixed> $row
     * @param array<string, mixed> $position
     *
     * @return array<string, mixed>
     */
    public static function replacementRequested(array $row, array $position, string $complaintId, string $orderId, string $eventId, ?string $reason, ?string $dueDate, string $requestedAt): array
    {
        return [
            'eventId' => $eventId,
            'complaintId' => $complaintId,
            'complaintNumber' => (string) $row['number'],
            'orderId' => $orderId,
            'orderLineItemId' => $position['orderLineItemId'],
            'positionNumber' => $position['positionNumber'],
            'baseNumber' => $position['positionNumber'],
            'reference' => $position['reference'],
            'counter' => $position['counter'],
            'quantity' => $position['quantity'],
            'reason' => $reason ?? (string) ($row['decision_reason'] ?? ''),
            'problemType' => (string) $row['problem_type'],
            'target' => $position['target'],
            'dueDate' => $dueDate,
            'requestedAt' => $requestedAt,
        ];
    }

    /**
     * Werte von `ordo.complaint.replacement_cancelled` (5.7.9).
     *
     * @param array<string, mixed> $position
     *
     * @return array<string, mixed>
     */
    public static function replacementCancelled(array $position, string $complaintId, string $eventId, string $reason): array
    {
        return [
            'eventId' => $eventId,
            'complaintId' => $complaintId,
            'orderLineItemId' => $position['orderLineItemId'],
            'reference' => $position['reference'],
            'reason' => $reason,
        ];
    }

    /** Ersatz angefordert und weder zurückgenommen noch versendet? */
    public static function replacementOpen(?array $replacement): bool
    {
        return \is_array($replacement) && ($replacement['cancelledAt'] ?? null) === null && ($replacement['shippedAt'] ?? null) === null;
    }

    /** Ersatz fertig produziert und noch nicht versendet (1.38.2, Testtag R-1): `readyAt` gesetzt, offen. */
    public static function replacementReady(?array $replacement): bool
    {
        return self::replacementOpen($replacement) && ($replacement['readyAt'] ?? null) !== null;
    }

    /**
     * Zeile für `ordo.shipping_overview::replacementsReady` (1.38.2, 5.7.8) aus einer Reklamationsposition samt Reklamation;
     * null, wenn der Ersatz nicht versandbereit ist oder die Reklamation erledigt ist.
     *
     * @param array<string, mixed> $row Spalten complaintId, complaintNumber, state, orderId, orderNumber, orderLineItemId,
     *                                  positionNumber, reference, label, quantity, replacement (JSON)
     *
     * @return array<string, mixed>|null
     */
    public static function readyReplacement(array $row): ?array
    {
        $replacement = \is_string($row['replacement'] ?? null) ? json_decode($row['replacement'], true) : ($row['replacement'] ?? null);
        if (($row['state'] ?? null) === ComplaintRules::RESOLVED || !\is_array($replacement) || !self::replacementReady($replacement)) {
            return null;
        }

        return [
            'complaintId' => (string) $row['complaintId'],
            'complaintNumber' => (string) $row['complaintNumber'],
            'orderId' => (string) $row['orderId'],
            'orderNumber' => $row['orderNumber'] ?? null,
            'orderLineItemId' => (string) $row['orderLineItemId'],
            'positionNumber' => $row['positionNumber'] ?? null,
            'reference' => (string) ($replacement['jobNumber'] ?? $row['reference']),
            'label' => $row['label'] ?? null,
            'quantity' => (int) $row['quantity'],
            'readyAt' => (string) $replacement['readyAt'],
            'dueDate' => $replacement['dueDate'] ?? null,
        ];
    }

    /** Ersatz angefordert (und nicht zurückgenommen)? */
    public static function replacementActive(?array $replacement): bool
    {
        return \is_array($replacement) && ($replacement['cancelledAt'] ?? null) === null;
    }

    /**
     * Argumente für Pecunia `settle()` (5.7.7): brutto-Betrag **oder** Prozent bei `price_reduction`, beide null bei
     * `credit_full`. `null`, wenn die Entscheidung keine Regulierung ist.
     *
     * @param array<string, mixed>       $row
     * @param list<array<string, mixed>> $positions
     *
     * @return array{positions: list<array{orderLineItemId: string, quantity: int}>, type: string, amount: ?float, percent: ?float, reason: string, complaintNumber: string}|null
     */
    public static function settleArgs(array $row, array $positions): ?array
    {
        $type = $row['resolution'] ?? null;
        if (!\in_array($type, self::SETTLE_TYPES, true)) {
            return null;
        }
        $percent = $row['decision_percent'] !== null && $row['decision_percent'] !== '' ? (float) $row['decision_percent'] : null;
        $amount = $row['decision_amount_gross'] !== null && $row['decision_amount_gross'] !== '' ? round((float) $row['decision_amount_gross'], 2) : null;
        if ($type === 'credit_full') {
            $percent = null;
            $amount = null;
        } elseif ($percent !== null) {
            $amount = null;
        }

        return [
            'positions' => array_map(static fn (array $p): array => ['orderLineItemId' => $p['orderLineItemId'], 'quantity' => (int) $p['quantity']], $positions),
            'type' => (string) $type,
            'amount' => $amount,
            'percent' => $percent,
            'reason' => (string) ($row['decision_reason'] ?? ''),
            'complaintNumber' => (string) $row['number'],
        ];
    }

    /**
     * Rückgabe von `settle()` bzw. `pecunia.complaint.settled` auf die gespeicherten Felder kürzen.
     *
     * @param array<string, mixed> $result
     *
     * @return array<string, mixed>
     */
    public static function settlement(array $result, string $at): array
    {
        $str = static fn (mixed $v): ?string => \is_string($v) && $v !== '' ? $v : null;
        $num = static fn (mixed $v): ?float => is_numeric($v) ? round((float) $v, 2) : null;
        $documentId = $str($result['documentId'] ?? null);

        return [
            'documentId' => $documentId !== null ? strtolower($documentId) : null,
            'documentNumber' => $str($result['documentNumber'] ?? null),
            'documentType' => $str($result['documentType'] ?? null),
            'documentTechnicalName' => $str($result['documentTechnicalName'] ?? null),
            'amountGross' => $num($result['amountGross'] ?? null),
            'amountNet' => $num($result['amountNet'] ?? null),
            'currencyIsoCode' => $str($result['currencyIsoCode'] ?? null),
            'refund' => $str($result['refund'] ?? null),
            'refundState' => $str($result['refundState'] ?? null) ?? self::REFUND_DONE,
            'settledAt' => $at,
        ];
    }

    /**
     * Grund der automatischen Wechsel (`decided → executing`, `executing → resolved`) für die Historie, damit man sieht,
     * wer sie ausgelöst hat (Befund 5 aus dem gemeinsamen Reklamationstest). `$source` ist das Ereignis bzw. der Aufruf.
     */
    public static function automaticReason(string $action, string $source): string
    {
        $pecunia = \in_array($source, ['settle', 'pecunia.complaint.settled'], true);
        if ($action === ComplaintRules::EXECUTE) {
            return $pecunia ? 'Regulierung gebucht (Pecunia)' : 'Ausführung gestartet';
        }

        return match (true) {
            $source === 'pecunia.refund.completed' => 'Erstattung erledigt (Pecunia)',
            $pecunia => 'Regulierung erledigt (Pecunia)',
            $source === StageEvents::VECTURA_SHIPPED => 'Ersatz versendet (Vectura)',
            $source === 'supplier_reply' => 'Ersatz versendet (Lieferant)',
            default => 'Alle Ausführungen erledigt',
        };
    }

    /**
     * `pecunia.refund.completed` (5.7.7): Erstattung erledigt. Pecunia schickt danach kein neues `settled`, deshalb kommt
     * die Art aus `method` (mollie|transfer) nach `refund`; aus „transfer_pending“ wird so „transfer“. Andere Werte
     * lassen `refund` stehen.
     *
     * @param array<string, mixed> $settlement
     *
     * @return array<string, mixed>
     */
    public static function refundCompleted(array $settlement, ?string $method, string $at): array
    {
        $settlement['refundState'] = self::REFUND_DONE;
        $settlement['refundMethod'] = $method;
        $settlement['refundedAt'] = $at;
        if (\in_array($method, ['mollie', 'transfer'], true)) {
            $settlement['refund'] = $method;
        }

        return $settlement;
    }

    /**
     * Link der Aufgabe `complaint_refund_open` auf Pecunias Regulierungsseite (Route `ld.pecunia.settlement`, ab
     * Pecunia 0.8.0; Rechte ld_pecunia.viewer oder ld_pecunia.refund). Die Administration zeigt ihn nur, wenn
     * `$router.resolve()` die Route kennt, sonst bleibt die Aufgabe ohne Link.
     */
    public static function refundReleaseUrl(?string $complaintNumber, ?string $refundState): ?string
    {
        if ($complaintNumber === null || trim($complaintNumber) === '') {
            return null;
        }

        return \sprintf('#/ld/pecunia/settlement?state=%s&complaint=%s', $refundState === 'failed' ? 'failed' : 'pending', rawurlencode(trim($complaintNumber)));
    }

    /**
     * Gleiche Regulierung (Beleg, Betrag, Erstattung)? Dann nichts erneut übernehmen.
     *
     * @param array<string, mixed> $a
     * @param array<string, mixed> $b
     */
    public static function sameSettlement(array $a, array $b): bool
    {
        foreach (['documentId', 'amountGross', 'refund', 'refundState'] as $key) {
            if (($a[$key] ?? null) !== ($b[$key] ?? null)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Sind alle Ausführungen fertig (executing → resolved, 5.7.2)? Neuproduktion: jede nicht zurückgenommene Ersatz-
     * anforderung versendet; Regulierung: Erstattung `done`.
     *
     * @param list<array<string, mixed>> $positions
     * @param array<string, mixed>|null  $settlement
     */
    public static function finished(?string $resolution, array $positions, ?array $settlement): bool
    {
        if ($resolution === 'reproduction') {
            $active = array_filter($positions, static fn (array $p): bool => self::replacementActive($p['replacement'] ?? null));
            if ($active === []) {
                return false;
            }
            foreach ($active as $p) {
                if (($p['replacement']['shippedAt'] ?? null) === null) {
                    return false;
                }
            }

            return true;
        }
        if (\in_array($resolution, self::SETTLE_TYPES, true)) {
            return \is_array($settlement) && ($settlement['refundState'] ?? null) === self::REFUND_DONE;
        }

        return false;
    }

    /** Ist ein Opus- bzw. Vectura-Ereignis einer Reklamation zugeordnet (Ersatzjob, Ersatzsendung)? */
    public static function complaintIdOf(array $data): ?string
    {
        // U-2 (5.32): Opus bündelt nicht mehr, `complaintId` steht direkt im Ereignis (Opus `opus.job.*`, Vectura `ld_vectura.pickup.ready`)
        $id = $data['complaintId'] ?? null;
        if (!\is_string($id)) {
            return null;
        }
        $id = strtolower(trim($id));

        return preg_match('/^[0-9a-f]{32}$/', $id) === 1 ? $id : null;
    }

    /**
     * Schadensmeldung von Vectura an `damageReports` anhängen; gleiche `eventId` nur einmal (5.7.8).
     *
     * @param list<array<string, mixed>> $reports
     * @param array<string, mixed>       $payload
     *
     * @return list<array<string, mixed>>|null null = schon vorhanden
     */
    public static function addDamageReport(array $reports, array $payload): ?array
    {
        $eventId = \is_string($payload['eventId'] ?? null) ? $payload['eventId'] : null;
        foreach ($reports as $r) {
            if ($eventId !== null && ($r['eventId'] ?? null) === $eventId) {
                return null;
            }
        }
        $reports[] = [
            'eventId' => $eventId,
            'shipmentId' => $payload['shipmentId'] ?? null,
            'damageReportId' => $payload['damageReportId'] ?? null,
            'carrierKey' => $payload['carrierKey'] ?? null,
            'trackingCodes' => \is_array($payload['trackingCodes'] ?? null) ? array_values($payload['trackingCodes']) : [],
            'reportedAt' => $payload['reportedAt'] ?? null,
            'carrierReference' => $payload['carrierReference'] ?? null,
            'actorName' => $payload['actorName'] ?? null,
            'occurredAt' => $payload['occurredAt'] ?? null,
        ];

        return $reports;
    }

    /**
     * Sendungen von Vectura (`forOrder`) zu den Positionen eines Transportschadens: nicht storniert, mit einer der Positionen.
     *
     * @param list<array<string, mixed>> $shipments
     * @param list<string>               $lineItemIds
     *
     * @return list<string>
     */
    public static function damageShipmentIds(array $shipments, array $lineItemIds): array
    {
        $ids = [];
        foreach ($shipments as $s) {
            if (($s['status'] ?? null) === 'cancelled' || !\is_string($s['shipmentId'] ?? null)) {
                continue;
            }
            foreach (\is_array($s['lineItems'] ?? null) ? $s['lineItems'] : [] as $item) {
                if (\in_array(strtolower((string) ($item['orderLineItemId'] ?? '')), $lineItemIds, true)) {
                    $ids[] = strtolower($s['shipmentId']);
                    break;
                }
            }
        }

        return array_values(array_unique($ids));
    }
}
