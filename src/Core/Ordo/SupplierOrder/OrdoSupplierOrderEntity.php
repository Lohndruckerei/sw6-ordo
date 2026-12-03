<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\SupplierOrder;

use Lohndruckerei\Ordo\Core\Ordo\Order\OrdoOrderEntity;
use Lohndruckerei\Ordo\Core\Ordo\Position\OrdoPositionCollection;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class OrdoSupplierOrderEntity extends Entity
{
    use EntityIdTrait;

    protected string $ordoOrderId;
    protected string $supplierId;
    protected ?string $supplierNumber = null;
    protected ?string $supplierName = null;
    protected string $number;
    protected string $status;
    protected ?bool $partial = false;
    protected ?\DateTimeInterface $deliveryDate = null;
    protected ?string $interfaceName = null;
    protected ?string $transport = null;
    protected ?string $resultMessage = null;
    /** @var list<string>|null */
    protected ?array $lineItemIds = null;
    /** @var array<string, mixed>|null */
    protected ?array $payload = null;
    /** @var list<array<string, mixed>>|null */
    protected ?array $cancellations = null;
    protected ?\DateTimeInterface $sentAt = null;
    protected ?\DateTimeInterface $confirmedAt = null;
    protected ?\DateTimeInterface $confirmedDeliveryDate = null;
    protected ?string $supplierReference = null;
    protected ?string $userName = null;
    protected ?OrdoOrderEntity $ordoOrder = null;
    protected ?OrdoPositionCollection $positions = null;

    public function getOrdoOrderId(): string { return $this->ordoOrderId; }
    public function getSupplierId(): string { return $this->supplierId; }
    public function getSupplierNumber(): ?string { return $this->supplierNumber; }
    public function getSupplierName(): ?string { return $this->supplierName; }
    public function getNumber(): string { return $this->number; }
    public function getStatus(): string { return $this->status; }
    public function isPartial(): bool { return (bool) $this->partial; }
    public function getDeliveryDate(): ?\DateTimeInterface { return $this->deliveryDate; }
    public function getInterfaceName(): ?string { return $this->interfaceName; }
    public function getTransport(): ?string { return $this->transport; }
    public function getResultMessage(): ?string { return $this->resultMessage; }
    /** @return list<string> */
    public function getLineItemIds(): array { return $this->lineItemIds ?? []; }
    /** @return array<string, mixed>|null */
    public function getPayload(): ?array { return $this->payload; }
    /** @return list<array<string, mixed>> */
    public function getCancellations(): array { return $this->cancellations ?? []; }
    /** @return list<string> stornierte Bestellpositions-IDs */
    public function getCancelledLineItemIds(): array
    {
        return array_values(array_unique(array_merge(...array_map(
            static fn (array $c): array => array_values((array) ($c['lineItemIds'] ?? [])),
            $this->getCancellations(),
        ) ?: [[]])));
    }
    public function getSentAt(): ?\DateTimeInterface { return $this->sentAt; }
    public function getConfirmedAt(): ?\DateTimeInterface { return $this->confirmedAt; }
    public function getConfirmedDeliveryDate(): ?\DateTimeInterface { return $this->confirmedDeliveryDate; }
    public function getSupplierReference(): ?string { return $this->supplierReference; }
    public function getUserName(): ?string { return $this->userName; }
    public function getOrdoOrder(): ?OrdoOrderEntity { return $this->ordoOrder; }
    public function getPositions(): ?OrdoPositionCollection { return $this->positions; }
}
