<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Freigabe-Tor (KONZEPT E29/E31): nimmt „Rechnung 30 Tage“ aus Pecunia (`ld_pecunia_invoice_30`) in die Einstellung
 * „Zahlarten ohne Zahlungseingang am Tor“ (`LdOrdo.config.gateDeferredPaymentMethods`) auf – eine Rechnungs-Zahlart, deren
 * Druckdaten nicht auf den Zahlungseingang warten sollen.
 *
 * Muster wie 1795001300: ergänzt nur, wenn die Zahlart existiert und die gespeicherte Einstellung noch genau der bisherigen
 * Vorgabe entspricht (die IDs der vorhandenen Zahlarten Rechnung, Lastschrift und Nachnahme, Reihenfolge egal). Eine
 * geänderte oder leer gespeicherte Einstellung bleibt. Fehlt der Eintrag ganz, gilt die Vorgabe nach technischem Namen im
 * Code (ArtworkGate::DEFERRED_DEFAULT, enthält die Zahlart). Ist Pecunia beim Update nicht installiert, passiert nichts;
 * dann ergänzt der Betrieb die Zahlart später selbst (Hilfetext der Einstellung). Pecunia bleibt nur ein String, keine
 * Abhängigkeit. Idempotent: Danach ist die Einstellung nicht mehr die bisherige Vorgabe.
 */
class Migration1795001700GateDeferredInvoice30 extends MigrationStep
{
    public const CONFIG_KEY = 'LdOrdo.config.gateDeferredPaymentMethods';

    /** Vorgabe vor dieser Migration, bewusst als Literal (ArtworkGate::DEFERRED_DEFAULT hat sich geändert). */
    public const OLD_DEFAULT = ['payment_invoicepayment', 'payment_debitpayment', 'payment_cashpayment'];

    /** „Rechnung 30 Tage“ aus Pecunia (nur der technische Name, keine Abhängigkeit). */
    public const INVOICE_30 = 'ld_pecunia_invoice_30';

    public function getCreationTimestamp(): int
    {
        return 1795001700;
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
        $invoice30 = $connection->fetchOne('SELECT LOWER(HEX(`id`)) FROM `payment_method` WHERE `technical_name` = :name', ['name' => self::INVOICE_30]);

        $next = self::withInvoice30($stored, $oldDefault, $invoice30 !== false ? (string) $invoice30 : null);
        if ($next === null) {
            return;
        }

        $connection->update('system_config', [
            'configuration_value' => json_encode(['_value' => $next], \JSON_THROW_ON_ERROR),
            'updated_at' => (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT),
        ], ['id' => $row['id']]);
    }

    /**
     * Neuer Wert der Einstellung oder null (nichts ändern): nur wenn `$stored` genau die bisherige Vorgabe ist (gleiche IDs,
     * Reihenfolge und Groß-/Kleinschreibung egal, nicht leer) und es die Zahlart „Rechnung 30 Tage“ gibt.
     *
     * @param array<mixed>|null $stored     gespeicherte IDs
     * @param list<string>      $oldDefault IDs der vorhandenen Zahlarten Rechnung, Lastschrift und Nachnahme
     *
     * @return list<string>|null
     */
    public static function withInvoice30(?array $stored, array $oldDefault, ?string $invoice30Id): ?array
    {
        if ($stored === null || $invoice30Id === null || $oldDefault === []) {
            return null;
        }
        $normalize = static function (array $ids): array {
            $ids = array_values(array_unique(array_map(static fn ($id): string => strtolower((string) $id), $ids)));
            sort($ids);

            return $ids;
        };
        $current = $normalize($stored);
        if ($current !== $normalize($oldDefault) || \in_array(strtolower($invoice30Id), $current, true)) {
            return null;
        }

        return array_values(array_merge(array_map('strval', $stored), [strtolower($invoice30Id)]));
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
