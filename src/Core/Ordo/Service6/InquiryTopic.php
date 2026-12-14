<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Service6;

/** Themen der Kundenanfragen (E21, Vertrag 1.26, 5.17.6) mit Anzeigenamen de/en. */
final class InquiryTopic
{
    /** @var array<string, array{0: string, 1: string}> */
    public const TOPICS = [
        'status' => ['Auftragsstand', 'Order status'],
        'artwork' => ['Neue Druckdaten', 'New artwork'],
        'approval' => ['Freigabe', 'Approval'],
        'shipment' => ['Sendung', 'Shipment'],
        'pickup' => ['Abholung', 'Pickup'],
        'split' => ['Aufteilung / Teillieferung', 'Split / partial delivery'],
        'change' => ['Änderung', 'Change'],
        'cancel' => ['Storno', 'Cancellation'],
        'feasibility' => ['Machbarkeit', 'Feasibility'],
        'offer' => ['Angebot', 'Quotation'],
        'return' => ['Rücksendung', 'Return'],
        'other' => ['Sonstiges', 'Other'],
    ];

    public static function valid(string $topic): bool
    {
        return isset(self::TOPICS[$topic]);
    }

    public static function label(string $topic, string $lang = 'de'): string
    {
        $labels = self::TOPICS[$topic] ?? self::TOPICS['other'];

        return $lang === 'en' ? $labels[1] : $labels[0];
    }
}
