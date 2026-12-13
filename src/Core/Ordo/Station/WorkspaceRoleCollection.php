<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Station;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/** @extends EntityCollection<WorkspaceRoleEntity> */
class WorkspaceRoleCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return WorkspaceRoleEntity::class;
    }
}
