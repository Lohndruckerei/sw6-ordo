<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Trägt den Belegtyp der Zahlungsaufforderung in die mitgelieferten Ordo-Flows ein (F26, Vertrag 1.8, 5.5): Aktion „E-Mail
 * senden“ von „Ordo: Zahlungserinnerung an den Kunden“ und „Ordo: Zahlungsinformation an den Kunden“ bekommt
 * `documentTypeIds` – nur bei unverändertem Flow (PaymentRequestRules::flowConfig). Genutzt von Migration 1795001900 und,
 * falls Pecunia erst später installiert wird, vom PaymentRequestService beim Erzeugen. Den Flow-Payload baut danach der
 * Aufrufer neu (Migration: `flow.indexer`, Laufzeit: FlowPayloadUpdater).
 */
final class PaymentRequestFlows
{
    /** Feste IDs wie Migration1795001400PaymentReminder::reminderFlowId()/infoFlowId(). */
    public const FLOW_KEYS = ['ld_ordo.flow.payment_reminder', 'ld_ordo.flow.payment_info'];

    /** @return list<string> Flow-IDs (hex) */
    public static function flowIds(): array
    {
        return array_map(static fn (string $key): string => Uuid::fromStringToHex($key), self::FLOW_KEYS);
    }

    /** ID (hex) des Belegtyps oder null, wenn Pecunia ihn (noch) nicht angelegt hat. */
    public static function documentTypeId(Connection $connection): ?string
    {
        $id = $connection->fetchOne('SELECT LOWER(HEX(`id`)) FROM `document_type` WHERE `technical_name` = :name', ['name' => PaymentRequestRules::DOCUMENT_TYPE]);

        return \is_string($id) && $id !== '' ? $id : null;
    }

    /**
     * @return list<string> geänderte Flow-IDs (hex)
     */
    public static function attach(Connection $connection, string $documentTypeId): array
    {
        $changed = [];
        foreach (self::flowIds() as $flowId) {
            $sequences = $connection->fetchAllAssociative(
                'SELECT `id`, `action_name`, `config` FROM `flow_sequence` WHERE `flow_id` = :flow',
                ['flow' => Uuid::fromHexToBytes($flowId)]
            );
            $config = PaymentRequestRules::flowConfig($sequences, $documentTypeId);
            if ($config === null) {
                continue;
            }
            $connection->update('flow_sequence', [
                'config' => json_encode($config, \JSON_THROW_ON_ERROR),
                'updated_at' => (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.v'),
            ], ['id' => $sequences[0]['id']]);
            $changed[] = $flowId;
        }

        return $changed;
    }
}
