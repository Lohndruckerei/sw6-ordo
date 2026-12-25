<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Move;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Service\PositionState;
use Psr\Log\LoggerInterface;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Kundenstand einfrieren und wieder freigeben (Vertrag 1.52, admin-api.md 5.34.14): schreibt `ld_ordo_position.customer_freeze` und das
 * Protokoll `customer_freeze_ended`. Nur Datenbank (kein OrderFileService), damit OrderFileService, StageService und MoveService ihn
 * nutzen können; das Protokoll schreibt er selbst in `ld_ordo_event` (Automatik).
 */
class CustomerFreezeService
{
    public const EVENT_ENDED = 'customer_freeze_ended';
    public const EVENT_STARTED = 'customer_freeze_started';

    public function __construct(
        private readonly Connection $connection,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** @return array<string, mixed>|null eingefrorener Stand der Position */
    public function get(string $positionId): ?array
    {
        if (!Uuid::isValid($positionId)) {
            return null;
        }
        try {
            return FreezeRules::decode($this->connection->fetchOne('SELECT `customer_freeze` FROM `ld_ordo_position` WHERE `id` = :id',
                ['id' => Uuid::fromHexToBytes(strtolower($positionId))]));
        } catch (\Throwable $e) {
            $this->logger->warning('Ordo: eingefrorener Kundenstand nicht lesbar', ['positionId' => $positionId, 'exception' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Kundenstand vor der ersten einfrierenden Verschiebung merken; ist schon etwas eingefroren, bleibt es (5.34.14).
     *
     * @return bool true, wenn jetzt eingefroren wurde
     */
    public function freeze(string $positionId, string $moveId, ?string $rankState): bool
    {
        $row = $this->connection->fetchAssociative(
            'SELECT p.`customer_freeze`, s.`technical_name` AS `state`, LOWER(HEX(p.`customer_stage_id`)) AS `customerStageId`,
                    p.`customer_stage_set_at` AS `customerStageSetAt`, p.`created_at` AS `createdAt`, LOWER(HEX(p.`ordo_order_id`)) AS `ordoOrderId`,
                    (SELECT MAX(h.`created_at`) FROM `state_machine_history` h WHERE h.`entity_name` = :entity AND h.`referenced_id` = p.`id`) AS `changedAt`
             FROM `ld_ordo_position` p LEFT JOIN `state_machine_state` s ON s.`id` = p.`state_id` WHERE p.`id` = :id',
            ['id' => Uuid::fromHexToBytes($positionId), 'entity' => PositionState::ENTITY],
        );
        if ($row === false || FreezeRules::decode($row['customer_freeze']) !== null) {
            return false;
        }
        $freeze = FreezeRules::snapshot([
            'state' => $row['state'] !== null ? (string) $row['state'] : null,
            'customerStageId' => $row['customerStageId'] ?: null,
            'customerStageSetAt' => $row['customerStageSetAt'] !== null ? self::atom((string) $row['customerStageSetAt']) : null,
            'changedAt' => self::atom((string) ($row['changedAt'] ?? $row['createdAt'])),
        ], $rankState, $moveId, (new \DateTimeImmutable())->format(\DATE_ATOM));
        $this->connection->executeStatement('UPDATE `ld_ordo_position` SET `customer_freeze` = :freeze, `updated_at` = :now WHERE `id` = :id', [
            'freeze' => json_encode($freeze, \JSON_UNESCAPED_UNICODE), 'id' => Uuid::fromHexToBytes($positionId), 'now' => self::now(),
        ]);
        $this->log((string) $row['ordoOrderId'], $positionId, self::EVENT_STARTED, 'Kunde sieht weiter den Stand vor der Verschiebung', [
            'moveId' => $moveId, 'state' => $freeze['state'], 'customerStageId' => $freeze['customerStageId'],
        ]);

        return true;
    }

    /**
     * Einfrieren beenden (`customerFreeze = null`) und protokollieren; ohne Einfrieren nichts.
     *
     * @param array<string, mixed> $info zusätzlich ins Protokoll (z. B. `eventName`, `to`)
     */
    public function end(string $positionId, string $reason, array $info = []): bool
    {
        try {
            $row = $this->connection->fetchAssociative('SELECT `customer_freeze`, LOWER(HEX(`ordo_order_id`)) AS `ordoOrderId` FROM `ld_ordo_position` WHERE `id` = :id',
                ['id' => Uuid::fromHexToBytes($positionId)]);
            $freeze = $row !== false ? FreezeRules::decode($row['customer_freeze']) : null;
            if ($freeze === null) {
                return false;
            }
            $this->connection->executeStatement('UPDATE `ld_ordo_position` SET `customer_freeze` = NULL, `updated_at` = :now WHERE `id` = :id',
                ['id' => Uuid::fromHexToBytes($positionId), 'now' => self::now()]);
            $this->log((string) $row['ordoOrderId'], $positionId, self::EVENT_ENDED, FreezeRules::END_TEXTS[$reason] ?? $reason, [
                'reason' => $reason, 'moveId' => $freeze['moveId'] ?? null, 'frozenState' => $freeze['state'] ?? null,
            ] + $info);

            return true;
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: Einfrieren des Kundenstands nicht beendet', ['positionId' => $positionId, 'exception' => $e->getMessage()]);

            return false;
        }
    }

    /** @param array<string, mixed> $payload */
    private function log(string $ordoOrderId, string $positionId, string $type, string $message, array $payload): void
    {
        if (!Uuid::isValid($ordoOrderId)) {
            return;
        }
        try {
            $this->connection->insert('ld_ordo_event', [
                'id' => Uuid::randomBytes(),
                'ordo_order_id' => Uuid::fromHexToBytes($ordoOrderId),
                'position_id' => Uuid::fromHexToBytes($positionId),
                'type' => $type,
                'message' => mb_substr($message, 0, 1000),
                'payload' => json_encode($payload, \JSON_UNESCAPED_UNICODE),
                'user_id' => null,
                'created_at' => self::now(),
            ]);
        } catch (\Throwable $e) {
            $this->logger->warning('Ordo: Protokoll zum Einfrieren nicht geschrieben', ['positionId' => $positionId, 'exception' => $e->getMessage()]);
        }
    }

    private static function atom(string $dateTime): string
    {
        return (new \DateTimeImmutable($dateTime, new \DateTimeZone('UTC')))->format(\DATE_ATOM);
    }

    private static function now(): string
    {
        return (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT);
    }
}
