<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

/**
 * Reine Regeln der Zahlungserinnerungen (KONZEPT E32, Vertrag admin-api.md 1.2, 5.4), ohne Shopware testbar: Einstellungen
 * lesen, wann welche Stufe fällig ist, Protokolltexte.
 */
final class PaymentReminderRules
{
    public const CONFIG_ACTIVE = 'LdOrdo.config.paymentReminderActive';
    public const CONFIG_DAYS_1 = 'LdOrdo.config.paymentReminderDays1';
    public const CONFIG_DAYS_2 = 'LdOrdo.config.paymentReminderDays2';
    public const CONFIG_FROM = 'LdOrdo.config.paymentReminderFrom';

    public const DEFAULT_DAYS_1 = 3;
    public const DEFAULT_DAYS_2 = 7;

    /** Letzte Stufe: fragt nach Stornierung, danach Aufgabe „Zahlung klären“. */
    public const FINAL_LEVEL = 2;

    /**
     * Zahlungsstatus ohne Erinnerung (Vertrag 1.18): voll erstattet. Das Geld ging an den Kunden zurück, eine
     * Zahlungserinnerung wäre falsch, auch wenn das Tor (5.3) dabei nicht geklärt ist.
     */
    public const NO_REMINDER_STATES = ['refunded'];

    public static function remindable(?string $paymentState): bool
    {
        return $paymentState !== null && !\in_array($paymentState, self::NO_REMINDER_STATES, true);
    }

    public const TYPE_REMINDER_SENT = 'payment_reminder_sent';
    public const TYPE_INFO_SENT = 'payment_info_sent';

    /** Automatik an? Nie gespeichert (null) = Vorgabe an. */
    public static function active(mixed $value): bool
    {
        return $value === null || $value === '' ? true : (bool) $value;
    }

    /**
     * Tage bis zur 1. und 2. Erinnerung, ab Bestellung. Leer/ungültig → Vorgabe; Stufe 1 mindestens 1 Tag, Stufe 2
     * mindestens 1 Tag nach Stufe 1.
     *
     * @return array{0: int, 1: int}
     */
    public static function days(mixed $days1, mixed $days2): array
    {
        $first = is_numeric($days1) ? max(1, (int) $days1) : self::DEFAULT_DAYS_1;
        $second = is_numeric($days2) ? (int) $days2 : max(self::DEFAULT_DAYS_2, $first + 1);

        return [$first, max($first + 1, $second)];
    }

    /**
     * Nächste Stufe und ab wann sie fällig ist, oder null (Stufe 2 erreicht). Stufe 2 frühestens (Tage 2 − Tage 1,
     * mindestens 1) Tage nach Stufe 1, damit nachgeholte Erinnerungen nicht am selben Tag kommen.
     *
     * @return array{level: int, dueAt: \DateTimeImmutable}|null
     */
    public static function next(int $level, \DateTimeImmutable $orderDate, ?\DateTimeImmutable $lastAt, int $days1, int $days2): ?array
    {
        if ($level <= 0) {
            return ['level' => 1, 'dueAt' => $orderDate->modify(\sprintf('+%d days', $days1))];
        }
        if ($level >= self::FINAL_LEVEL) {
            return null;
        }
        $dueAt = $orderDate->modify(\sprintf('+%d days', $days2));
        if ($lastAt !== null) {
            $gap = $lastAt->modify(\sprintf('+%d days', max(1, $days2 - $days1)));
            if ($gap > $dueAt) {
                $dueAt = $gap;
            }
        }

        return ['level' => self::FINAL_LEVEL, 'dueAt' => $dueAt];
    }

    /**
     * G-14 (Gesamttest 21.12.): Fälligkeit auf den nächsten Arbeitstag schieben (Betriebsferien, Feiertage, Wochenende aus dem
     * Kalender 5.19). `$nextWorkday` bekommt die Fälligkeit und liefert den nächsten Arbeitstag als JJJJ-MM-TT (Berliner Zeit,
     * der Tag selbst zählt mit). Ist es ein anderer Tag, gilt dieser Tag ab 08:00 Uhr Berliner Zeit.
     *
     * @param callable(\DateTimeImmutable): string $nextWorkday
     */
    public static function onWorkday(\DateTimeImmutable $dueAt, callable $nextWorkday): \DateTimeImmutable
    {
        $berlin = new \DateTimeZone('Europe/Berlin');
        $day = $nextWorkday($dueAt);
        if ($day === $dueAt->setTimezone($berlin)->format('Y-m-d')) {
            return $dueAt;
        }
        $shifted = \DateTimeImmutable::createFromFormat('!Y-m-d H:i', $day . ' 08:00', $berlin);

        return $shifted === false ? $dueAt : $shifted->setTimezone($dueAt->getTimezone());
    }

    /** Stufe, die jetzt fällig ist, oder null. */
    public static function dueLevel(int $level, \DateTimeImmutable $orderDate, ?\DateTimeImmutable $lastAt, \DateTimeImmutable $now, int $days1, int $days2, ?callable $nextWorkday = null): ?int
    {
        $next = self::next($level, $orderDate, $lastAt, $days1, $days2);
        if ($next !== null && $nextWorkday !== null) {
            $next['dueAt'] = self::onWorkday($next['dueAt'], $nextWorkday);
        }

        return $next !== null && $now >= $next['dueAt'] ? $next['level'] : null;
    }

    /**
     * Stufe für „Erinnerung senden“ von Hand: die nächste (zählt als diese Stufe), nach Stufe 2 noch einmal Stufe 2 –
     * dann ohne neue Stufe und ohne weitere Aufgabe (repeat()).
     */
    public static function manualLevel(int $level): int
    {
        return min(self::FINAL_LEVEL, max(0, $level) + 1);
    }

    /** Erneute letzte Erinnerung von Hand (Stufe war schon 2)? */
    public static function repeat(int $storedLevel, int $level): bool
    {
        return $storedLevel >= self::FINAL_LEVEL && $level >= self::FINAL_LEVEL;
    }

    /** Legt diese Erinnerung die Aufgabe „Zahlung klären“ an? Nur, wenn sie die letzte Stufe erst erreicht. */
    public static function raisesTask(int $storedLevel, int $level): bool
    {
        return $level >= self::FINAL_LEVEL && $storedLevel < self::FINAL_LEVEL;
    }

    /** Zeitpunkt aus der Einstellung „nur Bestellungen ab“ (ISO 8601 oder Datum), sonst null (= alle). */
    public static function from(mixed $value): ?\DateTimeImmutable
    {
        if (!\is_string($value) || trim($value) === '') {
            return null;
        }
        try {
            return new \DateTimeImmutable($value, new \DateTimeZone('UTC'));
        } catch (\Throwable) {
            return null;
        }
    }

    public static function reminderMessage(int $level, bool $manual, ?string $reason, bool $repeat = false): string
    {
        $text = $level >= self::FINAL_LEVEL
            ? \sprintf('Letzte Zahlungserinnerung (Stufe %d) %sgesendet – mit Frage nach Stornierung', $level, $repeat ? 'erneut ' : '')
            : \sprintf('Zahlungserinnerung %d gesendet', $level);
        $text .= $manual ? ' (von Hand)' : ' (Automatik)';

        return $reason !== null && $reason !== '' ? $text . ': ' . $reason : $text;
    }

    public static function infoMessage(?string $reason): string
    {
        $text = 'Zahlungsinformation erneut gesendet';

        return $reason !== null && $reason !== '' ? $text . ': ' . $reason : $text;
    }

    /** Protokolltext der automatischen Zahlungsinformation nach der Zahlungsaufforderung (F30 a). */
    public static function infoAutomaticMessage(): string
    {
        return 'Zahlungsinformation mit Zahlungsaufforderung gesendet (Automatik, nach Bestelleingang)';
    }

    /** Ganze Tage seit der Bestellung (abgerundet, nie negativ). */
    public static function daysSince(\DateTimeImmutable $orderDate, \DateTimeImmutable $now): int
    {
        return $now <= $orderDate ? 0 : (int) $orderDate->diff($now)->days;
    }
}
