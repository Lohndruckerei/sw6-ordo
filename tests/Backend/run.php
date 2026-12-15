<?php

declare(strict_types=1);

/**
 * Backend-Prüfungen ohne PHPUnit (im Shopware-Container ist es nicht installiert): führt alle *Test.php in
 * tests/Backend aus, mit Datenquellen (statische Methode aus #[DataProvider]). Mit PHPUnit laufen dieselben Tests normal.
 *
 * Aufruf im Container aus dem Plugin-Verzeichnis: php tests/Backend/run.php [Dateifilter]
 * (im Worktree mit SHOPWARE_ROOT=/var/www/html, z. B. für einen Bereich: php tests/Backend/run.php WorkCalendar)
 * Liegt das Plugin in einem Shopware (custom/plugins/LdOrdo), wird dessen vendor/autoload.php geladen; Tests, die
 * Shopware- oder Symfony-Klassen brauchen, melden sich ohne ihn als „übersprungen“ (markTestSkipped).
 */

namespace PHPUnit\Framework {
    if (!class_exists(TestCase::class)) {
        abstract class TestCase
        {
            public static int $count = 0;

            public static function assertSame(mixed $expected, mixed $actual, string $message = ''): void
            {
                ++self::$count;
                if ($expected !== $actual) {
                    throw new \RuntimeException(trim($message . "\nerwartet: " . json_encode($expected, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES) . "\nerhalten: " . json_encode($actual, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES)));
                }
            }

            public static function assertTrue(mixed $actual, string $message = ''): void
            {
                self::assertSame(true, $actual, $message);
            }

            public static function assertContains(mixed $needle, iterable $haystack, string $message = ''): void
            {
                ++self::$count;
                foreach ($haystack as $item) {
                    if ($item === $needle) {
                        return;
                    }
                }
                throw new \RuntimeException('nicht enthalten: ' . $message);
            }

            public static function markTestSkipped(string $message = ''): never
            {
                throw new \PHPUnit\Framework\SkippedTestError($message);
            }

            public static function assertArrayHasKey(int|string $key, array $array, string $message = ''): void
            {
                ++self::$count;
                if (!\array_key_exists($key, $array)) {
                    throw new \RuntimeException('Schlüssel fehlt: ' . $key . ' ' . $message);
                }
            }
        }
    }
}

namespace PHPUnit\Framework {
    if (!class_exists(SkippedTestError::class)) {
        final class SkippedTestError extends \RuntimeException
        {
        }
    }
}

namespace PHPUnit\Framework\Attributes {
    if (!class_exists(DataProvider::class)) {
        #[\Attribute(\Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
        final class DataProvider
        {
            public function __construct(public readonly string $methodName)
            {
            }
        }
    }
}

namespace {
    $root = dirname(__DIR__, 2);
    // Shopware-Autoloader (Plugin unter <shop>/custom/plugins/LdOrdo): Symfony- und Shopware-Klassen für Tests, die sie brauchen
    // im Worktree (custom/plugins/LdOrdo/.claude/worktrees/<bereich>) mit SHOPWARE_ROOT=/var/www/html
    $vendor = (getenv('SHOPWARE_ROOT') ?: dirname($root, 3)) . '/vendor/autoload.php';
    if (is_file($vendor)) {
        require $vendor;
    }
    spl_autoload_register(static function (string $class) use ($root): void {
        foreach (['Lohndruckerei\\Ordo\\Tests\\' => '/tests/', 'Lohndruckerei\\Ordo\\' => '/src/'] as $prefix => $dir) {
            if (str_starts_with($class, $prefix)) {
                $file = $root . $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
                if (is_file($file)) {
                    require $file;
                }

                return;
            }
        }
    });

    $failures = 0;
    $skipped = [];
    // gezielt: php tests/Backend/run.php WorkCalendar (nur Dateien, deren Name den Text enthält)
    $only = $argv[1] ?? '';
    foreach (glob(__DIR__ . '/*Test.php') ?: [] as $file) {
        if ($only !== '' && !str_contains(basename($file), $only)) {
            continue;
        }
        $class = 'Lohndruckerei\\Ordo\\Tests\\Backend\\' . basename($file, '.php');
        $reflection = new ReflectionClass($class);
        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if (!str_starts_with($method->getName(), 'test')) {
                continue;
            }
            $provider = $method->getAttributes(PHPUnit\Framework\Attributes\DataProvider::class)[0] ?? null;
            $sets = $provider ? $class::{$provider->newInstance()->methodName}() : ['' => []];
            foreach ($sets as $name => $args) {
                try {
                    (new $class())->{$method->getName()}(...$args);
                } catch (PHPUnit\Framework\SkippedTestError $e) {
                    $skipped[] = basename($file, '.php') . "::{$method->getName()} $name – " . $e->getMessage();
                } catch (Throwable $e) {
                    ++$failures;
                    fwrite(STDERR, "✗ " . basename($file, '.php') . "::{$method->getName()} $name\n  " . str_replace("\n", "\n  ", $e->getMessage()) . "\n");
                }
            }
        }
    }

    foreach ($skipped as $line) {
        echo "○ übersprungen: $line\n";
    }
    echo $failures ? "✗ $failures Tests fehlgeschlagen.\n" : '✓ Backend: ' . PHPUnit\Framework\TestCase::$count . " Prüfungen bestanden.\n";
    exit($failures ? 1 : 0);
}
