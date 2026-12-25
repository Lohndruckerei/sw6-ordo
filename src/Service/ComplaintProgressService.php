<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Reklamationen – Rückmeldungen (Vertrag admin-api.md 1.10, 5.7.6–5.7.9): ordnet Ereignisse von Opus (`opus.*` mit
 * `complaintId`), Vectura (`ld_vectura.shipment.shipped|cancelled` mit `complaintId`, `ld_vectura.damage.reported`) und
 * Pecunia (`pecunia.complaint.settled`, `pecunia.refund.released|completed`) **der Reklamation** zu, nie der Position
 * (keine Mehrmenge, kein Stand). Setzt `executing` → `resolved`, sobald alle Ausführungen fertig sind.
 * Nur Namen und Werte, keine Fremdklassen; ohne das andere Plugin kommen die Ereignisse nie. Die `on…`-Wege werfen nie.
 */
class ComplaintProgressService
{
    private const AUTOMATIC = ['type' => 'automatic', 'name' => 'Automatik', 'owner' => 'system'];

    public function __construct(
        private readonly Connection $connection,
        private readonly ComplaintService $complaints,
        private readonly ComplaintNotifier $notifier,
        private readonly OrderFileService $orderFileService,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Ersatz versendet (Vectura `shipped` mit `complaintId` bzw. Versandmeldung einer Ersatzbestellung): `replacement.shippedAt`,
     * Sendungen und Sendungsnummern an der Reklamationsposition; alle versendet → `replacementShippedAt`, ggf. erledigt.
     *
     * @param list<string> $lineItemIds
     * @param list<string> $shipmentIds
     * @param list<string> $trackingCodes
     *
     * @return int Anzahl Positionen, die dadurch als versendet gelten
     */
    public function recordShipped(string $complaintId, array $lineItemIds, array $shipmentIds, array $trackingCodes, ?string $occurredAt, string $source, Context $context): int
    {
        $row = $this->complaints->row($complaintId);
        $complaintId = strtolower($complaintId);
        $lineItemIds = array_map('strtolower', $lineItemIds);
        $at = $occurredAt ?? (new \DateTimeImmutable())->format(\DATE_ATOM);
        $count = 0;
        foreach ($this->complaints->positions($complaintId) as $p) {
            if ($lineItemIds !== [] && !\in_array(strtolower($p['orderLineItemId']), $lineItemIds, true)) {
                continue;
            }
            $replacement = $p['replacement'] ?? null;
            if (!ComplaintExecutionRules::replacementActive($replacement)) {
                continue;
            }
            if (($replacement['shippedAt'] ?? null) === null) {
                $replacement['shippedAt'] = $at;
                ++$count;
            }
            $replacement['shipmentIds'] = array_values(array_unique([...($replacement['shipmentIds'] ?? []), ...$shipmentIds]));
            $replacement['trackingCodes'] = array_values(array_unique([...($replacement['trackingCodes'] ?? []), ...$trackingCodes]));
            $this->connection->update('ld_ordo_complaint_position', [
                'replacement' => json_encode($replacement, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE),
                'shipment_ids' => json_encode(array_values(array_unique([...$p['shipmentIds'], ...$shipmentIds])), \JSON_THROW_ON_ERROR),
                'updated_at' => self::now(),
            ], ['id' => Uuid::fromHexToBytes($p['id'])]);
        }
        $positions = $this->complaints->positions($complaintId);
        $active = array_filter($positions, static fn (array $p): bool => ComplaintExecutionRules::replacementActive($p['replacement'] ?? null));
        $all = $active !== [] && array_filter($active, static fn (array $p): bool => ($p['replacement']['shippedAt'] ?? null) === null) === [];
        if ($all && $row['replacement_shipped_at'] === null) {
            $this->connection->update('ld_ordo_complaint', ['replacement_shipped_at' => self::now(), 'updated_at' => self::now()], ['id' => Uuid::fromHexToBytes($complaintId)]);
        }
        $this->orderFileService->log(self::hex($row['ordo_order_id']), 'complaint_replacement_shipped', \sprintf(
            '%s: Ersatz versendet%s%s',
            $row['number'],
            $trackingCodes !== [] ? ' (' . implode(', ', $trackingCodes) . ')' : '',
            $all ? ' – alle Ersatzpositionen versendet' : '',
        ), ['complaintId' => $complaintId, 'lineItemIds' => $lineItemIds, 'shipmentIds' => $shipmentIds, 'trackingCodes' => $trackingCodes, 'source' => $source], $context);
        $this->checkFinished($complaintId, $source, $context);

        return $count;
    }

    /**
     * Ergebnis von Pecunia `settle()` bzw. `pecunia.complaint.settled` speichern (5.7.7): `settlement`, Protokoll,
     * `decided` → `executing`; Erstattung `done` → erledigt, `pending`/`failed` → Aufgabe `complaint_refund_open`.
     *
     * @param array<string, mixed> $result
     *
     * @return array<string, mixed> gespeichertes `settlement`
     */
    public function applySettlement(string $complaintId, array $result, string $source, Context $context): array
    {
        $complaintId = strtolower($complaintId);
        $row = $this->complaints->row($complaintId);
        $settlement = ComplaintExecutionRules::settlement($result, (new \DateTimeImmutable())->format(\DATE_ATOM));
        $stored = \is_string($row['settlement']) ? json_decode($row['settlement'], true) : null;
        if (\is_array($stored) && ComplaintExecutionRules::sameSettlement($stored, $settlement)) {
            // Pecunia sendet `pecunia.complaint.settled` schon innerhalb von settle(): nur einmal übernehmen
            return $stored;
        }
        $this->connection->update('ld_ordo_complaint', [
            'settlement' => json_encode($settlement, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE),
            'updated_at' => self::now(),
        ], ['id' => Uuid::fromHexToBytes($complaintId)]);
        $this->orderFileService->log(self::hex($row['ordo_order_id']), 'complaint_settled', \sprintf(
            '%s: reguliert%s%s – Erstattung %s',
            $row['number'],
            $settlement['documentNumber'] !== null ? ' (Beleg ' . $settlement['documentNumber'] . ')' : '',
            $settlement['amountGross'] !== null ? \sprintf(', %.2f %s brutto', $settlement['amountGross'], $settlement['currencyIsoCode'] ?? '') : '',
            ($settlement['refund'] ?? '–') . '/' . $settlement['refundState'],
        ), ['complaintId' => $complaintId, 'source' => $source] + $settlement, $context);
        $this->notifier->resolveTask($row, TaskRules::COMPLAINT_EXECUTE, 'Regulierung gebucht');
        if ($row['state'] === ComplaintRules::DECIDED) {
            $this->complaints->move($complaintId, ComplaintRules::EXECUTE, ComplaintExecutionRules::automaticReason(ComplaintRules::EXECUTE, $source), self::AUTOMATIC, $context, $source);
        }
        if ($settlement['refundState'] === ComplaintExecutionRules::REFUND_DONE) {
            $this->notifier->resolveTask($row, TaskRules::COMPLAINT_REFUND_OPEN, 'Erstattung erledigt');
            $this->checkFinished($complaintId, $source, $context);
        } else {
            $this->notifier->raiseTask($row, TaskRules::COMPLAINT_REFUND_OPEN, \sprintf('Erstattung offen (%s, %s)', $settlement['refund'] ?? '–', $settlement['refundState']), [
                'refund' => $settlement['refund'],
                'refundState' => $settlement['refundState'],
                'amountGross' => $settlement['amountGross'],
                'currencyIsoCode' => $settlement['currencyIsoCode'],
                'releaseRoute' => ComplaintExecutionRules::RELEASE_ROUTE,
                'releaseUrl' => ComplaintExecutionRules::refundReleaseUrl(isset($row['number']) ? (string) $row['number'] : null, (string) $settlement['refundState']),
            ]);
        }

        return $settlement;
    }

    /** `executing` → `resolved`, wenn alle Ausführungen fertig sind (5.7.2). */
    public function checkFinished(string $complaintId, string $source, Context $context): bool
    {
        $row = $this->complaints->row($complaintId);
        if ($row['state'] !== ComplaintRules::EXECUTING) {
            return false;
        }
        $settlement = \is_string($row['settlement']) ? json_decode($row['settlement'], true) : null;
        if (!ComplaintExecutionRules::finished($row['resolution'], $this->complaints->positions($complaintId), \is_array($settlement) ? $settlement : null)) {
            return false;
        }
        $this->complaints->move($complaintId, ComplaintRules::FINISH, ComplaintExecutionRules::automaticReason(ComplaintRules::FINISH, $source), self::AUTOMATIC, $context, $source);

        return true;
    }

    /**
     * Ersatz an einer Reklamationsposition speichern (`replacement`, 5.7.14).
     *
     * @param array<string, mixed> $replacement
     */
    public function saveReplacement(string $complaintPositionId, array $replacement): void
    {
        $this->connection->update('ld_ordo_complaint_position', [
            'replacement' => json_encode($replacement, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE),
            'updated_at' => self::now(),
        ], ['id' => Uuid::fromHexToBytes($complaintPositionId)]);
    }

    // ------------------------------------------------------------------ Ereignisse der anderen Plugins

    /**
     * `opus.*` mit `complaintId` (Opus 0.14): `job.created` verknüpft `jobId`/`jobNumber` mit `replacement`,
     * `job.finished` → `replacement.readyAt` (versandbereit, 1.38.2), `job.cancelled` und ab 1.40 `step.problem_reported` → Aufgabe `complaint_execute` (`step.unblocked` erledigt die Problem-Aufgabe), Grund bzw. Problemtext in `data.text` und im Text (`data.message`), alles andere nur Protokoll. Zuordnung über `complaintId` + `jobId`.
     *
     * @param array<string, mixed> $data
     */
    public function onOpus(string $name, array $data, Context $context): void
    {
        $this->safely($name, function () use ($name, $data, $context): void {
            $complaintId = ComplaintExecutionRules::complaintIdOf($data);
            $row = $complaintId !== null ? $this->find($complaintId) : null;
            if ($row === null) {
                return;
            }
            $jobId = \is_string($data['jobId'] ?? null) ? strtolower($data['jobId']) : null;
            $jobNumber = \is_string($data['jobNumber'] ?? null) ? $data['jobNumber'] : null;
            $lineItemIds = StageEvents::lineItemIds($data);
            foreach ($this->complaints->positions($complaintId) as $p) {
                $replacement = $p['replacement'] ?? null;
                if (!\is_array($replacement)) {
                    continue;
                }
                $match = $jobId !== null && ($replacement['jobId'] ?? null) === $jobId;
                if (!$match && $name === 'opus.job.created' && ($replacement['jobId'] ?? null) === null) {
                    $match = \in_array(strtolower($p['orderLineItemId']), $lineItemIds, true) || ($jobNumber !== null && $jobNumber === $p['reference']);
                }
                if (!$match) {
                    continue;
                }
                if ($name === 'opus.job.created') {
                    $this->saveReplacement($p['id'], ['jobId' => $jobId, 'jobNumber' => $jobNumber] + $replacement);
                    $this->notifier->resolveTask($row, TaskRules::COMPLAINT_EXECUTE, 'Opus hat den Ersatz-Job angelegt');
                } elseif ($name === 'opus.job.finished' && ComplaintExecutionRules::replacementOpen($replacement) && ($replacement['readyAt'] ?? null) === null) {
                    // 1.38.2 (Testtag R-1): Ersatz fertig → versandbereit; Vectura liest ihn über ordo.shipping_overview::replacementsReady
                    $this->saveReplacement($p['id'], ['readyAt' => (new \DateTimeImmutable())->format(\DATE_ATOM)] + $replacement);
                } elseif ($name === 'opus.job.cancelled' && ComplaintExecutionRules::replacementOpen($replacement)) {
                    $text = self::problemText($data);
                    $this->notifier->raiseTask($row, TaskRules::COMPLAINT_EXECUTE, \sprintf('Opus-Job %s abgebrochen%s – Ersatz prüfen', $jobNumber ?? $p['reference'], $text !== null ? ' (' . $text . ')' : ''),
                        ['jobId' => $jobId] + ($text !== null ? ['text' => $text] : []));
                } elseif ($name === 'opus.step.problem_reported' && ComplaintExecutionRules::replacementOpen($replacement)) {
                    // B1 (Testtag 20.12.): Problem am Ersatz-Job erreicht den Kundenservice (StageEvents/PathSubscriber übergehen REKLA_-Jobs)
                    $text = self::problemText($data);
                    $this->notifier->raiseTask($row, TaskRules::COMPLAINT_EXECUTE, \sprintf('Problem am Ersatz-Job %s%s', $jobNumber ?? $p['reference'], $text !== null ? ': ' . $text : ''),
                        ['jobId' => $jobId, 'step' => self::STEP_OPUS_PROBLEM] + ($text !== null ? ['text' => $text] : []));
                } elseif ($name === 'opus.step.unblocked') {
                    $open = $this->notifier->openTask($row, TaskRules::COMPLAINT_EXECUTE);
                    if ($open !== null && ($open['data']['step'] ?? null) === self::STEP_OPUS_PROBLEM && ($open['data']['jobId'] ?? null) === $jobId) {
                        $this->notifier->resolveTask($row, TaskRules::COMPLAINT_EXECUTE, 'Problem am Ersatz-Job in Opus gelöst');
                    }
                }
            }
            $this->orderFileService->log(self::hex($row['ordo_order_id']), 'complaint_opus_event', \sprintf(
                '%s: %s%s', $row['number'], self::OPUS_TEXTS[$name] ?? $name, $jobNumber !== null ? ' (' . $jobNumber . ')' : ''
            ), ['complaintId' => $complaintId, 'name' => $name, 'jobId' => $jobId, 'jobNumber' => $jobNumber, 'eventId' => $data['eventId'] ?? null], $context);
        });
    }

    /**
     * Vectura-Sendung mit `complaintId` (5.7.8): `shipped` → Ersatz versendet; ab B1 (Testtag 20.12.) `cancelled` und `exception` → Aufgabe `complaint_execute`.
     *
     * @param array<string, mixed> $payload
     */
    public function onVectura(string $key, array $payload, Context $context): void
    {
        $this->safely($key, function () use ($key, $payload, $context): void {
            $complaintId = ComplaintExecutionRules::complaintIdOf($payload);
            $row = $complaintId !== null ? $this->find($complaintId) : null;
            if ($row === null) {
                return;
            }
            $shipmentId = \is_string($payload['shipmentId'] ?? null) ? strtolower($payload['shipmentId']) : null;
            $codes = array_values(array_filter(array_map('strval', \is_array($payload['trackingCodes'] ?? null) ? $payload['trackingCodes'] : [])));
            if ($key === StageEvents::VECTURA_SHIPPED) {
                $open = $this->notifier->openTask($row, TaskRules::COMPLAINT_EXECUTE);
                if ($open !== null && ($open['data']['step'] ?? null) === 'replacement_shipment_cancelled') {
                    $this->notifier->resolveTask($row, TaskRules::COMPLAINT_EXECUTE, 'Ersatz neu versendet');
                }
                $this->recordShipped($complaintId, StageEvents::lineItemIds($payload), $shipmentId !== null ? [$shipmentId] : [], $codes,
                    \is_string($payload['occurredAt'] ?? null) ? $payload['occurredAt'] : null, $key, $context);
            } elseif ($key === 'ld_vectura.shipment.cancelled') {
                $this->orderFileService->log(self::hex($row['ordo_order_id']), 'complaint_replacement_shipment_cancelled', \sprintf('%s: Ersatzsendung storniert', $row['number']),
                    ['complaintId' => $complaintId, 'shipmentId' => $shipmentId, 'eventId' => $payload['eventId'] ?? null], $context);
                // B1: der Ersatz kommt so nie beim Kunden an → Kundenservice entscheidet (neu versenden oder Reklamation abschließen)
                $this->notifier->raiseTask($row, TaskRules::COMPLAINT_EXECUTE, 'Ersatzsendung storniert – Ersatz neu versenden oder Reklamation abschließen',
                    ['shipmentId' => $shipmentId, 'step' => 'replacement_shipment_cancelled']);
            } elseif ($key === 'ld_vectura.shipment.exception') {
                // B1: Zustellproblem der Ersatzsendung (nicht zustellbar, Rücklauf)
                $this->notifier->raiseTask($row, TaskRules::COMPLAINT_EXECUTE, 'Zustellproblem bei der Ersatzsendung – mit dem Kunden klären',
                    ['shipmentId' => $shipmentId, 'trackingCodes' => $codes, 'step' => 'replacement_shipment_exception']);
                $this->orderFileService->log(self::hex($row['ordo_order_id']), 'complaint_replacement_shipment_exception', \sprintf('%s: Zustellproblem bei der Ersatzsendung', $row['number']),
                    ['complaintId' => $complaintId, 'shipmentId' => $shipmentId, 'trackingCodes' => $codes, 'eventId' => $payload['eventId'] ?? null], $context);
            }
        });
    }

    /**
     * `ld_vectura.damage.reported` (5.7.8): an `damageReports` anhängen, Duplikate an der `eventId`.
     *
     * @param array<string, mixed> $payload
     */
    public function onDamage(array $payload, Context $context): void
    {
        $this->safely('ld_vectura.damage.reported', function () use ($payload, $context): void {
            $complaintId = ComplaintExecutionRules::complaintIdOf($payload);
            $row = $complaintId !== null ? $this->find($complaintId) : null;
            if ($row === null) {
                return;
            }
            $reports = \is_string($row['damage_reports']) ? (json_decode($row['damage_reports'], true) ?: []) : [];
            $reports = ComplaintExecutionRules::addDamageReport($reports, $payload);
            if ($reports === null) {
                return;
            }
            $this->connection->update('ld_ordo_complaint', [
                'damage_reports' => json_encode($reports, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE),
                'updated_at' => self::now(),
            ], ['id' => Uuid::fromHexToBytes($complaintId)]);
            $this->orderFileService->log(self::hex($row['ordo_order_id']), 'complaint_damage_reported', \sprintf(
                '%s: Schaden beim Versanddienstleister gemeldet%s',
                $row['number'],
                \is_string($payload['carrierReference'] ?? null) ? ' (Aktenzeichen ' . $payload['carrierReference'] . ')' : '',
            ), ['complaintId' => $complaintId] + end($reports), $context);
        });
    }

    /**
     * Pecunia (5.7.7): `complaint.settled` → `settlement` (auch erneut), `refund.released` → Protokoll,
     * `refund.completed` → Erstattung erledigt, Aufgabe erledigt, ggf. `resolved`.
     *
     * @param array<string, mixed> $values
     */
    public function onPecunia(string $name, array $values, Context $context): void
    {
        $this->safely($name, function () use ($name, $values, $context): void {
            $complaintId = ComplaintExecutionRules::complaintIdOf($values);
            $row = $complaintId !== null ? $this->find($complaintId) : null;
            if ($row === null) {
                return;
            }
            if ($name === 'pecunia.complaint.settled') {
                $this->applySettlement($complaintId, $values, $name, $context);

                return;
            }
            $method = \is_string($values['method'] ?? null) ? $values['method'] : null;
            if ($name === 'pecunia.refund.released') {
                $this->orderFileService->log(self::hex($row['ordo_order_id']), 'complaint_refund_released', \sprintf('%s: Erstattung freigegeben%s', $row['number'], $method !== null ? ' (' . $method . ')' : ''),
                    ['complaintId' => $complaintId, 'method' => $method, 'amountGross' => $values['amountGross'] ?? null], $context);

                return;
            }
            if ($name !== 'pecunia.refund.completed') {
                return;
            }
            $settlement = \is_string($row['settlement']) ? (json_decode($row['settlement'], true) ?: []) : [];
            $settlement = ComplaintExecutionRules::refundCompleted($settlement, $method, (new \DateTimeImmutable())->format(\DATE_ATOM));
            $this->connection->update('ld_ordo_complaint', [
                'settlement' => json_encode($settlement, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE),
                'updated_at' => self::now(),
            ], ['id' => Uuid::fromHexToBytes($complaintId)]);
            $this->orderFileService->log(self::hex($row['ordo_order_id']), 'complaint_refund_completed', \sprintf('%s: Erstattung durchgeführt%s', $row['number'], $method !== null ? ' (' . $method . ')' : ''),
                ['complaintId' => $complaintId, 'method' => $method, 'amountGross' => $values['amountGross'] ?? null], $context);
            $this->notifier->resolveTask($row, TaskRules::COMPLAINT_REFUND_OPEN, 'Erstattung durchgeführt');
            $this->checkFinished($complaintId, $name, $context);
        });
    }

    /** Kennung (`data.step`) der Aufgabe „Problem am Ersatz-Job“; nur diese erledigt `opus.step.unblocked`. */
    public const STEP_OPUS_PROBLEM = 'replacement_opus_problem';

    /**
     * Text einer Opus-Meldung (`opus.text`, `text`, `blockReason`, `reason`, bei `job.cancelled` `cancelReason`), gekürzt; sonst null.
     * Bei „Zurückgeben“ (Verschieben eines Ersatz-Jobs an Kundenservice bzw. Datenprüfung, Opus 0.31.2) steht hier der Grund.
     *
     * @param array<string, mixed> $data
     */
    public static function problemText(array $data): ?string
    {
        $inner = \is_array($data['opus'] ?? null) ? $data['opus'] : (\is_array($data['data'] ?? null) ? $data['data'] : $data);
        foreach (['text', 'blockReason', 'reason', 'cancelReason'] as $key) {
            foreach ([$inner, $data] as $source) {
                if (\is_string($source[$key] ?? null) && trim($source[$key]) !== '') {
                    return mb_substr(trim($source[$key]), 0, 200);
                }
            }
        }

        return null;
    }

    private const OPUS_TEXTS = [
        'opus.job.created' => 'Ersatz-Job in der Produktion angelegt',
        'opus.job.started' => 'Ersatz-Job gestartet',
        'opus.job.finished' => 'Ersatz-Job fertig, versandbereit',
        'opus.job.cancelled' => 'Ersatz-Job abgebrochen',
        'opus.step.blocked' => 'Ersatz-Job blockiert',
        'opus.step.problem_reported' => 'Problem am Ersatz-Job gemeldet',
        'opus.step.unblocked' => 'Ersatz-Job wieder freigegeben',
    ];

    /** @return array<string, mixed>|null */
    private function find(string $complaintId): ?array
    {
        try {
            return $this->complaints->row($complaintId);
        } catch (\OutOfBoundsException) {
            return null;
        }
    }

    private function safely(string $name, \Closure $action): void
    {
        try {
            $action();
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Rückmeldung zur Reklamation nicht übernommen', ['event' => $name, 'exception' => $e->getMessage()]);
        }
    }

    private static function hex(mixed $bytes): string
    {
        return Uuid::fromBytesToHex((string) $bytes);
    }

    private static function now(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(Defaults::STORAGE_DATE_TIME_FORMAT);
    }
}
