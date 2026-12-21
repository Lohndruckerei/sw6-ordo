<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Doctrine\DBAL\Connection;
use Shopware\Core\Content\Media\MediaCollection;
use Shopware\Core\Content\Media\MediaEntity;
use Shopware\Core\Content\Media\MediaService;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Versandangaben des Kunden einer Akte (G-26, admin-api.md 5.25): Referenz, Kommission, neutraler Absender und
 * Lieferschein des Kunden. Der Lieferschein ist eine **private** Media (Partnerportal); ausgeliefert wird nur die Media,
 * die an der Bestellung hängt, nie eine frei gewählte ID.
 */
class DispatchNoteService
{
    /**
     * @param EntityRepository<MediaCollection> $mediaRepository
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly EntityRepository $mediaRepository,
        private readonly MediaService $mediaService,
    ) {
    }

    /**
     * @return array<string, mixed>|null `null`, wenn die Akte fehlt
     */
    public function forOrder(string $ordoOrderId, Context $context): ?array
    {
        $loaded = $this->load($ordoOrderId);
        if ($loaded === null) {
            return null;
        }
        $summary = DispatchNoteRules::summarize($loaded['order'], $loaded['items']);
        $mediaId = $summary['deliveryNoteMediaId'];
        unset($summary['deliveryNoteMediaId']);
        $summary['deliveryNote'] = null;
        if ($mediaId !== null) {
            $media = $this->media($mediaId, $context);
            $summary['deliveryNote'] = $media === null ? ['fileName' => null, 'uploadedAt' => null, 'missing' => true] : [
                'fileName' => DispatchNoteRules::fileName($media->getTitle(), $media->getFileName(), $media->getFileExtension()),
                'uploadedAt' => ($media->getUploadedAt() ?? $media->getCreatedAt())?->format(\DATE_ATOM),
                'missing' => false,
            ];
        }
        $summary['empty'] = DispatchNoteRules::isEmpty($summary + ['deliveryNoteMediaId' => $mediaId]);

        return $summary;
    }

    /**
     * @return array{content: string, mimeType: string, fileName: string}|null
     */
    public function deliveryNote(string $ordoOrderId, Context $context): ?array
    {
        $loaded = $this->load($ordoOrderId);
        $mediaId = $loaded !== null ? DispatchNoteRules::summarize($loaded['order'])['deliveryNoteMediaId'] : null;
        $media = $mediaId !== null ? $this->media($mediaId, $context) : null;
        if ($media === null) {
            return null;
        }
        $content = $context->scope(Context::SYSTEM_SCOPE, fn (Context $system): string => $this->mediaService->loadFile($media->getId(), $system));

        return [
            'content' => $content,
            'mimeType' => $media->getMimeType() ?: 'application/octet-stream',
            'fileName' => DispatchNoteRules::fileName($media->getTitle(), $media->getFileName(), $media->getFileExtension()),
        ];
    }

    /**
     * @return array{order: array<string, mixed>, items: array<string, array<string, mixed>>}|null
     */
    private function load(string $ordoOrderId): ?array
    {
        if (!Uuid::isValid($ordoOrderId)) {
            return null;
        }
        $row = $this->connection->fetchAssociative(
            'SELECT o.`id`, o.`custom_fields` FROM `ld_ordo_order` f
             INNER JOIN `order` o ON o.`id` = f.`order_id` AND o.`version_id` = :live
             WHERE f.`id` = :id LIMIT 1',
            ['id' => Uuid::fromHexToBytes(strtolower($ordoOrderId)), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)]
        );
        if ($row === false) {
            return null;
        }
        $items = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`id`)) AS id, `custom_fields` FROM `order_line_item`
             WHERE `order_id` = :order AND `order_version_id` = :live AND `custom_fields` IS NOT NULL',
            ['order' => $row['id'], 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)]
        ) as $item) {
            $items[(string) $item['id']] = self::json($item['custom_fields']);
        }

        return ['order' => self::json($row['custom_fields']), 'items' => $items];
    }

    private function media(string $mediaId, Context $context): ?MediaEntity
    {
        // private Medien blendet Shopware außerhalb der Administration aus; die Bestellung ist über das Recht geprüft
        $media = $context->scope(Context::SYSTEM_SCOPE, fn (Context $system) => $this->mediaRepository->search(new Criteria([$mediaId]), $system)->first());

        return $media instanceof MediaEntity && $media->hasFile() ? $media : null;
    }

    /** @return array<string, mixed> */
    private static function json(mixed $value): array
    {
        $decoded = \is_string($value) ? json_decode($value, true) : null;

        return \is_array($decoded) ? $decoded : [];
    }
}
