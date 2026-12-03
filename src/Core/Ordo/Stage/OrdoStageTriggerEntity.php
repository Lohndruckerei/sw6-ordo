<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Stage;

use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class OrdoStageTriggerEntity extends Entity
{
    use EntityIdTrait;

    protected string $stageId;

    protected string $eventName;

    protected ?string $matchKey = null;

    protected bool $active = true;

    protected ?OrdoStageEntity $stage = null;

    public function getStageId(): string
    {
        return $this->stageId;
    }

    public function getEventName(): string
    {
        return $this->eventName;
    }

    public function getMatchKey(): ?string
    {
        return $this->matchKey;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function getStage(): ?OrdoStageEntity
    {
        return $this->stage;
    }
}
