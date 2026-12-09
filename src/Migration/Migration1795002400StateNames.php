<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Vertrag 1.13 (Runde 34, Benutzer a): Statusnamen der Ordo-Maschine `ld_ordo_position.state` nach dem gemeinsamen
 * Begriffsverzeichnis (Admin-Design 7.16). Geändert wird je Sprache nur ein Name, der noch genau der alten Vorgabe
 * entspricht; vom Betrieb geänderte Namen bleiben. Technische Schlüssel, Shopwares eigene Status und alte Protokolltexte
 * bleiben unberührt. Idempotent.
 */
class Migration1795002400StateNames extends MigrationStep
{
    public const MACHINE = 'ld_ordo_position.state';

    /** technischer Name => [alte Vorgabe => neuer Name] (Literale: PositionState hat sich geändert) */
    public const RENAME = [
        'released' => ['Freigegeben' => 'Für Produktion frei', 'Released' => 'Released for production'],
        'artwork_rejected' => ['Daten fehlerhaft' => 'Neue Daten nötig', 'Artwork rejected' => 'New files needed'],
        'awaiting_approval' => ['Warten auf Freigabe' => 'Warten auf Kundenfreigabe', 'Awaiting approval' => 'Awaiting customer approval'],
    ];

    public function getCreationTimestamp(): int
    {
        return 1795002400;
    }

    public function update(Connection $connection): void
    {
        foreach (self::RENAME as $state => $names) {
            foreach ($names as $old => $new) {
                $connection->executeStatement(
                    'UPDATE `state_machine_state_translation` t
                     JOIN `state_machine_state` s ON s.`id` = t.`state_machine_state_id`
                     JOIN `state_machine` m ON m.`id` = s.`state_machine_id`
                     SET t.`name` = :new, t.`updated_at` = NOW(3)
                     WHERE m.`technical_name` = :machine AND s.`technical_name` = :state AND BINARY t.`name` = :old',
                    ['new' => $new, 'old' => $old, 'machine' => self::MACHINE, 'state' => $state]
                );
            }
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
