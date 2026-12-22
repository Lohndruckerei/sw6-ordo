<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Rights;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Lohndruckerei\Ordo\Service\OrdoAcl;

/**
 * Befund Umgebung 22.12. (Vertrag 1.50.1, admin-api.md 5.29.2): Leserechte hinter `ld_ordo.setup_view` (und `ld_ordo.setup`).
 * Die Administration trägt sie beim Speichern einer Rolle selbst ein; vergibt Ordo (Arbeitsplätze, Nachlauf beim Plugin-Update),
 * ein anderes Plugin oder ein Skript nur den Schlüssel, ergänzt Ordo sie hier, damit die Einrichtung nicht mit 403 lädt.
 * Jedes Plugin ergänzt die Leserechte seines eigenen Schlüssels (wie Mensura `SetupViewPrivileges`). Nur hinzufügen, nie entfernen.
 */
final class SetupViewPrivileges
{
    public const KEYS = [OrdoAcl::SETUP_VIEW, OrdoAcl::SETUP];

    /** @return list<string> Leserechte wie OrdoAcl::PRIVILEGES[SETUP_VIEW] (= `setup_view` in acl/index.js) */
    public static function privileges(): array
    {
        return array_values(OrdoAcl::PRIVILEGES[OrdoAcl::SETUP_VIEW]);
    }

    /**
     * Fehlende Leserechte einer Rolle; leer, wenn sie keinen der Schlüssel hat oder schon alles da ist.
     *
     * @param list<mixed> $current
     *
     * @return list<string>
     */
    public static function missing(array $current): array
    {
        if (array_intersect(self::KEYS, $current) === []) {
            return [];
        }

        return array_values(array_diff(self::privileges(), $current));
    }

    /**
     * Ergänzt in allen (bzw. den genannten) Rollen mit einem der Schlüssel die fehlenden Leserechte. Schreibt direkt per SQL, damit
     * kein neues `acl_role.written` entsteht. Gibt die Zahl geänderter Rollen zurück.
     *
     * @param list<string>|null $roleIds Hex-IDs; null = alle Rollen
     */
    public static function complete(Connection $connection, ?array $roleIds = null, ?LoggerInterface $logger = null): int
    {
        $sql = 'SELECT LOWER(HEX(`id`)), `privileges` FROM `acl_role` WHERE (JSON_CONTAINS(`privileges`, :view) OR JSON_CONTAINS(`privileges`, :setup))';
        $params = [
            'view' => json_encode(OrdoAcl::SETUP_VIEW, \JSON_THROW_ON_ERROR),
            'setup' => json_encode(OrdoAcl::SETUP, \JSON_THROW_ON_ERROR),
        ];
        $types = [];
        if ($roleIds !== null) {
            $roleIds = array_values(array_filter($roleIds, static fn (string $id): bool => preg_match('/^[0-9a-f]{32}$/i', $id) === 1));
            if ($roleIds === []) {
                return 0;
            }
            $sql .= ' AND `id` IN (:ids)';
            $params['ids'] = array_map(static fn (string $id): string => (string) hex2bin($id), $roleIds);
            $types['ids'] = ArrayParameterType::BINARY;
        }

        $changed = 0;
        foreach ($connection->fetchAllKeyValue($sql, $params, $types) as $id => $json) {
            // 1.50.3 (5.29.2 Punkt 7): Fehler je Rolle; eine kaputte Rolle hält die anderen nicht auf
            try {
                $current = json_decode((string) $json, true, 512, \JSON_THROW_ON_ERROR);
                if (!\is_array($current)) {
                    continue;
                }
                $missing = self::missing(array_values($current));
                if ($missing === []) {
                    continue;
                }
                $connection->executeStatement(
                    'UPDATE `acl_role` SET `privileges` = :privileges, `updated_at` = NOW(3) WHERE `id` = :id',
                    ['privileges' => json_encode([...array_values($current), ...$missing], \JSON_THROW_ON_ERROR), 'id' => hex2bin((string) $id)],
                );
                ++$changed;
            } catch (\Throwable $e) {
                $logger?->error('Ordo: Leserechte zu ld_ordo.setup_view für eine Rolle nicht ergänzt: ' . $e->getMessage(), ['roleId' => (string) $id]);
            }
        }

        return $changed;
    }
}
