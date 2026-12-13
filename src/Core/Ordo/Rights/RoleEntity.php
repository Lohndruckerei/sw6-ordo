<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Rights;

use Shopware\Core\Framework\Api\Acl\Role\AclRoleEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class RoleEntity extends Entity
{
    use EntityIdTrait;

    protected string $aclRoleId;

    protected bool $manual = false;

    protected bool $createdByOrdo = false;

    protected ?array $autoPrivileges = null;

    protected ?array $autoKeys = null;

    protected ?\DateTimeInterface $appliedAt = null;

    protected ?string $appliedByUserId = null;

    protected ?AclRoleEntity $aclRole = null;

    public function getAclRoleId(): string { return $this->aclRoleId; }
    public function isManual(): bool { return $this->manual; }
    public function isCreatedByOrdo(): bool { return $this->createdByOrdo; }
    public function getAutoPrivileges(): ?array { return $this->autoPrivileges; }
    public function getAutoKeys(): ?array { return $this->autoKeys; }
    public function getAppliedAt(): ?\DateTimeInterface { return $this->appliedAt; }
    public function getAppliedByUserId(): ?string { return $this->appliedByUserId; }
    public function getAclRole(): ?AclRoleEntity { return $this->aclRole; }
}
