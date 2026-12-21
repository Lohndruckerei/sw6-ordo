<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

/**
 * G-13 (Gesamttest 21.12.): Der Liefertermin einer Lieferantenbestellung (von LieferLotse aus dem Kundentermin errechnet)
 * soll auf keinen freien Tag fallen (Betriebsferien, Feiertag, Wochenende aus dem Kalender 5.19). Der Termin ist ein
 * „spätestens“: Fällt er auf einen freien Tag, gilt der letzte Arbeitstag davor, aber frühestens morgen; gibt es davor
 * keinen, der erste Arbeitstag danach.
 */
final class SupplierDeliveryDateRules
{
    private const MAX_DAYS = 60;

    /**
     * @param string                  $day       JJJJ-MM-TT
     * @param string                  $today     JJJJ-MM-TT (Berliner Zeit)
     * @param callable(string): bool  $isWorkday
     */
    public static function adjust(string $day, string $today, callable $isWorkday): string
    {
        if ($isWorkday($day)) {
            return $day;
        }
        $earliest = self::shift($today, 1);
        for ($i = 1, $candidate = self::shift($day, -1); $i <= self::MAX_DAYS && $candidate >= $earliest; ++$i, $candidate = self::shift($candidate, -1)) {
            if ($isWorkday($candidate)) {
                return $candidate;
            }
        }
        for ($i = 1, $candidate = self::shift($day, 1); $i <= self::MAX_DAYS; ++$i, $candidate = self::shift($candidate, 1)) {
            if ($isWorkday($candidate)) {
                return $candidate;
            }
        }

        return $day;
    }

    private static function shift(string $day, int $days): string
    {
        return (new \DateTimeImmutable($day . ' 12:00:00', new \DateTimeZone('UTC')))->modify(\sprintf('%+d days', $days))->format('Y-m-d');
    }
}
