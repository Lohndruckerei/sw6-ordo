<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Move;

use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

/** Regel „Von × Nach“ (Vertrag 1.52, 5.34.2). */
class MoveRuleEntity extends Entity
{
    use EntityIdTrait;

    protected string $fromWorkspaceId;

    protected string $toWorkspaceId;

    protected string $scope = 'all';

    protected ?array $stationIds = null;

    protected ?string $updatedBy = null;

    public function getFromWorkspaceId(): string { return $this->fromWorkspaceId; }
    public function getToWorkspaceId(): string { return $this->toWorkspaceId; }
    public function getScope(): string { return $this->scope; }
    public function getStationIds(): ?array { return $this->stationIds; }
    public function getUpdatedBy(): ?string { return $this->updatedBy; }
}
