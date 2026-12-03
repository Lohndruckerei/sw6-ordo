<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Stage;

use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class OrdoStageEntity extends Entity
{
    use EntityIdTrait;

    protected string $technicalName;

    protected ?string $name = null;

    protected ?string $customerText = null;

    protected string $visibility;

    protected string $area;

    protected int $position = 0;

    protected string $colorKey = 'neutral';

    protected ?string $icon = null;

    protected bool $active = true;

    protected ?OrdoStageTranslationCollection $translations = null;

    protected ?OrdoStageTriggerCollection $triggers = null;

    public function getTechnicalName(): string
    {
        return $this->technicalName;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function getCustomerText(): ?string
    {
        return $this->customerText;
    }

    public function getVisibility(): string
    {
        return $this->visibility;
    }

    public function getArea(): string
    {
        return $this->area;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function getColorKey(): string
    {
        return $this->colorKey;
    }

    public function getIcon(): ?string
    {
        return $this->icon;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function getTranslations(): ?OrdoStageTranslationCollection
    {
        return $this->translations;
    }

    public function getTriggers(): ?OrdoStageTriggerCollection
    {
        return $this->triggers;
    }
}
