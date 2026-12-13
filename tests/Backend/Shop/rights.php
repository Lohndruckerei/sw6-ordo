<?php
/*
 * Stationen Stufe 3 „Rechte“ (Vertrag admin-api.md 1.23, 5.14) im laufenden Shop prüfen – nicht Teil von check-all, nur nach
 * `plugin:update LdOrdo` (Migration 1795002900) im Hauptordner, als www-data (Cache):
 *   docker exec -i -u www-data shopware bash -c 'umask 002; php' < tests/Backend/Shop/rights.php
 * Kernel-Skript: ruft Ordos Controller direkt mit einem Admin- bzw. Benutzer-Kontext auf (Rechte des Benutzers = Rechte seiner Rolle aus
 * der Datenbank). Keine Anmeldung, kein Passwort: Test-Benutzer bekommen einen Zufalls-Hash, der nirgends steht.
 * Legt sechs Test-Rollen „T3 …“ (von Ordo verwaltet) mit je einem Test-Benutzer und sechs Arbeitsplätze „T3 …“ an, übernimmt die Rechte und
 * prüft je Rolle: sieht nur Zugewiesenes (`stations/mine`), kann nicht einrichten (403, kein `*.admin`/`*.purchase`/`ld_ordo.setup`/`refund`,
 * kein `acl_role:create`). Dazu: fremde Rolle bleibt unberührt, von Hand ergänztes Recht bleibt, Vertretung läuft ab (Aufgabe
 * ld_ordo.role_expiry), „Rolle von Hand pflegen“ schützt. Räumt danach alles ab (mit `KEEP=1` bleibt alles stehen).
 */
use Lohndruckerei\Ordo\Core\Ordo\Station\Api\StationController;
use Shopware\Core\Framework\Adapter\Kernel\KernelFactory;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Plugin\KernelPluginLoader\DbalKernelPluginLoader;
use Shopware\Core\Kernel;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\HttpFoundation\Request;

chdir('/var/www/html');
$classLoader = require '/var/www/html/vendor/autoload.php';
(new Dotenv())->usePutenv()->bootEnv('/var/www/html/.env');
$kernel = KernelFactory::create(environment: 'prod', debug: false, classLoader: $classLoader,
    pluginLoader: new DbalKernelPluginLoader($classLoader, null, Kernel::getConnection()));
$kernel->boot();
/** @var StationController $controller */
$controller = $kernel->getContainer()->get(StationController::class);

$pdo = new PDO('mysql:host=127.0.0.1;dbname=shopware;charset=utf8mb4', 'root', 'root', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$fail = 0;
function check(string $label, bool $ok, string $detail = ''): void { global $fail; echo ($ok ? 'OK   ' : 'FEHL ') . $label . ($detail !== '' ? "  ($detail)" : '') . "\n"; if (!$ok) { $fail++; } }
$hex = fn () => bin2hex(random_bytes(16));

$adminSource = new AdminApiSource(null);
$adminSource->setIsAdmin(true);
$adminContext = new Context($adminSource);
/** Controller-Aufruf wie über die Route: [Status, Antwort] */
$call = function (string $method, ?array $body, Context $context) use ($controller): array {
    $args = match ($method) {
        'setup', 'mine' => [$context],
        default => [new Request([], $body ?? []), $context],
    };
    $response = $controller->{$method}(...$args);
    return [$response->getStatusCode(), json_decode((string) $response->getContent(), true)];
};
$a = $adminContext;
$api = function (string $m, string $path, ?array $body, Context $context) use ($call): array {
    $method = match ($path) {
        '/_action/ld-ordo/stations/setup' => 'setup',
        '/_action/ld-ordo/stations/mine' => 'mine',
        '/_action/ld-ordo/station' => 'saveStation',
        '/_action/ld-ordo/workspace' => 'saveWorkspace',
        '/_action/ld-ordo/role' => 'saveRole',
        '/_action/ld-ordo/roles/apply' => 'applyRoles',
    };
    return $call($method, $body, $context);
};

$users = [];
function makeUser(PDO $pdo, string $name): string {
    global $users;
    $id = bin2hex(random_bytes(16));
    $locale = $pdo->query("SELECT locale_id FROM user WHERE username = 'admin'")->fetchColumn();
    $pdo->prepare('INSERT INTO user (id, username, password, first_name, last_name, email, active, admin, locale_id, time_zone, created_at)
        VALUES (UNHEX(?), ?, ?, ?, ?, ?, 1, 0, ?, ?, NOW(3))')
        ->execute([$id, $name, password_hash(bin2hex(random_bytes(24)), PASSWORD_BCRYPT), 'T3', $name, $name . '@t3.invalid', $locale, 'Europe/Berlin']);
    $users[] = $id;
    return $id;
}
/** Kontext eines Benutzers mit den Rechten seiner Rollen (wie Shopware sie beim Anmelden lädt). */
function userContext(PDO $pdo, string $userId): Context {
    $stmt = $pdo->prepare('SELECT r.privileges FROM acl_user_role ur JOIN acl_role r ON r.id = ur.acl_role_id WHERE ur.user_id = UNHEX(?)');
    $stmt->execute([$userId]);
    $privileges = [];
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $json) { array_push($privileges, ...(json_decode((string) $json, true) ?: [])); }
    $source = new AdminApiSource($userId);
    $source->setPermissions(array_values(array_unique($privileges)));
    return new Context($source);
}
function rolePrivileges(PDO $pdo, string $roleId): array {
    $stmt = $pdo->prepare('SELECT privileges FROM acl_role WHERE id = UNHEX(?)');
    $stmt->execute([$roleId]);
    return json_decode((string) $stmt->fetchColumn(), true) ?: [];
}

$roleIds = [];
$workspaceIds = [];
$stationIds = [];
$stamp = substr($hex(), 0, 6);
try {
    [$s, $setup] = $api('GET', '/_action/ld-ordo/stations/setup', null, $a);
    check('Einrichtung lädt mit Rollen und Stationsrechten', $s === 200 && isset($setup['roles'][0]['managed'], $setup['stations'][0]['privileges']), "HTTP $s");
    $byType = [];
    foreach ($setup['stations'] as $station) { $byType[$station['typeKey']] ??= $station['id']; }
    $need = [
        'list:ld.ordo.workspace/chef' => 'T3 Leitstand', 'list:ld.ordo.workspace/service' => 'T3 Kundenservice',
        'list:ld.proba.workspace/pruefung' => 'T3 Prüfen', 'list:ld.ordo.workspace/shipping' => 'T3 Versand',
        'list:ld.vectura.dispatch/ship' => 'T3 Paketschein', 'list:ld.pecunia.workspace/zahlungen' => 'T3 Zahlungen',
        'ordo.goods_in' => 'T3 Wareneingang',
    ];
    foreach ($need as $type => $name) {
        if (isset($byType[$type])) { continue; }
        [$s, $d] = $api('POST', '/_action/ld-ordo/station', ['typeKey' => $type, 'name' => $name], $a);
        check("Station $name angelegt", $s === 200, "HTTP $s " . substr(json_encode($d), 0, 160));
        if (isset($d['id'])) { $byType[$type] = $d['id']; $stationIds[] = $d['id']; }
    }
    $opus = $byType['opus.station'] ?? null;

    // Sechs Rollen (KONZEPT-STATIONEN §5), von Ordo verwaltet
    $names = ['chef' => 'Chef', 'service' => 'Kundenservice', 'artwork' => 'Datenprüfung', 'production' => 'Produktion', 'logistics' => 'Logistik', 'accounting' => 'Buchhaltung'];
    $role = [];
    foreach ($names as $key => $name) {
        [$s, $d] = $api('POST', '/_action/ld-ordo/role', ['name' => "T3 $name $stamp"], $a);
        check("Rolle T3 $name angelegt", $s === 200 && isset($d['id']), "HTTP $s");
        $role[$key] = $d['id'];
        $roleIds[] = $d['id'];
    }
    $ws = [
        'service' => ['T3 Kundenservice', [$byType['list:ld.ordo.workspace/service'], $byType['ordo.goods_in']]],
        'artwork' => ['T3 Datenprüfung', [$byType['list:ld.proba.workspace/pruefung']]],
        'production' => ['T3 Produktion', array_values(array_filter([$opus]))],
        'logistics' => ['T3 Logistik', [$byType['list:ld.ordo.workspace/shipping'], $byType['list:ld.vectura.dispatch/ship']]],
        'accounting' => ['T3 Buchhaltung', [$byType['list:ld.pecunia.workspace/zahlungen']]],
        'chef' => ['T3 Leitstand', [$byType['list:ld.ordo.workspace/chef']]],
    ];
    foreach ($ws as $key => [$name, $stations]) {
        $roles = [['aclRoleId' => $role[$key], 'mode' => 'edit', 'levels' => $key === 'artwork' ? ['handover'] : []]];
        if ($key !== 'service') { $roles[] = ['aclRoleId' => $role['service'], 'mode' => 'view']; }
        if ($key !== 'chef') { $roles[] = ['aclRoleId' => $role['chef'], 'mode' => 'edit']; }
        [$s, $d] = $api('POST', '/_action/ld-ordo/workspace', ['name' => "$name $stamp", 'stationIds' => $stations, 'roles' => $roles], $a);
        check("Arbeitsplatz $name angelegt", $s === 200, "HTTP $s " . substr(json_encode($d), 0, 160));
        $workspaceIds[$key] = $d['id'] ?? null;
    }

    // fremde Rolle (von Hand gepflegt) an einem Arbeitsplatz: darf sich nicht ändern
    $foreign = $pdo->query("SELECT LOWER(HEX(r.id)) FROM acl_role r LEFT JOIN ld_ordo_role o ON o.acl_role_id = r.id WHERE o.id IS NULL AND r.deleted_at IS NULL ORDER BY r.name LIMIT 1")->fetchColumn();
    $foreignBefore = rolePrivileges($pdo, $foreign);
    $wr = $pdo->query("SELECT LOWER(HEX(acl_role_id)) r, mode, levels FROM ld_ordo_workspace_role WHERE workspace_id = UNHEX('{$workspaceIds['production']}')")->fetchAll(PDO::FETCH_ASSOC);
    $roles = array_map(fn ($row) => ['aclRoleId' => $row['r'], 'mode' => $row['mode'], 'levels' => json_decode((string) $row['levels'], true) ?: []], $wr);
    $roles[] = ['aclRoleId' => $foreign, 'mode' => 'edit'];
    $api('POST', '/_action/ld-ordo/workspace', ['id' => $workspaceIds['production'], 'roles' => $roles], $a);

    [$s, $d] = $api('POST', '/_action/ld-ordo/roles/apply', ['expansion' => [], 'required' => ['language:read', 'locale:read']], $a);
    check('Rechte übernommen', $s === 200 && count($d['roles'] ?? []) >= 6, "HTTP $s");
    check('fremde Rolle unverändert', rolePrivileges($pdo, $foreign) === $foreignBefore);

    $p = array_map(fn ($id) => rolePrivileges($pdo, $id), $role);
    $has = fn (string $key, string $priv) => in_array($priv, $p[$key], true);
    check('Datenprüfung: Proba bearbeiten + übergeben', $has('artwork', 'ld_proba.editor') && $has('artwork', 'ld_proba.release'));
    check('Produktion: Opus Werker, kein Proba-Bearbeiten', $opus === null || ($has('production', 'ld_opus.worker') && !$has('production', 'ld_proba.editor')));
    check('Logistik: Versand Ordo + Vectura', $has('logistics', 'ld_ordo.shipping') && $has('logistics', 'ld_vectura.ship'));
    check('Kundenservice: Service bearbeiten, Proba nur ansehen', $has('service', 'ld_ordo.service') && $has('service', 'ld_proba.viewer') && !$has('service', 'ld_proba.editor'));
    check('Buchhaltung: Pecunia ansehen + übergeben, nie Erstattung, Funktionsrechte nur von Hand', $has('accounting', 'ld_pecunia.viewer') && $has('accounting', 'ld_pecunia.handover') && !$has('accounting', 'ld_pecunia.refund') && !$has('accounting', 'ld_pecunia.payment') && !$has('accounting', 'ld_pecunia.dunning'));
    check('Chef: Leitstand', $has('chef', 'ld_ordo.chef'));
    check('Pflichtrechte drin', $has('artwork', 'language:read'));
    foreach ($p as $key => $list) {
        $bad = array_values(array_filter($list, fn ($x) => preg_match('/\.(admin|purchase)$/', $x) || in_array($x, ['ld_ordo.setup', 'ld_pecunia.refund', 'ld_ordo.payment_release'], true)));
        check("$key: nichts zum Einrichten, kein EK", $bad === [], implode(',', $bad));
    }

    // je Rolle ein Benutzer: sieht nur Zugewiesenes, kann nicht einrichten
    $expect = [
        'chef' => null, // Leitstand sieht alles
        'service' => ['T3 Kundenservice', 'T3 Datenprüfung', 'T3 Produktion', 'T3 Logistik', 'T3 Buchhaltung', 'T3 Leitstand'],
        'artwork' => ['T3 Datenprüfung'], 'production' => ['T3 Produktion'], 'logistics' => ['T3 Logistik'], 'accounting' => ['T3 Buchhaltung'],
    ];
    foreach ($names as $key => $name) {
        $userId = makeUser($pdo, "t3-$key-$stamp");
        $pdo->prepare('INSERT INTO acl_user_role (user_id, acl_role_id, created_at) VALUES (UNHEX(?), UNHEX(?), NOW(3))')->execute([$userId, $role[$key]]);
        $u = userContext($pdo, $userId);
        [$s, $mine] = $api('GET', '/_action/ld-ordo/stations/mine', null, $u);
        $seen = array_values(array_filter(array_map(fn ($w) => preg_replace('/ ' . $stamp . '$/', '', $w['name']), $mine['workspaces'] ?? []), fn ($n) => str_starts_with($n, 'T3 ')));
        $modes = array_column($mine['workspaces'] ?? [], 'mode', 'name');
        if ($expect[$key] === null) {
            check("$name sieht alle T3-Arbeitsplätze", count($seen) === 6, implode(', ', $seen));
        } else {
            $want = $expect[$key]; sort($want); sort($seen);
            check("$name sieht nur Zugewiesenes", $seen === $want, implode(', ', $seen));
        }
        if ($key === 'service') {
            check('Kundenservice: Datenprüfung nur ansehen', ($modes["T3 Datenprüfung $stamp"] ?? null) === 'view');
        }
        [$s] = $api('GET', '/_action/ld-ordo/stations/setup', null, $u);
        check("$name: Einrichtung gesperrt", $s === 403, "HTTP $s");
        [$s] = $api('POST', '/_action/ld-ordo/role', ['name' => 'darf nicht'], $u);
        check("$name: keine Rolle anlegen", $s === 403, "HTTP $s");
        check("$name: keine Shopware-Rolle anlegen oder Benutzer ändern", !$u->isAllowed('acl_role:create') && !$u->isAllowed('acl_role:update') && !$u->isAllowed('user:update'));
    }

    // von Hand ergänztes Recht bleibt, wenn Ordo neu übernimmt
    $pdo->prepare('UPDATE acl_role SET privileges = JSON_ARRAY_APPEND(privileges, "$", "ld_mensura.purchase") WHERE id = UNHEX(?)')->execute([$role['production']]);
    $api('POST', '/_action/ld-ordo/workspace', ['id' => $workspaceIds['production'], 'stationIds' => array_values(array_filter([$opus, $byType['list:ld.proba.workspace/pruefung']]))], $a);
    $api('POST', '/_action/ld-ordo/roles/apply', ['expansion' => []], $a);
    $after = rolePrivileges($pdo, $role['production']);
    check('von Hand ergänzt bleibt (ld_mensura.purchase)', in_array('ld_mensura.purchase', $after, true));
    check('neue Station kommt dazu (Proba bearbeiten)', in_array('ld_proba.editor', $after, true));

    // Vertretung mit Enddatum: Logistik vertritt Produktion bis morgen, dann abgelaufen
    $wr = $pdo->query("SELECT LOWER(HEX(acl_role_id)) r, mode, levels FROM ld_ordo_workspace_role WHERE workspace_id = UNHEX('{$workspaceIds['artwork']}')")->fetchAll(PDO::FETCH_ASSOC);
    $roles = array_map(fn ($row) => ['aclRoleId' => $row['r'], 'mode' => $row['mode'], 'levels' => json_decode((string) $row['levels'], true) ?: []], $wr);
    $roles[] = ['aclRoleId' => $role['logistics'], 'mode' => 'edit', 'validUntil' => (new DateTime('+1 day'))->format(DATE_ATOM)];
    $api('POST', '/_action/ld-ordo/workspace', ['id' => $workspaceIds['artwork'], 'roles' => $roles], $a);
    $api('POST', '/_action/ld-ordo/roles/apply', ['expansion' => []], $a);
    check('Vertretung: Logistik darf Proba bearbeiten', in_array('ld_proba.editor', rolePrivileges($pdo, $role['logistics']), true));
    $pdo->prepare('UPDATE ld_ordo_workspace_role SET valid_until = UTC_TIMESTAMP(3) - INTERVAL 1 MINUTE WHERE workspace_id = UNHEX(?) AND acl_role_id = UNHEX(?)')->execute([$workspaceIds['artwork'], $role['logistics']]);
    exec('cd /var/www/html && bin/console scheduled-task:run-single ld_ordo.role_expiry 2>&1', $out, $code);
    $out = array_slice(array_filter($out), -2);
    $logistics = rolePrivileges($pdo, $role['logistics']);
    check('Vertretung abgelaufen: Recht weg (Aufgabe)', $code === 0 && !in_array('ld_proba.editor', $logistics, true) && in_array('ld_vectura.ship', $logistics, true), implode(' ', $out));

    // Häkchen „Rolle von Hand pflegen“: Ordo fasst sie nicht mehr an
    $api('POST', '/_action/ld-ordo/role', ['id' => $role['accounting'], 'manual' => true], $a);
    $before = rolePrivileges($pdo, $role['accounting']);
    $api('POST', '/_action/ld-ordo/workspace', ['id' => $workspaceIds['accounting'], 'stationIds' => [$byType['list:ld.pecunia.workspace/zahlungen'], $byType['list:ld.proba.workspace/pruefung']]], $a);
    $api('POST', '/_action/ld-ordo/roles/apply', ['expansion' => []], $a);
    check('von Hand gepflegt: unverändert', rolePrivileges($pdo, $role['accounting']) === $before);
} finally {
    if (getenv('KEEP') !== '1') {
        foreach ($workspaceIds as $id) { if ($id) { $pdo->exec("DELETE FROM ld_ordo_workspace WHERE id = UNHEX('$id')"); } }
        foreach ($stationIds as $id) { $pdo->exec("DELETE FROM ld_ordo_station WHERE id = UNHEX('$id')"); }
        foreach ($roleIds as $id) { $pdo->exec("DELETE FROM acl_user_role WHERE acl_role_id = UNHEX('$id')"); $pdo->exec("DELETE FROM acl_role WHERE id = UNHEX('$id')"); }
        foreach ($users as $id) { $pdo->exec("DELETE FROM user WHERE id = UNHEX('$id')"); }
        echo "aufgeräumt\n";
    }
}
echo $fail ? "✗ $fail Prüfungen fehlgeschlagen\n" : "✓ Rechte (Stufe 3) im Shop: alles in Ordnung\n";
