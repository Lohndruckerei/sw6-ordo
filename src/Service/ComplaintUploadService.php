<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Doctrine\DBAL\Connection;
use League\Flysystem\FilesystemOperator;
use Lohndruckerei\Ordo\Migration\Migration1795002100Complaint;
use Shopware\Core\Content\Media\MediaService;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Fotos und Dateien zur Reklamation (Vertrag admin-api.md 1.10, 5.7.4): Upload in Stücken wie Proba – anmelden →
 * Stücke (0-basiert, beliebige Reihenfolge, wiederholbar) → abschließen (Prüfung am Inhalt, Shopware-Medium, privat,
 * Ordner „Ordo Reklamationen“). Ein Upload gehört dem Benutzer bzw. Kunden, der ihn angemeldet hat; fremde verhalten sich
 * wie nicht vorhanden. Nicht verwendete Uploads löscht `cleanup()` nach 24 h.
 *
 * Fehler: \OutOfBoundsException (404), \LengthException (413), \UnexpectedValueException (415),
 * \InvalidArgumentException (400), \DomainException (409).
 */
class ComplaintUploadService
{
    public const STATE_UPLOADING = 'uploading';
    public const STATE_DONE = 'done';
    public const STATE_USED = 'used';
    private const DIR = 'ld-ordo/complaint-upload/';

    public function __construct(
        private readonly Connection $connection,
        private readonly FilesystemOperator $privateFilesystem,
        private readonly MediaService $mediaService,
        private readonly EntityRepository $mediaRepository,
    ) {
    }

    /** Besitzer eines Mitarbeiter-Uploads. */
    public static function staffOwner(Context $context): string
    {
        $source = $context->getSource();

        return 'staff:' . ($source instanceof AdminApiSource ? (string) $source->getUserId() : 'system');
    }

    /**
     * Besitzer eines Kunden-Uploads (Partnerportal: alle Kunden des Firmenkontos, Storefront: der angemeldete Kunde).
     *
     * @param list<string> $customerIds
     */
    public static function customerOwner(array $customerIds): string
    {
        $ids = array_values(array_unique(array_map('strtolower', $customerIds)));
        sort($ids);

        return 'customer:' . md5(implode(',', $ids));
    }

    /**
     * @param array<string, mixed> $payload {fileName, size, mimeType?}
     *
     * @return array{uploadId: string, chunkSize: int, chunks: int}
     */
    public function start(array $payload, string $owner): array
    {
        $plan = ComplaintRules::uploadPlan($payload['fileName'] ?? null, $payload['size'] ?? null);
        $id = Uuid::randomHex();
        $now = new \DateTimeImmutable();
        $this->connection->insert('ld_ordo_complaint_upload', [
            'id' => Uuid::fromHexToBytes($id),
            'owner' => $owner,
            'file_name' => $plan['fileName'],
            'size' => $plan['size'],
            'chunk_count' => $plan['chunks'],
            'state' => self::STATE_UPLOADING,
            'mime_type' => \is_string($payload['mimeType'] ?? null) ? mb_substr($payload['mimeType'], 0, 64) : null,
            'expires_at' => $now->modify('+' . ComplaintRules::UPLOAD_HOURS . ' hours')->format(Defaults::STORAGE_DATE_TIME_FORMAT),
            'created_at' => $now->format(Defaults::STORAGE_DATE_TIME_FORMAT),
        ]);

        return ['uploadId' => $id, 'chunkSize' => ComplaintRules::CHUNK_SIZE, 'chunks' => $plan['chunks']];
    }

    /**
     * @param resource $body Rohdaten des Stücks
     *
     * @return array{received: int, missing: list<int>}
     */
    public function chunk(string $uploadId, int $index, $body, string $owner): array
    {
        $upload = $this->load($uploadId, $owner);
        if ($upload['state'] !== self::STATE_UPLOADING) {
            throw new \DomainException('Upload ist schon abgeschlossen.');
        }
        $count = (int) $upload['chunk_count'];
        if ($index < 0 || $index >= $count) {
            throw new \InvalidArgumentException('Stück außerhalb des Bereichs.');
        }
        $expected = $index === $count - 1 ? (int) $upload['size'] - ComplaintRules::CHUNK_SIZE * ($count - 1) : ComplaintRules::CHUNK_SIZE;
        $temp = fopen('php://temp/maxmemory:' . (6 * 1024 * 1024), 'w+b');
        if ($temp === false) {
            throw new \RuntimeException('Temporärer Speicher nicht verfügbar');
        }
        try {
            $length = stream_copy_to_stream($body, $temp, $expected + 1);
            if ($length !== $expected) {
                throw new \InvalidArgumentException(\sprintf('Stück %d: %d Bytes erwartet, %d erhalten.', $index, $expected, (int) $length));
            }
            rewind($temp);
            $this->privateFilesystem->writeStream(self::DIR . $uploadId . '/chunk-' . $index, $temp);
        } finally {
            fclose($temp);
        }
        $missing = $this->missing($uploadId, $count);

        return ['received' => $count - \count($missing), 'missing' => $missing];
    }

    /**
     * Zusammensetzen, am Inhalt prüfen, als privates Shopware-Medium speichern. Wiederholbar.
     *
     * @return array{uploadId: string, fileName: string, size: int, mimeType: string}
     */
    public function complete(string $uploadId, string $owner, Context $context): array
    {
        $upload = $this->load($uploadId, $owner);
        if ($upload['state'] === self::STATE_UPLOADING) {
            $count = (int) $upload['chunk_count'];
            if ($this->missing($uploadId, $count) !== []) {
                throw new \InvalidArgumentException('Es fehlen noch Stücke.');
            }
            $blob = '';
            for ($i = 0; $i < $count; ++$i) {
                $blob .= $this->privateFilesystem->read(self::DIR . $uploadId . '/chunk-' . $i);
            }
            $type = ComplaintRules::fileType(substr($blob, 0, 16));
            if ($type === null) {
                $this->discard($uploadId);
                $this->connection->delete('ld_ordo_complaint_upload', ['id' => Uuid::fromHexToBytes($uploadId)]);
                throw new \UnexpectedValueException('Erlaubt sind JPG, PNG, HEIC/HEIF und PDF (am Inhalt geprüft).');
            }
            $mime = ComplaintRules::MIME[$type];
            $base = pathinfo((string) $upload['file_name'], \PATHINFO_FILENAME);
            $mediaId = $context->scope(Context::SYSTEM_SCOPE, fn (Context $c): string => $this->mediaService->saveFile(
                $blob,
                $type,
                $mime,
                mb_substr($base !== '' ? $base : 'datei', 0, 180) . '_' . substr($uploadId, 0, 8),
                $c,
                Migration1795002100Complaint::MEDIA_FOLDER_ENTITY,
                null,
                true,
            ));
            unset($blob);
            $this->discard($uploadId);
            $this->connection->update('ld_ordo_complaint_upload', [
                'state' => self::STATE_DONE,
                'file_type' => $type,
                'mime_type' => $mime,
                'media_id' => Uuid::fromHexToBytes($mediaId),
                'updated_at' => (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT),
            ], ['id' => Uuid::fromHexToBytes($uploadId)]);
            $upload = $this->load($uploadId, $owner);
        }

        return ['uploadId' => $uploadId, 'fileName' => (string) $upload['file_name'], 'size' => (int) $upload['size'], 'mimeType' => (string) $upload['mime_type']];
    }

    /**
     * Abgeschlossene, noch nicht verwendete Uploads für eine Reklamation (Reihenfolge wie angegeben).
     *
     * @param list<mixed> $uploadIds
     *
     * @return list<array{uploadId: string, mediaId: string, fileName: string, mimeType: string, size: int}>
     */
    public function claimable(array $uploadIds, string $owner): array
    {
        $result = [];
        $seen = [];
        foreach (array_values($uploadIds) as $n => $id) {
            $id = \is_string($id) ? strtolower($id) : '';
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            try {
                $upload = $this->load($id, $owner);
            } catch (\OutOfBoundsException) {
                throw new ComplaintInputException('Upload unbekannt: ' . $id, ComplaintInputException::UPLOAD_UNKNOWN, "uploadIds.$n");
            }
            if ($upload['state'] !== self::STATE_DONE || $upload['media_id'] === null) {
                throw new ComplaintInputException('Upload nicht abgeschlossen bzw. schon verwendet: ' . $id, ComplaintInputException::UPLOAD_UNKNOWN, "uploadIds.$n");
            }
            $result[] = [
                'uploadId' => $id,
                'mediaId' => Uuid::fromBytesToHex((string) $upload['media_id']),
                'fileName' => (string) $upload['file_name'],
                'mimeType' => (string) $upload['mime_type'],
                'size' => (int) $upload['size'],
            ];
        }

        return $result;
    }

    /** @param list<string> $uploadIds */
    public function markUsed(array $uploadIds): void
    {
        if ($uploadIds === []) {
            return;
        }
        $this->connection->executeStatement(
            'UPDATE `ld_ordo_complaint_upload` SET `state` = :used, `updated_at` = NOW(3) WHERE `id` IN (:ids)',
            ['used' => self::STATE_USED, 'ids' => Uuid::fromHexToBytesList($uploadIds)],
            ['ids' => \Doctrine\DBAL\ArrayParameterType::BINARY]
        );
    }

    /**
     * Nicht verwendete Uploads nach 24 h löschen (Stücke und ggf. Medium). Gibt die Anzahl zurück.
     */
    public function cleanup(Context $context): int
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT `id`, `media_id` FROM `ld_ordo_complaint_upload` WHERE `state` != :used AND `expires_at` < NOW(3) LIMIT 500',
            ['used' => self::STATE_USED]
        );
        foreach ($rows as $row) {
            $id = Uuid::fromBytesToHex((string) $row['id']);
            $this->discard($id);
            if ($row['media_id'] !== null) {
                $mediaId = Uuid::fromBytesToHex((string) $row['media_id']);
                try {
                    $context->scope(Context::SYSTEM_SCOPE, fn (Context $c) => $this->mediaRepository->delete([['id' => $mediaId]], $c));
                } catch (\Throwable) {
                }
            }
            $this->connection->delete('ld_ordo_complaint_upload', ['id' => $row['id']]);
        }

        return \count($rows);
    }

    /** @return array<string, mixed> */
    private function load(string $uploadId, string $owner): array
    {
        $uploadId = strtolower($uploadId);
        if (!Uuid::isValid($uploadId)) {
            throw new \OutOfBoundsException('Upload nicht gefunden');
        }
        $row = $this->connection->fetchAssociative('SELECT * FROM `ld_ordo_complaint_upload` WHERE `id` = :id', ['id' => Uuid::fromHexToBytes($uploadId)]);
        if ($row === false || $row['owner'] !== $owner) {
            throw new \OutOfBoundsException('Upload nicht gefunden');
        }

        return $row;
    }

    /** @return list<int> */
    private function missing(string $uploadId, int $count): array
    {
        $missing = [];
        for ($i = 0; $i < $count; ++$i) {
            if (!$this->privateFilesystem->fileExists(self::DIR . $uploadId . '/chunk-' . $i)) {
                $missing[] = $i;
            }
        }

        return $missing;
    }

    private function discard(string $uploadId): void
    {
        try {
            $this->privateFilesystem->deleteDirectory(self::DIR . $uploadId);
        } catch (\Throwable) {
        }
    }
}
