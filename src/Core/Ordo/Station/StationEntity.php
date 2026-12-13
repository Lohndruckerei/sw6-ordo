<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Station;

use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class StationEntity extends Entity
{
    use EntityIdTrait;

    protected string $typeKey;

    protected string $plugin;

    protected string $name;

    protected ?string $shortName = null;

    protected ?string $icon = null;

    protected ?string $color = null;

    protected string $kind;

    /** @var array<string, mixed>|null */
    protected ?array $config = null;

    protected bool $active = true;

    protected bool $hidden = false;

    protected bool $hideWhenEmpty = false;

    protected int $position = 0;

    protected ?WorkspaceStationCollection $workspaceStations = null;

    public function getTypeKey(): string { return $this->typeKey; }
    public function getPlugin(): string { return $this->plugin; }
    public function getName(): string { return $this->name; }
    public function getShortName(): ?string { return $this->shortName; }
    public function getIcon(): ?string { return $this->icon; }
    public function getColor(): ?string { return $this->color; }
    public function getKind(): string { return $this->kind; }
    /** @return array<string, mixed> */
    public function getConfig(): array { return $this->config ?? []; }
    public function isActive(): bool { return $this->active; }
    public function isHidden(): bool { return $this->hidden; }
    public function isHideWhenEmpty(): bool { return $this->hideWhenEmpty; }
    public function getPosition(): int { return $this->position; }
    public function getWorkspaceStations(): ?WorkspaceStationCollection { return $this->workspaceStations; }
}
