<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

/**
 * Statuskatalog (KONZEPT E25, Vertrag admin-api.md 5.2): Bereiche, Sichtbarkeit und die Vorbelegung bei der Installation.
 * Nur Daten, ohne Datenbank – die Migration schreibt sie, nur wenn `ld_ordo_stage` leer ist; danach pflegt der Betrieb.
 */
final class StageCatalog
{
    public const AREA_ORDER = 'order';
    public const AREA_PREPRESS = 'prepress';
    public const AREA_PRODUCTION = 'production';
    public const AREA_SHIPPING = 'shipping';
    public const AREA_DONE = 'done';

    /** Bereiche in der Reihenfolge der Stand-Leiste. */
    public const AREAS = [self::AREA_ORDER, self::AREA_PREPRESS, self::AREA_PRODUCTION, self::AREA_SHIPPING, self::AREA_DONE];

    public const CUSTOMER = 'customer';
    public const INTERNAL = 'internal';
    public const VISIBILITIES = [self::CUSTOMER, self::INTERNAL];

    public const TECHNICAL_NAME = '/^[a-z0-9_.-]{1,64}$/';

    /** Semantische Farben (keine Hex-Werte); die Farben ordnet das Admin-Design bzw. das Theme zu. */
    public const COLOR_KEYS = ['neutral', 'info', 'progress', 'success', 'warning', 'danger'];
    public const COLOR_DEFAULT = 'neutral';

    /**
     * Vorbelegung: technicalName => [Bereich, Sichtbarkeit, Name de, Name en, Kundentext de, Kundentext en, Icon, colorKey].
     * Reihenfolge innerhalb des Bereichs = Reihenfolge hier.
     *
     * @var array<string, array{0: string, 1: string, 2: string, 3: string, 4: ?string, 5: ?string, 6: ?string, 7: string}>
     */
    public const STAGES = [
        'order_received' => [self::AREA_ORDER, self::CUSTOMER, 'Eingang Ihrer Bestellung', 'Order received',
            'Wir haben Ihre Bestellung erhalten.', 'We have received your order.', 'regular-shopping-bag', 'info'],
        'order_awaiting_payment' => [self::AREA_ORDER, self::CUSTOMER, 'Wartet auf Zahlung', 'Awaiting payment',
            'Wir warten auf Ihre Zahlung.', 'We are waiting for your payment.', 'regular-clock', 'warning'],
        'payment_received' => [self::AREA_ORDER, self::CUSTOMER, 'Zahlung eingegangen', 'Payment received',
            'Ihre Zahlung ist bei uns eingegangen.', 'We have received your payment.', 'regular-money-bill', 'success'],
        'order_review' => [self::AREA_ORDER, self::CUSTOMER, 'Prüfung Ihrer Bestellung', 'Reviewing your order',
            'Wir prüfen Ihre Bestellung.', 'We are reviewing your order.', 'regular-search', 'info'],
        'order_question' => [self::AREA_ORDER, self::CUSTOMER, 'Rückfrage', 'Query',
            'Wir haben eine Rückfrage zu Ihrer Bestellung und melden uns bei Ihnen.', 'We have a question about your order and will contact you.', 'regular-question-circle', 'warning'],
        'order_clarification' => [self::AREA_ORDER, self::CUSTOMER, 'In Klärung', 'Being clarified',
            'Wir klären noch Einzelheiten zu Ihrer Bestellung.', 'We are clarifying some details of your order.', 'regular-comments', 'warning'],
        'order_reorder' => [self::AREA_ORDER, self::CUSTOMER, 'Nachbestellung', 'Reorder',
            'Ihre Nachbestellung ist bei uns eingegangen.', 'We have received your reorder.', 'regular-redo', 'info'],

        'prepress_received' => [self::AREA_PREPRESS, self::CUSTOMER, 'Eingang Druckvorstufe', 'Received in prepress',
            'Ihre Druckdaten sind in der Druckvorstufe eingegangen.', 'Your print files have arrived in prepress.', 'regular-file', 'info'],
        'prepress_check' => [self::AREA_PREPRESS, self::CUSTOMER, 'Prüfung', 'Checking files',
            'Wir prüfen Ihre Druckdaten.', 'We are checking your print files.', 'regular-search', 'info'],
        'prepress_manual_review' => [self::AREA_PREPRESS, self::INTERNAL, 'Manuelle Prüfung', 'Manual review',
            null, null, 'regular-eye', 'neutral'],
        'prepress_approval' => [self::AREA_PREPRESS, self::CUSTOMER, 'Druckfreigabe', 'Print approval',
            'Bitte geben Sie den Korrekturabzug frei.', 'Please approve the proof.', 'regular-check-square', 'warning'],
        'prepress_approved' => [self::AREA_PREPRESS, self::CUSTOMER, 'Druckdaten freigegeben', 'Print files approved',
            'Ihre Druckdaten sind freigegeben. Wir bereiten die Produktion vor.', 'Your print files are approved. We are preparing production.', 'regular-check-circle', 'success'],
        'prepress_awaiting_data' => [self::AREA_PREPRESS, self::CUSTOMER, 'Warten auf neue Daten', 'Waiting for new files',
            'Ihre Druckdaten sind leider nicht druckfähig. Bitte laden Sie neue Daten hoch.', 'Unfortunately your print files cannot be printed. Please upload new files.', 'regular-upload', 'warning'],
        'prepress_error' => [self::AREA_PREPRESS, self::CUSTOMER, 'Fehler', 'Error in files',
            'Bei Ihren Druckdaten ist ein Fehler aufgefallen. Wir melden uns bei Ihnen.', 'We found an error in your print files and will contact you.', 'regular-exclamation-triangle', 'danger'],
        'prepress_question' => [self::AREA_PREPRESS, self::CUSTOMER, 'Rückfrage', 'Query',
            'Wir haben eine Rückfrage zu Ihren Druckdaten.', 'We have a question about your print files.', 'regular-question-circle', 'warning'],
        'prepress_clarification' => [self::AREA_PREPRESS, self::CUSTOMER, 'In Klärung', 'Being clarified',
            'Wir klären Ihre Druckdaten.', 'We are clarifying your print files.', 'regular-comments', 'warning'],

        'production' => [self::AREA_PRODUCTION, self::CUSTOMER, 'Produktion', 'Production',
            'Ihr Auftrag ist in der Produktion.', 'Your order is in production.', 'regular-cog', 'progress'],
        'production_rip' => [self::AREA_PRODUCTION, self::CUSTOMER, 'Rastern/Vorstufe', 'RIP / pre-press',
            'Ihre Daten werden für den Druck aufbereitet.', 'Your files are being prepared for printing.', 'regular-layer-group', 'progress'],
        'production_printing' => [self::AREA_PRODUCTION, self::CUSTOMER, 'Im Druck', 'Printing',
            'Ihr Auftrag wird gedruckt.', 'Your order is being printed.', 'regular-printer', 'progress'],
        'production_laminating' => [self::AREA_PRODUCTION, self::CUSTOMER, 'Laminieren', 'Laminating',
            'Ihr Druck wird laminiert.', 'Your print is being laminated.', 'regular-layer-group', 'progress'],
        'production_cutting' => [self::AREA_PRODUCTION, self::CUSTOMER, 'Zuschnitt', 'Cutting',
            'Ihr Druck wird zugeschnitten.', 'Your print is being cut.', 'regular-crop', 'progress'],
        'production_weeding' => [self::AREA_PRODUCTION, self::INTERNAL, 'Wird entgittert', 'Weeding',
            null, null, 'regular-minus-square', 'neutral'],
        'production_application_tape' => [self::AREA_PRODUCTION, self::INTERNAL, 'Übertragungspapier wird aufgebracht', 'Application tape',
            null, null, 'regular-copy', 'neutral'],
        'production_sorting' => [self::AREA_PRODUCTION, self::INTERNAL, 'Wird sortiert', 'Sorting',
            null, null, 'regular-sort', 'neutral'],

        'shipping_packing' => [self::AREA_SHIPPING, self::INTERNAL, 'Verpackung', 'Packing',
            null, null, 'regular-box', 'neutral'],
        'shipping_collect_waiting' => [self::AREA_SHIPPING, self::INTERNAL, 'Wartet auf andere Positionen', 'Waiting for other items',
            null, null, 'regular-hourglass', 'neutral'],
        'shipping_handover' => [self::AREA_SHIPPING, self::CUSTOMER, 'Übergabe an Versand', 'Handed over for shipping',
            'Ihr Auftrag ist fertig und geht in den Versand.', 'Your order is finished and is being handed over for shipping.', 'regular-dolly', 'progress'],
        'shipping_pickup_ready' => [self::AREA_SHIPPING, self::CUSTOMER, 'Abholbereit', 'Ready for pickup',
            'Ihre Ware liegt zur Abholung bereit.', 'Your goods are ready for pickup.', 'regular-storefront', 'success'],
        'shipping_partially_shipped' => [self::AREA_SHIPPING, self::CUSTOMER, 'Teilweise versendet', 'Partially shipped',
            'Ein Teil Ihrer Ware ist schon unterwegs, der Rest folgt.', 'Part of your goods is already on its way, the rest will follow.', 'regular-truck', 'progress'],
        'shipping_shipped' => [self::AREA_SHIPPING, self::CUSTOMER, 'Komplett versendet', 'Fully shipped',
            'Ihre Ware ist unterwegs.', 'Your goods are on their way.', 'regular-truck', 'success'],

        'done' => [self::AREA_DONE, self::CUSTOMER, 'Abgeschlossen', 'Completed',
            'Ihr Auftrag ist abgeschlossen.', 'Your order is completed.', 'regular-check-circle', 'success'],
    ];

    /**
     * Opus-Stände nach dem Zuschnitt (2026-12-04, nur intern), für bestehende Kataloge per Migration 1795001000:
     * technicalName => `matchKey` bei `opus.step.started`.
     *
     * @var array<string, string>
     */
    public const OPUS_FINISHING = [
        'production_weeding' => 'weeding_started',
        'production_application_tape' => 'application_tape_started',
        'production_sorting' => 'sorting_started',
    ];

    /**
     * Opus-Vertrag 0.12 Sammelversand (2026-12-05), für bestehende Kataloge per Migration 1795001500:
     * technicalName => [Auslöser, matchKey (null = jeder), nach welchem Stand einsortieren (erster vorhandener)].
     * „Wartet auf andere Positionen“ ist nur intern (der Kunde sieht weiter den Stand davor), „Abholbereit“ sieht der Kunde.
     *
     * @var array<string, array{0: string, 1: ?string, 2: list<string>}>
     */
    public const OPUS_SHIPPING = [
        'shipping_collect_waiting' => ['opus.step.collect_waiting', null, ['shipping_packing']],
        'shipping_pickup_ready' => ['opus.shipment.pickup_ready', null, ['shipping_handover', 'shipping_packing']],
    ];

    /**
     * Ab 1.19 (Generalprobe 260163): „Druckdaten freigegeben“ für bestehende Kataloge per Migration 1795002600, direkt nach
     * dieser Stelle; der Auslöser [`approved`] wird nur umgehängt, wenn er noch auf `prepress_approval` zeigt.
     */
    public const APPROVED_STAGE = 'prepress_approved';
    public const APPROVED_AFTER = 'prepress_approval';

    /**
     * Schlüssel zu `ld_vectura.shipment.shipped`, den Ordo je Position setzt, solange die gemeldete Summe unter der Menge
     * liegt (KONZEPT E34, InternalShipmentService) – Vectura kennt ihn nicht.
     */
    public const KEY_PARTIAL = 'partial';

    /**
     * Teilversand (Vertrag 1.5, KONZEPT E34) für bestehende Kataloge (Migration 1795001600), Aufbau wie OPUS_SHIPPING.
     *
     * @var array<string, array{0: string, 1: ?string, 2: list<string>}>
     */
    public const PARTIAL_SHIPPING = [
        'shipping_partially_shipped' => ['ld_vectura.shipment.shipped', self::KEY_PARTIAL, ['shipping_pickup_ready', 'shipping_handover', 'shipping_packing']],
    ];

    /**
     * Zahlungstor E30 (admin-api.md 1.1, 5.3): Stand „Wartet auf Zahlung“ für bestehende Kataloge per Migration 1795001200,
     * Auslöser `ordo.position.state_changed` [`awaiting_payment`].
     */
    public const AWAITING_PAYMENT_STAGE = 'order_awaiting_payment';

    /**
     * Vorbelegte Auslöser: [eventName, matchKey|null, technicalName des Stands].
     * Bewusst ohne `opus.job.started` und `ordo.position.state_changed` [in_production]: beide kommen nach
     * `opus.step.started` und würden „Laminieren“ auf „Produktion“ zurücksetzen. Ohne `opus.step.blocked` [exchange]:
     * den Stand beim Datentausch setzt Proba (`exchange_requested`), nicht Opus (Opus-Vertrag 0.6 c). Ohne `ld_vectura.shipment.in_transit`,
     * `.delivered`, `.exception` und `.packed` (nicht in Vectura schema 1): der genaue Zustellstatus fließt nicht ein
     * (Entscheidung Vectura f1, 2026-12-03); der Betrieb kann sie selbst anlegen. „Verpackung“ kommt von der Opus-Station
     * Verpacken; `packing_started` ist ein Vorschlag und muss zu deren `statusOnStart` passen. Entgittern, Übertragungspapier
     * und Sortieren (Opus, ab 2026-12-04) sind nur intern: der Kunde sieht weiter „Zuschnitt“ (Entscheidung des Benutzers).
     *
     * @var list<array{0: string, 1: ?string, 2: string}>
     */
    public const TRIGGERS = [
        ['checkout.order.placed', null, 'order_received'],
        ['ordo.position.state_changed', PositionState::AWAITING_PAYMENT, 'order_awaiting_payment'],
        ['state_enter.order_transaction.state.paid', null, 'payment_received'],
        ['ld_partnerportal.reorder.placed', null, 'order_reorder'],

        ['proba.artwork.status_changed', 'in_work', 'prepress_received'],
        ['proba.artwork.status_changed', 'checking', 'prepress_check'],
        ['proba.artwork.status_changed', 'manual_review', 'prepress_manual_review'],
        ['proba.artwork.status_changed', 'awaiting_approval', 'prepress_approval'],
        ['proba.artwork.status_changed', 'approved', 'prepress_approved'],
        ['proba.artwork.status_changed', 'customer_action', 'prepress_awaiting_data'],
        ['proba.artwork.status_changed', 'question', 'prepress_question'],
        ['proba.artwork.status_changed', 'exchange_requested', 'prepress_clarification'],
        ['proba.artwork.status_changed', 'released', 'production'],
        ['opus.step.blocked', 'data_error', 'prepress_error'],

        ['opus.step.started', null, 'production'],
        ['opus.step.started', 'rip_started', 'production_rip'],
        ['opus.step.started', 'print_started', 'production_printing'],
        ['opus.step.started', 'lamination_started', 'production_laminating'],
        ['opus.step.started', 'cutting_started', 'production_cutting'],
        ['opus.step.started', 'weeding_started', 'production_weeding'],
        ['opus.step.started', 'application_tape_started', 'production_application_tape'],
        ['opus.step.started', 'sorting_started', 'production_sorting'],
        ['ordo.position.state_changed', PositionState::SUPPLIER_ORDERED, 'production'],

        ['opus.step.started', 'packing_started', 'shipping_packing'],
        ['opus.step.collect_waiting', null, 'shipping_collect_waiting'],
        ['opus.job.finished', null, 'shipping_handover'],
        ['opus.step.finished', 'shipping_ready', 'shipping_handover'],
        ['ordo.position.state_changed', PositionState::READY_TO_SHIP, 'shipping_handover'],
        ['opus.shipment.pickup_ready', null, 'shipping_pickup_ready'],
        ['ld_vectura.shipment.shipped', self::KEY_PARTIAL, 'shipping_partially_shipped'],
        ['ld_vectura.shipment.shipped', null, 'shipping_shipped'],
        ['ordo.position.state_changed', PositionState::SHIPPED, 'shipping_shipped'],

        ['ordo.position.state_changed', PositionState::DELIVERED, 'done'],
        ['ordo.order.completed', null, 'done'],
    ];

    private function __construct()
    {
    }

    public static function isArea(?string $area): bool
    {
        return \in_array($area, self::AREAS, true);
    }

    /** Stelle des Bereichs in der Stand-Leiste (0 = Bestellung), unbekannt → -1. */
    public static function areaIndex(?string $area): int
    {
        $index = array_search($area, self::AREAS, true);

        return \is_int($index) ? $index : -1;
    }

    public static function isColorKey(?string $key): bool
    {
        return \in_array($key, self::COLOR_KEYS, true);
    }

    public static function isTechnicalName(?string $name): bool
    {
        return \is_string($name) && preg_match(self::TECHNICAL_NAME, $name) === 1;
    }

    /**
     * Positionen für nachträglich ergänzte Stände: direkt nach `$after` (z. B. Zuschnitt), wenn die Plätze frei sind, sonst
     * nach dem letzten Stand des Bereichs (Schritt 10 wie die Vorbelegung). Andere Stände werden nie verschoben.
     *
     * @param list<int> $taken Positionen der Stände im Bereich
     *
     * @return list<int>
     */
    public static function insertPositions(?int $after, array $taken, int $count): array
    {
        if ($count <= 0) {
            return [];
        }
        $wanted = $after !== null ? range($after + 1, $after + $count) : [];
        if ($wanted !== [] && array_intersect($wanted, $taken) === []) {
            return $wanted;
        }
        $last = $taken === [] ? 0 : max($taken);

        return array_map(static fn (int $i): int => $last + 10 * $i, range(1, $count));
    }
}
