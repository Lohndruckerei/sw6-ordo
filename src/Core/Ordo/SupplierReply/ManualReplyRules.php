<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\SupplierReply;

/**
 * Testtag B18 (Vertrag 1.38, 5.22): Eingabe „Antwort erfassen“ aus der Akte prüfen und in die Eingabe des LieferLotse-Dienstes
 * `ManualSupplierReply::record` übersetzen. Reine Regeln, ohne Datenbank.
 */
final class ManualReplyRules
{
    public const KINDS = ['confirmation', 'delivery_date', 'shipment', 'problem'];

    /** Testlieferant (Sandbox) und seine Sendungsnummern (G-10, V-6). */
    public const SANDBOX_SUPPLIER_NUMBER = 'SANDBOX';
    public const SANDBOX_TRACKING_PREFIX = 'TEST-';

    /**
     * @param array<string, mixed>                                                   $body           Anfrage aus der Akte
     * @param array{supplierOrderNumber: string, orderNumber: string, supplierNumber?: ?string} $order Lieferantenbestellung
     * @param array<string, array{positionReference: ?string, productNumber: ?string}> $lineItems      erlaubte Positionen (lineItemId => Angaben)
     *
     * @return array{kind: string, input: array<string, mixed>}
     */
    public static function input(array $body, array $order, array $lineItems): array
    {
        $kind = \is_string($body['kind'] ?? null) ? $body['kind'] : '';
        if (!\in_array($kind, self::KINDS, true)) {
            throw new \InvalidArgumentException('Unbekannte Art der Antwort.');
        }
        $input = ['supplierOrderNumber' => $order['supplierOrderNumber'], 'orderNumber' => $order['orderNumber']];
        foreach (['reference', 'note', 'carrier', 'errorText'] as $field) {
            $value = trim((string) (\is_scalar($body[$field] ?? null) ? $body[$field] : ''));
            if ($value !== '') {
                $input[$field] = mb_substr($value, 0, $field === 'note' || $field === 'errorText' ? 2000 : 128);
            }
        }
        $date = \is_string($body['deliveryDate'] ?? null) ? substr($body['deliveryDate'], 0, 10) : '';
        if ($date !== '') {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                throw new \InvalidArgumentException('Der Termin muss ein Datum sein.');
            }
            $input['deliveryDate'] = $date;
        }
        $codes = self::codes($body['trackingCodes'] ?? null);
        if ($codes !== []) {
            $input['trackingCodes'] = $codes;
        }
        $positions = [];
        foreach (\is_array($body['positions'] ?? null) ? $body['positions'] : [] as $row) {
            $lineItemId = \is_array($row) && \is_string($row['lineItemId'] ?? null) ? strtolower($row['lineItemId']) : '';
            $quantity = \is_array($row) && is_numeric($row['quantity'] ?? null) ? (int) $row['quantity'] : 0;
            if ($quantity <= 0) {
                continue;
            }
            if (!isset($lineItems[$lineItemId]) || ($lineItems[$lineItemId]['positionReference'] ?? null) === null) {
                throw new \InvalidArgumentException('Die Position gehört nicht zu dieser Lieferantenbestellung.');
            }
            $position = ['positionReference' => $lineItems[$lineItemId]['positionReference'], 'quantity' => $quantity];
            if (($lineItems[$lineItemId]['productNumber'] ?? null) !== null) {
                $position['productNumber'] = $lineItems[$lineItemId]['productNumber'];
            }
            $rowCodes = self::codes($row['trackingCodes'] ?? null);
            if ($rowCodes !== []) {
                $position['trackingCodes'] = $rowCodes;
            }
            $positions[] = $position;
        }
        if ($positions !== []) {
            $input['positions'] = $positions;
        }
        if ($kind === 'problem' && !isset($input['errorText'])) {
            throw new \InvalidArgumentException('Bitte die Rückfrage des Lieferanten eintragen.');
        }
        // G-10 (Gesamttest 21.12., Vertrag 1.42): ohne Paketdienst gibt es für den Kunden keinen Verfolgungslink
        if ($kind === 'shipment' && !isset($input['carrier'])) {
            throw new \InvalidArgumentException('Bitte den Paketdienst angeben, z. B. „DHL“ oder „UPS“. Ohne ihn bekommt der Kunde keinen Link zur Sendungsverfolgung.');
        }
        // V-6 (Volltest 2, 21.12.): Beim Testlieferanten keine echte Sendungsnummer, sonst bekommt der Kunde „komplett versandt“ mit ihr
        if ($kind === 'shipment' && ($order['supplierNumber'] ?? null) === self::SANDBOX_SUPPLIER_NUMBER) {
            $wrong = array_values(array_filter(
                array_merge($input['trackingCodes'] ?? [], ...array_map(static fn (array $p): array => $p['trackingCodes'] ?? [], $positions)),
                static fn (string $code): bool => !str_starts_with($code, self::SANDBOX_TRACKING_PREFIX),
            ));
            if ($wrong !== []) {
                throw new \InvalidArgumentException(\sprintf('Testlieferant (Sandbox): Sendungsnummern müssen mit „%s“ beginnen, z. B. „TEST-SBX-1“. Nicht erlaubt: %s',
                    self::SANDBOX_TRACKING_PREFIX, implode(', ', array_unique($wrong))));
            }
        }
        if ($kind === 'delivery_date' && !isset($input['deliveryDate'])) {
            throw new \InvalidArgumentException('Bitte den Termin eintragen.');
        }

        return ['kind' => $kind, 'input' => $input];
    }

    /** @return list<string> Sendungsnummern aus Liste oder Text (Komma, Leerzeichen, Zeilen) */
    public static function codes(mixed $value): array
    {
        $parts = \is_array($value) ? $value : preg_split('/[\s,;]+/', \is_string($value) ? $value : '');
        $codes = [];
        foreach ($parts ?: [] as $part) {
            $part = \is_scalar($part) ? trim((string) $part) : '';
            if ($part !== '' && !\in_array($part, $codes, true)) {
                $codes[] = mb_substr($part, 0, 64);
            }
        }

        return $codes;
    }
}
