<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

/**
 * Reine Regeln der Aufgabenliste (Vertrag admin-api.md 5.1), ohne Shopware testbar: Arten, Bereiche, Schlüssel für
 * „höchstens eine offene Aufgabe“, wann eine Aufgabe aus dem Proba-Stand erledigt ist, Zurückstellen und Rechte.
 */
final class TaskRules
{
    public const STATUS_OPEN = 'open';
    public const STATUS_DONE = 'done';

    public const ARTWORK_MISSING = 'artwork_missing';
    public const APPROVAL_MISSING = 'approval_missing';
    public const TARGET_OPEN = 'target_open';
    public const SUPPLIER_ORDER_FAILED = 'supplier_order_failed';
    /**
     * Rückfrage oder Problem eines Lieferanten zu einer gesendeten Bestellung (LieferLotse-Antwort `error`, Vertrag 1.30, 5.1):
     * je Meldung eine Aufgabe (`dedupeKey` aus supplierQuestionKey), erledigt nur von Hand – eine spätere Bestätigung schließt sie nicht.
     */
    public const SUPPLIER_QUESTION = 'supplier_question';
    /** Versandmeldung eines Lieferanten nicht an Vectura übergeben (ShipmentException); je Auftrag + Lieferant. */
    public const SHIPMENT_HANDOVER_FAILED = 'shipment_handover_failed';
    /** „Zahlung klären“ nach der letzten Zahlungserinnerung (E32, admin-api.md 1.2, 5.4); je Auftrag. */
    public const PAYMENT_OPEN = 'payment_open';
    /** „Nummernkreis fast voll“ ab JJ9900 (umg-nummernkreis a, admin-api.md 1.9, 5.6); ohne Auftrag, einmal je Jahr. */
    public const NUMBER_RANGE_FULL = 'number_range_full';
    /** Reklamationen (Vertrag 1.10, 5.7.11): je Reklamation (`dedupeKey` `complaint:<complaintId>`), an der Akte. */
    public const COMPLAINT_REVIEW = 'complaint_review';
    public const COMPLAINT_SUPPLIER_ANSWER = 'complaint_supplier_answer';
    public const COMPLAINT_EXECUTE = 'complaint_execute';
    public const COMPLAINT_REFUND_OPEN = 'complaint_refund_open';
    /** Stationen Stufe 2 (Vertrag 1.22, 5.13.7): Problem gemeldet (an einen Arbeitsplatz bzw. Bereich), je Meldung. */
    public const PROBLEM = 'problem';
    /** „Zurück zum Kundenservice“ (Aktion `back` → `service`), je Position. */
    public const RETURNED = 'returned';
    /** „Verschieben“ auf Ebene Bestellung (Vertrag 1.52, 5.34.7): Bestellung als Aufgabe an den Ziel-Arbeitsplatz, je Verschiebung. */
    public const MOVED = 'moved';
    /** Wiedervorlage (E5), je Meldung; Bezug Akte, Position oder Angebot. */
    public const FOLLOW_UP = 'follow_up';
    /** Anfrage an die Datenprüfung (5.13.5), je Position höchstens eine offen; `sourceRef` = requestId. */
    public const ARTWORK_REQUEST = 'artwork_request';
    /** Datenprüfung hat die Anfrage abgelehnt (5.13.5), an die anfragende Stelle. */
    public const ARTWORK_REQUEST_DECLINED = 'artwork_request_declined';
    /** Lagerprüfung „Nicht da“ (5.13.8): nachbestellen oder beim Lieferanten bestellen. */
    public const STOCK_MISSING = 'stock_missing';
    /** Stationen Stufe 4 (Vertrag 1.24, 5.15): Nachweis zu lange unbestätigt (Buchhaltung), abgelehnt (Kundenservice). */
    public const PAYMENT_PROOF_OVERDUE = 'payment_proof_overdue';
    public const PAYMENT_PROOF_REJECTED = 'payment_proof_rejected';
    /** Übergabekorb Kundenservice → Buchhaltung (5.15.8). */
    public const ACCOUNTING_HANDOVER = 'accounting_handover';
    /** Teillieferung: Anfrage der Logistik, Versandkosten nicht nachgetragen (5.15.3). */
    public const PARTIAL_DELIVERY_REQUEST = 'partial_delivery_request';
    public const PARTIAL_DELIVERY_CHARGE = 'partial_delivery_charge';
    /** Rechnung am Ende nicht erzeugt (5.15.5). */
    public const INVOICE_FAILED = 'invoice_failed';
    /** Hinweis bei Mahnstand/Rechnungskauf-Sperre (5.15.11), keine Sperre. */
    public const CUSTOMER_DUNNING_HINT = 'customer_dunning_hint';
    /** Stationen Stufe 6 (Vertrag 1.26, 5.17.7): Kundenanfrage (`sourceRef` = Anfrage-ID), Nachberechnung, Retouren. */
    public const CUSTOMER_INQUIRY = 'customer_inquiry';
    public const CHARGE_MANUAL = 'charge_manual';
    public const DATA_SERVICE_SUGGESTED = 'data_service_suggested';
    public const RETURN_REVIEW = 'return_review';
    public const RETURN_LABEL = 'return_label';
    public const RETURN_DECIDE = 'return_decide';
    public const RETURN_REFUND_OPEN = 'return_refund_open';

    /**
     * B1 „Keine Sackgassen“ (Testtag 20.12., Vertrag 1.40): Position storniert, die beim Lieferanten noch bestellt ist (je Position);
     * Zustellproblem einer Sendung aus Vectura (je Sendung); Retoure mit Entscheidung „Ersatz“ (je Retoure).
     */
    public const SUPPLIER_CANCEL = 'supplier_cancel';
    public const SHIPMENT_PROBLEM = 'shipment_problem';
    public const RETURN_REPLACEMENT = 'return_replacement';

    /** Abweichung von der Bestellung (Vertrag 1.53, 5.35.3): Hinweis, Nachberechnung oder stillschweigend? `sourceRef` = Abweichung. */
    public const DEVIATION = 'deviation';

    /** Bereich Buchhaltung: erledigen dürfen Chef und wer eines dieser Pecunia-Rechte hat (ohne Pecunia: ld_ordo.editor). */
    public const ACCOUNTING_PRIVILEGES = ['ld_pecunia.payment', 'ld_pecunia.refund', 'ld_pecunia.dunning'];

    /** Art => zuständiger Bereich (wie AREAS im Arbeitsplatz). */
    public const AREAS = [
        self::ARTWORK_MISSING => 'service',
        self::APPROVAL_MISSING => 'service',
        self::TARGET_OPEN => 'service',
        self::SUPPLIER_ORDER_FAILED => 'service',
        self::SHIPMENT_HANDOVER_FAILED => 'service',
        self::PAYMENT_OPEN => 'service',
        self::NUMBER_RANGE_FULL => 'chef',
        self::COMPLAINT_REVIEW => 'service',
        self::COMPLAINT_SUPPLIER_ANSWER => 'service',
        self::COMPLAINT_EXECUTE => 'service',
        self::COMPLAINT_REFUND_OPEN => 'chef',
        self::PROBLEM => 'service',
        self::RETURNED => 'service',
        self::MOVED => 'service',
        self::FOLLOW_UP => 'service',
        self::ARTWORK_REQUEST => 'artwork',
        self::ARTWORK_REQUEST_DECLINED => 'service',
        self::STOCK_MISSING => 'service',
        self::PAYMENT_PROOF_OVERDUE => 'accounting',
        self::PAYMENT_PROOF_REJECTED => 'service',
        self::ACCOUNTING_HANDOVER => 'accounting',
        self::PARTIAL_DELIVERY_REQUEST => 'service',
        self::PARTIAL_DELIVERY_CHARGE => 'service',
        self::INVOICE_FAILED => 'service',
        self::CUSTOMER_DUNNING_HINT => 'service',
        self::CUSTOMER_INQUIRY => 'service',
        self::CHARGE_MANUAL => 'service',
        self::DATA_SERVICE_SUGGESTED => 'service',
        self::RETURN_REVIEW => 'service',
        self::RETURN_LABEL => 'shipping',
        self::RETURN_DECIDE => 'service',
        self::RETURN_REFUND_OPEN => 'chef',
        // ab 1.30 (Welle 5)
        self::SUPPLIER_QUESTION => 'service',
        // ab 1.40 (B1 Keine Sackgassen)
        self::SUPPLIER_CANCEL => 'service',
        self::SHIPMENT_PROBLEM => 'service',
        self::RETURN_REPLACEMENT => 'service',
        // ab 1.53 (5.35.3)
        self::DEVIATION => 'service',
    ];

    /** Bereiche, an die eine Aufgabe von Hand gehen darf (Problem melden, Wiedervorlage). */
    public const TARGET_AREAS = ['chef', 'service', 'artwork', 'production', 'shipping'];

    /** Bereich => Recht, das Aufgaben dieses Bereichs erledigen darf (zusätzlich immer ld_ordo.editor). */
    public const AREA_PRIVILEGES = [
        'chef' => OrdoAcl::CHEF,
        'service' => OrdoAcl::SERVICE,
        'artwork' => OrdoAcl::ARTWORK,
        'production' => OrdoAcl::PRODUCTION,
        'shipping' => OrdoAcl::SHIPPING,
        'accounting' => 'ld_pecunia.payment',
    ];

    /** Proba-Ereignisse, die eine Aufgabe anlegen (INTEGRATION „Erinnerungen und Aufgaben“). */
    public const PROBA_EVENTS = [
        'proba.artwork.reminders_exhausted' => self::ARTWORK_MISSING,
        'proba.artwork.approval_reminders_exhausted' => self::APPROVAL_MISSING,
    ];

    /**
     * Proba-Status, in denen der Anlass noch besteht. `customer_action` (Fehlermeldung an den Kunden, G-21, entschieden 21.12.:
     * „wie fehlende Daten“): Proba schickt nach den Erinnerungen dasselbe `reminders_exhausted` mit diesem Status; die Aufgabe
     * bleibt `artwork_missing`, die Oberfläche beschriftet sie „Kunde reagiert nicht auf Fehlermeldung“.
     */
    public const PROBA_OPEN_STATUS = [
        self::ARTWORK_MISSING => ['missing', 'external_pending', self::PROBA_CUSTOMER_ACTION],
        self::APPROVAL_MISSING => ['awaiting_approval'],
    ];

    /** Proba-Status „Kunde muss die Daten korrigieren“ (Fehlermeldung verschickt). */
    public const PROBA_CUSTOMER_ACTION = 'customer_action';

    public const MAX_REASON = 500;

    /** Schlüssel für „höchstens eine offene Aufgabe je Art“: Position, sonst Auftrag + Lieferant bzw. Auftrag. */
    public static function dedupeKey(string $ordoOrderId, ?string $positionId, ?string $supplierId = null): string
    {
        if ($positionId !== null) {
            return strtolower($positionId);
        }

        return strtolower($ordoOrderId) . ($supplierId !== null ? ':' . strtolower($supplierId) : '');
    }

    /** Schlüssel der Rückfrage eines Lieferanten: eine Aufgabe je Lieferantenbestellung und Meldung (`messageId`). */
    public static function supplierQuestionKey(string $supplierOrderId, string $messageId): string
    {
        return 'question:' . strtolower($supplierOrderId) . ':' . substr(sha1($messageId), 0, 16);
    }

    /** Schlüssel der Reklamations-Aufgaben: eine offene Aufgabe je Art und Reklamation. */
    public static function complaintKey(string $complaintId): string
    {
        return 'complaint:' . strtolower($complaintId);
    }

    /** Schlüssel der Aufgabe „Zustellproblem“: eine je Sendung. */
    public static function shipmentProblemKey(string $shipmentId): string
    {
        return 'shipment:' . strtolower($shipmentId);
    }

    /**
     * Muss beim Lieferanten noch storniert werden? Position kam aus „Beim Lieferanten bestellt“, die Lieferantenbestellung ist
     * gesendet bzw. bestätigt und die Position dort noch nicht storniert (sonst hat „Stornieren und umleiten“ es schon getan).
     *
     * @param list<string> $cancelledLineItemIds
     */
    public static function needsSupplierCancel(?string $from, ?string $supplierOrderStatus, string $lineItemId, array $cancelledLineItemIds): bool
    {
        return $from === PositionState::SUPPLIER_ORDERED
            && \in_array($supplierOrderStatus, ['sent', 'confirmed'], true)
            && !\in_array(strtolower($lineItemId), array_map('strtolower', $cancelledLineItemIds), true);
    }

    public static function area(string $type): string
    {
        return self::AREAS[$type] ?? 'service';
    }

    /**
     * Besteht der Anlass einer Proba-Aufgabe beim aktuellen Proba-Status noch? `null` = kein Proba-Eintrag mehr.
     */
    public static function probaStillOpen(string $type, ?string $probaStatus): bool
    {
        return $probaStatus !== null && \in_array($probaStatus, self::PROBA_OPEN_STATUS[$type] ?? [], true);
    }

    /**
     * Anlegen aus dem Proba-Ereignis: Kommt ein Status mit, muss er noch zum Anlass passen (sonst ist der Kunde schon
     * dabei). Ohne Status wird angelegt.
     */
    public static function probaShouldCreate(string $type, ?string $probaStatus): bool
    {
        return $probaStatus === null || $probaStatus === '' || self::probaStillOpen($type, $probaStatus);
    }

    /**
     * Prüft „zurückstellen bis“: Datum in der Zukunft, Grund Pflicht. Gibt den Zeitpunkt (UTC) zurück.
     */
    public static function snoozeUntil(mixed $until, mixed $reason, \DateTimeImmutable $now): \DateTimeImmutable
    {
        if (!\is_string($reason) || trim($reason) === '') {
            throw new \DomainException('Zum Zurückstellen bitte einen Grund angeben, z. B. „Kunde ruft am Montag zurück“.');
        }
        if (!\is_string($until) || trim($until) === '') {
            throw new \DomainException('Bitte angeben, bis wann die Aufgabe zurückgestellt wird.');
        }
        try {
            $date = new \DateTimeImmutable(trim($until));
        } catch (\Exception) {
            throw new \DomainException('Das Datum zum Zurückstellen ist ungültig.');
        }
        $date = $date->setTimezone(new \DateTimeZone('UTC'));
        if ($date <= $now) {
            throw new \DomainException('Zurückstellen geht nur bis zu einem Zeitpunkt in der Zukunft.');
        }

        return $date;
    }

    /**
     * Darf jemand Aufgaben dieses Bereichs erledigen bzw. zurückstellen? `$allowed` prüft ein Recht des Benutzers.
     * Ordo-Bearbeiter (Chef, Kundenservice über ld_ordo.editor) dürfen alle, sonst nur das Bereichsrecht.
     *
     * @param callable(string): bool $allowed
     */
    public static function mayHandle(string $area, callable $allowed): bool
    {
        if ($area === 'accounting') {
            if ($allowed(OrdoAcl::CHEF)) {
                return true;
            }
            foreach (self::ACCOUNTING_PRIVILEGES as $privilege) {
                if ($allowed($privilege)) {
                    return true;
                }
            }

            return false;
        }
        if ($allowed(OrdoAcl::EDITOR)) {
            return true;
        }
        $privilege = self::AREA_PRIVILEGES[$area] ?? null;

        return $privilege !== null && $allowed($privilege);
    }

    public static function reason(mixed $reason): ?string
    {
        if (!\is_string($reason) || trim($reason) === '') {
            return null;
        }

        return mb_substr(trim($reason), 0, self::MAX_REASON);
    }

    /**
     * Fälligkeit einer Wiedervorlage (E5): Datum oder Zeitpunkt, Pflicht; die Vergangenheit ist erlaubt (sofort fällig).
     */
    public static function dueAt(mixed $dueAt): \DateTimeImmutable
    {
        if (!\is_string($dueAt) || trim($dueAt) === '') {
            throw new \DomainException('Bitte angeben, wann die Wiedervorlage fällig ist.');
        }
        try {
            $date = new \DateTimeImmutable(trim($dueAt));
        } catch (\Exception) {
            throw new \DomainException('Das Datum der Wiedervorlage ist ungültig.');
        }

        return $date->setTimezone(new \DateTimeZone('UTC'));
    }
}
