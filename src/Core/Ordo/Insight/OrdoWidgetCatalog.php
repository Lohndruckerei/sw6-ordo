<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Insight;

use Lohndruckerei\Ordo\Service\OrdoAcl;

/**
 * Ordos eigene Widgets (KONZEPT-STATIONEN §11.11, Vertrag 1.32, 5.20.3). Schlüssel ohne Präfix = Kachel-Schlüssel aus 1.25 bzw. neu.
 *
 * Je Eintrag: Bereich, Name/Kurztext (de, en), Größe und erlaubte Größen, ★ (`standard`: true = im eigenen Bereich, Liste = Bereiche),
 * Einstellungen, Recht, Art (`kind`) und Ziel beim Klick: `station` = Ordo-Stationstyp (die erste passende Station des Benutzers, sonst
 * `to`), `to` = feste Admin-Route.
 */
final class OrdoWidgetCatalog
{
    public const WIDGETS = [
        // Für alle und Allgemeines
        'now' => ['general', 'Jetzt zu tun', 'To do now', 'Was an deinen Stationen und für dich persönlich gerade ansteht. Steht immer oben.',
            'What is waiting at your stations and for you personally. Always on top.', 'M', ['M', 'L'], true, [], null, 'tile', null, null, 0],
        // A5 „Mein Tag“ (Testtag 20.12.): Pflicht wie „Jetzt zu tun“, Liste kommt im Browser aus den eigenen Stationen
        'my_day' => ['general', 'Meine Aufgaben', 'My tasks', 'Deine offenen Positionen an deinen Stationen, das Dringendste zuerst, je Position mit „Weiter an …“. Steht immer oben.',
            'Your open line items at your stations, most urgent first, each with “Continue to …”. Always on top.', 'L', ['M', 'L'], true, [], null, 'mytasks', null, null, 0],
        'follow_ups_today' => ['general', 'Meine Wiedervorlagen', 'My follow-ups', 'Wiedervorlagen, die heute (oder im gewählten Zeitraum) fällig werden. Beispiel: „nur meine“ zeigt nur, was dir zugewiesen ist.',
            'Follow-ups due today (or in the chosen period). Example: „only mine“ shows only what is assigned to you.', 'S', ['S', 'M'], true,
            [['key' => 'period', 'options' => ['today', 'tomorrow', 'week']], ['key' => 'mine', 'default' => true]], null, 'tile', 'ordo.tasks',
            ['name' => 'ld.ordo.workspace', 'params' => ['area' => 'service']], 1],
        'problems_open' => ['general', 'Problem gemeldet/angehalten', 'Problem reported/on hold', 'Offene Problemmeldungen und angehaltene Positionen.',
            'Open problem reports and positions on hold.', 'S', ['S', 'M'], false, [['key' => 'mine', 'default' => false]], null, 'tile', 'ordo.tasks',
            ['name' => 'ld.ordo.workspace', 'params' => ['area' => 'service']], 2],
        'deadlines_today' => ['general', 'Termine heute/morgen', 'Deadlines today/tomorrow', 'Positionen mit Liefertermin im Zeitraum, die noch nicht versendet sind.',
            'Positions with delivery date in the period that are not shipped yet.', 'S', ['S'], false,
            [['key' => 'period', 'options' => ['today', 'tomorrow']]], null, 'tile', null, ['name' => 'ld.ordo.workspace', 'params' => ['area' => 'shipping']], 3],
        'overdue' => ['general', 'Überfällig', 'Overdue', 'Alle überfälligen Positionen in einer Kachel, aufgeteilt nach Bereich.',
            'All overdue positions in one widget, split by area.', 'S', ['S', 'M'], ['chef'], [], null, 'tile', null, ['name' => 'ld.ordo.workspace', 'params' => ['area' => 'chef']], 4],
        'search' => ['general', 'Schnellsuche', 'Quick search', 'Bestell-, Positions-, RT- oder AF-Nummer oder Kunde eingeben und Enter drücken.',
            'Enter an order, position, RT or AF number or a customer and press Enter.', 'M', ['S', 'M'], false, [], null, 'search', null, ['name' => 'ld.ordo.list'], 5],
        'station' => ['general', 'Station', 'Station', 'Zähler einer deiner Stationen; Klick öffnet die Station. Beispiel: „Übergabekorb“ für die Buchhaltung.',
            'Counter of one of your stations; a click opens it. Example: „Handover basket“ for accounting.', 'S', ['S'], false, [['key' => 'station']], null, 'station', null, null, 6],
        'clock' => ['general', 'Datum und Uhrzeit', 'Date and time', 'Wochentag, Datum, Kalenderwoche und Uhrzeit.', 'Weekday, date, calendar week and time.',
            'S', ['S', 'M'], false, [], null, 'clock', null, null, 20],
        'countdown' => ['general', 'Countdown bis Feierabend', 'Countdown to closing time', 'Zeit bis Feierabend und bis zum Wochenende; Feierabend und freie Tage aus der Einrichtung (Arbeitstage-Kalender).',
            'Time until closing time and the weekend; closing time and days off from the setup (working-day calendar).', 'S', ['S', 'M'], false, [], null, 'countdown', null, null, 21],
        'holidays' => ['general', 'Feiertage und Betriebsurlaub', 'Holidays and company closures', 'Die nächsten freien Tage aus dem Arbeitstage-Kalender.',
            'The next days off from the working-day calendar.', 'M', ['S', 'M'], false, [], null, 'holidays', null, null, 22],
        'note' => ['general', 'Notizzettel', 'Notepad', 'Persönliche Notiz, nur für dich sichtbar. Beispiel: „Rückruf Müller wegen Banner“.',
            'Personal note, visible only to you. Example: „call back Müller about banner“.', 'M', ['S', 'M', 'L'], false, [['key' => 'text']], null, 'note', null, null, 23],
        'weather' => ['general', 'Wetter am Standort', 'Weather at the site', 'Wetter am Betriebsort (Open-Meteo, nur die Koordinaten aus der Einrichtung werden übertragen).',
            'Weather at the site (Open-Meteo, only the coordinates from the setup are sent).', 'S', ['S', 'M'], ['chef'], [], null, 'weather', null, null, 24],
        // Kundenservice
        'orders_today' => ['service', 'Neue Bestellungen', 'New orders', 'Bestellungen im Zeitraum mit Vergleich zum Vortag bzw. Vorzeitraum.',
            'Orders in the period compared with the previous one.', 'S', ['S'], true, [['key' => 'period', 'options' => ['today', 'week', 'month']]], null, 'tile', null, ['name' => 'ld.ordo.list'], 10],
        'inquiries_open' => ['service', 'Kundenanfragen offen', 'Open customer inquiries', 'Offene Kundenanfragen (AF-Nummern).', 'Open customer inquiries (AF numbers).',
            'S', ['S'], true, [], null, 'tile', 'ordo.inquiries', ['name' => 'ld.ordo.inquiries'], 11],
        'complaints_open' => ['service', 'Reklamationen offen', 'Open complaints', 'Reklamationen, die noch nicht erledigt sind.', 'Complaints not resolved yet.',
            'S', ['S'], ['service', 'chef'], [], 'ld_ordo_complaint:read', 'tile', 'ordo.complaints', ['name' => 'ld.ordo.complaints-open'], 12],
        'offers_follow_up' => ['service', 'Angebote nachfassen', 'Quotations to follow up', 'Angebote, bei denen das Nachfassen fällig ist.', 'Quotations due for a follow-up.',
            'S', ['S'], false, [], null, 'tile', 'ordo.offers_open', ['name' => 'ld.ordo.offers-open'], 13],
        'returns_open' => ['service', 'Retouren angemeldet', 'Returns registered', 'Offene Retouren (RT-Nummern).', 'Open returns (RT numbers).',
            'S', ['S'], false, [], 'ld_ordo.complaint', 'tile', 'ordo.returns', ['name' => 'ld.ordo.returns'], 14],
        'who_ordered' => ['service', 'Wer hat bestellt', 'Who ordered', 'Die letzten fünf Bestellungen von heute.', 'The last five orders of today.',
            'M', ['M'], false, [], null, 'tile', null, ['name' => 'ld.ordo.list'], 15],
        'carts_today' => ['service', 'Warenkörbe heute', 'Carts today', 'Heute angelegte Warenkörbe, die noch nicht bestellt sind.', 'Carts created today that are not ordered yet.',
            'S', ['S'], false, [], null, 'tile', null, null, 16],
        'revenue_today' => ['service', 'Umsatz (netto)', 'Revenue (net)', 'Umsatz im Zeitraum mit Vergleich.', 'Revenue in the period with comparison.',
            'S', ['S'], false, [['key' => 'period', 'options' => ['today', 'week', 'month']]], null, 'tile', null, ['name' => 'ld.ordo.statistics', 'query' => ['tab' => 'revenue']], 17],
        // Datenprüfung
        'artwork_requests' => ['artwork', 'Anfragen an die Datenprüfung', 'Requests to artwork check', 'Positionen, die jemand zurück in die Datenprüfung schicken möchte.',
            'Positions someone wants to send back to artwork check.', 'S', ['S'], false, [], null, 'tile', 'ordo.tasks',
            ['name' => 'ld.ordo.workspace', 'params' => ['area' => 'artwork']], 30],
        // Produktion
        'production_due_today' => ['production', 'Heute fällig (Produktion)', 'Due today (production)', 'Positionen in der Produktion mit Termin heute.',
            'Positions in production due today.', 'S', ['S'], false, [], null, 'tile', null, ['name' => 'ld.ordo.workspace', 'params' => ['area' => 'production']], 40],
        'on_hold' => ['production', 'Angehalten', 'On hold', 'Angehaltene Positionen.', 'Positions on hold.', 'S', ['S'], false, [], null, 'tile', null,
            ['name' => 'ld.ordo.workspace', 'params' => ['area' => 'production']], 41],
        // Logistik
        'ready_to_ship' => ['logistics', 'Versandbereit', 'Ready to ship', 'Positionen, die versandbereit sind.', 'Positions ready to ship.', 'S', ['S'], true, [], null, 'tile', null,
            ['name' => 'ld.ordo.workspace', 'params' => ['area' => 'shipping']], 49],
        'incomplete_orders' => ['logistics', 'Unvollständige Bestellungen', 'Incomplete orders', 'Teils versandbereit, Rest noch in Arbeit.', 'Partly ready, rest still in progress.',
            'S', ['S'], false, [], null, 'tile', 'ordo.partial_delivery', ['name' => 'ld.ordo.workspace', 'params' => ['area' => 'shipping']], 51],
        'bundle_hints' => ['logistics', 'Sammelhinweise', 'Bundle hints', 'Kunden mit weiteren versandbereiten Bestellungen.',
            'Customers with more orders ready to ship.', 'S', ['S'], false, [], null, 'tile', null, ['name' => 'ld.ordo.workspace', 'params' => ['area' => 'shipping']], 52],
        // Buchhaltung
        'handover_open' => ['accounting', 'Übergabekorb', 'Handover basket', 'Offene Übergaben an die Buchhaltung.', 'Open handovers to accounting.', 'S', ['S'], true, [], null, 'tile',
            'ordo.handover', null, 60],
        'proofs_unconfirmed' => ['accounting', 'Nachweise bestätigen', 'Confirm payment proofs', 'Zahlungsnachweise, die noch bestätigt werden müssen; über der Frist = gelb.',
            'Payment proofs still to be confirmed; past the deadline = yellow.', 'S', ['S'], true, [], null, 'tile', 'ordo.payment_proof', null, 61],
        // Chef
        'revenue_month' => ['chef', 'Umsatz', 'Revenue', 'Umsatz netto im Zeitraum mit Vergleich zum Vorzeitraum.', 'Net revenue in the period compared with the previous one.',
            'S', ['S'], true, [['key' => 'period', 'options' => ['month', 'week', 'today']]], OrdoAcl::CHEF, 'tile', null, ['name' => 'ld.ordo.statistics', 'query' => ['tab' => 'revenue']], 1],
        'order_intake' => ['chef', 'Auftragseingang', 'Order intake', 'Bestellungen je Tag der letzten 14 Tage als Diagramm.', 'Orders per day over the last 14 days as a chart.',
            'L', ['M', 'L'], false, [], OrdoAcl::CHEF, 'tile', null, ['name' => 'ld.ordo.statistics', 'query' => ['tab' => 'revenue']], 3],
        'off_path' => ['chef', 'Weg verlassen', 'Off path', 'Positionen, die ihren geplanten Weg verlassen haben (letzte 90 Tage).', 'Positions that left their planned path (last 90 days).',
            'M', ['S', 'M'], false, [], OrdoAcl::CHEF, 'tile', null, ['name' => 'ld.ordo.statistics', 'query' => ['tab' => 'offPath']], 5],
        // B1 (Testtag 20.12., 1.40): nichts bleibt unbemerkt liegen
        'stale' => ['chef', 'Hängt seit mehr als 2 Tagen', 'Stuck for more than 2 days', 'Offene Positionen, Reklamationen und Retouren ohne Bewegung seit mehr als 2 Arbeitstagen, die ältesten zuerst; Klick öffnet die Akte. Beispiel: „Banner 2610014 - 2 · 5 Arbeitstage · Beim Lieferanten bestellt“.',
            'Open positions, complaints and returns without any movement for more than 2 working days, oldest first; click opens the order file.',
            'M', ['S', 'M'], true, [], OrdoAcl::CHEF, 'tile', null, ['name' => 'ld.ordo.statistics', 'query' => ['tab' => 'stale']], 2],
        // E-4a (1.50, 5.33): Sicherheitsnetz, Ergebnis der nächtlichen Prüfung
        'contradictions' => ['chef', 'Widersprüche', 'Contradictions', 'Was Ordo und ein anderes Plugin verschieden sehen, aus der nächtlichen Prüfung; Klick öffnet die Akte. Beispiel: „2610014 - 2 · Versendet ohne Sendung · Vectura“.',
            'What Ordo and another plugin see differently, from the nightly check; click opens the order file.',
            'M', ['S', 'M'], true, [], OrdoAcl::CHEF, 'tile', null, ['name' => 'ld.ordo.statistics', 'query' => ['tab' => 'contradictions']], 2],
    ];

    /**
     * Definitionen in der Sprache des Benutzers (noch nicht normalisiert, für `addWidget`).
     *
     * @return list<array<string, mixed>>
     */
    public static function definitions(bool $german): array
    {
        $result = [];
        foreach (self::WIDGETS as $key => [$area, $de, $en, $deText, $enText, $size, $sizes, $standard, $settings, $privilege, $kind, $station, $to, $order]) {
            $result[] = ['key' => $key, 'plugin' => 'ordo', 'area' => $area, 'label' => $german ? $de : $en, 'description' => $german ? $deText : $enText,
                'size' => $size, 'sizes' => $sizes, 'standard' => $standard, 'settings' => $settings, 'privilege' => $privilege, 'kind' => $kind,
                'station' => $station, 'to' => $to, 'order' => $order];
        }

        return $result;
    }

    /** Ordo-Stationstyp, in dessen Station ein Widget beim Klick führt (oder null). */
    public static function stationType(string $key): ?string
    {
        $short = str_starts_with($key, 'ordo.') ? substr($key, 5) : $key;

        return self::WIDGETS[$short][11] ?? null;
    }
}
