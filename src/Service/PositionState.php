<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Service;

/**
 * Status-Maschine der Auftragspositionen (KONZEPT 4.2). Technische Namen, Übersetzungen und Übergänge an einer Stelle;
 * die Migration und die Administration lesen von hier bzw. aus der Status-Maschine.
 */
final class PositionState
{
    public const MACHINE = 'ld_ordo_position.state';
    public const ENTITY = 'ld_ordo_position';
    public const FIELD = 'stateId';

    public const NEW = 'new';
    public const AWAITING_INFO = 'awaiting_info';
    public const AWAITING_ARTWORK = 'awaiting_artwork';
    public const ARTWORK_CHECK = 'artwork_check';
    public const ARTWORK_REJECTED = 'artwork_rejected';
    public const AWAITING_APPROVAL = 'awaiting_approval';
    public const AWAITING_PAYMENT = 'awaiting_payment';
    public const RELEASED = 'released';
    public const SUPPLIER_ORDERED = 'supplier_ordered';
    public const IN_PRODUCTION = 'in_production';
    public const READY_TO_SHIP = 'ready_to_ship';
    public const SHIPPED = 'shipped';
    public const DELIVERED = 'delivered';
    public const ON_HOLD = 'on_hold';
    public const CANCELLED = 'cancelled';

    /** technischer Name => [de, en] */
    public const STATES = [
        self::NEW => ['Neu', 'New'],
        self::AWAITING_INFO => ['Warten auf Infos', 'Awaiting information'],
        self::AWAITING_ARTWORK => ['Daten fehlen', 'Artwork missing'],
        self::ARTWORK_CHECK => ['In Datenprüfung', 'Artwork check'],
        self::ARTWORK_REJECTED => ['Neue Daten nötig', 'New files needed'],
        self::AWAITING_APPROVAL => ['Warten auf Kundenfreigabe', 'Awaiting customer approval'],
        self::AWAITING_PAYMENT => ['Warten auf Zahlung', 'Awaiting payment'],
        self::RELEASED => ['Für Produktion frei', 'Released for production'],
        self::SUPPLIER_ORDERED => ['Beim Lieferanten bestellt', 'Ordered from supplier'],
        self::IN_PRODUCTION => ['In Produktion', 'In production'],
        self::READY_TO_SHIP => ['Versandbereit', 'Ready to ship'],
        self::SHIPPED => ['Komplett versendet', 'Fully shipped'],
        self::DELIVERED => ['Zugestellt', 'Delivered'],
        self::ON_HOLD => ['Angehalten', 'On hold'],
        self::CANCELLED => ['Storniert', 'Cancelled'],
    ];

    /** Vor dem Freigabe-Tor: hier darf zwischen allen Vorstufen gewechselt werden. */
    public const BEFORE_RELEASE = [
        self::NEW, self::AWAITING_INFO, self::AWAITING_ARTWORK, self::ARTWORK_CHECK,
        self::ARTWORK_REJECTED, self::AWAITING_APPROVAL, self::AWAITING_PAYMENT, self::ON_HOLD,
    ];

    /** Wartet auf den Kunden („Auftrag verzögert sich“) oder ist angehalten. */
    public const BLOCKING = [
        self::AWAITING_INFO, self::AWAITING_ARTWORK, self::ARTWORK_REJECTED,
        self::AWAITING_APPROVAL, self::AWAITING_PAYMENT, self::ON_HOLD,
    ];

    public const FINISHED = [self::SHIPPED, self::DELIVERED, self::CANCELLED];

    /**
     * Arbeitsbereiche (KONZEPT 7): welche Status in welcher Warteschlange liegen. Ein Status darf in mehreren
     * Bereichen stehen (freigegeben: Kundenservice bestellt beim Lieferanten, Produktion startet intern).
     */
    public const AREAS = [
        'service' => [self::NEW, self::AWAITING_INFO, self::AWAITING_PAYMENT, self::RELEASED, self::SUPPLIER_ORDERED, self::ON_HOLD],
        'artwork' => [self::AWAITING_ARTWORK, self::ARTWORK_CHECK, self::ARTWORK_REJECTED, self::AWAITING_APPROVAL],
        'production' => [self::RELEASED, self::IN_PRODUCTION],
        'shipping' => [self::READY_TO_SHIP],
    ];

    /**
     * Volltest 3 W-4: Wartezustände je Bereich – sie stehen in der Liste, sind aber keine Arbeit (Zählvertrag 1.44: Info statt „zu tun“).
     * Im Kundenservice wartet „freigegeben“ nur bei internen Positionen (die Produktion startet); mit Ziel Lieferant bestellt der
     * Kundenservice selbst, das bleibt Arbeit.
     */
    public const AREA_WAITING = [
        'service' => [self::AWAITING_INFO, self::AWAITING_PAYMENT, self::SUPPLIER_ORDERED],
    ];

    /** Bereiche, in denen „freigegeben“ ohne Ziel Lieferant nur Info ist. */
    public const AREA_RELEASED_WAITS_UNLESS_SUPPLIER = ['service'];

    public const TARGET_SUPPLIER = 'supplier';

    /** W-4: ist eine Position im Bereich Arbeit („zu tun“) oder nur Info? Gleiche Regel wie die SQL-Bedingung der Warteschlange. */
    public static function isAreaTodo(string $area, string $state, ?string $target): bool
    {
        if (\in_array($state, self::AREA_WAITING[$area] ?? [], true)) {
            return false;
        }

        return !($state === self::RELEASED && \in_array($area, self::AREA_RELEASED_WAITS_UNLESS_SUPPLIER, true) && $target !== self::TARGET_SUPPLIER);
    }

    /** „Abschließen“ an einer Station: Status => Aktion zum nächsten Schritt. */
    public const COMPLETE = [
        self::ARTWORK_CHECK => 'release',
        self::RELEASED => 'start_production',
        self::IN_PRODUCTION => 'ready',
        self::READY_TO_SHIP => 'ship',
    ];

    /** Weiterleiten an eine beliebige Station (überspringen oder zurückschieben), Aktion `move_<status>`, Grund Pflicht. */
    public const MOVE_PREFIX = 'move_';

    /** Ziele fürs Weiterleiten; Anhalten und Stornieren haben eigene Aktionen, „Neu“ ist kein Ziel. */
    public const MOVE_TARGETS = [
        self::AWAITING_INFO, self::AWAITING_ARTWORK, self::ARTWORK_CHECK, self::ARTWORK_REJECTED, self::AWAITING_APPROVAL,
        self::AWAITING_PAYMENT, self::RELEASED, self::SUPPLIER_ORDERED, self::IN_PRODUCTION, self::READY_TO_SHIP,
        self::SHIPPED, self::DELIVERED,
    ];

    /** Aktion => Zielstatus */
    public const ACTIONS = [
        'request_info' => self::AWAITING_INFO,
        'request_artwork' => self::AWAITING_ARTWORK,
        'check_artwork' => self::ARTWORK_CHECK,
        'reject_artwork' => self::ARTWORK_REJECTED,
        'request_approval' => self::AWAITING_APPROVAL,
        'request_payment' => self::AWAITING_PAYMENT,
        'release' => self::RELEASED,
        'order_supplier' => self::SUPPLIER_ORDERED,
        'start_production' => self::IN_PRODUCTION,
        'ready' => self::READY_TO_SHIP,
        'ship' => self::SHIPPED,
        'deliver' => self::DELIVERED,
        'hold' => self::ON_HOLD,
        'cancel' => self::CANCELLED,
    ];

    /**
     * Alle erlaubten Übergänge als [Aktion, von, nach].
     *
     * @return list<array{0: string, 1: string, 2: string}>
     */
    public static function transitions(): array
    {
        $result = [];
        $add = static function (string $action, array $from) use (&$result): void {
            $to = self::ACTIONS[$action];
            foreach ($from as $state) {
                if ($state !== $to) {
                    $result[] = [$action, $state, $to];
                }
            }
        };

        // Vorstufen untereinander und Freigabe
        foreach (['request_info', 'request_artwork', 'check_artwork', 'reject_artwork', 'request_approval', 'request_payment', 'release'] as $action) {
            $add($action, self::BEFORE_RELEASE);
        }
        // Nach der Freigabe: extern oder intern
        $add('order_supplier', [self::RELEASED, self::IN_PRODUCTION]);
        $add('start_production', [self::RELEASED, self::SUPPLIER_ORDERED]);
        $add('ready', [self::IN_PRODUCTION, self::SUPPLIER_ORDERED]);
        // Lieferanten versenden direkt an den Kunden
        $add('ship', [self::READY_TO_SHIP, self::SUPPLIER_ORDERED]);
        $add('deliver', [self::SHIPPED]);
        // Anhalten und Stornieren bis zum Versand
        $add('hold', [self::NEW, self::AWAITING_INFO, self::AWAITING_ARTWORK, self::ARTWORK_CHECK, self::ARTWORK_REJECTED,
            self::AWAITING_APPROVAL, self::AWAITING_PAYMENT, self::RELEASED, self::SUPPLIER_ORDERED, self::IN_PRODUCTION, self::READY_TO_SHIP]);
        $add('cancel', array_values(array_diff(array_keys(self::STATES), self::FINISHED)));
        // Weiterleiten: aus jedem nicht abgeschlossenen Status (auch Komplett versendet, falls zurück) an jede Station
        foreach (self::MOVE_TARGETS as $to) {
            foreach (array_diff(array_keys(self::STATES), [self::DELIVERED, self::CANCELLED, $to]) as $from) {
                $result[] = [self::MOVE_PREFIX . $to, $from, $to];
            }
        }

        return $result;
    }
}
