<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Task;

use Lohndruckerei\Ordo\Core\Ordo\Order\OrdoOrderEntity;
use Lohndruckerei\Ordo\Core\Ordo\Position\OrdoPositionEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class OrdoTaskEntity extends Entity
{
    use EntityIdTrait;

    protected string $type;
    protected string $area;
    protected ?string $ordoOrderId = null;
    protected ?string $positionId = null;
    protected string $source;
    protected ?string $sourceRef = null;
    protected string $status;
    protected string $dedupeKey;
    protected ?\DateTimeInterface $snoozedUntil = null;
    protected ?\DateTimeInterface $dueAt = null;
    /** @var array<string, mixed>|null */
    protected ?array $data = null;
    protected ?\DateTimeInterface $doneAt = null;
    protected ?string $doneByUserId = null;
    protected ?string $doneReason = null;
    protected ?string $workspaceId = null;
    protected ?string $assignedUserId = null;
    protected ?string $offerId = null;
    /** @var array<string, mixed>|null ab 1.52 (5.34.4), Runtime */
    protected ?array $moveIn = null;

    /** @var array<string, mixed>|null ab 1.53.7, Runtime */
    protected ?array $moveButton = null;

    /** @var array<string, mixed>|null ab 1.53.7, Runtime */
    protected ?array $returnButton = null;
    protected ?OrdoOrderEntity $ordoOrder = null;
    protected ?OrdoPositionEntity $position = null;

    public function getType(): string { return $this->type; }
    public function setType(string $type): void { $this->type = $type; }
    public function getArea(): string { return $this->area; }
    public function setArea(string $area): void { $this->area = $area; }
    public function getOrdoOrderId(): ?string { return $this->ordoOrderId; }
    public function setOrdoOrderId(?string $ordoOrderId): void { $this->ordoOrderId = $ordoOrderId; }
    public function getPositionId(): ?string { return $this->positionId; }
    public function setPositionId(?string $positionId): void { $this->positionId = $positionId; }
    public function getSource(): string { return $this->source; }
    public function setSource(string $source): void { $this->source = $source; }
    public function getSourceRef(): ?string { return $this->sourceRef; }
    public function setSourceRef(?string $sourceRef): void { $this->sourceRef = $sourceRef; }
    public function getStatus(): string { return $this->status; }
    public function setStatus(string $status): void { $this->status = $status; }
    public function getDedupeKey(): string { return $this->dedupeKey; }
    public function setDedupeKey(string $dedupeKey): void { $this->dedupeKey = $dedupeKey; }
    public function getSnoozedUntil(): ?\DateTimeInterface { return $this->snoozedUntil; }
    public function setSnoozedUntil(?\DateTimeInterface $snoozedUntil): void { $this->snoozedUntil = $snoozedUntil; }
    public function getDueAt(): ?\DateTimeInterface { return $this->dueAt; }
    public function setDueAt(?\DateTimeInterface $dueAt): void { $this->dueAt = $dueAt; }
    /** @return array<string, mixed>|null */
    public function getData(): ?array { return $this->data; }
    /** @param array<string, mixed>|null $data */
    public function setData(?array $data): void { $this->data = $data; }
    public function getDoneAt(): ?\DateTimeInterface { return $this->doneAt; }
    public function setDoneAt(?\DateTimeInterface $doneAt): void { $this->doneAt = $doneAt; }
    public function getDoneByUserId(): ?string { return $this->doneByUserId; }
    public function setDoneByUserId(?string $doneByUserId): void { $this->doneByUserId = $doneByUserId; }
    public function getDoneReason(): ?string { return $this->doneReason; }
    public function setDoneReason(?string $doneReason): void { $this->doneReason = $doneReason; }
    public function getOrdoOrder(): ?OrdoOrderEntity { return $this->ordoOrder; }
    public function setOrdoOrder(?OrdoOrderEntity $ordoOrder): void { $this->ordoOrder = $ordoOrder; }
    public function getPosition(): ?OrdoPositionEntity { return $this->position; }
    public function setPosition(?OrdoPositionEntity $position): void { $this->position = $position; }

    public function getWorkspaceId(): ?string { return $this->workspaceId; }
    public function setWorkspaceId(?string $workspaceId): void { $this->workspaceId = $workspaceId; }
    public function getAssignedUserId(): ?string { return $this->assignedUserId; }
    public function setAssignedUserId(?string $assignedUserId): void { $this->assignedUserId = $assignedUserId; }
    public function getOfferId(): ?string { return $this->offerId; }

    /** @return array<string, mixed>|null */
    public function getMoveIn(): ?array { return $this->moveIn; }

    /** @param array<string, mixed>|null $moveIn */
    public function setMoveIn(?array $moveIn): void { $this->moveIn = $moveIn; }
    /** @return array<string, mixed>|null */
    public function getMoveButton(): ?array { return $this->moveButton; }
    /** @param array<string, mixed>|null $moveButton */
    public function setMoveButton(?array $moveButton): void { $this->moveButton = $moveButton; }
    /** @return array<string, mixed>|null */
    public function getReturnButton(): ?array { return $this->returnButton; }
    /** @param array<string, mixed>|null $returnButton */
    public function setReturnButton(?array $returnButton): void { $this->returnButton = $returnButton; }
    public function setOfferId(?string $offerId): void { $this->offerId = $offerId; }
}
