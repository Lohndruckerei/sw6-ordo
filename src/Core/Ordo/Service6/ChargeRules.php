<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Service6;

/**
 * Reine Regeln der Nachberechnung (E20, Vertrag 1.26, 5.17.4): nur von Hand, nur nach Absprache mit dem Kunden,
 * Grund und Absprache Pflicht, Betrag > 0 und höchstens `chargeMaxNet`.
 */
final class ChargeRules
{
    /** ab 1.53 (5.35.3): `deviation` aus „Abweichung von der Bestellung“ */
    public const KINDS = ['data_service', 'other', 'deviation'];
    public const AGREEMENT_CHANNELS = ['phone', 'mail', 'in_person'];
    public const STATUS_BOOKED = 'booked';
    public const STATUS_MANUAL = 'manual';
    public const STATUS_FAILED = 'failed';
    public const DEFAULT_MAX_NET = 500.0;
    public const DEFAULT_RATE = 60.0;

    /**
     * @param array<string, mixed> $input
     *
     * @return array{kind: string, label: string, lineItemId: ?string, minutes: ?int, amountNet: float, taxRate: ?float, reason: string, agreement: array{channel: string, note: ?string, at: string}}
     */
    public static function validate(array $input, float $maxNet, \DateTimeImmutable $now): array
    {
        $kind = \is_string($input['kind'] ?? null) ? $input['kind'] : '';
        if (!\in_array($kind, self::KINDS, true)) {
            throw new \InvalidArgumentException('Bitte wähle die Art der Nachberechnung.');
        }
        $label = \is_string($input['label'] ?? null) ? trim($input['label']) : '';
        if ($label === '' || mb_strlen($label) > 255) {
            throw new \InvalidArgumentException('Bitte gib den Text der Position an (höchstens 255 Zeichen), z. B. „Datenservice: Beschnitt ergänzt“.');
        }
        $minutes = isset($input['minutes']) && $input['minutes'] !== '' && $input['minutes'] !== null ? (int) $input['minutes'] : null;
        if ($minutes !== null && ($minutes < 1 || $minutes > 6000)) {
            throw new \InvalidArgumentException('Die Minuten müssen zwischen 1 und 6000 liegen.');
        }
        $amount = is_numeric($input['amountNet'] ?? null) ? round((float) $input['amountNet'], 2) : 0.0;
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Der Betrag muss größer als 0 sein.');
        }
        if ($amount > $maxNet) {
            throw new \InvalidArgumentException(\sprintf('Der Betrag ist höher als die Obergrenze von %s € netto (Einstellung „Nachberechnung höchstens“).', number_format($maxNet, 2, ',', '.')));
        }
        $taxRate = isset($input['taxRate']) && is_numeric($input['taxRate']) ? round((float) $input['taxRate'], 2) : null;
        if ($taxRate !== null && ($taxRate < 0 || $taxRate > 100)) {
            throw new \InvalidArgumentException('Ungültiger Steuersatz.');
        }
        $reason = \is_string($input['reason'] ?? null) ? trim($input['reason']) : '';
        if ($reason === '') {
            throw new \InvalidArgumentException('Bitte gib den Grund an.');
        }
        $agreement = \is_array($input['agreement'] ?? null) ? $input['agreement'] : [];
        $channel = \is_string($agreement['channel'] ?? null) ? $agreement['channel'] : '';
        if (!\in_array($channel, self::AGREEMENT_CHANNELS, true)) {
            throw new \InvalidArgumentException('Nachberechnen nur nach Absprache mit dem Kunden: bitte angeben, wie abgesprochen wurde (Telefon, Mail, persönlich).');
        }
        $note = \is_string($agreement['note'] ?? null) && trim($agreement['note']) !== '' ? mb_substr(trim($agreement['note']), 0, 500) : null;
        $at = $now;
        if (\is_string($agreement['at'] ?? null) && trim($agreement['at']) !== '') {
            try {
                $at = new \DateTimeImmutable($agreement['at']);
            } catch (\Exception) {
                throw new \InvalidArgumentException('Ungültiges Datum der Absprache.');
            }
            if ($at > $now->modify('+1 day')) {
                throw new \InvalidArgumentException('Die Absprache kann nicht in der Zukunft liegen.');
            }
        }
        $lineItemId = \is_string($input['lineItemId'] ?? null) && preg_match('/^[0-9a-fA-F]{32}$/', $input['lineItemId']) === 1 ? strtolower($input['lineItemId']) : null;

        return [
            'kind' => $kind, 'label' => $label, 'lineItemId' => $lineItemId, 'minutes' => $minutes, 'amountNet' => $amount,
            'taxRate' => $taxRate, 'reason' => mb_substr($reason, 0, 1000),
            'agreement' => ['channel' => $channel, 'note' => $note, 'at' => $at->format(\DATE_ATOM)],
        ];
    }

    /** Vorschlag aus Minuten × Stundensatz, auf 0,50 € aufgerundet. */
    public static function amountFromMinutes(int $minutes, float $rate): float
    {
        return $minutes <= 0 || $rate <= 0 ? 0.0 : ceil($minutes / 60 * $rate * 2) / 2;
    }

    public static function gross(float $net, float $taxRate): float
    {
        return round($net * (1 + $taxRate / 100), 2);
    }

    /** Hat Pecunia „Rechnung schon da“ gemeldet (Code oder Text `invoice_exists`)? */
    /** Antwort von Pecunia `charge()`: `invoice_exists` bzw. `already_paid` = nicht gebucht, sonst null (gebucht). */
    public static function refusal(mixed $result): ?string
    {
        $status = \is_array($result) && \is_string($result['status'] ?? null) ? $result['status'] : null;

        return \in_array($status, ['invoice_exists', 'already_paid'], true) ? $status : null;
    }

    public static function isInvoiceExists(\Throwable $e): bool
    {
        $code = method_exists($e, 'getErrorCode') ? (string) $e->getErrorCode() : (string) $e->getCode();

        return stripos($code, 'invoice_exists') !== false || stripos($e->getMessage(), 'invoice_exists') !== false;
    }
}
