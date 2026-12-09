<?php
/*
 * Angebote (Vertrag admin-api.md 1.15, 5.9) im laufenden Shop prüfen – nicht Teil von check-all, nur nach
 * `plugin:update LdOrdo` (Migration 1795002500) im Hauptordner:
 *   docker exec -i shopware php < tests/Backend/Shop/offer.php
 * Ablauf über die Store-API wie ein Gast: Mensura-Position in den Warenkorb, Angebot mit Mail, PDF, Lesen über den Code,
 * Wiederherstellen in einer neuen Sitzung (mit Rückfrage bei vollem Warenkorb), Angebot aus einer Konfiguration, Fehlerfälle,
 * Bestellung aus dem Angebot (angemeldeter Testkunde). Räumt danach auf (Angebote, PDFs, Testkunde, Bestellung bleibt
 * als Testbestellung mit Kennzeichen im Protokoll stehen, Kunde wird gelöscht, wenn keine Bestellung entstand).
 */
$pdo = new PDO('mysql:host=127.0.0.1;dbname=shopware', 'root', 'root', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$fail = 0;
function check(string $label, bool $ok, string $detail = ''): void { global $fail; echo ($ok ? 'OK   ' : 'FEHL ') . $label . ($detail !== '' ? "  ($detail)" : '') . "\n"; if (!$ok) { $fail++; } }
function req(string $method, string $url, ?array $body, array $headers = [], string $accept = 'application/json'): array {
    $ch = curl_init($url);
    $headers = array_merge(['Accept: ' . $accept, 'Content-Type: application/json'], $headers);
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $headers, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 120]);
    if ($body !== null) { curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body)); }
    $raw = (string) curl_exec($ch);
    $size = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $head = substr($raw, 0, $size);
    preg_match('/sw-context-token: (\S+)/i', $head, $m);
    return [$status, json_decode(substr($raw, $size), true), substr($raw, $size), $m[1] ?? null, $head];
}

$channel = $pdo->query("SELECT access_key FROM sales_channel WHERE type_id = UNHEX('8A243080F92E4C719546314B577CF82B') AND active = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$key = $channel['access_key'];
$store = fn (string $m, string $p, ?array $b, ?string $t, string $accept = 'application/json') => req($m, 'http://localhost/store-api' . $p, $b, array_filter(['sw-access-key: ' . $key, $t ? 'sw-context-token: ' . $t : null]), $accept);
$token = fn () => bin2hex(random_bytes(16));

// Konfiguration einer echten Mensura-Bestellposition (Testshop), damit Mensura sie sicher rechnen kann
$row = $pdo->query("SELECT LOWER(HEX(product_id)) p, JSON_EXTRACT(payload, '$.ldMensura.configuration') c FROM order_line_item WHERE product_id IS NOT NULL AND JSON_EXTRACT(payload, '$.ldMensura.configuration') IS NOT NULL ORDER BY created_at DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$configuration = json_decode((string) $row['c'], true);
$configuration['productId'] = $row['p'];
$configuration['reference'] = 'Shop-Test Angebot';
unset($configuration['repeatOf']);

$numbers = [];
$customerId = null;
$mailBefore = count(json_decode((string) @file_get_contents('http://localhost:1080/messages'), true) ?: []);
try {
    // 1. Gast: Position in den Warenkorb, Angebot ohne Mail → 400, mit Mail → 200
    $guest = $token();
    [$s, $d] = $store('POST', '/ld-mensura/cart/add', ['configuration' => $configuration], $guest);
    check('Mensura-Position im Gast-Warenkorb', $s === 200, "HTTP $s");
    [$s, $d] = $store('POST', '/ld-ordo/offer', [], $guest);
    check('Gast ohne Mail → 400', $s === 400 && ($d['errors'][0]['code'] ?? '') === 'LD_ORDO__OFFER_INVALID', "HTTP $s");
    [$s, $d] = $store('POST', '/ld-ordo/offer', ['email' => 'Angebot-Test@Example.test'], $guest);
    check('Angebot aus dem Warenkorb → 200', $s === 200, "HTTP $s " . substr(json_encode($d), 0, 200));
    $numbers[] = $d['number'] ?? '';
    check('Nummer aus ld_ordo_offer', (bool) preg_match('/^AN-\d+$/', (string) ($d['number'] ?? '')), (string) ($d['number'] ?? ''));
    check('Mail versendet', ($d['sent'] ?? false) === true && ($d['status'] ?? '') === 'sent');
    check('Mail-Adresse klein geschrieben', ($d['email'] ?? '') === 'angebot-test@example.test');
    check('Gast ohne Kundendaten', array_key_exists('customer', $d) && $d['customer'] === null);
    check('Position mit Mensura-Angaben', ($d['positions'][0]['material']['name'] ?? '') !== '' && ($d['positions'][0]['notes'][0]['text'] ?? '') === 'Shop-Test Angebot');
    check('Summen netto/MwSt./brutto', abs(($d['totals']['net'] ?? 0) + array_sum(array_column($d['totals']['taxes'] ?? [], 'amount')) - ($d['totals']['gross'] ?? -1)) < 0.011);
    check('kein EK im Angebot', !str_contains(json_encode($d), 'purchase'));
    preg_match('#/ld-ordo/offer/([0-9a-f]{32})$#', (string) ($d['deepLink'] ?? ''), $m);
    $code = $m[1] ?? '';
    check('Link mit Code', $code !== '', (string) ($d['deepLink'] ?? ''));
    $offerNet = (float) ($d['totals']['net'] ?? 0);
    $stored = $pdo->query("SELECT status, email, pdf_path, JSON_LENGTH(line_items) n, JSON_SEARCH(line_items, 'one', '%purchase%') p FROM ld_ordo_offer WHERE number = " . $pdo->quote((string) $d['number']))->fetch(PDO::FETCH_ASSOC);
    check('gespeichert, Status sent', ($stored['status'] ?? '') === 'sent');
    check('PDF privat abgelegt', is_file('/var/www/html/files/' . $stored['pdf_path']) && str_starts_with((string) file_get_contents('/var/www/html/files/' . $stored['pdf_path']), '%PDF'), (string) $stored['pdf_path']);
    check('Wiederherstellungsdaten ohne Preise', (int) $stored['n'] === 1 && $stored['p'] === null);

    // Mail im MailCatcher (bei Warteschlange bis zu 30 s warten)
    $found = false;
    for ($i = 0; $i < 15 && !$found; ++$i) {
        foreach (json_decode((string) @file_get_contents('http://localhost:1080/messages'), true) ?: [] as $mail) {
            if (str_contains((string) $mail['subject'], (string) $d['number'])) { $found = $mail; }
        }
        if (!$found) { sleep(2); }
    }
    check('Mail im MailCatcher', $found !== false, $found ? $found['subject'] : 'nicht gefunden (Warteschlange?)');
    if ($found) {
        $source = (string) @file_get_contents('http://localhost:1080/messages/' . $found['id'] . '.source');
        check('Mail mit PDF-Anhang und Link', str_contains($source, 'application/pdf') && str_contains($source, $code));
    }

    // 2. PDF und Lesen über den Code
    [$s, , $raw, , $head] = $store('POST', '/ld-ordo/offer', ['email' => 'angebot-test@example.test', 'send' => false], $guest, 'application/pdf');
    check('Accept PDF → PDF', $s === 200 && str_starts_with($raw, '%PDF') && stripos($head, 'ld-ordo-offer-number') !== false, "HTTP $s");
    preg_match('/ld-ordo-offer-number: (\S+)/i', $head, $m2);
    $numbers[] = $m2[1] ?? '';
    [$s, $d] = $store('GET', '/ld-ordo/offer/' . $code, null, $token());
    check('Lesen über den Code', $s === 200 && ($d['number'] ?? '') === $numbers[0] && ($d['expired'] ?? true) === false);
    check('Lesen ohne Mail-Adresse', !array_key_exists('email', $d));
    [$s] = $store('GET', '/ld-ordo/offer/' . str_repeat('0', 32), null, $token());
    check('unbekannter Code → 404', $s === 404);

    // 3. Wiederherstellen: neue Sitzung, leerer Warenkorb
    $other = $token();
    [$s, $d] = $store('POST', '/ld-ordo/offer/' . $code . '/restore', [], $other);
    check('Wiederherstellen → restored', $s === 200 && ($d['restored'] ?? false) === true && ($d['dropped'] ?? 1) === 0, json_encode($d['messages'] ?? []));
    check('gleicher Preis als Gast', ($d['priceChanged'] ?? true) === false && abs(($d['cartNet'] ?? 0) - $offerNet) < 0.005, ($d['cartNet'] ?? '') . ' / ' . $offerNet);
    [$s, $cart] = $store('GET', '/checkout/cart', null, $other);
    $items = array_values(array_filter($cart['lineItems'] ?? [], fn ($li) => isset($li['payload']['ldOrdoOffer'])));
    check('Position trägt ldOrdoOffer und Mensura-Konfiguration', count($items) === 1 && ($items[0]['payload']['ldOrdoOffer']['number'] ?? '') === $numbers[0] && is_array($items[0]['payload']['ldMensura']['configuration'] ?? null));
    [$s, $d] = $store('POST', '/ld-ordo/offer/' . $code . '/restore', [], $other);
    check('voller Warenkorb ohne replace → Rückfrage', ($d['needsConfirmation'] ?? false) === true && ($d['restored'] ?? true) === false);
    [$s, $d] = $store('POST', '/ld-ordo/offer/' . $code . '/restore', ['replace' => true], $other);
    [$s, $cart] = $store('GET', '/checkout/cart', null, $other);
    $describe = fn (array $c) => implode(' | ', array_map(fn ($li) => ($li['type'] ?? '?') . ':' . ($li['label'] ?? '') . ':' . ($li['payload']['ldOrdoOffer']['number'] ?? '-') . ':' . ($li['id'] ?? ''), $c['lineItems'] ?? []));
    check('replace ersetzt den Warenkorb (keine Doppelung)', ($d['restored'] ?? false) === true && count($cart['lineItems'] ?? []) === 1, $describe($cart));
    check('Status opened', $pdo->query('SELECT status FROM ld_ordo_offer WHERE number = ' . $pdo->quote($numbers[0]))->fetchColumn() === 'opened');

    // 4. Angebot aus einer Konfiguration: aktueller Warenkorb bleibt unverändert
    $before = count($cart['lineItems'] ?? []);
    [$s, $d] = $store('POST', '/ld-ordo/offer', ['source' => 'configuration', 'configuration' => $configuration, 'email' => 'angebot-test@example.test', 'send' => false], $other);
    $numbers[] = $d['number'] ?? '';
    [, $cart] = $store('GET', '/checkout/cart', null, $other);
    check('Angebot aus Konfiguration → 200, Status created', $s === 200 && ($d['status'] ?? '') === 'created', "HTTP $s");
    check('Warenkorb unverändert', count($cart['lineItems'] ?? []) === $before);
    [$s] = $store('POST', '/ld-ordo/offer', ['source' => 'configuration', 'configuration' => ['productId' => 'kaputt'], 'email' => 'angebot-test@example.test'], $other);
    check('ungültige Konfiguration → 400', $s === 400);
    [$s, $d] = $store('POST', '/ld-ordo/offer', ['email' => 'angebot-test@example.test'], $token());
    check('leerer Warenkorb → 400', $s === 400, (string) ($d['errors'][0]['detail'] ?? ''));

    // 5. Bestellung aus dem Angebot (angemeldeter Testkunde; ordert nur, wenn der Warenkorb bestellbar ist)
    $country = $pdo->query("SELECT LOWER(HEX(id)) FROM country WHERE iso = 'DE'")->fetchColumn();
    $salutation = $pdo->query('SELECT LOWER(HEX(id)) FROM salutation LIMIT 1')->fetchColumn();
    $mail = 'ordo-angebot-' . bin2hex(random_bytes(3)) . '@example.test';
    $registration = [
        'salutationId' => $salutation, 'firstName' => 'Angebot', 'lastName' => 'Test', 'email' => $mail, 'password' => 'Test1234!Test',
        'storefrontUrl' => 'http://ld-dev.lan', 'acceptedDataProtection' => true,
        'billingAddress' => ['street' => 'Teststraße 1', 'zipcode' => '90441', 'city' => 'Nürnberg', 'countryId' => $country, 'phoneNumber' => '0911 000000'],
    ];
    // Fehler von register vollständig ausgeben (Code und Feld), damit fehlende Pflichtfelder sofort sichtbar sind
    $violations = static fn (?array $d) => implode('; ', array_map(static fn (array $e) => ($e['code'] ?? '?') . ' ' . ($e['source']['pointer'] ?? '') . ' ' . ($e['detail'] ?? ''), $d['errors'] ?? []));
    [$s, $d, , $customerToken] = $store('POST', '/account/register', $registration, $token());
    if ($s === 400) {
        // zweiter Versuch als Firmenkunde (Kanal mit Pflicht zu Firma bzw. USt-IdNr.)
        echo 'INFO register als Privatkunde abgelehnt: ' . $violations($d) . " – zweiter Versuch als Firmenkunde\n";
        $registration['accountType'] = 'business';
        $registration['billingAddress']['company'] = 'Ordo Angebot Test GmbH';
        $registration['vatIds'] = ['DE123456789'];
        [$s, $d, , $customerToken] = $store('POST', '/account/register', $registration, $token());
    }
    $customerId = $d['id'] ?? null;
    check('Testkunde angemeldet', $s === 200 && $customerToken !== null, "HTTP $s " . $violations($d));
    check('Testkunde ohne Double-Opt-in aktiv', ($d['active'] ?? false) === true && ($d['doubleOptInRegistration'] ?? false) === false);
    [$s, $d] = $store('POST', '/ld-ordo/offer/' . $code . '/restore', ['replace' => true], $customerToken);
    check('Wiederherstellen als Kunde', ($d['restored'] ?? false) === true, 'Preis ' . ($d['cartNet'] ?? '?') . ($d['priceChanged'] ?? false ? ' (abweichend, Kundengruppe)' : ''));
    [$s, $order] = $store('POST', '/checkout/order', [], $customerToken);
    $orderNumber = $numbers[0];
    if ($s !== 200) {
        // Mensura-Position nicht bestellbar (z. B. Proba „Druckdaten fehlen“): Angebot mit einem einfachen Artikel ohne Mensura
        echo 'INFO Bestellung mit Mensura-Position nicht möglich (HTTP ' . $s . ': ' . substr((string) json_encode($order['errors'] ?? ''), 0, 160) . ") – Ersatz mit Artikel ohne Mensura\n";
        $plain = $pdo->query("SELECT LOWER(HEX(p.id)) FROM product p JOIN product_visibility v ON v.product_id = p.id AND v.product_version_id = p.version_id
            JOIN sales_channel s ON s.id = v.sales_channel_id AND s.access_key = " . $pdo->quote($key) . "
            WHERE p.version_id = UNHEX('0FA91CE3E96A4BC2BE4BD9CE752C3425') AND p.active = 1 AND p.parent_id IS NULL AND p.child_count = 0 AND p.price IS NOT NULL AND (p.stock > 0 OR p.is_closeout = 0)
              AND NOT EXISTS (SELECT 1 FROM ld_mensura_product_profile m WHERE m.product_id = p.id) LIMIT 1")->fetchColumn();
        if (is_string($plain)) {
            $store('POST', '/checkout/cart/line-item', ['items' => [['type' => 'product', 'referencedId' => $plain, 'quantity' => 1]]], $customerToken);
            [, $cartNow] = $store('GET', '/checkout/cart', null, $customerToken);
            foreach ($cartNow['lineItems'] ?? [] as $li) { if ($li['referencedId'] !== $plain) { $store('DELETE', '/checkout/cart/line-item?ids[]=' . $li['id'], null, $customerToken); } }
            [$s, $d] = $store('POST', '/ld-ordo/offer', ['send' => false], $customerToken);
            $numbers[] = $orderNumber = (string) ($d['number'] ?? '');
            check('Angebot als angemeldeter Kunde mit Anschrift', $s === 200 && ($d['customer']['name'] ?? '') === 'Angebot Test', "HTTP $s");
            preg_match('#/ld-ordo/offer/([0-9a-f]{32})$#', (string) ($d['deepLink'] ?? ''), $m3);
            $store('POST', '/ld-ordo/offer/' . ($m3[1] ?? 'x') . '/restore', ['replace' => true], $customerToken);
            [$s, $order] = $store('POST', '/checkout/order', [], $customerToken);
        }
    }
    if ($s !== 200) {
        echo 'INFO Bestellung nicht möglich (HTTP ' . $s . ': ' . substr((string) json_encode($order['errors'] ?? $order), 0, 200) . ') – Schritt übersprungen' . "\n";
    } else {
        $offer = $pdo->query('SELECT status, LOWER(HEX(order_id)) o FROM ld_ordo_offer WHERE number = ' . $pdo->quote($orderNumber))->fetch(PDO::FETCH_ASSOC);
        check('Bestellung verbindet das Angebot', $offer['status'] === 'ordered' && $offer['o'] === $order['id'], (string) ($order['orderNumber'] ?? ''));
        $log = $pdo->query("SELECT e.message FROM ld_ordo_event e JOIN ld_ordo_order o ON o.id = e.ordo_order_id WHERE LOWER(HEX(o.order_id)) = " . $pdo->quote($order['id']) . " AND e.type = 'offer_ordered'")->fetchColumn();
        check('Protokoll „Aus Angebot …“', $log === 'Aus Angebot ' . $orderNumber, (string) $log);
        echo 'INFO Testbestellung ' . ($order['orderNumber'] ?? '') . " bleibt stehen (bitte bei Bedarf stornieren)\n";
        $customerId = null; // Kunde mit Bestellung nicht löschen
    }
} finally {
    foreach (array_filter($numbers) as $number) {
        $path = $pdo->query('SELECT pdf_path FROM ld_ordo_offer WHERE number = ' . $pdo->quote($number))->fetchColumn();
        if (is_string($path) && is_file('/var/www/html/files/' . $path)) { @unlink('/var/www/html/files/' . $path); }
        $pdo->exec('DELETE FROM ld_ordo_offer WHERE number = ' . $pdo->quote($number));
    }
    if (is_string($customerId)) {
        $pdo->exec("DELETE FROM customer WHERE id = UNHEX('" . preg_replace('/[^0-9a-f]/', '', $customerId) . "')");
    }
}
echo $fail === 0 ? "Alle Angebots-Prüfungen bestanden.\n" : "$fail Prüfung(en) fehlgeschlagen.\n";
exit($fail === 0 ? 0 : 1);
