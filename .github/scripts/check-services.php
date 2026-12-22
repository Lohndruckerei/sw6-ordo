<?php

declare(strict_types=1);

/**
 * Prüft die Argumente in src/Resources/config/services.xml gegen die Konstruktoren (Reflection): Anzahl (Pflicht- und
 * höchstens alle Parameter) und bei Diensten den Typ. Findet z. B. einen Dienst, der an die falsche Stelle gerutscht ist
 * (E29: SystemConfigService als Proba-Provider im TaskService).
 *
 * Braucht den Shopware-Autoloader (Plugin unter custom/plugins/LdOrdo); ohne ihn meldet es „übersprungen“ und endet mit 0.
 * Aufruf aus dem Plugin-Verzeichnis: php .github/scripts/check-services.php
 */
$plugin = dirname(__DIR__, 2);
$autoload = (getenv('SHOPWARE_ROOT') ?: dirname($plugin, 3)) . '/vendor/autoload.php'; // im Worktree SHOPWARE_ROOT=/var/www/html
if (!is_file($autoload)) {
    echo "○ services.xml: übersprungen (kein Shopware-Baum, Plugin liegt nicht unter custom/plugins)\n";
    exit(0);
}
require $autoload;
spl_autoload_register(static function (string $class) use ($plugin): void {
    $prefix = 'Lohndruckerei\\Ordo\\';
    if (str_starts_with($class, $prefix)) {
        $file = $plugin . '/src/' . str_replace('\\', '/', substr($class, \strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

// Dienst-IDs ohne Klassennamen => Typ
$known = [
    'logger' => 'Psr\Log\LoggerInterface',
    'event_dispatcher' => 'Symfony\Component\EventDispatcher\EventDispatcherInterface',
    'service_container' => 'Psr\Container\ContainerInterface',
];
$ns = 'http://symfony.com/schema/dic/services';
$xml = simplexml_load_file($plugin . '/src/Resources/config/services.xml');
if ($xml === false) {
    echo "✗ services.xml nicht lesbar\n";
    exit(1);
}
$xml->registerXPathNamespace('d', $ns);
$errors = [];
$checked = 0;
foreach ($xml->xpath('//d:service') ?: [] as $service) {
    $class = (string) ($service['class'] ?: $service['id']);
    $args = [];
    $calls = [];
    foreach ($service->children($ns) as $child) {
        if ($child->getName() === 'argument') {
            $args[] = $child;
        }
        if ($child->getName() === 'call') {
            $calls[] = (string) $child->attributes()['method'];
        }
    }
    // Befund Rollentest 22.12. (widgets 500, `setBundles` fehlte): jede <call method> muss als öffentliche Methode existieren
    foreach ($calls as $method) {
        if (class_exists($class) && (!method_exists($class, $method) || !(new ReflectionMethod($class, $method))->isPublic())) {
            $errors[] = sprintf('%s: <call method="%s"> gibt es nicht (oder nicht öffentlich)', $class, $method);
        }
    }
    if ($args === [] || !class_exists($class)) {
        continue;
    }
    ++$checked;
    $params = (new ReflectionClass($class))->getConstructor()?->getParameters() ?? [];
    $required = count(array_filter($params, static fn (ReflectionParameter $p): bool => !$p->isOptional()));
    if (count($args) > count($params) || count($args) < $required) {
        $errors[] = sprintf('%s: %d Argumente, Konstruktor hat %d Parameter (%d Pflicht)', $class, count($args), count($params), $required);
        continue;
    }
    foreach ($args as $i => $arg) {
        if ((string) $arg['type'] !== 'service') {
            continue;
        }
        $id = (string) $arg['id'];
        $type = $params[$i]->getType();
        if (!$type instanceof ReflectionNamedType || $type->isBuiltin()) {
            continue;
        }
        $argClass = $known[$id] ?? (str_ends_with($id, '.repository') ? 'Shopware\Core\Framework\DataAbstractionLayer\EntityRepository' : $id);
        if (!class_exists($argClass) && !interface_exists($argClass)) {
            continue; // z. B. optionaler Dienst eines anderen Plugins, das hier nicht liegt
        }
        if (!is_a($argClass, $type->getName(), true) && !is_a($type->getName(), $argClass, true)) {
            $errors[] = sprintf('%s, Argument %d ($%s): %s passt nicht zu %s', $class, $i + 1, $params[$i]->getName(), $id, $type->getName());
        }
    }
}
foreach ($errors as $error) {
    echo "✗ $error\n";
}
if ($errors !== []) {
    echo sprintf("✗ services.xml: %d Fehler in %d Diensten\n", count($errors), $checked);
    exit(1);
}
echo "✓ services.xml: $checked Dienste passen zu ihren Konstruktoren.\n";
