<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Service6;

/**
 * Reine Regeln der Retouren (E14, Vertrag 1.26, 5.17.5): Status und Übergänge, Positionen und Mengen, Entscheidung,
 * Argumente für Pecunias Regulierung.
 */
final class ReturnRules
{
    public const REQUESTED = 'requested';
    public const APPROVED = 'approved';
    public const LABEL_SENT = 'label_sent';
    public const RECEIVED = 'received';
    public const DECIDED = 'decided';
    public const RESOLVED = 'resolved';
    public const REJECTED = 'rejected';
    public const CANCELLED = 'cancelled';
    public const STATES = [self::REQUESTED, self::APPROVED, self::LABEL_SENT, self::RECEIVED, self::DECIDED, self::RESOLVED, self::REJECTED, self::CANCELLED];
    public const OPEN_STATES = [self::REQUESTED, self::APPROVED, self::LABEL_SENT, self::RECEIVED, self::DECIDED];

    /** von => erlaubte Ziele */
    public const TRANSITIONS = [
        self::REQUESTED => [self::APPROVED, self::REJECTED, self::CANCELLED],
        self::APPROVED => [self::LABEL_SENT, self::RECEIVED, self::CANCELLED],
        self::LABEL_SENT => [self::RECEIVED, self::CANCELLED],
        self::RECEIVED => [self::DECIDED],
        self::DECIDED => [self::RESOLVED],
        self::RESOLVED => [],
        self::REJECTED => [],
        self::CANCELLED => [],
    ];

    public const REASONS = ['withdrawal', 'wrong_delivery', 'complaint', 'goodwill', 'other'];
    public const LABEL_MODES = ['auto', 'manual', 'none'];
    public const CONDITIONS = ['ok', 'damaged', 'incomplete'];
    public const RESOLUTIONS = ['refund_full', 'refund_partial', 'replacement', 'none'];
    public const MAX_NOTE = 2000;

    public static function canMove(string $from, string $to): bool
    {
        return \in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }

    public static function assertMove(string $from, string $to): void
    {
        if (!self::canMove($from, $to)) {
            throw new \DomainException(\sprintf('Die Retoure kann nicht von „%s“ nach „%s“ wechseln.', $from, $to));
        }
    }

    /**
     * Positionen prüfen. `$available`: Bestellpositions-ID => {label, positionNumber, quantity (versendet), returned (schon
     * zurückgemeldet), custom}.
     *
     * @param mixed                                   $input
     * @param array<string, array<string, mixed>>     $available
     *
     * @return list<array{orderLineItemId: string, positionNumber: ?string, label: string, quantity: int, custom: bool}>
     */
    public static function positions(mixed $input, array $available): array
    {
        if (!\is_array($input) || $input === []) {
            throw new \InvalidArgumentException('Bitte mindestens eine Position mit Menge wählen.');
        }
        $result = [];
        foreach ($input as $index => $row) {
            $id = \is_array($row) && \is_string($row['orderLineItemId'] ?? null) ? strtolower($row['orderLineItemId']) : '';
            if (!isset($available[$id])) {
                throw new \InvalidArgumentException(\sprintf('Position %d gehört nicht zu dieser Bestellung.', (int) $index + 1));
            }
            if (isset($result[$id])) {
                throw new \InvalidArgumentException('Jede Position nur einmal angeben.');
            }
            $quantity = is_numeric($row['quantity'] ?? null) ? (int) $row['quantity'] : 0;
            $max = max(0, (int) $available[$id]['quantity'] - (int) ($available[$id]['returned'] ?? 0));
            if ($quantity < 1) {
                throw new \InvalidArgumentException(\sprintf('Menge für „%s“ fehlt.', $available[$id]['label']));
            }
            if ($quantity > $max) {
                throw new \InvalidArgumentException($max === 0
                    ? \sprintf('„%s“ ist nicht versendet oder schon vollständig zurückgemeldet.', $available[$id]['label'])
                    : \sprintf('Für „%s“ sind höchstens %d zurückzumelden (versendet minus schon zurückgemeldet).', $available[$id]['label'], $max));
            }
            $result[$id] = [
                'orderLineItemId' => $id,
                'positionNumber' => $available[$id]['positionNumber'] ?? null,
                'label' => (string) $available[$id]['label'],
                'quantity' => $quantity,
                'custom' => (bool) ($available[$id]['custom'] ?? false),
            ];
        }

        return array_values($result);
    }

    /**
     * @return array{resolution: string, amountNet: ?float, percent: ?float, note: string}
     */
    public static function decision(mixed $resolution, mixed $amountNet, mixed $percent, mixed $note): array
    {
        if (!\is_string($resolution) || !\in_array($resolution, self::RESOLUTIONS, true)) {
            throw new \InvalidArgumentException('Bitte das Ergebnis wählen (ganz erstatten, teilweise erstatten, Ersatz, nichts).');
        }
        $note = \is_string($note) ? trim($note) : '';
        if ($note === '') {
            throw new \InvalidArgumentException('Bitte die Entscheidung kurz begründen.');
        }
        $amount = is_numeric($amountNet) && (float) $amountNet > 0 ? round((float) $amountNet, 2) : null;
        $pct = is_numeric($percent) && (float) $percent > 0 ? round((float) $percent, 2) : null;
        if ($resolution === 'refund_partial') {
            if (($amount === null) === ($pct === null)) {
                throw new \InvalidArgumentException('Teilweise erstatten: entweder Betrag (netto) oder Prozent angeben.');
            }
            if ($pct !== null && $pct >= 100) {
                throw new \InvalidArgumentException('Ab 100 % bitte „ganz erstatten“ wählen.');
            }
        } else {
            $amount = null;
            $pct = null;
        }

        return ['resolution' => $resolution, 'amountNet' => $amount, 'percent' => $pct, 'note' => mb_substr($note, 0, self::MAX_NOTE)];
    }

    /** Ergebnis, das über Pecunia reguliert wird? */
    public static function needsSettlement(string $resolution): bool
    {
        return \in_array($resolution, ['refund_full', 'refund_partial'], true);
    }

    /**
     * Argumente für Pecunias `settle()` (5.17.5, wie 5.7.7): `credit_full` bzw. `price_reduction`.
     *
     * @param list<array{orderLineItemId: string, quantity: int}> $positions
     * @param array{gross?: ?float, percent?: ?float}             $amount
     *
     * @return array{positions: list<array{orderLineItemId: string, quantity: int}>, type: string, amount: ?float, percent: ?float}
     */
    public static function settleArgs(string $resolution, array $positions, array $amount): array
    {
        $positions = array_map(static fn (array $p): array => ['orderLineItemId' => $p['orderLineItemId'], 'quantity' => (int) $p['quantity']], $positions);
        if ($resolution === 'refund_full') {
            return ['positions' => $positions, 'type' => 'credit_full', 'amount' => null, 'percent' => null];
        }
        $percent = isset($amount['percent']) && $amount['percent'] !== null ? (float) $amount['percent'] : null;

        return ['positions' => $positions, 'type' => 'price_reduction', 'amount' => $percent === null && isset($amount['gross']) ? (float) $amount['gross'] : null, 'percent' => $percent];
    }

    /** Hinweis bei individuell gefertigter Ware (vom Widerruf ausgeschlossen, keine Sperre). */
    public static function customHint(array $positions, string $reason): ?string
    {
        if ($reason !== 'withdrawal') {
            return null;
        }
        foreach ($positions as $p) {
            if (!empty($p['custom'])) {
                return 'Individuell gefertigt – vom Widerruf ausgeschlossen; nur Kulanz oder Reklamation.';
            }
        }

        return null;
    }
}
