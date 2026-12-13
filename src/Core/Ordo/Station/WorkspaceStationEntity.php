<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Station;

use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class WorkspaceStationEntity extends Entity
{
    use EntityIdTrait;

    protected string $workspaceId;

    protected string $stationId;

    protected int $position = 0;

    protected ?WorkspaceEntity $workspace = null;

    protected ?StationEntity $station = null;

    public function getWorkspaceId(): string { return $this->workspaceId; }
    public function getStationId(): string { return $this->stationId; }
    public function getPosition(): int { return $this->position; }
    public function getWorkspace(): ?WorkspaceEntity { return $this->workspace; }
    public function getStation(): ?StationEntity { return $this->station; }
}
