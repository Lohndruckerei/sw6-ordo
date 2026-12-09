<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

/**
 * Schalter aus der Plugin-Konfiguration sicher lesen: Shopware speichert je nach Weg (Admin, API, Skript) `false` auch als
 * Text `"false"`; `(bool) "false"` wäre an (Probedurchlauf 09.12.: `autoSendSupplierOrders`). An ist nur true, 1, "1",
 * "true", "on" oder "yes".
 */
final class ConfigFlag
{
    private function __construct()
    {
    }

    public static function on(mixed $value): bool
    {
        if (\is_bool($value)) {
            return $value;
        }
        if (\is_int($value) || \is_float($value)) {
            return $value == 1;
        }
        if (\is_string($value)) {
            return \in_array(strtolower(trim($value)), ['1', 'true', 'on', 'yes'], true);
        }

        return false;
    }
}
