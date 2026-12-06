<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

/**
 * Auftragsnummer des Lieferanten je Position (F28 a, Vertrag admin-api.md 1.9, 5.6) – reine Regeln.
 */
final class SupplierReferenceRules
{
    public const MAX = 128;
    public const TYPE = 'supplier_reference_set';

    public const SOURCE_LIEFERLOTSE = 'lieferlotse';
    public const SOURCE_MANUAL = 'manual';

    /** Herkunft innerhalb einer Meldung: Nummer je Position (`items[]`) oder `reference` der Meldung. */
    public const FROM_ITEM = 'item';
    public const FROM_MESSAGE = 'message';

    /** Leer → null; sonst getrimmt. Länger als MAX → InvalidArgumentException (Route: 400). */
    public static function clean(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!\is_scalar($value)) {
            throw new \InvalidArgumentException('Die Auftragsnummer des Lieferanten muss Text sein.');
        }
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        if (mb_strlen($value) > self::MAX) {
            throw new \InvalidArgumentException(\sprintf('Die Auftragsnummer des Lieferanten darf höchstens %d Zeichen lang sein.', self::MAX));
        }

        return $value;
    }

    /**
     * Darf die Automatik setzen? `items[]`-Nummer: außer über eine von Hand gesetzte; `reference` der Meldung: nur ohne Nummer.
     * Gleiche Nummer → nichts zu tun.
     */
    public static function autoApplies(?string $current, ?string $currentSource, string $new, string $from): bool
    {
        if ($current === $new) {
            return false;
        }
        if ($from === self::FROM_MESSAGE) {
            return $current === null || $current === '';
        }

        return $currentSource !== self::SOURCE_MANUAL;
    }

    /**
     * Nummern aus einer Meldung je Bestellposition: `items[]` zuerst, sonst `reference` der Meldung.
     *
     * @param list<string>          $lineItemIds alle Bestellpositionen der Lieferantenbestellung
     * @param array<string, string> $references  aus SupplierReplyRules::matchItems()
     *
     * @return array<string, array{value: string, from: string}>
     */
    public static function fromReply(array $lineItemIds, array $references, ?string $messageReference): array
    {
        $result = [];
        foreach ($lineItemIds as $lineItemId) {
            $lineItemId = strtolower($lineItemId);
            if (isset($references[$lineItemId]) && $references[$lineItemId] !== '') {
                $result[$lineItemId] = ['value' => mb_substr($references[$lineItemId], 0, self::MAX), 'from' => self::FROM_ITEM];
            } elseif ($messageReference !== null && trim($messageReference) !== '') {
                $result[$lineItemId] = ['value' => mb_substr(trim($messageReference), 0, self::MAX), 'from' => self::FROM_MESSAGE];
            }
        }

        return $result;
    }

    /** „Auftragsnummer des Lieferanten com-409914 (vorher: –)“ bzw. „… entfernt (vorher: com-409914)“ (Präfix setzt das Protokoll). */
    public static function message(?string $from, ?string $to): string
    {
        $before = $from !== null && $from !== '' ? $from : '–';

        return $to !== null
            ? \sprintf('Auftragsnummer des Lieferanten %s (vorher: %s)', $to, $before)
            : \sprintf('Auftragsnummer des Lieferanten entfernt (vorher: %s)', $before);
    }
}
