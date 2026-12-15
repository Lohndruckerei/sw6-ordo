<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Calendar;

use Lohndruckerei\Ordo\Service\HolidayRules;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Lesedienst `ordo.work_calendar` (Vertrag 1.29, admin-api.md 5.19.2) für alle Plugins: „Ist Tag X ein Tag der Art Y?“, nächster Tag,
 * n-ter Tag, Tage zwischen zwei Daten, Liste für einen Zeitraum. Andere Plugins prüfen `has('ordo.work_calendar')` und rufen nur diese
 * öffentlichen Methoden auf (keine Ordo-Klassen importieren). Einstellungen und Einträge werden einmal je Anfrage gelesen.
 */
class WorkCalendar implements ResetInterface
{
    public const VERSION = '1.0';

    /** @var array{region: string, weekend: array<string, list<int>>, entries: list<array<string, mixed>>}|null */
    private ?array $state = null;

    /** @var array<int, array<string, string>> */
    private array $holidayCache = [];

    public function __construct(private readonly CalendarStore $store)
    {
    }

    public function version(): string
    {
        return self::VERSION;
    }

    /** @return list<string> */
    public function types(): array
    {
        return CalendarRules::TYPES;
    }

    public function isDay(string|\DateTimeInterface $date, string $type = 'work', ?string $carrier = null): bool
    {
        $type = CalendarRules::type($type);

        return !$this->describe(CalendarRules::day($date), CalendarRules::carrier($carrier))['off'][$type];
    }

    public function nextDay(string|\DateTimeInterface $from, string $type = 'work', ?string $carrier = null, bool $includeFrom = true): string
    {
        $type = CalendarRules::type($type);
        $carrier = CalendarRules::carrier($carrier);
        $day = CalendarRules::day($from);
        if (!$includeFrom) {
            $day = CalendarRules::shift($day, 1);
        }
        for ($i = 0; $i < CalendarRules::MAX_DAYS; ++$i) {
            if (!$this->describe($day, $carrier)['off'][$type]) {
                return $day;
            }
            $day = CalendarRules::shift($day, 1);
        }

        throw new \RangeException('Kein Tag der Art ' . $type . ' in den nächsten ' . CalendarRules::MAX_DAYS . ' Tagen.');
    }

    public function addDays(string|\DateTimeInterface $from, int $days, string $type = 'work', ?string $carrier = null): string
    {
        $type = CalendarRules::type($type);
        $carrier = CalendarRules::carrier($carrier);
        $day = CalendarRules::day($from);
        if ($days <= 0) {
            return $this->nextDay($day, $type, $carrier);
        }
        $searched = 0;
        while ($days > 0) {
            $day = CalendarRules::shift($day, 1);
            if (++$searched > CalendarRules::MAX_DAYS * 2) {
                throw new \RangeException('Zu wenige Tage der Art ' . $type . ' im Kalender.');
            }
            if (!$this->describe($day, $carrier)['off'][$type]) {
                --$days;
            }
        }

        return $day;
    }

    public function countDays(string|\DateTimeInterface $from, string|\DateTimeInterface $to, string $type = 'work', ?string $carrier = null): int
    {
        $type = CalendarRules::type($type);
        $carrier = CalendarRules::carrier($carrier);
        $from = CalendarRules::day($from);
        $to = CalendarRules::day($to);
        $sign = 1;
        if ($to < $from) {
            [$from, $to, $sign] = [$to, $from, -1];
        }
        if (CalendarRules::span($from, $to) > CalendarRules::MAX_DAYS * 5) {
            throw new \RangeException('Zeitraum zu lang.');
        }
        $count = 0;
        for ($day = CalendarRules::shift($from, 1); $day <= $to; $day = CalendarRules::shift($day, 1)) {
            if (!$this->describe($day, $carrier)['off'][$type]) {
                ++$count;
            }
        }

        return $sign * $count;
    }

    /** @return list<array<string, mixed>> Tage wie 5.19.3 */
    public function days(string|\DateTimeInterface $from, string|\DateTimeInterface $to, ?string $carrier = null, string $locale = 'de-DE'): array
    {
        $from = CalendarRules::day($from);
        $to = CalendarRules::day($to);
        if ($to < $from) {
            throw new \InvalidArgumentException('„to“ liegt vor „from“.');
        }
        if (CalendarRules::span($from, $to) > CalendarRules::MAX_DAYS) {
            throw new \InvalidArgumentException('Höchstens ' . CalendarRules::MAX_DAYS . ' Tage.');
        }
        $carrier = CalendarRules::carrier($carrier);
        $result = [];
        for ($day = $from; $day <= $to; $day = CalendarRules::shift($day, 1)) {
            $result[] = $this->describe($day, $carrier, $locale);
        }

        return $result;
    }

    public function region(): string
    {
        return $this->state()['region'];
    }

    /** @return array<string, list<int>> */
    public function weekend(): array
    {
        return $this->state()['weekend'];
    }

    /** @return list<array<string, mixed>> */
    public function entries(): array
    {
        return $this->state()['entries'];
    }

    public function reset(): void
    {
        $this->state = null;
        $this->holidayCache = [];
    }

    /** @return array<string, mixed> */
    private function describe(string $day, ?string $carrier, string $locale = 'de-DE'): array
    {
        $state = $this->state();
        $year = (int) substr($day, 0, 4);
        $this->holidayCache[$year] ??= HolidayRules::holidays($year, $state['region']);

        return CalendarRules::describe($day, $state['weekend'], $this->holidayCache[$year], $state['entries'], $carrier, $locale);
    }

    /** @return array{region: string, weekend: array<string, list<int>>, entries: list<array<string, mixed>>} */
    private function state(): array
    {
        return $this->state ??= [
            'region' => $this->store->region(),
            'weekend' => $this->store->weekend(),
            'entries' => $this->store->entries(),
        ];
    }
}
