<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Insight;

/**
 * Startseite aus Widgets (Vertrag 1.32, admin-api.md 5.20; KONZEPT-STATIONEN §11.11): reine Regeln ohne Datenbank.
 *
 * - Widget-Schlüssel `<plugin>.<key>` (z. B. `ordo.follow_ups_today`, `proba.to_check`), gleich dem Kachel-Schlüssel aus 1.25.
 * - Definition: `{key, plugin, area, label, description, size, sizes, kind, standard, required, settings[{name, type, options?, default}], privilege, to, order}`.
 * - Layout (je Benutzer bzw. Vorlage): `[{key, size, settings}]`; „Jetzt zu tun“ (`ordo.now`) steht immer oben und bleibt.
 * - Anordnung (`arrangement`, Wunsch „Boxen verschieben“, Admin-Design 4.24): `grouped` (Vorgabe, nach Arbeitsplatz gruppiert) oder `free`
 *   (eigene Reihenfolge über Gruppen hinweg). „Meine Aufgaben“ ist Pflicht, aber verschiebbar (`movable`).
 */
final class WidgetRules
{
    public const NOW = 'ordo.now';
    public const SIZES = ['S', 'M', 'L'];
    public const KINDS = ['tile', 'station', 'clock', 'countdown', 'holidays', 'note', 'weather', 'search', 'mytasks'];

    /** A5 „Mein Tag“ (Testtag 20.12., Admin-Design 7.41): „Meine Aufgaben“ steht bei jedem direkt unter „Jetzt zu tun“. */
    public const MY_DAY = 'ordo.my_day';
    public const AREAS = ['general', 'service', 'artwork', 'production', 'logistics', 'accounting', 'chef'];
    public const AREA_LABELS = [
        'general' => ['Für alle und Allgemeines', 'For everyone and general'],
        'service' => ['Kundenservice', 'Customer service'],
        'artwork' => ['Datenprüfung', 'Artwork check'],
        'production' => ['Produktion', 'Production'],
        'logistics' => ['Logistik', 'Logistics'],
        'accounting' => ['Buchhaltung', 'Accounting'],
        'chef' => ['Chef', 'Management'],
    ];
    /** Bereich der Rollengruppe (StatisticsRules::roleGroups) */
    public const GROUP_AREAS = ['chef' => 'chef', 'service' => 'service', 'artwork' => 'artwork', 'production' => 'production',
        'logistics' => 'logistics', 'accounting' => 'accounting'];
    /** Bereich der Kacheln anderer Plugins ohne eigene Definition (`addWidget`) */
    public const PLUGIN_AREAS = ['proba' => 'artwork', 'opus' => 'production', 'vectura' => 'logistics', 'pecunia' => 'accounting',
        'lieferlotse' => 'service', 'mensura' => 'service', 'partnerportal' => 'service'];
    public const PERIODS = ['today', 'tomorrow', 'week', 'month'];
    public const SETTINGS = ['period', 'station', 'mine', 'text'];
    /** Name des gespeicherten Werts je Einstellungsart */
    public const SETTING_NAMES = ['period' => 'period', 'station' => 'stationId', 'mine' => 'mine', 'text' => 'text'];
    public const MAX_WIDGETS = 40;
    public const GROUPED = 'grouped';
    public const FREE = 'free';
    public const ARRANGEMENTS = [self::GROUPED, self::FREE];
    public const MAX_NOTE = 2000;

    /**
     * Definition normalisieren; null bei fehlendem Schlüssel oder Namen.
     *
     * @param array<string, mixed> $raw
     *
     * @return array<string, mixed>|null
     */
    public static function definition(array $raw): ?array
    {
        $plugin = strtolower(trim((string) ($raw['plugin'] ?? '')));
        $key = trim((string) ($raw['key'] ?? ''));
        $label = trim((string) ($raw['label'] ?? ''));
        if ($plugin === '' || $key === '' || $label === '' || !preg_match('/^[a-z0-9_]+$/', $plugin) || !preg_match('/^[a-z0-9_.:-]+$/i', $key)) {
            return null;
        }
        $full = str_starts_with($key, $plugin . '.') ? $key : $plugin . '.' . $key;
        $sizes = array_values(array_intersect(self::SIZES, array_map('strtoupper', \is_array($raw['sizes'] ?? null) ? $raw['sizes'] : self::SIZES)));
        $sizes = $sizes === [] ? self::SIZES : $sizes;
        $size = strtoupper((string) ($raw['size'] ?? ''));
        $size = \in_array($size, $sizes, true) ? $size : $sizes[0];
        $area = \in_array($raw['area'] ?? null, self::AREAS, true) ? $raw['area'] : (self::PLUGIN_AREAS[$plugin] ?? 'general');
        $settings = [];
        foreach (\is_array($raw['settings'] ?? null) ? $raw['settings'] : [] as $setting) {
            $setting = \is_string($setting) ? ['type' => $setting] : (\is_array($setting) ? $setting : []);
            // Schema wie Admin-Design 4.6 (`ldd-widget-settings`): {name, type, options[{value, label}], default}; `key` als ältere Schreibweise
            $type = $setting['type'] ?? $setting['key'] ?? null;
            if (!\in_array($type, self::SETTINGS, true) || isset($settings[$type])) {
                continue;
            }
            $entry = ['name' => self::SETTING_NAMES[$type], 'type' => $type, 'label' => 'ld-ordo.widgets.setting.' . $type];
            if ($type === 'period') {
                $values = array_map(static fn ($o) => \is_array($o) ? ($o['value'] ?? null) : $o, \is_array($setting['options'] ?? null) ? $setting['options'] : ['today', 'week', 'month']);
                // Reihenfolge der Meldung bleibt: die erste Option ist die Vorgabe (z. B. Umsatz: Monat zuerst)
                $values = array_values(array_unique(array_filter($values, static fn ($v): bool => \in_array($v, self::PERIODS, true))));
                $values = $values === [] ? ['today'] : $values;
                $entry['options'] = array_map(static fn (string $v): array => ['value' => $v, 'label' => 'ld-ordo.widgets.period.' . $v], $values);
                $entry['default'] = \in_array($setting['default'] ?? null, $values, true) ? $setting['default'] : $values[0];
            } elseif ($type === 'mine') {
                $entry['default'] = (bool) ($setting['default'] ?? false);
            } else {
                $entry['default'] = null;
            }
            $settings[$type] = $entry;
        }
        $kind = \in_array($raw['kind'] ?? null, self::KINDS, true) ? $raw['kind'] : 'tile';

        return [
            'key' => $full,
            'plugin' => $plugin,
            'area' => $area,
            'label' => $label,
            'description' => trim((string) ($raw['description'] ?? '')),
            'size' => $size,
            'sizes' => $sizes,
            'kind' => $kind,
            // ★ in der Vorlage: true = im eigenen Bereich, Liste = in diesen Bereichen (z. B. „Überfällig“ für Chef)
            'standard' => self::standardAreas($raw['standard'] ?? false, $area),
            'required' => \in_array($full, [self::NOW, self::MY_DAY], true),
            // „Boxen verschieben“: nicht entfernbar, aber frei verschiebbar; fest oben bleibt nur „Jetzt zu tun“
            'movable' => $full === self::MY_DAY,
            'settings' => array_values($settings),
            'privilege' => isset($raw['privilege']) && $raw['privilege'] !== '' ? (string) $raw['privilege'] : null,
            'to' => \is_array($raw['to'] ?? null) ? $raw['to'] : null,
            'order' => (int) ($raw['order'] ?? 100),
        ];
    }

    /** @return list<string> */
    private static function standardAreas(mixed $standard, string $area): array
    {
        if ($standard === true) {
            return [$area];
        }

        return \is_array($standard) ? array_values(array_intersect(self::AREAS, $standard)) : [];
    }

    /**
     * Definition aus einer Kachel ohne eigene Definition (Plugins, die nur `addTile` kennen): Größe aus der Form der Kachel.
     *
     * @param array<string, mixed> $tile normalisiert (StatisticsRules::tile)
     *
     * @return array<string, mixed>|null
     */
    public static function fromTile(array $tile, ?string $group = null): ?array
    {
        $size = ($tile['series'] ?? []) !== [] ? 'L' : (($tile['rows'] ?? []) !== [] ? 'M' : 'S');

        return self::definition([
            'key' => $tile['key'] ?? '',
            'plugin' => $tile['plugin'] ?? '',
            'label' => $tile['label'] ?? '',
            'description' => $tile['hint'] ?? '',
            'area' => $group !== null ? (self::GROUP_AREAS[$group] ?? null) : null,
            'size' => $size,
            'privilege' => $tile['privilege'] ?? null,
            'to' => $tile['to'] ?? null,
            'order' => $tile['order'] ?? 100,
        ]);
    }

    /** Vollständiger Widget-Schlüssel einer Kachel. */
    public static function tileKey(array $tile): string
    {
        $plugin = strtolower((string) ($tile['plugin'] ?? ''));
        $key = (string) ($tile['key'] ?? '');

        return str_starts_with($key, $plugin . '.') ? $key : $plugin . '.' . $key;
    }

    /**
     * Einstellungen eines Widgets nach seiner Definition prüfen; Unbekanntes fällt weg, Fehlendes bekommt die Vorgabe.
     *
     * @param array<string, mixed> $definition
     * @param list<string> $stationIds erlaubte Stationen (die des Benutzers)
     *
     * @return array<string, mixed>
     */
    public static function settings(mixed $raw, array $definition, array $stationIds): array
    {
        $raw = \is_array($raw) ? $raw : [];
        $result = [];
        foreach ($definition['settings'] as $setting) {
            switch ($setting['type']) {
                case 'period':
                    $result['period'] = \in_array($raw['period'] ?? null, array_column($setting['options'], 'value'), true) ? $raw['period'] : $setting['default'];
                    break;
                case 'mine':
                    $result['mine'] = \array_key_exists('mine', $raw) ? (bool) $raw['mine'] : (bool) $setting['default'];
                    break;
                case 'station':
                    $id = \is_string($raw['stationId'] ?? null) ? strtolower($raw['stationId']) : null;
                    $result['stationId'] = $id !== null && \in_array($id, $stationIds, true) ? $id : null;
                    break;
                case 'text':
                    $text = \is_string($raw['text'] ?? null) ? str_replace("\r\n", "\n", $raw['text']) : '';
                    $result['text'] = mb_substr($text, 0, self::MAX_NOTE);
                    break;
            }
        }

        return $result;
    }

    /** Anordnung prüfen: nur `free` oder `grouped`; alles andere (fehlt, alt, kaputt) gilt als `grouped`. */
    public static function arrangement(mixed $raw): string
    {
        return $raw === self::FREE ? self::FREE : self::GROUPED;
    }

    /**
     * Layout normalisieren: nur bekannte Widgets, jedes höchstens einmal (Ausnahme: `station` je Station), Größe erlaubt,
     * „Jetzt zu tun“ vorn. Unbekannte Schlüssel fallen weg (Plugin aus, Recht entzogen); beim nächsten Speichern ist der Eintrag fort.
     * „Meine Aufgaben“ behält seinen Platz aus dem Layout (verschiebbar); fehlt es, kommt es bei `grouped` direkt unter „Jetzt zu tun“,
     * bei `free` ans Ende (die eigene Reihenfolge bleibt unberührt).
     *
     * @param array<string, array<string, mixed>> $definitions Schlüssel => Definition (nur erlaubte)
     * @param list<string> $stationIds
     *
     * @return list<array{key: string, size: string, settings: array<string, mixed>}>
     */
    public static function layout(mixed $raw, array $definitions, array $stationIds, string $arrangement = self::GROUPED): array
    {
        $items = [];
        $seen = [];
        $raw = \is_array($raw) ? array_values($raw) : [];
        foreach ($raw as $entry) {
            if (!\is_array($entry) || !\is_string($entry['key'] ?? null) || !isset($definitions[$entry['key']]) || $entry['key'] === self::NOW) {
                continue;
            }
            $definition = $definitions[$entry['key']];
            $settings = $entry['key'] === self::MY_DAY ? [] : self::settings($entry['settings'] ?? [], $definition, $stationIds);
            $identity = $definition['key'] . ($definition['kind'] === 'station' ? '#' . ($settings['stationId'] ?? '') : '');
            if (isset($seen[$identity]) || ($definition['kind'] === 'station' && ($settings['stationId'] ?? null) === null)) {
                continue;
            }
            $seen[$identity] = true;
            $size = strtoupper((string) ($entry['size'] ?? ''));
            $items[] = ['key' => $definition['key'], 'size' => \in_array($size, $definition['sizes'], true) ? $size : $definition['size'],
                'settings' => $settings];
        }
        if (isset($definitions[self::MY_DAY]) && !isset($seen[self::MY_DAY])) {
            $mine = ['key' => self::MY_DAY, 'size' => $definitions[self::MY_DAY]['size'], 'settings' => []];
            if (self::arrangement($arrangement) === self::FREE) {
                $items[] = $mine;
            } else {
                array_unshift($items, $mine);
            }
        }
        if (isset($definitions[self::NOW])) {
            $now = $definitions[self::NOW];
            $old = array_values(array_filter($raw, static fn ($e): bool => \is_array($e) && ($e['key'] ?? null) === self::NOW))[0] ?? [];
            $size = strtoupper((string) ($old['size'] ?? ''));
            array_unshift($items, ['key' => self::NOW, 'size' => \in_array($size, $now['sizes'], true) ? $size : $now['size'],
                'settings' => self::settings($old['settings'] ?? [], $now, $stationIds)]);
        }
        $items = \array_slice($items, 0, self::MAX_WIDGETS);
        // „Meine Aufgaben“ darf beim Abschneiden nicht verloren gehen (Pflicht): dann weicht das letzte frei gewählte Widget
        if (isset($definitions[self::MY_DAY]) && !\in_array(self::MY_DAY, array_column($items, 'key'), true)) {
            $kept = array_values(array_filter($raw, static fn ($e): bool => \is_array($e) && ($e['key'] ?? null) === self::MY_DAY))[0] ?? [];
            $size = strtoupper((string) ($kept['size'] ?? ''));
            $items[\count($items) - 1] = ['key' => self::MY_DAY,
                'size' => \in_array($size, $definitions[self::MY_DAY]['sizes'], true) ? $size : $definitions[self::MY_DAY]['size'], 'settings' => []];
        }

        return $items;
    }

    /**
     * Vorgabe ohne gespeicherte Vorlage: „Jetzt zu tun“ und die ★-Widgets der Bereiche (Allgemein immer), sortiert nach Bereich.
     *
     * @param array<string, array<string, mixed>> $definitions
     * @param list<string> $groups Rollengruppen der Startseite
     *
     * @return list<array{key: string, size: string, settings: array<string, mixed>}>
     */
    public static function defaultLayout(array $definitions, array $groups): array
    {
        $areas = ['general' => true];
        foreach ($groups as $group) {
            if (isset(self::GROUP_AREAS[$group])) {
                $areas[self::GROUP_AREAS[$group]] = true;
            }
        }
        $picked = array_filter($definitions, static fn (array $d): bool => $d['kind'] !== 'station'
            && array_filter($d['standard'], static fn (string $a): bool => isset($areas[$a])) !== []);
        $rank = array_flip(self::AREAS);
        uasort($picked, static fn (array $a, array $b): int => [$rank[$a['area']], $a['order'], $a['key']] <=> [$rank[$b['area']], $b['order'], $b['key']]);
        $raw = array_map(static fn (array $d): array => ['key' => $d['key'], 'size' => $d['size']], array_values($picked));

        return self::layout($raw, $definitions, []);
    }

    /**
     * Zeitraum eines Widgets als [von, bis) in der Zeitzone von `$now`.
     *
     * @return array{0: \DateTimeImmutable, 1: \DateTimeImmutable}
     */
    public static function period(string $period, \DateTimeImmutable $now): array
    {
        $today = $now->setTime(0, 0);

        return match ($period) {
            'tomorrow' => [$today->modify('+1 day'), $today->modify('+2 days')],
            'week' => [$today->modify('-' . ((int) $today->format('N') - 1) . ' days'), $today->modify('+' . (8 - (int) $today->format('N')) . ' days')],
            'month' => [$today->modify('first day of this month'), $today->modify('first day of next month')],
            default => [$today, $today->modify('+1 day')],
        };
    }

    /**
     * Countdown bis Feierabend und Wochenende (§11.11 „Allgemein“). `$isWorkday(Y-m-d)` fragt den Arbeitstage-Kalender (Art `work`).
     *
     * @param callable(string): bool $isWorkday
     *
     * @return array{end: ?string, weekend: ?string, workday: bool}
     */
    public static function countdown(\DateTimeImmutable $now, string $endTime, callable $isWorkday): array
    {
        if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $endTime, $m)) {
            $m = [null, '17', '00'];
        }
        $at = static fn (\DateTimeImmutable $day): \DateTimeImmutable => $day->setTime((int) $m[1], (int) $m[2]);
        $day = $now->setTime(0, 0);
        $today = $isWorkday($day->format('Y-m-d'));
        // nächster Feierabend: heute (falls Arbeitstag und noch nicht vorbei), sonst am nächsten Arbeitstag
        $end = null;
        for ($i = 0; $i < 31; ++$i) {
            $candidate = $day->modify('+' . $i . ' days');
            if ($isWorkday($candidate->format('Y-m-d')) && $at($candidate) > $now) {
                $end = $at($candidate);
                break;
            }
        }
        // Wochenende: Feierabend am letzten Arbeitstag vor dem nächsten freien Tag
        $weekend = null;
        if ($end !== null) {
            $last = $end->setTime(0, 0);
            for ($i = 0; $i < 31 && $isWorkday($last->modify('+1 day')->format('Y-m-d')); ++$i) {
                $last = $last->modify('+1 day');
            }
            $weekend = $at($last);
        }

        return ['end' => $end?->format(\DATE_ATOM), 'weekend' => $weekend?->format(\DATE_ATOM), 'workday' => $today];
    }

    /**
     * Antwort von Open-Meteo (`current` + `daily`) in ein ruhiges Format: null, wenn etwas fehlt.
     *
     * @return array<string, mixed>|null
     */
    public static function weather(mixed $json, bool $german): ?array
    {
        if (!\is_array($json) || !\is_array($json['current'] ?? null) || !is_numeric($json['current']['temperature_2m'] ?? null)) {
            return null;
        }
        $current = $json['current'];
        $code = (int) ($current['weather_code'] ?? -1);
        $days = [];
        $daily = \is_array($json['daily'] ?? null) ? $json['daily'] : [];
        foreach (\array_slice(\is_array($daily['time'] ?? null) ? $daily['time'] : [], 0, 3) as $i => $date) {
            if (!is_numeric($daily['temperature_2m_max'][$i] ?? null) || !is_numeric($daily['temperature_2m_min'][$i] ?? null)) {
                continue;
            }
            $dayCode = (int) ($daily['weather_code'][$i] ?? -1);
            $days[] = ['date' => (string) $date, 'max' => round((float) $daily['temperature_2m_max'][$i]), 'min' => round((float) $daily['temperature_2m_min'][$i]),
                'code' => $dayCode, 'label' => self::weatherLabel($dayCode, $german),
                'rain' => is_numeric($daily['precipitation_probability_max'][$i] ?? null) ? (int) $daily['precipitation_probability_max'][$i] : null];
        }

        return [
            'temperature' => round((float) $current['temperature_2m'], 1),
            'wind' => is_numeric($current['wind_speed_10m'] ?? null) ? round((float) $current['wind_speed_10m']) : null,
            'code' => $code,
            'label' => self::weatherLabel($code, $german),
            'icon' => self::weatherIcon($code),
            'days' => $days,
        ];
    }

    /** WMO-Wettercode (Open-Meteo) in Worte. */
    public static function weatherLabel(int $code, bool $german): string
    {
        $labels = [
            0 => ['klar', 'clear'], 1 => ['überwiegend klar', 'mainly clear'], 2 => ['teils bewölkt', 'partly cloudy'], 3 => ['bedeckt', 'overcast'],
            45 => ['Nebel', 'fog'], 48 => ['Nebel mit Reif', 'rime fog'],
            51 => ['leichter Niesel', 'light drizzle'], 53 => ['Niesel', 'drizzle'], 55 => ['starker Niesel', 'dense drizzle'],
            56 => ['gefrierender Niesel', 'freezing drizzle'], 57 => ['gefrierender Niesel', 'freezing drizzle'],
            61 => ['leichter Regen', 'light rain'], 63 => ['Regen', 'rain'], 65 => ['starker Regen', 'heavy rain'],
            66 => ['gefrierender Regen', 'freezing rain'], 67 => ['gefrierender Regen', 'freezing rain'],
            71 => ['leichter Schneefall', 'light snow'], 73 => ['Schneefall', 'snow'], 75 => ['starker Schneefall', 'heavy snow'], 77 => ['Schneegriesel', 'snow grains'],
            80 => ['Regenschauer', 'rain showers'], 81 => ['Regenschauer', 'rain showers'], 82 => ['heftige Regenschauer', 'violent rain showers'],
            85 => ['Schneeschauer', 'snow showers'], 86 => ['Schneeschauer', 'snow showers'],
            95 => ['Gewitter', 'thunderstorm'], 96 => ['Gewitter mit Hagel', 'thunderstorm with hail'], 99 => ['Gewitter mit Hagel', 'thunderstorm with hail'],
        ];

        return ($labels[$code] ?? ['–', '–'])[$german ? 0 : 1];
    }

    /** Meteor-Icon zum Wettercode. */
    public static function weatherIcon(int $code): string
    {
        return match (true) {
            $code <= 1 => 'regular-sun',
            $code <= 3 || $code === 45 || $code === 48 => 'regular-cloud',
            $code >= 71 && $code <= 77, $code === 85, $code === 86 => 'regular-snowflake',
            $code >= 95 => 'regular-bolt',
            default => 'regular-cloud', // Meteor hat kein Regen-Symbol
        };
    }

    /** Koordinaten des Betriebsorts prüfen: [lat, lon] auf 2 Stellen gerundet (≈ 1 km, mehr braucht das Wetter nicht) oder null. */
    public static function coordinates(mixed $latitude, mixed $longitude): ?array
    {
        $lat = \is_string($latitude) ? str_replace(',', '.', trim($latitude)) : $latitude;
        $lon = \is_string($longitude) ? str_replace(',', '.', trim($longitude)) : $longitude;
        if (!is_numeric($lat) || !is_numeric($lon) || abs((float) $lat) > 90 || abs((float) $lon) > 180 || ((float) $lat === 0.0 && (float) $lon === 0.0)) {
            return null;
        }

        return [round((float) $lat, 2), round((float) $lon, 2)];
    }
}
