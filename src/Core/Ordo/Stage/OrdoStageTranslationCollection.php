<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Stage;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<OrdoStageTranslationEntity>
 */
class OrdoStageTranslationCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return OrdoStageTranslationEntity::class;
    }
}
