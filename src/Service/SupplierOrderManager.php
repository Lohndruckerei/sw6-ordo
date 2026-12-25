<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Lohndruckerei\LieferLotse\Service\Order\SupplierOrder;
use Lohndruckerei\LieferLotse\Service\Order\SupplierOrderBuilder;
use Lohndruckerei\LieferLotse\Service\Order\SupplierOrderService;
use Lohndruckerei\LieferLotse\Transport\CancelTransportInterface;
use Lohndruckerei\Ordo\Core\Ordo\Calendar\WorkCalendar;
use Lohndruckerei\Ordo\Core\Ordo\Order\OrdoOrderEntity;
use Lohndruckerei\Ordo\Core\Ordo\Position\OrdoPositionEntity;
use Lohndruckerei\Ordo\Core\Ordo\SupplierOrder\OrdoSupplierOrderCollection;
use Lohndruckerei\Ordo\Core\Ordo\SupplierOrder\OrdoSupplierOrderEntity;
use Lohndruckerei\Ordo\Core\Ordo\SupplierOrder\OrdoSupplierOrderDefinition as SupplierOrderDefinition;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * Lieferantenbestellungen (KONZEPT E16/E17): je Bestellung und Lieferant bündeln, über LieferLotse bauen und senden,
 * Inhalt und Ergebnis in ld_ordo_supplier_order speichern, Positionen auf „Beim Lieferanten bestellt“ schalten.
 * Gesendet wird nur, was freigegeben ist (Freigabe-Tor). Ohne LieferLotse ist das Senden nicht verfügbar.
 * Interne Positionen (Ziel `internal` bzw. Lieferant mit `ld_supplier.internal`, z. B. „INTERN“) gehen an Opus und nie in
 * eine Lieferantenbestellung (Z2); der LieferLotse würde sie ablehnen. Die Akte zeigt sie getrennt als `internal`.
 */
class SupplierOrderManager
{
    public const CONFIG_AUTO_SEND = 'LdOrdo.config.autoSendSupplierOrders';

    /** = OrdoSupplierOrderDefinition::ACTIVE (gesendet bzw. bestätigt; als Wert, damit die reinen Regeln ohne Shopware testbar sind). */
    private const ORDER_ACTIVE = ['sent', 'confirmed'];

    /** Storno-Wege nach LieferLotse `previewCancel` (cancelChannel): Ordo sendet nur bei `send`. */
    public const CANCEL_SEND = 'send';
    public const CANCEL_PORTAL = 'portal';
    public const CANCEL_PHONE = 'phone';
    public const CANCEL_BLOCKED = 'blocked';

    /** LieferLotse `manualTask` beim Storno (ab 0.18.0). */
    private const TASK_PORTAL = 'cancel_order';
    private const TASK_PHONE = 'cancel_by_phone';

    /** LieferLotse-Weg Lieferantenportal: dort immer von Hand stornieren, auch falls `manualTask` fehlt. */
    private const CHANNEL_PORTAL = 'portal_manual';

    /**
     * Platzhalter-Grund für die Vorschau beim Öffnen: LieferLotse prüft den Grund vor dem Weg, ohne Grund wäre der Weg
     * (Mail, Portal, Telefon) noch unbekannt. Die Mail-Vorschau zeigt Ordo erst mit echtem Grund.
     */
    private const PREVIEW_REASON = '(Grund folgt)';

    /** Rückweg nach dem Storno (Weiterleiten auf „Freigegeben“, PositionState::MOVE_TARGETS). */
    public const ACTION_BACK = PositionState::MOVE_PREFIX . PositionState::RELEASED;

    /** Offen für eine Lieferantenbestellung: zugeteilt und noch nicht bestellt bzw. in Arbeit. */
    private const OPEN = [...PositionState::BEFORE_RELEASE, PositionState::RELEASED];

    /**
     * @param EntityRepository<OrdoSupplierOrderCollection> $supplierOrderRepository
     */
    public function __construct(
        private readonly EntityRepository $ordoOrderRepository,
        private readonly EntityRepository $supplierOrderRepository,
        private readonly EntityRepository $positionRepository,
        private readonly OrderFileService $orderFileService,
        private readonly AssignmentService $assignmentService,
        private readonly SystemConfigService $systemConfig,
        private readonly ?SupplierOrderBuilder $builder = null,
        private readonly ?SupplierOrderService $sender = null,
        private readonly ?TaskService $tasks = null,
        private readonly ?SupplierReplyService $replies = null,
        private readonly ?WorkCalendar $workCalendar = null,
    ) {
    }

    public function isAvailable(): bool
    {
        return $this->builder !== null && $this->sender !== null;
    }

    /**
     * Gruppen je Lieferant für die Akte: offene Positionen, ob alle freigegeben sind, bisherige Lieferantenbestellungen.
     * Interne Positionen stehen getrennt unter `internal` (gehen an Opus, keine Lieferantenbestellung).
     *
     * @return array{available: bool, autoSend: bool, groups: list<array<string, mixed>>, internal: list<array<string, mixed>>, orders: list<array<string, mixed>>}
     */
    public function plan(string $ordoOrderId, Context $context): array
    {
        $file = $this->file($ordoOrderId, $context);
        $open = array_filter(
            array_values(($file->getPositions() ?? [])->getElements()),
            static fn (OrdoPositionEntity $p): bool => \in_array($p->getStateMachineState()?->getTechnicalName(), self::OPEN, true),
        );
        $suppliers = $this->assignmentService->suppliers(array_values(array_unique(array_filter(array_map(
            static fn (OrdoPositionEntity $p): ?string => $p->getSupplierId(),
            $open,
        )))));
        $internalIds = self::internalIds($suppliers);

        $groups = [];
        $internal = [];
        foreach ($open as $position) {
            $state = $position->getStateMachineState()?->getTechnicalName();
            $row = [
                'positionId' => $position->getId(),
                'label' => $position->getOrderLineItem()?->getLabel(),
                'quantity' => $position->getOrderLineItem()?->getQuantity(),
                'state' => $state,
                'released' => $state === PositionState::RELEASED,
            ];
            $supplierId = $position->getSupplierId() !== null ? strtolower($position->getSupplierId()) : null;
            if (self::isInternalPosition($position->getTarget(), $supplierId, $internalIds)) {
                $internal[] = $row + [
                    'supplierId' => $supplierId,
                    'supplierName' => $supplierId !== null ? ($suppliers[$supplierId]['name'] ?? null) : null,
                ];
            } elseif ($position->getTarget() === AssignmentService::TARGET_SUPPLIER && $supplierId !== null) {
                $groups[$supplierId][] = $row;
            }
        }

        $result = [];
        foreach ($groups as $supplierId => $positions) {
            $released = \count(array_filter($positions, static fn (array $p): bool => $p['released']));
            $result[] = [
                'supplierId' => $supplierId,
                'supplierName' => $suppliers[$supplierId]['name'] ?? null,
                'supplierNumber' => $suppliers[$supplierId]['number'] ?? null,
                'positions' => $positions,
                'released' => $released,
                'complete' => $released === \count($positions),
            ];
        }

        $orders = [];
        $replies = $this->replies?->forSupplierOrders(array_values(($file->getSupplierOrders() ?? new OrdoSupplierOrderCollection())->getIds())) ?? [];
        foreach ($file->getSupplierOrders() ?? [] as $order) {
            $orders[] = [
                'id' => $order->getId(),
                'number' => $order->getNumber(),
                'supplierName' => $order->getSupplierName(),
                'status' => $order->getStatus(),
                'partial' => $order->isPartial(),
                'deliveryDate' => $order->getDeliveryDate()?->format('Y-m-d'),
                'interfaceName' => $order->getInterfaceName(),
                'transport' => $order->getTransport(),
                'resultMessage' => $order->getResultMessage(),
                'positions' => \count($order->getLineItemIds()),
                'cancelledPositions' => \count($order->getCancelledLineItemIds()),
                'cancellations' => $order->getCancellations(),
                'sentAt' => $order->getSentAt()?->format(\DATE_ATOM),
                'confirmedAt' => $order->getConfirmedAt()?->format(\DATE_ATOM),
                'confirmedDeliveryDate' => $order->getConfirmedDeliveryDate()?->format('Y-m-d'),
                'supplierReference' => $order->getSupplierReference(),
                'replies' => $replies[$order->getId()] ?? [],
                'createdAt' => $order->getCreatedAt()?->format(\DATE_ATOM),
                'userName' => $order->getUserName(),
                'payload' => $order->getPayload(),
            ];
        }
        usort($orders, static fn (array $a, array $b): int => strcmp((string) $b['createdAt'], (string) $a['createdAt']));

        return [
            'available' => $this->isAvailable(),
            'autoSend' => ConfigFlag::on($this->systemConfig->get(self::CONFIG_AUTO_SEND)),
            'groups' => $result,
            'internal' => $internal,
            'orders' => $orders,
        ];
    }

    /**
     * Vorschau ohne Senden: Inhalt, wie LieferLotse ihn bauen würde, und die Schnittstelle.
     *
     * @param list<string>|null $positionIds
     *
     * @return array<string, mixed>
     */
    public function preview(string $ordoOrderId, string $supplierId, ?array $positionIds, Context $context): array
    {
        [$supplierOrder] = $this->build($ordoOrderId, $supplierId, $positionIds, false, $context);
        $interface = $this->sender?->findOrderInterface($supplierOrder);

        return [
            'number' => $supplierOrder->getNumber(),
            'interfaceName' => $interface?->getName(),
            'transport' => $interface?->getTransport(),
            'data' => $supplierOrder->toTemplateData(),
        ];
    }

    /**
     * Baut und sendet die Lieferantenbestellung. Ohne Auswahl müssen alle offenen Positionen des Lieferanten
     * freigegeben sein (E17); mit Auswahl ist es eine Teilbestellung der freigegebenen Positionen.
     *
     * @param list<string>|null $positionIds
     *
     * @return array{id: string, number: string, success: bool, message: string}
     */
    public function send(string $ordoOrderId, string $supplierId, ?array $positionIds, Context $context): array
    {
        [$supplierOrder, $positions, $partial] = $this->build($ordoOrderId, $supplierId, $positionIds, true, $context);
        $interface = $this->sender->findOrderInterface($supplierOrder);
        $result = $this->sender->send($supplierOrder, $context);

        $id = Uuid::randomHex();
        $user = $this->userName($context);
        $data = $supplierOrder->toTemplateData();
        $context->scope(Context::SYSTEM_SCOPE, function (Context $c) use ($id, $ordoOrderId, $supplierOrder, $interface, $result, $positions, $partial, $data, $user): void {
            $this->supplierOrderRepository->create([[
                'id' => $id,
                'ordoOrderId' => $ordoOrderId,
                'supplierId' => $supplierOrder->getSupplier()->getId(),
                'supplierNumber' => $supplierOrder->getSupplier()->getSupplierNumber(),
                'supplierName' => $supplierOrder->getSupplier()->getName(),
                'number' => $supplierOrder->getNumber(),
                'status' => $result->success ? SupplierOrderDefinition::STATUS_SENT : SupplierOrderDefinition::STATUS_FAILED,
                'partial' => $partial,
                'deliveryDate' => $supplierOrder->getDeliveryDate()?->format('Y-m-d'),
                'interfaceName' => $interface?->getName(),
                'transport' => $interface?->getTransport(),
                'resultMessage' => $result->message,
                'lineItemIds' => array_map(static fn (OrdoPositionEntity $p): string => $p->getOrderLineItemId(), $positions),
                'payload' => $data,
                'sentAt' => $result->success ? new \DateTimeImmutable() : null,
                'userName' => $user,
            ]], $c);
        });

        $this->orderFileService->log($ordoOrderId, $result->success ? 'supplier_order_sent' : 'supplier_order_failed', $result->message, [
            'number' => $supplierOrder->getNumber(),
            'supplier' => $supplierOrder->getSupplier()->getName(),
            'positions' => \count($positions),
            'partial' => $partial,
        ], $context);

        // Aufgabenliste (5.1): Fehlschlag → Aufgabe je Auftrag + Lieferant, späteres Senden erledigt sie
        $supplierId = strtolower($supplierOrder->getSupplier()->getId());
        if ($result->success) {
            $this->tasks?->resolve(TaskRules::SUPPLIER_ORDER_FAILED, $ordoOrderId, null,
                \sprintf('Lieferantenbestellung %s gesendet', $supplierOrder->getNumber()), $supplierId);
        } else {
            $this->tasks?->raise(TaskRules::SUPPLIER_ORDER_FAILED, $ordoOrderId, null, 'ordo', $id, [
                'supplierId' => $supplierId,
                'supplier' => $supplierOrder->getSupplier()->getName(),
                'number' => $supplierOrder->getNumber(),
                'message' => mb_substr((string) $result->message, 0, 1000),
            ], $supplierId, $result->message);
        }

        if ($result->success) {
            $reason = \sprintf('Lieferantenbestellung %s gesendet', $supplierOrder->getNumber());
            foreach ($positions as $position) {
                $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->positionRepository->update([[
                    'id' => $position->getId(),
                    'supplierOrderId' => $id,
                ]], $c));
                $this->orderFileService->transition($position->getId(), 'order_supplier', $reason, $context);
            }
        }

        return ['id' => $id, 'number' => $supplierOrder->getNumber(), 'success' => $result->success, 'message' => $result->message];
    }

    /**
     * Ersatzbestellung zu einer Reklamation (Vertrag 1.10, 5.7.6, LieferLotse ab 0.22.0): wie eine Folgebestellung
     * (Folgenummer, kein `REKLA_` in der Lieferantennummer), nur die reklamierten Positionen mit der reklamierten Menge,
     * `setComplaintReference()` mit der Referenz der Reklamationsposition. Gespeichert mit `complaintId`; der Status der
     * Original-Positionen bleibt unverändert. Ohne LieferLotse bzw. ohne `setQuantity` (älter als 0.22.0):
     * DomainException (Aufruf legt dann die Aufgabe „Ersatz beim Lieferanten bestellen“ an).
     *
     * @param array<string, int> $quantities orderLineItemId => Menge (Stück)
     *
     * @return array{id: string, number: string, success: bool, message: string}
     */
    public function sendReplacement(string $ordoOrderId, string $supplierId, array $quantities, string $complaintId, string $complaintReference, Context $context): array
    {
        if (!$this->isAvailable()) {
            throw new \DomainException('LieferLotse ist nicht installiert oder nicht aktiv.');
        }
        $supplierId = strtolower($supplierId);
        $file = $this->file($ordoOrderId, $context);
        $order = $this->builder->loadOrder($file->getOrderId(), $context);
        try {
            $supplierOrder = $this->builder->build($order, $supplierId, $context, array_keys($quantities));
        } catch (\InvalidArgumentException $e) {
            throw new \DomainException('LieferLotse konnte die Ersatzbestellung nicht bauen: ' . $e->getMessage(), 0, $e);
        }
        if (!method_exists($supplierOrder, 'setComplaintReference')) {
            throw new \DomainException('LieferLotse ist älter als 0.22.0 – Ersatzbestellung bitte von Hand.');
        }
        foreach ($supplierOrder->getItems() as $item) {
            if (!method_exists($item, 'setQuantity')) {
                throw new \DomainException('LieferLotse ist älter als 0.22.0 – Ersatzbestellung bitte von Hand.');
            }
            $item->setQuantity(max(1, (int) ($quantities[strtolower($item->getOrderLineItemId())] ?? $quantities[$item->getOrderLineItemId()] ?? 1)));
        }
        $sent = ($file->getSupplierOrders() ?? new OrdoSupplierOrderCollection())->filter(
            static fn ($o): bool => $o->getSupplierId() === $supplierId && \in_array($o->getStatus(), SupplierOrderDefinition::ACTIVE, true)
        )->count();
        $supplierOrder->setNumber($supplierOrder->getNumber() . '-' . ($sent + 1));
        $supplierOrder->setComplaintReference($complaintReference);

        $interface = $this->sender->findOrderInterface($supplierOrder);
        $result = $this->sender->send($supplierOrder, $context);
        $id = Uuid::randomHex();
        $user = $this->userName($context);
        $data = $supplierOrder->toTemplateData();
        $context->scope(Context::SYSTEM_SCOPE, function (Context $c) use ($id, $ordoOrderId, $supplierOrder, $interface, $result, $quantities, $data, $user, $complaintId): void {
            $this->supplierOrderRepository->create([[
                'id' => $id,
                'ordoOrderId' => $ordoOrderId,
                'supplierId' => $supplierOrder->getSupplier()->getId(),
                'supplierNumber' => $supplierOrder->getSupplier()->getSupplierNumber(),
                'supplierName' => $supplierOrder->getSupplier()->getName(),
                'number' => $supplierOrder->getNumber(),
                'status' => $result->success ? SupplierOrderDefinition::STATUS_SENT : SupplierOrderDefinition::STATUS_FAILED,
                'partial' => true,
                'deliveryDate' => $supplierOrder->getDeliveryDate()?->format('Y-m-d'),
                'interfaceName' => $interface?->getName(),
                'transport' => $interface?->getTransport(),
                'resultMessage' => $result->message,
                'lineItemIds' => array_keys($quantities),
                'payload' => $data,
                'sentAt' => $result->success ? new \DateTimeImmutable() : null,
                'userName' => $user,
                'complaintId' => $complaintId,
            ]], $c);
        });
        $this->orderFileService->log($ordoOrderId, $result->success ? 'supplier_order_sent' : 'supplier_order_failed', \sprintf(
            'Ersatzbestellung %s zu %s: %s', $supplierOrder->getNumber(), $complaintReference, $result->message
        ), [
            'number' => $supplierOrder->getNumber(),
            'supplier' => $supplierOrder->getSupplier()->getName(),
            'positions' => \count($quantities),
            'complaintId' => $complaintId,
            'complaintReference' => $complaintReference,
        ], $context);

        return ['id' => $id, 'number' => $supplierOrder->getNumber(), 'success' => $result->success, 'message' => (string) $result->message];
    }

    /**
     * Einstellung „automatisch senden“ (Standard aus): nach einer Freigabe senden, sobald alle Positionen
     * dieses Lieferanten freigegeben sind. Fehler landen im Protokoll, nie beim Kunden.
     */
    public function autoSend(string $positionId, Context $context): void
    {
        if (!$this->isAvailable() || !ConfigFlag::on($this->systemConfig->get(self::CONFIG_AUTO_SEND))) {
            return;
        }
        $position = $this->orderFileService->position($positionId, $context);
        if ($position->getTarget() !== AssignmentService::TARGET_SUPPLIER || $position->getSupplierId() === null
            || $this->assignmentService->isInternal($position->getSupplierId())) {
            return; // interne Positionen gehen an Opus
        }
        foreach ($this->plan($position->getOrdoOrderId(), $context)['groups'] as $group) {
            if ($group['supplierId'] === $position->getSupplierId() && $group['complete']) {
                try {
                    $this->send($position->getOrdoOrderId(), $group['supplierId'], null, $context);
                } catch (\DomainException $e) {
                    $this->orderFileService->log($position->getOrdoOrderId(), 'supplier_order_failed', $e->getMessage(), ['automatic' => true], $context);
                    $this->tasks?->raise(TaskRules::SUPPLIER_ORDER_FAILED, $position->getOrdoOrderId(), null, 'ordo', null, [
                        'supplierId' => strtolower($group['supplierId']),
                        'supplier' => $group['supplierName'] ?? null,
                        'message' => mb_substr($e->getMessage(), 0, 1000),
                        'automatic' => true,
                    ], strtolower($group['supplierId']), $e->getMessage());
                }
            }
        }
    }

    /**
     * Storno beim Lieferanten möglich? Braucht LieferLotse ab 0.18.0 (`SupplierOrderService::cancel()`/`previewCancel()`,
     * erkennbar an `CancelTransportInterface`, INTEGRATION.md Z4). Ohne LieferLotse oder mit älterem Stand zeigt die Akte
     * „Storno nicht verfügbar“.
     */
    public function isCancelAvailable(): bool
    {
        return $this->isAvailable() && interface_exists(CancelTransportInterface::class);
    }

    /**
     * Antwort von LieferLotse `previewCancel()` (bzw. `details` eines fehlgeschlagenen `cancel()`) einordnen. Maßgeblich
     * sind `manualTask`/`manualRequired`, nicht `available` oder `channel` allein – beim Portal steht `available: true`
     * mit `manualTask: cancel_order`:
     * - `send`: Ordo sendet das Storno über den LieferLotse (E-Mail; `mail` = Vorschau ohne Anhänge)
     * - `portal` (`cancel_order`): im Lieferantenportal von Hand stornieren (`portalUrl`, `path`, `text`)
     * - `phone` (`cancel_by_phone`, z. B. FTP/SFTP/API oder ohne Schnittstelle): telefonisch stornieren (`phone`)
     * - `blocked` (`available: false` ohne Aufgabe, z. B. Lieferant inaktiv, kein Empfänger): nicht möglich
     * Außer bei `send` schaltet Ordo nichts um.
     *
     * @param array<string, mixed> $preview
     *
     * @return array{mode: string, manual: bool, message: ?string, mail: ?array<string, mixed>, phone: ?string, portalUrl: ?string, path: ?string, text: ?string}
     */
    public static function cancelChannel(array $preview): array
    {
        $string = static fn (string $key): ?string => isset($preview[$key]) && \is_string($preview[$key]) && trim($preview[$key]) !== '' ? trim($preview[$key]) : null;
        $task = $string('manualTask');
        $mode = match (true) {
            $task === self::TASK_PHONE => self::CANCEL_PHONE,
            $task === self::TASK_PORTAL, $task === null && $string('channel') === self::CHANNEL_PORTAL => self::CANCEL_PORTAL,
            $task !== null, ($preview['manualRequired'] ?? false) === true, ($preview['available'] ?? true) === false => self::CANCEL_BLOCKED,
            default => self::CANCEL_SEND,
        };
        $message = $string('message') ?? match ($mode) {
            self::CANCEL_PHONE => 'Bitte telefonisch stornieren.',
            self::CANCEL_PORTAL => 'Bitte im Lieferantenportal stornieren.',
            self::CANCEL_BLOCKED => 'Storno über den LieferLotse nicht möglich.',
            default => null,
        };

        return [
            'mode' => $mode,
            'manual' => $mode !== self::CANCEL_SEND,
            'message' => $mode === self::CANCEL_SEND ? null : $message,
            'mail' => $mode === self::CANCEL_SEND ? $preview : null,
            'phone' => $mode === self::CANCEL_PHONE ? $string('phone') : null,
            'portalUrl' => $mode === self::CANCEL_PORTAL ? $string('portalUrl') : null,
            'path' => $mode === self::CANCEL_PORTAL ? $string('path') : null,
            'text' => $mode === self::CANCEL_PORTAL ? $string('text') : null,
        ];
    }

    /**
     * Text der Vorschau ohne die Zeile mit dem Platzhalter-Grund (solange noch kein Grund eingegeben ist).
     */
    public static function withoutPreviewReason(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }
        $lines = array_filter(explode("\n", $text), static fn (string $line): bool => !str_contains($line, self::PREVIEW_REASON));

        return rtrim(implode("\n", $lines)) . "\n";
    }

    /**
     * Darf diese Position über „Stornieren und umleiten“ umgeleitet werden? Nur „Beim Lieferanten bestellt“ mit einer
     * gesendeten Lieferantenbestellung, in der sie noch nicht storniert ist. Interne Positionen in Produktion nicht (Opus).
     *
     * @param list<string> $cancelledLineItemIds
     */
    public static function isCancelable(?string $state, ?string $supplierOrderStatus, string $lineItemId, array $cancelledLineItemIds): bool
    {
        return $state === PositionState::SUPPLIER_ORDERED
            && \in_array($supplierOrderStatus, self::ORDER_ACTIVE, true)
            && !\in_array(strtolower($lineItemId), array_map('strtolower', $cancelledLineItemIds), true);
    }

    /**
     * Ergebnis eines Teilstornos (Benutzer 2026-12-02, A): alle bisher stornierten Positionen und ob damit die ganze
     * Bestellung storniert ist (dann Status `cancelled`).
     *
     * @param list<string> $orderLineItemIds
     * @param list<string> $alreadyCancelled
     * @param list<string> $cancelNow
     *
     * @return array{cancelled: list<string>, complete: bool}
     */
    public static function cancelOutcome(array $orderLineItemIds, array $alreadyCancelled, array $cancelNow): array
    {
        $all = array_values(array_unique(array_map('strtolower', $orderLineItemIds)));
        $cancelled = array_values(array_intersect($all, array_unique(array_map('strtolower', [...$alreadyCancelled, ...$cancelNow]))));

        return ['cancelled' => $cancelled, 'complete' => $all !== [] && \count($cancelled) === \count($all)];
    }

    /**
     * Je Position der Akte: kann sie über „Stornieren und umleiten“ umgeleitet werden, und bei welcher Bestellung.
     *
     * @return array<string, array{cancelable: bool, supplierOrderId: ?string, supplierOrderNumber: ?string, supplierOrderSupplier: ?string}>
     */
    public function cancelInfo(string $ordoOrderId, Context $context): array
    {
        $file = $this->file($ordoOrderId, $context);
        $orders = $file->getSupplierOrders() ?? new OrdoSupplierOrderCollection();
        $result = [];
        foreach ($file->getPositions() ?? [] as $position) {
            $order = $position->getSupplierOrderId() !== null ? $orders->get($position->getSupplierOrderId()) : null;
            $result[$position->getId()] = [
                'cancelable' => $order !== null && self::isCancelable(
                    $position->getStateMachineState()?->getTechnicalName(),
                    $order->getStatus(),
                    $position->getOrderLineItemId(),
                    $order->getCancelledLineItemIds(),
                ),
                'supplierOrderId' => $order?->getId(),
                'supplierOrderNumber' => $order?->getNumber(),
                'supplierOrderSupplier' => $order?->getSupplierName(),
            ];
        }

        return $result;
    }

    /**
     * Angaben für die Warnung vor dem Storno: Lieferant, Bestellnummer, Positionen; mit LieferLotse-Vorschau
     * (`previewCancel`) auch Empfänger, Betreff und Text der Storno-Mail bzw. `manual` mit Hinweis (z. B. Portal).
     *
     * @return array<string, mixed>
     */
    public function cancelPreview(string $positionId, ?string $reason, Context $context): array
    {
        [$position, $supplierOrder] = $this->cancelTarget($positionId, $context);
        $result = [
            'available' => $this->isCancelAvailable(),
            'supplierOrderId' => $supplierOrder->getId(),
            'number' => $supplierOrder->getNumber(),
            'supplierId' => $supplierOrder->getSupplierId(),
            'supplierName' => $supplierOrder->getSupplierName(),
            'positions' => \count($supplierOrder->getLineItemIds()),
            'remaining' => \count($supplierOrder->getLineItemIds()) - \count($supplierOrder->getCancelledLineItemIds()),
            'complete' => self::cancelOutcome($supplierOrder->getLineItemIds(), $supplierOrder->getCancelledLineItemIds(), [$position->getOrderLineItemId()])['complete'],
            'mode' => null,
            'manual' => false,
            'manualMessage' => null,
            'phone' => null,
            'portalUrl' => null,
            'path' => null,
            'manualText' => null,
            'interfaceName' => null,
            'mail' => null,
        ];
        if (!$result['available']) {
            return $result;
        }

        // auch ohne Grund: der Weg (Mail, Portal, Telefon) soll schon beim Öffnen feststehen
        $reason = trim((string) $reason);
        $preview = $this->sender->previewCancel(
            $this->cancelOrder($position, $supplierOrder, $result['complete'], $context),
            $reason !== '' ? $reason : self::PREVIEW_REASON,
            $context,
        );
        $channel = self::cancelChannel($preview);

        return [
            ...$result,
            'mode' => $channel['mode'],
            'manual' => $channel['manual'],
            'manualMessage' => $channel['message'],
            'phone' => $channel['phone'],
            'portalUrl' => $channel['portalUrl'],
            'path' => $channel['path'],
            'manualText' => $reason !== '' ? $channel['text'] : self::withoutPreviewReason($channel['text']),
            'interfaceName' => \is_string($preview['interfaceName'] ?? null) ? $preview['interfaceName'] : null,
            'mail' => $reason !== '' ? $channel['mail'] : null,
        ];
    }

    /**
     * „Stornieren und umleiten“ (Z4): storniert die Position beim Lieferanten (Teilstorno; letzte Position → ganze
     * Bestellung `cancelled`), holt sie auf „Freigegeben“ zurück und teilt sie neu zu wie in Z3 (Ereignis
     * `ordo.position.target_changed`). Alles protokolliert. Schlägt das Storno fehl, bleibt die Position unverändert.
     *
     * Nur ein erfolgreiches `cancel()` (TransportResult `success`) heißt: das Storno ist beim Lieferanten angekommen.
     * Muss von Hand storniert werden (Portal, Telefon), sendet Ordo nicht und schaltet nichts um.
     *
     * @return array{success: bool, message: string, number: string, complete: bool, mode: ?string, phone: ?string, portalUrl: ?string, path: ?string}
     */
    public function cancelAndRedirect(string $positionId, ?string $target, ?string $supplierId, ?string $reason, Context $context): array
    {
        $reason = OrderFileService::requireReason($reason);
        [$position, $supplierOrder] = $this->cancelTarget($positionId, $context);
        [$target, $supplierId] = $this->orderFileService->normalizeAssignment($target, $supplierId);
        if ($target === null) {
            throw new \DomainException('Bitte das neue Ziel wählen – einen anderen Lieferanten oder die interne Produktion.');
        }
        if ($supplierId !== null && $supplierId === strtolower($supplierOrder->getSupplierId())) {
            throw new \DomainException(\sprintf('Die Position ist schon bei %s bestellt. Bitte einen anderen Lieferanten wählen.', $supplierOrder->getSupplierName() ?? 'diesem Lieferanten'));
        }
        if (!$this->isCancelAvailable()) {
            throw new \DomainException('Storno nicht verfügbar: Der LieferLotse (ab 0.18.0) fehlt oder kann noch nicht stornieren. Bitte beim Lieferanten selbst stornieren und die Position über „Status ändern → Weiter an …“ zurückholen.');
        }

        $outcome = self::cancelOutcome($supplierOrder->getLineItemIds(), $supplierOrder->getCancelledLineItemIds(), [$position->getOrderLineItemId()]);
        $cancelOrder = $this->cancelOrder($position, $supplierOrder, $outcome['complete'], $context);
        $channel = self::cancelChannel($this->sender->previewCancel($cancelOrder, $reason, $context));
        if ($channel['manual']) {
            // Portal oder Telefon: dort von Hand stornieren; Ordo sendet nichts und schaltet nichts um
            throw new \DomainException(\sprintf('Storno bei %s nicht über Ordo möglich: %s%s',
                $supplierOrder->getSupplierName() ?? 'diesem Lieferanten',
                $channel['message'],
                $channel['phone'] !== null ? ' Telefon: ' . $channel['phone'] : ''));
        }

        $result = $this->sender->cancel($cancelOrder, $reason, $context);
        $failed = $result->success ? null : self::cancelChannel($result->details);
        $extra = [
            'mode' => $failed['mode'] ?? self::CANCEL_SEND,
            'phone' => $failed['phone'] ?? null,
            'portalUrl' => $failed['portalUrl'] ?? null,
            'path' => $failed['path'] ?? null,
        ];

        $this->orderFileService->log($position->getOrdoOrderId(), $result->success ? 'supplier_order_cancelled' : 'supplier_order_cancel_failed', $reason, [
            'number' => $supplierOrder->getNumber(),
            'supplier' => $supplierOrder->getSupplierName(),
            'complete' => $outcome['complete'],
            'result' => $result->message,
            ...($failed !== null ? ['manualTask' => $result->details['manualTask'] ?? null, 'phone' => $extra['phone']] : []),
        ], $context, $position->getId());
        if (!$result->success) {
            return ['success' => false, 'message' => $result->message, 'number' => $supplierOrder->getNumber(), 'complete' => false, ...$extra];
        }
        $message = $result->message;

        $cancellations = $supplierOrder->getCancellations();
        $cancellations[] = [
            'lineItemIds' => [$position->getOrderLineItemId()],
            'reason' => $reason,
            'userName' => $this->userName($context),
            'cancelledAt' => (new \DateTimeImmutable())->format(\DATE_ATOM),
            'message' => $message,
        ];
        $context->scope(Context::SYSTEM_SCOPE, function (Context $c) use ($supplierOrder, $cancellations, $outcome, $position): void {
            $this->supplierOrderRepository->update([[
                'id' => $supplierOrder->getId(),
                'cancellations' => $cancellations,
                'status' => $outcome['complete'] ? SupplierOrderDefinition::STATUS_CANCELLED : $supplierOrder->getStatus(),
            ]], $c);
            $this->positionRepository->update([['id' => $position->getId(), 'supplierOrderId' => null]], $c);
        });

        // erst neu zuteilen, dann zurückholen: „Freigegeben“ löst sonst das automatische Senden an den alten Lieferanten aus
        $this->orderFileService->applyAssignment($position, $target, $supplierId, $reason, $context);
        try {
            $this->orderFileService->transition($position->getId(), self::ACTION_BACK, \sprintf('Storniert bei %s (%s): %s',
                $supplierOrder->getSupplierName() ?? '', $supplierOrder->getNumber(), $reason), $context);
        } catch (\Throwable $e) {
            // Storno ist raus und protokolliert; Rückholen bitte von Hand (Status ändern → Weiterleiten)
            $this->orderFileService->log($position->getOrdoOrderId(), 'supplier_order_cancel_failed', $e->getMessage(), [
                'number' => $supplierOrder->getNumber(),
                'supplier' => $supplierOrder->getSupplierName(),
                'step' => 'transition',
            ], $context, $position->getId());

            return ['success' => true, 'message' => $message . ' – Position bitte über „Status ändern → Weiter an …“ auf „Für Produktion frei“ setzen: ' . $e->getMessage(), 'number' => $supplierOrder->getNumber(), 'complete' => $outcome['complete'], ...$extra];
        }

        return ['success' => true, 'message' => $message, 'number' => $supplierOrder->getNumber(), 'complete' => $outcome['complete'], ...$extra];
    }

    /**
     * @return array{0: OrdoPositionEntity, 1: OrdoSupplierOrderEntity}
     */
    private function cancelTarget(string $positionId, Context $context): array
    {
        $position = $this->orderFileService->position($positionId, $context);
        $supplierOrderId = $position->getSupplierOrderId();
        $supplierOrder = $supplierOrderId !== null
            ? $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->supplierOrderRepository->search(new Criteria([$supplierOrderId]), $c)->first())
            : null;
        if ($supplierOrder === null || !self::isCancelable(
            $position->getStateMachineState()?->getTechnicalName(),
            $supplierOrder->getStatus(),
            $position->getOrderLineItemId(),
            $supplierOrder->getCancelledLineItemIds(),
        )) {
            throw new \DomainException('Stornieren und Lieferant wechseln geht nur bei Positionen „Beim Lieferanten bestellt“ mit gesendeter Lieferantenbestellung.');
        }

        return [$position, $supplierOrder];
    }

    /**
     * Storno-Inhalt: wie die Bestellung gebaut, nur mit dieser Position und der ursprünglichen Nummer; bei der letzten
     * offenen Position als Gesamtstorno markiert (`setCancelComplete(true)`, sonst `false` = Teilstorno).
     */
    private function cancelOrder(OrdoPositionEntity $position, OrdoSupplierOrderEntity $supplierOrder, bool $complete, Context $context): SupplierOrder
    {
        $file = $this->file($position->getOrdoOrderId(), $context);
        $order = $this->builder->loadOrder($file->getOrderId(), $context);
        try {
            $cancel = $this->builder->build($order, $supplierOrder->getSupplierId(), $context, [$position->getOrderLineItemId()]);
        } catch (\InvalidArgumentException $e) {
            throw new \DomainException('LieferLotse konnte das Storno nicht bauen: ' . $e->getMessage(), 0, $e);
        }
        $cancel->setNumber($supplierOrder->getNumber());
        $cancel->setCancelComplete($complete);

        return $cancel;
    }

    /**
     * @param list<string>|null $positionIds
     *
     * @return array{0: SupplierOrder, 1: list<OrdoPositionEntity>, 2: bool}
     */
    private function build(string $ordoOrderId, string $supplierId, ?array $positionIds, bool $forSending, Context $context): array
    {
        if (!$this->isAvailable()) {
            throw new \DomainException('LieferLotse ist nicht installiert oder nicht aktiv – Lieferantenbestellungen sind nicht möglich.');
        }
        $supplierId = strtolower($supplierId);
        if ($this->assignmentService->isInternal($supplierId)) {
            throw new \DomainException('Interne Positionen gehen an die Produktion (Opus), nicht als Lieferantenbestellung.');
        }
        $file = $this->file($ordoOrderId, $context);
        $open = [];
        foreach ($file->getPositions() ?? [] as $position) {
            if ($position->getTarget() === AssignmentService::TARGET_SUPPLIER && strtolower((string) $position->getSupplierId()) === $supplierId
                && \in_array($position->getStateMachineState()?->getTechnicalName(), self::OPEN, true)) {
                $open[$position->getId()] = $position;
            }
        }
        if ($open === []) {
            throw new \DomainException('Für diesen Lieferanten gibt es keine offenen Positionen.');
        }

        $selected = $positionIds === null ? $open : array_intersect_key($open, array_flip($positionIds));
        if ($selected === []) {
            throw new \DomainException('Bitte mindestens eine Position auswählen.');
        }
        $notReleased = array_filter($selected, static fn (OrdoPositionEntity $p): bool => $p->getStateMachineState()?->getTechnicalName() !== PositionState::RELEASED);
        if ($forSending && $notReleased !== []) {
            throw new \DomainException(\sprintf(
                'Noch nicht freigegeben: %s. Erst freigeben oder nur die freigegebenen Positionen als Teilbestellung senden.',
                implode(', ', array_map(static fn (OrdoPositionEntity $p): string => (string) $p->getOrderLineItem()?->getLabel(), $notReleased))
            ));
        }
        $partial = \count($selected) < \count($open);

        $order = $this->builder->loadOrder($file->getOrderId(), $context);
        $lineItemIds = array_values(array_map(static fn (OrdoPositionEntity $p): string => $p->getOrderLineItemId(), $selected));
        try {
            $supplierOrder = $this->builder->build($order, $supplierId, $context, $lineItemIds);
        } catch (\InvalidArgumentException $e) {
            throw new \DomainException('LieferLotse konnte die Bestellung nicht bauen: ' . $e->getMessage(), 0, $e);
        }

        $this->onWorkday($supplierOrder);

        // Folgebestellungen beim selben Lieferanten bekommen einen Zähler: 10006-COMDATEK-2
        $sent = ($file->getSupplierOrders() ?? new OrdoSupplierOrderCollection())->filter(
            static fn ($o): bool => $o->getSupplierId() === $supplierId && \in_array($o->getStatus(), SupplierOrderDefinition::ACTIVE, true)
        )->count();
        if ($sent > 0) {
            $supplierOrder->setNumber($supplierOrder->getNumber() . '-' . ($sent + 1));
        }

        return [$supplierOrder, array_values($selected), $partial];
    }

    /**
     * Interne Position (Z2): Ziel `internal` oder ein interner Lieferant (auch bei alten Zuteilungen mit Ziel `supplier`).
     *
     * @param array<string, true> $internalSupplierIds
     */
    public static function isInternalPosition(?string $target, ?string $supplierId, array $internalSupplierIds): bool
    {
        return $target === AssignmentService::TARGET_INTERNAL
            || ($supplierId !== null && isset($internalSupplierIds[strtolower($supplierId)]));
    }

    /**
     * @param array<string, array{internal?: bool}> $suppliers AssignmentService::suppliers()
     *
     * @return array<string, true>
     */
    public static function internalIds(array $suppliers): array
    {
        $result = [];
        foreach ($suppliers as $id => $supplier) {
            if ($supplier['internal'] ?? false) {
                $result[strtolower((string) $id)] = true;
            }
        }

        return $result;
    }

    /** G-13: Liefertermin nicht auf einen freien Tag (Betriebsferien) – letzter Arbeitstag davor, sonst danach. */
    private function onWorkday(object $supplierOrder): void
    {
        $date = method_exists($supplierOrder, 'getDeliveryDate') ? $supplierOrder->getDeliveryDate() : null;
        if ($this->workCalendar === null || !$date instanceof \DateTimeImmutable || !method_exists($supplierOrder, 'setDeliveryDate')) {
            return;
        }
        $calendar = $this->workCalendar;
        try {
            $day = $date->format('Y-m-d');
            $today = (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Berlin')))->format('Y-m-d');
            $adjusted = SupplierDeliveryDateRules::adjust($day, $today, static fn (string $d): bool => $calendar->isDay($d, 'work'));
        } catch (\Throwable) {
            return;
        }
        if ($adjusted !== $day) {
            $source = method_exists($supplierOrder, 'getDeliveryDateSource') ? $supplierOrder->getDeliveryDateSource() : null;
            $supplierOrder->setDeliveryDate(new \DateTimeImmutable($adjusted, $date->getTimezone()), $source);
        }
    }

    private function file(string $ordoOrderId, Context $context): OrdoOrderEntity
    {
        $criteria = new Criteria([$ordoOrderId]);
        $criteria->addAssociation('supplierOrders');
        $criteria->getAssociation('positions')->addAssociation('stateMachineState')->addAssociation('orderLineItem');
        $file = $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->ordoOrderRepository->search($criteria, $c)->first());
        if (!$file instanceof OrdoOrderEntity) {
            throw new \DomainException('Auftragsakte nicht gefunden.');
        }

        return $file;
    }

    private function userName(Context $context): ?string
    {
        $source = $context->getSource();

        return $source instanceof AdminApiSource && $source->getUserId() !== null ? $this->orderFileService->userName($context) : null;
    }
}
