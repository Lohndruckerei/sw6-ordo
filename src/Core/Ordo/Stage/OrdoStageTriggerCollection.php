<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Stage;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<OrdoStageTriggerEntity>
 */
class OrdoStageTriggerCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return OrdoStageTriggerEntity::class;
    }
}
