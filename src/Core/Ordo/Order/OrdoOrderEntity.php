<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Order;

use Lohndruckerei\Ordo\Core\Ordo\Event\OrdoEventCollection;
use Lohndruckerei\Ordo\Core\Ordo\Position\OrdoPositionCollection;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class OrdoOrderEntity extends Entity
{
    use EntityIdTrait;

    protected string $orderId;
    protected string $orderVersionId;
    protected ?string $note = null;
    protected ?\DateTimeInterface $completedAt = null;
    protected bool $archiveKeep = false;
    protected ?string $archiveKeepReason = null;
    protected bool $isReorder = false;
    protected ?OrderEntity $order = null;
    /** @var array<string, mixed>|null */
    protected ?array $paymentRelease = null;
    protected ?array $paymentProof = null;
    protected ?array $partialDeliveries = null;
    /** @var array<string, mixed>|null */
    protected ?array $paymentWithdrawal = null;
    /** @var array<string, mixed>|null */
    protected ?array $paymentMarkedPaid = null;
    protected int $paymentReminderLevel = 0;
    protected ?\DateTimeInterface $paymentReminderAt = null;
    /** @var array<string, mixed>|null */
    protected ?array $paymentRequest = null;
    protected ?OrdoPositionCollection $positions = null;
    protected ?OrdoEventCollection $events = null;
    protected ?\Lohndruckerei\Ordo\Core\Ordo\SupplierOrder\OrdoSupplierOrderCollection $supplierOrders = null;

    public function getOrderId(): string { return $this->orderId; }
    public function setOrderId(string $orderId): void { $this->orderId = $orderId; }
    public function getOrderVersionId(): string { return $this->orderVersionId; }
    public function setOrderVersionId(string $orderVersionId): void { $this->orderVersionId = $orderVersionId; }
    public function getNote(): ?string { return $this->note; }
    public function setNote(?string $note): void { $this->note = $note; }
    public function getCompletedAt(): ?\DateTimeInterface { return $this->completedAt; }
    public function setCompletedAt(?\DateTimeInterface $completedAt): void { $this->completedAt = $completedAt; }
    public function isArchiveKeep(): bool { return $this->archiveKeep; }
    public function setArchiveKeep(bool $archiveKeep): void { $this->archiveKeep = $archiveKeep; }
    public function getArchiveKeepReason(): ?string { return $this->archiveKeepReason; }
    public function setArchiveKeepReason(?string $archiveKeepReason): void { $this->archiveKeepReason = $archiveKeepReason; }
    public function isReorder(): bool { return $this->isReorder; }
    public function setIsReorder(bool $isReorder): void { $this->isReorder = $isReorder; }
    /** @return array<string, mixed>|null */
    public function getPaymentRelease(): ?array { return $this->paymentRelease; }
    /** @param array<string, mixed>|null $paymentRelease */
    public function setPaymentRelease(?array $paymentRelease): void { $this->paymentRelease = $paymentRelease; }
    /** @return array<string, mixed>|null */
    public function getPaymentProof(): ?array { return $this->paymentProof; }
    /** @param array<string, mixed>|null $paymentProof */
    public function setPaymentProof(?array $paymentProof): void { $this->paymentProof = $paymentProof; }
    /** @return list<array<string, mixed>>|null */
    public function getPartialDeliveries(): ?array { return $this->partialDeliveries; }
    /** @param list<array<string, mixed>>|null $partialDeliveries */
    public function setPartialDeliveries(?array $partialDeliveries): void { $this->partialDeliveries = $partialDeliveries; }
    /** @return array<string, mixed>|null */
    public function getPaymentWithdrawal(): ?array { return $this->paymentWithdrawal; }
    /** @param array<string, mixed>|null $paymentWithdrawal */
    public function setPaymentWithdrawal(?array $paymentWithdrawal): void { $this->paymentWithdrawal = $paymentWithdrawal; }
    /** @return array<string, mixed>|null */
    public function getPaymentMarkedPaid(): ?array { return $this->paymentMarkedPaid; }
    /** @param array<string, mixed>|null $paymentMarkedPaid */
    public function setPaymentMarkedPaid(?array $paymentMarkedPaid): void { $this->paymentMarkedPaid = $paymentMarkedPaid; }
    public function getOrder(): ?OrderEntity { return $this->order; }
    public function setOrder(?OrderEntity $order): void { $this->order = $order; }
    public function getPositions(): ?OrdoPositionCollection { return $this->positions; }
    public function setPositions(OrdoPositionCollection $positions): void { $this->positions = $positions; }
    public function getEvents(): ?OrdoEventCollection { return $this->events; }
    public function setEvents(OrdoEventCollection $events): void { $this->events = $events; }
    public function getSupplierOrders(): ?\Lohndruckerei\Ordo\Core\Ordo\SupplierOrder\OrdoSupplierOrderCollection { return $this->supplierOrders; }
    public function getPaymentReminderLevel(): int { return $this->paymentReminderLevel; }
    public function setPaymentReminderLevel(int $paymentReminderLevel): void { $this->paymentReminderLevel = $paymentReminderLevel; }
    public function getPaymentReminderAt(): ?\DateTimeInterface { return $this->paymentReminderAt; }
    public function setPaymentReminderAt(?\DateTimeInterface $paymentReminderAt): void { $this->paymentReminderAt = $paymentReminderAt; }
    /** @return array<string, mixed>|null */
    /** @var array{blocked: bool, reason: string|null, since: string|null, orderNumber: string|null, ordoOrderId: string|null}|null Runtime je Kunde (1.17, 5.10.2) */
    protected ?array $invoiceBlocked = null;

    public function getInvoiceBlocked(): ?array { return $this->invoiceBlocked; }
    public function setInvoiceBlocked(?array $invoiceBlocked): void { $this->invoiceBlocked = $invoiceBlocked; }

    public function getPaymentRequest(): ?array { return $this->paymentRequest; }
    /** @param array<string, mixed>|null $paymentRequest */
    public function setPaymentRequest(?array $paymentRequest): void { $this->paymentRequest = $paymentRequest; }
}
