<?php
/*
 * B1 „Keine Sackgassen“ und B2 Mail-Übersicht (Vertrag 1.40, admin-api.md 5.23) im laufenden Shop prüfen – nicht Teil von check-all,
 * im Hauptordner nach `cache:clear`, als www-data:
 *   docker exec -i -u www-data shopware bash -c 'umask 002; php' < tests/Backend/Shop/sackgassen.php
 * Prüft die Verdrahtung und die SQL-Abfragen an echten Daten: Mail-Protokoll (`MailSentEvent` → `mail_sent`), Zustellproblem aus Vectura
 * (`shipment_problem`, `delivered` erledigt), „Beim Lieferanten stornieren“ (`supplier_cancel`, an einer Position mit kurz umgehängter
 * Lieferantenbestellung), Liste „Hängt seit mehr als 2 Tagen“ und Widget. Räumt alles ab, was es anlegt.
 */
use Lohndruckerei\Ordo\Event\PositionStateChangedEvent;
use Lohndruckerei\Ordo\Service\TaskRules;
use Lohndruckerei\Ordo\Service\TaskService;
use Shopware\Core\Content\MailTemplate\Service\Event\MailSentEvent;
use Shopware\Core\Framework\Adapter\Kernel\KernelFactory;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Plugin\KernelPluginLoader\DbalKernelPluginLoader;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Kernel;
use Symfony\Component\Dotenv\Dotenv;

chdir('/var/www/html');
$classLoader = require '/var/www/html/vendor/autoload.php';
(new Dotenv())->usePutenv()->bootEnv('/var/www/html/.env');
$kernel = KernelFactory::create(environment: 'prod', debug: false, classLoader: $classLoader,
    pluginLoader: new DbalKernelPluginLoader($classLoader, null, Kernel::getConnection()));
$kernel->boot();
$container = $kernel->getContainer();
$db = Kernel::getConnection();
$dispatcher = $container->get('event_dispatcher');
$context = Context::createDefaultContext();
$fail = 0;
function check(string $label, bool $ok, string $detail = ''): void { global $fail; echo ($ok ? 'OK   ' : 'FEHL ') . $label . ($detail !== '' ? "  ($detail)" : '') . "\n"; if (!$ok) { $fail++; } }

$file = $db->fetchAssociative(
    'SELECT LOWER(HEX(oo.id)) AS id, LOWER(HEX(oo.order_id)) AS orderId, oc.email FROM ld_ordo_order oo
     JOIN order_customer oc ON oc.order_id = oo.order_id AND oc.order_version_id = UNHEX(\'0fa91ce3e96a4bc2be4bd9ce752c3425\')
     ORDER BY oo.created_at DESC LIMIT 1'
);
check('Akte mit Kunde gefunden', $file !== false);
$marker = 'B1-Test ' . bin2hex(random_bytes(3));

// B2: MailSentEvent → Protokoll mail_sent
$dispatcher->dispatch(new MailSentEvent($marker . ' Kunde', [$file['email'] => 'Kunde'], ['text/html' => '<p>x</p>'], $context,
    'state_enter.order_transaction.state.paid', [], ['order' => ['id' => $file['orderId']]]));
$dispatcher->dispatch(new MailSentEvent($marker . ' Lieferant', ['einkauf@example.org' => 'Einkauf'], [], $context, null, ['orderId' => $file['orderId']], []));
$dispatcher->dispatch(new MailSentEvent($marker . ' ohne Bestellung', ['x@example.org' => 'X'], [], $context, null, [], []));
$rows = $db->fetchAllAssociative('SELECT message, payload FROM ld_ordo_event WHERE type = \'mail_sent\' AND message LIKE :m ORDER BY created_at', ['m' => '%' . $marker . '%']);
check('mail_sent: zwei Einträge (ohne Bestellung keiner)', count($rows) === 2, (string) count($rows));
$p0 = json_decode((string) ($rows[0]['payload'] ?? '{}'), true);
$p1 = json_decode((string) ($rows[1]['payload'] ?? '{}'), true);
check('mail_sent: an den Kunden erkannt', ($p0['toCustomer'] ?? null) === true && str_starts_with((string) $rows[0]['message'], 'Mail an den Kunden: '), (string) ($rows[0]['message'] ?? ''));
check('mail_sent: Auslöser und kein Inhalt', ($p0['eventName'] ?? null) === 'state_enter.order_transaction.state.paid' && !isset($p0['contents']));
check('mail_sent: Lieferant nicht an den Kunden', ($p1['toCustomer'] ?? null) === false, (string) ($rows[1]['message'] ?? ''));
$db->executeStatement('DELETE FROM ld_ordo_event WHERE type = \'mail_sent\' AND message LIKE :m', ['m' => '%' . $marker . '%']);
$real = (int) $db->fetchOne('SELECT COUNT(*) FROM ld_ordo_event WHERE type = \'mail_sent\'');
echo "     (echte mail_sent-Einträge bisher: $real)\n";

// B1: Zustellproblem aus Vectura
$class = 'Lohndruckerei\Vectura\Event\ShipmentStatusEvent';
if (class_exists($class)) {
    $shipmentId = Uuid::randomHex();
    $payload = ['shipmentId' => $shipmentId, 'orderId' => $file['orderId'], 'trackingCodes' => ['TEST' . substr($shipmentId, 0, 6)],
        'carrierName' => 'DHL', 'trackingStatus' => 'delivery_failed', 'eventId' => Uuid::randomHex(), 'lineItems' => []];
    $dispatcher->dispatch(new $class('ld_vectura.shipment.exception', $payload, $context));
    $task = $db->fetchAssociative('SELECT LOWER(HEX(id)) AS id, status, area FROM ld_ordo_task WHERE type = :t AND dedupe_key = :k',
        ['t' => TaskRules::SHIPMENT_PROBLEM, 'k' => TaskRules::shipmentProblemKey($shipmentId)]);
    check('shipment_problem angelegt (Kundenservice)', $task !== false && $task['status'] === 'open' && $task['area'] === 'service');
    $dispatcher->dispatch(new $class('ld_vectura.shipment.delivered', ['eventId' => Uuid::randomHex(), 'trackingStatus' => 'delivered'] + $payload, $context));
    $status = $db->fetchOne('SELECT status FROM ld_ordo_task WHERE type = :t AND dedupe_key = :k', ['t' => TaskRules::SHIPMENT_PROBLEM, 'k' => TaskRules::shipmentProblemKey($shipmentId)]);
    check('shipment_problem durch delivered erledigt', $status === 'done', (string) $status);
    if ($task !== false) {
        $db->executeStatement('DELETE FROM ld_ordo_event WHERE JSON_UNQUOTE(JSON_EXTRACT(payload, \'$.taskId\')) = :id', ['id' => $task['id']]);
        $db->executeStatement('DELETE FROM ld_ordo_task WHERE id = UNHEX(:id)', ['id' => $task['id']]);
    }
} else {
    echo "     (Vectura nicht installiert – Zustellproblem übersprungen)\n";
}

// B1: Beim Lieferanten stornieren (Position kurz an eine gesendete Lieferantenbestellung gehängt)
$listeners = array_map(static fn ($l): string => is_array($l) ? $l[0]::class . '::' . $l[1] : 'closure', $dispatcher->getListeners(PositionStateChangedEvent::class));
check('TaskSubscriber hört auf PositionStateChangedEvent', (bool) array_filter($listeners, static fn (string $l): bool => str_contains($l, 'TaskSubscriber')));
$position = $db->fetchAssociative('SELECT LOWER(HEX(p.id)) AS id, LOWER(HEX(p.ordo_order_id)) AS ordoOrderId, p.supplier_order_id FROM ld_ordo_position p
    JOIN state_machine_state s ON s.id = p.state_id WHERE s.technical_name NOT IN (\'shipped\', \'delivered\', \'cancelled\') LIMIT 1');
$supplierOrder = $db->fetchOne('SELECT id FROM ld_ordo_supplier_order WHERE status IN (\'sent\', \'confirmed\') LIMIT 1');
// TaskService ist nicht öffentlich: über den Hörer TaskSubscriber holen
$taskService = null;
foreach ($dispatcher->getListeners(PositionStateChangedEvent::class) as $listener) {
    if (is_array($listener) && str_contains($listener[0]::class, 'TaskSubscriber')) {
        $taskService = (new ReflectionProperty($listener[0], 'tasks'))->getValue($listener[0]);
    }
}
check('TaskService erreichbar', $taskService instanceof TaskService);
if ($position !== false && $supplierOrder !== false && $taskService instanceof TaskService) {
    $db->executeStatement('UPDATE ld_ordo_position SET supplier_order_id = :so WHERE id = UNHEX(:id)', ['so' => $supplierOrder, 'id' => $position['id']]);
    try {
        $taskId = $taskService->raiseSupplierCancel($position['id'], $position['ordoOrderId'], 'supplier_ordered');
        $row = $taskId !== null ? $db->fetchAssociative('SELECT type, area, JSON_UNQUOTE(JSON_EXTRACT(data, \'$.supplierOrderNumber\')) AS number FROM ld_ordo_task WHERE id = UNHEX(:id)', ['id' => $taskId]) : false;
        check('supplier_cancel angelegt mit Bestellnummer', $row !== false && $row['type'] === 'supplier_cancel' && $row['number'] !== null, (string) ($row['number'] ?? ''));
        check('supplier_cancel nicht aus „Für Produktion frei“', $taskService->raiseSupplierCancel($position['id'], $position['ordoOrderId'], 'released') === null);
        if ($taskId !== null) {
            $db->executeStatement('DELETE FROM ld_ordo_event WHERE JSON_UNQUOTE(JSON_EXTRACT(payload, \'$.taskId\')) = :id', ['id' => $taskId]);
            $db->executeStatement('DELETE FROM ld_ordo_task WHERE id = UNHEX(:id)', ['id' => $taskId]);
        }
    } finally {
        $db->executeStatement('UPDATE ld_ordo_position SET supplier_order_id = :so WHERE id = UNHEX(:id)', ['so' => $position['supplier_order_id'], 'id' => $position['id']]);
    }
} else {
    echo "     (keine offene Position bzw. gesendete Lieferantenbestellung – supplier_cancel übersprungen)\n";
}

// B1: Hängt seit mehr als 2 Tagen
$response = $container->get(Lohndruckerei\Ordo\Core\Ordo\Insight\Api\InsightController::class)->statistics('stale', new Symfony\Component\HttpFoundation\Request(), $context);
$stale = json_decode((string) $response->getContent(), true) ?: [];
check('Route statistics/stale antwortet 200', $response->getStatusCode() === 200, (string) $response->getStatusCode());
check('Liste „Hängt“ lesbar', isset($stale['count'], $stale['items']) && $stale['days'] === 2, $stale['count'] . ' Einträge');
$sorted = array_column($stale['items'], 'days');
$copy = $sorted;
rsort($copy);
check('älteste zuerst, alle > 2 Arbeitstage', $sorted === $copy && min($sorted ?: [3]) > 2);
foreach (array_slice($stale['items'], 0, 5) as $item) {
    echo sprintf("     %-10s %-22s %2d AT  %s  %s\n", $item['kind'], $item['number'] ?? '–', $item['days'], $item['stateName'] ?? $item['state'], mb_substr((string) ($item['lastText'] ?? ''), 0, 50));
}

echo $fail === 0 ? "✓ alles bestanden\n" : "✗ $fail Prüfungen fehlgeschlagen\n";
exit($fail === 0 ? 0 : 1);
