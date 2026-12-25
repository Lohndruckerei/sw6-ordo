<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Rights;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Core\Ordo\Station\StationTypeRegistry;
use Lohndruckerei\Ordo\Core\Ordo\Station\WorkspaceRoleDefinition;
use Lohndruckerei\Ordo\Service\OrdoAcl;
use Psr\Log\LoggerInterface;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\DefinitionInstanceRegistry;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Field\AssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Extension;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToManyAssociationField;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\EventDispatcher\GenericEvent;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Alltagsrechte aus Arbeitsplätzen (Vertrag 1.23, admin-api.md 5.14). Ordo schreibt nur in Rollen „von Ordo verwaltet“
 * (`ld_ordo_role`, `manual = false`) und ersetzt dort nur den eigenen, automatischen Teil (RightsRules::merge).
 *
 * Die Auflösung der Rollenschlüssel in Entity-Rechte steht nur in der Administration; sie kommt beim Übernehmen als `expansion`
 * mit. Schlüssel und „nie automatisch“ bestimmt der Server. Fehler für den Benutzer als \DomainException (→ 400),
 * unbekannte IDs \OutOfBoundsException (→ 404).
 */
class RoleRightsService
{
    public const EVENT_APPLIED = 'ordo.role.privileges_applied';
    public const SOURCE_SETUP = 'setup';
    public const SOURCE_EXPIRY = 'expiry';
    public const SOURCE_SETUP_VIEW = 'setup_view';
    public const SOURCE_DERIVED = 'derived';
    /** F3-Nachtrag (1.46.1, 5.29.3): zuletzt aus der Administration gemeldete `*.setup_view`-Schlüssel der installierten Plugins */
    public const CONFIG_SETUP_VIEW = 'LdOrdo.setupViewKeys';

    public function __construct(
        private readonly Connection $connection,
        private readonly StationTypeRegistry $types,
        private readonly EntityRepository $aclRoleRepository,
        private readonly EntityRepository $roleRepository,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly LoggerInterface $logger,
        /** Entity-Definitionen (Erweiterungen anderer Plugins an der Bestellansicht, ab 1.30); ohne (Tests) keine */
        private readonly ?DefinitionInstanceRegistry $definitions = null,
        private readonly ?SystemConfigService $config = null,
    ) {
    }

    /**
     * Rollen für die Einrichtung (5.14.5, `stations/setup` → `roles[]`).
     *
     * @return list<array<string, mixed>>
     */
    public function roles(): array
    {
        $roles = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(r.`id`)) AS `id`, r.`name`, r.`description`, r.`privileges`,
                    o.`manual`, o.`created_by_ordo`, o.`auto_keys`, o.`applied_at`
             FROM `acl_role` r LEFT JOIN `ld_ordo_role` o ON o.`acl_role_id` = r.`id`
             WHERE r.`deleted_at` IS NULL ORDER BY r.`name`',
        );
        $users = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(ur.`acl_role_id`)) AS `role`, LOWER(HEX(u.`id`)) AS `id`,
                    TRIM(CONCAT(COALESCE(u.`first_name`, \'\'), \' \', COALESCE(u.`last_name`, \'\'))) AS `name`, u.`username`
             FROM `acl_user_role` ur INNER JOIN `user` u ON u.`id` = ur.`user_id` ORDER BY u.`username`',
        ) as $user) {
            $users[$user['role']][] = ['id' => $user['id'], 'name' => $user['name'] !== '' ? $user['name'] : $user['username']];
        }
        $keys = $this->keysByRole(new \DateTimeImmutable('now', new \DateTimeZone('UTC')));

        return array_map(function (array $role) use ($users, $keys): array {
            $managed = $role['manual'] !== null && !$role['manual'];
            $now = $keys[$role['id']] ?? [];
            $applied = $role['auto_keys'] ? (json_decode((string) $role['auto_keys'], true) ?: []) : [];
            sort($applied);

            return [
                'id' => $role['id'],
                'name' => $role['name'],
                'description' => $role['description'],
                'users' => $users[$role['id']] ?? [],
                'managed' => $managed,
                'manual' => !$managed,
                'createdByOrdo' => (bool) $role['created_by_ordo'],
                'keys' => $now,
                'neverAuto' => RightsRules::neverAutoKeys($role['privileges'] ? (json_decode((string) $role['privileges'], true) ?: []) : []),
                'appliedAt' => $role['applied_at'] ? (new \DateTimeImmutable((string) $role['applied_at'], new \DateTimeZone('UTC')))->format(\DATE_ATOM) : null,
                'inSync' => !$managed || ($role['applied_at'] !== null && $applied === $now),
            ];
        }, $roles);
    }

    /**
     * Rolle anlegen (von Ordo verwaltet) oder Kennzeichen „Rolle von Hand pflegen“ ändern (5.14.5 `POST /role`).
     *
     * @param array<string, mixed> $data
     */
    public function saveRole(array $data, Context $context): string
    {
        $id = isset($data['id']) && $data['id'] !== '' ? strtolower((string) $data['id']) : null;
        if ($id === null) {
            $name = trim((string) ($data['name'] ?? ''));
            if ($name === '' || mb_strlen($name) > 80) {
                throw new \DomainException('Bitte einen Namen mit höchstens 80 Zeichen angeben.');
            }
            if ($this->connection->fetchOne('SELECT 1 FROM `acl_role` WHERE `name` = :name AND `deleted_at` IS NULL', ['name' => $name])) {
                throw new \DomainException('Eine Rolle mit diesem Namen gibt es schon.');
            }
            $id = Uuid::randomHex();
            $description = trim((string) ($data['description'] ?? '')) ?: null;
            $context->scope(Context::SYSTEM_SCOPE, function (Context $system) use ($id, $name, $description): void {
                $this->aclRoleRepository->create([['id' => $id, 'name' => $name, 'description' => $description, 'privileges' => []]], $system);
                $this->roleRepository->create([['aclRoleId' => $id, 'manual' => false, 'createdByOrdo' => true]], $system);
            });
            $this->logger->info('Ordo: Rolle angelegt (von Ordo verwaltet)', ['roleId' => $id, 'name' => $name, 'userId' => $this->userId($context)]);

            return $id;
        }

        if (!Uuid::isValid($id)) {
            throw new \OutOfBoundsException();
        }
        $role = $this->connection->fetchAssociative(
            'SELECT r.`name`, r.`description`, LOWER(HEX(o.`id`)) AS `ordo_id`, o.`manual`, o.`created_by_ordo`
             FROM `acl_role` r LEFT JOIN `ld_ordo_role` o ON o.`acl_role_id` = r.`id` WHERE r.`id` = :id AND r.`deleted_at` IS NULL',
            ['id' => Uuid::fromHexToBytes($id)],
        ) ?: throw new \OutOfBoundsException();
        $own = (bool) $role['created_by_ordo'];

        $rename = [];
        foreach (['name' => 80, 'description' => 500] as $field => $max) {
            if (!\array_key_exists($field, $data)) {
                continue;
            }
            $value = trim((string) $data[$field]);
            if ($value === (string) $role[$field]) {
                continue;
            }
            if (!$own) {
                throw new \DomainException('Name und Beschreibung dieser Rolle bitte in Shopware ändern (Einstellungen → Benutzer & Rechte).');
            }
            if (($field === 'name' && $value === '') || mb_strlen($value) > $max) {
                throw new \DomainException('Bitte einen Namen mit höchstens 80 Zeichen angeben.');
            }
            $rename[$field] = $value === '' ? null : $value;
        }

        $context->scope(Context::SYSTEM_SCOPE, function (Context $system) use ($id, $data, $role, $rename): void {
            if ($rename !== []) {
                $this->aclRoleRepository->update([['id' => $id] + $rename], $system);
            }
            if (\array_key_exists('manual', $data)) {
                $manual = (bool) $data['manual'];
                $payload = ['aclRoleId' => $id, 'manual' => $manual];
                if ($role['ordo_id'] !== null) {
                    $payload['id'] = $role['ordo_id'];
                }
                $this->roleRepository->upsert([$payload], $system);
            }
        });
        if (\array_key_exists('manual', $data) && (bool) $data['manual'] !== ($role['manual'] === null || (bool) $role['manual'])) {
            $this->logger->info((bool) $data['manual'] ? 'Ordo: Rolle wird von Hand gepflegt' : 'Ordo: Rolle an Ordo abgegeben (von Ordo verwaltet)', [
                'roleId' => $id, 'name' => $role['name'], 'userId' => $this->userId($context),
            ]);
        }

        return $id;
    }

    /**
     * Leserechte auf die Entities, die andere Plugins per Erweiterung an die Entities der Bestellansicht hängen
     * (RightsRules::ORDER_VIEW_ENTITIES). Shopware prüft beim Laden jede abgefragte Zuordnung; fehlt das Recht, bleibt die
     * Bestellansicht mit 403 stehen.
     *
     * @return list<string>
     */
    public function orderViewReads(): array
    {
        if ($this->definitions === null) {
            return [];
        }
        $entities = [];
        foreach (RightsRules::ORDER_VIEW_ENTITIES as $name) {
            try {
                $definition = $this->definitions->getByEntityName($name);
            } catch (\Throwable) {
                continue;
            }
            foreach ($definition->getFields() as $field) {
                if (!$field instanceof AssociationField || !$field->is(Extension::class)) {
                    continue;
                }
                try {
                    $entities[] = $field->getReferenceDefinition()->getEntityName();
                    if ($field instanceof ManyToManyAssociationField) {
                        $entities[] = $field->getMappingDefinition()->getEntityName();
                    }
                } catch (\Throwable $e) {
                    $this->logger->info('Ordo: Erweiterung der Bestellansicht nicht lesbar.', ['entity' => $name, 'field' => $field->getPropertyName(), 'exception' => $e->getMessage()]);
                }
            }
        }

        return RightsRules::extensionReads($entities);
    }

    /**
     * Alltagsrechte in alle (oder die genannten) verwalteten Rollen übernehmen (5.14.5 `POST /roles/apply`).
     *
     * @param array<string, mixed> $expansion Rollenschlüssel => Entity-Rechte (aus der Administration)
     * @param list<string> $required Pflichtrechte von Shopware
     * @param list<string>|null $roleIds
     *
     * @return list<array{id: string, name: string, added: list<string>, removed: list<string>, keys: list<string>}>
     */
    public function apply(array $expansion, array $required, ?array $roleIds, Context $context, ?array $offeredSetupView = null): array
    {
        if ($offeredSetupView !== null) {
            $this->storeSetupView($offeredSetupView);
        }
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $assignments = $this->assignments();
        // ab 1.30: Leserechte, die die Shopware-Bestellansicht für Erweiterungen anderer Plugins braucht (z. B. mollie_subscription)
        $required = [...$required, ...$this->orderViewReads()];
        $roles = $this->managedRoles($roleIds);
        // ab 1.30: ohne Auflösung der Administration keine Rechte entfernen (Befund Umgebung 15.12.) – fremde Schlüssel brauchen sie
        $allKeys = [];
        foreach ($roles as $role) {
            foreach ($assignments[$role['id']] ?? [] as $assignment) {
                array_push($allKeys, ...$assignment['keys']);
            }
        }
        // ab 1.52: die Opus-Schlüssel aus der Ableitung (5.34.9) gelten auch ohne Auflösung (nur der Schlüssel; kennt Opus ihn nicht, wirkt er nicht)
        $unresolved = RightsRules::unresolvedKeys($allKeys, $expansion, OrdoAcl::PRIVILEGES + RightsRules::SHOPWARE_FALLBACK
            + array_fill_keys([RightsRules::OPUS_ROUTE, RightsRules::OPUS_ROUTE_ALL], []));
        if ($unresolved !== []) {
            throw new \UnexpectedValueException(\sprintf(
                'Die Auflösung der Rechte fehlt für: %s. Bitte „Rechte jetzt übernehmen“ in der Einrichtung benutzen; ohne Auflösung würden Rechte aus den Rollen entfernt.',
                implode(', ', $unresolved)
            ));
        }
        $result = [];
        foreach ($roles as $role) {
            $rows = [];
            $keys = [];
            foreach ($assignments[$role['id']] ?? [] as $assignment) {
                // Ordos eigene Schlüssel kennt der Server selbst (OrdoAcl::PRIVILEGES), falls die Administration sie nicht mitschickt
                $privileges = RightsRules::resolve($assignment['keys'], $expansion, $required, static fn (string $key): array => OrdoAcl::PRIVILEGES[$key] ?? RightsRules::SHOPWARE_FALLBACK[$key] ?? []);
                $rows[] = ['id' => $assignment['id'], 'privileges' => $privileges];
                if (RightsRules::isValid($assignment['validUntil'], $now)) {
                    array_push($keys, ...$assignment['keys']);
                }
            }
            $this->storeAssignmentPrivileges($rows);
            $auto = RightsRules::union(array_map(static fn (array $row, array $assignment): array => [
                'privileges' => $row['privileges'], 'validUntil' => $assignment['validUntil'],
            ], $rows, $assignments[$role['id']] ?? []), $now);
            $result[] = $this->write($role, $auto, RightsRules::allowed($keys), self::SOURCE_SETUP, $context);
        }

        return $result;
    }

    /**
     * Abgelaufene Vertretungen (5.14.6): verwaltete Rollen aus den gespeicherten Rechten ihrer gültigen Zuweisungen neu rechnen.
     * Ändert nur Rollen, deren automatischer Teil sich dadurch ändert.
     *
     * @return int Anzahl geänderter Rollen
     */
    public function expire(Context $context): int
    {
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $assignments = $this->assignments();
        $changed = 0;
        foreach ($this->managedRoles(null) as $role) {
            $rows = $assignments[$role['id']] ?? [];
            if (array_filter($rows, static fn (array $row): bool => $row['validUntil'] !== null) === []) {
                continue;
            }
            $auto = RightsRules::union($rows, $now);
            $previous = RightsRules::allowed($role['autoPrivileges']);
            if ($auto === $previous) {
                continue;
            }
            $keys = [];
            foreach ($rows as $row) {
                if (RightsRules::isValid($row['validUntil'], $now)) {
                    array_push($keys, ...$row['keys']);
                }
            }
            $this->write($role, $auto, RightsRules::allowed($keys), self::SOURCE_EXPIRY, $context);
            ++$changed;
        }

        return $changed;
    }

    /**
     * F3-Nachtrag (1.46.1, 5.29.3): Nachlauf nach Installation, Update oder Aktivierung eines Plugins. Jede verwaltete Rolle mit gültiger
     * Zuweisung bekommt die fehlenden `*.setup_view`-Schlüssel (nur hinzufügen, nie entfernen; die Leserechte zu `ld_ordo.setup_view` ergänzt
     * SetupViewPrivilegeSubscriber, die der anderen Plugins jedes Plugin selbst, Vertrag 5.29.2). Wirft nie.
     *
     * @return int Anzahl geänderter Rollen
     */
    public function grantSetupView(Context $context): int
    {
        try {
            $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
            $setupView = $this->setupView();
            $keysByRole = $this->keysByRole($now);
            $changed = 0;
            foreach ($this->managedRoles(null) as $role) {
                if (($keysByRole[$role['id']] ?? []) === []) {
                    continue;
                }
                $missing = array_values(array_diff($setupView, $role['autoPrivileges']));
                if ($missing === []) {
                    continue;
                }
                // Befund 22.12. (Umgebung/Proba): ein Fehler bei einer Rolle (z. B. ein fremder acl_role.written-Subscriber mit veraltetem
                // Container) darf die übrigen Rollen nicht aufhalten
                try {
                    $result = $this->write($role, RightsRules::allowed([...$role['autoPrivileges'], ...$missing]), $keysByRole[$role['id']], self::SOURCE_SETUP_VIEW, $context);
                    $changed += $result['added'] !== [] ? 1 : 0;
                } catch (\Throwable $e) {
                    $this->logger->error('Ordo: setup_view-Schlüssel für eine Rolle nicht nachgezogen: ' . $e->getMessage(), ['roleId' => $role['id']]);
                }
            }

            return $changed;
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: setup_view-Schlüssel konnten nicht nachgezogen werden: ' . $e->getMessage());

            return 0;
        }
    }

    /**
     * Ab 1.52 (5.34.9): Nachlauf nach Installation, Update oder Aktivierung eines Plugins (wie grantSetupView). Verwaltete Rollen bekommen
     * die neu abgeleiteten Schlüssel (`ld_ordo.move`, `ld_opus.route`, `ld_opus.route_all`) mit ihren Entity-Rechten, damit die Abnahme
     * ohne Klick läuft. Nur hinzufügen; die gespeicherten Rechte der Zuweisungen werden mit ergänzt (sonst nähme die Aufgabe nach einer
     * abgelaufenen Vertretung sie wieder weg). Von Hand gepflegte Rollen bleiben unberührt. Wirft nie.
     *
     * @return int Anzahl geänderter Rollen
     */
    public function grantDerivedKeys(Context $context): int
    {
        try {
            $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
            $assignments = $this->assignments();
            $expand = static fn (string $key): array => OrdoAcl::PRIVILEGES[$key] ?? [];
            $changed = 0;
            foreach ($this->managedRoles(null) as $role) {
                $keys = [];
                foreach ($assignments[$role['id']] ?? [] as $assignment) {
                    if (RightsRules::isValid($assignment['validUntil'], $now)) {
                        array_push($keys, ...$assignment['keys']);
                    }
                }
                $missing = RightsRules::missingDerived(RightsRules::allowed($keys), $role['autoPrivileges'], $expand);
                if ($missing === []) {
                    continue;
                }
                try {
                    $rows = [];
                    foreach ($assignments[$role['id']] ?? [] as $assignment) {
                        $add = RightsRules::missingDerived($assignment['keys'], $assignment['privileges'] ?? [], $expand);
                        if ($assignment['privileges'] !== null && $add !== []) {
                            $rows[] = ['id' => $assignment['id'], 'privileges' => RightsRules::allowed([...$assignment['privileges'], ...$add])];
                        }
                    }
                    $this->storeAssignmentPrivileges($rows);
                    $result = $this->write($role, RightsRules::allowed([...$role['autoPrivileges'], ...$missing]), RightsRules::allowed($keys), self::SOURCE_DERIVED, $context);
                    $changed += $result['added'] !== [] ? 1 : 0;
                } catch (\Throwable $e) {
                    $this->logger->error('Ordo: abgeleitete Rechte für eine Rolle nicht nachgezogen: ' . $e->getMessage(), ['roleId' => $role['id']]);
                }
            }

            return $changed;
        } catch (\Throwable $e) {
            $this->logger->error('Ordo: abgeleitete Rechte konnten nicht nachgezogen werden: ' . $e->getMessage());

            return 0;
        }
    }

    /** @return list<string> feste Liste plus zuletzt gemeldete Schlüssel */
    public function setupView(): array
    {
        $stored = $this->config?->get(self::CONFIG_SETUP_VIEW);

        return RightsRules::setupViewKeys(\is_array($stored) ? $stored : []);
    }

    /** @param list<mixed> $offered */
    private function storeSetupView(array $offered): void
    {
        $keys = array_values(array_filter(RightsRules::setupViewKeys($offered), static fn (string $k): bool => \in_array($k, $offered, true)));
        if ($keys !== [] && $this->config !== null) {
            $this->config->set(self::CONFIG_SETUP_VIEW, $keys);
        }
    }

    /**
     * @param array{id: string, name: string, privileges: list<string>, autoPrivileges: list<string>} $role
     * @param list<string> $auto
     * @param list<string> $keys
     *
     * @return array{id: string, name: string, added: list<string>, removed: list<string>, keys: list<string>}
     */
    private function write(array $role, array $auto, array $keys, string $source, Context $context): array
    {
        $merge = RightsRules::merge($role['privileges'], $role['autoPrivileges'], $auto);
        $userId = $this->userId($context);
        $context->scope(Context::SYSTEM_SCOPE, function (Context $system) use ($role, $merge, $auto, $keys, $userId): void {
            if ($merge['added'] !== [] || $merge['removed'] !== []) {
                $this->aclRoleRepository->update([['id' => $role['id'], 'privileges' => $merge['privileges']]], $system);
            }
            $this->roleRepository->update([[
                'id' => $role['ordoId'],
                'autoPrivileges' => $auto,
                'autoKeys' => $keys,
                'appliedAt' => new \DateTimeImmutable(),
                'appliedByUserId' => $userId,
            ]], $system);
        });
        if ($merge['added'] !== [] || $merge['removed'] !== []) {
            $this->logger->info('Ordo: Alltagsrechte der Rolle übernommen', [
                'roleId' => $role['id'], 'name' => $role['name'], 'source' => $source,
                'userId' => $userId, 'added' => $merge['added'], 'removed' => $merge['removed'],
            ]);
            $this->dispatcher->dispatch(new GenericEvent($role['id'], [
                'roleId' => $role['id'], 'added' => $merge['added'], 'removed' => $merge['removed'], 'source' => $source,
            ]), self::EVENT_APPLIED);
        }

        return ['id' => $role['id'], 'name' => $role['name'], 'added' => $merge['added'], 'removed' => $merge['removed'], 'keys' => $keys];
    }

    /**
     * Schlüssel je Rolle aus den gültigen Zuweisungen (Anzeige „diese Rolle bekommt dadurch“).
     *
     * @return array<string, list<string>>
     */
    private function keysByRole(\DateTimeInterface $now): array
    {
        $result = [];
        foreach ($this->assignments() as $roleId => $rows) {
            $keys = [];
            foreach ($rows as $row) {
                if (RightsRules::isValid($row['validUntil'], $now)) {
                    array_push($keys, ...$row['keys']);
                }
            }
            $result[$roleId] = RightsRules::allowed($keys);
        }

        return $result;
    }

    /**
     * Zuweisungen je Rolle mit den Schlüsseln, die sie jetzt bringen (aktive Arbeitsplätze, aktive Stationen mit verfügbarem Typ).
     *
     * @return array<string, list<array{id: string, workspaceId: string, mode: string, levels: list<string>, validUntil: ?string, keys: list<string>, privileges: list<string>|null}>>
     */
    private function assignments(): array
    {
        $setupView = $this->setupView();
        $stations = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(ws.`workspace_id`)) AS `w`, s.`type_key`
             FROM `ld_ordo_workspace_station` ws INNER JOIN `ld_ordo_station` s ON s.`id` = ws.`station_id`
             WHERE s.`active` = 1',
        ) as $row) {
            $type = $this->types->type((string) $row['type_key']);
            if ($type !== null) {
                $stations[$row['w']][] = $type['privileges'] ?? [];
            }
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(wr.`id`)) AS `id`, LOWER(HEX(wr.`workspace_id`)) AS `w`, LOWER(HEX(wr.`acl_role_id`)) AS `role`, wr.`mode`,
                    wr.`levels`, wr.`valid_until`, wr.`privileges`
             FROM `ld_ordo_workspace_role` wr INNER JOIN `ld_ordo_workspace` w ON w.`id` = wr.`workspace_id` AND w.`active` = 1',
        );
        $result = [];
        foreach ($rows as $row) {
            $mode = $row['mode'] === WorkspaceRoleDefinition::MODE_EDIT ? WorkspaceRoleDefinition::MODE_EDIT : WorkspaceRoleDefinition::MODE_VIEW;
            $levels = $row['levels'] ? array_values(array_map('strval', (array) json_decode((string) $row['levels'], true))) : [];
            $result[$row['role']][] = [
                'id' => $row['id'],
                'workspaceId' => $row['w'],
                'mode' => $mode,
                'levels' => $levels,
                'validUntil' => $row['valid_until'] ? (string) $row['valid_until'] : null,
                'keys' => RightsRules::keys($stations[$row['w']] ?? [], $mode, $levels, $setupView),
                'privileges' => $row['privileges'] ? array_values(array_map('strval', (array) json_decode((string) $row['privileges'], true))) : null,
            ];
        }
        // ab 1.33: Chef sieht Opus-Stationen nur an, auch wenn er sie über einen anderen Arbeitsplatz bearbeiten dürfte;
        // ab 1.52: Chef bekommt `ld_opus.route_all`, wenn Opus aktiv ist (ein Opus-Stationstyp ist angemeldet)
        $opus = array_filter($this->types->types(), static fn (array $type): bool => ($type['plugin'] ?? null) === 'opus') !== [];
        foreach ($result as $roleId => $list) {
            $keys = RightsRules::forRole(array_column($list, 'keys'), $opus);
            foreach ($list as $i => $assignment) {
                $result[$roleId][$i]['keys'] = $keys[$i];
            }
        }

        return $result;
    }

    /**
     * @param list<string>|null $roleIds
     *
     * @return list<array{id: string, ordoId: string, name: string, privileges: list<string>, autoPrivileges: list<string>}>
     */
    private function managedRoles(?array $roleIds): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(r.`id`)) AS `id`, LOWER(HEX(o.`id`)) AS `ordo_id`, r.`name`, r.`privileges`, o.`auto_privileges`
             FROM `ld_ordo_role` o INNER JOIN `acl_role` r ON r.`id` = o.`acl_role_id`
             WHERE o.`manual` = 0 AND r.`deleted_at` IS NULL ORDER BY r.`name`',
        );
        $filter = $roleIds === null ? null : array_map(static fn ($id): string => strtolower((string) $id), $roleIds);

        return array_values(array_map(static fn (array $row): array => [
            'id' => $row['id'],
            'ordoId' => $row['ordo_id'],
            'name' => $row['name'],
            'privileges' => $row['privileges'] ? array_values(array_map('strval', (array) json_decode((string) $row['privileges'], true))) : [],
            'autoPrivileges' => $row['auto_privileges'] ? array_values(array_map('strval', (array) json_decode((string) $row['auto_privileges'], true))) : [],
        ], array_filter($rows, static fn (array $row): bool => $filter === null || \in_array($row['id'], $filter, true))));
    }

    /** @param list<array{id: string, privileges: list<string>}> $rows */
    private function storeAssignmentPrivileges(array $rows): void
    {
        foreach ($rows as $row) {
            $this->connection->executeStatement(
                'UPDATE `ld_ordo_workspace_role` SET `privileges` = :privileges, `updated_at` = UTC_TIMESTAMP(3) WHERE `id` = :id',
                ['privileges' => json_encode($row['privileges']), 'id' => Uuid::fromHexToBytes($row['id'])],
            );
        }
    }

    private function userId(Context $context): ?string
    {
        $source = $context->getSource();

        return $source instanceof AdminApiSource ? $source->getUserId() : null;
    }
}
