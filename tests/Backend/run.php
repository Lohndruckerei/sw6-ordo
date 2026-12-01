<?php

declare(strict_types=1);

/**
 * Backend-Prüfungen ohne PHPUnit (im Shopware-Container ist es nicht installiert): führt alle *Test.php in
 * tests/Backend aus, mit Datenquellen (statische Methode aus #[DataProvider]). Mit PHPUnit laufen dieselben Tests normal.
 *
 * Aufruf im Container aus dem Plugin-Verzeichnis: php tests/Backend/run.php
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
    foreach (glob(__DIR__ . '/*Test.php') ?: [] as $file) {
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
                } catch (Throwable $e) {
                    ++$failures;
                    fwrite(STDERR, "✗ " . basename($file, '.php') . "::{$method->getName()} $name\n  " . str_replace("\n", "\n  ", $e->getMessage()) . "\n");
                }
            }
        }
    }

    echo $failures ? "✗ $failures Tests fehlgeschlagen.\n" : '✓ Backend: ' . PHPUnit\Framework\TestCase::$count . " Prüfungen bestanden.\n";
    exit($failures ? 1 : 0);
}
