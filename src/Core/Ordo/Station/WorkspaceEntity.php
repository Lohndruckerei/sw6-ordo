<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Station;

use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class WorkspaceEntity extends Entity
{
    use EntityIdTrait;

    protected string $name;

    protected ?string $icon = null;

    protected int $position = 0;

    /** @var array<int, mixed>|null */
    protected ?array $homeTiles = null;

    /** @var array<int, mixed>|null */
    protected ?array $homeWidgets = null;

    protected bool $active = true;

    protected bool $moveToAll = false;

    protected bool $moveDefaultTarget = false;

    protected ?string $fetchScope = null;

    protected ?WorkspaceStationCollection $stations = null;

    protected ?WorkspaceRoleCollection $roles = null;

    public function getName(): string { return $this->name; }
    public function getIcon(): ?string { return $this->icon; }
    public function getPosition(): int { return $this->position; }
    /** @return array<int, mixed> */
    public function getHomeTiles(): array { return $this->homeTiles ?? []; }
    /** @return array<int, mixed>|null */
    public function getHomeWidgets(): ?array { return $this->homeWidgets; }
    public function isActive(): bool { return $this->active; }
    public function isMoveToAll(): bool { return $this->moveToAll; }
    public function isMoveDefaultTarget(): bool { return $this->moveDefaultTarget; }
    public function getFetchScope(): string { return $this->fetchScope ?? 'visited'; }
    public function getStations(): ?WorkspaceStationCollection { return $this->stations; }
    public function getRoles(): ?WorkspaceRoleCollection { return $this->roles; }
}
