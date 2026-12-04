<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

/**
 * Kennzeichen „Nachbestellung“ je Position (Proba Q49, Vertrag admin-api.md 0.7) – nur die Regeln, ohne Datenbank.
 *
 * Kennzeichen `reorder`: {sourceOrderId, sourceOrderNumber, sourceLineItemId, artworkReused, sameTarget, changed[], fileName,
 * artworkId, versionId, versionNumber, portalEventId, source, markedAt}.
 * - `proba.artwork.reused` (`getArtwork()`): Druckdaten übernommen, `artworkReused: true`; gleiche `artworkId` + `versionId`
 *   noch einmal ändert nichts, eine neue Version ersetzt das Kennzeichen.
 * - `ld_partnerportal.reorder.placed` (`getPayload()`): Nachbestellung ohne (bzw. noch ohne) Datenübernahme,
 *   `artworkReused: false`, Quelle aus `data.mapping` {neu: alt} und `data.sourceOrderId`. Setzt nur, wenn die Position noch
 *   kein Kennzeichen hat (kommt Probas `reused` zuerst, bleibt es dabei).
 */
final class ReorderRules
{
    public const EVENT_REUSED = 'proba.artwork.reused';
    public const EVENT_PLACED = 'ld_partnerportal.reorder.placed';
    public const LOG_TYPE = 'reorder_marked';

    private const HEX = '/^[0-9a-f]{32}$/';

    private function __construct()
    {
    }

    /**
     * @param array<string, mixed> $artwork `getArtwork()` von `proba.artwork.reused`
     *
     * @return array{lineItemId: string, orderId: ?string, reorder: array<string, mixed>}|null
     */
    public static function fromReused(array $artwork): ?array
    {
        $lineItemId = self::id($artwork['lineItemId'] ?? null);
        $reuse = \is_array($artwork['reuse'] ?? null) ? $artwork['reuse'] : null;
        if ($lineItemId === null || $reuse === null) {
            return null;
        }

        return [
            'lineItemId' => $lineItemId,
            'orderId' => self::id($artwork['orderId'] ?? null),
            'reorder' => [
                'sourceOrderId' => self::id($reuse['sourceOrderId'] ?? null),
                'sourceOrderNumber' => self::text($reuse['sourceOrderNumber'] ?? null, 64),
                'sourceLineItemId' => self::id($reuse['sourceLineItemId'] ?? null),
                'artworkReused' => true,
                'sameTarget' => \is_bool($reuse['sameTarget'] ?? null) ? $reuse['sameTarget'] : null,
                'changed' => self::list($reuse['changed'] ?? null),
                'fileName' => self::text($artwork['fileName'] ?? null, 255),
                'artworkId' => self::id($artwork['id'] ?? null),
                'versionId' => self::id($artwork['versionId'] ?? null),
                'versionNumber' => \is_int($artwork['versionNumber'] ?? null) ? $artwork['versionNumber'] : null,
                'portalEventId' => self::text($artwork['portalEventId'] ?? null, 64),
                'source' => self::EVENT_REUSED,
                'markedAt' => self::time($artwork['occurredAt'] ?? null),
            ],
        ];
    }

    /**
     * @param array<string, mixed> $payload `getPayload()` von `ld_partnerportal.reorder.placed`
     *
     * @return array{orderId: ?string, positions: array<string, array<string, mixed>>, wholeOrder: bool, template: array<string, mixed>}|null
     *         `positions` Bestellpositions-ID => Kennzeichen; `wholeOrder` = ohne Positionen, gilt für die ganze Bestellung
     */
    public static function fromPlaced(array $payload): ?array
    {
        $data = \is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $orderId = self::id($payload['orderId'] ?? null);
        $mapping = [];
        foreach (\is_array($data['mapping'] ?? null) ? $data['mapping'] : [] as $new => $old) {
            $newId = self::id(\is_string($new) ? $new : null);
            if ($newId !== null) {
                $mapping[$newId] = self::id($old);
            }
        }
        foreach (\is_array($payload['lineItemIds'] ?? null) ? $payload['lineItemIds'] : [] as $id) {
            $id = self::id($id);
            if ($id !== null && !\array_key_exists($id, $mapping)) {
                $mapping[$id] = null;
            }
        }
        if ($mapping === [] && $orderId === null) {
            return null;
        }
        $mark = static fn (?string $sourceLineItemId): array => [
            'sourceOrderId' => self::id($data['sourceOrderId'] ?? null),
            'sourceOrderNumber' => self::text($data['sourceOrderNumber'] ?? null, 64),
            'sourceLineItemId' => $sourceLineItemId,
            'artworkReused' => false,
            'sameTarget' => null,
            'changed' => [],
            'fileName' => null,
            'artworkId' => null,
            'versionId' => null,
            'versionNumber' => null,
            'portalEventId' => self::text($payload['eventId'] ?? null, 64),
            'source' => self::EVENT_PLACED,
            'markedAt' => self::time($payload['occurredAt'] ?? null),
        ];

        return [
            'orderId' => $orderId,
            'positions' => array_map($mark, $mapping),
            'wholeOrder' => $mapping === [],
            'template' => $mark(null),
        ];
    }

    /**
     * Neues Kennzeichen gegen das bestehende: null = nichts ändern.
     *
     * @param array<string, mixed>|null $current
     * @param array<string, mixed>      $new
     *
     * @return array<string, mixed>|null
     */
    public static function merge(?array $current, array $new): ?array
    {
        if ($current === null) {
            return $new;
        }
        if (!($new['artworkReused'] ?? false)) {
            return null; // Nachbestellung ist schon vermerkt; nie von „übernommen“ auf „nicht übernommen“ zurück
        }
        if (($current['artworkReused'] ?? false) && ($current['artworkId'] ?? null) === $new['artworkId'] && ($current['versionId'] ?? null) === $new['versionId']) {
            return null; // dasselbe Ereignis noch einmal
        }
        // fehlende Angaben aus dem bisherigen Kennzeichen (z. B. Quelle aus dem Partnerportal)
        foreach (['sourceOrderId', 'sourceOrderNumber', 'sourceLineItemId', 'portalEventId'] as $field) {
            $new[$field] ??= $current[$field] ?? null;
        }

        return $new;
    }

    /** Text fürs Protokoll. */
    public static function message(array $reorder): string
    {
        $source = $reorder['sourceOrderNumber'] ?? null;
        $text = $source !== null ? 'Nachbestellung aus Bestellung ' . $source : 'Nachbestellung';
        if ($reorder['artworkReused'] ?? false) {
            $text .= ' – Druckdaten übernommen' . (($reorder['fileName'] ?? null) !== null ? ' (' . $reorder['fileName'] . ')' : '');
            if (($reorder['sameTarget'] ?? null) === false && ($reorder['changed'] ?? []) !== []) {
                $text .= ', geändert: ' . implode(', ', $reorder['changed']);
            }
        } else {
            $text .= ' – ohne übernommene Druckdaten';
        }

        return $text;
    }

    private static function id(mixed $value): ?string
    {
        if (!\is_string($value)) {
            return null;
        }
        $value = strtolower(trim($value));

        return preg_match(self::HEX, $value) === 1 ? $value : null;
    }

    private static function text(mixed $value, int $max): ?string
    {
        if (!\is_string($value) && !\is_int($value)) {
            return null;
        }
        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    /**
     * @return list<string>
     */
    private static function list(mixed $value): array
    {
        $result = [];
        foreach (\is_array($value) ? $value : [] as $item) {
            if (\is_string($item) && trim($item) !== '') {
                $result[] = mb_substr(trim($item), 0, 64);
            }
        }

        return array_values(array_unique($result));
    }

    private static function time(mixed $value): ?string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format(\DATE_ATOM);
        }
        if (!\is_string($value) || trim($value) === '') {
            return null;
        }
        try {
            return (new \DateTimeImmutable($value))->format(\DATE_ATOM);
        } catch (\Exception) {
            return null;
        }
    }
}
