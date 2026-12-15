<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

/**
 * Gesetzliche Feiertage für Werktagsfristen (F32 a, Runde 27), ohne Shopware testbar. Vorgabe „DE“: nur die bundesweiten
 * Feiertage (Neujahr, Karfreitag, Ostermontag, 1. Mai, Christi Himmelfahrt, Pfingstmontag, 3. Oktober, 1. und 2.
 * Weihnachtstag). Mit einem Bundesland aus der Plugin-Konfiguration kommen dessen landesweite Feiertage dazu; nur örtliche
 * (Augsburger Friedensfest, Mariä Himmelfahrt in Teilen Bayerns, Fronleichnam in Teilen Sachsens/Thüringens) nicht.
 * Weitere freie Tage (z. B. Betriebsferien) als Liste: `TT.MM.` (jedes Jahr) oder `JJJJ-MM-TT` (einmal).
 */
final class HolidayRules
{
    public const NATIONWIDE = 'DE';

    /** Bundesländer (ISO 3166-2 ohne „DE-“) und ihre landesweiten Feiertage zusätzlich zu den bundesweiten. */
    public const REGIONS = [
        'BW' => ['epiphany', 'corpus_christi', 'all_saints'],
        'BY' => ['epiphany', 'corpus_christi', 'all_saints'],
        // Bayern, überwiegend katholische Gemeinde: zusätzlich Mariä Himmelfahrt (15.8.); „BY“ gilt z. B. für Nürnberg (ohne 15.8.)
        'BY_KATH' => ['epiphany', 'corpus_christi', 'assumption', 'all_saints'],
        'BE' => ['womens_day'],
        'BB' => ['reformation'],
        'HB' => ['reformation'],
        'HH' => ['reformation'],
        'HE' => ['corpus_christi'],
        'MV' => ['womens_day', 'reformation'],
        'NI' => ['reformation'],
        'NW' => ['corpus_christi', 'all_saints'],
        'RP' => ['corpus_christi', 'all_saints'],
        'SL' => ['corpus_christi', 'assumption', 'all_saints'],
        'SN' => ['reformation', 'repentance'],
        'ST' => ['epiphany', 'reformation'],
        'SH' => ['reformation'],
        'TH' => ['childrens_day', 'reformation'],
    ];

    public static function region(mixed $value): string
    {
        $value = strtoupper(trim(\is_string($value) ? $value : ''));

        return isset(self::REGIONS[$value]) ? $value : self::NATIONWIDE;
    }

    /** Ostersonntag (gregorianisch, Algorithmus nach Gauß/Spencer), ohne Kalender-Erweiterung. */
    public static function easter(int $year): \DateTimeImmutable
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return new \DateTimeImmutable(\sprintf('%04d-%02d-%02d', $year, $month, $day));
    }

    /**
     * Feiertage eines Jahres als `JJJJ-MM-TT` => Schlüssel.
     *
     * @return array<string, string>
     */
    public static function holidays(int $year, string $region = self::NATIONWIDE): array
    {
        $easter = self::easter($year);
        $at = static fn (string $modify): string => $easter->modify($modify)->format('Y-m-d');
        $fixed = static fn (int $month, int $day): string => \sprintf('%04d-%02d-%02d', $year, $month, $day);
        $list = [
            $fixed(1, 1) => 'new_year',
            $at('-2 days') => 'good_friday',
            $at('+1 day') => 'easter_monday',
            $fixed(5, 1) => 'labour_day',
            $at('+39 days') => 'ascension',
            $at('+50 days') => 'whit_monday',
            $fixed(10, 3) => 'german_unity',
            $fixed(12, 25) => 'christmas',
            $fixed(12, 26) => 'boxing_day',
        ];
        $regional = [
            'epiphany' => $fixed(1, 6),
            'womens_day' => $fixed(3, 8),
            'corpus_christi' => $at('+60 days'),
            'assumption' => $fixed(8, 15),
            'childrens_day' => $fixed(9, 20),
            'reformation' => $fixed(10, 31),
            'all_saints' => $fixed(11, 1),
            // Buß- und Bettag: Mittwoch vor dem 23. November
            'repentance' => (new \DateTimeImmutable($fixed(11, 23)))->modify('last wednesday')->format('Y-m-d'),
        ];
        foreach (self::REGIONS[$region] ?? [] as $key) {
            $list[$regional[$key]] = $key;
        }
        ksort($list);

        return $list;
    }

    /**
     * Weitere freie Tage aus der Einstellung: durch Komma, Semikolon oder Zeilenumbruch getrennt, `TT.MM.` (jedes Jahr) oder
     * `JJJJ-MM-TT`. Ungültiges wird ignoriert.
     *
     * @return list<string> `MM-TT` bzw. `JJJJ-MM-TT`
     */
    public static function extra(mixed $value): array
    {
        $result = [];
        foreach (preg_split('/[\s,;]+/', \is_string($value) ? $value : '') ?: [] as $item) {
            if (preg_match('/^(\d{1,2})\.(\d{1,2})\.?$/', $item, $m) && checkdate((int) $m[2], (int) $m[1], 2024)) {
                $result[] = \sprintf('%02d-%02d', (int) $m[2], (int) $m[1]);
            } elseif (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $item, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                $result[] = $item;
            }
        }

        return array_values(array_unique($result));
    }

    /**
     * Werktag? Mo–Fr und weder Feiertag noch weiterer freier Tag.
     *
     * @param list<string> $extra aus extra()
     */
    public static function isWorkday(\DateTimeImmutable $date, string $region = self::NATIONWIDE, array $extra = []): bool
    {
        if ((int) $date->format('N') > 5) {
            return false;
        }
        $day = $date->format('Y-m-d');
        if (isset(self::holidays((int) $date->format('Y'), $region)[$day])) {
            return false;
        }

        return !\in_array($day, $extra, true) && !\in_array($date->format('m-d'), $extra, true);
    }
}
