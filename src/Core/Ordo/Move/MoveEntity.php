<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Move;

use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

/** Verschiebung als Datensatz (Vertrag 1.52, 5.34.4). */
class MoveEntity extends Entity
{
    use EntityIdTrait;

    protected string $batchId;

    protected string $level = 'position';

    /** ab 1.53.7: `move` bzw. `fetch` */
    protected ?string $kind = null;

    protected string $ordoOrderId;

    protected ?string $orderId = null;

    protected ?string $positionId = null;

    protected ?string $fromWorkspaceId = null;

    protected ?string $fromWorkspaceName = null;

    protected ?string $fromStationId = null;

    protected ?string $fromStationName = null;

    protected ?string $toWorkspaceId = null;

    protected ?string $toWorkspaceName = null;

    protected ?string $toStationId = null;

    protected ?string $toStationName = null;

    protected ?string $reasonId = null;

    protected ?string $reasonLabel = null;

    protected ?string $text = null;

    protected ?string $userId = null;

    protected ?string $userName = null;

    protected string $state = 'open';

    protected ?array $execution = null;

    protected ?string $undoOfMoveId = null;

    protected ?string $returnOfMoveId = null;

    protected ?\DateTimeInterface $startedAt = null;

    protected ?\DateTimeInterface $closedAt = null;

    public function getBatchId(): string { return $this->batchId; }
    public function getLevel(): string { return $this->level; }
    public function getKind(): string { return $this->kind ?? 'move'; }
    public function getOrdoOrderId(): string { return $this->ordoOrderId; }
    public function getOrderId(): ?string { return $this->orderId; }
    public function getPositionId(): ?string { return $this->positionId; }
    public function getFromWorkspaceId(): ?string { return $this->fromWorkspaceId; }
    public function getFromWorkspaceName(): ?string { return $this->fromWorkspaceName; }
    public function getFromStationId(): ?string { return $this->fromStationId; }
    public function getFromStationName(): ?string { return $this->fromStationName; }
    public function getToWorkspaceId(): ?string { return $this->toWorkspaceId; }
    public function getToWorkspaceName(): ?string { return $this->toWorkspaceName; }
    public function getToStationId(): ?string { return $this->toStationId; }
    public function getToStationName(): ?string { return $this->toStationName; }
    public function getReasonId(): ?string { return $this->reasonId; }
    public function getReasonLabel(): ?string { return $this->reasonLabel; }
    public function getText(): ?string { return $this->text; }
    public function getUserId(): ?string { return $this->userId; }
    public function getUserName(): ?string { return $this->userName; }
    public function getState(): string { return $this->state; }
    public function getExecution(): ?array { return $this->execution; }
    public function getUndoOfMoveId(): ?string { return $this->undoOfMoveId; }
    public function getReturnOfMoveId(): ?string { return $this->returnOfMoveId; }
    public function getStartedAt(): ?\DateTimeInterface { return $this->startedAt; }
    public function getClosedAt(): ?\DateTimeInterface { return $this->closedAt; }
}
