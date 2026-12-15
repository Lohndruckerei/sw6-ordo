<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Testtag 15.12.: Nach dem Neuaufbau trug „Druck Mimaki A+B“ wieder „regular-print“ (Checkliste 11.11). Wie 1795003700, für danach
 * angelegte Stationen und Arbeitsplätze; neue Eingaben ersetzt StationService::iconAlias.
 */
class Migration1795004000StationIconAgain extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795004000;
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
