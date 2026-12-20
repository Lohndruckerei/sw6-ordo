<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Insight;

/**
 * „Hängt seit mehr als 2 Arbeitstagen“ (B1 Keine Sackgassen, Testtag 20.12., Vertrag 1.40, admin-api.md 5.16.7), ohne Shopware testbar:
 * Was gilt als „hängt“, wie alt ist es in Arbeitstagen, Reihenfolge (älteste zuerst).
 *
 * Bewegung = jeder Eintrag im Auftragsprotokoll der Position bzw. des Vorgangs (Status, Stand, Aufgabe, Mail, Notiz …), sonst die Anlage.
 * Gezählt werden Arbeitstage (Art `work`) aus Ordos Kalender nach dem Tag der letzten Bewegung bis heute: Bewegung Freitag,
 * heute Mittwoch → Mo, Di, Mi = 3 Arbeitstage → hängt.
 */
final class StaleRules
{
    /** Ab mehr als so vielen Arbeitstagen ohne Bewegung gilt etwas als „hängt“. */
    public const DAYS = 2;

    /** Höchstens so viele Einträge in der Liste. */
    public const LIMIT = 200;

    public const KIND_POSITION = 'position';
    public const KIND_COMPLAINT = 'complaint';
    public const KIND_RETURN = 'return';

    private function __construct()
    {
    }

    /** Kalendertag (Y-m-d) eines UTC-Zeitpunkts aus der Datenbank in der Zeitzone des Betriebs. */
    public static function localDay(string $utc, \DateTimeZone $zone): string
    {
        return (new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))->setTimezone($zone)->format('Y-m-d');
    }

    /**
     * Filtert und sortiert: nur mehr als `$days` Arbeitstage ohne Bewegung, älteste zuerst (bei gleichem Alter nach Zeitpunkt).
     *
     * @param list<array<string, mixed>> $items je Eintrag `lastAt` (UTC, Datenbankformat)
     * @param callable(string, string): int $countDays Arbeitstage nach Tag 1 bis einschließlich Tag 2
     *
     * @return list<array<string, mixed>> mit `days`
     */
    public static function select(array $items, string $today, \DateTimeZone $zone, callable $countDays, int $days = self::DAYS): array
    {
        $result = [];
        foreach ($items as $item) {
            $last = (string) ($item['lastAt'] ?? '');
            if ($last === '') {
                continue;
            }
            $age = $countDays(self::localDay($last, $zone), $today);
            if ($age > $days) {
                $result[] = ['days' => $age] + $item;
            }
        }
        usort($result, static fn (array $a, array $b): int => [$b['days'], (string) $a['lastAt']] <=> [$a['days'], (string) $b['lastAt']]);

        return $result;
    }

    /**
     * Zeile für das Widget: Nummer, Alter, Stand; Klick in die Akte (Position markiert) bzw. in die Reklamation/Retoure.
     *
     * @param array<string, mixed> $item
     * @param \Closure(string, string): string $t
     *
     * @return array{label: string, value: string, hint: ?string, to: ?array<string, mixed>}
     */
    public static function row(array $item, \Closure $t): array
    {
        $days = (int) ($item['days'] ?? 0);

        return [
            'label' => (string) ($item['number'] ?? $item['orderNumber'] ?? '–'),
            'value' => $t($days . ' Arbeitstage', $days . ' working days'),
            'hint' => $item['kind'] === self::KIND_POSITION
                ? (\is_string($item['stateName'] ?? null) ? $item['stateName'] : null)
                : ($item['kind'] === self::KIND_COMPLAINT ? $t('Reklamation', 'Complaint') : $t('Retoure', 'Return')),
            'to' => self::target($item),
        ];
    }

    /**
     * Ziel eines Eintrags: Position → Akte mit markierter Position, Reklamation → Reklamation, Retoure → Akte.
     *
     * @param array<string, mixed> $item
     *
     * @return array<string, mixed>|null
     */
    public static function target(array $item): ?array
    {
        if (($item['kind'] ?? null) === self::KIND_COMPLAINT && \is_string($item['id'] ?? null)) {
            return ['name' => 'ld.ordo.complaint', 'params' => ['id' => $item['id']]];
        }
        if (!\is_string($item['orderId'] ?? null) || $item['orderId'] === '') {
            return null;
        }

        return ['name' => 'sw.order.detail', 'params' => ['id' => $item['orderId']]]
            + (($item['kind'] ?? null) === self::KIND_POSITION ? ['query' => ['ordoPosition' => $item['id']]] : []);
    }

    /** Grobe Vorauswahl in SQL (Kalendertage): ohne Bewegung seit mindestens `$days` + 1 Kalendertagen, Mitternacht. */
    public static function sqlCutoff(\DateTimeImmutable $now, \DateTimeZone $zone, int $days = self::DAYS): string
    {
        return $now->setTimezone($zone)->setTime(0, 0)->modify('-' . $days . ' days')->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
