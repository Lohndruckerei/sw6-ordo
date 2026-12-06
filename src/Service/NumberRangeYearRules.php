<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

/**
 * Bestellnummer mit Jahr JJnnnn (umg-nummernkreis a, Vertrag admin-api.md 1.9, 5.6) – reine Regeln.
 * Shopware vergibt die nächste Nummer als max(last_value + 1, start) (IncrementSqlStorage); hebt Ordo `start` zum
 * Jahreswechsel auf JJ0001, beginnt das neue Jahr dort, sonst läuft es normal weiter.
 */
final class NumberRangeYearRules
{
    public const CONFIG_ACTIVE = 'LdOrdo.config.orderNumberYear';
    public const CONFIG_HISTORY = 'LdOrdo.orderNumberYear.history';
    public const HISTORY_MAX = 20;
    public const PATTERN = '{n}';
    public const TYPE = 'order';
    /** Jahreswechsel nach deutscher Zeit (der Betrieb sitzt in Deutschland). */
    public const TIMEZONE = 'Europe/Berlin';
    /** Ab JJ9900 Aufgabe „Nummernkreis fast voll“. */
    public const FULL_FROM = 9900;

    public static function active(mixed $value): bool
    {
        return $value === true || $value === 1 || $value === '1' || $value === 'true';
    }

    public static function year(\DateTimeInterface $now): int
    {
        return (int) \DateTimeImmutable::createFromInterface($now)->setTimezone(new \DateTimeZone(self::TIMEZONE))->format('Y');
    }

    /** 2027 → 270001. */
    public static function target(int $year): int
    {
        return ($year % 100) * 10000 + 1;
    }

    /** Nur Nummernkreise mit genau `{n}` (andere Muster bleiben). */
    public static function applies(?string $pattern): bool
    {
        return $pattern !== null && trim($pattern) === self::PATTERN;
    }

    /** Nur anheben, nie senken. */
    public static function raise(int $start, int $year): ?int
    {
        $target = self::target($year);

        return $target > $start ? $target : null;
    }

    /** Nächste Nummer wie Shopware: max(last_value + 1, start); ohne Zählerstand `start`. */
    public static function next(?int $lastValue, int $start): int
    {
        return $lastValue === null ? $start : max($lastValue + 1, $start);
    }

    /** Ab JJ9900 im laufenden Jahr (die nächste Jahresgrenze JJ+1·10000 ist bald erreicht). */
    public static function almostFull(?int $lastValue, int $year): bool
    {
        if ($lastValue === null) {
            return false;
        }
        $base = ($year % 100) * 10000;

        return $lastValue >= $base + self::FULL_FROM && $lastValue < $base + 10000;
    }

    /** Einmal je Jahr und Nummernkreis. */
    public static function dedupeKey(string $numberRangeId, int $year): string
    {
        return 'number_range:' . strtolower($numberRangeId) . ':' . $year;
    }

    /**
     * @param mixed                $history bisheriger Verlauf
     * @param array<string, mixed> $entry   {at, year, numberRangeId, from, to}
     *
     * @return list<array<string, mixed>> neueste zuerst, höchstens HISTORY_MAX
     */
    public static function history(mixed $history, array $entry): array
    {
        $list = \is_array($history) ? array_values(array_filter($history, 'is_array')) : [];
        array_unshift($list, $entry);

        return \array_slice($list, 0, self::HISTORY_MAX);
    }
}
