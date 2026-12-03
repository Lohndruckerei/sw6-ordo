<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Stage;

use Shopware\Core\Framework\DataAbstractionLayer\TranslationEntity;

class OrdoStageTranslationEntity extends TranslationEntity
{
    protected string $ldOrdoStageId;

    protected ?string $name = null;

    protected ?string $customerText = null;

    public function getLdOrdoStageId(): string
    {
        return $this->ldOrdoStageId;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function getCustomerText(): ?string
    {
        return $this->customerText;
    }
}
