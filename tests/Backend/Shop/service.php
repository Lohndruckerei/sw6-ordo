<?php
/*
 * Stationen Stufe 6 „Kundenservice“ (Vertrag admin-api.md 1.26, 5.17; Store-API 0.4) im laufenden Shop prüfen – nicht Teil von
 * check-all, nur nach `plugin:update LdOrdo` (Migrationen 1795003200–3500) im Hauptordner, als www-data:
 *   docker exec -i -u www-data shopware bash -c 'umask 002; php' < tests/Backend/Shop/service.php
 * Ablauf: Testkunde bestellt 2 Artikel → Kundenanfrage im Konto (Store-API, Selbstbedienung, zu kurz → 400) und als Gast (Bestellnummer +
 * Mail) → Aufgaben `customer_inquiry` → Antwort im Admin → Nachberechnung (ohne Pecunia-charge: `manual` + Aufgabe) → Retoure: anlegen
 * (nicht versendet → 400), annehmen von Hand, Schein hochladen, Eingang, Entscheidung „ganz erstatten“ (Pecunia settle, falls aktiv).
 * Kernel-Skript ohne Anmeldung; räumt alles ab (`KEEP=1` lässt es stehen).
 */
use Lohndruckerei\Ordo\Core\Ordo\Service6\Api\ChargeController;
use Lohndruckerei\Ordo\Core\Ordo\Service6\Api\InquiryController;
use Lohndruckerei\Ordo\Core\Ordo\Service6\Api\ReturnController;
use Shopware\Core\Framework\Adapter\Kernel\KernelFactory;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Plugin\KernelPluginLoader\DbalKernelPluginLoader;
use Shopware\Core\Kernel;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;

chdir('/var/www/html');
$classLoader = require '/var/www/html/vendor/autoload.php';
(new Dotenv())->usePutenv()->bootEnv('/var/www/html/.env');
$kernel = KernelFactory::create(environment: 'prod', debug: false, classLoader: $classLoader,
    pluginLoader: new DbalKernelPluginLoader($classLoader, null, Kernel::getConnection()));
$kernel->boot();
$container = $kernel->getContainer();
$inquiry = $container->get(InquiryController::class);
$charge = $container->get(ChargeController::class);
$returns = $container->get(ReturnController::class);
// Shopware führt Flows gepuffert am Ende einer Anfrage aus (FLOW_EXECUTION_AFTER_BUSINESS_PROCESS); im Skript nachstellen
$flush = static function () use ($container, $kernel): void {
    $container->get('event_dispatcher')->dispatch(new Symfony\Component\HttpKernel\Event\TerminateEvent($kernel, new Request(), new Symfony\Component\HttpFoundation\Response()), Symfony\Component\HttpKernel\KernelEvents::TERMINATE);
};
$pdo = new PDO('mysql:host=127.0.0.1;dbname=shopware;charset=utf8mb4', 'root', 'root', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$fail = 0;
function check(string $label, bool $ok, string $detail = ''): void { global $fail; echo ($ok ? 'OK   ' : 'FEHL ') . $label . ($detail !== '' ? "  ($detail)" : '') . "\n"; if (!$ok) { $fail++; } }
function req(string $method, string $url, ?array $body, array $headers = []): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 120,
        CURLOPT_HTTPHEADER => array_merge(['Accept: application/json', 'Content-Type: application/json'], $headers)]);
    if ($body !== null) { curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body)); }
    $raw = (string) curl_exec($ch);
    $size = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    preg_match('/sw-context-token: (\S+)/i', substr($raw, 0, $size), $m);
    return [curl_getinfo($ch, CURLINFO_HTTP_CODE), json_decode(substr($raw, $size), true), $m[1] ?? null];
}
$json = static fn ($response): array => [$response->getStatusCode(), json_decode((string) $response->getContent(), true)];
$hex = static fn (string $id): string => "UNHEX('" . preg_replace('/[^0-9a-f]/', '', strtolower($id)) . "')";

$adminSource = new AdminApiSource(null);
$adminSource->setIsAdmin(true);
$a = new Context($adminSource);

$channel = $pdo->query("SELECT LOWER(HEX(id)) id, access_key FROM sales_channel WHERE type_id = UNHEX('8A243080F92E4C719546314B577CF82B') AND active = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$prepayment = $pdo->query("SELECT LOWER(HEX(id)) FROM payment_method WHERE handler_identifier LIKE '%PrePayment%' AND active = 1 LIMIT 1")->fetchColumn();
$store = fn (string $m, string $p, ?array $b, ?string $t) => req($m, 'http://localhost/store-api' . $p, $b, array_filter(['sw-access-key: ' . $channel['access_key'], $t ? 'sw-context-token: ' . $t : null]));

$keep = getenv('KEEP') === '1';
$customerId = null;
$orderId = null;
$ordoOrderId = null;
$labelFile = null;
try {
    // 1. Testkunde bestellt 2 einfache Artikel
    $country = $pdo->query("SELECT LOWER(HEX(id)) FROM country WHERE iso = 'DE'")->fetchColumn();
    $salutation = $pdo->query('SELECT LOWER(HEX(id)) FROM salutation LIMIT 1')->fetchColumn();
    $email = 'ordo-stufe6-' . bin2hex(random_bytes(3)) . '@example.test';
    $registration = [
        'salutationId' => $salutation, 'firstName' => 'Stufe6', 'lastName' => 'Test', 'email' => $email,
        'password' => bin2hex(random_bytes(12)) . 'A1!', 'storefrontUrl' => 'http://ld-dev.lan', 'acceptedDataProtection' => true,
        'billingAddress' => ['street' => 'Teststraße 6', 'zipcode' => '90441', 'city' => 'Nürnberg', 'countryId' => $country, 'phoneNumber' => '0911 000000'],
    ];
    [$s, $d, $token] = $store('POST', '/account/register', $registration, bin2hex(random_bytes(16)));
    if ($s === 400) {
        $registration['accountType'] = 'business';
        $registration['billingAddress']['company'] = 'Ordo Stufe 6 Test GmbH';
        $registration['vatIds'] = ['DE123456789'];
        [$s, $d, $token] = $store('POST', '/account/register', $registration, bin2hex(random_bytes(16)));
    }
    $customerId = $d['id'] ?? null;
    check('Testkunde angelegt', $s === 200 && $token !== null, "HTTP $s");
    $products = $pdo->query("SELECT LOWER(HEX(p.id)) FROM product p JOIN product_visibility v ON v.product_id = p.id AND v.product_version_id = p.version_id
        WHERE v.sales_channel_id = " . $hex($channel['id']) . " AND p.version_id = UNHEX('0FA91CE3E96A4BC2BE4BD9CE752C3425') AND p.active = 1
          AND p.parent_id IS NULL AND p.child_count = 0 AND p.price IS NOT NULL AND (p.stock > 2 OR p.is_closeout = 0)
          AND NOT EXISTS (SELECT 1 FROM ld_mensura_product_profile m WHERE m.product_id = p.id) LIMIT 2")->fetchAll(PDO::FETCH_COLUMN);
    $items = [];
    for ($i = 0; $i < 2; $i++) {
        $items[] = ['id' => bin2hex(random_bytes(16)), 'type' => 'product', 'referencedId' => $products[$i % max(1, count($products))], 'quantity' => 3];
    }
    $store('POST', '/checkout/cart/line-item', ['items' => $items], $token);
    [$s, $order] = $store('POST', '/checkout/order', [], $token);
    check('Bestellung angelegt', $s === 200 && isset($order['id']), "HTTP $s " . substr((string) json_encode($order['errors'] ?? ''), 0, 200));
    $orderId = $order['id'] ?? null;
    if (!is_string($orderId)) {
        throw new RuntimeException('Ohne Bestellung kein weiterer Test');
    }
    echo 'INFO Testbestellung ' . $order['orderNumber'] . "\n";
    $ordoOrderId = $pdo->query('SELECT LOWER(HEX(id)) FROM ld_ordo_order WHERE order_id = ' . $hex($orderId))->fetchColumn();
    check('Ordo-Akte angelegt', is_string($ordoOrderId));
    $lineItems = $pdo->query('SELECT LOWER(HEX(id)) FROM order_line_item WHERE order_id = ' . $hex($orderId) . " AND version_id = 0x0FA91CE3E96A4BC2BE4BD9CE752C3425 AND type = 'product' ORDER BY position")->fetchAll(PDO::FETCH_COLUMN);
    $tasks = fn (string $type): int => (int) $pdo->query('SELECT COUNT(*) FROM ld_ordo_task WHERE ordo_order_id = ' . $hex($ordoOrderId) . " AND type = '$type' AND status = 'open'")->fetchColumn();

    // 2. Kundenanfrage im Konto (Store-API 0.4)
    [$s, $opt] = $store('GET', '/ld-ordo/account/inquiry/options?orderId=' . $orderId, null, $token);
    check('Store-API options', $s === 200 && ($opt['active'] ?? false) === true && count($opt['topics'] ?? []) > 5, "HTTP $s");
    $self = array_column($opt['topics'] ?? [], 'selfService', 'key');
    check('Selbstbedienungs-Hinweis „status“ in options', ($self['status'] ?? null) !== null, substr((string) json_encode($self['status'] ?? null), 0, 100));
    check('Telefon/Kontakt in options', isset($opt['contact']), substr((string) json_encode($opt['contact'] ?? null), 0, 120));
    [$s, $d] = $store('POST', '/ld-ordo/account/inquiry', ['orderId' => $orderId, 'topic' => 'status', 'message' => 'kurz'], $token);
    check('Nachricht zu kurz → 400', $s === 400 && ($d['errors'][0]['code'] ?? '') !== '', "HTTP $s " . ($d['errors'][0]['code'] ?? ''));
    [$s, $d] = $store('POST', '/ld-ordo/account/inquiry', ['orderId' => $orderId, 'topic' => 'status', 'message' => 'Wann wird meine Bestellung versendet? (Shop-Test Stufe 6)'], $token);
    check('Anfrage im Konto angelegt', $s === 201 && str_starts_with((string) ($d['number'] ?? ''), 'AF-'), "HTTP $s " . ($d['number'] ?? substr((string) json_encode($d), 0, 200)));
    $inquiryId = $d['id'] ?? '';
    [$s, $d] = $store('GET', '/ld-ordo/account/inquiries', null, $token);
    check('Liste im Konto', $s === 200 && count($d['items'] ?? $d ?? []) >= 1, "HTTP $s");
    check('Aufgabe customer_inquiry', $tasks('customer_inquiry') === 1, (string) $tasks('customer_inquiry'));

    // 3. Gast-Anfrage mit Bestellnummer und Mail; falsche Mail → keine Zuordnung
    [$s, $d] = $store('POST', '/ld-ordo/inquiry', ['email' => $email, 'name' => 'Gast Test', 'orderNumber' => $order['orderNumber'], 'orderEmail' => $email,
        'topic' => 'shipment', 'message' => 'Bitte um Rückruf zur Sendung (Shop-Test Stufe 6)', 'callbackRequested' => true, 'phone' => '0911 123456'], null);
    check('Gast-Anfrage angelegt', $s === 201, "HTTP $s " . substr((string) json_encode($d['errors'] ?? ''), 0, 200));
    check('Gast-Anfrage der Bestellung zugeordnet', $tasks('customer_inquiry') === 2, (string) $tasks('customer_inquiry'));

    // 4. Antwort im Admin
    [$s, $d] = $json($inquiry->state($inquiryId, new Request([], ['status' => 'answered', 'answerChannel' => 'phone', 'note' => 'Kunde angerufen']), $a));
    check('Anfrage beantwortet', $s === 200 && ($d['status'] ?? $d['state'] ?? '') === 'answered', "HTTP $s " . substr((string) json_encode($d['errors'] ?? ''), 0, 200));
    check('Aufgabe zur Anfrage erledigt', $tasks('customer_inquiry') === 1, (string) $tasks('customer_inquiry'));

    // 5. Nachberechnung (nur von Hand)
    [$s, $d] = $json($charge->charge($ordoOrderId, new Request([], ['kind' => 'data_service', 'label' => 'Datenservice: Beschnitt ergänzt', 'minutes' => 15,
        'amountNet' => 15, 'reason' => 'Shop-Test Stufe 6', 'agreement' => ['channel' => 'phone', 'note' => 'mit Kunde telefoniert']]), $a));
    check('Nachberechnung angelegt', $s === 201, "HTTP $s " . substr((string) json_encode($d['errors'] ?? ''), 0, 200));
    $d = $d['charge'] ?? $d;
    check('Nachberechnung Status', in_array($d['status'] ?? '', ['booked', 'manual'], true), (string) ($d['status'] ?? ''));
    if (($d['status'] ?? '') === 'manual') {
        check('Aufgabe charge_manual (ohne Pecunia-charge)', $tasks('charge_manual') === 1, (string) $tasks('charge_manual'));
    }
    [$s] = $json($charge->charge($ordoOrderId, new Request([], ['kind' => 'data_service', 'label' => 'x', 'amountNet' => 15, 'reason' => 'x']), $a));
    check('Nachberechnung ohne Absprache → 400', $s === 400, "HTTP $s");

    // 6. Retoure
    [$s, $d] = $json($returns->create(new Request([], ['orderId' => $orderId, 'reason' => 'withdrawal', 'positions' => [['orderLineItemId' => $lineItems[0], 'quantity' => 1]]]), $a));
    check('Retoure bei nicht versendeter Ware → 400', $s === 400, "HTTP $s");
    $shipped = $pdo->query("SELECT s.id FROM state_machine_state s JOIN state_machine m ON m.id = s.state_machine_id WHERE m.technical_name = 'ld_ordo_position.state' AND s.technical_name = 'shipped'")->fetchColumn();
    $pdo->prepare('UPDATE ld_ordo_position SET state_id = ? WHERE ordo_order_id = ' . $hex($ordoOrderId))->execute([$shipped]);
    [$s, $d] = $json($returns->options($orderId));
    check('Optionen: versendete Mengen', $s === 200 && ($d['positions'][0]['quantity'] ?? 0) === 3, "HTTP $s " . substr((string) json_encode($d['positions'][0] ?? null), 0, 160));
    [$s, $d] = $json($returns->create(new Request([], ['orderId' => $orderId, 'reason' => 'withdrawal', 'positions' => [['orderLineItemId' => $lineItems[0], 'quantity' => 4]]]), $a));
    check('Retoure Menge zu groß → 400', $s === 400, "HTTP $s");
    [$s, $ret] = $json($returns->create(new Request([], ['orderId' => $orderId, 'reason' => 'withdrawal', 'note' => 'Shop-Test', 'positions' => [['orderLineItemId' => $lineItems[0], 'quantity' => 2]]]), $a));
    check('Retoure angelegt', $s === 201 && str_starts_with((string) ($ret['number'] ?? ''), 'RT-') && ($ret['state'] ?? '') === 'requested', "HTTP $s " . ($ret['number'] ?? substr((string) json_encode($ret), 0, 200)));
    $rid = $ret['id'] ?? '';
    check('Aufgabe return_review', $tasks('return_review') === 1, (string) $tasks('return_review'));
    [$s, $ret] = $json($returns->approve($rid, new Request([], ['label' => 'manual']), $a));
    check('Retoure angenommen (Schein von Hand)', $s === 200 && ($ret['state'] ?? '') === 'approved', "HTTP $s " . substr((string) json_encode($ret['errors'] ?? ''), 0, 200));
    $flush();
    check('Aufgabe return_label', $tasks('return_label') === 1, (string) $tasks('return_label'));
    $labelFile = tempnam(sys_get_temp_dir(), 'schein');
    file_put_contents($labelFile, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
    [$s, $ret] = $json($returns->labelUpload($rid, new Request([], ['carrier' => 'DHL', 'trackingCode' => '00340434161234567890'], [], [], ['file' => new UploadedFile($labelFile, 'schein.pdf', 'application/pdf', null, true)]), $a));
    check('Schein hochgeladen → label_sent', $s === 200 && ($ret['state'] ?? '') === 'label_sent', "HTTP $s " . substr((string) json_encode($ret['errors'] ?? ''), 0, 200));
    $mediaId = $ret['label']['mediaId'] ?? '';
    $flush();
    check('Schein im privaten Ordner', $mediaId !== '' && (int) $pdo->query('SELECT private FROM media WHERE id = ' . $hex($mediaId))->fetchColumn() === 1);
    [$s, $ret] = $json($returns->received($rid, new Request([], ['condition' => 'ok', 'note' => 'unbenutzt']), $a));
    check('Eingang erfasst', $s === 200 && ($ret['state'] ?? '') === 'received', "HTTP $s " . substr((string) json_encode($ret['errors'] ?? ''), 0, 200));
    check('Aufgabe return_decide', $tasks('return_decide') === 1, (string) $tasks('return_decide'));
    [$s, $ret] = $json($returns->decide($rid, new Request([], ['resolution' => 'refund_full', 'note' => 'Widerruf, Ware unbenutzt']), $a));
    check('Entschieden: ganz erstatten', $s === 200 && in_array($ret['state'] ?? '', ['decided', 'resolved'], true), "HTTP $s " . ($ret['state'] ?? substr((string) json_encode($ret['errors'] ?? ''), 0, 200)));
    $flush();
    echo 'INFO Retoure nach Entscheidung: ' . ($ret['state'] ?? '?') . ', Gutschrift ' . substr((string) json_encode($ret['settlement'] ?? null), 0, 160) . "\n";
    [$s, $d] = $json($returns->forOrder($ordoOrderId));
    check('Retouren der Akte', $s === 200 && count($d['returns'] ?? []) === 1);
    $log = $pdo->query('SELECT type FROM ld_ordo_event WHERE ordo_order_id = ' . $hex($ordoOrderId))->fetchAll(PDO::FETCH_COLUMN);
    foreach (['inquiry_created', 'return_created'] as $type) {
        check("Protokoll $type", in_array($type, $log, true));
    }
    $mails = $pdo->query("SELECT COUNT(*) FROM flow f JOIN flow_sequence q ON q.flow_id = f.id WHERE f.event_name IN ('ordo.inquiry.created','ordo.return.approved','ordo.return.label_sent','ordo.return.resolved') AND f.active = 1 AND q.action_name = 'action.mail.send'")->fetchColumn();
    check('4 aktive Mail-Flows', (int) $mails === 4, (string) $mails);
    // Mails gehen über die Nachrichten-Warteschlange (Cron im Container), bis zu 90 s warten
    for ($i = 0; $i < 18 && getenv('MAILS') !== '0'; $i++) {
        $subjects = array_column(json_decode((string) @file_get_contents('http://127.0.0.1:1080/messages'), true) ?: [], 'subject');
        $hits = count(array_filter($subjects, static fn (string $x): bool => str_contains($x, (string) ($ret['number'] ?? '?'))));
        if ($hits >= 3) { break; }
        sleep(5);
    }
    if (getenv('MAILS') !== '0') {
        check('3 Kundenmails zur Retoure (angenommen, Schein, abgeschlossen)', ($hits ?? 0) >= 3, (string) ($hits ?? 0));
    }
} catch (Throwable $e) {
    check('Ausnahme', false, $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
} finally {
    if ($labelFile !== null) { @unlink($labelFile); }
    if ($keep) {
        echo "INFO KEEP=1: Testdaten bleiben stehen\n";
    } else {
        $media = $container->get('media.repository');
        $mediaIds = [];
        if (is_string($ordoOrderId)) {
            foreach ($pdo->query('SELECT label FROM ld_ordo_return WHERE ordo_order_id = ' . $hex($ordoOrderId))->fetchAll(PDO::FETCH_COLUMN) as $label) {
                $mediaIds[] = json_decode((string) $label, true)['mediaId'] ?? null;
            }
        }
        if (is_string($orderId)) {
            $mediaIds = array_merge($mediaIds, $pdo->query('SELECT LOWER(HEX(document_media_file_id)) FROM document WHERE document_media_file_id IS NOT NULL AND order_id = ' . $hex($orderId))->fetchAll(PDO::FETCH_COLUMN));
            $pdo->exec('DELETE FROM document WHERE order_id = ' . $hex($orderId));
        }
        if (is_string($ordoOrderId)) {
            foreach ($pdo->query("SELECT TABLE_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = 'shopware' AND COLUMN_NAME = 'ordo_order_id'")->fetchAll(PDO::FETCH_COLUMN) as $table) {
                $pdo->exec("DELETE FROM `$table` WHERE ordo_order_id = " . $hex($ordoOrderId));
            }
        }
        if ($mediaIds = array_values(array_unique(array_filter($mediaIds)))) {
            $media->delete(array_map(static fn (string $id): array => ['id' => $id], $mediaIds), $a);
        }
        if (is_string($orderId)) {
            foreach ($pdo->query("SELECT TABLE_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = 'shopware' AND COLUMN_NAME = 'order_id' AND TABLE_NAME LIKE 'ld\\_%' AND DATA_TYPE = 'binary'")->fetchAll(PDO::FETCH_COLUMN) as $table) {
                $pdo->exec("DELETE FROM `$table` WHERE order_id = " . $hex($orderId));
            }
            try {
                $container->get('order.repository')->delete([['id' => $orderId]], $a);
                echo "INFO Testbestellung gelöscht\n";
            } catch (Throwable $e) {
                echo 'INFO Testbestellung nicht gelöscht (' . $e->getMessage() . ") – bitte von Hand stornieren\n";
            }
        }
        if (is_string($customerId)) {
            try {
                $container->get('customer.repository')->delete([['id' => $customerId]], $a);
            } catch (Throwable $e) {
                echo 'INFO Testkunde nicht gelöscht (' . $e->getMessage() . ")\n";
            }
        }
    }
}
echo $fail === 0 ? "✓ Stufe 6 im Shop: alle Prüfungen bestanden\n" : "✗ Stufe 6 im Shop: $fail Prüfung(en) fehlgeschlagen\n";
exit($fail === 0 ? 0 : 1);
