<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Core\Ordo\Move\MoveStateService;
use Lohndruckerei\Ordo\Core\Ordo\Task\OrdoTaskCollection;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Api\Exception\MissingPrivilegeException;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Aufgabenliste (Vertrag admin-api.md 5.1, KONZEPT 1/7, E7, E18): legt Aufgaben an, erledigt sie automatisch, sobald
 * der Anlass wegfällt, und von Hand über die Admin-Routen (erledigen, zurückstellen, Freigabe-Erinnerungen neu starten).
 * Jede Anlage, Erledigung und Zurückstellung steht im Auftragsprotokoll (`task_created`, `task_done`, `task_snoozed`),
 * die Automatik ohne Benutzer („Automatik“).
 *
 * Die Automatik-Wege (`raise`, `resolve…`, `sync…`, `onProbaEvent`) werfen nie: ein Fehler hier darf weder die
 * Bestellung noch Proba noch die Lieferantenbestellung abbrechen, er landet nur im Log.
 * Proba ist optional (`on-invalid="null"`): ohne Proba kommen keine Druckdaten-Aufgaben und keine automatische Erledigung.
 */
class TaskService
{
    private const FINISHED = PositionState::FINISHED;

    /** Proba `ArtworkStatusProvider` (lose, nur mit `forOrder`), sonst null. */
    private readonly ?object $artworkStatusProvider;

    /** Proba `Workflow\ApprovalReminderService` (lose, nur mit `restart`), sonst null. */
    private readonly ?object $approvalReminderService;

    /**
     * Proba-Dienste lose als `?object` (wie Vectura und Pecunia): ohne Proba bzw. bei anderer Schnittstelle null,
     * nie ein TypeError aus einem veralteten Container.
     *
     * @param EntityRepository<OrdoTaskCollection> $taskRepository
     */
    public function __construct(
        private readonly EntityRepository $taskRepository,
        private readonly Connection $connection,
        private readonly OrderFileService $orderFileService,
        private readonly LoggerInterface $logger,
        ?object $artworkStatusProvider = null,
        ?object $approvalReminderService = null,
    ) {
        $this->artworkStatusProvider = $artworkStatusProvider !== null && method_exists($artworkStatusProvider, 'forOrder') ? $artworkStatusProvider : null;
        $this->approvalReminderService = $approvalReminderService !== null && method_exists($approvalReminderService, 'restart') ? $approvalReminderService : null;
    }

    /**
     * Legt eine offene Aufgabe an, falls für Art + Schlüssel noch keine offen ist (auch zurückgestellte zählen als offen).
     * Gibt die ID der neuen bzw. schon offenen Aufgabe zurück, bei einem Fehler `null`. `$dedupeKey` ersetzt den Schlüssel
     * aus Auftrag/Position/Lieferant (Reklamationen: TaskRules::complaintKey()).
     *
     * @param array<string, mixed> $data
     */
    public function raise(
        string $type,
        string $ordoOrderId,
        ?string $positionId,
        string $source,
        ?string $sourceRef,
        array $data = [],
        ?string $supplierId = null,
        ?string $message = null,
        ?string $dedupeKey = null,
    ): ?string {
        $key = $dedupeKey ?? TaskRules::dedupeKey($ordoOrderId, $positionId, $supplierId);
        try {
            $existing = $this->openId($type, $key);
            if ($existing !== null) {
                return $existing;
            }

            $id = Uuid::randomHex();
            $area = TaskRules::area($type);
            $context = Context::createDefaultContext();
            try {
                $this->taskRepository->create([[
                    'id' => $id,
                    'type' => $type,
                    'area' => $area,
                    'ordoOrderId' => $ordoOrderId,
                    'positionId' => $positionId,
                    'source' => $source,
                    'sourceRef' => $sourceRef,
                    'status' => TaskRules::STATUS_OPEN,
                    'dedupeKey' => $key,
                    'dueAt' => new \DateTimeImmutable(),
                    'data' => $data === [] ? null : $data,
                ]], $context);
            } catch (\Throwable $e) {
                // gleichzeitig angelegt (eindeutiger open_key) → die schon offene Aufgabe gilt
                $existing = $this->openId($type, $key);
                if ($existing !== null) {
                    return $existing;
                }
                throw $e;
            }

            $this->orderFileService->log($ordoOrderId, 'task_created', $message, [
                'taskId' => $id,
                'type' => $type,
                'area' => $area,
                'source' => $source,
                'sourceRef' => $sourceRef,
            ] + $data, $context, $positionId);

            return $id;
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Aufgabe konnte nicht angelegt werden.', ['type' => $type, 'ordoOrderId' => $ordoOrderId, 'positionId' => $positionId, 'exception' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Erledigt die offene Aufgabe einer Art + Schlüssel automatisch (Anlass weggefallen). Gibt die Anzahl zurück.
     */
    public function resolve(string $type, string $ordoOrderId, ?string $positionId, string $reason, ?string $supplierId = null, ?string $dedupeKey = null): int
    {
        try {
            $row = $this->openRow($type, $dedupeKey ?? TaskRules::dedupeKey($ordoOrderId, $positionId, $supplierId));
            if ($row === null) {
                return 0;
            }
            $this->close($row, $reason, Context::createDefaultContext(), true);

            return 1;
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Aufgabe konnte nicht automatisch erledigt werden.', ['type' => $type, 'ordoOrderId' => $ordoOrderId, 'exception' => $e->getMessage()]);

            return 0;
        }
    }

    /** Alle offenen Aufgaben einer Position automatisch erledigen (z. B. Position storniert). */
    public function resolvePosition(string $positionId, string $reason): int
    {
        try {
            $rows = $this->rows('t.`position_id` = :position AND t.`status` = :open', ['position' => Uuid::fromHexToBytes($positionId)]);
            foreach ($rows as $row) {
                $this->close($row, $reason, Context::createDefaultContext(), true);
            }

            return \count($rows);
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Aufgaben der Position konnten nicht erledigt werden.', ['positionId' => $positionId, 'exception' => $e->getMessage()]);

            return 0;
        }
    }

    /**
     * `target_open` (E18/E20): Position ohne Ziel nach der Zuteilung → Aufgabe; Ziel gesetzt oder Position
     * abgeschlossen/storniert → erledigt.
     */
    public function syncTargets(string $ordoOrderId): void
    {
        try {
            $positions = $this->connection->fetchAllAssociative(
                'SELECT LOWER(HEX(p.`id`)) AS id, p.`target`, s.`technical_name` AS state
                 FROM `ld_ordo_position` p LEFT JOIN `state_machine_state` s ON s.`id` = p.`state_id`
                 WHERE p.`ordo_order_id` = :id',
                ['id' => Uuid::fromHexToBytes($ordoOrderId)]
            );
            $open = [];
            foreach ($this->rows('t.`ordo_order_id` = :order AND t.`type` = :type AND t.`status` = :open', [
                'order' => Uuid::fromHexToBytes($ordoOrderId), 'type' => TaskRules::TARGET_OPEN,
            ]) as $row) {
                $open[(string) $row['positionId']] = $row;
            }

            foreach ($positions as $position) {
                $positionId = (string) $position['id'];
                $finished = \in_array($position['state'], self::FINISHED, true);
                $needed = ($position['target'] === null || $position['target'] === '') && !$finished;
                if ($needed && !isset($open[$positionId])) {
                    $this->raise(TaskRules::TARGET_OPEN, $ordoOrderId, $positionId, 'ordo', null, [],
                        null, 'Kein Lieferant gefunden – bitte Ziel in der Akte festlegen.');
                } elseif (!$needed && isset($open[$positionId])) {
                    $this->close($open[$positionId], $finished ? 'Position abgeschlossen bzw. storniert' : 'Ziel gesetzt', Context::createDefaultContext(), true);
                }
            }
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Aufgaben „Ziel offen“ nicht abgeglichen.', ['ordoOrderId' => $ordoOrderId, 'exception' => $e->getMessage()]);
        }
    }

    /**
     * B1 (Testtag 20.12., 1.40): Position storniert, die beim Lieferanten noch bestellt ist (Storno in Ordo oder Shopware-Storno 1.37) →
     * Aufgabe `supplier_cancel` „Beim Lieferanten stornieren“. Ordo storniert dort nie von selbst; erledigt wird von Hand.
     */
    public function raiseSupplierCancel(string $positionId, string $ordoOrderId, ?string $from): ?string
    {
        if ($from !== PositionState::SUPPLIER_ORDERED) {
            return null;
        }
        try {
            $row = $this->connection->fetchAssociative(
                'SELECT LOWER(HEX(so.`id`)) AS id, so.`number`, so.`supplier_name` AS supplierName, LOWER(HEX(so.`supplier_id`)) AS supplierId,
                        so.`status`, so.`cancellations`, LOWER(HEX(p.`order_line_item_id`)) AS lineItemId
                 FROM `ld_ordo_position` p JOIN `ld_ordo_supplier_order` so ON so.`id` = p.`supplier_order_id`
                 WHERE p.`id` = :id',
                ['id' => Uuid::fromHexToBytes($positionId)]
            );
            if ($row === false) {
                return null;
            }
            $cancelled = [];
            foreach (\is_string($row['cancellations']) ? (json_decode($row['cancellations'], true) ?: []) : [] as $c) {
                foreach ((array) ($c['lineItemIds'] ?? []) as $id) {
                    $cancelled[] = (string) $id;
                }
            }
            if (!TaskRules::needsSupplierCancel($from, (string) $row['status'], (string) $row['lineItemId'], $cancelled)) {
                return null;
            }

            return $this->raise(TaskRules::SUPPLIER_CANCEL, $ordoOrderId, $positionId, 'ordo', (string) $row['id'], [
                'supplierOrderId' => $row['id'],
                'supplierOrderNumber' => $row['number'],
                'supplierId' => $row['supplierId'],
                'supplierName' => $row['supplierName'],
            ], null, \sprintf('Beim Lieferanten stornieren: %s (%s) – die Position wurde storniert, die Bestellung läuft dort noch.',
                $row['supplierName'] ?? 'Lieferant', $row['number']));
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Aufgabe „Beim Lieferanten stornieren“ nicht angelegt.', ['positionId' => $positionId, 'exception' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * B1 (Testtag 20.12., 1.40): Vectura-Sendungsstatus. `ld_vectura.shipment.exception` (nicht zustellbar, Rücklauf) → Aufgabe
     * `shipment_problem` je Sendung; `delivered` erledigt sie. Ersatzsendungen (`complaintId`) gehen an die Reklamation (ComplaintProgressService).
     *
     * @param array<string, mixed> $payload
     */
    public function onShipmentStatus(string $key, array $payload): void
    {
        $shipmentId = \is_string($payload['shipmentId'] ?? null) ? strtolower($payload['shipmentId']) : null;
        $orderId = \is_string($payload['orderId'] ?? null) ? strtolower($payload['orderId']) : null;
        if ($shipmentId === null || $orderId === null || ComplaintExecutionRules::complaintIdOf($payload) !== null) {
            return;
        }
        if (!\in_array($key, ['ld_vectura.shipment.exception', 'ld_vectura.shipment.delivered'], true)) {
            return;
        }
        foreach ($this->ordoOrderIds($orderId) as $ordoOrderId) {
            if ($key === 'ld_vectura.shipment.delivered') {
                $this->resolve(TaskRules::SHIPMENT_PROBLEM, $ordoOrderId, null, 'Sendung zugestellt', null, TaskRules::shipmentProblemKey($shipmentId));
                continue;
            }
            $codes = array_values(array_filter(array_map('strval', \is_array($payload['trackingCodes'] ?? null) ? $payload['trackingCodes'] : [])));
            $status = \is_string($payload['trackingStatus'] ?? null) ? $payload['trackingStatus'] : null;
            $what = $status === 'returned' ? 'geht an uns zurück' : 'nicht zustellbar';
            $this->raise(TaskRules::SHIPMENT_PROBLEM, $ordoOrderId, null, 'vectura', $shipmentId, array_filter([
                'shipmentId' => $shipmentId,
                'trackingStatus' => $status,
                'trackingCodes' => $codes,
                'carrierName' => \is_string($payload['carrierName'] ?? null) ? $payload['carrierName'] : null,
                'eventId' => \is_string($payload['eventId'] ?? null) ? $payload['eventId'] : null,
            ], static fn ($v) => $v !== null && $v !== []), null, \sprintf('Zustellproblem: Sendung %s%s %s – mit dem Kunden klären (Adresse, neu zustellen).',
                $codes !== [] ? implode(', ', $codes) : $shipmentId,
                \is_string($payload['carrierName'] ?? null) ? ' (' . $payload['carrierName'] . ')' : '',
                $what), TaskRules::shipmentProblemKey($shipmentId));
        }
    }

    /**
     * `supplier_order_failed`: erledigt, wenn von diesem Lieferanten keine offene, noch nicht bestellte Position mehr
     * übrig ist (storniert oder Lieferant gewechselt). Das erfolgreiche Senden erledigt sie direkt (SupplierOrderManager).
     */
    public function syncSupplierFailed(string $ordoOrderId): void
    {
        try {
            $rows = $this->rows('t.`ordo_order_id` = :order AND t.`type` = :type AND t.`status` = :open', [
                'order' => Uuid::fromHexToBytes($ordoOrderId), 'type' => TaskRules::SUPPLIER_ORDER_FAILED,
            ]);
            foreach ($rows as $row) {
                $supplierId = $row['data']['supplierId'] ?? null;
                if (!\is_string($supplierId) || !Uuid::isValid($supplierId)) {
                    continue;
                }
                $remaining = (int) $this->connection->fetchOne(
                    'SELECT COUNT(*) FROM `ld_ordo_position` p LEFT JOIN `state_machine_state` s ON s.`id` = p.`state_id`
                     WHERE p.`ordo_order_id` = :order AND p.`supplier_id` = :supplier AND p.`supplier_order_id` IS NULL
                       AND (s.`technical_name` IS NULL OR s.`technical_name` NOT IN (:finished))',
                    ['order' => Uuid::fromHexToBytes($ordoOrderId), 'supplier' => Uuid::fromHexToBytes($supplierId), 'finished' => self::FINISHED],
                    ['finished' => ArrayParameterType::STRING]
                );
                if ($remaining === 0) {
                    $this->close($row, 'Keine offene Position dieses Lieferanten mehr (storniert oder Lieferant gewechselt)', Context::createDefaultContext(), true);
                }
            }
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Aufgaben „Lieferantenbestellung fehlgeschlagen“ nicht abgeglichen.', ['ordoOrderId' => $ordoOrderId, 'exception' => $e->getMessage()]);
        }
    }

    /**
     * Proba-Ereignis `reminders_exhausted` bzw. `approval_reminders_exhausted` → Aufgabe für den Kundenservice (E7).
     *
     * @param array<string, mixed> $artwork `getArtwork()` des Proba-Ereignisses
     */
    public function onProbaEvent(string $eventName, array $artwork): ?string
    {
        $type = TaskRules::PROBA_EVENTS[$eventName] ?? null;
        $lineItemId = $artwork['lineItemId'] ?? null;
        if ($type === null || !\is_string($lineItemId) || !Uuid::isValid($lineItemId)) {
            return null;
        }
        $status = isset($artwork['status']) && \is_string($artwork['status']) ? $artwork['status'] : null;
        if (!TaskRules::probaShouldCreate($type, $status)) {
            return null;
        }
        try {
            $position = $this->connection->fetchAssociative(
                'SELECT LOWER(HEX(p.`id`)) AS id, LOWER(HEX(p.`ordo_order_id`)) AS ordoOrderId, s.`technical_name` AS state
                 FROM `ld_ordo_position` p LEFT JOIN `state_machine_state` s ON s.`id` = p.`state_id`
                 WHERE p.`order_line_item_id` = :item LIMIT 1',
                ['item' => Uuid::fromHexToBytes($lineItemId)]
            );
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Proba-Aufgabe nicht angelegt.', ['event' => $eventName, 'exception' => $e->getMessage()]);

            return null;
        }
        if ($position === false || \in_array($position['state'], self::FINISHED, true)) {
            return null;
        }
        $artworkId = isset($artwork['id']) && \is_string($artwork['id']) ? $artwork['id'] : null;

        return $this->raise($type, (string) $position['ordoOrderId'], (string) $position['id'], 'proba', $artworkId, array_filter([
            'artworkId' => $artworkId,
            'status' => $status,
            'reminderNumber' => $artwork['reminderNumber'] ?? null,
            'maxReminders' => $artwork['maxReminders'] ?? null,
        ], static fn ($value): bool => $value !== null), null, \sprintf('Proba: %s', $eventName));
    }

    /**
     * Offene Proba-Aufgaben einer Bestellung mit dem aktuellen Proba-Stand abgleichen: Anlass weg → erledigt.
     */
    public function syncArtwork(string $orderId): void
    {
        if ($this->artworkStatusProvider === null || !Uuid::isValid($orderId)) {
            return;
        }
        try {
            $rows = $this->rows('o.`order_id` = :orderId AND t.`type` IN (:types) AND t.`status` = :open', [
                'orderId' => Uuid::fromHexToBytes($orderId), 'types' => array_values(TaskRules::PROBA_EVENTS),
            ], ['types' => ArrayParameterType::STRING]);
            if ($rows === []) {
                return;
            }
            $artwork = $this->artworkStatusProvider->forOrder($orderId, Context::createDefaultContext());
            foreach ($rows as $row) {
                $status = $artwork[(string) $row['lineItemId']]['status'] ?? null;
                if (!TaskRules::probaStillOpen((string) $row['type'], \is_string($status) ? $status : null)) {
                    $this->close($row, $status !== null ? \sprintf('Proba: Druckdaten „%s“', $status) : 'Proba: kein Druckdaten-Eintrag mehr', Context::createDefaultContext(), true);
                }
            }
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Proba-Aufgaben nicht abgeglichen.', ['orderId' => $orderId, 'exception' => $e->getMessage()]);
        }
    }

    /** `POST /task/{taskId}/done`: von Hand erledigen (Bereichsrecht oder ld_ordo.editor). */
    public function done(string $taskId, ?string $reason, Context $context): void
    {
        $row = $this->openForUser($taskId, $context);
        $this->close($row, TaskRules::reason($reason), $context, false);
        // ab 1.52 (5.34.7): Bestellung als Aufgabe erledigt → ihre Verschiebung ist `closed`
        if ($row['type'] === TaskRules::MOVED && $this->moveState !== null) {
            $this->moveState->closeByMoveId(\is_string($row['data']['moveId'] ?? null) ? $row['data']['moveId'] : null);
        }
    }

    private ?MoveStateService $moveState = null;

    /** Ab 1.52: Zustand der Verschiebungen nachführen (Setter, weil MoveService seinerseits TaskService nutzt). */
    public function setMoveState(?MoveStateService $moveState): void
    {
        $this->moveState = $moveState;
    }

    /** `POST /task/{taskId}/snooze`: bis `until` zurückstellen, Grund Pflicht. */
    public function snooze(string $taskId, mixed $until, mixed $reason, Context $context): void
    {
        $row = $this->openForUser($taskId, $context);
        $date = TaskRules::snoozeUntil($until, $reason, new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
        $reason = TaskRules::reason($reason);

        $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->taskRepository->update([[
            'id' => $row['id'],
            'snoozedUntil' => $date,
        ]], $c));
        // Aufgaben ohne Auftrag (z. B. „Nummernkreis fast voll“) haben kein Akte-Protokoll
        $row['ordoOrderId'] !== null && $this->orderFileService->log((string) $row['ordoOrderId'], 'task_snoozed', $reason, [
            'taskId' => $row['id'],
            'type' => $row['type'],
            'until' => $date->format(\DATE_ATOM),
        ], $context, $row['positionId']);
    }

    /**
     * `POST /task/{taskId}/restart-approval-reminders`: Probas Erinnerungen an die Druckfreigabe neu starten und die
     * Aufgabe erledigen. Ohne Proba oder ohne offenen Korrekturabzug → DomainException (400).
     */
    public function restartApprovalReminders(string $taskId, ?string $reason, Context $context): void
    {
        $row = $this->openForUser($taskId, $context);
        if ($row['type'] !== TaskRules::APPROVAL_MISSING) {
            throw new \DomainException('Erinnerungen neu starten geht nur bei der Aufgabe „Kunden wegen Druckfreigabe kontaktieren“.');
        }
        if ($this->approvalReminderService === null) {
            throw new \DomainException('Proba ist nicht installiert bzw. kann keine Erinnerungen neu starten.');
        }
        $artworkId = $row['sourceRef'];
        if (!\is_string($artworkId) || !Uuid::isValid($artworkId)) {
            throw new \DomainException('Zu dieser Aufgabe ist kein Proba-Eintrag bekannt.');
        }
        $reason = TaskRules::reason($reason);
        try {
            $this->approvalReminderService->restart($artworkId, $reason, $context);
        } catch (\Throwable $e) {
            if (method_exists($e, 'getErrorCode') && $e->getErrorCode() === 'PROBA__APPROVAL_NOT_OPEN') {
                throw new \DomainException('Es gibt keinen offenen Korrekturabzug mehr – Erinnerungen lassen sich nicht neu starten.');
            }
            throw new \DomainException('Proba konnte die Erinnerungen nicht neu starten: ' . $e->getMessage());
        }
        $this->close($row, $reason ?? 'Erinnerungen an die Druckfreigabe neu gestartet', $context, false, ['action' => 'restart_approval_reminders']);
    }

    /**
     * Aufgabe von Hand bzw. aus einer Aktion (Vertrag 1.22, 5.13.7): Problem, Zurück zum Kundenservice, Wiedervorlage,
     * Anfrage an die Datenprüfung, Lagerprüfung. Je Meldung eine Aufgabe (eigener Schlüssel), außer `$dedupeKey` ist gesetzt.
     * `$fields`: area, workspaceId, assignedUserId, offerId, dueAt, sourceRef. Fehler → \DomainException (400).
     *
     * @param array<string, mixed> $fields
     * @param array<string, mixed> $data
     */
    public function createManual(string $type, ?string $ordoOrderId, ?string $positionId, array $fields, array $data, ?string $message, Context $context, ?string $dedupeKey = null): string
    {
        $id = Uuid::randomHex();
        $key = $dedupeKey ?? $type . ':' . $id;
        if ($dedupeKey !== null && ($existing = $this->openId($type, $key)) !== null) {
            return $existing;
        }
        $area = \is_string($fields['area'] ?? null) && \in_array($fields['area'], TaskRules::TARGET_AREAS, true) ? $fields['area'] : TaskRules::area($type);
        $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->taskRepository->create([[
            'id' => $id,
            'type' => $type,
            'area' => $area,
            'ordoOrderId' => $ordoOrderId,
            'positionId' => $positionId,
            'source' => 'ordo',
            'sourceRef' => $fields['sourceRef'] ?? null,
            'status' => TaskRules::STATUS_OPEN,
            'dedupeKey' => mb_substr($key, 0, 80),
            'dueAt' => $fields['dueAt'] ?? new \DateTimeImmutable(),
            'data' => $data === [] ? null : $data,
            'workspaceId' => $fields['workspaceId'] ?? null,
            'assignedUserId' => $fields['assignedUserId'] ?? null,
            'offerId' => $fields['offerId'] ?? null,
        ]], $c));
        $ordoOrderId !== null && $this->orderFileService->log($ordoOrderId, 'task_created', $message, [
            'taskId' => $id,
            'type' => $type,
            'area' => $area,
            'source' => 'ordo',
            'workspaceId' => $fields['workspaceId'] ?? null,
            'assignedUserId' => $fields['assignedUserId'] ?? null,
        ] + $data, $context, $positionId);

        return $id;
    }

    /**
     * Offene Aufgabe einer Art an einer Position (z. B. offene Anfrage an die Datenprüfung), sonst null.
     *
     * @return array<string, mixed>|null
     */
    public function openOfPosition(string $type, string $positionId): ?array
    {
        if (!Uuid::isValid($positionId)) {
            return null;
        }

        return $this->rows('t.`type` = :type AND t.`position_id` = :position AND t.`status` = :open',
            ['type' => $type, 'position' => Uuid::fromHexToBytes($positionId)])[0] ?? null;
    }

    /**
     * Positionen (IDs) mit offener Aufgabe einer Art, für eine Akte.
     *
     * @return array<string, array<string, mixed>> positionId => Zeile
     */
    public function openByPosition(string $type, string $ordoOrderId): array
    {
        $result = [];
        foreach ($this->rows('t.`type` = :type AND t.`ordo_order_id` = :order AND t.`status` = :open',
            ['type' => $type, 'order' => Uuid::fromHexToBytes($ordoOrderId)]) as $row) {
            if ($row['positionId'] !== null) {
                $result[$row['positionId']] = $row;
            }
        }

        return $result;
    }

    /**
     * Offene Aufgaben einer Art mit Bezug auf ein Angebot (`offer`, Spalte `offer_id`) bzw. auf `source_ref` (`source`), Stufe 6.
     *
     * @return list<array<string, mixed>>
     */
    public function openByRef(string $type, string $field, string $value): array
    {
        if ($field === 'offer') {
            return Uuid::isValid($value) ? $this->rows('t.`type` = :type AND t.`offer_id` = :ref AND t.`status` = :open',
                ['type' => $type, 'ref' => Uuid::fromHexToBytes(strtolower($value))]) : [];
        }

        return $this->rows('t.`type` = :type AND t.`source_ref` = :ref AND t.`status` = :open', ['type' => $type, 'ref' => $value]);
    }

    /** Erledigt alle offenen Aufgaben aus openByRef() automatisch; gibt die Anzahl zurück. */
    public function resolveByRef(string $type, string $field, string $value, string $reason): int
    {
        $count = 0;
        try {
            foreach ($this->openByRef($type, $field, $value) as $row) {
                $this->close($row, $reason, Context::createDefaultContext(), true);
                ++$count;
            }
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Aufgaben konnten nicht automatisch erledigt werden.', ['type' => $type, 'ref' => $value, 'exception' => $e->getMessage()]);
        }

        return $count;
    }

    /** Erledigt eine offene Aufgabe automatisch (Anlass weggefallen), z. B. Anfrage an die Datenprüfung entschieden. */
    public function closeRow(array $row, string $reason): void
    {
        $this->close($row, $reason, Context::createDefaultContext(), true);
    }

    /**
     * `POST /task/{taskId}/assign` (5.13.7, E5): zuständige Person und Arbeitsplatz setzen bzw. leeren; Rechte wie `done`.
     */
    public function assign(string $taskId, ?string $assignedUserId, ?string $workspaceId, bool $workspaceGiven, ?string $reason, Context $context): void
    {
        $row = $this->openForUser($taskId, $context);
        $update = ['id' => $row['id'], 'assignedUserId' => $assignedUserId];
        if ($workspaceGiven) {
            $update['workspaceId'] = $workspaceId;
        }
        $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->taskRepository->update([$update], $c));
        $row['ordoOrderId'] !== null && $this->orderFileService->log((string) $row['ordoOrderId'], 'task_assigned', TaskRules::reason($reason), [
            'taskId' => $row['id'],
            'type' => $row['type'],
            'assignedUserId' => $assignedUserId,
            'workspaceId' => $workspaceGiven ? $workspaceId : null,
        ], $context, $row['positionId']);
    }

    /**
     * Akten (ld_ordo_order) einer Shopware-Bestellung.
     *
     * @return list<string>
     */
    public function ordoOrderIds(string $orderId): array
    {
        if (!Uuid::isValid($orderId)) {
            return [];
        }
        try {
            return array_map('strval', $this->connection->fetchFirstColumn(
                'SELECT LOWER(HEX(`id`)) FROM `ld_ordo_order` WHERE `order_id` = :id',
                ['id' => Uuid::fromHexToBytes($orderId)]
            ));
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Akte zur Bestellung nicht gelesen.', ['orderId' => $orderId, 'exception' => $e->getMessage()]);

            return [];
        }
    }

    public function isApprovalRestartAvailable(): bool
    {
        return $this->approvalReminderService !== null;
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, mixed> $payload
     */
    private function close(array $row, ?string $reason, Context $context, bool $automatic, array $payload = []): void
    {
        $source = $context->getSource();
        $userId = !$automatic && $source instanceof AdminApiSource ? $source->getUserId() : null;
        $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->taskRepository->update([[
            'id' => $row['id'],
            'status' => TaskRules::STATUS_DONE,
            'doneAt' => new \DateTimeImmutable(),
            'doneByUserId' => $userId,
            'doneReason' => $reason !== null ? mb_substr($reason, 0, TaskRules::MAX_REASON) : null,
        ]], $c));
        $row['ordoOrderId'] !== null && $this->orderFileService->log((string) $row['ordoOrderId'], 'task_done', $reason, [
            'taskId' => $row['id'],
            'type' => $row['type'],
            'automatic' => $automatic,
        ] + $payload, $automatic ? Context::createDefaultContext() : $context, $row['positionId']);
    }

    /**
     * Offene Aufgabe für eine Aktion von Hand: unbekannt → OutOfBoundsException (404), erledigt → DomainException (400),
     * fehlendes Recht → MissingPrivilegeException (403).
     *
     * @return array<string, mixed>
     */
    private function openForUser(string $taskId, Context $context): array
    {
        $rows = Uuid::isValid($taskId) ? $this->rows('t.`id` = :id', ['id' => Uuid::fromHexToBytes($taskId)], [], false) : [];
        $row = $rows[0] ?? null;
        if ($row === null) {
            throw new \OutOfBoundsException(\sprintf('Aufgabe %s nicht gefunden.', $taskId));
        }
        $source = $context->getSource();
        if ($source instanceof AdminApiSource && !$source->isAdmin()
            && !TaskRules::mayHandle((string) $row['area'], static fn (string $privilege): bool => $source->isAllowed($privilege))) {
            throw new MissingPrivilegeException([TaskRules::AREA_PRIVILEGES[$row['area']] ?? OrdoAcl::EDITOR]);
        }
        if ($row['status'] !== TaskRules::STATUS_OPEN) {
            throw new \DomainException('Diese Aufgabe ist schon erledigt. Bitte Seite neu laden.');
        }

        return $row;
    }

    /**
     * Offene Aufgabe einer Art + Schlüssel (z. B. TaskRules::complaintKey()), sonst null (B1: nur eigene Anlässe automatisch erledigen).
     *
     * @return array<string, mixed>|null
     */
    public function openOfKey(string $type, string $key): ?array
    {
        try {
            return $this->openRow($type, $key);
        } catch (\Throwable) {
            return null;
        }
    }

    private function openId(string $type, string $key): ?string
    {
        return $this->openRow($type, $key)['id'] ?? null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function openRow(string $type, string $key): ?array
    {
        return $this->rows('t.`type` = :type AND t.`dedupe_key` = :key AND t.`status` = :open', ['type' => $type, 'key' => $key])[0] ?? null;
    }

    /**
     * @param array<string, mixed> $params
     * @param array<string, mixed> $types
     *
     * @return list<array<string, mixed>>
     */
    private function rows(string $where, array $params, array $types = [], bool $withOpen = true): array
    {
        if ($withOpen) {
            $params['open'] = TaskRules::STATUS_OPEN;
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(t.`id`)) AS id, t.`type`, t.`area`, LOWER(HEX(t.`ordo_order_id`)) AS ordoOrderId,
                    LOWER(HEX(t.`position_id`)) AS positionId, t.`source_ref` AS sourceRef, t.`status`, t.`data`,
                    LOWER(HEX(p.`order_line_item_id`)) AS lineItemId
             FROM `ld_ordo_task` t
             LEFT JOIN `ld_ordo_order` o ON o.`id` = t.`ordo_order_id` -- ab 1.9 auch Aufgaben ohne Auftrag
             LEFT JOIN `ld_ordo_position` p ON p.`id` = t.`position_id`
             WHERE ' . $where . ' ORDER BY t.`created_at`',
            $params,
            $types
        );

        return array_map(static function (array $row): array {
            $row['data'] = \is_string($row['data']) ? (json_decode($row['data'], true) ?: []) : [];
            $row['positionId'] = $row['positionId'] !== null && $row['positionId'] !== '' ? $row['positionId'] : null;

            return $row;
        }, $rows);
    }
}
