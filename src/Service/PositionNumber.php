<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * „Best.-Nr. - Pos.“ je Position (F27 a, Vertrag admin-api.md 1.9, 5.6), ohne eigene Speicherung.
 *
 * Regel (gemeinsam mit LieferLotse `positionReference`): Pos. = `order_line_item.position` der obersten Bestellposition
 * (bei einer Kindposition die des obersten Elternteils), Live-Version. Shopware zählt ab 1 lückenlos über alle obersten
 * Positionen, auch Zuschläge – so stimmt die Nummer mit Bestellung und Rechnung überein. Leer oder < 1 → keine Pos.
 * Schreibweise mit Leerzeichen um den Bindestrich: „269453 - 1“.
 */
class PositionNumber
{
    public const SEPARATOR = ' - ';

    /** Höchstens so viele Ebenen nach oben (Kindpositionen); Shopware-Bestellungen haben heute keine. */
    private const MAX_DEPTH = 5;

    public function __construct(private readonly Connection $connection)
    {
    }

    /** Pos. aus `order_line_item.position`; leer oder < 1 → null. */
    public static function index(mixed $position): ?int
    {
        if (!is_numeric($position)) {
            return null;
        }
        $position = (int) $position;

        return $position >= 1 ? $position : null;
    }

    /** „269453 - 1“; ohne Pos. nur die Bestellnummer, ohne Bestellnummer null. */
    public static function format(?string $orderNumber, ?int $index): ?string
    {
        $orderNumber = $orderNumber !== null ? trim($orderNumber) : '';
        if ($orderNumber === '') {
            return null;
        }

        return $index !== null && $index >= 1 ? $orderNumber . self::SEPARATOR . $index : $orderNumber;
    }

    /** Protokolltext an einer Position ab 1.9: „269453 - 1: …“ (nicht doppelt, ohne Nummer unverändert). */
    public static function prefix(?string $positionNumber, ?string $message): ?string
    {
        if ($positionNumber === null || $positionNumber === '' || $message === null || $message === '' || str_starts_with($message, $positionNumber . ':')) {
            return $message;
        }

        return $positionNumber . ': ' . $message;
    }

    /**
     * Suchbegriff zerlegen, Nummernschema Stand 2 (o25-1 b): `[ART[n]_]270001 - 1[-Version][_Datei]`.
     * - Die ganze Eingabe kommt immer zuerst als Bestellnummer ohne Pos. (Bestellnummern mit Bindestrich).
     * - Präfix `ART[n]_` (2–6 Buchstaben, Groß/klein egal wie die Suche, optional Zähler ab 2, z. B. `REKLA_`, `REKLA2_`, `ND_`) und Datei-Endung `_a`
     *   werden abgeschnitten; ohne Pos. ist der Rest ein weiterer Kandidat als Bestellnummer.
     * - Trenner mit Leerzeichen („270001 - 1“, „270001 -1“, „270001- 1“, auch Gedankenstrich „–“): eindeutig; direkt dahinter
     *   ohne Leerzeichen eine Version `-2`, die nicht zählt („270001 - 1-2“ → 270001, Pos. 1).
     * - Ohne Leerzeichen („270001-1“): letzter Bindestrich trennt die Pos.; „270001-1-2“ ist uneindeutig → beide Lesarten
     *   (270001-1, Pos. 2) und (270001, Pos. 1, Version 2).
     *
     * @return list<array{0: string, 1: ?int}>
     */
    public static function parse(string $term): array
    {
        $term = trim($term);
        if ($term === '') {
            return [];
        }
        $candidates = [[$term, null]];
        $add = static function (string $orderNumber, ?int $index) use (&$candidates): void {
            $orderNumber = trim($orderNumber);
            if ($orderNumber !== '' && !\in_array([$orderNumber, $index], $candidates, true)) {
                $candidates[] = [$orderNumber, $index];
            }
        };

        $rest = $term;
        $stripped = false;
        if (preg_match('/^[A-Z]{2,6}(?:[2-9]|[1-9][0-9]+)?_(.+)$/iu', $rest, $m) === 1) {
            $rest = trim($m[1]);
            $stripped = true;
        }
        if (preg_match('/^(.*\d)_[a-z]{1,3}$/u', $rest, $m) === 1) {
            $rest = $m[1];
            $stripped = true;
        }

        if (preg_match('/^(.*?\S)(?:\s+[-–]\s*|[-–]\s+)(\d{1,4})(?:-\d{1,3})?$/u', $rest, $m) === 1) {
            $add($m[1], (int) $m[2]);
        } elseif (preg_match('/^(.*\S)[-–](\d{1,4})$/u', $rest, $m) === 1) {
            $add($m[1], (int) $m[2]);
            if (preg_match('/^(.*\S)[-–](\d{1,4})$/u', $m[1], $v) === 1) {
                $add($v[1], (int) $v[2]); // „270001-1-2“: zweite Lesung mit Version
            }
        } elseif ($stripped) {
            $add($rest, null);
        }

        return $candidates;
    }

    /**
     * Nummern für Ordo-Positionen.
     *
     * @param list<string> $positionIds
     *
     * @return array<string, array{positionNumber: ?string, positionIndex: ?int, orderNumber: ?string}>
     */
    public function forPositions(array $positionIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('strtolower', $positionIds), [Uuid::class, 'isValid'])));
        if ($ids === []) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(p.`id`)) AS `id`, o.`order_number` AS `orderNumber`, li.`position` AS `position`,
                    LOWER(HEX(li.`parent_id`)) AS `parentId`, LOWER(HEX(li.`order_id`)) AS `orderId`
             FROM `ld_ordo_position` p
             JOIN `order_line_item` li ON li.`id` = p.`order_line_item_id` AND li.`version_id` = :live
             LEFT JOIN `order` o ON o.`id` = li.`order_id` AND o.`version_id` = :live
             WHERE p.`id` IN (:ids)',
            ['ids' => Uuid::fromHexToBytesList($ids), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
            ['ids' => ArrayParameterType::BINARY]
        );
        $result = [];
        foreach ($rows as $row) {
            $position = $row['parentId'] !== null ? $this->topPosition((string) $row['parentId']) : $row['position'];
            $index = self::index($position);
            $orderNumber = $row['orderNumber'] !== null ? (string) $row['orderNumber'] : null;
            $result[(string) $row['id']] = ['positionNumber' => self::format($orderNumber, $index), 'positionIndex' => $index, 'orderNumber' => $orderNumber];
        }

        return $result;
    }

    /** Nummer einer Position oder null (unbekannt). */
    public function forPosition(?string $positionId): ?string
    {
        return $positionId !== null ? ($this->forPositions([$positionId])[strtolower($positionId)]['positionNumber'] ?? null) : null;
    }

    /**
     * Für Flow-Ereignisse und Mails: `{positionNumber, positionIndex}` (beide null, wenn unbekannt); wirft nie.
     *
     * @return array{positionNumber: ?string, positionIndex: ?int}
     */
    public function values(?string $positionId): array
    {
        try {
            $number = $positionId !== null ? ($this->forPositions([$positionId])[strtolower($positionId)] ?? null) : null;
        } catch (\Throwable) {
            $number = null;
        }

        return ['positionNumber' => $number['positionNumber'] ?? null, 'positionIndex' => $number['positionIndex'] ?? null];
    }

    /**
     * Für die Zahlungsmails (`reminder.positions`): alle nicht stornierten Positionen eines Auftrags nach Pos.; wirft nie.
     *
     * @return list<array{positionId: string, positionNumber: ?string, positionIndex: ?int, label: ?string, quantity: ?int}>
     */
    public function orderPositions(string $ordoOrderId): array
    {
        try {
            $rows = Uuid::isValid(strtolower($ordoOrderId)) ? $this->connection->fetchAllAssociative(
                'SELECT LOWER(HEX(p.`id`)) AS `id`, li.`label`, li.`quantity`
                 FROM `ld_ordo_position` p
                 JOIN `order_line_item` li ON li.`id` = p.`order_line_item_id` AND li.`version_id` = :live
                 LEFT JOIN `state_machine_state` s ON s.`id` = p.`state_id`
                 WHERE p.`ordo_order_id` = :id AND (s.`technical_name` IS NULL OR s.`technical_name` <> :cancelled)',
                ['id' => Uuid::fromHexToBytes(strtolower($ordoOrderId)), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION), 'cancelled' => PositionState::CANCELLED]
            ) : [];
            $numbers = $this->forPositions(array_map(static fn (array $r): string => (string) $r['id'], $rows));
        } catch (\Throwable) {
            return [];
        }
        $list = [];
        foreach ($rows as $row) {
            $number = $numbers[(string) $row['id']] ?? null;
            $list[] = ['positionId' => (string) $row['id'], 'positionNumber' => $number['positionNumber'] ?? null, 'positionIndex' => $number['positionIndex'] ?? null,
                'label' => $row['label'] !== null ? (string) $row['label'] : null, 'quantity' => $row['quantity'] !== null ? (int) $row['quantity'] : null];
        }
        usort($list, static fn (array $a, array $b): int => [$a['positionIndex'] ?? \PHP_INT_MAX, $a['positionId']] <=> [$b['positionIndex'] ?? \PHP_INT_MAX, $b['positionId']]);

        return $list;
    }

    /** Position des obersten Elternteils einer Kindposition. */
    private function topPosition(string $lineItemId): mixed
    {
        $position = null;
        for ($depth = 0; $depth < self::MAX_DEPTH && $lineItemId !== ''; ++$depth) {
            $row = $this->connection->fetchAssociative(
                'SELECT `position`, LOWER(HEX(`parent_id`)) AS `parentId` FROM `order_line_item` WHERE `id` = :id AND `version_id` = :live',
                ['id' => Uuid::fromHexToBytes($lineItemId), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)]
            );
            if ($row === false) {
                return $position;
            }
            $position = $row['position'];
            $lineItemId = $row['parentId'] !== null ? (string) $row['parentId'] : '';
        }

        return $position;
    }
}
