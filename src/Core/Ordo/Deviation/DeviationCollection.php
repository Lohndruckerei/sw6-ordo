<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Deviation;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/** @extends EntityCollection<DeviationEntity> */
class DeviationCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return DeviationEntity::class;
    }
}
