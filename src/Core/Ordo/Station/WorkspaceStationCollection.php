<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Station;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/** @extends EntityCollection<WorkspaceStationEntity> */
class WorkspaceStationCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return WorkspaceStationEntity::class;
    }
}
