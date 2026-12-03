<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Archive;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<OrdoArchiveFileEntity>
 */
class OrdoArchiveFileCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return OrdoArchiveFileEntity::class;
    }
}
