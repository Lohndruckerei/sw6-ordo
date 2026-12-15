<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Calendar;

use Lohndruckerei\Ordo\Service\HolidayRules;

/**
 * Zentraler Arbeitstage-Kalender (Vertrag 1.29, admin-api.md 5.19, KONZEPT-STATIONEN §11.13): Regeln ohne Shopware, testbar.
 *
 * Ein Tag ist kein Tag der Art `type`, wenn sein Wochentag für die Art Wochenende ist, wenn er ein gesetzlicher Feiertag ist (alle Arten)
 * oder wenn ein eigener Eintrag ihn sperrt (`closed` alle Arten, sonst die passende `no_*`-Art; Einträge mit `carrier` nur, wenn mit diesem
 * Versanddienstleister gefragt wird).
 */
final class CalendarRules
{
    public const TIMEZONE = 'Europe/Berlin';

    public const TYPES = ['work', 'production', 'shipping', 'delivery', 'orders'];

    /** Eintragsart => gesperrte Tagesarten */
    public const KINDS = [
        'closed' => self::TYPES,
        'no_production' => ['production'],
        'no_shipping' => ['shipping'],
        'no_delivery' => ['delivery'],
        'no_orders' => ['orders'],
    ];

    /** Eintragsarten, die einen Versanddienstleister tragen dürfen */
    public const CARRIER_KINDS = ['no_shipping', 'no_delivery'];

    /** Vorschläge für Versanddienstleister (Admin-Design 3), andere Schlüssel sind erlaubt */
    public const CARRIERS = ['gls', 'dpd', 'dhl', 'ups', 'post'];

    public const DEFAULT_WEEKEND = [6, 7];

    /** Höchstens so viele Tage liefern `days`, so weit suchen `nextDay`/`addDays`. */
    public const MAX_DAYS = 400;

    public const MAX_ENTRY_DAYS = 366;

    public const REGION_NAMES = [
        'DE' => ['de-DE' => 'Nur bundesweite Feiertage', 'en-GB' => 'Nationwide holidays only'],
        'BW' => ['de-DE' => 'Baden-Württemberg', 'en-GB' => 'Baden-Württemberg'],
        'BY' => ['de-DE' => 'Bayern (ohne Mariä Himmelfahrt, z. B. Nürnberg)', 'en-GB' => 'Bavaria (without Assumption Day, e.g. Nuremberg)'],
        'BY_KATH' => ['de-DE' => 'Bayern, katholische Gemeinde (mit 15.8.)', 'en-GB' => 'Bavaria, Catholic municipality (with 15 Aug)'],
        'BE' => ['de-DE' => 'Berlin', 'en-GB' => 'Berlin'],
        'BB' => ['de-DE' => 'Brandenburg', 'en-GB' => 'Brandenburg'],
        'HB' => ['de-DE' => 'Bremen', 'en-GB' => 'Bremen'],
        'HH' => ['de-DE' => 'Hamburg', 'en-GB' => 'Hamburg'],
        'HE' => ['de-DE' => 'Hessen', 'en-GB' => 'Hesse'],
        'MV' => ['de-DE' => 'Mecklenburg-Vorpommern', 'en-GB' => 'Mecklenburg-Western Pomerania'],
        'NI' => ['de-DE' => 'Niedersachsen', 'en-GB' => 'Lower Saxony'],
        'NW' => ['de-DE' => 'Nordrhein-Westfalen', 'en-GB' => 'North Rhine-Westphalia'],
        'RP' => ['de-DE' => 'Rheinland-Pfalz', 'en-GB' => 'Rhineland-Palatinate'],
        'SL' => ['de-DE' => 'Saarland', 'en-GB' => 'Saarland'],
        'SN' => ['de-DE' => 'Sachsen', 'en-GB' => 'Saxony'],
        'ST' => ['de-DE' => 'Sachsen-Anhalt', 'en-GB' => 'Saxony-Anhalt'],
        'SH' => ['de-DE' => 'Schleswig-Holstein', 'en-GB' => 'Schleswig-Holstein'],
        'TH' => ['de-DE' => 'Thüringen', 'en-GB' => 'Thuringia'],
    ];

    public const HOLIDAY_NAMES = [
        'new_year' => ['de-DE' => 'Neujahr', 'en-GB' => 'New Year\'s Day'],
        'epiphany' => ['de-DE' => 'Heilige Drei Könige', 'en-GB' => 'Epiphany'],
        'womens_day' => ['de-DE' => 'Internationaler Frauentag', 'en-GB' => 'International Women\'s Day'],
        'good_friday' => ['de-DE' => 'Karfreitag', 'en-GB' => 'Good Friday'],
        'easter_monday' => ['de-DE' => 'Ostermontag', 'en-GB' => 'Easter Monday'],
        'labour_day' => ['de-DE' => 'Tag der Arbeit', 'en-GB' => 'Labour Day'],
        'ascension' => ['de-DE' => 'Christi Himmelfahrt', 'en-GB' => 'Ascension Day'],
        'whit_monday' => ['de-DE' => 'Pfingstmontag', 'en-GB' => 'Whit Monday'],
        'corpus_christi' => ['de-DE' => 'Fronleichnam', 'en-GB' => 'Corpus Christi'],
        'assumption' => ['de-DE' => 'Mariä Himmelfahrt', 'en-GB' => 'Assumption Day'],
        'childrens_day' => ['de-DE' => 'Weltkindertag', 'en-GB' => 'World Children\'s Day'],
        'german_unity' => ['de-DE' => 'Tag der Deutschen Einheit', 'en-GB' => 'German Unity Day'],
        'reformation' => ['de-DE' => 'Reformationstag', 'en-GB' => 'Reformation Day'],
        'all_saints' => ['de-DE' => 'Allerheiligen', 'en-GB' => 'All Saints\' Day'],
        'repentance' => ['de-DE' => 'Buß- und Bettag', 'en-GB' => 'Day of Repentance and Prayer'],
        'christmas' => ['de-DE' => '1. Weihnachtstag', 'en-GB' => 'Christmas Day'],
        'boxing_day' => ['de-DE' => '2. Weihnachtstag', 'en-GB' => 'Boxing Day'],
    ];

    /** Kalendertag `JJJJ-MM-TT` aus Text oder Zeitpunkt (nach Europe/Berlin), sonst \InvalidArgumentException. */
    public static function day(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return \DateTimeImmutable::createFromInterface($value)->setTimezone(new \DateTimeZone(self::TIMEZONE))->format('Y-m-d');
        }
        if (\is_string($value) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return $value;
        }

        throw new \InvalidArgumentException('Ungültiges Datum, erwartet JJJJ-MM-TT: ' . (\is_scalar($value) ? (string) $value : get_debug_type($value)));
    }

    public static function type(string $type): string
    {
        if (!\in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException('Unbekannte Tagesart: ' . $type . ' (erlaubt: ' . implode(', ', self::TYPES) . ')');
        }

        return $type;
    }

    public static function carrier(mixed $value): ?string
    {
        $value = strtolower(trim(\is_string($value) ? $value : ''));

        return $value === '' ? null : mb_substr($value, 0, 32);
    }

    public static function shift(string $day, int $days): string
    {
        return (new \DateTimeImmutable($day . ' 12:00:00', new \DateTimeZone('UTC')))->modify(($days >= 0 ? '+' : '') . $days . ' days')->format('Y-m-d');
    }

    /**
     * Wochenende je Art aus der Einstellung; fehlt eine Art oder ist sie ungültig, gilt Samstag und Sonntag.
     *
     * @return array<string, list<int>>
     */
    public static function weekend(mixed $value): array
    {
        $value = \is_string($value) ? json_decode($value, true) : $value;
        $result = [];
        foreach (self::TYPES as $type) {
            $days = \is_array($value) && isset($value[$type]) && \is_array($value[$type]) ? $value[$type] : null;
            if ($days === null) {
                $result[$type] = self::DEFAULT_WEEKEND;
                continue;
            }
            $days = array_values(array_unique(array_filter(array_map('intval', $days), static fn (int $d): bool => $d >= 1 && $d <= 7)));
            sort($days);
            $result[$type] = \count($days) > 6 ? self::DEFAULT_WEEKEND : $days;
        }

        return $result;
    }

    /**
     * Prüft das Wochenende aus der Einrichtung streng (Fehlertext für den Benutzer).
     *
     * @return array<string, list<int>>
     */
    public static function validateWeekend(mixed $value): array
    {
        if (!\is_array($value)) {
            throw new \DomainException('Bitte das Wochenende je Tagesart angeben.');
        }
        foreach (self::TYPES as $type) {
            $days = $value[$type] ?? [];
            if (!\is_array($days)) {
                throw new \DomainException('Ungültiges Wochenende für ' . $type . '.');
            }
            foreach ($days as $d) {
                if (!is_numeric($d) || (int) $d < 1 || (int) $d > 7) {
                    throw new \DomainException('Ungültiger Wochentag ' . (\is_scalar($d) ? (string) $d : '') . ' (1 = Montag bis 7 = Sonntag).');
                }
            }
            if (\count(array_unique(array_map('intval', $days))) > 6) {
                throw new \DomainException('Mindestens ein Wochentag muss für jede Tagesart offen bleiben.');
            }
        }

        return self::weekend($value);
    }

    /**
     * Eingabe eines Eintrags prüfen und säubern.
     *
     * @param array<string, mixed> $input
     *
     * @return array{name: string, from: string, to: string, yearly: bool, kinds: list<string>, carrier: ?string, note: ?string}
     */
    public static function validateEntry(array $input): array
    {
        $name = trim((string) ($input['name'] ?? ''));
        if ($name === '') {
            throw new \DomainException('Bitte einen Namen angeben, z. B. „Betriebsurlaub“ oder „Heiligabend“.');
        }
        if (mb_strlen($name) > 120) {
            throw new \DomainException('Der Name ist zu lang (höchstens 120 Zeichen).');
        }
        try {
            $from = self::day($input['from'] ?? null);
            $toRaw = $input['to'] ?? null;
            $to = $toRaw === null || $toRaw === '' ? $from : self::day($toRaw);
        } catch (\InvalidArgumentException) {
            throw new \DomainException('Bitte ein gültiges Datum angeben (von, bis).');
        }
        if ($to < $from) {
            throw new \DomainException('„Bis“ liegt vor „von“.');
        }
        if (self::span($from, $to) > self::MAX_ENTRY_DAYS) {
            throw new \DomainException('Ein Eintrag umfasst höchstens ' . self::MAX_ENTRY_DAYS . ' Tage.');
        }
        $kinds = array_values(array_unique(array_map('strval', \is_array($input['kinds'] ?? null) ? $input['kinds'] : [])));
        if ($kinds === []) {
            throw new \DomainException('Bitte wählen, was an diesem Tag frei ist (z. B. arbeitsfrei oder versandfrei).');
        }
        foreach ($kinds as $kind) {
            if (!isset(self::KINDS[$kind])) {
                throw new \DomainException('Unbekannte Art: ' . $kind . '.');
            }
        }
        if (\in_array('closed', $kinds, true)) {
            $kinds = ['closed'];
        }
        $carrier = self::carrier($input['carrier'] ?? null);
        if ($carrier !== null && array_intersect($kinds, self::CARRIER_KINDS) === []) {
            throw new \DomainException('Ein Versanddienstleister passt nur zu „versandfrei“ oder „lieferfrei“.');
        }
        if ($carrier !== null && array_diff($kinds, self::CARRIER_KINDS) !== []) {
            throw new \DomainException('Mit Versanddienstleister nur „versandfrei“ und „lieferfrei“ wählen; andere Arten als eigenen Eintrag ohne Dienstleister anlegen.');
        }
        $note = trim((string) ($input['note'] ?? ''));

        return [
            'name' => $name,
            'from' => $from,
            'to' => $to,
            'yearly' => filter_var($input['yearly'] ?? false, \FILTER_VALIDATE_BOOL),
            'kinds' => $kinds,
            'carrier' => $carrier,
            'note' => $note === '' ? null : mb_substr($note, 0, 1000),
        ];
    }

    /** Anzahl Tage von `from` bis `to` einschließlich. */
    public static function span(string $from, string $to): int
    {
        return (int) (new \DateTimeImmutable($from))->diff(new \DateTimeImmutable($to))->days + 1;
    }

    /**
     * Trifft der Eintrag den Tag? Jährliche Einträge vergleichen nur Monat und Tag (auch über den Jahreswechsel).
     *
     * @param array{from: string, to: string, yearly: bool} $entry
     */
    public static function covers(array $entry, string $day): bool
    {
        if (!$entry['yearly']) {
            return $day >= $entry['from'] && $day <= $entry['to'];
        }
        $md = substr($day, 5);
        $from = substr($entry['from'], 5);
        $to = substr($entry['to'], 5);
        $years = (int) substr($entry['to'], 0, 4) - (int) substr($entry['from'], 0, 4);
        if ($years > 0 || $to < $from) {
            // über den Jahreswechsel (z. B. 24.12.–02.01.)
            return $md >= $from || $md <= $to;
        }

        return $md >= $from && $md <= $to;
    }

    /**
     * Ein Tag wie 5.19.3.
     *
     * @param array<string, list<int>> $weekend aus weekend()
     * @param array<string, string> $holidays `JJJJ-MM-TT` => Schlüssel (HolidayRules::holidays, passende Jahre)
     * @param list<array<string, mixed>> $entries normalisierte Einträge (id, name, from, to, yearly, kinds, carrier)
     *
     * @return array<string, mixed>
     */
    public static function describe(string $day, array $weekend, array $holidays, array $entries, ?string $carrier = null, string $locale = 'de-DE'): array
    {
        $date = new \DateTimeImmutable($day . ' 12:00:00');
        $weekday = (int) $date->format('N');
        $holidayKey = $holidays[$day] ?? null;
        $hits = [];
        $blocked = [];
        foreach ($entries as $entry) {
            if (!self::covers($entry, $day)) {
                continue;
            }
            $hits[] = ['id' => $entry['id'] ?? null, 'name' => $entry['name'], 'kinds' => $entry['kinds'], 'carrier' => $entry['carrier'] ?? null];
            if (($entry['carrier'] ?? null) !== null && $entry['carrier'] !== $carrier) {
                continue;
            }
            foreach ($entry['kinds'] as $kind) {
                foreach (self::KINDS[$kind] ?? [] as $type) {
                    $blocked[$type] = true;
                }
            }
        }
        $off = [];
        foreach (self::TYPES as $type) {
            $off[$type] = $holidayKey !== null || isset($blocked[$type]) || \in_array($weekday, $weekend[$type] ?? self::DEFAULT_WEEKEND, true);
        }
        $holiday = null;
        if ($holidayKey !== null) {
            $names = self::HOLIDAY_NAMES[$holidayKey] ?? ['de-DE' => $holidayKey, 'en-GB' => $holidayKey];
            $holiday = ['key' => $holidayKey, 'name' => $names[$locale] ?? $names['de-DE'], 'names' => $names];
        }
        $label = $holiday['name'] ?? ($hits !== [] ? implode(' · ', array_unique(array_column($hits, 'name'))) : null);

        return [
            'date' => $day,
            'weekday' => $weekday,
            'week' => (int) $date->format('W'),
            'off' => $off,
            'weekend' => \in_array($weekday, $weekend['work'] ?? self::DEFAULT_WEEKEND, true),
            'holiday' => $holiday,
            'entries' => $hits,
            'label' => $label,
        ];
    }

    /**
     * Gesetzliche Feiertage der Jahre von `from` bis `to`.
     *
     * @return array<string, string>
     */
    public static function holidays(string $from, string $to, string $region): array
    {
        $result = [];
        for ($year = (int) substr($from, 0, 4); $year <= (int) substr($to, 0, 4); ++$year) {
            $result += HolidayRules::holidays($year, $region);
        }

        return $result;
    }

    public static function locale(?string $code): string
    {
        return $code !== null && str_starts_with(strtolower($code), 'en') ? 'en-GB' : 'de-DE';
    }
}
