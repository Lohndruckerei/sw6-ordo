<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Shipping;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Event\OrderFullyShippedEvent;
use Lohndruckerei\Ordo\Event\OrdoPathFlowEvent;
use Lohndruckerei\Ordo\Event\PartialDeliveryCancelledEvent;
use Lohndruckerei\Ordo\Event\PartialDeliveryReleasedEvent;
use Lohndruckerei\Ordo\Service\ComplaintExecutionRules;
use Lohndruckerei\Ordo\Service\ComplaintRules;
use Lohndruckerei\Ordo\Service\OrderFileService;
use Lohndruckerei\Ordo\Service\PaymentClearance;
use Lohndruckerei\Ordo\Service\PositionNumber;
use Lohndruckerei\Ordo\Service\PositionState;
use Lohndruckerei\Ordo\Service\TaskRules;
use Lohndruckerei\Ordo\Service\TaskService;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Document\Service\DocumentGenerator;
use Shopware\Core\Checkout\Document\Struct\DocumentGenerateOperation;
use Shopware\Core\Content\Flow\Dispatching\Action\SendMailAction;
use Shopware\Core\Content\MailTemplate\Subscriber\MailSendSubscriberConfig;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\StateMachine\StateMachineRegistry;
use Shopware\Core\System\StateMachine\Transition;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * Stationen Stufe 4 „Versand und Zahlungsalltag“ (Vertrag 1.24, admin-api.md 5.15): Teillieferung (5.15.3), Sammelhinweis (5.15.4),
 * eine Rechnung am Ende (5.15.5), Lieferstatus ohne Vectura (5.15.6) und der Lesedienst `ordo.shipping_overview` (5.15.7).
 *
 * Folgen eines Statuswechsels (onPositionStateChanged) sind abgesichert: Fehler werden protokolliert, der Wechsel bleibt.
 */
class ShippingService
{
    public const SERVICE_ID = 'ordo.shipping_overview';
    public const CONFIG = 'LdOrdo.config.';
    public const INVOICE_TYPES = ['invoice', 'zugferd_invoice', 'zugferd_embedded_invoice'];

    /** @param array<string, string> $bundles `%kernel.bundles%` */
    public function __construct(
        private readonly Connection $connection,
        private readonly OrderFileService $orderFileService,
        private readonly TaskService $tasks,
        private readonly PaymentClearance $clearance,
        private readonly StateMachineRegistry $stateMachineRegistry,
        private readonly SystemConfigService $systemConfig,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly LoggerInterface $logger,
        private readonly array $bundles = [],
        private readonly ?DocumentGenerator $documentGenerator = null,
        private readonly ?PositionNumber $positionNumber = null,
        /** Opus `JobStatusProvider` (lose, nur `forOrder`), ohne Opus null */
        private readonly ?object $jobStatus = null,
    ) {
    }

    // ------------------------------------------------------------------ Teillieferung (5.15.3)

    /** `GET /order/{ordoOrderId}/partial-delivery` */
    public function partialView(string $ordoOrderId): array
    {
        $file = $this->file($ordoOrderId);
        $positions = $this->positions($ordoOrderId);
        $inOpen = ShippingRules::positionsInOpenPartials($file['partials']);
        $free = array_values(array_filter($positions, static fn (array $p): bool => $p['state'] === PositionState::READY_TO_SHIP && !\in_array($p['positionId'], $inOpen, true)));
        $openOthers = array_filter($positions, static fn (array $p): bool => !\in_array($p['state'], [...ShippingRules::SHIPPED_STATES, PositionState::CANCELLED], true)
            && !\in_array($p['positionId'], array_column($free, 'positionId'), true));
        // möglich, wenn eine freie versandbereite Position da ist und danach noch etwas offen bliebe
        $allowed = $free !== [] && ($openOthers !== [] || \count($free) > 1);
        $error = $free === [] ? 'Keine versandbereite Position frei.' : ($allowed ? null : 'Alles Offene ist versandbereit – das ist der normale Versand, keine Teillieferung.');

        return [
            'positions' => array_map(fn (array $p): array => [
                'positionId' => $p['positionId'],
                'orderLineItemId' => $p['lineItemId'],
                'label' => $p['label'],
                'positionNumber' => $p['positionNumber'],
                'state' => $p['state'],
                'ready' => $p['state'] === PositionState::READY_TO_SHIP,
                'shipped' => \in_array($p['state'], ShippingRules::SHIPPED_STATES, true),
                'inPartialDelivery' => \in_array($p['positionId'], $inOpen, true),
            ], $positions),
            'partialDeliveries' => $file['partials'],
            'allowed' => $allowed,
            'reasonIfNot' => $error,
            'fullyShipped' => ShippingRules::fullyShipped(array_column($positions, 'state')),
            'invoice' => $this->invoiceInfo($file['orderId'], ShippingRules::fullyShipped(array_column($positions, 'state'))),
            'bundleHint' => $this->bundleHints([$file['orderId']])[$file['orderId']] ?? [],
        ];
    }

    /**
     * Teillieferung freigeben: gewählte versandbereite Positionen, Pflichtgrund, Versandkosten-Entscheidung des Kundenservice.
     *
     * @param list<string> $positionIds
     */
    public function releasePartial(string $ordoOrderId, array $positionIds, ?string $reason, mixed $shippingCost, Context $context): array
    {
        $reason = self::requireText($reason, 'Bitte einen Grund für die Teillieferung angeben.');
        $cost = ShippingRules::shippingCost($shippingCost);
        $file = $this->file($ordoOrderId);
        $positions = $this->positions($ordoOrderId);
        $error = ShippingRules::partialError(
            array_map(static fn (array $p): array => ['positionId' => $p['positionId'], 'state' => $p['state']], $positions),
            $positionIds,
            $file['partials'],
        );
        if ($error !== null) {
            throw new \InvalidArgumentException($error);
        }
        $selected = array_map('strtolower', $positionIds);
        $byId = array_column($positions, null, 'positionId');
        $actor = $this->orderFileService->actor($context);
        $partial = [
            'id' => Uuid::randomHex(),
            'number' => \count($file['partials']) + 1,
            'lineItems' => array_values(array_map(static fn (string $id): array => [
                'orderLineItemId' => $byId[$id]['lineItemId'], 'positionId' => $id, 'quantity' => $byId[$id]['quantity'],
            ], array_unique($selected))),
            'reason' => $reason,
            'shippingCost' => $cost,
            'status' => ShippingRules::PARTIAL_RELEASED,
            'shipmentIds' => [],
            'at' => self::now(), 'userId' => $actor['id'], 'userName' => $actor['name'], 'shippedAt' => null,
        ];
        $partials = [...$file['partials'], $partial];
        $this->writePartials($ordoOrderId, $partials);
        $labels = implode(', ', array_map(fn (array $i): string => (string) ($byId[$i['positionId']]['positionNumber'] ?? $byId[$i['positionId']]['label'] ?? ''), $partial['lineItems']));
        $costText = $cost['mode'] === ShippingRules::COST_CUSTOMER ? \sprintf('Versandkosten trägt der Kunde: %s €', number_format((float) $cost['amountGross'], 2, ',', '.')) : 'keine zusätzlichen Versandkosten';
        $this->orderFileService->log($ordoOrderId, 'partial_delivery_released',
            \sprintf('Teillieferung %d freigegeben (%s): %s; %s', $partial['number'], $labels, $reason, $costText), ['partialDelivery' => $partial], $context);
        $this->tasks->resolve(TaskRules::PARTIAL_DELIVERY_REQUEST, $ordoOrderId, null, 'Teillieferung freigegeben', null, 'partial:' . $ordoOrderId);
        if ($cost['mode'] === ShippingRules::COST_CUSTOMER) {
            // Ordo rechnet die Bestellung nicht selbst neu (Konfigurator-Preise); der Kundenservice trägt die Kosten vor der letzten Sendung nach
            $this->tasks->raise(TaskRules::PARTIAL_DELIVERY_CHARGE, $ordoOrderId, null, 'ordo', $partial['id'], ['amountGross' => $cost['amountGross'], 'number' => $partial['number']],
                null, \sprintf('Versandkosten Teillieferung %d (%s €) an der Bestellung nachtragen, damit sie auf der Rechnung am Ende stehen.', $partial['number'],
                    number_format((float) $cost['amountGross'], 2, ',', '.')), 'charge:' . $partial['id']);
        }
        $this->dispatch(new PartialDeliveryReleasedEvent($this->partialValues($file['orderId'], $partial, $context), $context));

        // Vertrag 5.15.3: `{partialDelivery}`; dazu die ganze Ansicht, damit der Dialog nicht neu laden muss
        return ['partialDelivery' => $partial] + $this->partialView($ordoOrderId);
    }

    /** Logistik fragt eine Teillieferung beim Kundenservice an (Aufgabe). */
    public function requestPartial(string $ordoOrderId, array $positionIds, ?string $text, Context $context): string
    {
        $text = self::requireText($text, 'Bitte kurz beschreiben, warum eine Teillieferung sinnvoll ist.');
        $this->file($ordoOrderId);
        $positions = array_column($this->positions($ordoOrderId), null, 'positionId');
        $labels = [];
        foreach ($positionIds as $id) {
            $id = strtolower((string) $id);
            if (isset($positions[$id])) {
                $labels[] = (string) ($positions[$id]['positionNumber'] ?? $positions[$id]['label']);
            }
        }
        $taskId = $this->tasks->createManual(TaskRules::PARTIAL_DELIVERY_REQUEST, $ordoOrderId, null, ['area' => 'service'],
            ['positionIds' => array_values(array_map('strtolower', $positionIds)), 'text' => $text],
            'Teillieferung angefragt' . ($labels !== [] ? ' (' . implode(', ', $labels) . ')' : '') . ': ' . $text, $context, 'partial:' . $ordoOrderId);
        $this->orderFileService->log($ordoOrderId, 'partial_delivery_requested', 'Teillieferung angefragt: ' . $text, ['taskId' => $taskId, 'positionIds' => $positionIds], $context);

        return $taskId;
    }

    public function cancelPartial(string $ordoOrderId, string $partialId, ?string $reason, Context $context): array
    {
        $reason = self::requireText($reason, 'Bitte einen Grund angeben.');
        $file = $this->file($ordoOrderId);
        $found = null;
        $partials = $file['partials'];
        foreach ($partials as $i => $partial) {
            if (($partial['id'] ?? null) === strtolower($partialId)) {
                if (($partial['status'] ?? null) !== ShippingRules::PARTIAL_RELEASED) {
                    throw new \InvalidArgumentException('Diese Teillieferung ist schon versendet oder zurückgenommen.');
                }
                $actor = $this->orderFileService->actor($context);
                $partials[$i] = ['status' => ShippingRules::PARTIAL_CANCELLED, 'cancelledAt' => self::now(), 'cancelledBy' => $actor['name'], 'cancelReason' => $reason] + $partial;
                $found = $partials[$i];
            }
        }
        if ($found === null) {
            throw new \OutOfBoundsException('Teillieferung nicht gefunden.');
        }
        $this->writePartials($ordoOrderId, $partials);
        $this->orderFileService->log($ordoOrderId, 'partial_delivery_cancelled', \sprintf('Teillieferung %d zurückgenommen: %s', $found['number'], $reason), ['partialDelivery' => $found], $context);
        $this->tasks->resolve(TaskRules::PARTIAL_DELIVERY_CHARGE, $ordoOrderId, null, 'Teillieferung zurückgenommen', null, 'charge:' . $found['id']);
        $this->dispatch(new PartialDeliveryCancelledEvent($this->partialValues($file['orderId'], $found, $context) + ['reason' => $reason], $context));

        return $this->partialView($ordoOrderId);
    }

    // ------------------------------------------------------------------ Folgen eines Statuswechsels

    /** Nach jedem Statuswechsel einer Position: Teillieferungen versendet, Lieferstatus ohne Vectura, komplett versendet → Rechnung. */
    public function onPositionStateChanged(string $ordoOrderId, ?string $to, Context $context): void
    {
        if (!\in_array($to, [...ShippingRules::SHIPPED_STATES, PositionState::CANCELLED], true)) {
            return;
        }
        $file = $this->file($ordoOrderId);
        $positions = $this->positions($ordoOrderId);
        $states = array_column($positions, 'state', 'positionId');

        $shipped = ShippingRules::shippedPartials($file['partials'], $states);
        if ($shipped !== []) {
            $partials = $file['partials'];
            foreach ($partials as $i => $partial) {
                if (\in_array($partial['id'] ?? null, $shipped, true)) {
                    $partials[$i] = ['status' => ShippingRules::PARTIAL_SHIPPED, 'shippedAt' => self::now()] + $partial;
                    $this->orderFileService->log($ordoOrderId, 'partial_delivery_shipped', \sprintf('Teillieferung %d versendet', $partial['number']),
                        ['partialDelivery' => $partials[$i]], Context::createDefaultContext());
                }
            }
            $this->writePartials($ordoOrderId, $partials);
            $file['partials'] = $partials;
        }

        if (!isset($this->bundles['LdVectura'])) {
            $this->syncDeliveryState($ordoOrderId, $file['orderId'], array_values($states), $context);
        }

        if (ShippingRules::fireFullyShipped(array_values($states), $this->hasEvent($ordoOrderId, 'order_fully_shipped'))) {
            $this->fullyShipped($ordoOrderId, $file, $context);
        }
    }

    /** Lieferstatus ohne Vectura (5.15.6). */
    private function syncDeliveryState(string $ordoOrderId, string $orderId, array $states, Context $context): void
    {
        $target = ShippingRules::deliveryTarget($states);
        if ($target === null) {
            return;
        }
        $delivery = $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(d.`id`)) AS id, s.`technical_name` AS state FROM `order_delivery` d JOIN `state_machine_state` s ON s.`id` = d.`state_id`
             WHERE d.`order_id` = :order AND d.`version_id` = :live AND d.`order_version_id` = :live ORDER BY d.`created_at` LIMIT 1',
            ['order' => Uuid::fromHexToBytes($orderId), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)]
        );
        if ($delivery === false) {
            return;
        }
        $action = ShippingRules::deliveryTransition((string) $delivery['state'], $target);
        if ($action === null) {
            return;
        }
        try {
            $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->stateMachineRegistry->transition(
                new Transition('order_delivery', (string) $delivery['id'], $action, 'stateId'), $c
            ));
            $this->orderFileService->log($ordoOrderId, 'order_state_synced', $target === 'shipped' ? 'Lieferstatus: Versandt' : 'Lieferstatus: Teilweise versandt',
                ['entity' => 'order_delivery', 'from' => $delivery['state'], 'to' => $target, 'action' => $action], Context::createDefaultContext());
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Lieferstatus nicht gesetzt', ['ordoOrderId' => $ordoOrderId, 'action' => $action, 'exception' => $e->getMessage()]);
        }
    }

    /** @param array{orderId: string, partials: list<array<string, mixed>>} $file */
    private function fullyShipped(string $ordoOrderId, array $file, Context $context): void
    {
        $shippedAt = self::now();
        $invoiceId = null;
        $invoiceNote = null;
        if ($this->systemConfig->getBool(self::CONFIG . 'invoiceAfterLastShipment') || $this->systemConfig->get(self::CONFIG . 'invoiceAfterLastShipment') === null) {
            [$invoiceId, $invoiceNote] = $this->createInvoice($ordoOrderId, $file['orderId'], $context);
        }
        $this->orderFileService->log($ordoOrderId, 'order_fully_shipped', 'Komplett versendet' . ($invoiceNote !== null ? ' – ' . $invoiceNote : ''),
            ['shippedAt' => $shippedAt, 'partialDeliveries' => \count($file['partials']), 'invoiceDocumentId' => $invoiceId], Context::createDefaultContext());
        // Testtag 20.12. F-7: genau diese Rechnung anhängen (wie 5.7.10), unabhängig vom Belegtyp im Flow (ZUGFeRD statt `invoice`);
        // Shopwares SendMailAction markiert sie dann als versendet (`document.sent`)
        $mailContext = $context;
        if ($invoiceId !== null) {
            $mailContext = clone $context;
            $mailContext->addExtension(SendMailAction::MAIL_CONFIG_EXTENSION, new MailSendSubscriberConfig(false, [$invoiceId], []));
        }
        $this->dispatch(new OrderFullyShippedEvent([
            'orderId' => $file['orderId'],
            'shippedAt' => $shippedAt,
            'partialDeliveries' => \count(array_filter($file['partials'], static fn (array $p): bool => ($p['status'] ?? null) !== ShippingRules::PARTIAL_CANCELLED)),
            'invoiceDocumentId' => $invoiceId,
            // Befund Umgebung 22.12. (1.50.1): Nummer für den Betreff der Ordo-Rechnungsmail („Ihre Rechnung 1036 zur Bestellung …“)
            'invoiceNumber' => $this->documentNumber($invoiceId),
            'eventId' => Uuid::randomHex(),
            'actor' => $this->actorValue($context),
        ], $mailContext));
    }

    private function documentNumber(?string $documentId): ?string
    {
        if ($documentId === null || !Uuid::isValid($documentId)) {
            return null;
        }
        $number = $this->connection->fetchOne('SELECT `document_number` FROM `document` WHERE `id` = :id', ['id' => Uuid::fromHexToBytes($documentId)]);

        return \is_string($number) && $number !== '' ? $number : null;
    }

    /**
     * Welle 1 O9: „Rechnung erneut erstellen“ an der Aufgabe `invoice_failed` (Vertrag 1.27, 5.15.6). Gibt es schon eine Rechnung, wird keine
     * zweite erstellt und die Aufgabe geschlossen. Scheitert es wieder, bleibt die Aufgabe offen (mit neuer Fehlermeldung).
     *
     * @return array{invoiceDocumentId: ?string, message: ?string}
     */
    public function retryInvoice(string $ordoOrderId, Context $context): array
    {
        $file = $this->file($ordoOrderId);
        [$invoiceId, $note] = $this->createInvoice($ordoOrderId, $file['orderId'], $context);
        if ($invoiceId === null && $note === null) {
            throw new \InvalidArgumentException('Rechnungen lassen sich hier nicht erstellen (Belegdienst fehlt).');
        }

        return ['invoiceDocumentId' => $invoiceId, 'message' => $note];
    }

    /** Aufgabe „Rechnung nicht erstellt“ schließen, sobald eine Rechnung zur Bestellung existiert (O9). */
    public function invoiceDone(string $ordoOrderId): void
    {
        $this->tasks->resolve(TaskRules::INVOICE_FAILED, $ordoOrderId, null, 'Rechnung vorhanden', null, 'invoice:' . $ordoOrderId);
    }

    /** Ordo-Akte zu einer Shopware-Bestellung, sonst null. */
    public function ordoOrderIdOf(string $orderId): ?string
    {
        $id = Uuid::isValid($orderId) ? $this->connection->fetchOne('SELECT LOWER(HEX(`id`)) FROM `ld_ordo_order` WHERE `order_id` = :order',
            ['order' => Uuid::fromHexToBytes(strtolower($orderId))]) : false;

        return \is_string($id) ? $id : null;
    }

    /** @return array{0: ?string, 1: ?string} Beleg-ID und Text fürs Protokoll */
    private function createInvoice(string $ordoOrderId, string $orderId, Context $context): array
    {
        $existing = $this->connection->fetchOne(
            'SELECT LOWER(HEX(d.`id`)) FROM `document` d JOIN `document_type` t ON t.`id` = d.`document_type_id`
             WHERE d.`order_id` = :order AND t.`technical_name` IN (:types) LIMIT 1',
            ['order' => Uuid::fromHexToBytes($orderId), 'types' => self::INVOICE_TYPES], ['types' => ArrayParameterType::STRING]
        );
        if ($existing !== false) {
            $this->invoiceDone($ordoOrderId);

            return [(string) $existing, 'Rechnung war schon vorhanden, keine zweite erstellt'];
        }
        if ($this->documentGenerator === null) {
            return [null, null];
        }
        $type = (string) ($this->systemConfig->get(self::CONFIG . 'invoiceDocumentType') ?: 'invoice');
        $type = \in_array($type, self::INVOICE_TYPES, true) ? $type : 'invoice';
        $date = (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Berlin')))->format('Y-m-d');
        try {
            $result = $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->documentGenerator->generate(
                $type, [$orderId => new DocumentGenerateOperation($orderId, $type === 'zugferd_invoice' ? 'xml' : 'pdf', ['documentDate' => $date])], $c
            ));
            $document = $result->getSuccess()->first();
            if ($document !== null) {
                $number = $this->connection->fetchOne('SELECT `document_number` FROM `document` WHERE `id` = :id', ['id' => Uuid::fromHexToBytes($document->getId())]);
                $text = 'Rechnung ' . (\is_string($number) && $number !== '' ? $number . ' ' : '') . 'erstellt (eine Rechnung am Ende)';
                $this->orderFileService->log($ordoOrderId, 'invoice_created', $text, ['documentId' => $document->getId(), 'documentNumber' => $number, 'type' => $type, 'documentDate' => $date], Context::createDefaultContext());
                $this->invoiceDone($ordoOrderId);

                return [$document->getId(), $text];
            }
            $errors = array_map(static fn ($e): string => $e instanceof \Throwable ? $e->getMessage() : (string) json_encode($e), iterator_to_array($result->getErrors()));
            throw new \RuntimeException(implode('; ', $errors) ?: 'unbekannter Fehler');
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Rechnung am Ende nicht erstellt', ['orderId' => $orderId, 'exception' => $e->getMessage()]);
            $this->orderFileService->log($ordoOrderId, 'invoice_failed', 'Rechnung nicht erstellt: ' . $e->getMessage(), ['type' => $type], Context::createDefaultContext());
            $this->tasks->raise(TaskRules::INVOICE_FAILED, $ordoOrderId, null, 'ordo', null, ['error' => mb_substr($e->getMessage(), 0, 500)], null,
                'Rechnung nach der letzten Sendung nicht erstellt – mit „Rechnung erneut erstellen“ an der Aufgabe nachholen.', 'invoice:' . $ordoOrderId);

            return [null, 'Rechnung nicht erstellt'];
        }
    }

    // ------------------------------------------------------------------ Sammelhinweis (5.15.4) und Lesedienst (5.15.7)

    /**
     * @param list<string> $orderIds
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function bundleHints(array $orderIds): array
    {
        $orderIds = array_values(array_unique(array_filter(array_map('strtolower', $orderIds), [Uuid::class, 'isValid'])));
        $orderIds = \array_slice($orderIds, 0, 200);
        if ($orderIds === []) {
            return [];
        }
        $live = Uuid::fromHexToBytes(Defaults::LIVE_VERSION);
        $own = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(o.`id`)) AS orderId, LOWER(HEX(oc.`customer_id`)) AS customerId, LOWER(oc.`email`) AS email, ' . self::addressSql('o') . ' AS address
             FROM `order` o JOIN `order_customer` oc ON oc.`order_id` = o.`id` AND oc.`order_version_id` = o.`version_id`
             WHERE o.`id` IN (:ids) AND o.`version_id` = :live',
            ['ids' => Uuid::fromHexToBytesList($orderIds), 'live' => $live], ['ids' => ArrayParameterType::BINARY]
        );
        if ($own === []) {
            return [];
        }
        // Kandidaten: Bestellungen mit mindestens einer versandbereiten Position und noch nicht komplett versendet
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(o.`id`)) AS orderId, o.`order_number` AS orderNumber, LOWER(HEX(oo.`id`)) AS ordoOrderId,
                    LOWER(HEX(oc.`customer_id`)) AS customerId, LOWER(oc.`email`) AS email, ' . self::addressSql('o') . ' AS address,
                    SUM(s.`technical_name` = :ready) AS readyPositions,
                    SUM(s.`technical_name` NOT IN (:closed)) AS openPositions
             FROM `ld_ordo_order` oo
             JOIN `order` o ON o.`id` = oo.`order_id` AND o.`version_id` = :live
             JOIN `order_customer` oc ON oc.`order_id` = o.`id` AND oc.`order_version_id` = o.`version_id`
             JOIN `ld_ordo_position` p ON p.`ordo_order_id` = oo.`id`
             JOIN `state_machine_state` s ON s.`id` = p.`state_id`
             WHERE (oc.`customer_id` IN (:customers) OR LOWER(oc.`email`) IN (:emails))
             GROUP BY o.`id`, o.`order_number`, oo.`id`, oc.`customer_id`, oc.`email`
             HAVING readyPositions > 0',
            [
                'live' => $live, 'ready' => PositionState::READY_TO_SHIP, 'closed' => [...ShippingRules::SHIPPED_STATES, PositionState::CANCELLED],
                'customers' => Uuid::fromHexToBytesList(array_values(array_filter(array_column($own, 'customerId')))) ?: [''],
                'emails' => array_values(array_filter(array_column($own, 'email'))) ?: [''],
            ],
            ['closed' => ArrayParameterType::STRING, 'customers' => ArrayParameterType::BINARY, 'emails' => ArrayParameterType::STRING]
        );
        $result = [];
        foreach ($own as $order) {
            $hints = [];
            foreach ($rows as $row) {
                if ($row['orderId'] === $order['orderId']) {
                    continue;
                }
                $same = ($order['customerId'] !== null && $row['customerId'] === $order['customerId'])
                    || ($order['customerId'] === null && $row['email'] === $order['email']);
                if (!$same) {
                    continue;
                }
                $hints[] = [
                    'orderId' => $row['orderId'], 'orderNumber' => $row['orderNumber'], 'ordoOrderId' => $row['ordoOrderId'],
                    'readyPositions' => (int) $row['readyPositions'], 'openPositions' => (int) $row['openPositions'],
                    'sameAddress' => $order['address'] !== null && $order['address'] === $row['address'],
                ];
            }
            $result[$order['orderId']] = $hints;
        }

        return $result;
    }

    /**
     * Lesedienst für Vecturas Ausgangskorb (1.38.2, 5.7.8, Testtag R-1): fertig produzierte, noch nicht versendete Ersatzteile aus
     * Reklamationen. Ohne `$orderIds` alle offenen. Nur Einträge mit gültiger Position der Bestellung (`orderLineItemId` immer gesetzt).
     * Abholung entscheidet Vectura selbst über die Bestellung (`isPickupOrder`). `$context` wie bei `forOrders` (derzeit ungenutzt). Wirft nie.
     *
     * @param list<string>|null $orderIds
     *
     * @return list<array<string, mixed>>
     */
    public function replacementsReady(?array $orderIds = null, ?Context $context = null): array
    {
        try {
            $params = [];
            $types = [];
            $filter = '';
            if ($orderIds !== null) {
                $orderIds = array_values(array_unique(array_filter(array_map('strtolower', $orderIds), [Uuid::class, 'isValid'])));
                if ($orderIds === []) {
                    return [];
                }
                $filter = ' AND c.order_id IN (:ids)';
                $params['ids'] = Uuid::fromHexToBytesList($orderIds);
                $types['ids'] = ArrayParameterType::BINARY;
            }
            $rows = $this->connection->fetchAllAssociative(
                'SELECT LOWER(HEX(c.id)) AS complaintId, c.number AS complaintNumber, c.state, LOWER(HEX(c.order_id)) AS orderId,
                        o.order_number AS orderNumber, LOWER(HEX(p.order_line_item_id)) AS orderLineItemId, p.position_number AS positionNumber,
                        p.reference, p.label, p.quantity, p.replacement
                 FROM ld_ordo_complaint_position p
                 INNER JOIN ld_ordo_complaint c ON c.id = p.complaint_id
                 INNER JOIN order_line_item oli ON oli.id = p.order_line_item_id AND oli.version_id = c.order_version_id AND oli.order_id = c.order_id
                 LEFT JOIN `order` o ON o.id = c.order_id AND o.version_id = c.order_version_id
                 WHERE p.replacement IS NOT NULL AND c.state <> :resolved' . $filter . '
                 ORDER BY c.number, p.position_index',
                ['resolved' => ComplaintRules::RESOLVED] + $params,
                $types
            );

            return array_values(array_filter(array_map([ComplaintExecutionRules::class, 'readyReplacement'], $rows)));
        } catch (\Throwable $e) {
            $this->logger->warning('LdOrdo: replacementsReady nicht lesbar: ' . $e->getMessage());

            return [];
        }
    }

    /**
     * Lesedienst für Vecturas Ausgangskorb (5.15.7). Wirft nie.
     *
     * @param list<string> $orderIds
     *
     * @return array<string, array<string, mixed>>
     */
    public function forOrders(array $orderIds, ?Context $context = null): array
    {
        try {
            // ab 1.25 (5.16.7): Stand in der Sprache des Admin-Benutzers, ohne Kontext Systemsprache
            $language = $this->userLanguageId($context);
            $orderIds = \array_slice(array_values(array_unique(array_filter(array_map('strtolower', $orderIds), [Uuid::class, 'isValid']))), 0, 200);
            if ($orderIds === []) {
                return [];
            }
            $files = $this->connection->fetchAllKeyValue(
                'SELECT LOWER(HEX(`order_id`)), LOWER(HEX(`id`)) FROM `ld_ordo_order` WHERE `order_id` IN (:ids)',
                ['ids' => Uuid::fromHexToBytesList($orderIds)], ['ids' => ArrayParameterType::BINARY]
            );
            $hints = $this->bundleHints(array_keys($files));
            $result = [];
            foreach ($files as $orderId => $ordoOrderId) {
                $file = $this->file((string) $ordoOrderId);
                $positions = $this->positions((string) $ordoOrderId, $language);
                $states = array_column($positions, 'state');
                $clearance = $this->clearance->evaluate((string) $orderId);
                $active = array_values(array_filter($positions, static fn (array $p): bool => $p['state'] !== PositionState::CANCELLED));
                $opusStations = $this->opusStations((string) $orderId, $context);
                $result[$orderId] = [
                    'ordoOrderId' => $ordoOrderId,
                    'complete' => $active !== [] && array_filter($active, static fn (array $p): bool => !\in_array($p['state'], [PositionState::READY_TO_SHIP, ...ShippingRules::SHIPPED_STATES], true)) === [],
                    'readyCount' => \count(array_filter($states, static fn (string $s): bool => $s === PositionState::READY_TO_SHIP)),
                    'openCount' => \count(array_filter($states, static fn (string $s): bool => !\in_array($s, [...ShippingRules::SHIPPED_STATES, PositionState::CANCELLED], true))),
                    'positions' => array_map(static fn (array $p): array => [
                        'orderLineItemId' => $p['lineItemId'], 'positionId' => $p['positionId'], 'positionNumber' => $p['positionNumber'],
                        'label' => $p['label'], 'state' => $p['state'], 'ready' => $p['state'] === PositionState::READY_TO_SHIP,
                        'shipped' => \in_array($p['state'], ShippingRules::SHIPPED_STATES, true), 'stepLabel' => $p['stand'], 'section' => null,
                        'dueDate' => $p['dueDate'], 'onHold' => $p['state'] === PositionState::ON_HOLD,
                        // 1.39 f (Wunsch Vectura, A1): Opus-Station, an der der Job gerade liegt (wie `config.opusStationIds`), sonst null
                        'opusStationId' => $opusStations[$p['lineItemId']] ?? null,
                    ], $positions),
                    'partialDeliveries' => array_values(array_filter($file['partials'], static fn (array $p): bool => ($p['status'] ?? null) === ShippingRules::PARTIAL_RELEASED)),
                    'bundleHint' => $hints[$orderId] ?? [],
                    'paymentStatus' => ShippingRules::paymentStatus($clearance, $clearance['proof'] ?? null),
                ];
            }

            return $result;
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Versandübersicht nicht lesbar', ['exception' => $e->getMessage()]);

            return [];
        }
    }

    // ------------------------------------------------------------------ Hilfen

    /**
     * Aktuelle Opus-Station je Position (lineItemId => Opus-Stations-ID) aus Opus `JobStatusProvider::forOrder`
     * (`currentStation.id`, Opus-Vertrag job-status.schema.json). Ohne Opus oder bei Fehlern leer.
     *
     * @return array<string, string>
     */
    private function opusStations(string $orderId, ?Context $context): array
    {
        if ($this->jobStatus === null || !method_exists($this->jobStatus, 'forOrder')) {
            return [];
        }
        try {
            $result = [];
            foreach ((array) $this->jobStatus->forOrder($orderId, $context ?? Context::createDefaultContext()) as $entry) {
                $lineItemId = \is_array($entry) ? ($entry['lineItemId'] ?? null) : null;
                $stationId = \is_array($entry) ? ($entry['currentStation']['id'] ?? null) : null;
                if (\is_string($lineItemId) && \is_string($stationId) && $stationId !== '') {
                    $result[strtolower($lineItemId)] = strtolower($stationId);
                }
            }

            return $result;
        } catch (\Throwable $e) {
            $this->logger->warning('Ordo: Opus-Stationen für die Versandübersicht nicht lesbar', ['exception' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * Sprache des Admin-Benutzers (Locale des Benutzers → Sprache mit dieser Locale), sonst Sprache des Kontexts; null = Systemsprache.
     */
    private function userLanguageId(?Context $context): ?string
    {
        if ($context === null) {
            return null;
        }
        $source = $context->getSource();
        if ($source instanceof AdminApiSource && $source->getUserId() !== null && Uuid::isValid($source->getUserId())) {
            $id = $this->connection->fetchOne(
                'SELECT LOWER(HEX(l.`id`)) FROM `user` u JOIN `language` l ON l.`locale_id` = u.`locale_id` WHERE u.`id` = :id
                 ORDER BY l.`id` = :system DESC LIMIT 1',
                ['id' => Uuid::fromHexToBytes($source->getUserId()), 'system' => Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM)]
            );
            if (\is_string($id) && $id !== '') {
                return $id;
            }
        }

        return $context->getLanguageId();
    }

    /** @return array{orderId: string, partials: list<array<string, mixed>>} */
    private function file(string $ordoOrderId): array
    {
        $row = Uuid::isValid($ordoOrderId) ? $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(`order_id`)) AS orderId, `partial_deliveries` FROM `ld_ordo_order` WHERE `id` = :id',
            ['id' => Uuid::fromHexToBytes(strtolower($ordoOrderId))]
        ) : false;
        if ($row === false) {
            throw new \OutOfBoundsException(\sprintf('Akte %s nicht gefunden.', $ordoOrderId));
        }
        $partials = \is_string($row['partial_deliveries']) ? json_decode($row['partial_deliveries'], true) : null;

        return ['orderId' => (string) $row['orderId'], 'partials' => \is_array($partials) ? array_values($partials) : []];
    }

    /** @return list<array{positionId: string, lineItemId: string, label: ?string, quantity: int, state: string, positionNumber: ?string, dueDate: ?string}> */
    private function positions(string $ordoOrderId, ?string $languageId = null): array
    {
        $rows = $this->connection->fetchAllAssociative(
            "SELECT LOWER(HEX(p.`id`)) AS positionId, LOWER(HEX(p.`order_line_item_id`)) AS lineItemId, li.`label`, li.`quantity`, s.`technical_name` AS state,
                    COALESCE(stu.`name`, stt.`name`, st.`technical_name`) AS stand,
                    JSON_UNQUOTE(JSON_EXTRACT(li.`payload`, '$.ldDeliveryDate')) AS lineDate,
                    JSON_UNQUOTE(JSON_EXTRACT(o.`custom_fields`, '$.ld_delivery_date')) AS orderDate
             FROM `ld_ordo_position` p
             JOIN `ld_ordo_order` oo ON oo.`id` = p.`ordo_order_id`
             JOIN `state_machine_state` s ON s.`id` = p.`state_id`
             LEFT JOIN `order_line_item` li ON li.`id` = p.`order_line_item_id` AND li.`version_id` = :live
             LEFT JOIN `order` o ON o.`id` = oo.`order_id` AND o.`version_id` = :live
             LEFT JOIN `ld_ordo_stage` st ON st.`id` = p.`stage_id`
             LEFT JOIN `ld_ordo_stage_translation` stt ON stt.`ld_ordo_stage_id` = st.`id` AND stt.`language_id` = :lang
             LEFT JOIN `ld_ordo_stage_translation` stu ON stu.`ld_ordo_stage_id` = st.`id` AND stu.`language_id` = :userLang
             WHERE p.`ordo_order_id` = :id ORDER BY li.`position`, p.`id`",
            ['id' => Uuid::fromHexToBytes(strtolower($ordoOrderId)), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION),
                'lang' => Uuid::fromHexToBytes(Defaults::LANGUAGE_SYSTEM),
                'userLang' => Uuid::fromHexToBytes($languageId ?? Defaults::LANGUAGE_SYSTEM)]
        );
        $numbers = $this->positionNumber?->forPositions(array_column($rows, 'positionId')) ?? [];

        return array_map(static fn (array $r): array => [
            'positionId' => (string) $r['positionId'],
            'lineItemId' => (string) $r['lineItemId'],
            'label' => $r['label'] !== null ? (string) $r['label'] : null,
            'quantity' => (int) ($r['quantity'] ?? 0),
            'state' => (string) $r['state'],
            'positionNumber' => $numbers[$r['positionId']]['positionNumber'] ?? null,
            'dueDate' => ShippingRules::dueDay($r['lineDate'] ?? null, $r['orderDate'] ?? null),
            'stand' => $r['stand'] !== null ? (string) $r['stand'] : null,
        ], $rows);
    }

    /** Rechnung der Bestellung (erste gültige) und ob sie vor der letzten Sendung entstand (Hinweis 5.15.5). */
    private function invoiceInfo(string $orderId, bool $fullyShipped): ?array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT LOWER(HEX(d.`id`)) AS id, d.`document_number` AS number, d.`created_at` AS createdAt FROM `document` d
             JOIN `document_type` t ON t.`id` = d.`document_type_id` WHERE d.`order_id` = :order AND t.`technical_name` IN (:types)
             ORDER BY d.`created_at` LIMIT 1',
            ['order' => Uuid::fromHexToBytes($orderId), 'types' => self::INVOICE_TYPES], ['types' => ArrayParameterType::STRING]
        );
        if ($row === false) {
            return null;
        }

        return ['documentId' => $row['id'], 'number' => $row['number'], 'createdAt' => (new \DateTimeImmutable((string) $row['createdAt'], new \DateTimeZone('UTC')))->format(\DATE_ATOM),
            'early' => !$fullyShipped];
    }

    private function hasEvent(string $ordoOrderId, string $type): bool
    {
        return $this->connection->fetchOne('SELECT 1 FROM `ld_ordo_event` WHERE `ordo_order_id` = :id AND `type` = :type LIMIT 1',
            ['id' => Uuid::fromHexToBytes(strtolower($ordoOrderId)), 'type' => $type]) !== false;
    }

    /** @param list<array<string, mixed>> $partials */
    private function writePartials(string $ordoOrderId, array $partials): void
    {
        $this->connection->update('ld_ordo_order', [
            'partial_deliveries' => json_encode(array_values($partials), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE),
            'updated_at' => (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(Defaults::STORAGE_DATE_TIME_FORMAT),
        ], ['id' => Uuid::fromHexToBytes(strtolower($ordoOrderId))]);
    }

    /** @param array<string, mixed> $partial */
    private function partialValues(string $orderId, array $partial, Context $context): array
    {
        return [
            'partialDeliveryId' => $partial['id'],
            'number' => $partial['number'],
            'orderId' => $orderId,
            'lineItems' => array_map(static fn (array $i): array => ['orderLineItemId' => $i['orderLineItemId'], 'quantity' => $i['quantity']], (array) $partial['lineItems']),
            'reason' => $partial['reason'],
            'shippingCost' => $partial['shippingCost'],
            'actor' => $this->actorValue($context),
            'eventId' => Uuid::randomHex(),
        ];
    }

    private function actorValue(Context $context): array
    {
        $actor = $this->orderFileService->actor($context);

        return ['type' => $actor['id'] !== null ? 'user' : 'system', 'userId' => $actor['id'], 'name' => $actor['name']];
    }

    private function dispatch(OrdoPathFlowEvent $event): void
    {
        try {
            $this->dispatcher->dispatch($event, $event->getName());
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Versand-Ereignis fehlgeschlagen (gespeichert)', ['event' => $event->getName(), 'exception' => $e->getMessage()]);
        }
    }

    /** Lieferadresse als Vergleichswert (Straße, PLZ, Ort, Land), ohne Groß-/Kleinschreibung. */
    private static function addressSql(string $alias): string
    {
        return "(SELECT LOWER(CONCAT_WS('|', TRIM(a.`street`), TRIM(a.`zipcode`), TRIM(a.`city`), HEX(a.`country_id`)))
                 FROM `order_delivery` d JOIN `order_address` a ON a.`id` = d.`shipping_order_address_id` AND a.`version_id` = d.`version_id`
                 WHERE d.`order_id` = {$alias}.`id` AND d.`version_id` = {$alias}.`version_id` ORDER BY d.`created_at` LIMIT 1)";
    }

    private static function requireText(?string $text, string $message): string
    {
        $text = trim((string) $text);
        if ($text === '') {
            throw new \InvalidArgumentException($message);
        }

        return mb_substr($text, 0, 1000);
    }

    private static function now(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(\DATE_ATOM);
    }
}
