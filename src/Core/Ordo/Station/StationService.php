<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Station;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Lohndruckerei\Ordo\Core\Ordo\Insight\CostingRules;
use Lohndruckerei\Ordo\Core\Ordo\Move\ListOrphanService;
use Lohndruckerei\Ordo\Core\Ordo\Rights\RightsRules;
use Lohndruckerei\Ordo\Service\OrdoAcl;
use Lohndruckerei\Ordo\Service\PositionState;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Stationen und Arbeitsplätze, Stufe 1 „Baukasten“ (Vertrag 1.21 Entwurf, admin-api.md 5.12).
 *
 * - `setup()` / `save*()` / `delete*()`: Einrichtung (Recht `ld_ordo.setup`, Vertrag 1.23 5.14.3).
 * - `mine()`: Arbeitsplätze und Stationen des angemeldeten Benutzers für den Rahmen von Admin-Design 4.0.
 *
 * Rollen wirken hier als **Sichtbarkeit**; die Rechte daraus setzt ab Stufe 3 RoleRightsService (5.14). Die Daten schützen weiter die
 * Fachrechte der Plugins am Server. Fehler für den Benutzer als \DomainException (→ 400), unbekannte IDs \OutOfBoundsException (→ 404).
 */
class StationService
{
    private const ICON = '/^[a-z0-9-]{1,64}$/';

    /** Schlüssel des Kostensatzes in `config` (nur mit EK-Recht lesbar und schreibbar, 5.16.6). */
    public const COST_RATE = 'costRate';
    private const COLOR = '/^(#[0-9a-fA-F]{3,8}|[a-z0-9-]{1,16})$/';

    public function __construct(
        private readonly Connection $connection,
        private readonly StationTypeRegistry $types,
        private readonly EntityRepository $stationRepository,
        private readonly EntityRepository $workspaceRepository,
        private readonly EntityRepository $workspaceStationRepository,
        private readonly EntityRepository $workspaceRoleRepository,
    ) {
    }

    /** Tiefe von remember(); > 0 = Stationen und Arbeitsplätze werden nur einmal gelesen */
    private int $remember = 0;

    /** @var array{stations?: list<array<string, mixed>>, workspaces?: list<array<string, mixed>>} */
    private array $remembered = [];

    /**
     * Nur lesende Abläufe (z. B. `move-targets`, 1.53.6): Stationen und Arbeitsplätze in `$callback` nur einmal aus der Datenbank lesen
     * statt bei jedem Aufruf (vorher 13 gleiche Abfragen je Position). Danach und bei jedem Speichern wird wieder frisch gelesen.
     *
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    public function remember(callable $callback): mixed
    {
        ++$this->remember;
        try {
            return $callback();
        } finally {
            if (--$this->remember === 0) {
                $this->remembered = [];
            }
        }
    }

    private function forget(): void
    {
        $this->remembered = [];
    }

    /**
     * Alles für die Einrichtung in einer Antwort: Typen, Vorschläge (A2), Stationen (mit `available`, `workspaceIds`),
     * Arbeitsplätze (mit Stationen in Reihenfolge und Rollen) und die Shopware-Rollen zur Auswahl.
     *
     * @return array<string, mixed>
     */
    public function setup(?Context $context = null): array
    {
        $types = $this->types->types();
        $purchase = $context !== null && OrdoAcl::canSeePurchase($context);
        $stations = array_map(static fn (array $station): array => self::withoutCostRate($station, $purchase), $this->loadStations());
        $workspaces = $this->loadWorkspaces();
        $usage = [];
        foreach ($workspaces as $workspace) {
            foreach ($workspace['stationIds'] as $stationId) {
                $usage[$stationId][] = $workspace['id'];
            }
        }
        foreach ($stations as &$station) {
            $type = $this->types->type($station['typeKey']);
            $station['available'] = $type !== null;
            // Rechte der Station für Ansehen/Bearbeiten/Zusatzstufen (Vertrag 1.23, 5.14.2)
            $station['privileges'] = $type['privileges'] ?? ['view' => [], 'edit' => [], 'levels' => []];
            $station['workspaceIds'] = $usage[$station['id']] ?? [];
        }
        unset($station);

        $roles = $this->connection->fetchAllAssociative('SELECT LOWER(HEX(`id`)) AS `id`, `name` FROM `acl_role` WHERE `deleted_at` IS NULL ORDER BY `name`');

        return [
            'types' => array_values($types),
            // Arbeitsplätze, deren Einträge Stationen „Liste“ (`list:<route>/<eintrag>`) werden dürfen: Route => Plugin
            'listWorkspaces' => $this->types->collect()->getListWorkspaces(),
            'offers' => $this->types->collect()->getOffers(),
            'stations' => $stations,
            'workspaces' => $workspaces,
            'roles' => $roles,
        ];
    }

    /**
     * Arbeitsplätze des angemeldeten Benutzers (5.12.4). `configured` = es gibt mindestens einen aktiven Arbeitsplatz mit einer
     * sichtbaren Station; sonst zeigt der Rahmen alles wie heute (registerWorkspace 3.0). Admin und Leitstand (`ld_ordo.chef`)
     * sehen alle Arbeitsplätze zum Bearbeiten; alle anderen die ihrer Rollen (Bearbeiten schlägt Ansehen, abgelaufene Vertretung
     * zählt nicht). Stationen: aktiv, nicht ausgeblendet, Typ verfügbar (Plugin aktiv). Ab 1.43.5 (F12): Außer beim Admin wird
     * „Bearbeiten“ zu „Ansehen“, wenn die Person keine Station des Arbeitsplatzes bearbeiten darf.
     *
     * @return array<string, mixed>
     */
    public function mine(Context $context): array
    {
        return $this->build($context, null);
    }

    /**
     * E-1 „Als Rolle ansehen“ (Vertrag 1.47, 5.30.3): Arbeitsplätze und Stationen, wie ein Benutzer mit nur dieser Shopware-Rolle sie
     * sieht. Rechnet mit den gespeicherten Rechten der Rolle (ohne Shop-Admin) und ihren gültigen Zuweisungen. Unbekannte Rolle → 404.
     *
     * @return array<string, mixed>
     */
    public function mineAsRole(string $aclRoleId): array
    {
        $aclRoleId = strtolower(trim($aclRoleId));
        if (!Uuid::isValid($aclRoleId)) {
            throw new \OutOfBoundsException();
        }
        $role = $this->connection->fetchAssociative(
            'SELECT `name`, `privileges` FROM `acl_role` WHERE `id` = :id AND `deleted_at` IS NULL',
            ['id' => Uuid::fromHexToBytes($aclRoleId)],
        );
        if ($role === false) {
            throw new \OutOfBoundsException();
        }
        $source = new AdminApiSource(null);
        $source->setIsAdmin(false);
        $source->setPermissions(array_values(array_unique(array_map('strval', (array) json_decode((string) ($role['privileges'] ?? '[]'), true)))));

        return $this->build(new Context($source), $aclRoleId) + ['asRole' => ['id' => $aclRoleId, 'name' => (string) $role['name']]];
    }

    /** @return array<string, mixed> */
    private function build(Context $context, ?string $aclRoleId): array
    {
        $types = $this->types->types();
        $stations = [];
        foreach ($this->loadStations() as $station) {
            if ($station['active'] && !$station['hidden'] && $this->types->isAvailable($station['typeKey'])) {
                $stations[$station['id']] = $station;
            }
        }
        $all = array_values(array_filter(
            $this->loadWorkspaces(),
            static fn (array $workspace): bool => $workspace['active'] && array_intersect($workspace['stationIds'], array_keys($stations)) !== [],
        ));
        $configured = $all !== [];

        $source = $context->getSource();
        $everything = $source instanceof AdminApiSource && ($source->isAdmin() || $context->isAllowed('ld_ordo.chef'));
        $purchase = OrdoAcl::canSeePurchase($context);
        $modes = $everything ? [] : ($aclRoleId !== null ? $this->modesOfRole($aclRoleId) : $this->roleModes($source instanceof AdminApiSource ? $source->getUserId() : null));

        $result = [];
        $usedTypes = [];
        foreach ($all as $workspace) {
            $mode = $everything ? WorkspaceRoleDefinition::MODE_EDIT : ($modes[$workspace['id']] ?? null);
            if ($mode === null) {
                continue;
            }
            $list = [];
            foreach ($workspace['stationIds'] as $stationId) {
                if (!isset($stations[$stationId])) {
                    continue;
                }
                $station = $stations[$stationId];
                // 1.50.2 (Rollentest 22.12.): z. B. die Statistik nur mit `ld_ordo.chef`, sonst gar nicht (statt „nur mit Recht …“)
                if (!RightsRules::visible($station['typeKey'], static fn (string $privilege): bool => $context->isAllowed($privilege))) {
                    continue;
                }
                if (isset($types[$station['typeKey']])) {
                    $usedTypes[$station['typeKey']] = $types[$station['typeKey']];
                }
                $list[] = [
                    'id' => $station['id'],
                    'typeKey' => $station['typeKey'],
                    'plugin' => $station['plugin'],
                    'kind' => $station['kind'],
                    'name' => $station['name'],
                    'shortName' => $station['shortName'],
                    'icon' => $station['icon'] ?: ($types[$station['typeKey']]['icon'] ?? null),
                    'color' => $station['color'],
                    'hideWhenEmpty' => $station['hideWhenEmpty'],
                    'config' => self::withoutCostRate($station, $purchase)['config'],
                ];
            }
            if ($list === []) {
                // 1.50.2: nur unsichtbare Stationen (z. B. nur Statistik ohne Chef-Recht) → kein leerer Arbeitsplatz in der Leiste
                continue;
            }
            // F12 (Benutzer 22.12., „Leiste ehrlich“): „Bearbeiten“ nur, wenn die Person mindestens eine Station des Arbeitsplatzes
            // wirklich bearbeiten darf (Bearbeiten-Recht des Stationstyps). Sonst steht der Arbeitsplatz unter „ansehen“, z. B. die
            // Produktion für die Chefin mit nur `ld_opus.viewer` (Chef sieht alle Arbeitsplätze, aber nicht alle zum Bearbeiten).
            if ($mode === WorkspaceRoleDefinition::MODE_EDIT && !($source instanceof AdminApiSource && $source->isAdmin())) {
                $lists = array_map(fn (array $item): array => $this->types->type($item['typeKey'])['privileges']['edit'] ?? [], $list);
                if (!self::anyEditable($lists, static fn (string $privilege): bool => $context->isAllowed($privilege))) {
                    $mode = WorkspaceRoleDefinition::MODE_VIEW;
                }
            }
            $result[] = [
                'id' => $workspace['id'],
                'name' => $workspace['name'],
                'icon' => $workspace['icon'],
                'position' => $workspace['position'],
                'mode' => $mode,
                'homeTiles' => $workspace['homeTiles'],
                'stations' => $list,
            ];
        }

        // ab 1.25 (5.16.2): volle Shopware-Ansicht nur für Shop-Admin und Chef (KONZEPT-STATIONEN §11.4); sonst blendet der Rahmen die
        // Shopware-Oberfläche aus. Den Start der Chefin im Leitstand (Welle 1 O3) macht die Administration (chef-start.js), nicht dieses Feld.
        return ['configured' => $configured, 'workspaces' => $result, 'types' => array_values($usedTypes), 'fullBackend' => $everything];
    }

    /**
     * F12: Darf die Person mindestens eine der Stationen bearbeiten? Je Station die Bearbeiten-Rechte ihres Typs; eines davon genügt
     * (wie die Leiste der Vorlage, `canEdit`). Eine Station ohne Bearbeiten-Rechte (z. B. Archiv) zählt nicht. Ohne Stationen: ja
     * (nichts herabstufen, was die Rolle vorgibt).
     *
     * @param list<list<string>> $editPrivileges je Station die Bearbeiten-Rechte
     * @param callable(string): bool $allowed
     */
    public static function anyEditable(array $editPrivileges, callable $allowed): bool
    {
        if ($editPrivileges === []) {
            return true;
        }
        foreach ($editPrivileges as $privileges) {
            foreach ($privileges as $privilege) {
                if ($allowed($privilege)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Station anlegen oder ändern. Der Typ ist nach dem Anlegen fest; `plugin` und `kind` kommen aus dem Typ.
     *
     * @param array<string, mixed> $data
     */
    public function saveStation(array $data, Context $context): string
    {
        $this->forget();
        $id = $this->optionalId($data['id'] ?? null);
        $existing = $id ? $this->station($id) : null;
        if ($id && !$existing) {
            throw new \OutOfBoundsException();
        }
        $typeKey = $existing ? $existing['typeKey'] : (string) ($data['typeKey'] ?? '');
        $type = $this->types->type($typeKey);
        if ($type === null) {
            throw new \DomainException('Diesen Stationstyp gibt es nicht oder sein Plugin ist nicht aktiv.');
        }
        $name = trim((string) ($data['name'] ?? $existing['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 80) {
            throw new \DomainException('Bitte einen Namen mit höchstens 80 Zeichen angeben.');
        }
        $shortName = $this->nullableString($data, 'shortName', $existing, 16, 'Die Kurzbezeichnung darf höchstens 16 Zeichen haben.');
        $icon = $this->nullableString($data, 'icon', $existing, 64, 'Das Symbol ist ungültig.');
        $icon = self::iconAlias($icon);
        if ($icon !== null && !preg_match(self::ICON, $icon)) {
            throw new \DomainException('Das Symbol ist ungültig.');
        }
        $color = $this->nullableString($data, 'color', $existing, 16, 'Die Farbe ist ungültig.');
        if ($color !== null && !preg_match(self::COLOR, $color)) {
            throw new \DomainException('Die Farbe ist ungültig.');
        }
        $config = \array_key_exists('config', $data) ? $this->config($type, array_diff_key((array) $data['config'], [self::COST_RATE => 1])) : ($existing['config'] ?? $this->config($type, []));
        // Kostensatz je Station (§11.5, 5.16.6): nur mit EK-Recht setzbar, sonst bleibt der gespeicherte Wert
        $costRate = $existing['config'][self::COST_RATE] ?? null;
        if (OrdoAcl::canSeePurchase($context) && \array_key_exists(self::COST_RATE, $data)) {
            $costRate = CostingRules::costRate($data[self::COST_RATE]);
        }
        unset($config[self::COST_RATE]);
        if ($costRate !== null) {
            $config[self::COST_RATE] = $costRate;
        }

        $payload = [
            'id' => $id ?? Uuid::randomHex(),
            'typeKey' => $typeKey,
            'plugin' => $type['plugin'],
            // Typ „Liste“: Durchlauf oder Übersicht wählt die Einrichtung, sonst bestimmt der Typ
            'kind' => isset($type['entry']) && \in_array($data['kind'] ?? $existing['kind'] ?? null, [StationDefinition::KIND_FLOW, StationDefinition::KIND_OVERVIEW], true)
                ? ($data['kind'] ?? $existing['kind']) : $type['kind'],
            'name' => $name,
            'shortName' => $shortName,
            'icon' => $icon,
            'color' => $color,
            'config' => $config,
            // Lieferanten-Stationen nur mit offenen Positionen sichtbar (LL-S3 b, Vertrag 1.22, 5.13.8)
            'hideWhenEmpty' => (bool) ($data['hideWhenEmpty'] ?? $existing['hideWhenEmpty'] ?? $typeKey === 'ordo.supplier'),
            'position' => (int) ($data['position'] ?? $existing['position'] ?? $this->nextPosition('ld_ordo_station')),
        ];
        $context->scope(Context::SYSTEM_SCOPE, fn (Context $system) => $this->stationRepository->upsert([$payload], $system));

        return $payload['id'];
    }

    /**
     * Ausblenden/Einblenden (`hide`/`show`) geht immer. Abschalten (`deactivate`) nur, wenn die Station leer ist (A3):
     * Für Ordo-Bereiche zählt der Server selbst, für fremde Typen meldet die Einrichtung den Zähler des Plugins (`count`).
     * Stationen vom Typ „Liste“ (`list:…`) zeigen Positionen nur nach ihrem Stand und sind nie leer: Sie gehen immer aus, die Aufträge
     * bleiben, wo sie sind (Shop-Test 25.12.). Ausnahme ab 1.53.2: Ist die Liste der aktuelle Schritt offener Positionen, die sonst keine
     * aktive Station mit Arbeitsplatz zeigt, bleibt sie an (400, nie verwaiste Positionen; prüft `$orphans`, der Controller gibt ihn mit).
     * Einschalten (`activate`) geht immer.
     */
    public function setStationState(string $id, string $action, mixed $count, Context $context, ?ListOrphanService $orphans = null): void
    {
        $this->forget();
        $station = $this->station($id) ?? throw new \OutOfBoundsException();
        $payload = ['id' => $id];
        switch ($action) {
            case 'hide':
                $payload['hidden'] = true;
                break;
            case 'show':
                $payload['hidden'] = false;
                break;
            case 'activate':
                $payload['active'] = true;
                break;
            case 'deactivate':
                if (!self::deactivateNeedsEmpty((string) $station['typeKey'])) {
                    $orphans?->assertNoOrphans($station);
                    $payload['active'] = false;
                    break;
                }
                $open = $this->openCount($station, $count);
                if ($open === null) {
                    throw new \DomainException('Für diese Station fehlt der Zähler. Bitte die Seite neu laden und erneut versuchen.');
                }
                if ($open > 0) {
                    throw new \DomainException(sprintf('In der Station liegen noch %d Vorgänge. Abschalten geht erst, wenn sie leer ist; bis dahin kannst du sie ausblenden.', $open));
                }
                $payload['active'] = false;
                break;
            default:
                throw new \DomainException('Unbekannte Aktion.');
        }
        $context->scope(Context::SYSTEM_SCOPE, fn (Context $system) => $this->stationRepository->update([$payload], $system));
    }

    /**
     * Muss die Station leer sein, bevor sie ausgeht? Nein für Stationen vom Typ „Liste“ (`list:<route>/<eintrag>`): Sie sind nur eine
     * Ansicht auf Positionen nach Stand, nie leer und ohne eigene Arbeit; alle übrigen Typen ja (sonst verlegen, nie verwaist).
     */
    public static function deactivateNeedsEmpty(string $typeKey): bool
    {
        return !str_starts_with($typeKey, StationTypeRegistry::LIST_PREFIX);
    }

    /**
     * Ab 1.52 (5.34.11): nach dem Verlegen abschalten. Ob nichts mehr liegt, hat StationRelocateService geprüft (für Ordo-Listen desselben
     * Typs liegt die Arbeit danach sichtbar an der Zielstation; für Listen auch, dass nichts verwaist, ListOrphanService).
     */
    public function deactivateRelocated(string $id, Context $context): void
    {
        $this->forget();
        $this->station($id) ?? throw new \OutOfBoundsException();
        $context->scope(Context::SYSTEM_SCOPE, fn (Context $system) => $this->stationRepository->update([['id' => $id, 'active' => false]], $system));
    }

    /** Löschen nur, wenn die Station abgeschaltet ist und in keinem Arbeitsplatz steht. */
    public function deleteStation(string $id, Context $context): void
    {
        $this->forget();
        $station = $this->station($id) ?? throw new \OutOfBoundsException();
        if ($station['active']) {
            throw new \DomainException('Bitte die Station zuerst abschalten.');
        }
        $used = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM `ld_ordo_workspace_station` WHERE `station_id` = :id', ['id' => Uuid::fromHexToBytes($id)]);
        if ($used > 0) {
            throw new \DomainException('Die Station steht noch in einem Arbeitsplatz. Bitte sie dort zuerst entfernen.');
        }
        $context->scope(Context::SYSTEM_SCOPE, fn (Context $system) => $this->stationRepository->delete([['id' => $id]], $system));
    }

    /**
     * Arbeitsplatz anlegen oder ändern. `stationIds` in Reihenfolge (ersetzt die bisherigen), `roles` [{aclRoleId, mode, validUntil?, manual?}]
     * (ersetzt die bisherigen). Fehlt ein Schlüssel, bleibt der Teil unverändert.
     *
     * @param array<string, mixed> $data
     */
    public function saveWorkspace(array $data, Context $context): string
    {
        $this->forget();
        $id = $this->optionalId($data['id'] ?? null);
        $existing = $id ? $this->connection->fetchAssociative('SELECT `name`, `icon`, `position`, `active` FROM `ld_ordo_workspace` WHERE `id` = :id', ['id' => Uuid::fromHexToBytes($id)]) : null;
        if ($id && !$existing) {
            throw new \OutOfBoundsException();
        }
        $name = trim((string) ($data['name'] ?? $existing['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 80) {
            throw new \DomainException('Bitte einen Namen mit höchstens 80 Zeichen angeben.');
        }
        $icon = \array_key_exists('icon', $data) ? ($data['icon'] === null || $data['icon'] === '' ? null : (string) $data['icon']) : ($existing['icon'] ?? null);
        $icon = self::iconAlias($icon);
        if ($icon !== null && !preg_match(self::ICON, $icon)) {
            throw new \DomainException('Das Symbol ist ungültig.');
        }
        $id ??= Uuid::randomHex();
        $payload = [
            'id' => $id,
            'name' => $name,
            'icon' => $icon,
            'position' => (int) ($data['position'] ?? $existing['position'] ?? $this->nextPosition('ld_ordo_workspace')),
            'active' => (bool) ($data['active'] ?? $existing['active'] ?? true),
        ];
        if (\array_key_exists('homeTiles', $data)) {
            $payload['homeTiles'] = array_values((array) $data['homeTiles']);
        }

        $stations = \array_key_exists('stationIds', $data) ? $this->stationLinks($id, (array) $data['stationIds']) : null;
        $roles = \array_key_exists('roles', $data) ? $this->roleLinks($id, (array) $data['roles']) : null;

        $isNew = $existing === null || $existing === false;
        $this->connection->transactional(function () use ($context, $payload, $stations, $roles, $id, $isNew): void {
            $context->scope(Context::SYSTEM_SCOPE, function (Context $system) use ($payload, $stations, $roles, $id): void {
                $this->workspaceRepository->upsert([$payload], $system);
                if ($stations !== null) {
                    $this->replace($this->workspaceStationRepository, 'ld_ordo_workspace_station', $id, $stations, $system);
                }
                if ($roles !== null) {
                    $this->replace($this->workspaceRoleRepository, 'ld_ordo_workspace_role', $id, $roles, $system);
                }
            });
            if ($isNew) {
                $this->defaultMoveRules($id);
            }
        });

        return $id;
    }

    /**
     * Ab 1.52 (5.34.1): Ein neuer Arbeitsplatz bekommt beim Anlegen die Regel „→ jeder Arbeitsplatz mit `moveDefaultTarget`“ (`all`);
     * „eigene Stationen“ gilt ohne Zeile, `moveToAll` wirkt ohnehin für jeden Arbeitsplatz. Ohne Tabelle (älterer Stand) nichts.
     */
    private function defaultMoveRules(string $workspaceId): void
    {
        try {
            $targets = $this->connection->fetchFirstColumn(
                'SELECT `id` FROM `ld_ordo_workspace` WHERE `move_default_target` = 1 AND `id` <> :id',
                ['id' => Uuid::fromHexToBytes($workspaceId)],
            );
        } catch (\Throwable) {
            return;
        }
        $now = (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        foreach ($targets as $target) {
            $this->connection->executeStatement(
                'INSERT IGNORE INTO `ld_ordo_move_rule` (`id`, `from_workspace_id`, `to_workspace_id`, `scope`, `station_ids`, `updated_by`, `created_at`)
                 VALUES (:id, :from, :to, \'all\', NULL, :by, :now)',
                ['id' => Uuid::randomBytes(), 'from' => Uuid::fromHexToBytes($workspaceId), 'to' => $target, 'by' => 'Vorgabe (neuer Arbeitsplatz)', 'now' => $now],
            );
        }
    }

    public function deleteWorkspace(string $id, Context $context): void
    {
        $this->forget();
        if (!$this->connection->fetchOne('SELECT 1 FROM `ld_ordo_workspace` WHERE `id` = :id', ['id' => Uuid::fromHexToBytes($id)])) {
            throw new \OutOfBoundsException();
        }
        $context->scope(Context::SYSTEM_SCOPE, fn (Context $system) => $this->workspaceRepository->delete([['id' => $id]], $system));
    }

    /**
     * Eingerichtete Stationen (aktiv, Typ verfügbar), optional nur eines Typs (Stufe 2: Sammeln des Weges, Zähler, Listen).
     *
     * @return list<array<string, mixed>>
     */
    public function stations(?string $typeKey = null): array
    {
        return array_values(array_filter($this->loadStations(), fn (array $station): bool => $station['active']
            && ($typeKey === null || $station['typeKey'] === $typeKey) && $this->types->isAvailable($station['typeKey'])));
    }

    /** @return array<string, mixed>|null eine Station (auch inaktiv) */
    public function stationById(string $id): ?array
    {
        return $this->station($id);
    }

    /** @return list<array{id: string, name: string}> aktive Arbeitsplätze (Ziel für „Problem melden“, Wiedervorlage) */
    public function workspaceList(): array
    {
        return array_values(array_map(static fn (array $workspace): array => ['id' => $workspace['id'], 'name' => $workspace['name']],
            array_filter($this->loadWorkspaces(), static fn (array $workspace): bool => $workspace['active'])));
    }

    /**
     * Ab 1.52 (5.34): aktive Arbeitsplätze mit ihren Stations-IDs (Reihenfolge) und den Schaltern für „Verschieben“.
     *
     * @return list<array{id: string, name: string, position: int, stationIds: list<string>, moveToAll: bool, moveDefaultTarget: bool, fetchScope: string}>
     */
    public function activeWorkspaces(): array
    {
        $flags = [];
        try {
            foreach ($this->connection->fetchAllAssociative(
                'SELECT LOWER(HEX(`id`)) AS `id`, `move_to_all`, `move_default_target`, `fetch_scope` FROM `ld_ordo_workspace`',
            ) as $row) {
                $flags[$row['id']] = [(bool) $row['move_to_all'], (bool) $row['move_default_target'], (string) $row['fetch_scope']];
            }
        } catch (\Throwable) {
            // 1.53.7: `fetch_scope` fehlt vor der Migration 1795004870, die übrigen Spalten vor 1795004790
            try {
                foreach ($this->connection->fetchAllAssociative(
                    'SELECT LOWER(HEX(`id`)) AS `id`, `move_to_all`, `move_default_target` FROM `ld_ordo_workspace`',
                ) as $row) {
                    $flags[$row['id']] = [(bool) $row['move_to_all'], (bool) $row['move_default_target'], 'visited'];
                }
            } catch (\Throwable) {
            }
        }
        $result = [];
        foreach ($this->loadWorkspaces() as $workspace) {
            if ($workspace['active']) {
                $result[] = ['id' => $workspace['id'], 'name' => $workspace['name'], 'position' => $workspace['position'],
                    'stationIds' => $workspace['stationIds'], 'moveToAll' => $flags[$workspace['id']][0] ?? false,
                    'moveDefaultTarget' => $flags[$workspace['id']][1] ?? false, 'fetchScope' => $flags[$workspace['id']][2] ?? 'visited'];
            }
        }

        return $result;
    }

    /** @return list<array<string, mixed>> */
    private function loadStations(): array
    {
        if ($this->remember > 0) {
            return $this->remembered['stations'] ??= $this->readStations();
        }

        return $this->readStations();
    }

    /** @return list<array<string, mixed>> */
    private function readStations(): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`id`)) AS `id`, `type_key`, `plugin`, `name`, `short_name`, `icon`, `color`, `kind`, `config`, `active`, `hidden`,
                    `hide_when_empty`, `position`
             FROM `ld_ordo_station` ORDER BY `position`, `name`',
        );

        return array_map(static fn (array $row): array => [
            'id' => $row['id'],
            'typeKey' => $row['type_key'],
            'plugin' => $row['plugin'],
            'name' => $row['name'],
            'shortName' => $row['short_name'],
            'icon' => $row['icon'],
            'color' => $row['color'],
            'kind' => $row['kind'],
            'config' => $row['config'] ? (json_decode((string) $row['config'], true) ?: []) : [],
            'active' => (bool) $row['active'],
            'hidden' => (bool) $row['hidden'],
            'hideWhenEmpty' => (bool) $row['hide_when_empty'],
            'position' => (int) $row['position'],
        ], $rows);
    }

    /** @return array<string, mixed>|null */
    private function station(string $id): ?array
    {
        if (!Uuid::isValid($id)) {
            return null;
        }
        foreach ($this->loadStations() as $station) {
            if ($station['id'] === strtolower($id)) {
                return $station;
            }
        }

        return null;
    }

    /** @return list<array<string, mixed>> */
    private function loadWorkspaces(): array
    {
        if ($this->remember > 0) {
            return $this->remembered['workspaces'] ??= $this->readWorkspaces();
        }

        return $this->readWorkspaces();
    }

    /** @return list<array<string, mixed>> */
    private function readWorkspaces(): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`id`)) AS `id`, `name`, `icon`, `position`, `home_tiles`, `active` FROM `ld_ordo_workspace` ORDER BY `position`, `name`',
        );
        $links = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`workspace_id`)) AS `w`, LOWER(HEX(`station_id`)) AS `s` FROM `ld_ordo_workspace_station` ORDER BY `position`',
        );
        $roles = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`workspace_id`)) AS `w`, LOWER(HEX(`acl_role_id`)) AS `aclRoleId`, `mode`, `valid_until`, `manual`, `levels`,
                    (`valid_until` IS NOT NULL AND `valid_until` <= UTC_TIMESTAMP(3)) AS `expired`
             FROM `ld_ordo_workspace_role`',
        );
        $stationIds = [];
        foreach ($links as $link) {
            $stationIds[$link['w']][] = $link['s'];
        }
        $roleList = [];
        foreach ($roles as $role) {
            $roleList[$role['w']][] = [
                'aclRoleId' => $role['aclRoleId'],
                'mode' => $role['mode'],
                'validUntil' => $role['valid_until'] ? (new \DateTimeImmutable((string) $role['valid_until'], new \DateTimeZone('UTC')))->format(\DATE_ATOM) : null,
                'manual' => (bool) $role['manual'],
                'levels' => $role['levels'] ? array_values((array) json_decode((string) $role['levels'], true)) : [],
                'expired' => (bool) $role['expired'],
            ];
        }

        return array_map(static fn (array $row): array => [
            'id' => $row['id'],
            'name' => $row['name'],
            'icon' => $row['icon'],
            'position' => (int) $row['position'],
            'homeTiles' => $row['home_tiles'] ? (json_decode((string) $row['home_tiles'], true) ?: []) : [],
            'active' => (bool) $row['active'],
            'stationIds' => $stationIds[$row['id']] ?? [],
            'roles' => $roleList[$row['id']] ?? [],
        ], $rows);
    }

    /** Symbole, die es im Meteor-Satz nicht gibt, beim Speichern ersetzen (Testtag 15.12.: Checkliste nannte „regular-print“). */
    public const ICON_ALIASES = ['regular-print' => 'regular-printer'];

    public static function iconAlias(?string $icon): ?string
    {
        return $icon === null ? null : (self::ICON_ALIASES[$icon] ?? $icon);
    }

    /** @return array<string, string> Arbeitsplatz-ID => Modus aus den Rollen des Benutzers (edit vor view, abgelaufene ohne) */
    private function roleModes(?string $userId): array
    {
        if ($userId === null || !Uuid::isValid($userId)) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(wr.`workspace_id`)) AS `w`, wr.`mode`
             FROM `ld_ordo_workspace_role` wr
             INNER JOIN `acl_user_role` ur ON ur.`acl_role_id` = wr.`acl_role_id`
             WHERE ur.`user_id` = :user AND (wr.`valid_until` IS NULL OR wr.`valid_until` > UTC_TIMESTAMP(3))',
            ['user' => Uuid::fromHexToBytes($userId)],
        );
        $modes = [];
        foreach ($rows as $row) {
            if (($modes[$row['w']] ?? null) !== WorkspaceRoleDefinition::MODE_EDIT) {
                $modes[$row['w']] = $row['mode'] === WorkspaceRoleDefinition::MODE_EDIT ? WorkspaceRoleDefinition::MODE_EDIT : WorkspaceRoleDefinition::MODE_VIEW;
            }
        }

        return $modes;
    }

    /** @return array<string, string> Arbeitsplatz-ID => Modus einer Rolle (edit vor view, abgelaufene ohne) */
    private function modesOfRole(string $aclRoleId): array
    {
        $modes = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(`workspace_id`)) AS `w`, `mode` FROM `ld_ordo_workspace_role`
             WHERE `acl_role_id` = :role AND (`valid_until` IS NULL OR `valid_until` > UTC_TIMESTAMP(3))',
            ['role' => Uuid::fromHexToBytes($aclRoleId)],
        ) as $row) {
            if (($modes[$row['w']] ?? null) !== WorkspaceRoleDefinition::MODE_EDIT) {
                $modes[$row['w']] = $row['mode'] === WorkspaceRoleDefinition::MODE_EDIT ? WorkspaceRoleDefinition::MODE_EDIT : WorkspaceRoleDefinition::MODE_VIEW;
            }
        }

        return $modes;
    }

    /**
     * Prüft `config` gegen den Typ (5.12.2). Typ „Liste“: `workspace` (Route) und `entry` (Eintrag) kommen aus dem Schlüssel;
     * `opus.station`: `opusStationIds` (mindestens eine). Unbekannte Schlüssel bleiben (Plugin-eigene Einstellungen).
     *
     * @param array<string, mixed> $type
     * @param array<string, mixed> $config
     *
     * @return array<string, mixed>
     */
    /**
     * Station ohne Kostensatz, wenn der Benutzer kein EK-Recht hat (5.16.6).
     *
     * @param array<string, mixed> $station
     *
     * @return array<string, mixed>
     */
    public static function withoutCostRate(array $station, bool $purchase): array
    {
        if (!$purchase && \is_array($station['config'] ?? null)) {
            unset($station['config'][self::COST_RATE]);
        }

        return $station;
    }

    private function config(array $type, array $config): array
    {
        if (\strlen((string) json_encode($config)) > 8000) {
            throw new \DomainException('Die Einstellungen der Station sind zu groß.');
        }
        if (isset($type['entry'])) {
            $config['workspace'] = $type['workspace'];
            $config['entry'] = $type['entry'];
        }
        if ($type['key'] === 'ordo.supplier') {
            $supplierId = \is_string($config['supplierId'] ?? null) ? strtolower($config['supplierId']) : null;
            if (empty($config['internal']) && ($supplierId === null || !Uuid::isValid($supplierId))) {
                throw new \DomainException('Bitte einen Lieferanten wählen oder „INTERN“ ankreuzen.');
            }
            $config = !empty($config['internal']) ? ['internal' => true] + array_diff_key($config, ['supplierId' => 1]) : ['supplierId' => $supplierId] + $config;
        }
        if ($type['key'] === 'opus.station') {
            $ids = array_values(array_unique(array_map(strtolower(...), array_map('strval', (array) ($config['opusStationIds'] ?? [])))));
            if ($ids === [] || array_filter($ids, static fn (string $value): bool => !Uuid::isValid($value)) !== []) {
                throw new \DomainException('Bitte mindestens eine Opus-Station wählen.');
            }
            $config['opusStationIds'] = $ids;
        }

        return $config;
    }

    /** Offene Vorgänge einer Station: Ordo-Bereiche zählt der Server, sonst gilt der gemeldete Zähler; null = unbekannt. */
    private function openCount(array $station, mixed $count): ?int
    {
        $ordo = StationTypeRegistry::LIST_PREFIX . OrdoStationTypesSubscriber::ORDO_ROUTE . '/';
        if (str_starts_with($station['typeKey'], $ordo)) {
            $area = substr($station['typeKey'], \strlen($ordo));
            $states = $area === 'chef'
                ? array_values(array_diff(array_keys(PositionState::STATES), PositionState::FINISHED))
                : (PositionState::AREAS[$area] ?? []);
            if ($states === []) {
                return 0;
            }

            return (int) $this->connection->fetchOne(
                'SELECT COUNT(*) FROM `ld_ordo_position` p INNER JOIN `state_machine_state` s ON s.`id` = p.`state_id` WHERE s.`technical_name` IN (:states)',
                ['states' => $states],
                ['states' => ArrayParameterType::STRING],
            );
        }
        if ($count === null || $count === '' || !is_numeric($count)) {
            return null;
        }

        return max(0, (int) $count);
    }

    /** @return list<array<string, mixed>> */
    private function stationLinks(string $workspaceId, array $stationIds): array
    {
        $known = array_column($this->loadStations(), 'id');
        $links = [];
        foreach (array_values(array_unique(array_map(static fn ($value): string => strtolower((string) $value), $stationIds))) as $position => $stationId) {
            if (!\in_array($stationId, $known, true)) {
                throw new \DomainException('Eine gewählte Station gibt es nicht mehr. Bitte die Seite neu laden.');
            }
            $links[] = ['id' => Uuid::randomHex(), 'workspaceId' => $workspaceId, 'stationId' => $stationId, 'position' => $position];
        }

        return $links;
    }

    /** @return list<array<string, mixed>> */
    private function roleLinks(string $workspaceId, array $roles): array
    {
        $links = [];
        $seen = [];
        foreach ($roles as $role) {
            $roleId = strtolower((string) ($role['aclRoleId'] ?? ''));
            if (!Uuid::isValid($roleId) || isset($seen[$roleId])) {
                continue;
            }
            if (!$this->connection->fetchOne('SELECT 1 FROM `acl_role` WHERE `id` = :id AND `deleted_at` IS NULL', ['id' => Uuid::fromHexToBytes($roleId)])) {
                throw new \DomainException('Eine gewählte Rolle gibt es nicht mehr. Bitte die Seite neu laden.');
            }
            $mode = ($role['mode'] ?? WorkspaceRoleDefinition::MODE_EDIT) === WorkspaceRoleDefinition::MODE_VIEW ? WorkspaceRoleDefinition::MODE_VIEW : WorkspaceRoleDefinition::MODE_EDIT;
            // Zusatzstufen nur bei Bearbeiten (Vertrag 1.23, 5.14.4)
            $levels = $mode === WorkspaceRoleDefinition::MODE_EDIT
                ? array_values(array_unique(array_filter(array_map('strval', (array) ($role['levels'] ?? [])), static fn (string $key): bool => (bool) preg_match('/^[a-z0-9_]{1,32}$/', $key))))
                : [];
            $validUntil = null;
            if (!empty($role['validUntil'])) {
                try {
                    $validUntil = (new \DateTimeImmutable((string) $role['validUntil']))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.v');
                } catch (\Exception) {
                    throw new \DomainException('Das Enddatum der Rolle ist ungültig.');
                }
            }
            $seen[$roleId] = true;
            $links[] = [
                'id' => Uuid::randomHex(),
                'workspaceId' => $workspaceId,
                'aclRoleId' => $roleId,
                'mode' => $mode,
                'validUntil' => $validUntil,
                // abgelöst durch ld_ordo_role.manual (Vertrag 1.23, 5.14.1): wird nicht mehr gesetzt
                'manual' => false,
                'levels' => $levels,
            ];
        }

        return $links;
    }

    /** @param list<array<string, mixed>> $rows */
    private function replace(EntityRepository $repository, string $table, string $workspaceId, array $rows, Context $context): void
    {
        $old = $this->connection->fetchFirstColumn(
            'SELECT LOWER(HEX(`id`)) FROM `' . $table . '` WHERE `workspace_id` = :id',
            ['id' => Uuid::fromHexToBytes($workspaceId)],
        );
        if ($old !== []) {
            $repository->delete(array_map(static fn (string $id): array => ['id' => $id], $old), $context);
        }
        if ($rows !== []) {
            $repository->create($rows, $context);
        }
    }

    private function nextPosition(string $table): int
    {
        return (int) $this->connection->fetchOne('SELECT COALESCE(MAX(`position`), -1) + 1 FROM `' . $table . '`');
    }

    private function optionalId(mixed $id): ?string
    {
        if ($id === null || $id === '') {
            return null;
        }
        if (!\is_string($id) || !Uuid::isValid($id)) {
            throw new \OutOfBoundsException();
        }

        return strtolower($id);
    }

    /** @param array<string, mixed> $data */
    private function nullableString(array $data, string $key, ?array $existing, int $max, string $error): ?string
    {
        if (!\array_key_exists($key, $data)) {
            return $existing[$key] ?? null;
        }
        $value = trim((string) $data[$key]);
        if ($value === '') {
            return null;
        }
        if (mb_strlen($value) > $max) {
            throw new \DomainException($error);
        }

        return $value;
    }
}
