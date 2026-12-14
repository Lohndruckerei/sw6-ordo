<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Insight;

/**
 * Chef-Statistik und Startseiten (Vertrag 1.25, 5.16.4, 5.16.5), Regeln ohne Datenbank: Zeiträume, Gruppierung nach Tag/Monat/Jahr,
 * Liegezeiten aus den Stand-Wechseln, Median und Quantile.
 */
final class StatisticsRules
{
    public const GROUPS = ['day', 'month', 'year'];
    public const MAX_DAYS = 366;
    public const DEFAULT_TIMEZONE = 'Europe/Berlin';

    /**
     * Zeitraum aus `from`/`to` (JJJJ-MM-TT, `to` einschließlich) in der Zeitzone des Shops; Vorgabe: letzte 30 Tage bis heute.
     *
     * @return array{0: \DateTimeImmutable, 1: \DateTimeImmutable} [Beginn, Ende ausschließlich] in UTC
     */
    public static function range(?string $from, ?string $to, \DateTimeZone $zone, ?\DateTimeImmutable $now = null): array
    {
        $now = ($now ?? new \DateTimeImmutable())->setTimezone($zone);
        $end = self::day($to, $zone) ?? $now->setTime(0, 0);
        $start = self::day($from, $zone) ?? $end->modify('-29 days');
        if ($start > $end) {
            throw new \DomainException('„Von“ liegt nach „Bis“.');
        }
        $endExclusive = $end->modify('+1 day');
        if ($start->diff($endExclusive)->days > self::MAX_DAYS) {
            throw new \DomainException(\sprintf('Bitte höchstens %d Tage auf einmal auswerten.', self::MAX_DAYS));
        }
        $utc = new \DateTimeZone('UTC');

        return [$start->setTimezone($utc), $endExclusive->setTimezone($utc)];
    }

    /** Beginn des Tages `JJJJ-MM-TT` in der Zone, sonst null. */
    public static function day(?string $value, \DateTimeZone $zone): ?\DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, $zone);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new \DomainException('Datum bitte als JJJJ-MM-TT angeben.');
        }

        return $date;
    }

    /** Schlüssel der Periode in der Zone: „2026-12-13“, „2026-12“ oder „2026“. */
    public static function period(\DateTimeImmutable $at, string $group, \DateTimeZone $zone): string
    {
        $local = $at->setTimezone($zone);

        return match ($group) {
            'year' => $local->format('Y'),
            'month' => $local->format('Y-m'),
            default => $local->format('Y-m-d'),
        };
    }

    /**
     * Alle Perioden zwischen Beginn und Ende (für lückenlose Reihen).
     *
     * @return list<string>
     */
    public static function periods(\DateTimeImmutable $start, \DateTimeImmutable $endExclusive, string $group, \DateTimeZone $zone): array
    {
        $result = [];
        $cursor = $start->setTimezone($zone);
        $end = $endExclusive->setTimezone($zone);
        $step = match ($group) {
            'year' => '+1 year',
            'month' => '+1 month',
            default => '+1 day',
        };
        $cursor = match ($group) {
            'year' => $cursor->setDate((int) $cursor->format('Y'), 1, 1)->setTime(0, 0),
            'month' => $cursor->setDate((int) $cursor->format('Y'), (int) $cursor->format('m'), 1)->setTime(0, 0),
            default => $cursor->setTime(0, 0),
        };
        while ($cursor < $end && \count($result) < 400) {
            $result[] = self::period($cursor, $group, $zone);
            $cursor = $cursor->modify($step);
        }

        return $result;
    }

    /**
     * Liegezeiten aus den Stand-Wechseln einer Position (älteste zuerst): Zeit vom Setzen eines Stands bis zum nächsten.
     * Gezählt wird nur, wenn der Stand **im Zeitraum** verlassen wurde. Der aktuelle Stand (ohne Nachfolger) zählt nicht.
     *
     * @param list<array{stageId: string, at: \DateTimeImmutable}> $changes
     *
     * @return list<array{stageId: string, seconds: int}>
     */
    public static function dwell(array $changes, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $result = [];
        $count = \count($changes);
        for ($i = 0; $i < $count - 1; ++$i) {
            $left = $changes[$i + 1]['at'];
            if ($left < $from || $left >= $to) {
                continue;
            }
            $seconds = $left->getTimestamp() - $changes[$i]['at']->getTimestamp();
            if ($seconds >= 0) {
                $result[] = ['stageId' => $changes[$i]['stageId'], 'seconds' => $seconds];
            }
        }

        return $result;
    }

    /**
     * Kennzahlen einer Zeitreihe in Sekunden.
     *
     * @param list<int> $values
     *
     * @return array{count: int, medianSeconds: ?int, avgSeconds: ?int, p90Seconds: ?int}
     */
    public static function summary(array $values): array
    {
        if ($values === []) {
            return ['count' => 0, 'medianSeconds' => null, 'avgSeconds' => null, 'p90Seconds' => null];
        }
        sort($values);

        return [
            'count' => \count($values),
            'medianSeconds' => (int) round(self::quantile($values, 0.5)),
            'avgSeconds' => (int) round(array_sum($values) / \count($values)),
            'p90Seconds' => (int) round(self::quantile($values, 0.9)),
        ];
    }

    /** Quantil einer **sortierten** Liste (lineare Interpolation). */
    public static function quantile(array $sorted, float $q): float
    {
        $n = \count($sorted);
        if ($n === 0) {
            return 0.0;
        }
        $pos = ($n - 1) * $q;
        $low = (int) floor($pos);
        $high = (int) ceil($pos);

        return $sorted[$low] + ($sorted[$high] - $sorted[$low]) * ($pos - $low);
    }

    /** Vergleichswert mit Richtung: `{value, label, trend}`; ohne Vergleich (0) `trend: flat`. */
    public static function compare(float $current, float $previous, string $label): array
    {
        $trend = abs($current - $previous) < 0.005 ? 'flat' : ($current > $previous ? 'up' : 'down');

        return ['value' => round($previous, 2), 'label' => $label, 'trend' => $trend];
    }

    /**
     * Rollengruppen einer Startseite aus ihren Stationen (5.16.4): eine passende Station reicht.
     *
     * @param list<array{typeKey: string, plugin?: string}> $stations
     *
     * @return list<string>
     */
    public static function roleGroups(array $stations, bool $chef): array
    {
        $groups = $chef ? ['chef' => true] : [];
        $ordoList = 'list:ld.ordo.workspace/';
        foreach ($stations as $station) {
            $key = (string) $station['typeKey'];
            $plugin = (string) ($station['plugin'] ?? '');
            $area = str_starts_with($key, $ordoList) ? substr($key, \strlen($ordoList)) : null;
            if ($area === 'chef' || \in_array($key, ['ordo.off_path', 'ordo.statistics'], true)) {
                $groups['chef'] = true;
            }
            // Welle 1 O11: Wareneingang und Teillieferungen gehören zur Logistik, nicht zum Kundenservice (keine Umsatz-Kacheln im Versand)
            if ($area === 'service' || \in_array($key, ['ordo.stock_check', 'ordo.supplier', 'ordo.order_supplier'], true)) {
                $groups['service'] = true;
            }
            if ($area === 'artwork' || $plugin === 'proba') {
                $groups['artwork'] = true;
            }
            if ($area === 'production' || $key === 'opus.station') {
                $groups['production'] = true;
            }
            if ($area === 'shipping' || $plugin === 'vectura' || \in_array($key, ['ordo.goods_in', 'ordo.partial_delivery'], true)) {
                $groups['logistics'] = true;
            }
            if ($plugin === 'pecunia' || \in_array($key, ['ordo.handover', 'ordo.payment_proof'], true)) {
                $groups['accounting'] = true;
            }
        }
        $order = ['chef', 'service', 'artwork', 'production', 'logistics', 'accounting'];

        return array_values(array_filter($order, static fn (string $g): bool => isset($groups[$g])));
    }

    /**
     * Kachel prüfen und vereinheitlichen (5.16.4); ungültige → null.
     *
     * @param array<string, mixed> $tile
     *
     * @return array<string, mixed>|null
     */
    public static function tile(array $tile): ?array
    {
        $key = trim((string) ($tile['key'] ?? ''));
        $label = trim((string) ($tile['label'] ?? ''));
        if ($key === '' || $label === '' || !\array_key_exists('value', $tile)) {
            return null;
        }
        $value = $tile['value'];
        if (!\is_int($value) && !\is_float($value) && !\is_string($value) && $value !== null) {
            return null;
        }
        $format = \in_array($tile['format'] ?? null, ['number', 'currency', 'percent', 'duration', 'text'], true) ? $tile['format'] : 'number';
        $state = \in_array($tile['state'] ?? null, ['ok', 'warn', 'err', 'muted'], true) ? $tile['state'] : 'ok';
        $rows = [];
        foreach (\array_slice(\is_array($tile['rows'] ?? null) ? array_values($tile['rows']) : [], 0, 5) as $row) {
            if (\is_array($row) && isset($row['label'])) {
                $rows[] = ['label' => (string) $row['label'], 'value' => isset($row['value']) && \is_scalar($row['value']) ? $row['value'] : null,
                    'hint' => isset($row['hint']) ? (string) $row['hint'] : null, 'to' => \is_array($row['to'] ?? null) ? $row['to'] : null];
            }
        }
        $series = [];
        foreach (\array_slice(\is_array($tile['series'] ?? null) ? array_values($tile['series']) : [], 0, 31) as $point) {
            if (\is_array($point) && isset($point['label']) && is_numeric($point['value'] ?? null)) {
                $series[] = ['label' => (string) $point['label'], 'value' => (float) $point['value']];
            }
        }

        return [
            'key' => $key,
            'plugin' => (string) ($tile['plugin'] ?? ''),
            'label' => $label,
            'value' => $value,
            'format' => $format,
            'currency' => $format === 'currency' ? (string) ($tile['currency'] ?? 'EUR') : null,
            'unit' => isset($tile['unit']) ? (string) $tile['unit'] : null,
            'state' => $state,
            'hint' => isset($tile['hint']) ? (string) $tile['hint'] : null,
            'compare' => \is_array($tile['compare'] ?? null) ? $tile['compare'] : null,
            'rows' => $rows,
            'series' => $series,
            'to' => \is_array($tile['to'] ?? null) ? $tile['to'] : null,
            'privilege' => isset($tile['privilege']) ? (string) $tile['privilege'] : null,
            'order' => (int) ($tile['order'] ?? 100),
        ];
    }
}
