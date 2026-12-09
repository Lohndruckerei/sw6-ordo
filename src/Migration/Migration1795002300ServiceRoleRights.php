<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Service\OrdoAcl;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Rollenvorschlag „Ordo – Kundenservice“: Zahlungstor (`ld_ordo.payment_release`) und Reklamationen entscheiden
 * (`ld_ordo.complaint_decide`), Entscheidung des Benutzers vom 2026-12-09 zum Testplan (Mitarbeiter-Testphase).
 * Neue Installationen bekommen beides über `OrdoAcl::ROLES`. Hier wird es einer vorhandenen Rolle nachgetragen,
 * die vor diesen Rechten angelegt wurde.
 *
 * Nur die Rolle mit genau diesem Namen; eigene Rollen bleiben unverändert. Beide Schlüssel haben keine
 * eigenen Entity-Rechte (`OrdoAcl::PRIVILEGES`). Trägt nur ein, was fehlt (zweimal ausführbar).
 */
class Migration1795002300ServiceRoleRights extends MigrationStep
{
    public const ROLE = 'Ordo – Kundenservice';
    public const KEYS = [OrdoAcl::PAYMENT_RELEASE, OrdoAcl::COMPLAINT_DECIDE];

    public function getCreationTimestamp(): int
    {
        return 1795002300;
    }

    public function update(Connection $connection): void
    {
        foreach (self::KEYS as $key) {
            foreach ([$key, ...(OrdoAcl::PRIVILEGES[$key] ?? [])] as $privilege) {
                $connection->executeStatement(
                    'UPDATE `acl_role` SET `privileges` = JSON_ARRAY_APPEND(`privileges`, \'$\', :privilege)
                     WHERE `name` = :name AND `deleted_at` IS NULL AND NOT JSON_CONTAINS(`privileges`, :quoted)',
                    ['privilege' => $privilege, 'name' => self::ROLE, 'quoted' => json_encode($privilege, \JSON_THROW_ON_ERROR)]
                );
            }
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
