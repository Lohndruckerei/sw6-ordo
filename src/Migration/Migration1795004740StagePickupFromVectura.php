<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * U-2 (Vertrag 1.49, admin-api.md 5.32): Opus bündelt keine Sendungen mehr. Im Statuskatalog hängt „Abholbereit“ jetzt an Vecturas
 * `ld_vectura.pickup.ready` statt an `opus.shipment.pickup_ready`; der Auslöser `opus.step.collect_waiting` entfällt und der Stand
 * „Wartet auf andere Positionen“ wird abgeschaltet (bleibt für alte Protokolle lesbar). Eigene Auslöser bleiben, wie sie sind.
 */
class Migration1795004740StagePickupFromVectura extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795004740;
    }

    public function update(Connection $connection): void
    {
        $now = (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        $connection->executeStatement(
            'UPDATE `ld_ordo_stage_trigger` SET `event_name` = :new, `updated_at` = :now WHERE `event_name` = :old',
            ['new' => 'ld_vectura.pickup.ready', 'old' => 'opus.shipment.pickup_ready', 'now' => $now],
        );
        $connection->executeStatement('DELETE FROM `ld_ordo_stage_trigger` WHERE `event_name` = :old', ['old' => 'opus.step.collect_waiting']);
        $connection->executeStatement(
            'UPDATE `ld_ordo_stage` SET `active` = 0, `updated_at` = :now WHERE `technical_name` = :name',
            ['name' => 'shipping_collect_waiting', 'now' => $now],
        );
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
