<?php

declare(strict_types=1);

/**
 * Frontend-Prüfung Kundensicht (KONZEPT E9, Vertrag docs/contract 0.1): rendert die Twig-Bausteine mit den
 * Beispielfällen aus docs/contract/fixtures/progress und mit Sonderfällen. Texte kommen aus den Storefront-Snippets;
 * ein fehlender Schlüssel ist ein Fehler.
 *
 * Aufruf im Container aus dem Plugin-Verzeichnis: php tests/Frontend/position-progress-check.php
 * (nutzt Twig aus /var/www/html/vendor oder SHOPWARE_ROOT).
 */

$root = dirname(__DIR__, 2);
require (getenv('SHOPWARE_ROOT') ?: '/var/www/html') . '/vendor/autoload.php';

use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;

$snippets = [];
foreach (['de-DE', 'en-GB'] as $locale) {
    $snippets[$locale] = json_decode((string) file_get_contents("$root/src/Resources/snippet/storefront.$locale.json"), true, 512, JSON_THROW_ON_ERROR);
}

function ldOrdoRender(array $snippets, string $locale, string $template, array $vars): string
{
    $twig = new Environment(new FilesystemLoader(dirname(__DIR__, 2) . '/src/Resources/views/storefront/component/ld-ordo'), [
        'autoescape' => 'html',
        'strict_variables' => false,
    ]);
    $twig->addFilter(new TwigFilter('trans', static function (string $key, array $params = []) use ($snippets, $locale): string {
        $value = array_reduce(explode('.', $key), static fn ($node, $part) => is_array($node) ? ($node[$part] ?? null) : null, $snippets[$locale]);
        if (!is_string($value)) {
            throw new RuntimeException("Snippet fehlt ($locale): $key");
        }
        if (str_contains($value, '|')) {
            [$one, $many] = explode('|', $value, 2);
            $value = (int) ($params['%count%'] ?? 0) === 1 ? $one : $many;
        }

        return strtr($value, array_map('strval', $params));
    }));
    $twig->addFilter(new TwigFilter('sw_sanitize', static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES), ['is_safe' => ['html']]));

    return $twig->render($template, $vars);
}

$failures = 0;
$checks = 0;
function ldOrdoExpect(bool $ok, string $what): void
{
    global $failures, $checks;
    ++$checks;
    if (!$ok) {
        ++$failures;
        fwrite(STDERR, "✗ $what\n");
    }
}

$stageLabel = static function (array $p) use ($snippets): string {
    $key = $p['stage'] === 'artwork_missing' && $p['reason'] === 'rejected' ? 'artwork_rejected' : $p['stage'];

    return $snippets['de-DE']['ldOrdo']['progress']['stage'][$key];
};

// 1. Beispielfälle aus dem Vertrag, beide Sprachen
foreach (glob("$root/docs/contract/fixtures/progress/*.json") as $file) {
    $name = basename($file);
    $order = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);

    foreach ($order['positions'] as $i => $p) {
        foreach (['de-DE', 'en-GB'] as $locale) {
            ldOrdoRender($snippets, $locale, 'position-progress.html.twig', ['position' => $p]);
        }
        $html = ldOrdoRender($snippets, 'de-DE', 'position-progress.html.twig', ['position' => $p]);
        $at = "$name [$i] {$p['stage']}";
        ldOrdoExpect(str_contains($html, 'data-ld-ordo-stage="' . $p['stage'] . '"'), "$at: Stufe im Markup");
        ldOrdoExpect(str_contains($html, htmlspecialchars($stageLabel($p))), "$at: Stufentext");
        $button = $p['action']['type'] !== 'none' && $p['action']['url'] !== null;
        ldOrdoExpect(str_contains($html, 'ld-ordo-progress-button') === $button, "$at: Knopf " . ($button ? 'fehlt' : 'zu viel'));
        if ($button) {
            ldOrdoExpect(str_contains($html, 'href="' . $p['action']['url'] . '"'), "$at: Knopf-Adresse");
        }
        $mail = $p['action']['type'] !== 'none' && $p['action']['url'] === null;
        ldOrdoExpect(str_contains($html, 'ld-ordo-progress-mail') === $mail, "$at: Mail-Hinweis " . ($mail ? 'fehlt' : 'zu viel'));
        ldOrdoExpect(str_contains($html, 'ld-ordo-progress-delay') === $p['blocking'], "$at: Verzögerungshinweis");
        foreach ($p['tracking'] as $t) {
            ldOrdoExpect(str_contains($html, $t['code']), "$at: Sendungsnummer");
            if ($t['url'] !== null) {
                ldOrdoExpect(str_contains($html, 'href="' . htmlspecialchars($t['url']) . '"'), "$at: Tracking-Link");
            }
        }
        ldOrdoExpect(!str_contains($html, 'ldOrdo.'), "$at: kein Snippet-Schlüssel sichtbar");
    }

    $summary = trim(ldOrdoRender($snippets, 'de-DE', 'order-summary.html.twig', ['progress' => $order]));
    if ($order['tracked'] && $order['actionRequired'] > 0) {
        $expected = $order['actionRequired'] === 1 ? '1 Position wartet auf Sie' : $order['actionRequired'] . ' Positionen warten auf Sie';
        ldOrdoExpect(str_contains($summary, $expected), "$name: Zusammenfassung „{$expected}“");
    } else {
        ldOrdoExpect($summary === '', "$name: keine Zusammenfassung");
    }
}

// 2. Sonderfälle
$base = [
    'lineItemId' => str_repeat('a', 32), 'label' => 'Test', 'quantity' => 1, 'stage' => 'in_review', 'reason' => null,
    'blocking' => false, 'action' => ['type' => 'none', 'url' => null], 'tracking' => [], 'changedAt' => '2026-11-30T08:00:00+00:00',
];

$html = ldOrdoRender($snippets, 'de-DE', 'position-progress.html.twig', ['position' => ['stage' => 'exchange_requested'] + $base]);
ldOrdoExpect(str_contains($html, 'data-ld-ordo-stage="processing"') && str_contains($html, 'In Bearbeitung'), 'unbekannte Stufe wie processing');

$html = ldOrdoRender($snippets, 'de-DE', 'position-progress.html.twig', ['position' => ['stage' => 'question', 'blocking' => true, 'action' => ['type' => 'answer', 'url' => 'https://shop.test/antwort']] + $base]);
ldOrdoExpect(!str_contains($html, 'ld-ordo-progress-button') && !str_contains($html, 'ld-ordo-progress-mail'), 'unbekannte Aktion wie none');

$html = ldOrdoRender($snippets, 'de-DE', 'position-progress.html.twig', ['position' => ['stage' => 'artwork_missing', 'reason' => 'missing', 'blocking' => true, 'action' => ['type' => 'upload', 'url' => 'javascript:alert(1)']] + $base]);
ldOrdoExpect(!str_contains($html, 'javascript:') && str_contains($html, 'ld-ordo-progress-mail'), 'Adresse ohne http(s) wird nicht verlinkt');

$html = ldOrdoRender($snippets, 'de-DE', 'position-progress.html.twig', ['position' => ['stage' => 'shipped', 'tracking' => [['code' => '<b>X1</b>', 'carrier' => '<script>x</script>', 'url' => null]]] + $base]);
ldOrdoExpect(!str_contains($html, '<script>') && !str_contains($html, '<b>X1') && str_contains($html, '&lt;b&gt;X1'), 'Sendungsdaten werden escaped');

$html = ldOrdoRender($snippets, 'de-DE', 'position-progress.html.twig', ['position' => ['stage' => 'shipped', 'tracking' => [['code' => 'X2', 'carrier' => null, 'url' => 'https://track.test/?a=1&b=2']]] + $base]);
ldOrdoExpect(str_contains($html, 'href="https://track.test/?a=1&amp;b=2"') && str_contains($html, 'rel="noopener noreferrer"'), 'Tracking-Link mit &');

// G-40 (Gesamttest 21.12.): Vorkasse – Bankverbindung statt Zahlungslink; andere Zahlarten wie bisher
$pay = ['stage' => 'payment_open', 'blocking' => true, 'action' => ['type' => 'pay', 'url' => null]] + $base;
$html = ldOrdoRender($snippets, 'de-DE', 'position-progress.html.twig', ['position' => $pay, 'prepayment' => true]);
ldOrdoExpect(str_contains($html, 'Bankverbindung') && !str_contains($html, 'Zahlungslink'), 'Vorkasse: Bankverbindung statt Zahlungslink');
$html = ldOrdoRender($snippets, 'en-GB', 'position-progress.html.twig', ['position' => $pay, 'prepayment' => true]);
ldOrdoExpect(str_contains($html, 'bank details'), 'Vorkasse (en): bank details');
$html = ldOrdoRender($snippets, 'de-DE', 'position-progress.html.twig', ['position' => $pay]);
ldOrdoExpect(str_contains($html, 'Zahlungslink'), 'ohne Vorkasse: Zahlungslink');
$html = ldOrdoRender($snippets, 'de-DE', 'position-progress.html.twig', ['position' => ['stage' => 'artwork_missing', 'blocking' => true, 'action' => ['type' => 'upload', 'url' => null]] + $base, 'prepayment' => true]);
ldOrdoExpect(str_contains($html, 'Hochladen') && !str_contains($html, 'Bankverbindung'), 'Vorkasse ändert nur den Zahlungshinweis');

ldOrdoExpect(trim(ldOrdoRender($snippets, 'de-DE', 'order-summary.html.twig', ['progress' => null])) === '', 'Zusammenfassung ohne Erweiterung leer');

// 3. Lesbarkeit: Badges nur mit text-bg-* (Bootstrap 5.3 wählt die Schriftfarbe passend zur Theme-Farbe, ≥ 4,5:1).
//    Feste Kombinationen aus bg-* und text-* brechen, sobald das Theme die Farbe ändert (Befund Shop-Test 2026-12-02).
$views = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/src/Resources/views", FilesystemIterator::SKIP_DOTS));
foreach ($views as $view) {
    if (!str_ends_with($view->getFilename(), '.twig')) {
        continue;
    }
    $source = (string) file_get_contents($view->getPathname());
    $rel = substr($view->getPathname(), strlen($root) + 1);
    ldOrdoExpect(!preg_match('/(?<![\w-])bg-[\w{]/', $source), "$rel: bg-* ohne text-bg-* (Kontrast hängt vom Theme ab)");
    ldOrdoExpect(!preg_match('/(?<![\w-])text-(dark|white|light|black|body|muted)(?![\w-])/', $source), "$rel: feste Schriftfarbe text-*");
}
foreach (['processing', 'question', 'artwork_missing', 'in_review', 'approval_needed', 'payment_open', 'in_production', 'shipped', 'delivered', 'cancelled'] as $stage) {
    $html = ldOrdoRender($snippets, 'de-DE', 'position-progress.html.twig', ['position' => ['stage' => $stage] + $base]);
    $ok = preg_match('/class="badge ld-ordo-progress-badge (text-bg-(?:primary|secondary|success|info|warning|danger|light|dark))"/', $html);
    ldOrdoExpect($ok === 1, "$stage: Badge mit genau einer text-bg-*-Klasse");
}
$summary = ldOrdoRender($snippets, 'de-DE', 'order-summary.html.twig', ['progress' => ['tracked' => true, 'actionRequired' => 2, 'positions' => []]]);
ldOrdoExpect(str_contains($summary, 'text-bg-warning'), 'Zusammenfassung mit text-bg-warning');

echo $failures ? "✗ $failures von $checks Prüfungen fehlgeschlagen.\n" : "✓ Kundensicht: $checks Prüfungen bestanden.\n";
exit($failures ? 1 : 0);
