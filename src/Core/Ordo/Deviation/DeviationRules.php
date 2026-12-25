<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Deviation;

/**
 * Reine Regeln „Abweichung von der Bestellung“ (Vertrag 1.53, admin-api.md 5.35), ohne Shopware testbar: Meldung von Opus tolerant
 * lesen, voller Stand gegen gespeicherten abgleichen (`clearedKeys`, fehlende Keys, `revision`), Neuöffnen bei geändertem Ist-Wert,
 * Hinweistext bilden, Entscheidung prüfen und die Druckliste für Pecunia (`ordo.deviation_info`).
 * `key` ist nur eine Kennung: Ordo wertet ihn nie aus.
 */
final class DeviationRules
{
    public const STATE_OPEN = 'open';
    public const STATE_DECIDED = 'decided';
    public const STATE_WITHDRAWN = 'withdrawn';

    public const NOTICE = 'notice';
    public const SURCHARGE = 'surcharge';
    public const SILENT = 'silent';
    public const DECISIONS = [self::NOTICE, self::SURCHARGE, self::SILENT];

    public const MAX_TEXT = 500;
    public const MAX_REASON = 1000;
    public const MAX_KEY = 190;
    public const MAX_VALUE = 255;

    /** Fehlercode, wenn `surcharge` über `decide` kommt (Controller: 400 mit eigenem Code). */
    public const ERR_SURCHARGE = 4351;
    public const SURCHARGE_MESSAGE = 'Bitte über ‚Nachberechnen‘.';

    public const LOCALE_DE = 'de-DE';
    public const LOCALE_EN = 'en-GB';

    private function __construct()
    {
    }

    /**
     * `deviation` aus `opus.order.deviation_changed` tolerant lesen. Einträge ohne gültigen `key` fallen weg; ein doppelter `key`
     * zählt einmal (der letzte gewinnt). `revision` null, wenn sie fehlt oder keine Zahl ist.
     *
     * @return array{items: array<string, array{key: string, label: array<string, string>, ordered: array<string, string>, changed: array<string, string>, by: ?array<string, mixed>, at: ?string}>, clearedKeys: list<string>, revision: ?int}
     */
    public static function payload(mixed $deviation): array
    {
        $deviation = \is_array($deviation) ? $deviation : [];
        $items = [];
        foreach (\is_array($deviation['items'] ?? null) ? $deviation['items'] : [] as $item) {
            if (!\is_array($item) || ($key = self::key($item['key'] ?? null)) === null) {
                continue;
            }
            $by = \is_array($item['by'] ?? null) ? array_intersect_key($item['by'], ['type' => 1, 'name' => 1, 'userId' => 1]) : null;
            $items[$key] = [
                'key' => $key,
                'label' => self::texts($item['label'] ?? null),
                'ordered' => self::texts($item['ordered'] ?? null),
                'changed' => self::texts($item['changed'] ?? null),
                'by' => $by === [] ? null : $by,
                'at' => \is_string($item['at'] ?? null) && trim($item['at']) !== '' ? trim($item['at']) : null,
            ];
        }
        $cleared = [];
        foreach (\is_array($deviation['clearedKeys'] ?? null) ? $deviation['clearedKeys'] : [] as $key) {
            if (($key = self::key($key)) !== null) {
                $cleared[] = $key;
            }
        }
        $revision = $deviation['revision'] ?? null;

        return [
            'items' => $items,
            'clearedKeys' => array_values(array_unique($cleared)),
            'revision' => \is_int($revision) || (\is_string($revision) && ctype_digit($revision)) ? (int) $revision : null,
        ];
    }

    /**
     * Ändert dieses Ereignis nichts, weil seine `revision` nicht größer ist als die zuletzt verarbeitete des Jobs (vertauscht oder doppelt)?
     * Ohne `revision` im Ereignis gilt es (tolerant); ohne gespeicherte auch.
     */
    public static function isStale(?int $revision, ?int $lastRevision): bool
    {
        return $revision !== null && $lastRevision !== null && $revision <= $lastRevision;
    }

    /**
     * Voller Stand gegen gespeicherten (5.35.1): neue Keys anlegen, geänderter Ist-Wert (`changed`), hinfällige wieder gemeldet,
     * nur Beschriftung geändert, hinfällig (in `clearedKeys` oder im vollen Stand nicht mehr da). Ein Key im vollen Stand gewinnt
     * gegen denselben in `clearedKeys`.
     *
     * @param array<string, array{changed: array<string, string>, label?: array<string, string>, ordered?: array<string, string>, state: string}> $stored Key => gespeicherte Zeile
     * @param array<string, array<string, mixed>> $items aus payload()
     * @param list<string> $clearedKeys
     *
     * @return array{create: list<string>, changed: list<string>, revive: list<string>, refresh: list<string>, withdraw: list<string>}
     */
    public static function reconcile(array $stored, array $items, array $clearedKeys): array
    {
        $plan = ['create' => [], 'changed' => [], 'revive' => [], 'refresh' => [], 'withdraw' => []];
        foreach ($items as $key => $item) {
            $key = (string) $key;
            $row = $stored[$key] ?? null;
            if ($row === null) {
                $plan['create'][] = $key;
            } elseif ($row['state'] === self::STATE_WITHDRAWN) {
                $plan['revive'][] = $key;
            } elseif (!self::sameTexts($row['changed'], $item['changed'])) {
                $plan['changed'][] = $key;
            } elseif (!self::sameTexts($row['label'] ?? [], $item['label']) || !self::sameTexts($row['ordered'] ?? [], $item['ordered'])) {
                $plan['refresh'][] = $key;
            }
        }
        // im vollen Stand nicht mehr da oder ausdrücklich in clearedKeys: beides heißt hinfällig
        $gone = array_unique([...array_map('strval', array_keys($stored)), ...$clearedKeys]);
        foreach ($gone as $key) {
            $row = $stored[$key] ?? null;
            if ($row !== null && $row['state'] !== self::STATE_WITHDRAWN && !isset($items[$key])) {
                $plan['withdraw'][] = $key;
            }
        }

        return $plan;
    }

    /**
     * Neuer Stand einer Abweichung, deren Ist-Wert sich geändert hat oder die wieder gemeldet wurde (5.35.2): Die Entscheidung gilt
     * nicht mehr (`decision` null, `state` open, Text neu vorbelegt, außer von Hand geändert). Ausnahme `surcharge`: bleibt mit Text.
     *
     * @return array{decision: ?string, state: string, customerText: string, keepSurcharge: bool}
     */
    public static function reopen(?string $decision, string $customerText, bool $textEdited, string $newDefaultText): array
    {
        if ($decision === self::SURCHARGE) {
            return ['decision' => self::SURCHARGE, 'state' => self::STATE_DECIDED, 'customerText' => $customerText, 'keepSurcharge' => true];
        }

        return [
            'decision' => null,
            'state' => self::STATE_OPEN,
            'customerText' => $textEdited && trim($customerText) !== '' ? $customerText : $newDefaultText,
            'keepSurcharge' => false,
        ];
    }

    /** Sprache der Bestellung auf die gelieferten Texte abbilden: de-* → de-DE, sonst en-GB; ohne Angabe de-DE. */
    public static function locale(?string $code): string
    {
        if ($code === null || trim($code) === '') {
            return self::LOCALE_DE;
        }

        return str_starts_with(strtolower(trim($code)), 'de') ? self::LOCALE_DE : self::LOCALE_EN;
    }

    /**
     * Text in der Sprache: genau diese, sonst die andere gelieferte (de-DE/en-GB), sonst der erste vorhandene.
     *
     * @param array<string, string> $texts
     */
    public static function pick(array $texts, string $locale): string
    {
        foreach ([$locale, $locale === self::LOCALE_DE ? self::LOCALE_EN : self::LOCALE_DE] as $candidate) {
            if (isset($texts[$candidate]) && $texts[$candidate] !== '') {
                return $texts[$candidate];
            }
        }
        foreach ($texts as $text) {
            if ($text !== '') {
                return $text;
            }
        }

        return '';
    }

    /**
     * Vorgabe des Hinweistexts nur aus den gemeldeten Texten (5.35.2): „<label>: <ordered> → <changed>“, höchstens 500 Zeichen.
     *
     * @param array<string, string> $label
     * @param array<string, string> $ordered
     * @param array<string, string> $changed
     */
    public static function text(array $label, array $ordered, array $changed, string $locale): string
    {
        $labelText = self::pick($label, $locale);
        $value = self::pick($ordered, $locale) . ' → ' . self::pick($changed, $locale);
        $text = $labelText !== '' ? $labelText . ': ' . $value : $value;

        return mb_substr(trim($text), 0, self::MAX_TEXT);
    }

    /**
     * Anfrage `POST /deviation/{id}/decide` prüfen: `decision` notice|silent (surcharge → Fehler ERR_SURCHARGE), `customerText`
     * optional (nicht leer, ≤ 500), `reason` optional (≤ 1000, interne Notiz).
     *
     * @param array<string, mixed> $input
     *
     * @return array{decision: string, customerText: ?string, reason: ?string}
     */
    public static function decision(array $input): array
    {
        $decision = \is_string($input['decision'] ?? null) ? trim($input['decision']) : '';
        if ($decision === self::SURCHARGE) {
            throw new \InvalidArgumentException(self::SURCHARGE_MESSAGE, self::ERR_SURCHARGE);
        }
        if (!\in_array($decision, [self::NOTICE, self::SILENT], true)) {
            throw new \InvalidArgumentException('Bitte wähle „Hinweis“ oder „stillschweigend“.');
        }
        $text = null;
        if (\array_key_exists('customerText', $input) && $input['customerText'] !== null) {
            $text = \is_string($input['customerText']) ? trim($input['customerText']) : '';
            if ($text === '' || mb_strlen($text) > self::MAX_TEXT) {
                throw new \InvalidArgumentException('Der Hinweistext darf nicht leer sein und höchstens 500 Zeichen haben, z. B. „Laminat: 3J Laminat matt → 3J Laminat glänzend“.');
            }
        }
        $reason = \is_string($input['reason'] ?? null) && trim($input['reason']) !== '' ? trim($input['reason']) : null;
        if ($reason !== null && mb_strlen($reason) > self::MAX_REASON) {
            throw new \InvalidArgumentException('Die Notiz darf höchstens 1000 Zeichen haben.');
        }

        return ['decision' => $decision, 'customerText' => $text, 'reason' => $reason];
    }

    /**
     * Darf (neu) entschieden werden? Null = ja, sonst der Grund. Hinfällig: nein; `surcharge` nur zurück über eine Gutschrift;
     * eine schon getroffene Entscheidung nur, solange keine Rechnung existiert (5.35.3).
     */
    public static function decideBlocked(string $state, ?string $decision, bool $invoiceExists): ?string
    {
        if ($state === self::STATE_WITHDRAWN) {
            return 'Diese Abweichung ist hinfällig; es gibt nichts zu entscheiden.';
        }
        if ($decision === self::SURCHARGE) {
            return 'Die Nachberechnung lässt sich nur über eine Gutschrift zurücknehmen.';
        }
        if ($state === self::STATE_DECIDED && $invoiceExists) {
            return 'Die Rechnung ist schon erstellt; die Entscheidung lässt sich nicht mehr ändern.';
        }

        return null;
    }

    /** Darf zu dieser Abweichung nachberechnet werden? Null = ja, sonst der Grund. */
    public static function chargeBlocked(string $state, ?string $decision): ?string
    {
        if ($state === self::STATE_WITHDRAWN) {
            return 'Diese Abweichung ist hinfällig.';
        }
        if ($decision === self::SURCHARGE) {
            return 'Zu dieser Abweichung gibt es schon eine Nachberechnung.';
        }

        return null;
    }

    /** Enthält die Bezeichnung der Nachberechnung den Hinweistext noch (dann steht er schon auf dem Beleg)? Leerraum und Groß/klein egal. */
    public static function chargeCovers(?string $chargeLabel, string $customerText): bool
    {
        $label = self::squash($chargeLabel ?? '');
        $text = self::squash($customerText);

        return $label !== '' && $text !== '' && mb_strpos($label, $text) !== false;
    }

    /**
     * Druckliste für Pecunia (5.35.4): nicht zurückgezogen, `decision` null/notice, `surcharge` nur, wenn die Bezeichnung der
     * Nachberechnung den Text nicht mehr enthält (fehlt die Nachberechnung, wird gedruckt); ohne `silent`. Reihenfolge der
     * Positionen (`sort`), dann Meldezeit.
     *
     * @param list<array{deviationId: string, lineItemId: ?string, positionNumber: ?string, customerText: string, decision: ?string, chargeId: ?string, state: string, sort?: int, reportedAt?: ?string}> $rows
     * @param array<string, string> $chargeLabels chargeId => Bezeichnung
     *
     * @return list<array{deviationId: string, lineItemId: ?string, positionNumber: ?string, customerText: string, decision: ?string, chargeId: ?string}>
     */
    public static function printable(array $rows, array $chargeLabels): array
    {
        $rows = array_values(array_filter($rows, static function (array $row) use ($chargeLabels): bool {
            if ($row['state'] === self::STATE_WITHDRAWN || trim($row['customerText']) === '') {
                return false;
            }

            return match ($row['decision']) {
                null, self::NOTICE => true,
                self::SURCHARGE => !self::chargeCovers($row['chargeId'] !== null ? ($chargeLabels[$row['chargeId']] ?? null) : null, $row['customerText']),
                default => false,
            };
        }));
        usort($rows, static fn (array $a, array $b): int => [$a['sort'] ?? \PHP_INT_MAX, (string) ($a['reportedAt'] ?? '')] <=> [$b['sort'] ?? \PHP_INT_MAX, (string) ($b['reportedAt'] ?? '')]);

        return array_map(static fn (array $row): array => [
            'deviationId' => $row['deviationId'],
            'lineItemId' => $row['lineItemId'],
            'positionNumber' => $row['positionNumber'],
            'customerText' => $row['customerText'],
            'decision' => $row['decision'],
            'chargeId' => $row['chargeId'],
        ], $rows);
    }

    /**
     * Text der Aufgabe `deviation` (5.35.3, 5.35.2).
     *
     * @param string $kind reported | changed | surcharge_changed
     */
    public static function taskMessage(string $kind, string $text, bool $textEdited = false, ?string $chargeLabel = null, ?string $newValue = null): string
    {
        if ($kind === 'surcharge_changed') {
            return 'Wert geändert – vorhandene Nachberechnung ' . ($chargeLabel !== null && $chargeLabel !== '' ? '„' . $chargeLabel . '“ ' : '') . 'prüfen'
                . ($newValue !== null && $newValue !== '' ? ': ' . $newValue : '');
        }
        $message = 'Abweichung von der Bestellung: ' . $text . ' – Hinweis, Nachberechnung oder stillschweigend?';
        if ($kind === 'changed' && $textEdited && $newValue !== null && $newValue !== '') {
            $message .= ' Neuer Wert: ' . $newValue . ' (Hinweistext von Hand geändert, bitte prüfen).';
        }

        return $message;
    }

    /**
     * @param array<string, string> $a
     * @param array<string, string> $b
     */
    public static function sameTexts(array $a, array $b): bool
    {
        ksort($a);
        ksort($b);

        return $a === $b;
    }

    /** @return array<string, string> Sprache => Text, nur nicht leere Zeichenketten, je ≤ 255 */
    private static function texts(mixed $value): array
    {
        if (\is_string($value) && trim($value) !== '') {
            return [self::LOCALE_DE => mb_substr(trim($value), 0, self::MAX_VALUE)];
        }
        $result = [];
        foreach (\is_array($value) ? $value : [] as $locale => $text) {
            if (\is_string($locale) && \is_string($text) && trim($text) !== '') {
                $result[$locale] = mb_substr(trim($text), 0, self::MAX_VALUE);
            }
        }
        ksort($result);

        return $result;
    }

    private static function key(mixed $key): ?string
    {
        if (!\is_string($key) && !\is_int($key)) {
            return null;
        }
        $key = trim((string) $key);

        return $key === '' || mb_strlen($key) > self::MAX_KEY ? null : $key;
    }

    private static function squash(string $text): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $text)));
    }
}
