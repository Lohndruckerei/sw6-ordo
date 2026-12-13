<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Station;

use Shopware\Core\Framework\Api\Acl\Role\AclRoleEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class WorkspaceRoleEntity extends Entity
{
    use EntityIdTrait;

    protected string $workspaceId;

    protected string $aclRoleId;

    protected string $mode;

    protected ?\DateTimeInterface $validUntil = null;

    protected bool $manual = false;

    protected ?array $levels = null;

    protected ?array $privileges = null;

    protected ?WorkspaceEntity $workspace = null;

    protected ?AclRoleEntity $aclRole = null;

    public function getWorkspaceId(): string { return $this->workspaceId; }
    public function getAclRoleId(): string { return $this->aclRoleId; }
    public function getMode(): string { return $this->mode; }
    public function getValidUntil(): ?\DateTimeInterface { return $this->validUntil; }
    public function isManual(): bool { return $this->manual; }
    public function getLevels(): ?array { return $this->levels; }
    public function getPrivileges(): ?array { return $this->privileges; }
    public function getWorkspace(): ?WorkspaceEntity { return $this->workspace; }
    public function getAclRole(): ?AclRoleEntity { return $this->aclRole; }
}
