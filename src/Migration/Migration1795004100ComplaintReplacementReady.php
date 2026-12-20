<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Vertrag 1.38.2 (Testtag 20.12. R-1): Ersatzteile, deren Opus-Job vor dieser Version fertig wurde, nachträglich als versandbereit
 * markieren (`replacement.readyAt`). Quelle ist Ordos Protokoll `complaint_opus_event` mit `opus.job.finished` und passender `jobId`.
 * Nur offene Ersatzteile (nicht versendet, nicht zurückgenommen); zweimal ausführbar.
 */
class Migration1795004100ComplaintReplacementReady extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795004100;
    }

    public function update(Connection $connection): void
    {
        if ($connection->fetchOne('SHOW TABLES LIKE ?', ['ld_ordo_complaint_position']) === false) {
            return;
        }
        $finished = $connection->fetchAllKeyValue(
            "SELECT LOWER(JSON_UNQUOTE(JSON_EXTRACT(payload, '$.jobId'))), MIN(created_at) FROM ld_ordo_event
             WHERE type = 'complaint_opus_event' AND JSON_UNQUOTE(JSON_EXTRACT(payload, '$.name')) = 'opus.job.finished'
             GROUP BY 1"
        );
        if ($finished === []) {
            return;
        }
        $rows = $connection->fetchAllAssociative('SELECT id, replacement FROM ld_ordo_complaint_position WHERE replacement IS NOT NULL');
        foreach ($rows as $row) {
            $replacement = json_decode((string) $row['replacement'], true);
            if (!\is_array($replacement) || ($replacement['readyAt'] ?? null) !== null || ($replacement['shippedAt'] ?? null) !== null
                || ($replacement['cancelledAt'] ?? null) !== null) {
                continue;
            }
            $at = $finished[strtolower((string) ($replacement['jobId'] ?? ''))] ?? null;
            if ($at === null) {
                continue;
            }
            $replacement['readyAt'] = (new \DateTimeImmutable((string) $at, new \DateTimeZone('UTC')))->format(\DATE_ATOM);
            $connection->update('ld_ordo_complaint_position', [
                'replacement' => json_encode($replacement, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE),
            ], ['id' => $row['id']]);
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
