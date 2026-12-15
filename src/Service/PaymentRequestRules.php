<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

/**
 * Zahlungsaufforderung bei Vorkasse (F26, KONZEPT E31, Vertrag admin-api.md 1.8, 5.5), ohne Shopware testbar: wann Ordo den
 * Pecunia-Beleg erzeugt, ob der Betrag sich geändert hat, Texte und der Eintrag in die Ordo-Flows.
 */
final class PaymentRequestRules
{
    /** Shopware-Belegtyp aus Pecunia (nur der technische Name, keine Abhängigkeit). */
    public const DOCUMENT_TYPE = 'ld_pecunia_payment_request';

    /** Protokolltyp an der Akte. */
    public const EVENT_TYPE = 'payment_request_created';

    public const SOURCE_AUTOMATIC = 'automatic';
    public const SOURCE_MANUAL = 'manual';

    /** Anlässe der Automatik (F30 a, Nachricht PaymentRequestMessage). */
    public const OCCASION_ORDER_PLACED = 'order_placed';
    public const OCCASION_AMOUNT_CHANGED = 'amount_changed';

    /**
     * Wartezeit nach Bestelleingang (Vertrag 1.28): Online-Zahlarten (Mollie, PayPal, Sandbox) bezahlen erst nach dem Anlegen der
     * Bestellung im Kassenschritt; vorher wäre der Zahlstatus noch `open` (Befund Umgebung 15.12., Bestellung 260196).
     */
    public const ORDER_PLACED_DELAY_MS = 10 * 60 * 1000;

    /** Zahlung läuft gerade (Weiterleitung zum Zahlungsanbieter): keine automatische Aufforderung. */
    public const PAYMENT_UNDERWAY = ['in_progress', 'unconfirmed'];

    /**
     * Idempotenz-Schlüssel einer automatischen Aufforderung (F30 a): Bestellung und Anlass, bei geändertem Betrag dazu der
     * neue Betrag (Cent) und die Währung. Wird dieselbe Nachricht doppelt zugestellt, steht der Schlüssel schon an der Akte
     * (`paymentRequest.key`) und es entsteht kein zweiter Beleg und keine zweite Mail.
     */
    public static function key(string $orderId, string $occasion, int $amountCents = 0, ?string $currencyIsoCode = null): string
    {
        $key = 'payment_request:' . strtolower($orderId) . ':' . $occasion;
        if ($occasion === self::OCCASION_AMOUNT_CHANGED) {
            $key .= ':' . $amountCents . ':' . strtoupper((string) $currencyIsoCode);
        }

        return $key;
    }

    /**
     * Wurde diese Nachricht schon verarbeitet? Nach Bestelleingang reicht jede vorhandene Aufforderung (auch von Hand), sonst
     * zählt der gleiche Schlüssel an der Akte.
     *
     * @param array<string, mixed>|null $stored `paymentRequest` der Akte
     */
    public static function alreadyHandled(?array $stored, string $occasion, string $key): bool
    {
        if ($stored === null) {
            return false;
        }

        return $occasion === self::OCCASION_ORDER_PLACED || ($stored['key'] ?? null) === $key;
    }

    /**
     * Wartet die Zahlung am Tor auf den Zahlungseingang? Zahlung vorhanden, keine Zahlart aus E29, weder bezahlt noch
     * gescheitert/storniert/erstattet, nicht als bezahlt markiert. Eine Freigabe von Hand zählt nicht (Zahlung bleibt offen).
     *
     * @param array<string, mixed>|null $payment    `payment` aus PaymentClearance::evaluate
     * @param array<string, mixed>|null $markedPaid
     */
    public static function awaitsPayment(?array $payment, ?array $markedPaid): bool
    {
        if ($payment === null || ($payment['deferred'] ?? false) === true || $markedPaid !== null) {
            return false;
        }
        $state = (string) ($payment['state'] ?? '');

        return $state !== '' && !\in_array($state, ArtworkGate::PAYMENT_DONE, true) && !\in_array($state, ArtworkGate::PAYMENT_BLOCKED, true)
            && !\in_array($state, self::PAYMENT_UNDERWAY, true);
    }

    /** Von Hand: nur nicht, wenn keine Zahlung da ist oder sie schon eingegangen ist. */
    public static function manualAllowed(?array $payment): ?string
    {
        if ($payment === null) {
            return 'Die Bestellung hat keine Zahlung – eine Zahlungsaufforderung ist nicht möglich.';
        }
        if (\in_array((string) ($payment['state'] ?? ''), ArtworkGate::PAYMENT_DONE, true)) {
            return 'Die Zahlung ist schon eingegangen – eine Zahlungsaufforderung ist nicht mehr nötig.';
        }

        return null;
    }

    /** Betrag auf Cent als ganze Zahl (vermeidet Rundungsfehler beim Vergleich). */
    public static function cents(float|int|string|null $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    /**
     * Neu erzeugen nach einer Änderung der Bestellung? Nur, wenn schon eine Aufforderung da ist und Betrag (auf Cent) oder
     * Währung abweichen.
     *
     * @param array<string, mixed>|null $stored `paymentRequest` der Akte
     */
    public static function amountChanged(?array $stored, float|int|string|null $amount, ?string $currencyIsoCode): bool
    {
        if ($stored === null || !\array_key_exists('amount', $stored)) {
            return false;
        }

        return self::cents($stored['amount']) !== self::cents($amount)
            || strtoupper((string) ($stored['currencyIsoCode'] ?? '')) !== strtoupper((string) $currencyIsoCode);
    }

    public static function formatAmount(float|int|string|null $amount, ?string $currencyIsoCode): string
    {
        return trim(number_format(self::cents($amount) / 100, 2, ',', '.') . ' ' . (string) $currencyIsoCode);
    }

    /**
     * Protokolltext, z. B. „Zahlungsaufforderung erzeugt (Automatik): 123,45 EUR“ oder „Zahlungsaufforderung neu erzeugt –
     * Betrag geändert (100,00 → 123,45 EUR) (Automatik)“.
     */
    public static function message(float|int|string|null $amount, ?string $currencyIsoCode, float|int|string|null $previousAmount, bool $manual, ?string $reason): string
    {
        $who = $manual ? 'von Hand' : 'Automatik';
        $reason = $reason !== null && trim($reason) !== '' ? ': ' . trim($reason) : '';
        if ($previousAmount !== null && self::cents($previousAmount) !== self::cents($amount)) {
            return \sprintf('Zahlungsaufforderung neu erzeugt – Betrag geändert (%s → %s) (%s)%s',
                number_format(self::cents($previousAmount) / 100, 2, ',', '.'), self::formatAmount($amount, $currencyIsoCode), $who, $reason);
        }

        return \sprintf('Zahlungsaufforderung %s (%s): %s%s', $previousAmount !== null ? 'neu erzeugt' : 'erzeugt', $who, self::formatAmount($amount, $currencyIsoCode), $reason);
    }

    /**
     * Neuer Stand von `paymentRequest` an der Akte.
     *
     * @param array<string, mixed>|null $stored
     *
     * @return array{documentId: string, documentNumber: ?string, amount: float, currencyIsoCode: ?string, createdAt: string, source: string, count: int, key?: string}
     */
    public static function stored(?array $stored, string $documentId, ?string $documentNumber, float|int|string|null $amount, ?string $currencyIsoCode, bool $manual, \DateTimeInterface $now, ?string $key = null): array
    {
        return array_filter([
            'documentId' => $documentId,
            'documentNumber' => $documentNumber,
            'amount' => self::cents($amount) / 100,
            'currencyIsoCode' => $currencyIsoCode,
            'createdAt' => $now->format(\DATE_ATOM),
            'source' => $manual ? self::SOURCE_MANUAL : self::SOURCE_AUTOMATIC,
            'count' => (int) ($stored['count'] ?? 0) + 1,
            'key' => $key,
        ], static fn (mixed $value, string $name): bool => $name !== 'key' || $value !== null, \ARRAY_FILTER_USE_BOTH);
    }

    /**
     * Aktion „E-Mail senden“ eines mitgelieferten Ordo-Flows mit dem Belegtyp ergänzen – nur, wenn der Flow unverändert ist:
     * genau eine Aktion, `action.mail.send`, Empfänger Standard, `documentTypeIds` leer. Sonst null (nichts ändern).
     *
     * @param list<array{action_name?: mixed, config?: mixed}> $sequences alle Aktionen des Flows
     *
     * @return array<string, mixed>|null neue `config` der einen Aktion
     */
    public static function flowConfig(array $sequences, string $documentTypeId): ?array
    {
        if (\count($sequences) !== 1 || ($sequences[0]['action_name'] ?? null) !== 'action.mail.send') {
            return null;
        }
        $config = $sequences[0]['config'] ?? null;
        $config = \is_string($config) ? json_decode($config, true) : $config;
        if (!\is_array($config) || ($config['recipient']['type'] ?? null) !== 'default') {
            return null;
        }
        if (($config['documentTypeIds'] ?? []) !== []) {
            return null;
        }
        $config['documentTypeIds'] = [strtolower($documentTypeId)];

        return $config;
    }
}
