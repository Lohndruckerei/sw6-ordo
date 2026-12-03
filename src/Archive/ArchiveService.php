<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Archive;

use Doctrine\DBAL\Connection;
use League\Flysystem\FilesystemOperator;
use Lohndruckerei\Ordo\Core\Ordo\Archive\OrdoArchiveFileCollection;
use Lohndruckerei\Ordo\Core\Ordo\Archive\OrdoArchiveFileDefinition;
use Lohndruckerei\Ordo\Event\ArchiveFileEvent;
use Lohndruckerei\Ordo\Event\ArchiveStoredEvent;
use Lohndruckerei\Ordo\Service\OrderFileService;
use Psr\Log\LoggerInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Einliefern ins Ordo Archiv (KONZEPT 8a, Vertrag INTEGRATION „Ordo Archiv (Q21)“) – für Proba und Opus.
 *
 * `store($file, $stream, $ctx)` mit `$file = {orderId, lineItemId, source (proba/opus/ordo), kind (artwork/job_sheet/proof …),
 * version, name, sha256, mimeType}`: kopiert den Inhalt in die Archiv-Ablage, prüft sha256, legt den Eintrag an und gibt
 * die `archiveFileId` zurück. Gleiche Position + Art + sha256 (nicht gelöscht) → vorhandene ID, keine zweite Datei.
 * Dateien werden nur angelegt, nie überschrieben. Fehler → Exception (`\InvalidArgumentException` bei falschen
 * Angaben, `\RuntimeException` bei Prüfsumme oder Ablage). Danach Protokoll `archive_stored` und `ordo.archive.stored`.
 *
 * Lose einbinden: `<argument type="service" id="Lohndruckerei\Ordo\Archive\ArchiveService" on-invalid="null"/>`.
 */
class ArchiveService
{
    private const CHUNK = 1048576;

    /**
     * @param EntityRepository<OrdoArchiveFileCollection> $archiveRepository
     */
    public function __construct(
        private readonly EntityRepository $archiveRepository,
        private readonly Connection $connection,
        private readonly FilesystemOperator $filesystem,
        private readonly OrderFileService $orderFileService,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @param array<string, mixed> $file
     * @param resource             $stream
     */
    public function store(array $file, $stream, Context $context): string
    {
        if (!\is_resource($stream)) {
            throw new \InvalidArgumentException('Archiv: Inhalt fehlt (kein Stream).');
        }
        $file = ArchivePath::normalize($file, OrdoArchiveFileDefinition::SOURCES);

        $existing = $this->findDuplicate($file['lineItemId'], $file['kind'], $file['sha256'], $context);
        if ($existing !== null) {
            return $existing;
        }

        $order = $this->order($file['orderId'], $file['lineItemId']);
        [$temp, $size] = $this->copyAndVerify($stream, $file['sha256']);

        $path = ArchivePath::build($order['year'], $order['number'], $order['position'], $file['version'], $file['name']);
        try {
            if ($this->filesystem->fileExists($path)) {
                $path = ArchivePath::alternative($path, $file['sha256']);
                if ($this->filesystem->fileExists($path)) {
                    throw new \RuntimeException(\sprintf('Archiv: Unter %s liegt schon eine Datei – es wird nichts überschrieben.', $path));
                }
            }
            $this->filesystem->writeStream($path, $temp);
        } finally {
            fclose($temp);
        }

        $id = Uuid::randomHex();
        $userName = $this->orderFileService->userName($context);
        try {
            $context->scope(Context::SYSTEM_SCOPE, function (Context $c) use ($id, $file, $order, $path, $size, $userName): void {
                $this->archiveRepository->create([[
                    'id' => $id,
                    'orderId' => $file['orderId'],
                    'orderNumber' => $order['number'],
                    'orderLineItemId' => $file['lineItemId'],
                    'positionLabel' => $order['label'],
                    'source' => $file['source'],
                    'kind' => $file['kind'],
                    'version' => $file['version'],
                    'fileName' => $file['name'],
                    'path' => $path,
                    'sha256' => $file['sha256'],
                    'size' => $size,
                    'mimeType' => $file['mimeType'],
                    'storedBy' => $userName !== null ? $file['source'] . ' (' . $userName . ')' : $file['source'],
                ]], $c);
            });
        } catch (\Throwable $e) {
            // Datei ist eben erst von hier angelegt und von nichts verwiesen → wieder entfernen
            try {
                $this->filesystem->delete($path);
            } catch (\Throwable) {
                $this->logger->error('Ordo Archiv: verwaiste Datei nach fehlgeschlagenem Eintrag.', ['path' => $path]);
            }
            throw new \RuntimeException('Archiv: Eintrag konnte nicht gespeichert werden: ' . $e->getMessage(), 0, $e);
        }

        if ($order['ordoOrderId'] !== null) {
            $this->orderFileService->log($order['ordoOrderId'], 'archive_stored', $file['name'], [
                'archiveFileId' => $id,
                'kind' => $file['kind'],
                'version' => $file['version'],
                'source' => $file['source'],
                'sha256' => $file['sha256'],
                'size' => $size,
            ], $context, $order['positionId']);
        }

        ArchiveFileEvent::dispatchTo($this->dispatcher, new ArchiveStoredEvent([
            'archiveFileId' => $id,
            'orderId' => $file['orderId'],
            'lineItemId' => $file['lineItemId'],
            'kind' => $file['kind'],
            'version' => $file['version'],
            'name' => $file['name'],
            'source' => $file['source'],
        ], $context));

        return $id;
    }

    /**
     * Inhalt in einen Zwischenspeicher kopieren und dabei sha256 und Größe bilden. Erst wenn die Prüfsumme stimmt, geht
     * etwas in die Archiv-Ablage.
     *
     * @param resource $stream
     *
     * @return array{0: resource, 1: int}
     */
    public static function copyAndVerify($stream, string $sha256): array
    {
        $temp = fopen('php://temp/maxmemory:' . (8 * self::CHUNK), 'w+b');
        if ($temp === false) {
            throw new \RuntimeException('Archiv: Zwischenspeicher nicht verfügbar.');
        }
        $hash = hash_init('sha256');
        $size = 0;
        while (!feof($stream)) {
            $chunk = fread($stream, self::CHUNK);
            if ($chunk === false) {
                fclose($temp);
                throw new \RuntimeException('Archiv: Inhalt konnte nicht gelesen werden.');
            }
            hash_update($hash, $chunk);
            fwrite($temp, $chunk);
            $size += \strlen($chunk);
        }
        $actual = hash_final($hash);
        if (!hash_equals(strtolower($sha256), $actual)) {
            fclose($temp);
            throw new \RuntimeException(\sprintf('Archiv: Prüfsumme stimmt nicht (erwartet %s, erhalten %s) – nichts abgelegt.', strtolower($sha256), $actual));
        }
        rewind($temp);

        return [$temp, $size];
    }

    private function findDuplicate(string $lineItemId, string $kind, string $sha256, Context $context): ?string
    {
        $criteria = (new Criteria())
            ->addFilter(new EqualsFilter('orderLineItemId', $lineItemId))
            ->addFilter(new EqualsFilter('kind', $kind))
            ->addFilter(new EqualsFilter('sha256', $sha256))
            ->addFilter(new EqualsFilter('deletedAt', null))
            ->setLimit(1);

        $id = $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->archiveRepository->searchIds($criteria, $c)->firstId());

        return \is_string($id) ? $id : null;
    }

    /**
     * Bestellung und Position (Live-Version) für Pfad und Schnappschuss; die Position muss zur Bestellung gehören.
     *
     * @return array{number: string, year: int, position: string, label: ?string, ordoOrderId: ?string, positionId: ?string}
     */
    private function order(string $orderId, string $lineItemId): array
    {
        $live = Uuid::fromHexToBytes(Defaults::LIVE_VERSION);
        $order = $this->connection->fetchAssociative(
            'SELECT `order_number`, `order_date_time` FROM `order` WHERE `id` = :id AND `version_id` = :live',
            ['id' => Uuid::fromHexToBytes($orderId), 'live' => $live],
        );
        if ($order === false) {
            throw new \InvalidArgumentException(\sprintf('Archiv: Bestellung %s nicht gefunden.', $orderId));
        }
        $item = $this->connection->fetchAssociative(
            'SELECT `label`, `position`, LOWER(HEX(`order_id`)) AS `order_id` FROM `order_line_item` WHERE `id` = :id AND `version_id` = :live',
            ['id' => Uuid::fromHexToBytes($lineItemId), 'live' => $live],
        );
        if ($item === false || $item['order_id'] !== $orderId) {
            throw new \InvalidArgumentException(\sprintf('Archiv: Position %s gehört nicht zur Bestellung %s.', $lineItemId, $orderId));
        }
        $ordoOrderId = $this->connection->fetchOne('SELECT LOWER(HEX(`id`)) FROM `ld_ordo_order` WHERE `order_id` = :id LIMIT 1', ['id' => Uuid::fromHexToBytes($orderId)]);
        $positionId = $this->connection->fetchOne('SELECT LOWER(HEX(`id`)) FROM `ld_ordo_position` WHERE `order_line_item_id` = :id LIMIT 1', ['id' => Uuid::fromHexToBytes($lineItemId)]);

        return [
            'number' => (string) ($order['order_number'] ?? $orderId),
            'year' => (int) (new \DateTimeImmutable((string) ($order['order_date_time'] ?? 'now')))->format('Y'),
            'position' => $item['position'] !== null ? (string) $item['position'] : substr($lineItemId, 0, 8),
            'label' => $item['label'] !== null ? mb_substr((string) $item['label'], 0, 255) : null,
            'ordoOrderId' => \is_string($ordoOrderId) ? $ordoOrderId : null,
            'positionId' => \is_string($positionId) ? $positionId : null,
        ];
    }
}
