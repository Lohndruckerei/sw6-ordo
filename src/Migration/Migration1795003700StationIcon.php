<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Welle 1 O15: Der Hilfetext der Stations-Einrichtung schlug das Symbol „regular-print“ vor, das es im Meteor-Satz nicht gibt
 * (Konsolenfehler auf fast jeder Seite). Gespeicherte Stationen und Arbeitsplätze bekommen „regular-printer“.
 */
class Migration1795003700StationIcon extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795003700;
    }

    public function update(Connection $connection): void
    {
        foreach (['ld_ordo_station', 'ld_ordo_workspace'] as $table) {
            if ($connection->fetchOne('SHOW TABLES LIKE ?', [$table]) === false) {
                continue;
            }
            $connection->executeStatement('UPDATE `' . $table . '` SET `icon` = :new WHERE `icon` = :old', ['new' => 'regular-printer', 'old' => 'regular-print']);
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
