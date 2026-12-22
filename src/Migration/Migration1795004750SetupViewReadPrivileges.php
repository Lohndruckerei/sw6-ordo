<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Core\Ordo\Rights\SetupViewPrivileges;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Befund Umgebung 22.12. (Vertrag 1.50.1, admin-api.md 5.29.2): Rollen, die `ld_ordo.setup_view` bzw. `ld_ordo.setup` schon ohne die
 * Leserechte dahinter haben (Arbeitsplatz-Rollen aus F3), bekommen sie einmal nachgetragen. Neue Fälle deckt
 * SetupViewPrivilegeSubscriber ab.
 */
class Migration1795004750SetupViewReadPrivileges extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795004750;
    }

    public function update(Connection $connection): void
    {
        SetupViewPrivileges::complete($connection);
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
