<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Deadline;

use Lohndruckerei\Ordo\Core\Ordo\Calendar\CalendarRules;
use Lohndruckerei\Ordo\Core\Ordo\Calendar\WorkCalendar;
use Lohndruckerei\Ordo\Service\PositionState;

/**
 * Ampel für den Liefertermin je Position (W3, Vertrag 1.41, admin-api.md 5.24.2). Reine Regeln ohne Datenbank.
 *
 * Fertig (`finishDate`) schätzt Ordo so, in dieser Reihenfolge:
 * - `ready`: Position liegt versandbereit → nächster Versandtag.
 * - `supplier`: Lieferanten-Position mit zugesagtem bzw. gewünschtem Liefertermin der Lieferantenbestellung → dieser Tag
 *   (der Lieferant liefert zum Kunden, keine Laufzeit dazu).
 * - `opus`: interne Position mit Restzeit von Opus (0.29 `remaining.throughSeconds`, Kalenderzeit) → jetzt + Restzeit, auf den
 *   nächsten Produktionstag gerundet und um Schließtage verschoben, die keine normalen Wochenenden sind (Feiertage,
 *   Betriebsferien; der Median von Opus enthält sie nicht).
 * - `due`: ohne Schätzung → frühestens der nächste Produktionstag (die Ampel warnt dann nur, wenn der Termin schon zu nah ist).
 *
 * Puffer = Arbeitstage von „fertig“ bis zum Liefertermin, abzüglich der Laufzeit zum Kunden (`TRANSIT_DAYS`, außer beim
 * Lieferanten). Grün ab 2 Tagen Puffer, gelb bei 0–1 („wird knapp“), rot darunter („schafft es nicht“).
 */
final class DeadlineRules
{
    public const GREEN = 'green';
    public const YELLOW = 'yellow';
    public const RED = 'red';

    public const BASIS_READY = 'ready';
    public const BASIS_SUPPLIER = 'supplier';
    public const BASIS_OPUS = 'opus';
    public const BASIS_DUE = 'due';

    /** Laufzeit zum Kunden in Arbeitstagen (Paketdienst, Annahme bis Vectura sie liefert). */
    public const TRANSIT_DAYS = 1;

    /** Höchster Puffer (Arbeitstage), der noch „wird knapp“ heißt. */
    public const TIGHT_DAYS = 1;

    /** Höchstens so viele Tage verschiebt Ordo um Schließtage (Schutz gegen falsche Kalender). */
    private const MAX_SHIFT_DAYS = 60;

    public static function state(int $bufferDays): string
    {
        if ($bufferDays < 0) {
            return self::RED;
        }

        return $bufferDays <= self::TIGHT_DAYS ? self::YELLOW : self::GREEN;
    }

    /**
     * @param array{state: string, target?: ?string, dueDate?: ?string, supplierDate?: ?string, throughSeconds?: ?int} $position
     *
     * @return array{state: string, basis: string, dueDate: string, finishDate: string, bufferDays: int, transitDays: int}|null
     */
    public static function evaluate(array $position, WorkCalendar $calendar, \DateTimeImmutable $now): ?array
    {
        $state = (string) ($position['state'] ?? '');
        $due = self::day($position['dueDate'] ?? null);
        if ($due === null || \in_array($state, PositionState::FINISHED, true)) {
            return null;
        }
        $berlin = $now->setTimezone(new \DateTimeZone('Europe/Berlin'));
        $today = $berlin->format('Y-m-d');
        $supplier = ($position['target'] ?? null) === 'supplier';
        $supplierDate = self::day($position['supplierDate'] ?? null);
        $through = $position['throughSeconds'] ?? null;

        try {
            if ($state === PositionState::READY_TO_SHIP) {
                [$basis, $finish, $transit] = [self::BASIS_READY, $calendar->nextDay($today, 'shipping'), self::TRANSIT_DAYS];
            } elseif ($supplier && $supplierDate !== null) {
                [$basis, $finish, $transit] = [self::BASIS_SUPPLIER, $supplierDate, 0];
            } elseif (!$supplier && \is_int($through) && $through >= 0) {
                $end = $berlin->modify('+' . $through . ' seconds')->format('Y-m-d');
                $finish = $calendar->nextDay($end, 'production');
                $extra = self::closedDays($calendar, $today, $finish);
                if ($extra > 0) {
                    $finish = $calendar->addDays($finish, $extra, 'production');
                }
                [$basis, $transit] = [self::BASIS_OPUS, self::TRANSIT_DAYS];
            } else {
                [$basis, $finish, $transit] = [self::BASIS_DUE, $calendar->nextDay($today, 'production'), $supplier ? 0 : self::TRANSIT_DAYS];
            }
            $buffer = $calendar->countDays($finish, $due, 'work') - $transit;
        } catch (\Throwable) {
            return null;
        }

        return [
            'state' => self::state($buffer),
            'basis' => $basis,
            'dueDate' => $due,
            'finishDate' => $finish,
            'bufferDays' => $buffer,
            'transitDays' => $transit,
        ];
    }

    /** Schließtage für die Produktion in (von, bis], die kein normales Wochenende sind (Feiertag, Betriebsferien). */
    public static function closedDays(WorkCalendar $calendar, string $from, string $to): int
    {
        if ($to <= $from) {
            return 0;
        }
        $weekend = $calendar->weekend()['production'] ?? CalendarRules::DEFAULT_WEEKEND;
        $count = 0;
        $day = new \DateTimeImmutable($from);
        for ($i = 0; $i < self::MAX_SHIFT_DAYS * 7; ++$i) {
            $day = $day->modify('+1 day');
            $key = $day->format('Y-m-d');
            if ($key > $to) {
                break;
            }
            if (!$calendar->isDay($key, 'production') && !\in_array((int) $day->format('N'), $weekend, true)) {
                ++$count;
            }
        }

        return min($count, self::MAX_SHIFT_DAYS);
    }

    /** JJJJ-MM-TT aus Datum oder Zeitpunkt (Europe/Berlin), sonst null. */
    public static function day(mixed $value): ?string
    {
        $value = trim((string) $value, " \"\t");
        if ($value === '' || $value === 'null') {
            return null;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            return $value;
        }
        try {
            return (new \DateTimeImmutable($value))->setTimezone(new \DateTimeZone('Europe/Berlin'))->format('Y-m-d');
        } catch (\Exception) {
            return null;
        }
    }
}
