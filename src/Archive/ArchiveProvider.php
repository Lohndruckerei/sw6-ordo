<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Archive;

use Doctrine\DBAL\Connection;
use League\Flysystem\FilesystemOperator;
use Lohndruckerei\Ordo\Core\Ordo\Archive\OrdoArchiveFileCollection;
use Lohndruckerei\Ordo\Core\Ordo\Archive\OrdoArchiveFileEntity;
use Lohndruckerei\Ordo\Service\OrderFileService;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Sorting\FieldSorting;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Lesen aus dem Ordo Archiv (Vertrag INTEGRATION „Ordo Archiv (Q21)“) – für Opus (Produktion), Proba (erneutes Senden)
 * und die Akte.
 *
 * - `forLineItem($lineItemId, $ctx)` / `forOrder($orderId, $ctx)` → Liste
 *   `{id, name, kind, version, sha256, size, source, createdAt, mimeType, lineItemId, deletedAt}` (älteste zuerst);
 *   gelöschte Einträge bleiben mit `deletedAt` in der Liste.
 * - `stream($archiveFileId, $ctx)` → Stream zum Lesen; `null`, wenn der Eintrag fehlt oder die Datei nach der
 *   Aufbewahrungsregel gelöscht ist. Fehlt die Datei trotz Eintrag in der Ablage → `\RuntimeException`.
 * Jeder Abruf (stream, Download) zählt mit und steht im Auftragsprotokoll (`archive_read`).
 *
 * Lose einbinden: `<argument type="service" id="Lohndruckerei\Ordo\Archive\ArchiveProvider" on-invalid="null"/>`.
 */
class ArchiveProvider
{
    /**
     * @param EntityRepository<OrdoArchiveFileCollection> $archiveRepository
     */
    public function __construct(
        private readonly EntityRepository $archiveRepository,
        private readonly Connection $connection,
        private readonly FilesystemOperator $filesystem,
        private readonly OrderFileService $orderFileService,
    ) {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function forLineItem(string $lineItemId, Context $context): array
    {
        return $this->list('orderLineItemId', $lineItemId, $context);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function forOrder(string $orderId, Context $context): array
    {
        return $this->list('orderId', $orderId, $context);
    }

    /**
     * @return resource|null
     */
    public function stream(string $archiveFileId, Context $context)
    {
        return $this->open($archiveFileId, 'stream', $context)[1] ?? null;
    }

    /**
     * Eintrag und Stream für den Download in der Administration; protokolliert wie `stream`.
     *
     * @return array{0: OrdoArchiveFileEntity, 1: resource}|null
     */
    public function download(string $archiveFileId, Context $context): ?array
    {
        return $this->open($archiveFileId, 'download', $context);
    }

    public function get(string $archiveFileId, Context $context): ?OrdoArchiveFileEntity
    {
        if (!Uuid::isValid($archiveFileId)) {
            return null;
        }
        $entity = $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->archiveRepository->search(new Criteria([strtolower($archiveFileId)]), $c)->first());

        return $entity instanceof OrdoArchiveFileEntity ? $entity : null;
    }

    /**
     * @return array<string, mixed>
     */
    public static function toArray(OrdoArchiveFileEntity $file): array
    {
        return [
            'id' => $file->getId(),
            'name' => $file->getFileName(),
            'kind' => $file->getKind(),
            'version' => $file->getVersion(),
            'sha256' => $file->getSha256(),
            'size' => $file->getSize(),
            'source' => $file->getSource(),
            'createdAt' => $file->getCreatedAt()?->format(\DATE_ATOM),
            'mimeType' => $file->getMimeType(),
            'lineItemId' => $file->getOrderLineItemId(),
            'positionLabel' => $file->getPositionLabel(),
            'accessCount' => $file->getAccessCount(),
            'deletedAt' => $file->getDeletedAt()?->format(\DATE_ATOM),
            'deletion' => $file->getDeletion(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function list(string $field, string $id, Context $context): array
    {
        if (!Uuid::isValid($id)) {
            return [];
        }
        $criteria = (new Criteria())
            ->addFilter(new EqualsFilter($field, strtolower($id)))
            ->addSorting(new FieldSorting('createdAt', FieldSorting::ASCENDING))
            ->addSorting(new FieldSorting('version', FieldSorting::ASCENDING));
        $files = $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->archiveRepository->search($criteria, $c)->getEntities());

        return array_values(array_map(self::toArray(...), $files->getElements()));
    }

    /**
     * @return array{0: OrdoArchiveFileEntity, 1: resource}|null
     */
    private function open(string $archiveFileId, string $how, Context $context): ?array
    {
        $file = $this->get($archiveFileId, $context);
        if ($file === null || $file->getDeletedAt() !== null) {
            return null;
        }
        if (!$this->filesystem->fileExists($file->getPath())) {
            throw new \RuntimeException(\sprintf('Archiv: Datei „%s“ fehlt in der Ablage (%s).', $file->getFileName(), $file->getPath()));
        }
        $stream = $this->filesystem->readStream($file->getPath());

        $this->connection->executeStatement(
            'UPDATE `ld_ordo_archive_file` SET `access_count` = `access_count` + 1, `last_accessed_at` = NOW(3) WHERE `id` = :id',
            ['id' => Uuid::fromHexToBytes($file->getId())],
        );
        $ordoOrderId = $this->connection->fetchOne('SELECT LOWER(HEX(`id`)) FROM `ld_ordo_order` WHERE `order_id` = :id LIMIT 1', ['id' => Uuid::fromHexToBytes($file->getOrderId())]);
        if (\is_string($ordoOrderId)) {
            $positionId = $this->connection->fetchOne('SELECT LOWER(HEX(`id`)) FROM `ld_ordo_position` WHERE `order_line_item_id` = :id LIMIT 1', ['id' => Uuid::fromHexToBytes($file->getOrderLineItemId())]);
            $this->orderFileService->log($ordoOrderId, 'archive_read', $file->getFileName(), [
                'archiveFileId' => $file->getId(),
                'kind' => $file->getKind(),
                'version' => $file->getVersion(),
                'how' => $how,
            ], $context, \is_string($positionId) ? $positionId : null);
        }

        return [$file, $stream];
    }
}
