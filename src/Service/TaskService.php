<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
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
     * `supplier_order_failed`: erledigt, wenn von diesem Lieferanten keine offene, noch nicht bestellte Position mehr
     * übrig ist (storniert oder umgeleitet). Das erfolgreiche Senden erledigt sie direkt (SupplierOrderManager).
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
                    $this->close($row, 'Keine offene Position dieses Lieferanten mehr (storniert oder umgeleitet)', Context::createDefaultContext(), true);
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
    private bool $pecuniaActive = true;

    /** @param array<string, string> $bundles `%kernel.bundles%` (Stufe 4: Bereich Buchhaltung ohne Pecunia) */
    public function setBundles(array $bundles): void
    {
        $this->pecuniaActive = isset($bundles['LdPecunia']);
    }

    private function openForUser(string $taskId, Context $context): array
    {
        $rows = Uuid::isValid($taskId) ? $this->rows('t.`id` = :id', ['id' => Uuid::fromHexToBytes($taskId)], [], false) : [];
        $row = $rows[0] ?? null;
        if ($row === null) {
            throw new \OutOfBoundsException(\sprintf('Aufgabe %s nicht gefunden.', $taskId));
        }
        $source = $context->getSource();
        if ($source instanceof AdminApiSource && !$source->isAdmin()
            && !TaskRules::mayHandle((string) $row['area'], static fn (string $privilege): bool => $source->isAllowed($privilege), $this->pecuniaActive)) {
            throw new MissingPrivilegeException([TaskRules::AREA_PRIVILEGES[$row['area']] ?? OrdoAcl::EDITOR]);
        }
        if ($row['status'] !== TaskRules::STATUS_OPEN) {
            throw new \DomainException('Diese Aufgabe ist schon erledigt. Bitte Seite neu laden.');
        }

        return $row;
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
