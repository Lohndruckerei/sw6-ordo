<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Move;

use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

/** Grund einer Verschiebung (Vertrag 1.52, 5.34.3). */
class MoveReasonEntity extends Entity
{
    use EntityIdTrait;

    protected array $label = [];

    protected bool $active = true;

    protected int $position = 0;

    protected ?array $workspaceIds = null;

    public function getLabel(): array { return $this->label; }
    public function isActive(): bool { return $this->active; }
    public function getPosition(): int { return $this->position; }
    public function getWorkspaceIds(): ?array { return $this->workspaceIds; }
}
