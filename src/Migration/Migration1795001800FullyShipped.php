<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * F25 a (Vertrag 1.7): „Versendet“ heißt jetzt „Komplett versendet“ / „Fully shipped“ – am Status `shipped` der Ordo-Maschine
 * `ld_ordo_position.state` (state_machine_state_translation) und am Stand `shipping_shipped` des Statuskatalogs
 * (ld_ordo_stage_translation). Geändert wird je Sprache nur ein Name, der noch genau der alten Vorgabe entspricht
 * („Versendet“ bzw. „Shipped“); vom Betrieb geänderte Namen bleiben. Shopwares eigene Status `shipped` (Lieferung) und alte
 * Protokolltexte bleiben unberührt. Idempotent.
 */
class Migration1795001800FullyShipped extends MigrationStep
{
    public const MACHINE = 'ld_ordo_position.state';
    public const STATE = 'shipped';
    public const STAGE = 'shipping_shipped';

    /** alte Vorgabe => neuer Name (Literale: PositionState und StageCatalog haben sich geändert) */
    public const RENAME = ['Versendet' => 'Komplett versendet', 'Shipped' => 'Fully shipped'];

    public function getCreationTimestamp(): int
    {
        return 1795001800;
    }

    public function update(Connection $connection): void
    {
        foreach (self::RENAME as $old => $new) {
            $connection->executeStatement(
                'UPDATE `state_machine_state_translation` t
                 JOIN `state_machine_state` s ON s.`id` = t.`state_machine_state_id`
                 JOIN `state_machine` m ON m.`id` = s.`state_machine_id`
                 SET t.`name` = :new, t.`updated_at` = NOW(3)
                 WHERE m.`technical_name` = :machine AND s.`technical_name` = :state AND BINARY t.`name` = :old',
                ['new' => $new, 'old' => $old, 'machine' => self::MACHINE, 'state' => self::STATE]
            );
            $connection->executeStatement(
                'UPDATE `ld_ordo_stage_translation` t
                 JOIN `ld_ordo_stage` s ON s.`id` = t.`ld_ordo_stage_id`
                 SET t.`name` = :new, t.`updated_at` = NOW(3)
                 WHERE s.`technical_name` = :stage AND BINARY t.`name` = :old',
                ['new' => $new, 'old' => $old, 'stage' => self::STAGE]
            );
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
