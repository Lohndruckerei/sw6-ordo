<?php
/*
 * Stationen Stufe 4 „Versand und Zahlungsalltag“ (Vertrag admin-api.md 1.24, 5.15) im laufenden Shop prüfen – nicht Teil von check-all,
 * nur nach `plugin:update LdOrdo` (Migration 1795003000) und `bin/console scheduled-task:register` im Hauptordner, als www-data:
 *   docker exec -i -u www-data shopware bash -c 'umask 002; php' < tests/Backend/Shop/shipping.php
 * Ablauf: Testkunde bestellt über die Store-API 4 Artikel mit Vorkasse → Tor zu („Wartet auf Zahlung“) → Freigabe auf Nachweis mit Beleg
 * (Tor offen, „Nachweis, unbestätigt“) → 3 Positionen versandbereit → Teillieferung mit Versandkosten „Kunde“ (Aufgabe statt Bestelländerung)
 * → 3 versendet: keine Rechnung → letzte Position versendet: genau eine Rechnung, Ereignis `order_fully_shipped` → Nachweis bestätigen
 * (Zahlung `paid`) → Übergabe an die Buchhaltung. Kernel-Skript: ruft Ordos Controller direkt mit Admin-Kontext auf, keine Anmeldung,
 * kein Passwort im Browser (der Testkunde bekommt ein Zufallspasswort, das nirgends steht).
 * Räumt danach alles ab: Rechnungen, Belege, Akte, Aufgaben, Einträge anderer Plugins zur Bestellung, Bestellung, Kunde, die
 * vorübergehende Zuordnung „Vorkasse“ zum Verkaufskanal (mit `KEEP=1` bleibt alles stehen).
 */
use Lohndruckerei\Ordo\Controller\Api\OrdoController;
use Lohndruckerei\Ordo\Controller\Api\PaymentController;
use Lohndruckerei\Ordo\Controller\Api\ShippingController;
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
/** @var ShippingController $shipping */
$shipping = $container->get(ShippingController::class);
/** @var PaymentController $payment */
$payment = $container->get(PaymentController::class);
/** @var OrdoController $ordo */
$ordo = $container->get(OrdoController::class);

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
$addedPayment = false;
$proofFile = null;
try {
    if (!is_string($prepayment)) {
        throw new RuntimeException('Zahlart Vorkasse fehlt oder ist inaktiv');
    }
    // Vorkasse nur für diesen Lauf dem Verkaufskanal zuordnen
    if (!$pdo->query('SELECT 1 FROM sales_channel_payment_method WHERE sales_channel_id = ' . $hex($channel['id']) . ' AND payment_method_id = ' . $hex($prepayment))->fetchColumn()) {
        $pdo->exec('INSERT INTO sales_channel_payment_method (sales_channel_id, payment_method_id) VALUES (' . $hex($channel['id']) . ', ' . $hex($prepayment) . ')');
        $addedPayment = true;
    }

    // 1. Testkunde bestellt 4 einfache Artikel (ohne Mensura) mit Vorkasse
    $country = $pdo->query("SELECT LOWER(HEX(id)) FROM country WHERE iso = 'DE'")->fetchColumn();
    $salutation = $pdo->query('SELECT LOWER(HEX(id)) FROM salutation LIMIT 1')->fetchColumn();
    $registration = [
        'salutationId' => $salutation, 'firstName' => 'Stufe4', 'lastName' => 'Test', 'email' => 'ordo-stufe4-' . bin2hex(random_bytes(3)) . '@example.test',
        'password' => bin2hex(random_bytes(12)) . 'A1!', 'storefrontUrl' => 'http://ld-dev.lan', 'acceptedDataProtection' => true,
        'billingAddress' => ['street' => 'Teststraße 4', 'zipcode' => '90441', 'city' => 'Nürnberg', 'countryId' => $country, 'phoneNumber' => '0911 000000'],
    ];
    [$s, $d, $token] = $store('POST', '/account/register', $registration, bin2hex(random_bytes(16)));
    if ($s === 400) {
        $registration['accountType'] = 'business';
        $registration['billingAddress']['company'] = 'Ordo Stufe 4 Test GmbH';
        $registration['vatIds'] = ['DE123456789'];
        [$s, $d, $token] = $store('POST', '/account/register', $registration, bin2hex(random_bytes(16)));
    }
    $customerId = $d['id'] ?? null;
    check('Testkunde angelegt', $s === 200 && $token !== null, "HTTP $s");
    $products = $pdo->query("SELECT LOWER(HEX(p.id)) FROM product p JOIN product_visibility v ON v.product_id = p.id AND v.product_version_id = p.version_id
        WHERE v.sales_channel_id = " . $hex($channel['id']) . " AND p.version_id = UNHEX('0FA91CE3E96A4BC2BE4BD9CE752C3425') AND p.active = 1
          AND p.parent_id IS NULL AND p.child_count = 0 AND p.price IS NOT NULL AND (p.stock > 4 OR p.is_closeout = 0)
          AND NOT EXISTS (SELECT 1 FROM ld_mensura_product_profile m WHERE m.product_id = p.id) LIMIT 4")->fetchAll(PDO::FETCH_COLUMN);
    check('Artikel ohne Mensura gefunden', count($products) >= 1, (string) count($products));
    // Testshop hat oft nur einen einfachen Artikel: dann viermal als eigene Position (eigene Line-Item-ID)
    $items = [];
    for ($i = 0; $i < 4; $i++) {
        $items[] = ['id' => bin2hex(random_bytes(16)), 'type' => 'product', 'referencedId' => $products[$i % max(1, count($products))], 'quantity' => 1];
    }
    [$s] = $store('POST', '/checkout/cart/line-item', ['items' => $items], $token);
    [$s] = $store('PATCH', '/context', ['paymentMethodId' => $prepayment], $token);
    check('Vorkasse gewählt', $s === 200, "HTTP $s");
    [$s, $order] = $store('POST', '/checkout/order', [], $token);
    check('Bestellung angelegt', $s === 200 && isset($order['id']), "HTTP $s " . substr((string) json_encode($order['errors'] ?? ''), 0, 200));
    $orderId = $order['id'] ?? null;
    if (!is_string($orderId)) {
        throw new RuntimeException('Ohne Bestellung kein weiterer Test');
    }
    echo 'INFO Testbestellung ' . $order['orderNumber'] . "\n";
    $ordoOrderId = $pdo->query('SELECT LOWER(HEX(id)) FROM ld_ordo_order WHERE order_id = ' . $hex($orderId))->fetchColumn();
    check('Ordo-Akte angelegt', is_string($ordoOrderId));
    $positions = $pdo->query('SELECT LOWER(HEX(p.id)) FROM ld_ordo_position p JOIN order_line_item li ON li.id = p.order_line_item_id AND li.version_id = 0x0FA91CE3E96A4BC2BE4BD9CE752C3425
        WHERE p.ordo_order_id = ' . $hex($ordoOrderId) . ' ORDER BY li.position')->fetchAll(PDO::FETCH_COLUMN);
    check('4 Positionen in der Akte', count($positions) === 4, (string) count($positions));

    // 2. Zahlungstor: Vorkasse wartet
    [$s, $view] = $json($payment->view($ordoOrderId, $a));
    check('Vorkasse: „Wartet auf Zahlung“', ($view['paymentStatus'] ?? '') === 'awaiting', (string) ($view['paymentStatus'] ?? $s));

    // 3. Freigabe auf Nachweis: ohne Beleg 400, mit Beleg Tor offen
    [$s, $d] = $json($shipping->proof($ordoOrderId, new Request([], ['note' => 'ohne Beleg']), $a));
    check('Nachweis ohne Beleg → 400', $s === 400, "HTTP $s");
    $proofFile = tempnam(sys_get_temp_dir(), 'beleg');
    file_put_contents($proofFile, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
    $request = new Request([], ['note' => 'Überweisungsbeleg per Mail (Shop-Test)', 'amount' => '10.00'], [], [], ['files' => [new UploadedFile($proofFile, 'beleg.pdf', 'application/pdf', null, true)]]);
    [$s, $view] = $json($shipping->proof($ordoOrderId, $request, $a));
    check('Freigabe auf Nachweis → Tor offen', $s === 200 && ($view['cleared'] ?? false) === true && ($view['reason'] ?? '') === 'proof_release', "HTTP $s " . substr((string) json_encode($view['errors'] ?? ''), 0, 200));
    check('Zahlstatus „Nachweis, unbestätigt“', ($view['paymentStatus'] ?? '') === 'proof_unconfirmed', (string) ($view['paymentStatus'] ?? ''));
    $mediaId = $view['proof']['files'][0]['mediaId'] ?? '';
    check('Beleg im privaten Medienordner', $mediaId !== '' && (int) $pdo->query('SELECT private FROM media WHERE id = ' . $hex($mediaId))->fetchColumn() === 1);
    [$s] = [$shipping->proofFile($ordoOrderId, $mediaId, $a)->getStatusCode()];
    check('Beleg abrufbar', $s === 200, "HTTP $s");

    // 4. 3 Positionen versandbereit, Teillieferung mit Versandkosten „Kunde“
    $move = function (string $positionId, string $action) use ($ordo, $a): int {
        return $ordo->transition($positionId, $action, new Request([], ['reason' => 'Shop-Test Stufe 4']), $a)->getStatusCode();
    };
    foreach (array_slice($positions, 0, 3) as $positionId) {
        check('Position versandbereit', $move($positionId, 'move_ready_to_ship') === 200);
    }
    [$s, $view] = $json($shipping->partialView($ordoOrderId));
    check('Teillieferung möglich', ($view['allowed'] ?? false) === true, (string) ($view['reasonIfNot'] ?? ''));
    [$s, $d] = $json($shipping->partialRelease($ordoOrderId, new Request([], ['positionIds' => $positions, 'reason' => 'alles']), $a));
    check('Alle 4 auf einmal → 400 (keine Teillieferung)', $s === 400, "HTTP $s");
    $request = new Request([], ['positionIds' => array_slice($positions, 0, 3), 'reason' => 'Kunde braucht die Flyer zur Messe', 'shippingCost' => ['mode' => 'customer', 'amountGross' => 5.9]]);
    [$s, $d] = $json($shipping->partialRelease($ordoOrderId, $request, $a));
    check('Teillieferung 1 freigegeben', $s === 200 && ($d['partialDelivery']['status'] ?? '') === 'released', "HTTP $s " . substr((string) json_encode($d['errors'] ?? ''), 0, 200));
    check('Versandkosten als Aufgabe an den Kundenservice', (int) $pdo->query("SELECT COUNT(*) FROM ld_ordo_task WHERE type = 'partial_delivery_charge' AND ordo_order_id = " . $hex($ordoOrderId))->fetchColumn() === 1);
    $lineCount = (int) $pdo->query("SELECT COUNT(*) FROM order_line_item WHERE version_id = UNHEX('0FA91CE3E96A4BC2BE4BD9CE752C3425') AND order_id = " . $hex($orderId))->fetchColumn();
    check('Bestellung unverändert (keine automatische Position)', $lineCount === 4, (string) $lineCount);

    // 5. 3 versendet: Teillieferung versendet, keine Rechnung
    foreach (array_slice($positions, 0, 3) as $positionId) {
        check('Position versendet', $move($positionId, 'ship') === 200);
    }
    [$s, $view] = $json($shipping->partialView($ordoOrderId));
    check('Teillieferung 1 „versendet“', ($view['partialDeliveries'][0]['status'] ?? '') === 'shipped');
    check('Noch keine Rechnung', ($view['invoice'] ?? null) === null && ($view['fullyShipped'] ?? true) === false);

    // 6. letzte Position versendet: genau eine Rechnung, Ereignis
    check('Letzte Position versandbereit', $move($positions[3], 'move_ready_to_ship') === 200);
    check('Letzte Position versendet', $move($positions[3], 'ship') === 200);
    [$s, $view] = $json($shipping->partialView($ordoOrderId));
    check('Alles versendet', ($view['fullyShipped'] ?? false) === true);
    $invoices = (int) $pdo->query("SELECT COUNT(*) FROM document d JOIN document_type t ON t.id = d.document_type_id WHERE t.technical_name IN ('invoice','zugferd_invoice','zugferd_embedded_invoice') AND d.order_id = " . $hex($orderId))->fetchColumn();
    check('Genau eine Rechnung am Ende', $invoices === 1, (string) $invoices);
    check('Rechnung nicht „zu früh“', ($view['invoice']['early'] ?? true) === false);
    check('Protokoll „order_fully_shipped“', (int) $pdo->query("SELECT COUNT(*) FROM ld_ordo_event WHERE type = 'order_fully_shipped' AND ordo_order_id = " . $hex($ordoOrderId))->fetchColumn() === 1);
    // erneuter Versand-Statuswechsel erzeugt keine zweite Rechnung
    $move($positions[3], 'move_ready_to_ship');
    $move($positions[3], 'ship');
    $types = $pdo->query('SELECT t.technical_name FROM document d JOIN document_type t ON t.id = d.document_type_id WHERE d.order_id = ' . $hex($orderId))->fetchAll(PDO::FETCH_COLUMN);
    $invoices = count(array_intersect($types, ['invoice', 'zugferd_invoice', 'zugferd_embedded_invoice']));
    check('Keine zweite Rechnung bei erneutem Versand', $invoices === 1, implode(', ', $types));

    // 7. Buchhaltung bestätigt den Nachweis → Zahlung bezahlt
    [$s, $view] = $json($shipping->proofConfirm($ordoOrderId, new Request([], ['note' => 'Eingang laut Kontoauszug (Shop-Test)']), $a));
    check('Nachweis bestätigt', $s === 200 && ($view['proof']['status'] ?? '') === 'confirmed', "HTTP $s " . substr((string) json_encode($view['errors'] ?? ''), 0, 200));
    check('Zahlstatus „Bezahlt“', ($view['paymentStatus'] ?? '') === 'paid', (string) ($view['paymentStatus'] ?? ''));

    // 8. Übergabe an die Buchhaltung
    [$s, $d] = $json($shipping->handover($ordoOrderId, new Request([], ['topic' => 'refund', 'text' => 'Doppelt bezahlt, bitte 5,90 € erstatten (Shop-Test)', 'amountGross' => 5.9]), $a));
    check('Übergabe an die Buchhaltung', $s === 200 && is_string($d['taskId'] ?? null), "HTTP $s");
    check('Aufgabe im Bereich Buchhaltung', $pdo->query("SELECT area FROM ld_ordo_task WHERE type = 'accounting_handover' AND ordo_order_id = " . $hex($ordoOrderId))->fetchColumn() === 'accounting');
} catch (Throwable $e) {
    check('Ablauf ohne Ausnahme', false, get_class($e) . ': ' . $e->getMessage());
} finally {
    if ($proofFile !== null) { @unlink($proofFile); }
    if ($keep) {
        echo "INFO KEEP=1: Testdaten bleiben stehen\n";
    } else {
        $media = $container->get('media.repository');
        $mediaIds = [];
        if (is_string($orderId)) {
            $mediaIds = array_merge($mediaIds, $pdo->query('SELECT LOWER(HEX(document_media_file_id)) FROM document WHERE document_media_file_id IS NOT NULL AND order_id = ' . $hex($orderId))->fetchAll(PDO::FETCH_COLUMN));
            $pdo->exec('DELETE FROM document WHERE order_id = ' . $hex($orderId));
        }
        if (is_string($ordoOrderId)) {
            $proof = json_decode((string) $pdo->query('SELECT payment_proof FROM ld_ordo_order WHERE id = ' . $hex($ordoOrderId))->fetchColumn(), true);
            $mediaIds = array_merge($mediaIds, array_column((array) ($proof['files'] ?? []), 'mediaId'));
            foreach ($pdo->query("SELECT TABLE_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = 'shopware' AND COLUMN_NAME = 'ordo_order_id'")->fetchAll(PDO::FETCH_COLUMN) as $table) {
                $pdo->exec("DELETE FROM `$table` WHERE ordo_order_id = " . $hex($ordoOrderId));
            }
        }
        if ($mediaIds !== []) {
            $media->delete(array_map(static fn (string $id): array => ['id' => $id], array_values(array_unique(array_filter($mediaIds)))), $a);
        }
        if (is_string($orderId)) {
            // lose gekoppelte Einträge anderer Plugins zur Testbestellung (Spalte order_id, Präfix ld_)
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
        if ($addedPayment) {
            $pdo->exec('DELETE FROM sales_channel_payment_method WHERE sales_channel_id = ' . $hex($channel['id']) . ' AND payment_method_id = ' . $hex($prepayment));
        }
    }
}
echo $fail === 0 ? "Alle Prüfungen Stufe 4 bestanden.\n" : "$fail Prüfung(en) fehlgeschlagen.\n";
exit($fail === 0 ? 0 : 1);
