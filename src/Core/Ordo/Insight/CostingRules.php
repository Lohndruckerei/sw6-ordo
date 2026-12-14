<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Insight;

/**
 * Nachkalkulation, erster Teil (E3, KONZEPT-STATIONEN §10, Vertrag 1.25, 5.16.6), Regeln ohne Datenbank.
 *
 * Plan = Mensura-Schnappschuss (EK je Position) und Vectura-Schätzung; Ist = Vectura-Ist-Versandkosten und Nachproduktion aus
 * Reklamationen. Material/Maschine und Lieferant sind in Stufe 5 noch Plan (Ist erst mit E9/E10 bzw. Lieferantenrechnung Stufe 7);
 * `actualShare` zeigt, wie viel der Kosten schon echtes Ist ist.
 */
final class CostingRules
{
    public const PART_PRODUCTION = 'production';
    public const PART_SUPPLIER = 'supplier';
    public const PART_SHIPPING = 'shipping';
    public const PART_REWORK = 'rework';

    public const KIND_PLAN = 'plan';
    public const KIND_ACTUAL = 'actual';
    public const KIND_ESTIMATE = 'estimate';
    public const KIND_NONE = 'none';

    public const RATE_UNITS = ['hour', 'sqm', 'piece'];

    /** Plan-Gruppen aus Mensuras `breakdown.purchase.lines` (Umgebung/Mensura 13.12.); eine Maschine gibt es im Plan nicht. */
    public const PLAN_GROUPS = ['material', 'finishing', 'setup', 'other'];

    public const LABELS = [
        self::PART_PRODUCTION => ['Material und Fertigung', 'Material and production'],
        self::PART_SUPPLIER => ['Lieferant', 'Supplier'],
        self::PART_SHIPPING => ['Versand', 'Shipping'],
        self::PART_REWORK => ['Nachproduktion', 'Rework'],
    ];

    /**
     * Eine Bestellung rechnen.
     *
     * @param list<array{lineItemId: string, label: ?string, quantity: int, saleNet: float, planCost: ?float, planGroups?: ?array<string, ?float>, supplier: bool, reworkQuantity?: int}> $lines
     * @param array{estimate: ?float, actual: ?float}|null $shipping Vectura (netto) oder null ohne Daten
     *
     * @return array<string, mixed>
     */
    public static function order(array $lines, float $shippingSaleNet, ?array $shipping, string $lang = 'de'): array
    {
        $saleLines = 0.0;
        $production = 0.0;
        $supplier = 0.0;
        $rework = 0.0;
        $missingPlan = 0;
        $planGroups = null;
        $lineResults = [];
        foreach ($lines as $line) {
            $saleLines += $line['saleNet'];
            $plan = $line['planCost'];
            $quantity = max(0, $line['quantity']);
            $reworkQty = max(0, (int) ($line['reworkQuantity'] ?? 0));
            $lineRework = $plan !== null && $quantity > 0 ? round($plan * $reworkQty / $quantity, 2) : 0.0;
            if ($plan === null) {
                ++$missingPlan;
            } elseif ($line['supplier']) {
                $supplier += $plan;
            } else {
                $production += $plan;
            }
            $rework += $lineRework;
            $groups = $plan !== null ? ($line['planGroups'] ?? null) : null;
            if (\is_array($groups)) {
                $planGroups ??= array_fill_keys(self::PLAN_GROUPS, 0.0);
                foreach (self::PLAN_GROUPS as $group) {
                    $planGroups[$group] = round($planGroups[$group] + (float) ($groups[$group] ?? 0.0), 2);
                }
            }
            $lineResults[] = [
                'lineItemId' => $line['lineItemId'], 'label' => $line['label'], 'quantity' => $quantity, 'sale' => round($line['saleNet'], 2),
                'planCost' => $plan !== null ? round($plan, 2) : null, 'supplier' => $line['supplier'], 'reworkQuantity' => $reworkQty,
                'rework' => $lineRework, 'planGroups' => $groups,
                'planMargin' => $plan !== null ? round($line['saleNet'] - $plan, 2) : null,
                'actualMargin' => $plan !== null ? round($line['saleNet'] - $plan - $lineRework, 2) : null,
            ];
        }

        $shipEstimate = $shipping['estimate'] ?? null;
        $shipActual = $shipping['actual'] ?? null;
        $shipKind = $shipActual !== null ? self::KIND_ACTUAL : ($shipEstimate !== null ? self::KIND_ESTIMATE : self::KIND_NONE);

        $parts = [
            self::part(self::PART_PRODUCTION, $production, $production, self::KIND_PLAN, $lang),
            self::part(self::PART_SUPPLIER, $supplier, $supplier, self::KIND_PLAN, $lang),
            self::part(self::PART_SHIPPING, $shipEstimate, $shipActual ?? $shipEstimate, $shipKind, $lang),
            self::part(self::PART_REWORK, 0.0, $rework, self::KIND_ACTUAL, $lang),
        ];

        return self::totals($saleLines + $shippingSaleNet, $parts) + ['parts' => $parts, 'planGroups' => $planGroups, 'lines' => $lineResults, 'missingPlan' => $missingPlan];
    }

    /**
     * Plan-EK einer Position nach Gruppen: Material = Zeile `material`; Veredelung/Optionen = `piece` × Menge − Material (nur wenn
     * `components.items` nicht leer, sonst null); Rüsten = `setup`; Rest = Summe − die drei (Staffel, Prozente, Mindestpreis).
     * So ergeben die Gruppen immer genau `purchase_total`.
     *
     * @param list<array<string, mixed>> $lines
     *
     * @return array<string, ?float>|null null ohne Zeile `material`
     */
    public static function planGroups(array $lines, float $total, int $quantity): ?array
    {
        $byKey = [];
        foreach ($lines as $line) {
            if (\is_array($line) && isset($line['key'])) {
                $byKey[(string) $line['key']] = $line;
            }
        }
        if (!isset($byKey['material']['amount']) || !is_numeric($byKey['material']['amount'])) {
            return null;
        }
        $material = (float) $byKey['material']['amount'];
        $setup = is_numeric($byKey['setup']['amount'] ?? null) ? (float) $byKey['setup']['amount'] : 0.0;
        $finishing = null;
        $items = $byKey['components']['items'] ?? [];
        if (\is_array($items) && $items !== [] && is_numeric($byKey['piece']['amount'] ?? null)) {
            $finishing = round(max(0.0, (float) $byKey['piece']['amount'] * max(1, $quantity) - $material), 2);
        }

        return [
            'material' => round($material, 2),
            'finishing' => $finishing,
            'setup' => round($setup, 2),
            'other' => round($total - $material - ($finishing ?? 0.0) - $setup, 2),
        ];
    }

    /**
     * Summen aus Verkauf und Kostenteilen.
     *
     * @param list<array{plan: ?float, actual: ?float, actualKind: string}> $parts
     *
     * @return array{sale: float, planCost: float, actualCost: float, planMargin: float, actualMargin: float, deviation: float, actualShare: ?float}
     */
    public static function totals(float $sale, array $parts): array
    {
        $plan = 0.0;
        $actual = 0.0;
        $real = 0.0;
        foreach ($parts as $part) {
            $plan += (float) ($part['plan'] ?? 0.0);
            $actual += (float) ($part['actual'] ?? 0.0);
            if ($part['actualKind'] === self::KIND_ACTUAL) {
                $real += (float) ($part['actual'] ?? 0.0);
            }
        }

        return [
            'sale' => round($sale, 2),
            'planCost' => round($plan, 2),
            'actualCost' => round($actual, 2),
            'planMargin' => round($sale - $plan, 2),
            'actualMargin' => round($sale - $actual, 2),
            'deviation' => round($actual - $plan, 2),
            'actualShare' => $actual > 0.0 ? round($real / $actual, 4) : null,
        ];
    }

    /**
     * Bestellungen nach Kunde, Artikel oder Material zusammenfassen (Zeilen mit `key`, `label`, `sale`, `planCost`, `actualCost`).
     *
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array<string, mixed>> größte negative Abweichung des Ertrags zuerst
     */
    public static function group(array $rows): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $key = (string) $row['key'];
            $groups[$key] ??= ['key' => $key, 'label' => $row['label'], 'count' => 0, 'sale' => 0.0, 'planCost' => 0.0, 'actualCost' => 0.0];
            ++$groups[$key]['count'];
            $groups[$key]['sale'] += (float) $row['sale'];
            $groups[$key]['planCost'] += (float) $row['planCost'];
            $groups[$key]['actualCost'] += (float) $row['actualCost'];
        }
        $result = [];
        foreach ($groups as $group) {
            $result[] = [
                'key' => $group['key'], 'label' => $group['label'], 'count' => $group['count'],
                'sale' => round($group['sale'], 2), 'planCost' => round($group['planCost'], 2), 'actualCost' => round($group['actualCost'], 2),
                'planMargin' => round($group['sale'] - $group['planCost'], 2), 'actualMargin' => round($group['sale'] - $group['actualCost'], 2),
                'deviation' => round($group['actualCost'] - $group['planCost'], 2),
            ];
        }
        usort($result, static fn (array $a, array $b): int => [$b['deviation'], $a['label']] <=> [$a['deviation'], $b['label']]);

        return $result;
    }

    /**
     * Kostensatz je Station prüfen (§11.5, nur vorbereitet): `{amount ≥ 0, unit hour|sqm|piece, validFrom JJJJ-MM-TT|null}`;
     * leer → null (Satz entfernen).
     */
    public static function costRate(mixed $value): ?array
    {
        if ($value === null || $value === '' || $value === []) {
            return null;
        }
        if (!\is_array($value)) {
            throw new \DomainException('Der Kostensatz ist ungültig.');
        }
        if (($value['amount'] ?? null) === null || $value['amount'] === '') {
            return null;
        }
        $amount = str_replace(',', '.', (string) $value['amount']);
        if (!is_numeric($amount) || (float) $amount < 0 || (float) $amount > 1000000) {
            throw new \DomainException('Bitte einen Kostensatz ab 0 € angeben.');
        }
        $unit = (string) ($value['unit'] ?? '');
        if (!\in_array($unit, self::RATE_UNITS, true)) {
            throw new \DomainException('Bitte die Einheit des Kostensatzes wählen (Stunde, m² oder Stück).');
        }
        $validFrom = $value['validFrom'] ?? null;
        if ($validFrom !== null && $validFrom !== '') {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $validFrom);
            if ($date === false || $date->format('Y-m-d') !== (string) $validFrom) {
                throw new \DomainException('„Gültig ab“ bitte als Datum angeben.');
            }
        } else {
            $validFrom = null;
        }

        return ['amount' => round((float) $amount, 4), 'unit' => $unit, 'validFrom' => $validFrom];
    }

    /** @return array{key: string, label: string, plan: ?float, actual: ?float, actualKind: string} */
    private static function part(string $key, ?float $plan, ?float $actual, string $kind, string $lang): array
    {
        return [
            'key' => $key,
            'label' => self::LABELS[$key][$lang === 'en' ? 1 : 0],
            'plan' => $plan !== null ? round($plan, 2) : null,
            'actual' => $actual !== null ? round($actual, 2) : null,
            'actualKind' => $kind,
        ];
    }
}
