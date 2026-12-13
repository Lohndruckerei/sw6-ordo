<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Station;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/** @extends EntityCollection<StationEntity> */
class StationCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return StationEntity::class;
    }
}
