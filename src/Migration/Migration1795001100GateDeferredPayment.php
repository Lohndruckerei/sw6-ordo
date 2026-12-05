<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Service\ArtworkGate;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Freigabe-Tor (KONZEPT E29): belegt die Einstellung „Zahlarten ohne Zahlungseingang am Tor“
 * (`LdOrdo.config.gateDeferredPaymentMethods`) mit den IDs der vorhandenen Zahlarten aus ArtworkGate::DEFERRED_DEFAULT
 * (Rechnung, Lastschrift, seit 1795001300 auch Nachnahme) vor, damit die Administration die Vorgabe zeigt. Überschreibt nichts: Ist die Einstellung
 * schon gespeichert (auch leer), bleibt sie. Gibt es keine dieser Zahlarten, schreibt sie nichts; dann gilt die Vorgabe
 * nach technischem Namen im Code.
 */
class Migration1795001100GateDeferredPayment extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795001100;
    }

    public function update(Connection $connection): void
    {
        $key = ArtworkGate::CONFIG_DEFERRED;
        if ($connection->fetchOne('SELECT 1 FROM `system_config` WHERE `configuration_key` = :key AND `sales_channel_id` IS NULL', ['key' => $key]) !== false) {
            return;
        }
        $ids = $connection->fetchFirstColumn(
            'SELECT LOWER(HEX(`id`)) FROM `payment_method` WHERE `technical_name` IN (:names) ORDER BY `technical_name`',
            ['names' => ArtworkGate::DEFERRED_DEFAULT],
            ['names' => ArrayParameterType::STRING]
        );
        if ($ids === []) {
            return;
        }

        $connection->insert('system_config', [
            'id' => Uuid::randomBytes(),
            'configuration_key' => $key,
            'configuration_value' => json_encode(['_value' => array_values(array_map('strval', $ids))], \JSON_THROW_ON_ERROR),
            'sales_channel_id' => null,
            'created_at' => (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT),
        ]);
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
