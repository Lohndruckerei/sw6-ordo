<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

/**
 * Kundensicht des Auftragsstands (KONZEPT E9, Vertrag docs/contract 0.1/0.2): interne Positionsstatus → Kundenstufe,
 * Aktion und Sendungen, ab 0.2 der letzte kundensichtbare Stand (`customerStage`, KONZEPT E25). Nur die Regel, ohne Datenbank (die Daten lädt CustomerProgressLoader).
 *
 * Enthält nie interne Daten: Lieferant, Ziel, Zuteilung, Sperrgrund, EK/Marge, Mitarbeiter, Protokoll.
 */
final class CustomerProgress
{
    public const PROCESSING = 'processing';
    public const QUESTION = 'question';
    public const ARTWORK_MISSING = 'artwork_missing';
    public const IN_REVIEW = 'in_review';
    public const APPROVAL_NEEDED = 'approval_needed';
    public const PAYMENT_OPEN = 'payment_open';
    public const IN_PRODUCTION = 'in_production';
    public const SHIPPED = 'shipped';
    public const DELIVERED = 'delivered';
    public const CANCELLED = 'cancelled';

    /** interner Status => [Kundenstufe, reason] (Tabelle „Kundenstufen“ im Vertrag). */
    public const STAGES = [
        PositionState::NEW => [self::PROCESSING, null],
        PositionState::ON_HOLD => [self::PROCESSING, null],
        PositionState::AWAITING_INFO => [self::QUESTION, null],
        PositionState::AWAITING_ARTWORK => [self::ARTWORK_MISSING, 'missing'],
        PositionState::ARTWORK_REJECTED => [self::ARTWORK_MISSING, 'rejected'],
        PositionState::ARTWORK_CHECK => [self::IN_REVIEW, null],
        PositionState::AWAITING_APPROVAL => [self::APPROVAL_NEEDED, null],
        PositionState::AWAITING_PAYMENT => [self::PAYMENT_OPEN, null],
        PositionState::RELEASED => [self::IN_PRODUCTION, null],
        PositionState::SUPPLIER_ORDERED => [self::IN_PRODUCTION, null],
        PositionState::IN_PRODUCTION => [self::IN_PRODUCTION, null],
        PositionState::READY_TO_SHIP => [self::IN_PRODUCTION, null],
        PositionState::SHIPPED => [self::SHIPPED, null],
        PositionState::DELIVERED => [self::DELIVERED, null],
        PositionState::CANCELLED => [self::CANCELLED, null],
    ];

    /** Kundenstufe => Aktion des Kunden. Diese Stufen zählen in `actionRequired` und sind `blocking`. */
    public const ACTIONS = [
        self::QUESTION => 'none',
        self::ARTWORK_MISSING => 'upload',
        self::APPROVAL_NEEDED => 'approve',
        self::PAYMENT_OPEN => 'pay',
    ];

    /** Store-API 0.3 (Volltest 3 W-6): `reason` bei shipped/delivered, wenn die Ware abgeholt wurde (Stand „Abholbereit“ vorher). */
    public const REASON_PICKUP = 'pickup';

    /** Stufen mit Sendungen. */
    public const WITH_TRACKING = [self::SHIPPED, self::DELIVERED];

    private function __construct()
    {
    }

    /**
     * @return array{0: string, 1: ?string} Kundenstufe und reason; unbekannte Status wie „In Bearbeitung“
     */
    public static function stage(?string $state): array
    {
        return self::STAGES[$state] ?? [self::PROCESSING, null];
    }

    /**
     * Auftragsstand einer Bestellung (Schema order-progress.schema.json).
     *
     * @param list<array{lineItemId: string, label: string, quantity: int, state: string, changedAt: string, customerStage?: ?array<string, mixed>, pickup?: bool}> $positions
     *        in der Reihenfolge der Bestellung; `changedAt` als ATOM-Zeitpunkt; `customerStage` siehe customerStage();
     *        `pickup` (0.3): die Position lag zur Abholung bereit → bei shipped/delivered `reason: pickup` („Abgeholt“)
     * @param array<string, list<array{code: string, carrier: ?string, url: ?string}>> $tracking Bestellpositions-ID => Sendungen
     * @param array<string, string> $actionUrls Bestellpositions-ID => Adresse der Aktion (Proba, Zahlungsanbieter), sonst null
     *
     * @return array<string, mixed>
     */
    public static function build(string $orderId, string $orderNumber, bool $tracked, array $positions, array $tracking = [], array $actionUrls = []): array
    {
        if (!$tracked) {
            $positions = [];
        }

        $result = [];
        $actionRequired = 0;
        foreach ($positions as $position) {
            [$stage, $reason] = self::stage($position['state']);
            if (($position['pickup'] ?? false) === true && \in_array($stage, self::WITH_TRACKING, true)) {
                $reason = self::REASON_PICKUP;
            }
            $blocking = \array_key_exists($stage, self::ACTIONS);
            $actionRequired += $blocking ? 1 : 0;
            $action = self::ACTIONS[$stage] ?? 'none';
            $url = $action !== 'none' ? self::httpUrl($actionUrls[$position['lineItemId']] ?? null) : null;

            $result[] = [
                'lineItemId' => $position['lineItemId'],
                'label' => $position['label'],
                'quantity' => max(1, $position['quantity']),
                'stage' => $stage,
                'reason' => $reason,
                'blocking' => $blocking,
                'action' => ['type' => $action, 'url' => $url],
                'tracking' => \in_array($stage, self::WITH_TRACKING, true) ? array_values($tracking[$position['lineItemId']] ?? []) : [],
                'changedAt' => $position['changedAt'],
                'customerStage' => self::customerStage($position['customerStage'] ?? null),
            ];
        }

        return [
            'orderId' => $orderId,
            'orderNumber' => $orderNumber,
            'tracked' => $tracked,
            'actionRequired' => $actionRequired,
            'positions' => $result,
        ];
    }

    /**
     * Kundensichtbarer Stand (Store-API 0.2): nur Stände mit Sichtbarkeit `customer`, sonst null.
     *
     * @param array<string, mixed>|null $stage `{technicalName, area, name, customerText|text, visibility, setAt|since}`
     *
     * @return array{technicalName: string, area: string, name: string, text: ?string, since: string}|null
     */
    public static function customerStage(?array $stage): ?array
    {
        if ($stage === null || ($stage['visibility'] ?? StageCatalog::CUSTOMER) !== StageCatalog::CUSTOMER) {
            return null;
        }
        $since = $stage['since'] ?? $stage['setAt'] ?? null;
        if (!\is_string($since) || !StageCatalog::isArea($stage['area'] ?? null)) {
            return null;
        }
        $text = $stage['text'] ?? $stage['customerText'] ?? null;

        return [
            'technicalName' => (string) $stage['technicalName'],
            'area' => (string) $stage['area'],
            'name' => (string) $stage['name'],
            'text' => \is_string($text) && trim($text) !== '' ? $text : null,
            'since' => $since,
        ];
    }

    /**
     * Sendung aus einem Tracking-Code der Lieferung und der Versandart (bis Fahrplan-Schritt 9).
     * Die Tracking-URL der Versandart enthält `%s` als Platzhalter für den Code (Shopware-Standard).
     *
     * @return array{code: string, carrier: ?string, url: ?string}
     */
    public static function parcel(string $code, ?string $carrier, ?string $trackingUrl): array
    {
        $url = null;
        if ($trackingUrl !== null && str_contains($trackingUrl, '%s')) {
            $url = self::httpUrl(str_replace('%s', rawurlencode($code), trim($trackingUrl)));
        }

        return ['code' => $code, 'carrier' => $carrier !== null && trim($carrier) !== '' ? trim($carrier) : null, 'url' => $url];
    }

    /** Nur absolute http(s)-Adressen, sonst null. */
    private static function httpUrl(?string $url): ?string
    {
        if ($url === null || !preg_match('#^https?://#i', $url) || filter_var($url, \FILTER_VALIDATE_URL) === false) {
            return null;
        }

        return $url;
    }
}
