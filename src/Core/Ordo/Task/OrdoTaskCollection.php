<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Task;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<OrdoTaskEntity>
 */
class OrdoTaskCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return OrdoTaskEntity::class;
    }
}
