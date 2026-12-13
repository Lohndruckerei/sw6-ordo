<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Rights;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/** @extends EntityCollection<RoleEntity> */
class RoleCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return RoleEntity::class;
    }
}
