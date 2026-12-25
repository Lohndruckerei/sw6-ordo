<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Move;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/** @extends EntityCollection<MoveRuleEntity> */
class MoveRuleCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return MoveRuleEntity::class;
    }
}
