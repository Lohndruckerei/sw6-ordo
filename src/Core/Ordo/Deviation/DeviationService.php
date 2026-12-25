<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Deviation;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Core\Ordo\Shipping\ShippingService;
use Lohndruckerei\Ordo\Event\OrderDeviationDecidedEvent;
use Lohndruckerei\Ordo\Service\OrderFileService;
use Lohndruckerei\Ordo\Service\PositionNumber;
use Lohndruckerei\Ordo\Service\TaskRules;
use Lohndruckerei\Ordo\Service\TaskService;
use Psr\Log\LoggerInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * „Abweichung von der Bestellung“ (Vertrag 1.53, admin-api.md 5.35). Opus meldet je Job den vollen Stand
 * (`opus.order.deviation_changed`); Ordo legt die Abweichungen an, gleicht ab (hinfällig, geändert, `revision`), legt die Aufgabe
 * `deviation` für den Kundenservice an und hält dessen Entscheidung (Hinweis, Nachberechnung, stillschweigend). Der Auftrag läuft
 * weiter; Preis und Rechnung ändern sich nur über „Nachberechnen“ (5.17.4).
 */
class DeviationService
{
    public const SOURCE_OPUS = 'opus';
    public const SERVICE_STATION_TYPE = 'list:ld.ordo.workspace/service';

    private const HEX = '/^[0-9a-f]{32}$/';

    private const SELECT = 'SELECT LOWER(HEX(d.`id`)) AS id, d.`source_plugin` AS sourcePlugin, LOWER(HEX(d.`job_id`)) AS jobId, d.`source_key` AS sourceKey,
            d.`revision`, d.`last_event_id` AS lastEventId, LOWER(HEX(d.`ordo_order_id`)) AS ordoOrderId, LOWER(HEX(d.`order_id`)) AS orderId,
            LOWER(HEX(d.`position_id`)) AS positionId, LOWER(HEX(d.`line_item_id`)) AS lineItemId, d.`label`, d.`ordered`, d.`changed`,
            d.`reported_by` AS reportedBy, d.`reported_at` AS reportedAt, d.`customer_text` AS customerText, d.`text_edited` AS textEdited,
            d.`decision`, LOWER(HEX(d.`charge_id`)) AS chargeId, d.`state`, d.`decided_by` AS decidedBy, d.`decided_at` AS decidedAt, d.`reason`,
            d.`created_at` AS createdAt, d.`updated_at` AS updatedAt
        FROM `ld_ordo_deviation` d';

    public function __construct(
        private readonly Connection $connection,
        private readonly OrderFileService $orderFiles,
        private readonly TaskService $tasks,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly LoggerInterface $logger,
        private readonly ?DeviationInfoService $info = null,
        private readonly ?PositionNumber $positionNumber = null,
    ) {
    }

    // ----------------------------------------------------------------------------------------------------------------------------
    // Meldung von Opus (5.35.1)

    /**
     * `opus.order.deviation_changed` verarbeiten (Werte wie `getValues()['opus']`). Wirft nicht bei fremden Daten: Unbrauchbares
     * wird übergangen und geloggt.
     *
     * @param array<string, mixed> $data
     */
    public function onChanged(array $data, Context $context): void
    {
        $jobId = self::id($data['jobId'] ?? null);
        if ($jobId === null) {
            $this->logger->info('Ordo: Abweichung ohne jobId übergangen.');

            return;
        }
        $payload = DeviationRules::payload($data['deviation'] ?? null);
        $eventId = \is_string($data['eventId'] ?? null) && trim($data['eventId']) !== '' ? mb_substr(trim($data['eventId']), 0, 64) : null;
        $effects = [];

        $this->connection->beginTransaction();
        try {
            $rows = [];
            foreach ($this->connection->fetchAllAssociative(self::SELECT . ' WHERE d.`source_plugin` = :plugin AND d.`job_id` = :job FOR UPDATE',
                ['plugin' => self::SOURCE_OPUS, 'job' => Uuid::fromHexToBytes($jobId)]) as $row) {
                $row = self::row($row);
                $rows[$row['sourceKey']] = $row;
            }
            $lastRevision = $rows === [] ? null : max(array_column($rows, 'revision'));
            $seen = $eventId !== null && \in_array($eventId, array_column($rows, 'lastEventId'), true);
            if ($seen || DeviationRules::isStale($payload['revision'], $lastRevision)) {
                $this->connection->commit();

                return;
            }
            $plan = DeviationRules::reconcile($rows, $payload['items'], $payload['clearedKeys']);
            $target = null;
            if ($plan['create'] !== [] || $plan['revive'] !== [] || $plan['changed'] !== []) {
                $target = $this->target($data, $rows);
                if ($target === null) {
                    $this->connection->commit();
                    $this->logger->info('Ordo: Abweichung ohne Ordo-Position übergangen.', ['jobId' => $jobId, 'lineItemId' => $data['lineItemId'] ?? null]);

                    return;
                }
            }
            $now = self::now();
            $revision = max($payload['revision'] ?? 0, $lastRevision ?? 0);

            foreach ($plan['create'] as $key) {
                $item = $payload['items'][$key];
                $id = Uuid::randomHex();
                $text = DeviationRules::text($item['label'], $item['ordered'], $item['changed'], $target['locale']);
                $this->connection->insert('ld_ordo_deviation', [
                    'id' => Uuid::fromHexToBytes($id),
                    'source_plugin' => self::SOURCE_OPUS,
                    'job_id' => Uuid::fromHexToBytes($jobId),
                    'source_key' => $key,
                    'revision' => $revision,
                    'last_event_id' => $eventId,
                    'ordo_order_id' => Uuid::fromHexToBytes($target['ordoOrderId']),
                    'order_id' => Uuid::fromHexToBytes($target['orderId']),
                    'position_id' => Uuid::fromHexToBytes($target['positionId']),
                    'line_item_id' => Uuid::fromHexToBytes($target['lineItemId']),
                    'label' => self::json($item['label']),
                    'ordered' => self::json($item['ordered']),
                    'changed' => self::json($item['changed']),
                    'reported_by' => $item['by'] !== null ? self::json($item['by']) : null,
                    'reported_at' => self::date($item['at']),
                    'customer_text' => $text,
                    'text_edited' => 0,
                    'decision' => null,
                    'state' => DeviationRules::STATE_OPEN,
                    'created_at' => $now,
                ]);
                $effects[] = ['kind' => 'reported', 'id' => $id, 'ordoOrderId' => $target['ordoOrderId'], 'positionId' => $target['positionId'],
                    'lineItemId' => $target['lineItemId'], 'text' => $text, 'key' => $key, 'jobId' => $jobId];
            }

            foreach ([...$plan['revive'], ...$plan['changed']] as $key) {
                $row = $rows[$key];
                $item = $payload['items'][$key];
                $locale = $target['locale'];
                $default = DeviationRules::text($item['label'], $item['ordered'], $item['changed'], $locale);
                $next = DeviationRules::reopen($row['decision'], $row['customerText'], $row['textEdited'], $default);
                $revived = \in_array($key, $plan['revive'], true);
                $this->connection->update('ld_ordo_deviation', [
                    'label' => self::json($item['label']),
                    'ordered' => self::json($item['ordered']),
                    'changed' => self::json($item['changed']),
                    'reported_by' => $item['by'] !== null ? self::json($item['by']) : null,
                    'reported_at' => self::date($item['at']),
                    'customer_text' => $next['customerText'],
                    'decision' => $next['decision'],
                    'state' => $next['state'],
                    'position_id' => Uuid::fromHexToBytes($target['positionId']),
                    'line_item_id' => Uuid::fromHexToBytes($target['lineItemId']),
                    'updated_at' => $now,
                ], ['id' => Uuid::fromHexToBytes($row['id'])]);
                $effects[] = ['kind' => $revived ? 'revived' : 'changed', 'id' => $row['id'], 'ordoOrderId' => $row['ordoOrderId'], 'positionId' => $target['positionId'],
                    'lineItemId' => $target['lineItemId'], 'text' => $next['customerText'], 'newValue' => $default, 'keepSurcharge' => $next['keepSurcharge'],
                    'textEdited' => $row['textEdited'], 'chargeId' => $row['chargeId'], 'previousDecision' => $row['decision'],
                    'previous' => DeviationRules::pick($row['changed'], $locale), 'current' => DeviationRules::pick($item['changed'], $locale), 'key' => $key, 'jobId' => $jobId];
            }

            foreach ($plan['refresh'] as $key) {
                $row = $rows[$key];
                $item = $payload['items'][$key];
                $update = ['label' => self::json($item['label']), 'ordered' => self::json($item['ordered']), 'updated_at' => $now];
                if (!$row['textEdited'] && $row['decision'] !== DeviationRules::SURCHARGE) {
                    $update['customer_text'] = DeviationRules::text($item['label'], $item['ordered'], $item['changed'], $target['locale'] ?? $this->locale($row['orderId']));
                }
                $this->connection->update('ld_ordo_deviation', $update, ['id' => Uuid::fromHexToBytes($row['id'])]);
            }

            foreach ($plan['withdraw'] as $key) {
                $row = $rows[$key];
                $this->connection->update('ld_ordo_deviation', ['state' => DeviationRules::STATE_WITHDRAWN, 'updated_at' => $now], ['id' => Uuid::fromHexToBytes($row['id'])]);
                $effects[] = ['kind' => 'withdrawn', 'id' => $row['id'], 'ordoOrderId' => $row['ordoOrderId'], 'positionId' => $row['positionId'],
                    'lineItemId' => $row['lineItemId'], 'text' => $row['customerText'], 'key' => $key, 'jobId' => $jobId];
            }

            // `revision` je Job: alle Zeilen des Jobs tragen die zuletzt verarbeitete
            $this->connection->executeStatement(
                'UPDATE `ld_ordo_deviation` SET `revision` = :revision, `last_event_id` = :event WHERE `source_plugin` = :plugin AND `job_id` = :job',
                ['revision' => $revision, 'event' => $eventId, 'plugin' => self::SOURCE_OPUS, 'job' => Uuid::fromHexToBytes($jobId)],
            );
            $this->connection->commit();
        } catch (\Throwable $e) {
            if ($this->connection->isTransactionActive()) {
                $this->connection->rollBack();
            }
            throw $e;
        }

        foreach ($effects as $effect) {
            $this->effect($effect, $data, $context);
        }
    }

    // ----------------------------------------------------------------------------------------------------------------------------
    // Routen (5.35.3)

    /**
     * `GET /order/{ordoOrderId}/deviations`: ohne `withdrawn`, außer `$all`. Zusätzlich `invoiceExists` (Akte: „Rechnung schon
     * erstellt – Hinweis erscheint erst auf einer neuen Rechnung“).
     *
     * @return array{deviations: list<array<string, mixed>>, invoiceExists: bool}
     */
    public function list(string $ordoOrderId, bool $all): array
    {
        $order = $this->ordoOrder($ordoOrderId);
        $rows = array_map([self::class, 'row'], $this->connection->fetchAllAssociative(
            self::SELECT . ' LEFT JOIN `order_line_item` li ON li.`id` = d.`line_item_id` AND li.`version_id` = :live
              WHERE d.`ordo_order_id` = :id' . ($all ? '' : " AND d.`state` <> 'withdrawn'") . '
              ORDER BY COALESCE(li.`position`, 2147483647), d.`reported_at`, d.`created_at`',
            ['id' => Uuid::fromHexToBytes($ordoOrderId), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
        ));

        return ['deviations' => $this->present($rows), 'invoiceExists' => $this->invoiceExists($order['orderId'])];
    }

    /**
     * `POST /deviation/{id}/decide`: notice|silent; `surcharge` nur über „Nachberechnen“. Aufgabe erledigt, Protokoll
     * `deviation_decided`, Flow-Ereignis `ordo.order_deviation.decided`. Rechte prüft der Controller.
     *
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed> die Abweichung
     */
    public function decide(string $deviationId, array $input, Context $context): array
    {
        $clean = DeviationRules::decision($input);
        $row = $this->load($deviationId);
        $blocked = DeviationRules::decideBlocked($row['state'], $row['decision'], $this->invoiceExists($row['orderId']));
        if ($blocked !== null) {
            throw new \DomainException($blocked);
        }
        $text = $row['customerText'];
        $edited = $row['textEdited'];
        if ($clean['customerText'] !== null) {
            $default = DeviationRules::text($row['label'], $row['ordered'], $row['changed'], $this->locale($row['orderId']));
            $text = $clean['customerText'];
            $edited = $text !== $default;
        }
        $actor = $this->actor($context);
        $now = self::now();
        $this->connection->update('ld_ordo_deviation', [
            'decision' => $clean['decision'],
            'state' => DeviationRules::STATE_DECIDED,
            'customer_text' => $text,
            'text_edited' => $edited ? 1 : 0,
            'decided_by' => self::json($actor),
            'decided_at' => $now,
            'reason' => $clean['reason'],
            'updated_at' => $now,
        ], ['id' => Uuid::fromHexToBytes($row['id'])]);

        $label = $clean['decision'] === DeviationRules::NOTICE ? 'Hinweis auf Rechnung und Lieferschein' : 'stillschweigend (nur intern)';
        $this->decided($row, $clean['decision'], $text, $label, $clean['reason'], null, $actor, $context);

        return $this->present([$this->load($row['id'])])[0];
    }

    /**
     * Vor dem Buchen einer Nachberechnung mit `deviationId` (5.17.4 erweitert): gehört die Abweichung zur Akte, und darf sie
     * nachberechnet werden?
     *
     * @return array<string, mixed>
     */
    public function forCharge(mixed $deviationId, string $ordoOrderId): array
    {
        $id = self::id($deviationId);
        if ($id === null) {
            throw new \InvalidArgumentException('Die Abweichung ist ungültig.');
        }
        $row = $this->load($id);
        if ($row['ordoOrderId'] !== strtolower($ordoOrderId)) {
            throw new \InvalidArgumentException('Die Abweichung gehört nicht zu dieser Akte.');
        }
        $blocked = DeviationRules::chargeBlocked($row['state'], $row['decision']);
        if ($blocked !== null) {
            throw new \InvalidArgumentException($blocked);
        }

        return $row;
    }

    /** Nachberechnung gebucht (`charged`): Abweichung auf `surcharge` mit `chargeId`. Wirft nie (die Buchung steht schon). */
    public function markSurcharge(string $deviationId, string $chargeId, string $chargeLabel, Context $context): void
    {
        try {
            $row = $this->load($deviationId);
            $actor = $this->actor($context);
            $now = self::now();
            $this->connection->update('ld_ordo_deviation', [
                'decision' => DeviationRules::SURCHARGE,
                'charge_id' => Uuid::fromHexToBytes($chargeId),
                'state' => DeviationRules::STATE_DECIDED,
                'decided_by' => self::json($actor),
                'decided_at' => $now,
                'updated_at' => $now,
            ], ['id' => Uuid::fromHexToBytes($row['id'])]);
            $this->decided($row, DeviationRules::SURCHARGE, $row['customerText'], 'Nachberechnung „' . $chargeLabel . '“', null, $chargeId, $actor, $context);
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Abweichung nach der Nachberechnung nicht aktualisiert.', ['deviation' => $deviationId, 'charge' => $chargeId, 'exception' => $e->getMessage()]);
        }
    }

    // ----------------------------------------------------------------------------------------------------------------------------

    /**
     * @param array<string, mixed>      $row
     * @param array<string, mixed>|null $actor
     */
    private function decided(array $row, string $decision, string $text, string $label, ?string $reason, ?string $chargeId, ?array $actor, Context $context): void
    {
        $this->tasks->resolveByRef(TaskRules::DEVIATION, 'source', $row['id'], 'Entschieden: ' . $label);
        try {
            $this->orderFiles->log($row['ordoOrderId'], 'deviation_decided', 'Abweichung entschieden: ' . $label . ' – ' . $text . ($reason !== null ? '. Notiz: ' . $reason : ''),
                ['deviationId' => $row['id'], 'decision' => $decision, 'customerText' => $text, 'chargeId' => $chargeId, 'lineItemId' => $row['lineItemId'], 'reason' => $reason],
                $context, $row['positionId']);
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Protokoll zur Abweichung nicht geschrieben.', ['deviation' => $row['id'], 'exception' => $e->getMessage()]);
        }
        try {
            $salesChannelId = $this->connection->fetchOne(
                'SELECT LOWER(HEX(`sales_channel_id`)) FROM `order` WHERE `id` = :id AND `version_id` = :live',
                ['id' => Uuid::fromHexToBytes($row['orderId']), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
            );
            if (\is_string($salesChannelId)) {
                $values = ['deviationId' => $row['id'], 'orderId' => $row['orderId'], 'lineItemId' => $row['lineItemId'], 'decision' => $decision,
                    'customerText' => $text, 'actor' => $actor, 'eventId' => Uuid::randomHex()];
                $this->dispatcher->dispatch(new OrderDeviationDecidedEvent($values, $row['orderId'], [], $salesChannelId, $context), OrderDeviationDecidedEvent::EVENT_NAME);
            }
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Ereignis ordo.order_deviation.decided nicht ausgelöst.', ['deviation' => $row['id'], 'exception' => $e->getMessage()]);
        }
    }

    /**
     * Protokoll und Aufgabe nach dem Abgleich (außerhalb der Transaktion). Fehler werden geloggt, nicht weitergereicht.
     *
     * @param array<string, mixed> $effect
     * @param array<string, mixed> $data
     */
    private function effect(array $effect, array $data, Context $context): void
    {
        try {
            $payload = ['deviationId' => $effect['id'], 'jobId' => $effect['jobId'], 'key' => $effect['key'], 'lineItemId' => $effect['lineItemId'],
                'actor' => \is_array($data['actor'] ?? null) ? $data['actor'] : null, 'eventId' => $data['eventId'] ?? null, 'plugin' => self::SOURCE_OPUS];
            switch ($effect['kind']) {
                case 'reported':
                    $this->orderFiles->log($effect['ordoOrderId'], 'deviation_reported', 'Abweichung von der Bestellung gemeldet: ' . $effect['text'], $payload, $context, $effect['positionId']);
                    $this->task($effect, DeviationRules::taskMessage('reported', $effect['text']), $context);
                    break;
                case 'revived':
                case 'changed':
                    $type = $effect['kind'] === 'revived' ? 'deviation_reported' : 'deviation_changed';
                    $message = $effect['kind'] === 'revived'
                        ? 'Abweichung von der Bestellung erneut gemeldet: ' . $effect['newValue']
                        : 'Abweichung geändert: ' . $effect['previous'] . ' → ' . $effect['current']
                            . ($effect['previousDecision'] !== null && !$effect['keepSurcharge'] ? '. Die Entscheidung gilt nicht mehr.' : '');
                    $this->orderFiles->log($effect['ordoOrderId'], $type, $message, $payload + ['previousDecision' => $effect['previousDecision']], $context, $effect['positionId']);
                    $this->tasks->resolveByRef(TaskRules::DEVIATION, 'source', $effect['id'], 'Abweichung geändert, neue Aufgabe');
                    if ($effect['keepSurcharge']) {
                        $chargeLabel = $effect['chargeId'] !== null ? ($this->info?->chargeLabels([$effect['chargeId']])[$effect['chargeId']] ?? null) : null;
                        $this->task($effect, DeviationRules::taskMessage('surcharge_changed', $effect['text'], false, $chargeLabel, $effect['newValue']), $context, 'surcharge_changed');
                    } else {
                        $this->task($effect, DeviationRules::taskMessage($effect['kind'] === 'revived' ? 'reported' : 'changed', $effect['text'], (bool) $effect['textEdited'], null, $effect['newValue']), $context, $effect['kind']);
                    }
                    break;
                case 'withdrawn':
                    $this->orderFiles->log($effect['ordoOrderId'], 'deviation_changed', 'Abweichung hinfällig (Wert passt wieder bzw. Job abgebrochen): ' . $effect['text'], $payload + ['state' => DeviationRules::STATE_WITHDRAWN], $context, $effect['positionId']);
                    $this->tasks->resolveByRef(TaskRules::DEVIATION, 'source', $effect['id'], 'Abweichung hinfällig');
                    break;
            }
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Protokoll bzw. Aufgabe zur Abweichung nicht angelegt.', ['deviation' => $effect['id'], 'exception' => $e->getMessage()]);
        }
    }

    /** @param array<string, mixed> $effect */
    private function task(array $effect, string $message, Context $context, string $reason = 'reported'): void
    {
        $this->tasks->createManual(TaskRules::DEVIATION, $effect['ordoOrderId'], $effect['positionId'],
            ['sourceRef' => $effect['id'], 'workspaceId' => $this->serviceWorkspace()],
            ['deviationId' => $effect['id'], 'lineItemId' => $effect['lineItemId'], 'customerText' => $effect['text'], 'reason' => $reason, 'plugin' => self::SOURCE_OPUS],
            $message, $context);
    }

    /** Arbeitsplatz mit der Station „Kundenservice“ (`list:ld.ordo.workspace/service`), sonst null (dann gilt der Bereich). */
    private function serviceWorkspace(): ?string
    {
        $id = $this->connection->fetchOne(
            'SELECT LOWER(HEX(w.`id`)) FROM `ld_ordo_workspace` w
             JOIN `ld_ordo_workspace_station` ws ON ws.`workspace_id` = w.`id`
             JOIN `ld_ordo_station` s ON s.`id` = ws.`station_id`
             WHERE s.`type_key` = :type AND w.`active` = 1 ORDER BY s.`active` DESC, w.`position`, w.`created_at` LIMIT 1',
            ['type' => self::SERVICE_STATION_TYPE],
        );

        return \is_string($id) ? $id : null;
    }

    /**
     * Position, Akte, Bestellung und Sprache zur Meldung. `lineItemId` von Opus wird auf die Bestellposition oberster Ebene
     * hochgeführt (5.35.4: nie eine Kindposition). Ohne brauchbare Bestellposition: die der gespeicherten Zeilen.
     *
     * @param array<string, mixed>               $data
     * @param array<string, array<string, mixed>> $rows
     *
     * @return array{ordoOrderId: string, orderId: string, positionId: string, lineItemId: string, locale: string}|null
     */
    private function target(array $data, array $rows): ?array
    {
        $lineItemId = self::id($data['lineItemId'] ?? $data['orderLineItemId'] ?? null);
        $candidates = array_values(array_filter([$lineItemId, ...array_column($rows, 'lineItemId')]));
        foreach ($candidates as $candidate) {
            $top = $this->topLineItem((string) $candidate);
            $row = $this->connection->fetchAssociative(
                'SELECT LOWER(HEX(p.`id`)) AS positionId, LOWER(HEX(p.`ordo_order_id`)) AS ordoOrderId, LOWER(HEX(oo.`order_id`)) AS orderId
                 FROM `ld_ordo_position` p JOIN `ld_ordo_order` oo ON oo.`id` = p.`ordo_order_id`
                 WHERE p.`order_line_item_id` = :id LIMIT 1',
                ['id' => Uuid::fromHexToBytes($top)],
            );
            if ($row !== false) {
                return ['ordoOrderId' => (string) $row['ordoOrderId'], 'orderId' => (string) $row['orderId'], 'positionId' => (string) $row['positionId'],
                    'lineItemId' => $top, 'locale' => $this->locale((string) $row['orderId'])];
            }
        }

        return null;
    }

    /** Bestellposition oberster Ebene (über `parent_id`, höchstens 10 Ebenen). */
    private function topLineItem(string $lineItemId): string
    {
        $current = $lineItemId;
        for ($i = 0; $i < 10; ++$i) {
            $parent = $this->connection->fetchOne(
                'SELECT LOWER(HEX(`parent_id`)) FROM `order_line_item` WHERE `id` = :id AND `version_id` = :live',
                ['id' => Uuid::fromHexToBytes($current), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
            );
            if (!\is_string($parent) || $parent === '') {
                return $current;
            }
            $current = $parent;
        }

        return $current;
    }

    /** Sprache der Bestellung als de-DE/en-GB. */
    private function locale(string $orderId): string
    {
        $code = $this->connection->fetchOne(
            'SELECT lo.`code` FROM `order` o JOIN `language` la ON la.`id` = o.`language_id` JOIN `locale` lo ON lo.`id` = la.`locale_id`
             WHERE o.`id` = :id AND o.`version_id` = :live',
            ['id' => Uuid::fromHexToBytes($orderId), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
        );

        return DeviationRules::locale(\is_string($code) ? $code : null);
    }

    private function invoiceExists(string $orderId): bool
    {
        return $this->connection->fetchOne(
            'SELECT 1 FROM `document` d JOIN `document_type` t ON t.`id` = d.`document_type_id` WHERE d.`order_id` = :order AND t.`technical_name` IN (:types) LIMIT 1',
            ['order' => Uuid::fromHexToBytes($orderId), 'types' => ShippingService::INVOICE_TYPES], ['types' => ArrayParameterType::STRING]
        ) !== false;
    }

    /** @return array{orderId: string} */
    private function ordoOrder(string $ordoOrderId): array
    {
        $ordoOrderId = strtolower($ordoOrderId);
        if (preg_match(self::HEX, $ordoOrderId) !== 1) {
            throw new \OutOfBoundsException('Akte nicht gefunden.');
        }
        $orderId = $this->connection->fetchOne('SELECT LOWER(HEX(`order_id`)) FROM `ld_ordo_order` WHERE `id` = :id', ['id' => Uuid::fromHexToBytes($ordoOrderId)]);
        if (!\is_string($orderId)) {
            throw new \OutOfBoundsException('Akte nicht gefunden.');
        }

        return ['orderId' => $orderId];
    }

    /** @return array<string, mixed> */
    private function load(string $deviationId): array
    {
        $deviationId = strtolower($deviationId);
        if (preg_match(self::HEX, $deviationId) !== 1) {
            throw new \OutOfBoundsException('Abweichung nicht gefunden.');
        }
        $row = $this->connection->fetchAssociative(self::SELECT . ' WHERE d.`id` = :id', ['id' => Uuid::fromHexToBytes($deviationId)]);
        if ($row === false) {
            throw new \OutOfBoundsException('Abweichung nicht gefunden.');
        }

        return self::row($row);
    }

    /**
     * Antwortform 5.35.2 (ohne interne Hilfsfelder), dazu `positionNumber`.
     *
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array<string, mixed>>
     */
    private function present(array $rows): array
    {
        $numbers = $this->positionNumber?->forPositions(array_values(array_filter(array_column($rows, 'positionId')))) ?? [];

        return array_map(static function (array $row) use ($numbers): array {
            unset($row['lastEventId']);
            $row['positionNumber'] = $row['positionId'] !== null ? ($numbers[$row['positionId']]['positionNumber'] ?? null) : null;

            return $row;
        }, $rows);
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private static function row(array $row): array
    {
        foreach (['label', 'ordered', 'changed'] as $field) {
            $decoded = json_decode((string) $row[$field], true);
            $row[$field] = \is_array($decoded) ? $decoded : [];
        }
        foreach (['reportedBy', 'decidedBy'] as $field) {
            $decoded = $row[$field] !== null ? json_decode((string) $row[$field], true) : null;
            $row[$field] = \is_array($decoded) ? $decoded : null;
        }
        foreach (['reportedAt', 'decidedAt', 'createdAt', 'updatedAt'] as $field) {
            $row[$field] = $row[$field] !== null ? (new \DateTimeImmutable((string) $row[$field], new \DateTimeZone('UTC')))->format(\DATE_ATOM) : null;
        }
        $row['revision'] = (int) $row['revision'];
        $row['textEdited'] = (bool) $row['textEdited'];
        $row['sourceKey'] = (string) $row['sourceKey'];

        return $row;
    }

    /** @return array{type: string, name: ?string, userId: ?string} */
    private function actor(Context $context): array
    {
        $user = $this->orderFiles->actor($context);

        return ['type' => $user['id'] !== null ? 'user' : 'system', 'name' => $user['name'], 'userId' => $user['id']];
    }

    private static function id(mixed $value): ?string
    {
        if (!\is_string($value)) {
            return null;
        }
        $value = strtolower(trim($value));

        return preg_match(self::HEX, $value) === 1 ? $value : null;
    }

    private static function json(mixed $value): string
    {
        return json_encode($value === [] ? new \stdClass() : $value, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
    }

    private static function date(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        try {
            return (new \DateTimeImmutable($value))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.v');
        } catch (\Exception) {
            return null;
        }
    }

    private static function now(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.v');
    }
}
