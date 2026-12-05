<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Freigabe-Tor (KONZEPT E29/E30): nimmt Nachnahme (`payment_cashpayment`) in die Einstellung „Zahlarten ohne
 * Zahlungseingang am Tor“ (`LdOrdo.config.gateDeferredPaymentMethods`) auf – Nachnahme wird erst bei Lieferung bezahlt,
 * mit dem Zahlungstor E30 würden ihre Druckdaten sonst nie geprüft.
 *
 * Ergänzt nur, wenn die gespeicherte Einstellung noch genau der alten Vorgabe aus Migration 1795001100 entspricht (die
 * IDs der vorhandenen Zahlarten Rechnung und Lastschrift, Reihenfolge egal). Hat jemand die Einstellung geändert oder
 * leer gespeichert, bleibt sie. Fehlt der Eintrag ganz, gilt die Vorgabe nach technischem Namen im Code
 * (ArtworkGate::DEFERRED_DEFAULT, enthält Nachnahme). Idempotent: Danach ist die Einstellung nicht mehr die alte Vorgabe.
 */
class Migration1795001300GateDeferredCash extends MigrationStep
{
    public const CONFIG_KEY = 'LdOrdo.config.gateDeferredPaymentMethods';

    /** Vorgabe vor dieser Migration, bewusst als Literal (ArtworkGate::DEFERRED_DEFAULT hat sich geändert). */
    public const OLD_DEFAULT = ['payment_invoicepayment', 'payment_debitpayment'];

    public const CASH = 'payment_cashpayment';

    public function getCreationTimestamp(): int
    {
        return 1795001300;
    }

    public function update(Connection $connection): void
    {
        $row = $connection->fetchAssociative(
            'SELECT `id`, `configuration_value` FROM `system_config` WHERE `configuration_key` = :key AND `sales_channel_id` IS NULL',
            ['key' => self::CONFIG_KEY]
        );
        if ($row === false) {
            return;
        }
        $decoded = json_decode((string) $row['configuration_value'], true);
        $stored = \is_array($decoded) && \is_array($decoded['_value'] ?? null) ? $decoded['_value'] : null;

        $oldDefault = $connection->fetchFirstColumn(
            'SELECT LOWER(HEX(`id`)) FROM `payment_method` WHERE `technical_name` IN (:names)',
            ['names' => self::OLD_DEFAULT],
            ['names' => ArrayParameterType::STRING]
        );
        $cashId = $connection->fetchOne('SELECT LOWER(HEX(`id`)) FROM `payment_method` WHERE `technical_name` = :name', ['name' => self::CASH]);

        $next = self::withCash($stored, $oldDefault, $cashId !== false ? (string) $cashId : null);
        if ($next === null) {
            return;
        }

        $connection->update('system_config', [
            'configuration_value' => json_encode(['_value' => $next], \JSON_THROW_ON_ERROR),
            'updated_at' => (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT),
        ], ['id' => $row['id']]);
    }

    /**
     * Neuer Wert der Einstellung oder null (nichts ändern): nur wenn `$stored` genau die alte Vorgabe ist (gleiche IDs,
     * Reihenfolge und Groß-/Kleinschreibung egal, nicht leer) und es eine Nachnahme-Zahlart gibt.
     *
     * @param array<mixed>|null $stored     gespeicherte IDs
     * @param list<string>      $oldDefault IDs der vorhandenen Zahlarten Rechnung und Lastschrift
     *
     * @return list<string>|null
     */
    public static function withCash(?array $stored, array $oldDefault, ?string $cashId): ?array
    {
        if ($stored === null || $cashId === null || $oldDefault === []) {
            return null;
        }
        $normalize = static function (array $ids): array {
            $ids = array_values(array_unique(array_map(static fn ($id): string => strtolower((string) $id), $ids)));
            sort($ids);

            return $ids;
        };
        $current = $normalize($stored);
        if ($current !== $normalize($oldDefault) || \in_array(strtolower($cashId), $current, true)) {
            return null;
        }

        return array_values(array_merge(array_map('strval', $stored), [strtolower($cashId)]));
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
