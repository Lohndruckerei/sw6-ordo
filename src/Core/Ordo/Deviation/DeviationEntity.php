<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Deviation;

use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

/** Abweichung von der Bestellung (Vertrag 1.53, 5.35.2). */
class DeviationEntity extends Entity
{
    use EntityIdTrait;

    protected string $sourcePlugin = 'opus';

    protected string $jobId;

    protected string $sourceKey;

    protected int $revision = 0;

    protected ?string $lastEventId = null;

    protected string $ordoOrderId;

    protected string $orderId;

    protected ?string $positionId = null;

    protected ?string $lineItemId = null;

    /** @var array<string, string> */
    protected array $label = [];

    /** @var array<string, string> */
    protected array $ordered = [];

    /** @var array<string, string> */
    protected array $changed = [];

    /** @var array<string, mixed>|null */
    protected ?array $reportedBy = null;

    protected ?\DateTimeInterface $reportedAt = null;

    protected string $customerText = '';

    protected bool $textEdited = false;

    protected ?string $decision = null;

    protected ?string $chargeId = null;

    protected string $state = 'open';

    /** @var array<string, mixed>|null */
    protected ?array $decidedBy = null;

    protected ?\DateTimeInterface $decidedAt = null;

    protected ?string $reason = null;

    public function getSourcePlugin(): string { return $this->sourcePlugin; }
    public function getJobId(): string { return $this->jobId; }
    public function getSourceKey(): string { return $this->sourceKey; }
    public function getRevision(): int { return $this->revision; }
    public function getLastEventId(): ?string { return $this->lastEventId; }
    public function getOrdoOrderId(): string { return $this->ordoOrderId; }
    public function getOrderId(): string { return $this->orderId; }
    public function getPositionId(): ?string { return $this->positionId; }
    public function getLineItemId(): ?string { return $this->lineItemId; }
    /** @return array<string, string> */
    public function getLabel(): array { return $this->label; }
    /** @return array<string, string> */
    public function getOrdered(): array { return $this->ordered; }
    /** @return array<string, string> */
    public function getChanged(): array { return $this->changed; }
    /** @return array<string, mixed>|null */
    public function getReportedBy(): ?array { return $this->reportedBy; }
    public function getReportedAt(): ?\DateTimeInterface { return $this->reportedAt; }
    public function getCustomerText(): string { return $this->customerText; }
    public function isTextEdited(): bool { return $this->textEdited; }
    public function getDecision(): ?string { return $this->decision; }
    public function getChargeId(): ?string { return $this->chargeId; }
    public function getState(): string { return $this->state; }
    /** @return array<string, mixed>|null */
    public function getDecidedBy(): ?array { return $this->decidedBy; }
    public function getDecidedAt(): ?\DateTimeInterface { return $this->decidedAt; }
    public function getReason(): ?string { return $this->reason; }
}
