<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Position;

use Lohndruckerei\Ordo\Core\Ordo\Order\OrdoOrderEntity;
use Lohndruckerei\Ordo\Core\Ordo\Stage\OrdoStageEntity;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;
use Shopware\Core\System\StateMachine\Aggregation\StateMachineState\StateMachineStateEntity;

class OrdoPositionEntity extends Entity
{
    use EntityIdTrait;

    protected string $ordoOrderId;
    protected string $orderLineItemId;
    protected string $orderLineItemVersionId;
    protected string $stateId;
    protected ?string $target = null;
    protected ?string $supplierId = null;
    protected ?string $holdReason = null;
    protected ?string $assignmentSource = null;
    protected ?string $supplierOrderId = null;
    protected ?OrdoOrderEntity $ordoOrder = null;
    protected ?OrderLineItemEntity $orderLineItem = null;
    protected ?StateMachineStateEntity $stateMachineState = null;
    protected ?string $stageId = null;
    protected ?\DateTimeInterface $stageSetAt = null;
    protected ?string $customerStageId = null;
    protected ?\DateTimeInterface $customerStageSetAt = null;
    protected ?string $stageSource = null;
    protected ?string $customerStageSource = null;
    /** @var array<string, mixed>|null */
    protected ?array $reorder = null;
    protected bool $offPath = false;
    /** @var array<string, mixed>|null */
    protected ?array $offPathInfo = null;
    /** @var array<string, mixed>|null */
    protected ?array $goodsIn = null;
    /** @var array<string, mixed>|null */
    protected ?array $stockCheck = null;

    protected ?string $holdByMoveId = null;

    /** @var array<string, mixed>|null ab 1.53.7, Runtime */
    protected ?array $moveButton = null;

    /** @var array<string, mixed>|null ab 1.53.7, Runtime */
    protected ?array $returnButton = null;

    /** @var array<string, mixed>|null */
    protected ?array $customerFreeze = null;
    protected ?string $supplierReference = null;
    protected ?string $supplierReferenceSource = null;
    protected ?string $positionNumber = null;
    protected ?int $positionIndex = null;
    protected ?OrdoStageEntity $stage = null;
    protected ?OrdoStageEntity $customerStage = null;

    public function getOrdoOrderId(): string { return $this->ordoOrderId; }
    public function setOrdoOrderId(string $ordoOrderId): void { $this->ordoOrderId = $ordoOrderId; }
    public function getOrderLineItemId(): string { return $this->orderLineItemId; }
    public function setOrderLineItemId(string $orderLineItemId): void { $this->orderLineItemId = $orderLineItemId; }
    public function getOrderLineItemVersionId(): string { return $this->orderLineItemVersionId; }
    public function setOrderLineItemVersionId(string $orderLineItemVersionId): void { $this->orderLineItemVersionId = $orderLineItemVersionId; }
    public function getStateId(): string { return $this->stateId; }
    public function setStateId(string $stateId): void { $this->stateId = $stateId; }
    public function getTarget(): ?string { return $this->target; }
    public function setTarget(?string $target): void { $this->target = $target; }
    public function getSupplierId(): ?string { return $this->supplierId; }
    public function setSupplierId(?string $supplierId): void { $this->supplierId = $supplierId; }
    public function getAssignmentSource(): ?string { return $this->assignmentSource; }
    public function setAssignmentSource(?string $assignmentSource): void { $this->assignmentSource = $assignmentSource; }
    public function getSupplierOrderId(): ?string { return $this->supplierOrderId; }
    public function setSupplierOrderId(?string $supplierOrderId): void { $this->supplierOrderId = $supplierOrderId; }
    public function getHoldReason(): ?string { return $this->holdReason; }
    public function setHoldReason(?string $holdReason): void { $this->holdReason = $holdReason; }
    public function getOrdoOrder(): ?OrdoOrderEntity { return $this->ordoOrder; }
    public function setOrdoOrder(?OrdoOrderEntity $ordoOrder): void { $this->ordoOrder = $ordoOrder; }
    public function getOrderLineItem(): ?OrderLineItemEntity { return $this->orderLineItem; }
    public function setOrderLineItem(?OrderLineItemEntity $orderLineItem): void { $this->orderLineItem = $orderLineItem; }
    public function getStateMachineState(): ?StateMachineStateEntity { return $this->stateMachineState; }
    public function setStateMachineState(?StateMachineStateEntity $state): void { $this->stateMachineState = $state; }

    public function getStageId(): ?string { return $this->stageId; }
    public function getStageSetAt(): ?\DateTimeInterface { return $this->stageSetAt; }
    public function getCustomerStageId(): ?string { return $this->customerStageId; }
    public function getCustomerStageSetAt(): ?\DateTimeInterface { return $this->customerStageSetAt; }
    public function getStageSource(): ?string { return $this->stageSource; }
    public function getCustomerStageSource(): ?string { return $this->customerStageSource; }
    /** @return array<string, mixed>|null Kennzeichen „Nachbestellung“ */
    public function getReorder(): ?array { return $this->reorder; }
    /** @param array<string, mixed>|null $reorder */
    public function setReorder(?array $reorder): void { $this->reorder = $reorder; }
    public function getStage(): ?OrdoStageEntity { return $this->stage; }
    public function getCustomerStage(): ?OrdoStageEntity { return $this->customerStage; }
    public function getSupplierReference(): ?string { return $this->supplierReference; }
    public function setSupplierReference(?string $supplierReference): void { $this->supplierReference = $supplierReference; }
    public function getSupplierReferenceSource(): ?string { return $this->supplierReferenceSource; }
    public function setSupplierReferenceSource(?string $supplierReferenceSource): void { $this->supplierReferenceSource = $supplierReferenceSource; }
    /** „269453 - 1“ (F27 a, Laufzeitfeld, PositionNumberSubscriber) */
    public function getPositionNumber(): ?string { return $this->positionNumber; }
    public function setPositionNumber(?string $positionNumber): void { $this->positionNumber = $positionNumber; }
    public function getPositionIndex(): ?int { return $this->positionIndex; }
    public function setPositionIndex(?int $positionIndex): void { $this->positionIndex = $positionIndex; }

    public function getOffPath(): bool { return $this->offPath; }
    public function setOffPath(bool $offPath): void { $this->offPath = $offPath; }
    /** @return array<string, mixed>|null */
    public function getOffPathInfo(): ?array { return $this->offPathInfo; }
    /** @param array<string, mixed>|null $offPathInfo */
    public function setOffPathInfo(?array $offPathInfo): void { $this->offPathInfo = $offPathInfo; }
    /** @return array<string, mixed>|null */
    public function getGoodsIn(): ?array { return $this->goodsIn; }
    /** @param array<string, mixed>|null $goodsIn */
    public function setGoodsIn(?array $goodsIn): void { $this->goodsIn = $goodsIn; }
    /** @return array<string, mixed>|null */
    public function getStockCheck(): ?array { return $this->stockCheck; }
    /** @param array<string, mixed>|null $stockCheck */
    public function setStockCheck(?array $stockCheck): void { $this->stockCheck = $stockCheck; }

    public function getHoldByMoveId(): ?string { return $this->holdByMoveId; }
    /** @return array<string, mixed>|null */
    public function getMoveButton(): ?array { return $this->moveButton; }
    /** @param array<string, mixed>|null $moveButton */
    public function setMoveButton(?array $moveButton): void { $this->moveButton = $moveButton; }
    /** @return array<string, mixed>|null */
    public function getReturnButton(): ?array { return $this->returnButton; }
    /** @param array<string, mixed>|null $returnButton */
    public function setReturnButton(?array $returnButton): void { $this->returnButton = $returnButton; }
    /** @return array<string, mixed>|null */
    public function getCustomerFreeze(): ?array { return $this->customerFreeze; }
}
