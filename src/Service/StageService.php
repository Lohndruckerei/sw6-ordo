<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Event\PositionStageChangedEvent;
use Lohndruckerei\Ordo\Event\PositionStageInternalEvent;
use Psr\Log\LoggerInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Stand je Position setzen (KONZEPT E25, Vertrag admin-api.md 5.2). Der technische Positionsstatus bleibt unberührt.
 *
 * - `set()` von Hand: Recht `ld_ordo.stage` (Route), Grund Pflicht; Fehler → \InvalidArgumentException mit Text,
 *   unbekannte Position → \OutOfBoundsException.
 * - `apply()` automatisch aus einem Ereignis (Regeln in StageRules::automaticSkip); wirft nie, nur Log.
 * Jede Änderung: Position (in einer Sperre je Position), Protokoll `stage_changed`, danach `ordo.position.stage_changed`.
 */
class StageService
{
    public const SOURCE_MANUAL = 'manual';
    public const SOURCE_AUTOMATIC = 'automatic';
    public const EVENT_TYPE = 'stage_changed';

    public function __construct(
        private readonly Connection $connection,
        private readonly OrderFileService $orderFileService,
        private readonly PositionStageProvider $stageProvider,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly LoggerInterface $logger,
        private readonly ?PositionNumber $positionNumber = null,
    ) {
    }

    /**
     * Von Hand setzen. `$flow = false`: `ordo.position.stage_changed` ohne Flow-Builder-Schnittstelle (keine Mail), z. B. nach einem
     * stornierten Paketschein.
     *
     * @return array{stageId: string, stageSetAt: string, customerStageId: ?string, customerStageSetAt: ?string}
     */
    public function set(string $positionId, string $stageId, ?string $reason, Context $context, bool $flow = true): array
    {
        if (!Uuid::isValid($positionId)) {
            throw new \OutOfBoundsException('Unbekannte Position.');
        }
        $positionId = strtolower($positionId);
        $stage = Uuid::isValid($stageId) ? ($this->stageProvider->stages([strtolower($stageId)], [self::germanLanguage($this->connection)])[strtolower($stageId)] ?? null) : null;

        $changed = $this->connection->transactional(function () use ($positionId, $stage, $stageId, $reason, $context): array {
            $position = $this->lock($positionId);
            if ($position === null) {
                throw new \OutOfBoundsException('Unbekannte Position.');
            }
            $reason = StageRules::assertManual($stage, $position['stageId'], strtolower($stageId), $reason);

            return $this->write($position, $stage, new \DateTimeImmutable('now', new \DateTimeZone('UTC')), [
                'source' => self::SOURCE_MANUAL,
                'reason' => $reason,
                'eventName' => null,
                'matchKey' => null,
                'eventId' => null,
                'occurredAt' => null,
                'actor' => null,
            ], $context);
        });
        $this->dispatch($changed, $context, $flow);

        return [
            'stageId' => $changed['stageId'],
            'stageSetAt' => $changed['setAt'],
            'customerStageId' => $changed['customerStageId'],
            'customerStageSetAt' => $changed['customerStageSetAt'],
        ];
    }

    /**
     * Ein gelesenes Ereignis (StageEvents::read) anwenden. Gibt die Zahl geänderter Positionen zurück; wirft nie.
     *
     * @param array{eventName: string, matchKey: ?string, lineItemIds: list<string>, positionIds: list<string>, orderIds: list<string>, meta: array<string, mixed>} $read
     */
    public function handle(array $read, Context $context): int
    {
        $count = $this->apply($read['eventName'], $read['matchKey'], [
            'lineItemIds' => $read['lineItemIds'],
            'positionIds' => $read['positionIds'],
            'orderIds' => $read['orderIds'],
        ], $read['meta'], $context);
        // N23: Position hat das Zahlungstor verlassen (z. B. Freigabe von Hand) → Kundenstand „Wartet auf Zahlung“ ablösen
        if ($read['eventName'] === StageEvents::ORDO_STATE_CHANGED && $read['matchKey'] !== PositionState::AWAITING_PAYMENT) {
            foreach ($this->positionIds(['positionIds' => $read['positionIds']]) as $positionId) {
                $count += $this->afterPaymentHold($positionId, $context) ? 1 : 0;
            }
        }

        return $count;
    }

    /**
     * N23 (Umgebung 29.12.): Sieht der Kunde noch „Wartet auf Zahlung“, obwohl die Position das Tor verlassen hat, bekommt er den Stand,
     * der zur Position passt (StageRules::afterPaymentHold). Nur der Kundenstand ändert sich, der interne bleibt; Protokoll ja, keine Mail
     * (`ordo.position.stage_changed` ohne Flow, wie set() mit `$flow = false`). Wirft nie.
     */
    public function afterPaymentHold(string $positionId, Context $context): bool
    {
        try {
            $changed = $this->connection->transactional(function () use ($positionId): ?array {
                $position = $this->lock($positionId);
                if ($position === null || !empty($position['frozen'])) {
                    return null;
                }
                $customer = $this->customerStage($positionId);
                $visibility = $position['stageId'] !== null ? $this->connection->fetchOne('SELECT visibility FROM ld_ordo_stage WHERE id = :id',
                    ['id' => Uuid::fromHexToBytes($position['stageId'])]) : null;
                $name = StageRules::afterPaymentHold($position['state'], $customer['customerTechnicalName'], $position['technicalName'],
                    \is_string($visibility) ? $visibility : null);
                if ($name === null) {
                    return null;
                }
                $stage = $name !== '' ? $this->standIn($name) : null;
                if ($name !== '' && ($stage === null || empty($stage['active']) || !StageRules::customerChanged((string) $stage['visibility']))) {
                    // Stand im Katalog gelöscht, abgeschaltet oder intern → Kundenstand leeren statt „Wartet auf Zahlung“ stehen zu lassen
                    $stage = null;
                }
                $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
                $this->connection->update('ld_ordo_position', [
                    'customer_stage_id' => $stage !== null ? Uuid::fromHexToBytes($stage['id']) : null,
                    'customer_stage_set_at' => $stage !== null ? $now->format(Defaults::STORAGE_DATE_TIME_FORMAT) : null,
                    'customer_stage_source' => $stage !== null ? self::SOURCE_AUTOMATIC : null,
                ], ['id' => Uuid::fromHexToBytes($positionId)]);
                $payload = [
                    'stageId' => $position['stageId'],
                    'technicalName' => $position['technicalName'],
                    'area' => $position['area'],
                    'visibility' => \is_string($visibility) ? $visibility : null,
                    'setAt' => $now->format(\DATE_ATOM),
                    'previousStageId' => $position['stageId'],
                    'previousTechnicalName' => $position['technicalName'],
                    'customerChanged' => true,
                    'customerStageTechnicalName' => $stage['technicalName'] ?? null,
                    'previousCustomerStageTechnicalName' => StageRules::AWAITING_PAYMENT_STAGE,
                    'source' => self::SOURCE_AUTOMATIC,
                    'reason' => 'Zahlung geklärt',
                    'eventName' => StageEvents::ORDO_STATE_CHANGED,
                    'matchKey' => $position['state'],
                    'eventId' => null,
                    'occurredAt' => null,
                    'actor' => null,
                ];
                $text = $stage !== null ? 'Kundenstand nach Zahlung: ' . $stage['name'] : 'Kundenstand nach Zahlung: „Wartet auf Zahlung“ entfernt';
                $this->orderFileService->log($position['ordoOrderId'], self::EVENT_TYPE, $text, $payload, Context::createDefaultContext(), $positionId);

                return [
                    'positionId' => $positionId,
                    'lineItemId' => $position['lineItemId'],
                    'orderId' => $position['orderId'],
                    'customerStageId' => $stage['id'] ?? null,
                    'customerStageSetAt' => $stage !== null ? $now->format(\DATE_ATOM) : null,
                    ...$payload,
                    'key' => $position['technicalName'],
                    'customerText' => $stage['customerText'] ?? null,
                ];
            });
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Kundenstand nach Zahlung nicht gesetzt', ['positionId' => $positionId, 'exception' => $e->getMessage()]);

            return false;
        }
        if ($changed === null) {
            return false;
        }
        $this->dispatch($changed, $context, false);

        return true;
    }

    /**
     * Auftrag abgeschlossen (alle Positionen in PositionState::FINISHED, ArchiveRetention::updateCompletion): Auslöser
     * `ordo.order.completed` für alle Positionen des Auftrags – stornierte bekommen keinen Stand, schon abgeschlossene
     * bleiben (Regeln 5/6 in StageRules::automaticSkip). Wirft nie.
     */
    public function completeOrder(string $ordoOrderId, Context $context): int
    {
        try {
            if (!Uuid::isValid($ordoOrderId)) {
                return 0;
            }
            $positionIds = $this->connection->fetchFirstColumn(
                'SELECT LOWER(HEX(id)) FROM ld_ordo_position WHERE ordo_order_id = :id',
                ['id' => Uuid::fromHexToBytes(strtolower($ordoOrderId))]
            );
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Abschluss für den Stand nicht auswertbar', ['ordoOrderId' => $ordoOrderId, 'exception' => $e->getMessage()]);

            return 0;
        }

        return $this->apply(StageEvents::ORDO_ORDER_COMPLETED, null, ['positionIds' => $positionIds], [
            'reason' => 'Alle Positionen versendet, geliefert oder storniert',
        ], $context);
    }

    /**
     * Automatisch setzen.
     *
     * @param array{lineItemIds?: list<string>, positionIds?: list<string>, orderIds?: list<string>} $target
     * @param array{eventId?: ?string, occurredAt?: ?string, reason?: ?string, actor?: ?array<string, mixed>, trackingCodes?: list<string>} $meta
     */
    public function apply(string $eventName, ?string $matchKey, array $target, array $meta, Context $context): int
    {
        try {
            $stageId = StageRules::pickStage($this->triggers($eventName), $matchKey);
            if ($stageId === null) {
                return 0;
            }
            $stage = $this->stageProvider->stages([$stageId], [self::germanLanguage($this->connection)])[$stageId] ?? null;
            if ($stage === null) {
                return 0;
            }
            $occurredAt = StageEvents::date($meta['occurredAt'] ?? null);
            $setAt = $occurredAt?->setTimezone(new \DateTimeZone('UTC')) ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
            $eventId = \is_string($meta['eventId'] ?? null) ? $meta['eventId'] : null;

            $count = 0;
            foreach ($this->positionIds($target) as $positionId) {
                try {
                    $changed = $this->connection->transactional(function () use ($positionId, $stage, $eventId, $occurredAt, $setAt, $eventName, $matchKey, $meta): ?array {
                        $position = $this->lock($positionId);
                        if ($position === null) {
                            return null;
                        }
                        $position['seenEventIds'] = $eventId !== null && $this->seen($positionId, $eventId) ? [$eventId] : [];
                        $skip = StageRules::automaticSkip($position, ['stageId' => $stage['id'], 'area' => $stage['area'], 'technicalName' => $stage['technicalName'] ?? null], $eventId, $occurredAt);
                        if ($skip === StageRules::SKIP_AFTER_SHIPPED) {
                            $this->logger->info('Ordo: Stand nach dem Versand nicht zurückgesetzt', [
                                'positionId' => $positionId, 'event' => $eventName, 'matchKey' => $matchKey, 'eventId' => $eventId,
                                'state' => $position['state'], 'stage' => $position['technicalName'], 'target' => $stage['technicalName'] ?? null,
                                'reason' => $skip,
                            ]);
                        }
                        if ($skip !== null) {
                            return null;
                        }

                        // Automatik ohne Benutzer im Protokoll, auch wenn ein Benutzer das Ereignis ausgelöst hat
                        return $this->write($position, $stage, $setAt, [
                            'source' => self::SOURCE_AUTOMATIC,
                            'reason' => $meta['reason'] ?? null,
                            'eventName' => $eventName,
                            'matchKey' => $matchKey,
                            'eventId' => $eventId,
                            'occurredAt' => $meta['occurredAt'] ?? null,
                            'actor' => $meta['actor'] ?? null,
                            // Sendungsnummern aus dem Ereignis (Vectura `shipped`), nur wenn vorhanden
                            ...(($meta['trackingCodes'] ?? []) !== [] ? ['trackingCodes' => $meta['trackingCodes']] : []),
                        ], Context::createDefaultContext());
                    });
                } catch (\Throwable $e) {
                    $this->logger->error('Ordo: Stand konnte nicht gesetzt werden', ['positionId' => $positionId, 'event' => $eventName, 'exception' => $e->getMessage()]);
                    continue;
                }
                if ($changed !== null) {
                    ++$count;
                    $this->dispatch($changed, $context);
                }
            }

            return $count;
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Ereignis für den Stand nicht auswertbar', ['event' => $eventName, 'exception' => $e->getMessage()]);

            return 0;
        }
    }

    /**
     * Partnerportal-Ereignis nur ins Protokoll (StageEvents::readProtocol): ein Eintrag am Auftrag, gleiche `eventId`
     * nur einmal. Wirft nie; gibt zurück, ob ein Eintrag geschrieben wurde.
     *
     * @param array{type: string, orderId: string, payload: array<string, mixed>} $protocol
     */
    public function protocol(array $protocol, Context $context): bool
    {
        try {
            $ordoOrderId = $this->connection->fetchOne('SELECT LOWER(HEX(id)) FROM ld_ordo_order WHERE order_id = :id', ['id' => Uuid::fromHexToBytes($protocol['orderId'])]);
            if (!\is_string($ordoOrderId)) {
                return false;
            }
            $eventId = $protocol['payload']['eventId'] ?? null;
            if (\is_string($eventId) && $this->connection->fetchOne(
                'SELECT 1 FROM ld_ordo_event WHERE ordo_order_id = :order AND type = :type AND JSON_UNQUOTE(JSON_EXTRACT(payload, \'$.eventId\')) = :eventId LIMIT 1',
                ['order' => Uuid::fromHexToBytes($ordoOrderId), 'type' => $protocol['type'], 'eventId' => $eventId]
            )) {
                return false;
            }
            $this->orderFileService->log($ordoOrderId, $protocol['type'], null, $protocol['payload'], Context::createDefaultContext());

            return true;
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Partnerportal-Ereignis nicht protokolliert', ['type' => $protocol['type'], 'exception' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * Opus `opus.step.rerouted` (StageEvents::readRerouted): je Position ein Protokolleintrag `opus_rerouted`, kein Stand und
     * kein Statuswechsel. Akteur aus `actor` (Benutzer) bzw. Automatik. Doppelte Ereignisse: gleiche `eventId` an der Position,
     * ohne `eventId` gleicher Ausgangs- und Zielschritt. Wirft nie; gibt die Zahl der Einträge zurück.
     *
     * @param array{lineItemIds: list<string>, message: string, payload: array<string, mixed>} $rerouted
     */
    public function rerouted(array $rerouted, Context $context): int
    {
        try {
            $payload = $rerouted['payload'];
            $actor = \is_array($payload['actor'] ?? null) ? $payload['actor'] : [];
            $logContext = ($actor['type'] ?? null) === 'user' && \is_string($actor['userId'] ?? null) && Uuid::isValid($actor['userId'])
                ? new Context(new AdminApiSource($actor['userId']))
                : Context::createDefaultContext();
            $count = 0;
            foreach ($this->positionIds(['lineItemIds' => $rerouted['lineItemIds']]) as $positionId) {
                $ordoOrderId = $this->connection->fetchOne('SELECT LOWER(HEX(ordo_order_id)) FROM ld_ordo_position WHERE id = :id', ['id' => Uuid::fromHexToBytes($positionId)]);
                if (!\is_string($ordoOrderId) || $this->rerouteSeen($positionId, $payload)) {
                    continue;
                }
                $this->orderFileService->log($ordoOrderId, StageEvents::REROUTED_TYPE, $rerouted['message'], $payload, $logContext, $positionId);
                ++$count;
            }

            return $count;
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Umleiten aus Opus nicht protokolliert', ['exception' => $e->getMessage()]);

            return 0;
        }
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function rerouteSeen(string $positionId, array $payload): bool
    {
        $sql = 'SELECT 1 FROM ld_ordo_event WHERE position_id = :position AND type = :type AND ';
        $params = ['position' => Uuid::fromHexToBytes($positionId), 'type' => StageEvents::REROUTED_TYPE];
        if (\is_string($payload['eventId'] ?? null)) {
            $sql .= 'JSON_UNQUOTE(JSON_EXTRACT(payload, \'$.eventId\')) = :eventId';
            $params['eventId'] = $payload['eventId'];
        } elseif (\is_string($payload['stepId'] ?? null) && \is_string($payload['toStepId'] ?? null)) {
            $sql .= 'JSON_UNQUOTE(JSON_EXTRACT(payload, \'$.stepId\')) = :stepId AND JSON_UNQUOTE(JSON_EXTRACT(payload, \'$.toStepId\')) = :toStepId';
            $params += ['stepId' => $payload['stepId'], 'toStepId' => $payload['toStepId']];
        } else {
            return false;
        }

        return (bool) $this->connection->fetchOne($sql . ' LIMIT 1', $params);
    }

    /**
     * @return list<array{matchKey: ?string, active: bool, stageId: string, stageActive: bool}>
     */
    private function triggers(string $eventName): array
    {
        return array_map(static fn (array $row): array => [
            'matchKey' => $row['match_key'] !== null ? (string) $row['match_key'] : null,
            'active' => (bool) $row['active'],
            'stageId' => (string) $row['stageId'],
            'stageActive' => (bool) $row['stageActive'],
        ], $this->connection->fetchAllAssociative(
            'SELECT t.match_key, t.active, LOWER(HEX(t.stage_id)) AS stageId, s.active AS stageActive
             FROM ld_ordo_stage_trigger t JOIN ld_ordo_stage s ON s.id = t.stage_id
             WHERE t.event_name = :name',
            ['name' => $eventName]
        ));
    }

    /**
     * @param array{lineItemIds?: list<string>, positionIds?: list<string>, orderIds?: list<string>} $target
     *
     * @return list<string>
     */
    private function positionIds(array $target): array
    {
        $valid = static fn (array $ids): array => array_values(array_unique(array_filter(array_map(static fn ($id) => \is_string($id) ? strtolower($id) : '', $ids), [Uuid::class, 'isValid'])));
        $ids = $valid($target['positionIds'] ?? []);
        foreach ([
            'lineItemIds' => 'SELECT LOWER(HEX(id)) FROM ld_ordo_position WHERE order_line_item_id IN (:ids)',
            'orderIds' => 'SELECT LOWER(HEX(p.id)) FROM ld_ordo_position p JOIN ld_ordo_order o ON o.id = p.ordo_order_id WHERE o.order_id IN (:ids)',
        ] as $field => $sql) {
            $list = $valid($target[$field] ?? []);
            if ($list !== []) {
                array_push($ids, ...$this->connection->fetchFirstColumn($sql, ['ids' => Uuid::fromHexToBytesList($list)], ['ids' => ArrayParameterType::BINARY]));
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Position sperren und lesen (innerhalb der Transaktion).
     *
     * @return array{id: string, ordoOrderId: string, lineItemId: string, orderId: string, stageId: ?string, area: ?string, technicalName: ?string, setAt: ?\DateTimeImmutable, state: ?string}|null
     */
    private function lock(string $positionId): ?array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(p.id)) AS id, LOWER(HEX(p.ordo_order_id)) AS ordoOrderId, LOWER(HEX(p.order_line_item_id)) AS lineItemId,
                    LOWER(HEX(o.order_id)) AS orderId, LOWER(HEX(p.stage_id)) AS stageId, p.stage_set_at, s.area, s.technical_name,
                    st.technical_name AS state, p.customer_freeze IS NOT NULL AS frozen
             FROM ld_ordo_position p
             JOIN ld_ordo_order o ON o.id = p.ordo_order_id
             LEFT JOIN ld_ordo_stage s ON s.id = p.stage_id
             LEFT JOIN state_machine_state st ON st.id = p.state_id
             WHERE p.id = :id FOR UPDATE',
            ['id' => Uuid::fromHexToBytes($positionId)]
        );
        if ($row === false) {
            return null;
        }

        return [
            'id' => $row['id'],
            'ordoOrderId' => $row['ordoOrderId'],
            'lineItemId' => $row['lineItemId'],
            'orderId' => $row['orderId'],
            'stageId' => $row['stageId'],
            'area' => $row['area'] !== null ? (string) $row['area'] : null,
            'technicalName' => $row['technical_name'] !== null ? (string) $row['technical_name'] : null,
            'setAt' => $row['stage_set_at'] !== null ? new \DateTimeImmutable((string) $row['stage_set_at'], new \DateTimeZone('UTC')) : null,
            'state' => $row['state'] !== null ? (string) $row['state'] : null,
            // ab 1.52 (5.34.14): Kundenstand eingefroren
            'frozen' => (bool) ($row['frozen'] ?? false),
        ];
    }

    private function seen(string $positionId, string $eventId): bool
    {
        return (bool) $this->connection->fetchOne(
            'SELECT 1 FROM ld_ordo_event WHERE position_id = :position AND type = :type
             AND JSON_UNQUOTE(JSON_EXTRACT(payload, \'$.eventId\')) = :eventId LIMIT 1',
            ['position' => Uuid::fromHexToBytes($positionId), 'type' => self::EVENT_TYPE, 'eventId' => $eventId]
        );
    }

    /**
     * Position schreiben und protokollieren; gibt die Werte für das Ereignis zurück.
     *
     * @param array<string, mixed> $position
     * @param array<string, mixed> $stage
     * @param array<string, mixed> $origin
     *
     * @return array<string, mixed>
     */
    private function write(array $position, array $stage, \DateTimeImmutable $setAt, array $origin, Context $logContext): array
    {
        $at = $setAt->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        $customer = StageRules::customerChanged($stage['visibility']);
        $customerStage = $customer ? $stage : null;
        // ab 1.19: interner Stand mit Ersatzstand für den Kunden (z. B. Manuelle Prüfung → Prüfung)
        $standIn = $this->standIn(StageRules::standInName($stage['visibility'], $stage['technicalName'] ?? null));
        if ($standIn !== null && StageRules::useStandIn($standIn, $this->customerStage($position['id'])['customerStageId'])) {
            $customer = true;
            $customerStage = $standIn;
        }
        // ab 1.34: solange die Zahlung fehlt, sieht der Kunde weiter „Wartet auf Zahlung“ statt des Proba-Fortschritts
        if ($customerStage !== null && StageRules::holdForPayment($position['state'] ?? null, $this->customerStage($position['id'])['customerTechnicalName'],
            $stage['technicalName'] ?? null)) {
            $customer = false;
            $customerStage = null;
        }
        // ab 1.52 (5.34.14): solange eingefroren, wird der neue Stand nur intern gesetzt und protokolliert, nicht als Kundenstand
        if (!empty($position['frozen'])) {
            $customer = false;
            $customerStage = null;
        }
        $source = PositionStageProvider::source($origin['eventName']);
        $update = ['stage_id' => Uuid::fromHexToBytes($stage['id']), 'stage_set_at' => $at, 'stage_source' => $source];
        if ($customerStage !== null) {
            $update['customer_stage_id'] = Uuid::fromHexToBytes($customerStage['id']);
            $update['customer_stage_set_at'] = $at;
            $update['customer_stage_source'] = $source;
        }
        $this->connection->update('ld_ordo_position', $update, ['id' => Uuid::fromHexToBytes($position['id'])]);

        $payload = [
            'stageId' => $stage['id'],
            'technicalName' => $stage['technicalName'],
            'area' => $stage['area'],
            'visibility' => $stage['visibility'],
            'setAt' => $setAt->format(\DATE_ATOM),
            'previousStageId' => $position['stageId'],
            'previousTechnicalName' => $position['technicalName'],
            'customerChanged' => $customer,
            // ab 1.52 (5.34.14): intern gesetzt, solange der Kundenstand eingefroren ist (nicht im Kundenverlauf)
            ...(!empty($position['frozen']) ? ['customerFrozen' => true] : []),
            ...($customerStage !== null && $customerStage['id'] !== $stage['id'] ? ['customerStageTechnicalName' => $customerStage['technicalName']] : []),
            ...$origin,
        ];
        $this->orderFileService->log($position['ordoOrderId'], self::EVENT_TYPE, $stage['name'], $payload, $logContext, $position['id']);

        $customerRow = $customerStage !== null ? ['customerStageId' => $customerStage['id'], 'customerStageSetAt' => $setAt->format(\DATE_ATOM)]
            : array_intersect_key($this->customerStage($position['id']), ['customerStageId' => true, 'customerStageSetAt' => true]);

        return [
            'positionId' => $position['id'],
            'lineItemId' => $position['lineItemId'],
            'orderId' => $position['orderId'],
            ...$customerRow,
            ...$payload,
            'key' => $stage['technicalName'],
            'customerText' => ($customerStage ?? $stage)['customerText'] ?? null,
        ];
    }

    /**
     * Ersatzstand für den Kunden laden (ab 1.19), Texte deutsch wie beim gesetzten Stand.
     *
     * @return array<string, mixed>|null
     */
    private function standIn(?string $technicalName): ?array
    {
        if ($technicalName === null) {
            return null;
        }
        $id = $this->connection->fetchOne('SELECT LOWER(HEX(id)) FROM ld_ordo_stage WHERE technical_name = :name', ['name' => $technicalName]);
        if (!\is_string($id)) {
            return null;
        }

        return $this->stageProvider->stages([$id], [self::germanLanguage($this->connection)])[$id] ?? null;
    }

    /**
     * @return array{customerStageId: ?string, customerStageSetAt: ?string, customerTechnicalName: ?string}
     */
    private function customerStage(string $positionId): array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(p.customer_stage_id)) AS id, p.customer_stage_set_at, s.technical_name
             FROM ld_ordo_position p LEFT JOIN ld_ordo_stage s ON s.id = p.customer_stage_id WHERE p.id = :id',
            ['id' => Uuid::fromHexToBytes($positionId)]
        );

        return [
            'customerStageId' => $row !== false && $row['id'] !== null ? (string) $row['id'] : null,
            'customerStageSetAt' => $row !== false && $row['customer_stage_set_at'] !== null ? PositionStageProvider::atom((string) $row['customer_stage_set_at']) : null,
            'customerTechnicalName' => $row !== false && $row['technical_name'] !== null ? (string) $row['technical_name'] : null,
        ];
    }

    /**
     * @param array<string, mixed> $changed
     */
    private function dispatch(array $changed, Context $context, bool $flow = true): void
    {
        $values = array_intersect_key($changed, array_flip([
            'positionId', 'lineItemId', 'orderId', 'stageId', 'key', 'technicalName', 'area', 'visibility', 'customerText', 'previousStageId',
            'previousTechnicalName', 'customerChanged', 'source', 'reason', 'eventName', 'matchKey', 'eventId',
        ]));
        // ab 1.9 (F27 a): „Best.-Nr. - Pos.“ für Mails
        $values += $this->positionNumber?->values(\is_string($changed['positionId'] ?? null) ? $changed['positionId'] : null) ?? ['positionNumber' => null, 'positionIndex' => null];
        try {
            $event = $flow ? new PositionStageChangedEvent($values, $context) : new PositionStageInternalEvent($values, $context);
            $this->dispatcher->dispatch($event, $event->getName());
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: ordo.position.stage_changed fehlgeschlagen', ['positionId' => $changed['positionId'], 'exception' => $e->getMessage()]);
        }
    }

    /** Sprache für den Protokolltext (de-DE, sonst Systemsprache). */
    private static function germanLanguage(Connection $connection): string
    {
        static $id = null;
        if ($id === null) {
            $found = $connection->fetchOne(
                'SELECT LOWER(HEX(l.id)) FROM language l JOIN locale lo ON lo.id = l.locale_id WHERE lo.code = \'de-DE\' LIMIT 1'
            );
            $id = \is_string($found) ? $found : Defaults::LANGUAGE_SYSTEM;
        }

        return $id;
    }
}
