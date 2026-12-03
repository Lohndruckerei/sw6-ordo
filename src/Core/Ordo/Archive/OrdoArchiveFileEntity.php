<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Archive;

use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityIdTrait;

class OrdoArchiveFileEntity extends Entity
{
    use EntityIdTrait;

    protected string $orderId;
    protected ?string $orderNumber = null;
    protected string $orderLineItemId;
    protected ?string $positionLabel = null;
    protected string $source;
    protected string $kind;
    protected int $version = 1;
    protected string $fileName;
    protected string $path;
    protected string $sha256;
    protected int $size = 0;
    protected ?string $mimeType = null;
    protected ?string $storedBy = null;
    protected int $accessCount = 0;
    protected ?\DateTimeInterface $lastAccessedAt = null;
    protected ?\DateTimeInterface $deletedAt = null;
    protected ?array $deletion = null;

    public function getOrderId(): string { return $this->orderId; }
    public function setOrderId(string $orderId): void { $this->orderId = $orderId; }
    public function getOrderNumber(): ?string { return $this->orderNumber; }
    public function setOrderNumber(?string $orderNumber): void { $this->orderNumber = $orderNumber; }
    public function getOrderLineItemId(): string { return $this->orderLineItemId; }
    public function setOrderLineItemId(string $orderLineItemId): void { $this->orderLineItemId = $orderLineItemId; }
    public function getPositionLabel(): ?string { return $this->positionLabel; }
    public function setPositionLabel(?string $positionLabel): void { $this->positionLabel = $positionLabel; }
    public function getSource(): string { return $this->source; }
    public function setSource(string $source): void { $this->source = $source; }
    public function getKind(): string { return $this->kind; }
    public function setKind(string $kind): void { $this->kind = $kind; }
    public function getVersion(): int { return $this->version; }
    public function setVersion(int $version): void { $this->version = $version; }
    public function getFileName(): string { return $this->fileName; }
    public function setFileName(string $fileName): void { $this->fileName = $fileName; }
    public function getPath(): string { return $this->path; }
    public function setPath(string $path): void { $this->path = $path; }
    public function getSha256(): string { return $this->sha256; }
    public function setSha256(string $sha256): void { $this->sha256 = $sha256; }
    public function getSize(): int { return $this->size; }
    public function setSize(int $size): void { $this->size = $size; }
    public function getMimeType(): ?string { return $this->mimeType; }
    public function setMimeType(?string $mimeType): void { $this->mimeType = $mimeType; }
    public function getStoredBy(): ?string { return $this->storedBy; }
    public function setStoredBy(?string $storedBy): void { $this->storedBy = $storedBy; }
    public function getAccessCount(): int { return $this->accessCount; }
    public function setAccessCount(int $accessCount): void { $this->accessCount = $accessCount; }
    public function getLastAccessedAt(): ?\DateTimeInterface { return $this->lastAccessedAt; }
    public function setLastAccessedAt(?\DateTimeInterface $lastAccessedAt): void { $this->lastAccessedAt = $lastAccessedAt; }
    public function getDeletedAt(): ?\DateTimeInterface { return $this->deletedAt; }
    public function setDeletedAt(?\DateTimeInterface $deletedAt): void { $this->deletedAt = $deletedAt; }
    /** @return array<string, mixed>|null */
    public function getDeletion(): ?array { return $this->deletion; }
    /** @param array<string, mixed>|null $deletion */
    public function setDeletion(?array $deletion): void { $this->deletion = $deletion; }
}
