<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Service\OrdoAcl;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Rollenvorschlag „Ordo – Chef“: Zahlungstor (`ld_ordo.payment_release`, Vertrag 5.3 „Chef und Kundenservice“).
 * `OrdoAcl::ROLES` enthält es; einer Rolle, die vor dem Zahlungstor angelegt wurde, fehlte es (LD-DEV, 2026-12-09).
 * Nur die Rolle mit genau diesem Namen; trägt nur ein, was fehlt (zweimal ausführbar).
 */
class Migration1795002310ChefPaymentRelease extends MigrationStep
{
    public const ROLE = 'Ordo – Chef';

    public function getCreationTimestamp(): int
    {
        return 1795002310;
    }

    public function update(Connection $connection): void
    {
        $privilege = OrdoAcl::PAYMENT_RELEASE;
        $connection->executeStatement(
            'UPDATE `acl_role` SET `privileges` = JSON_ARRAY_APPEND(`privileges`, \'$\', :privilege)
             WHERE `name` = :name AND `deleted_at` IS NULL AND NOT JSON_CONTAINS(`privileges`, :quoted)',
            ['privilege' => $privilege, 'name' => self::ROLE, 'quoted' => json_encode($privilege, \JSON_THROW_ON_ERROR)]
        );
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
