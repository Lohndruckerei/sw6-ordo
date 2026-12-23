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
    /** Begründung für den Kunden bei „Nichts erstatten“ (1.51, W-19): steht in der Abschlussmail. */
    public const MAX_CUSTOMER_NOTE = 1000;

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

    /**
     * Begründung für den Kunden (1.51, W-19): nur bei `none`, getrimmt, leer = null; mehr als MAX_CUSTOMER_NOTE Zeichen → Fehler (W-35).
     * Bei anderen Ergebnissen wird ein mitgeschickter Text verworfen (die Mail nennt dort Betrag bzw. Ersatz).
     */
    public static function customerNote(string $resolution, mixed $text): ?string
    {
        if ($resolution !== 'none' || !\is_string($text) || trim($text) === '') {
            return null;
        }

        $text = trim($text);
        if (mb_strlen($text) > self::MAX_CUSTOMER_NOTE) {
            // W-35: nicht still kürzen – der Kunde bekäme einen abgeschnittenen Satz
            throw new \InvalidArgumentException(\sprintf('Die Begründung für den Kunden ist zu lang (%d von höchstens %d Zeichen).', mb_strlen($text), self::MAX_CUSTOMER_NOTE));
        }

        return $text;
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
        $quantities = \is_array($amount['quantities'] ?? null) ? $amount['quantities'] : null;
        $positions = array_map(static fn (array $p): array => [
            'orderLineItemId' => $p['orderLineItemId'],
            'quantity' => $quantities !== null && \array_key_exists($p['orderLineItemId'], $quantities) ? min((int) $p['quantity'], (int) $quantities[$p['orderLineItemId']]) : (int) $p['quantity'],
        ], $positions);
        $positions = array_values(array_filter($positions, static fn (array $p): bool => $p['quantity'] > 0));
        if ($resolution === 'refund_full') {
            return ['positions' => $positions, 'type' => 'credit_full', 'amount' => null, 'percent' => null];
        }
        $percent = isset($amount['percent']) && $amount['percent'] !== null ? (float) $amount['percent'] : null;

        return ['positions' => $positions, 'type' => 'price_reduction', 'amount' => $percent === null && isset($amount['gross']) ? (float) $amount['gross'] : null, 'percent' => $percent];
    }

    /**
     * G-35 (Gesamttest 21.12.): Zu erstattende Menge je Position aus der Eingabe `refundQuantities`
     * ({orderLineItemId: Menge}); ohne Eingabe `null` (= ganze Retourenmenge). Jede Menge 0 bis Retourenmenge.
     *
     * @param list<array{orderLineItemId: string, quantity: int}> $positions
     *
     * @return array<string, int>|null
     */
    public static function refundQuantities(mixed $input, array $positions): ?array
    {
        if ($input === null || $input === []) {
            return null;
        }
        if (!\is_array($input)) {
            throw new \InvalidArgumentException('Feld „refundQuantities“: je Position die zu erstattende Menge.');
        }
        $result = [];
        foreach ($positions as $p) {
            $id = (string) $p['orderLineItemId'];
            $value = $input[$id] ?? $input[strtoupper($id)] ?? null;
            if ($value === null) {
                $result[$id] = (int) $p['quantity'];
                continue;
            }
            if (!is_numeric($value) || (int) $value < 0 || (int) $value > (int) $p['quantity']) {
                throw new \InvalidArgumentException(\sprintf('Erstattungsmenge für „%s“: 0 bis %d.', $p['label'] ?? $id, (int) $p['quantity']));
            }
            $result[$id] = (int) $value;
        }
        if (array_sum($result) === 0) {
            throw new \InvalidArgumentException('Es bleibt nichts zu erstatten – alles ist schon ersetzt. Bitte „Nichts erstatten“ wählen.');
        }

        return $result;
    }

    /**
     * G-35: Positionen der Retoure, für die schon Ersatz läuft (Neuproduktion einer Reklamation bzw. Retoure mit „Ersatz“),
     * mit vorgeschlagener Erstattungsmenge (Retourenmenge minus Ersetztes) und Überschneidung bei der gewählten Menge.
     * Leer = kein Ersatz, keine Warnung.
     *
     * @param list<array{orderLineItemId: string, quantity: int, label?: string, positionNumber?: ?string}> $positions
     * @param array<string, list<array{quantity: int, source: string}>>                                      $replaced Bestellposition => Ersatz-Quellen
     * @param array<string, int>|null                                                                        $refund   gewählte Erstattungsmenge
     *
     * @return list<array{orderLineItemId: string, label: string, positionNumber: ?string, returned: int, replaced: int, sources: list<string>, suggested: int, overlap: int}>
     */
    public static function replacementConflicts(array $positions, array $replaced, ?array $refund = null): array
    {
        return self::conflicts($positions, $replaced, $refund);
    }

    /**
     * G-35 Feinheit (Nachtest 21.12.): Ersatz, der schon mit einer früheren Retoure derselben Position verrechnet ist,
     * zählt für spätere Retouren nicht mehr. Zieht die verbrauchte Menge je Bestellposition von den Ersatz-Quellen ab
     * (in deren Reihenfolge); Positionen ohne Rest fallen heraus.
     *
     * @param array<string, list<array{quantity: int, source: string}>> $replaced
     * @param array<string, int>                                         $consumed Bestellposition => schon verrechnete Menge
     *
     * @return array<string, list<array{quantity: int, source: string}>>
     */
    public static function consumeReplaced(array $replaced, array $consumed): array
    {
        $result = [];
        foreach ($replaced as $id => $sources) {
            $left = max(0, (int) ($consumed[$id] ?? 0));
            $rest = [];
            foreach ($sources as $s) {
                $qty = (int) $s['quantity'];
                $take = min($qty, $left);
                $left -= $take;
                if ($qty - $take > 0) {
                    $rest[] = ['quantity' => $qty - $take, 'source' => (string) $s['source']];
                }
            }
            if ($rest !== []) {
                $result[$id] = $rest;
            }
        }

        return $result;
    }

    /**
     * @param list<array{orderLineItemId: string, quantity: int, label?: string, positionNumber?: ?string}> $positions
     * @param array<string, list<array{quantity: int, source: string}>>                                      $replaced
     * @param array<string, int>|null                                                                        $refund
     *
     * @return list<array{orderLineItemId: string, label: string, positionNumber: ?string, returned: int, replaced: int, sources: list<string>, suggested: int, overlap: int}>
     */
    private static function conflicts(array $positions, array $replaced, ?array $refund): array
    {
        $result = [];
        foreach ($positions as $p) {
            $id = (string) $p['orderLineItemId'];
            $sources = $replaced[$id] ?? [];
            if ($sources === []) {
                continue;
            }
            $returned = (int) $p['quantity'];
            $replacedQty = min($returned, array_sum(array_map(static fn (array $s): int => (int) $s['quantity'], $sources)));
            $suggested = max(0, $returned - $replacedQty);
            $chosen = $refund !== null && \array_key_exists($id, $refund) ? (int) $refund[$id] : $returned;
            $result[] = [
                'orderLineItemId' => $id,
                'label' => (string) ($p['label'] ?? $id),
                'positionNumber' => $p['positionNumber'] ?? null,
                'returned' => $returned,
                'replaced' => $replacedQty,
                'sources' => array_values(array_unique(array_map(static fn (array $s): string => (string) $s['source'], $sources))),
                'suggested' => $suggested,
                'overlap' => max(0, $chosen - $suggested),
            ];
        }

        return $result;
    }

    /**
     * G-35: Erstattung trotz Ersatz nur mit ausdrücklicher Bestätigung (`confirmDoubleSettlement: true`), sonst
     * DomainException (400) mit Hinweis.
     *
     * @param list<array{label: string, replaced: int, sources: list<string>, overlap: int}> $conflicts
     */
    public static function assertNoDoubleSettlement(string $resolution, array $conflicts, mixed $confirmed): void
    {
        if (!self::needsSettlement($resolution) || $confirmed === true) {
            return;
        }
        $hits = array_filter($conflicts, static fn (array $c): bool => $c['overlap'] > 0);
        if ($hits === []) {
            return;
        }
        throw new \DomainException(\sprintf(
            'Achtung, Ersatz und Geld: Für %s läuft schon Ersatz. Erstattungsmenge kürzen oder die doppelte Regulierung ausdrücklich bestätigen.',
            implode(', ', array_map(static fn (array $c): string => \sprintf('„%s“ (%d Stück, %s)', $c['label'], $c['replaced'], implode(', ', $c['sources'])), $hits)),
        ));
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
