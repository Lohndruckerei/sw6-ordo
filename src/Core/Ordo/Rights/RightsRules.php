<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Rights;

/**
 * Regeln der Alltagsrechte (Vertrag 1.23, admin-api.md 5.14), ohne Datenbank und ohne Shopware, damit testbar:
 * - `keys()`: Schlüssel einer Zuweisung (Arbeitsplatz × Modus × Zusatzstufen) aus den Rechten ihrer Stationen;
 * - `isNeverAuto()` / `allowed()`: was Ordo nie automatisch setzt (5.14.1);
 * - `resolve()`: Schlüssel + Entity-Rechte aus der Auflösung der Administration (`expansion`);
 * - `merge()`: neue Rechte einer Rolle = (Rolle − bisher automatisch) ∪ jetzt automatisch.
 */
final class RightsRules
{
    /**
     * Grundrecht jeder verwalteten Rolle mit mindestens einem gültigen Arbeitsplatz (Akte, Seitenleiste). Ab 1.28 auch
     * Shopwares `order.viewer`: Die Akte ist die Shopware-Bestellansicht, ohne das Recht lässt sie sich nicht öffnen (Befund
     * Umgebung 15.12., Buchhaltung).
     */
    public const BASE_KEYS = ['ld_ordo.viewer', 'order.viewer', ...self::SETUP_VIEW_KEYS];

    /**
     * F3 (Vertrag 1.46, 5.29, Admin-Design 7.46, Benutzer 22.12.): Jede Rolle mit Arbeitsplatz darf alle Einrichtungen **ansehen**. Schlüssel
     * eines Plugins, das ihn (noch) nicht kennt, sind wirkungslos. Ändern (`*.setup`, `*.admin`) kommt nie automatisch.
     */
    public const SETUP_VIEW_KEYS = ['ld_ordo.setup_view', 'ld_proba.setup_view', 'ld_opus.setup_view', 'ld_pecunia.setup_view',
        'ld_vectura.setup_view', 'ld_mensura.setup_view', 'ld_supplier.setup_view'];

    /** F3-Nachtrag (1.46.1, 5.29.3): jeder `*.setup_view`, den ein Plugin anbietet (aus der Administration gemeldet), zählt dazu. */
    public const SETUP_VIEW_PATTERN = '/^[a-z0-9_]+\.setup_view$/';

    /** Ab 1.33: Diese Schlüssel bringt Ansehen nie; stattdessen `ld_ordo.viewer` (sonst wird, wer den Chef-Arbeitsplatz ansieht, zum Chef). */
    public const NEVER_VIEW_KEYS = ['ld_ordo.chef'];

    /**
     * 1.50.2 (Fehlerbehebung, Rollentest 22.12.): Sichtbarkeitsrecht je Stationstyp. Die Station steht nur in `stations/mine`,
     * „Als Rolle ansehen“ und im Rechte-Raster, wenn die Person dieses Recht schon hat. Es steht in keiner Ansehen-Liste und wird
     * deshalb über eine Zuweisung „ansehen“ nie vergeben (1.33 bleibt: Ansehen macht nicht zum Chef).
     */
    public const VISIBLE_ONLY_WITH = ['ordo.statistics' => 'ld_ordo.chef'];

    /** Ab 1.33: Eine Rolle mit `ld_ordo.chef` bekommt diese Schlüssel nicht automatisch, sondern den Ersatz (Opus-Stationen nur ansehen). */
    public const CHEF_VIEW_ONLY = ['ld_opus.worker' => 'ld_opus.viewer'];

    /** Ab 1.52 (5.34.9): „Positionen verschieben“ für jede verwaltete Rolle mit mindestens einem Arbeitsplatz zum Bearbeiten. */
    public const MOVE_KEY = 'ld_ordo.move';

    /** Ab 1.52 (5.34.9, Opus 0.31 Punkt A): wer automatisch `ld_opus.worker` bekommt, bekommt auch `ld_opus.route` (nie aus Ansehen). */
    public const OPUS_WORKER = 'ld_opus.worker';
    public const OPUS_ROUTE = 'ld_opus.route';

    /** Ab 1.52: Rolle mit `ld_ordo.chef` bekommt `ld_opus.route_all`, wenn Opus aktiv ist. */
    public const OPUS_ROUTE_ALL = 'ld_opus.route_all';
    public const CHEF = 'ld_ordo.chef';

    /** Ab 1.52: Schlüssel aus der Ableitung, die Ordo beim Plugin-Update in verwaltete Rollen nachträgt (RoleRightsService::grantDerivedKeys). */
    public const DERIVED_KEYS = [self::MOVE_KEY, self::OPUS_ROUTE, self::OPUS_ROUTE_ALL];

    /**
     * Entity-Rechte zu Shopware-Schlüsseln, falls die Administration keine Auflösung mitschickt (Abbild von Shopwares
     * `sw-order/acl` 6.7, nur lesend; `integration:read` fällt über NEVER_ENTITIES ohnehin weg).
     */
    public const SHOPWARE_FALLBACK = [
        'order.viewer' => [
            'order:read', 'order_address:read', 'sales_channel:read', 'sales_channel_domain:read', 'sales_channel_tracking_order:read',
            'order_customer:read', 'salutation:read', 'currency:read', 'document:read', 'media:read', 'order_transaction:read',
            'order_delivery:read', 'order_line_item:read', 'shipping_method:read', 'mail_template_type:read', 'country:read',
            'country_state:read', 'payment_method:read', 'document_type:read', 'tag:read', 'order_tag:read', 'custom_field_set:read',
            'custom_field:read', 'custom_field_set_relation:read', 'state_machine_history:read', 'state_machine:read',
            'state_machine_state:read', 'state_machine_transition:read', 'user:read', 'user_config:read', 'user_config:create',
            'user_config:update', 'customer:read', 'customer_address:read', 'media_default_folder:read',
        ],
    ];

    /**
     * Entities, die Shopwares Bestellansicht mitlädt (Bestellung, Positionen, Kunde, Adressen, Lieferung, Zahlung, Belege).
     * Hängen andere Plugins Zuordnungen an diese Entities (Entity-Erweiterungen, z. B. Mollie `mollie_subscription` an `order`),
     * fragt die Bestellansicht sie mit ab; ohne Leserecht antwortet Shopware mit 403 (Befund Vectura 15.12., Welle 5).
     * Ab 1.30 bekommt jede verwaltete Rolle mit `order.viewer` deshalb das Leserecht auf diese Erweiterungen dazu.
     */
    public const ORDER_VIEW_ENTITIES = [
        'order', 'order_line_item', 'order_customer', 'order_address', 'order_delivery', 'order_delivery_position',
        'order_transaction', 'document', 'customer', 'customer_address', 'currency', 'country', 'country_state', 'salutation',
        'sales_channel', 'payment_method', 'shipping_method',
    ];

    /**
     * Schlüssel, die nie automatisch kommen (zusätzlich zu `*.purchase` und `*.admin`). Pecunias Funktionsrechte vergibt laut
     * Pecunia „Rechte je Funktion 1.0“ nur der Einrichter von Hand; automatisch gibt es dort nur viewer und handover.
     */
    public const NEVER_KEYS = [
        'ld_ordo.setup', 'ld_ordo.payment_release', 'ld_ordo.charge',
        'ld_pecunia.refund', 'ld_pecunia.editor', 'ld_pecunia.setup_flow',
        'ld_pecunia.payment', 'ld_pecunia.dunning', 'ld_pecunia.account', 'ld_pecunia.export', 'ld_pecunia.invoice_check',
    ];

    /** Entities, auf die Ordo nie automatisch ein Recht setzt (Zugänge, Plugins). */
    public const NEVER_ENTITIES = ['user_access_key', 'integration', 'integration_role', 'app', 'plugin'];

    /** Entities, auf die Ordo nur lesend setzt (Benutzer, Rollen, Einstellungen): kein create/update/delete. */
    public const READ_ONLY_ENTITIES = ['acl_role', 'acl_user_role', 'user', 'system_config'];

    /** Rollenschlüssel (`plugin.rolle`) oder Entity-Recht (`entity:aktion`). */
    private const PRIVILEGE = '/^[a-z0-9_]+[.:][a-z0-9_]+$/';

    public static function isNeverAuto(string $privilege): bool
    {
        if (!preg_match(self::PRIVILEGE, $privilege)) {
            return true;
        }
        if (str_contains($privilege, ':')) {
            [$entity, $action] = explode(':', $privilege, 2);

            return \in_array($entity, self::NEVER_ENTITIES, true) || (\in_array($entity, self::READ_ONLY_ENTITIES, true) && $action !== 'read');
        }

        return str_ends_with($privilege, '.purchase') || str_ends_with($privilege, '.admin') || \in_array($privilege, self::NEVER_KEYS, true);
    }

    /**
     * @param iterable<mixed> $privileges
     *
     * @return list<string> ohne „nie automatisch“, ohne Doppelte, sortiert
     */
    public static function allowed(iterable $privileges): array
    {
        $result = [];
        foreach ($privileges as $privilege) {
            $privilege = (string) $privilege;
            if (!self::isNeverAuto($privilege)) {
                $result[$privilege] = true;
            }
        }
        $result = array_keys($result);
        sort($result);

        return $result;
    }

    /**
     * Schlüssel einer Zuweisung. Bearbeiten schließt Ansehen ein; Zusatzstufen nur bei Bearbeiten und nur, wenn eine Station
     * des Arbeitsplatzes sie anbietet.
     *
     * @param list<array{view?: list<string>, edit?: list<string>, levels?: list<array{key: string, privileges?: list<string>}>}> $stationPrivileges
     * @param list<string> $levels
     *
     * @return list<string>
     */
    public static function keys(array $stationPrivileges, string $mode, array $levels = [], array $setupView = []): array
    {
        $keys = [];
        foreach ($stationPrivileges as $privileges) {
            foreach ($privileges['view'] ?? [] as $key) {
                $keys[] = \in_array($key, self::NEVER_VIEW_KEYS, true) ? 'ld_ordo.viewer' : $key;
            }
            if ($mode !== 'edit') {
                continue;
            }
            array_push($keys, ...($privileges['edit'] ?? []));
            foreach ($privileges['levels'] ?? [] as $level) {
                if (\in_array($level['key'], $levels, true)) {
                    array_push($keys, ...($level['privileges'] ?? []));
                }
            }
        }
        if ($keys !== []) {
            array_push($keys, ...self::BASE_KEYS, ...self::setupViewKeys($setupView));
            if ($mode === 'edit') {
                // ab 1.52 (5.34.9): Bearbeiten bringt „Positionen verschieben“; Opus-Bearbeiten zusätzlich „Produktionsweg anpassen“
                $keys[] = self::MOVE_KEY;
                if (\in_array(self::OPUS_WORKER, $keys, true)) {
                    $keys[] = self::OPUS_ROUTE;
                }
            }
        }

        return self::allowed($keys);
    }

    /**
     * 1.50.2: Darf die Person eine Station dieses Typs überhaupt sehen? Nur Typen aus VISIBLE_ONLY_WITH sind eingeschränkt.
     *
     * @param callable(string): bool $allowed
     */
    public static function visible(string $typeKey, callable $allowed): bool
    {
        $privilege = self::VISIBLE_ONLY_WITH[$typeKey] ?? null;

        return $privilege === null || $allowed($privilege);
    }

    /**
     * F3-Nachtrag (1.46.1, 5.29.3): feste Liste SETUP_VIEW_KEYS plus jeder `*.setup_view`, den die Administration als angeboten meldet.
     *
     * @param iterable<mixed> $offered
     *
     * @return list<string>
     */
    public static function setupViewKeys(iterable $offered = []): array
    {
        $keys = self::SETUP_VIEW_KEYS;
        foreach ($offered as $key) {
            if (\is_string($key) && preg_match(self::SETUP_VIEW_PATTERN, $key) === 1) {
                $keys[] = $key;
            }
        }

        return self::allowed($keys);
    }

    /**
     * Ab 1.33: Schlüssel aller Zuweisungen einer Rolle angleichen. Bringt eine Zuweisung `ld_ordo.chef`, ersetzt CHEF_VIEW_ONLY in allen
     * Zuweisungen der Rolle die Fachrechte durch ihre Ansehen-Schlüssel (Chef sieht Opus-Stationen nur an).
     *
     * @param array<array-key, list<string>> $keysByAssignment
     *
     * @return array<array-key, list<string>>
     */
    public static function forRole(array $keysByAssignment, bool $opus = false): array
    {
        $chef = false;
        foreach ($keysByAssignment as $keys) {
            $chef = $chef || \in_array(self::CHEF, $keys, true);
        }
        if (!$chef) {
            return $keysByAssignment;
        }

        // ab 1.52 (5.34.9): Chef bekommt statt `ld_opus.route` (kommt nur mit `ld_opus.worker`) `ld_opus.route_all`, wenn Opus aktiv ist
        return array_map(static fn (array $keys): array => self::allowed([
            ...array_filter(array_map(static fn (string $key): string => self::CHEF_VIEW_ONLY[$key] ?? $key, $keys), static fn (string $key): bool => $key !== self::OPUS_ROUTE),
            ...($opus && \in_array(self::CHEF, $keys, true) ? [self::OPUS_ROUTE_ALL] : []),
        ]), $keysByAssignment);
    }

    /**
     * Ab 1.52: abgeleitete Schlüssel (DERIVED_KEYS), die einer verwalteten Rolle noch fehlen, mit ihren Entity-Rechten (nur ergänzen).
     *
     * @param list<string> $keys Schlüssel der Rolle aus ihren gültigen Zuweisungen
     * @param list<string> $autoPrivileges was Ordo der Rolle zuletzt gesetzt hat
     * @param callable(string): list<string> $expand Entity-Rechte eines Schlüssels (z. B. OrdoAcl::PRIVILEGES), unbekannt = []
     *
     * @return list<string> fehlende Rechte (leer = nichts zu tun)
     */
    public static function missingDerived(array $keys, array $autoPrivileges, callable $expand): array
    {
        $missing = [];
        foreach (self::DERIVED_KEYS as $key) {
            if (\in_array($key, $keys, true) && !\in_array($key, $autoPrivileges, true)) {
                array_push($missing, $key, ...array_map('strval', $expand($key)));
            }
        }

        return array_values(array_diff(self::allowed($missing), $autoPrivileges));
    }

    /**
     * Rechte zu den Schlüsseln: die Schlüssel selbst, ihre Entity-Rechte aus `expansion` (nur für diese Schlüssel, sonst
     * `$fallback`, z. B. OrdoAcl::expand) und die Pflichtrechte von Shopware. Alles ohne „nie automatisch“.
     *
     * @param list<string> $keys
     * @param array<string, mixed> $expansion Schlüssel => Liste der Rechte (aus der Administration)
     * @param list<string> $required Pflichtrechte (Shopware `getRequiredPrivileges()`)
     * @param callable(string): list<string>|null $fallback
     *
     * @return list<string>
     */
    public static function resolve(array $keys, array $expansion, array $required = [], ?callable $fallback = null): array
    {
        if ($keys === []) {
            return [];
        }
        $result = $keys;
        foreach ($keys as $key) {
            if (str_contains($key, ':')) {
                continue;
            }
            $resolved = isset($expansion[$key]) && \is_array($expansion[$key]) ? $expansion[$key] : ($fallback ? $fallback($key) : []);
            array_push($result, ...array_map('strval', $resolved));
        }
        array_push($result, ...array_map('strval', $required));

        return self::allowed($result);
    }

    /**
     * Leserechte für die Erweiterungen der Bestellansicht (ORDER_VIEW_ENTITIES), aus den Entity-Namen, auf die diese Erweiterungen
     * zeigen. Nur `:read`, ohne „nie automatisch“; die Entities der Bestellansicht selbst kommen über `order.viewer`.
     *
     * @param iterable<mixed> $entityNames
     *
     * @return list<string>
     */
    public static function extensionReads(iterable $entityNames): array
    {
        $reads = [];
        foreach ($entityNames as $entity) {
            $entity = (string) $entity;
            if ($entity !== '' && !\in_array($entity, self::ORDER_VIEW_ENTITIES, true)) {
                $reads[] = $entity . ':read';
            }
        }

        return self::allowed($reads);
    }

    /**
     * Rollenschlüssel (`plugin.rolle`), die weder die Auflösung der Administration (`expansion`) noch der Server selbst kennt
     * (`$known`, z. B. OrdoAcl::PRIVILEGES und SHOPWARE_FALLBACK). Ohne Auflösung würde `apply` dafür nur den Schlüssel ohne
     * Entity-Rechte setzen und Leserechte aus den Rollen nehmen (Befund Umgebung 15.12.) – deshalb lehnt `roles/apply` dann ab.
     *
     * @param list<string> $keys
     * @param array<string, mixed> $expansion
     * @param array<string, mixed> $known
     *
     * @return list<string> sortiert, ohne Doppelte
     */
    public static function unresolvedKeys(array $keys, array $expansion, array $known): array
    {
        $missing = [];
        foreach ($keys as $key) {
            // F3-Nachtrag (1.46.1): `*.setup_view` ohne Auflösung ist nur der Schlüssel selbst (Menüpunkt), es entfernt nichts
            if (str_contains($key, ':') || (isset($expansion[$key]) && \is_array($expansion[$key])) || \array_key_exists($key, $known)
                || preg_match(self::SETUP_VIEW_PATTERN, $key) === 1) {
                continue;
            }
            $missing[$key] = true;
        }
        $missing = array_keys($missing);
        sort($missing);

        return $missing;
    }

    /**
     * Neue Rechte einer verwalteten Rolle: was von Hand drin ist, bleibt; der automatische Teil wird ersetzt.
     *
     * @param list<string> $current Rechte der Rolle jetzt
     * @param list<string> $previousAuto was Ordo zuletzt gesetzt hat
     * @param list<string> $auto was Ordo jetzt setzt
     *
     * @return array{privileges: list<string>, added: list<string>, removed: list<string>}
     */
    public static function merge(array $current, array $previousAuto, array $auto): array
    {
        $current = array_values(array_unique(array_map('strval', $current)));
        $manual = array_values(array_diff($current, $previousAuto));
        $privileges = array_values(array_unique([...$manual, ...$auto]));
        sort($privileges);
        $added = array_values(array_diff($privileges, $current));
        $removed = array_values(array_diff($current, $privileges));
        sort($added);
        sort($removed);

        return ['privileges' => $privileges, 'added' => $added, 'removed' => $removed];
    }

    /**
     * Rechte einer Rolle aus ihren gültigen Zuweisungen (für die Aufgabe nach abgelaufener Vertretung).
     *
     * @param list<array{privileges: list<string>|null, validUntil: ?string}> $assignments
     *
     * @return list<string>
     */
    public static function union(array $assignments, \DateTimeInterface $now): array
    {
        $result = [];
        foreach ($assignments as $assignment) {
            if (!self::isValid($assignment['validUntil'], $now)) {
                continue;
            }
            array_push($result, ...($assignment['privileges'] ?? []));
        }

        return self::allowed($result);
    }

    public static function isValid(?string $validUntil, \DateTimeInterface $now): bool
    {
        if ($validUntil === null || $validUntil === '') {
            return true;
        }

        return new \DateTimeImmutable($validUntil, new \DateTimeZone('UTC')) > $now;
    }

    /**
     * Schlüssel der Rolle, die nie automatisch kommen (Anzeige „von Hand vergeben“).
     *
     * @param list<string> $privileges
     *
     * @return list<string>
     */
    public static function neverAutoKeys(array $privileges): array
    {
        $keys = array_values(array_filter(
            array_unique(array_map('strval', $privileges)),
            static fn (string $privilege): bool => !str_contains($privilege, ':') && str_contains($privilege, '.') && self::isNeverAuto($privilege),
        ));
        sort($keys);

        return $keys;
    }
}
