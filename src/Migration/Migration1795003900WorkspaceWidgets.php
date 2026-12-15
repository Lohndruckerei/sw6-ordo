<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Vertrag 1.32 (5.20.4, KONZEPT-STATIONEN §11.11): Vorlage der Widget-Startseite je Arbeitsplatz (`home_widgets`, Layout
 * `[{key, size, settings}]`). Leer = „Jetzt zu tun“ und die ★-Widgets der Bereiche des Arbeitsplatzes.
 */
class Migration1795003900WorkspaceWidgets extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795003900;
    }

    public function update(Connection $connection): void
    {
        if ($connection->fetchOne('SHOW TABLES LIKE ?', ['ld_ordo_workspace']) === false) {
            return;
        }
        $exists = $connection->fetchOne("SHOW COLUMNS FROM `ld_ordo_workspace` LIKE 'home_widgets'");
        if ($exists === false) {
            $connection->executeStatement('ALTER TABLE `ld_ordo_workspace` ADD COLUMN `home_widgets` JSON NULL AFTER `home_tiles`,
                ADD CONSTRAINT `json.ld_ordo_workspace.home_widgets` CHECK (JSON_VALID(`home_widgets`))');
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
