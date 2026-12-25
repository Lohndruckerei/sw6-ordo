<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Event\ComplaintCreatedEvent;
use Lohndruckerei\Ordo\Event\ComplaintDecidedEvent;
use Lohndruckerei\Ordo\Event\ComplaintFlowEvent;
use Lohndruckerei\Ordo\Event\ComplaintInfoRequestedEvent;
use Lohndruckerei\Ordo\Event\ComplaintReplacementCancelledEvent;
use Lohndruckerei\Ordo\Event\ComplaintReplacementRequestedEvent;
use Lohndruckerei\Ordo\Event\ComplaintStateChangedEvent;
use Lohndruckerei\Ordo\Event\ComplaintTransportDamageEvent;
use Psr\Log\LoggerInterface;
use Shopware\Core\Content\Flow\Dispatching\Action\SendMailAction;
use Shopware\Core\Content\MailTemplate\Subscriber\MailSendSubscriberConfig;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * Reklamationen (Vertrag admin-api.md 1.10, 5.7.9–5.7.11): löst die Flow-Ereignisse `ordo.complaint.*` aus (Mails über
 * die mitgelieferten Flows, Migration1795002110ComplaintMail) und pflegt die Aufgaben je Reklamation
 * (`dedupeKey` `complaint:<id>`). Wirft nie: Flows, Mails und Aufgaben dürfen eine gespeicherte Reklamation nicht
 * zurückdrehen; Fehler landen im Log.
 */
class ComplaintNotifier
{
    public function __construct(
        private readonly Connection $connection,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly TaskService $taskService,
        private readonly LoggerInterface $logger,
        /** Vectura `ShipmentStatusProvider` (on-invalid="null"): Sendungen zum Transportschaden; ohne Vectura leer */
        private readonly ?object $vecturaStatus = null,
    ) {
    }

    /**
     * @param array<string, mixed>       $row       ComplaintService::row()
     * @param list<array<string, mixed>> $positions ComplaintService::positions()
     */
    public function created(array $row, array $positions, Context $context): void
    {
        $this->dispatch(ComplaintCreatedEvent::class, $row, self::payload($row, $positions, Uuid::randomHex()), $context);
        if ($row['problem_type'] === 'transport_damage') {
            $this->transportDamage($row, $positions, $context);
        }
    }

    /**
     * @param array<string, mixed>       $row
     * @param list<array<string, mixed>> $positions
     */
    public function stateChanged(array $row, array $positions, string $from, string $to, ?string $reason, Context $context): void
    {
        $this->dispatch(ComplaintStateChangedEvent::class, $row, self::payload($row, $positions, Uuid::randomHex()) + [
            'fromState' => $from,
            'toState' => $to,
            'customerStatus' => ComplaintRules::customerStatus($to, self::str($row['resolution'] ?? null)),
            'resolution' => self::str($row['resolution'] ?? null),
            'reason' => $reason,
        ], $context);
    }

    /**
     * @param array<string, mixed>       $row
     * @param list<array<string, mixed>> $positions
     */
    public function infoRequested(array $row, array $positions, string $message, Context $context): void
    {
        $this->dispatch(ComplaintInfoRequestedEvent::class, $row, self::payload($row, $positions, Uuid::randomHex()) + ['message' => $message], $context);
    }

    /**
     * Entscheidung an den Kunden. `$document` = Rückgabe von Pecunias `settle()` (Beleg hängt über `documentId` an, 5.7.10).
     *
     * @param array<string, mixed>       $row
     * @param list<array<string, mixed>> $positions
     * @param array<string, mixed>|null  $document
     */
    public function decided(array $row, array $positions, ?string $message, Context $context, ?array $document = null, ?string $replacementDueDate = null): void
    {
        $documentId = \is_string($document['documentId'] ?? null) && $document['documentId'] !== '' ? strtolower($document['documentId']) : null;
        if ($documentId !== null) {
            $context = clone $context;
            $context->addExtension(SendMailAction::MAIL_CONFIG_EXTENSION, new MailSendSubscriberConfig(false, [$documentId], []));
        }
        $this->dispatch(ComplaintDecidedEvent::class, $row, self::payload($row, $positions, Uuid::randomHex()) + [
            'resolution' => self::str($row['resolution'] ?? null),
            'decisionAmount' => self::amount($row['decision_amount_gross'] ?? null),
            'decisionAmountNet' => self::amount($row['decision_amount_net'] ?? null),
            'decisionPercent' => self::amount($row['decision_percent'] ?? null),
            'message' => $message,
            'documentIds' => $documentId !== null ? [$documentId] : [],
            'documentNumber' => self::str($document['documentNumber'] ?? null),
            'documentTechnicalName' => self::str($document['documentTechnicalName'] ?? null),
            // 1.39 (Testtag 20.12.): Ersatztermin bei Neuproduktion (YYYY-MM-DD), sonst null; die Mail nennt ihn „voraussichtlich am …“
            'replacementDueDate' => $replacementDueDate,
        ], $context);
    }

    /**
     * Transportschaden für Vectura (5.7.8). `shipmentIds` aus Vecturas `forOrder` (nicht stornierte Sendungen mit einer
     * der Positionen), ohne Vectura leer (Vectura nimmt dann selbst alle passenden Sendungen).
     *
     * @param array<string, mixed>       $row
     * @param list<array<string, mixed>> $positions
     * @param list<string>               $shipmentIds
     */
    public function transportDamage(array $row, array $positions, Context $context, ?array $shipmentIds = null): void
    {
        $shipmentIds ??= $this->damageShipments($row, $positions, $context);
        $this->dispatch(ComplaintTransportDamageEvent::class, $row, self::transportPayload($row, $positions, $shipmentIds, Uuid::randomHex()), $context);
    }

    /**
     * `ordo.complaint.replacement_requested` bzw. `replacement_cancelled` je Position (Werte unter `replacement`).
     *
     * @param array<string, mixed> $row
     * @param array<string, mixed> $values ComplaintExecutionRules::replacementRequested()/replacementCancelled()
     */
    public function replacement(bool $cancelled, array $row, array $values, Context $context): void
    {
        $this->dispatch($cancelled ? ComplaintReplacementCancelledEvent::class : ComplaintReplacementRequestedEvent::class, $row, $values, $context);
    }

    /**
     * @param array<string, mixed>       $row
     * @param list<array<string, mixed>> $positions
     *
     * @return list<string>
     */
    private function damageShipments(array $row, array $positions, Context $context): array
    {
        if ($this->vecturaStatus === null || !method_exists($this->vecturaStatus, 'forOrder')) {
            return [];
        }
        try {
            $shipments = $this->vecturaStatus->forOrder(Uuid::fromBytesToHex((string) $row['order_id']), $context);

            return ComplaintExecutionRules::damageShipmentIds(\is_array($shipments) ? $shipments : [], array_map('strtolower', array_column($positions, 'orderLineItemId')));
        } catch (\Throwable $e) {
            $this->logger->warning('Ordo: Sendungen zum Transportschaden nicht lesbar', ['complaint' => $row['number'] ?? null, 'exception' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * Aufgaben nach einer Aktion (ComplaintRules::tasks()).
     *
     * @param array<string, mixed> $row
     */
    public function tasks(array $row, string $action, string $to): void
    {
        $changes = ComplaintRules::tasks($action, $to);
        if ($changes['raise'] === [] && $changes['resolve'] === []) {
            return;
        }
        $complaintId = Uuid::fromBytesToHex((string) $row['id']);
        $ordoOrderId = Uuid::fromBytesToHex((string) $row['ordo_order_id']);
        $key = TaskRules::complaintKey($complaintId);
        foreach ($changes['resolve'] as $type) {
            $this->taskService->resolve($type, $ordoOrderId, null, \sprintf('%s: %s', $row['number'], self::RESOLVE_REASONS[$action] ?? $action), null, $key);
        }
        foreach ($changes['raise'] as $type) {
            $this->taskService->raise($type, $ordoOrderId, null, 'ordo', $complaintId, [
                'complaintId' => $complaintId,
                'complaintNumber' => $row['number'],
            ], null, \sprintf('%s: %s', $row['number'], self::TASK_MESSAGES[$type] ?? $type), $key);
        }
    }

    /**
     * Einzelne Aufgabe je Reklamation anlegen (z. B. `complaint_execute` mit eigenem Text, 5.7.11).
     *
     * @param array<string, mixed> $row
     * @param array<string, mixed> $data
     */
    public function raiseTask(array $row, string $type, string $message, array $data = []): void
    {
        $complaintId = Uuid::fromBytesToHex((string) $row['id']);
        $this->taskService->raise($type, Uuid::fromBytesToHex((string) $row['ordo_order_id']), null, 'ordo', $complaintId,
            self::taskData($complaintId, (string) $row['number'], $message, $data), null, \sprintf('%s: %s', $row['number'], $message), TaskRules::complaintKey($complaintId));
    }

    /**
     * `data` einer einzelnen Reklamations-Aufgabe: Bezug, eigene Felder und der Text als `message` (rekla-grund, Shop-Test Opus 25.12.:
     * vorher stand der Text, z. B. der Grund einer Rückgabe aus Opus, nur im Verlauf der Bestellung, nicht an der Aufgabe).
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    public static function taskData(string $complaintId, string $number, string $message, array $data = []): array
    {
        return ['complaintId' => $complaintId, 'complaintNumber' => $number] + $data + ['message' => mb_substr($message, 0, 500)];
    }

    /**
     * Offene Reklamations-Aufgabe einer Art (mit `data`), sonst null.
     *
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>|null
     */
    public function openTask(array $row, string $type): ?array
    {
        return $this->taskService->openOfKey($type, TaskRules::complaintKey(Uuid::fromBytesToHex((string) $row['id'])));
    }

    /** @param array<string, mixed> $row */
    public function resolveTask(array $row, string $type, string $reason): void
    {
        $complaintId = Uuid::fromBytesToHex((string) $row['id']);
        $this->taskService->resolve($type, Uuid::fromBytesToHex((string) $row['ordo_order_id']), null, \sprintf('%s: %s', $row['number'], $reason), null, TaskRules::complaintKey($complaintId));
    }

    private const TASK_MESSAGES = [
        TaskRules::COMPLAINT_REVIEW => 'Reklamation prüfen',
        TaskRules::COMPLAINT_SUPPLIER_ANSWER => 'Antwort des Lieferanten eintragen',
        TaskRules::COMPLAINT_EXECUTE => 'Reklamation ausführen',
        TaskRules::COMPLAINT_REFUND_OPEN => 'Erstattung offen',
    ];

    private const RESOLVE_REASONS = [
        ComplaintRules::SUPPLIER_DECISION => 'Antwort des Lieferanten eingetragen',
        ComplaintRules::DECIDE => 'Reklamation entschieden',
        ComplaintRules::RESOLVE => 'Reklamation abgeschlossen',
        ComplaintRules::FINISH => 'Reklamation abgeschlossen',
    ];

    /**
     * Gemeinsame Daten `complaint` (5.7.9) ohne Shopware testbar.
     *
     * @param array<string, mixed>       $row
     * @param list<array<string, mixed>> $positions
     *
     * @return array<string, mixed>
     */
    public static function payload(array $row, array $positions, string $eventId): array
    {
        return [
            'eventId' => $eventId,
            'id' => Uuid::fromBytesToHex((string) $row['id']),
            'number' => (string) $row['number'],
            'orderId' => Uuid::fromBytesToHex((string) $row['order_id']),
            'orderNumber' => self::str($row['order_number'] ?? null),
            'origin' => (string) $row['origin'],
            'channel' => (string) $row['channel'],
            'problemType' => (string) $row['problem_type'],
            'late' => (bool) $row['late'],
            'deadlineAt' => self::day($row['deadline_at'] ?? null),
            'receivedAt' => self::day($row['received_at'] ?? null),
            'proposalType' => self::str($row['proposal_type'] ?? null),
            'state' => (string) $row['state'],
            'visibleToCustomer' => (bool) $row['visible_to_customer'],
            'currencyIsoCode' => self::str($row['currency_iso_code'] ?? null),
            'positions' => array_map(static fn (array $p): array => [
                'orderLineItemId' => $p['orderLineItemId'],
                'positionNumber' => $p['positionNumber'],
                'reference' => $p['reference'],
                'label' => $p['label'],
                'quantity' => $p['quantity'],
                'target' => $p['target'],
            ], $positions),
        ];
    }

    /**
     * Daten von `ordo.complaint.transport_damage` (5.7.8).
     *
     * @param array<string, mixed>       $row
     * @param list<array<string, mixed>> $positions
     * @param list<string>               $shipmentIds
     *
     * @return array<string, mixed>
     */
    public static function transportPayload(array $row, array $positions, array $shipmentIds, string $eventId): array
    {
        return [
            'eventId' => $eventId,
            'complaintId' => Uuid::fromBytesToHex((string) $row['id']),
            'complaintNumber' => (string) $row['number'],
            'orderId' => Uuid::fromBytesToHex((string) $row['order_id']),
            'positions' => array_map(static fn (array $p): array => [
                'orderLineItemId' => $p['orderLineItemId'],
                'positionReference' => $p['reference'],
                'quantity' => $p['quantity'],
            ], $positions),
            'shipmentIds' => array_values($shipmentIds),
            'receivedAt' => self::day($row['received_at'] ?? null),
        ];
    }

    /**
     * Kundenmails nur bei sichtbaren Reklamationen (5.7.10): sonst keine Empfänger, „E-Mail senden“ schickt nichts.
     *
     * @param array<string, mixed> $row
     * @param array<string, mixed> $order
     *
     * @return array<string, string>
     */
    public static function recipients(array $row, array $order): array
    {
        $email = trim((string) ($order['email'] ?? ''));
        if (!(bool) $row['visible_to_customer'] || $email === '') {
            return [];
        }

        return [$email => trim(($order['firstName'] ?? '') . ' ' . ($order['lastName'] ?? ''))];
    }

    /**
     * @param class-string<ComplaintFlowEvent> $class
     * @param array<string, mixed>             $row
     * @param array<string, mixed>             $values
     */
    private function dispatch(string $class, array $row, array $values, Context $context): void
    {
        try {
            $order = $this->order(Uuid::fromBytesToHex((string) $row['order_id']));
            if ($order === null) {
                $this->logger->warning('Ordo: Ereignis der Reklamation ohne Bestellung übergangen', ['event' => $class, 'complaint' => $row['number']]);

                return;
            }
            $event = new $class($values, $order['orderId'], self::recipients($row, $order), $order['salesChannelId'], OrderContext::of($order, $context));
            $this->dispatcher->dispatch($event, $event->getName());
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Ereignis der Reklamation fehlgeschlagen (Reklamation ist gespeichert)', [
                'event' => $class, 'complaint' => $row['number'] ?? null, 'exception' => $e->getMessage(),
            ]);
        }
    }

    /** @return array<string, mixed>|null Bestellung mit Sprache, Währung und Regeln (für OrderContext::of()) */
    private function order(string $orderId): ?array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(ord.id)) AS orderId, LOWER(HEX(ord.sales_channel_id)) AS salesChannelId,
                    LOWER(HEX(ord.language_id)) AS languageId, LOWER(HEX(ord.currency_id)) AS currencyId,
                    ord.currency_factor AS currencyFactor, ord.rule_ids AS ruleIds, ord.item_rounding AS itemRounding,
                    ord.tax_status AS taxStatus, oc.email AS email, oc.first_name AS firstName, oc.last_name AS lastName
             FROM `order` ord
             LEFT JOIN order_customer oc ON oc.order_id = ord.id AND oc.order_version_id = ord.version_id
             WHERE ord.id = :id AND ord.version_id = :live',
            ['id' => Uuid::fromHexToBytes($orderId), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)]
        );
        if ($row === false) {
            return null;
        }
        $rules = \is_string($row['ruleIds']) ? json_decode($row['ruleIds'], true) : null;

        return [
            'orderId' => (string) $row['orderId'],
            'salesChannelId' => (string) $row['salesChannelId'],
            'languageId' => $row['languageId'],
            'currencyId' => $row['currencyId'],
            'currencyFactor' => $row['currencyFactor'] !== null ? (float) $row['currencyFactor'] : 1.0,
            'ruleIds' => \is_array($rules) ? array_values(array_map('strval', $rules)) : null,
            'itemRounding' => \is_string($row['itemRounding']) ? json_decode($row['itemRounding'], true) : null,
            'taxStatus' => $row['taxStatus'],
            'email' => $row['email'],
            'firstName' => $row['firstName'],
            'lastName' => $row['lastName'],
        ];
    }

    private static function str(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : (string) $value;
    }

    private static function amount(mixed $value): ?float
    {
        return $value === null || $value === '' ? null : round((float) $value, 2);
    }

    private static function day(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' ? substr($value, 0, 10) : null;
    }
}
