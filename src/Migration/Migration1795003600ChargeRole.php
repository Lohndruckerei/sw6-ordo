<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Migration;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Service\OrdoAcl;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Runde 36, S6-1 c (Benutzer 14.12.): eigenes Recht „Nachberechnen“ je Benutzer vergeben. Legt die Zusatzrollen aus
 * `OrdoAcl::ADDON_ROLES` an (z. B. „Ordo – Nachberechnen“ mit `ld_ordo.viewer` + `ld_ordo.charge`), wenn der Name fehlt.
 * Bestehende Rollen bleiben unverändert; der Chef behält das Recht.
 */
class Migration1795003600ChargeRole extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1795003600;
    }

    public function update(Connection $connection): void
    {
        $now = (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        foreach (OrdoAcl::ADDON_ROLES as $name => [$description, $keys]) {
            if ($connection->fetchOne('SELECT 1 FROM acl_role WHERE name = ? AND deleted_at IS NULL', [$name]) !== false) {
                continue;
            }
            $connection->insert('acl_role', [
                'id' => Uuid::randomBytes(),
                'name' => $name,
                'description' => $description,
                'privileges' => json_encode(OrdoAcl::expand($keys), \JSON_THROW_ON_ERROR),
                'created_at' => $now,
            ]);
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
