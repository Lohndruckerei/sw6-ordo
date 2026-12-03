<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Archive;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use League\Flysystem\FilesystemOperator;
use Lohndruckerei\Ordo\Core\Ordo\Archive\OrdoArchiveFileCollection;
use Lohndruckerei\Ordo\Core\Ordo\Order\OrdoOrderCollection;
use Lohndruckerei\Ordo\Event\ArchiveDeletedEvent;
use Lohndruckerei\Ordo\Event\ArchiveFileEvent;
use Lohndruckerei\Ordo\Service\OrderFileService;
use Lohndruckerei\Ordo\Service\PositionState;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Aufbewahrungs- und Löschregel des Ordo Archivs (KONZEPT 8a, Benutzer 2026-11-30: frei einstellbar).
 *
 * - Dauer in Monaten ab Abschluss des Auftrags (`ld_ordo_order.completedAt` = alle Positionen versendet, geliefert oder
 *   storniert). Gesamt (`archiveRetentionMonths`) und je Art überschreibbar; 0 = unbegrenzt, leer bei einer Art = wie gesamt.
 * - Ausnahme je Auftrag: „nicht löschen“ (`archiveKeep`).
 * - Vorschau `due()`: was beim nächsten Lauf fällig ist. Löschlauf `run()` (geplante Aufgabe, nur wenn
 *   `archiveDeletionActive` an ist): löscht die Datei, der Eintrag bleibt mit `deletedAt`/`deletion` als Nachweis;
 *   je Auftrag ein Eintrag `archive_deleted` im Protokoll und je Datei `ordo.archive.deleted`.
 */
class ArchiveRetention
{
    public const CONFIG_PREFIX = 'LdOrdo.config.';
    public const CONFIG_MONTHS = 'archiveRetentionMonths';
    public const CONFIG_ACTIVE = 'archiveDeletionActive';
    public const CONFIG_OTHER = 'archiveRetentionOther';

    /** Art (OrdoArchiveFileDefinition::KIND_*) => Einstellung (leer = wie gesamt). Weitere Arten über `archiveRetentionOther` („art=Monate“ je Zeile). */
    public const CONFIG_KINDS = [
        'artwork' => 'archiveRetentionArtwork',
        'job_sheet' => 'archiveRetentionJobSheet',
        'proof' => 'archiveRetentionProof',
    ];

    public const DELETED_BY = 'Automatik (Löschlauf Ordo Archiv)';

    /**
     * @param EntityRepository<OrdoArchiveFileCollection> $archiveRepository
     * @param EntityRepository<OrdoOrderCollection>       $ordoOrderRepository
     */
    public function __construct(
        private readonly EntityRepository $archiveRepository,
        private readonly EntityRepository $ordoOrderRepository,
        private readonly Connection $connection,
        private readonly FilesystemOperator $filesystem,
        private readonly SystemConfigService $systemConfig,
        private readonly OrderFileService $orderFileService,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Regeln aus den Einstellungen: Monate je Art, `null` = unbegrenzt.
     *
     * @param array<string, mixed> $config Werte ohne Präfix (wie in config.xml)
     *
     * @return array{default: ?int, kinds: array<string, ?int>}
     */
    public static function rules(array $config): array
    {
        $months = static function (mixed $value): ?int {
            if (\is_string($value) && trim($value) !== '' && ctype_digit(trim($value))) {
                $value = (int) trim($value);
            }

            return \is_int($value) && $value > 0 ? $value : null;
        };
        $isSet = static fn (mixed $value): bool => $value !== null && !(\is_string($value) && trim($value) === '');

        $rules = ['default' => $months($config[self::CONFIG_MONTHS] ?? null), 'kinds' => []];
        foreach (preg_split('/\R/', (string) ($config[self::CONFIG_OTHER] ?? '')) ?: [] as $line) {
            if (preg_match('/^\s*([a-z][a-z0-9_]{0,31})\s*[=:]\s*(\d+)\s*$/', strtolower($line), $m)) {
                $rules['kinds'][$m[1]] = $months($m[2]);
            }
        }
        foreach (self::CONFIG_KINDS as $kind => $key) {
            if ($isSet($config[$key] ?? null)) {
                $rules['kinds'][$kind] = $months($config[$key]);
            }
        }

        return $rules;
    }

    /**
     * @param array{default: ?int, kinds: array<string, ?int>} $rules
     */
    public static function months(string $kind, array $rules): ?int
    {
        return \array_key_exists($kind, $rules['kinds']) ? $rules['kinds'][$kind] : $rules['default'];
    }

    public static function dueAt(?\DateTimeInterface $completedAt, ?int $months): ?\DateTimeImmutable
    {
        if ($completedAt === null || $months === null) {
            return null;
        }

        return \DateTimeImmutable::createFromInterface($completedAt)->modify(\sprintf('+%d months', $months));
    }

    public static function ruleText(string $kind, ?int $months): string
    {
        return $months === null ? \sprintf('%s: unbegrenzt', $kind) : \sprintf('%s: %d Monate ab Abschluss', $kind, $months);
    }

    /**
     * @return array{default: ?int, kinds: array<string, ?int>}
     */
    public function currentRules(): array
    {
        $config = [];
        foreach ([self::CONFIG_MONTHS, self::CONFIG_OTHER, ...array_values(self::CONFIG_KINDS)] as $key) {
            $config[$key] = $this->systemConfig->get(self::CONFIG_PREFIX . $key);
        }

        return self::rules($config);
    }

    public function isActive(): bool
    {
        return $this->systemConfig->getBool(self::CONFIG_PREFIX . self::CONFIG_ACTIVE);
    }

    /**
     * Was beim nächsten Lauf fällig ist (auch wenn der Löschlauf aus ist): Datei nicht gelöscht, Auftrag abgeschlossen
     * und nicht ausgenommen, Frist der Art abgelaufen.
     *
     * @return array{active: bool, rules: array{default: ?int, kinds: array<string, ?int>}, count: int, size: int, files: list<array<string, mixed>>}
     */
    public function due(?\DateTimeInterface $now = null, int $limit = 500): array
    {
        $now = $now !== null ? \DateTimeImmutable::createFromInterface($now) : new \DateTimeImmutable();
        $rules = $this->currentRules();
        $files = [];
        $count = 0;
        $size = 0;
        foreach ($this->candidates() as $row) {
            $months = self::months((string) $row['kind'], $rules);
            $dueAt = self::dueAt(new \DateTimeImmutable((string) $row['completed_at']), $months);
            if ($dueAt === null || $dueAt > $now) {
                continue;
            }
            ++$count;
            $size += (int) $row['size'];
            if (\count($files) < $limit) {
                $files[] = [
                    'id' => $row['id'],
                    'orderId' => $row['order_id'],
                    'ordoOrderId' => $row['ordo_order_id'],
                    'orderNumber' => $row['order_number'],
                    'lineItemId' => $row['line_item_id'],
                    'positionLabel' => $row['position_label'],
                    'name' => $row['file_name'],
                    'kind' => $row['kind'],
                    'version' => (int) $row['version'],
                    'size' => (int) $row['size'],
                    'source' => $row['source'],
                    'path' => $row['path'],
                    'completedAt' => (new \DateTimeImmutable((string) $row['completed_at']))->format(\DATE_ATOM),
                    'dueAt' => $dueAt->format(\DATE_ATOM),
                    'months' => $months,
                    'rule' => self::ruleText((string) $row['kind'], $months),
                ];
            }
        }

        return ['active' => $this->isActive(), 'rules' => $rules, 'count' => $count, 'size' => $size, 'files' => $files];
    }

    /**
     * Löschlauf. Ohne `archiveDeletionActive` (oder mit `$dryRun`) wird nur gezählt.
     *
     * @return array{active: bool, dryRun: bool, due: int, deleted: int, failed: int, files: list<array<string, mixed>>}
     */
    public function run(Context $context, bool $dryRun = false, ?\DateTimeInterface $now = null): array
    {
        $active = $this->isActive();
        $due = $this->due($now, \PHP_INT_MAX);
        $result = ['active' => $active, 'dryRun' => $dryRun, 'due' => $due['count'], 'deleted' => 0, 'failed' => 0, 'files' => $due['files']];
        if (!$active || $dryRun || $due['count'] === 0) {
            return $result;
        }

        $runAt = (new \DateTimeImmutable())->format(\DATE_ATOM);
        $byOrder = [];
        foreach ($due['files'] as $file) {
            try {
                $missing = !$this->filesystem->fileExists($file['path']);
                if (!$missing) {
                    $this->filesystem->delete($file['path']);
                }
                $deletion = [
                    'rule' => $file['rule'],
                    'months' => $file['months'],
                    'completedAt' => $file['completedAt'],
                    'dueAt' => $file['dueAt'],
                    'deletedBy' => self::DELETED_BY,
                    'runAt' => $runAt,
                    'missing' => $missing,
                ];
                $context->scope(Context::SYSTEM_SCOPE, function (Context $c) use ($file, $deletion): void {
                    $this->archiveRepository->update([[
                        'id' => $file['id'],
                        'deletedAt' => new \DateTimeImmutable(),
                        'deletion' => $deletion,
                    ]], $c);
                });
            } catch (\Throwable $e) {
                ++$result['failed'];
                $this->logger->error('Ordo Archiv: Datei konnte nicht gelöscht werden.', ['archiveFileId' => $file['id'], 'path' => $file['path'], 'exception' => $e]);
                continue;
            }
            ++$result['deleted'];
            $byOrder[$file['ordoOrderId']][] = ['archiveFileId' => $file['id'], 'name' => $file['name'], 'kind' => $file['kind'], 'version' => $file['version'], 'rule' => $file['rule'], 'missing' => $deletion['missing']];

            ArchiveFileEvent::dispatchTo($this->dispatcher, new ArchiveDeletedEvent([
                'archiveFileId' => $file['id'],
                'orderId' => $file['orderId'],
                'lineItemId' => $file['lineItemId'],
                'kind' => $file['kind'],
                'version' => $file['version'],
                'name' => $file['name'],
                'source' => $file['source'],
                'rule' => $file['rule'],
            ], $context));
        }

        foreach ($byOrder as $ordoOrderId => $files) {
            $this->orderFileService->log((string) $ordoOrderId, 'archive_deleted', \sprintf('%d Datei(en) nach Aufbewahrungsregel gelöscht', \count($files)), [
                'count' => \count($files),
                'files' => $files,
                'runAt' => $runAt,
                'deletedBy' => self::DELETED_BY,
            ], $context);
        }

        return $result;
    }

    /**
     * „Nicht löschen“ je Auftrag setzen oder aufheben (protokolliert).
     */
    public function setKeep(string $ordoOrderId, bool $keep, ?string $reason, Context $context): void
    {
        $reason = $reason !== null && trim($reason) !== '' ? mb_substr(trim($reason), 0, 500) : null;
        $context->scope(Context::SYSTEM_SCOPE, function (Context $c) use ($ordoOrderId, $keep, $reason): void {
            $this->ordoOrderRepository->update([[
                'id' => $ordoOrderId,
                'archiveKeep' => $keep,
                'archiveKeepReason' => $keep ? $reason : null,
            ]], $c);
        });
        $this->orderFileService->log($ordoOrderId, $keep ? 'archive_keep_on' : 'archive_keep_off', $reason, null, $context);
    }

    /**
     * Abschluss der Akte nachführen (nach jedem Statuswechsel): alle Positionen versendet, geliefert oder storniert →
     * `completedAt` (bleibt beim ersten Abschluss stehen), sonst leer (wieder offen → Frist beginnt später neu).
     * Gibt zurück, ob der Auftrag jetzt abgeschlossen ist.
     */
    public function updateCompletion(string $ordoOrderId): bool
    {
        if (!Uuid::isValid($ordoOrderId)) {
            return false;
        }
        $row = $this->connection->fetchAssociative(
            'SELECT COUNT(*) AS `total`, SUM(s.`technical_name` IN (:finished)) AS `finished`
             FROM `ld_ordo_position` p LEFT JOIN `state_machine_state` s ON s.`id` = p.`state_id`
             WHERE p.`ordo_order_id` = :id',
            ['id' => Uuid::fromHexToBytes($ordoOrderId), 'finished' => PositionState::FINISHED],
            ['finished' => ArrayParameterType::STRING],
        );
        $complete = self::isComplete((int) ($row['total'] ?? 0), (int) ($row['finished'] ?? 0));
        $this->connection->executeStatement(
            $complete
                ? 'UPDATE `ld_ordo_order` SET `completed_at` = COALESCE(`completed_at`, NOW(3)) WHERE `id` = :id'
                : 'UPDATE `ld_ordo_order` SET `completed_at` = NULL WHERE `id` = :id',
            ['id' => Uuid::fromHexToBytes($ordoOrderId)],
        );

        return $complete;
    }

    public static function isComplete(int $total, int $finished): bool
    {
        return $total > 0 && $finished === $total;
    }

    /**
     * Nicht gelöschte Dateien abgeschlossener, nicht ausgenommener Aufträge (Abschluss noch einmal gegen die Positionen
     * geprüft, falls später Positionen dazukamen).
     *
     * @return iterable<array<string, mixed>>
     */
    private function candidates(): iterable
    {
        return $this->connection->iterateAssociative(
            'SELECT LOWER(HEX(f.`id`)) AS `id`, LOWER(HEX(f.`order_id`)) AS `order_id`, LOWER(HEX(f.`order_line_item_id`)) AS `line_item_id`,
                    f.`order_number`, f.`position_label`, f.`file_name`, f.`kind`, f.`version`, f.`size`, f.`source`, f.`path`,
                    o.`completed_at`, LOWER(HEX(o.`id`)) AS `ordo_order_id`
             FROM `ld_ordo_archive_file` f
             INNER JOIN `ld_ordo_order` o ON o.`order_id` = f.`order_id`
             WHERE f.`deleted_at` IS NULL AND o.`completed_at` IS NOT NULL AND o.`archive_keep` = 0
               AND NOT EXISTS (
                   SELECT 1 FROM `ld_ordo_position` p LEFT JOIN `state_machine_state` s ON s.`id` = p.`state_id`
                   WHERE p.`ordo_order_id` = o.`id` AND (s.`technical_name` IS NULL OR s.`technical_name` NOT IN (:finished))
               )
             ORDER BY o.`completed_at`, f.`created_at`',
            ['finished' => PositionState::FINISHED],
            ['finished' => ArrayParameterType::STRING],
        );
    }
}
