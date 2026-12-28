<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Move;

use Lohndruckerei\Ordo\Core\Ordo\Path\PathRules;
use Lohndruckerei\Ordo\Service\PaymentGateService;
use Lohndruckerei\Ordo\Service\PositionState;

/**
 * Reine Regeln von „Verschieben“ (Vertrag 1.52, admin-api.md 5.34), ohne Shopware testbar: Quelle, erlaubte Ziele aus den Regeln
 * „Von × Nach“, Abschnitt einer Station, Gruppen (`back`, `same`, `handover`), Sicherungen (5.34.5), Warnungen und die
 * Ausführungsart je Ziel (5.34.6). Der Server rechnet alles; die Oberfläche zeigt nur, was hier herauskommt.
 *
 * Eine Station (`$station`) ist `{id, name, typeKey, plugin, kind, position, available, acceptsMove, typeSection}`, ein Arbeitsplatz
 * `{id, name, position, stationIds, moveToAll}`, eine Regel `{fromWorkspaceId, toWorkspaceId, scope, stationIds}`.
 */
final class MoveRules
{
    public const SCOPES = ['all', 'stations', 'path'];

    public const GROUP_BACK = 'back';
    public const GROUP_SAME = 'same';
    public const GROUP_HANDOVER = 'handover';
    public const GROUPS = [self::GROUP_BACK, self::GROUP_SAME, self::GROUP_HANDOVER];

    /** Ausführungsarten (5.34.6, `execution.kind`) */
    public const KIND_MOVE = 'move';
    public const KIND_BACK = 'back';
    public const KIND_ARTWORK = 'artwork_direct';
    public const KIND_SERVICE = 'service';
    public const KIND_RELOCATE = 'relocate';
    public const KIND_TASK = 'task';
    /** Ziel ist eine Lieferanten-Station: nicht über `POST /move`, sondern über die vorhandene Umleiten-Route (`assign`, 5.13.3). */
    public const KIND_REROUTE = 'reroute';
    /** ab 1.53.6: „Zurück an Absender“ an eine Station, die nichts annimmt – Stand von davor wie beim Rückgängig (nicht rückgängig zu machen) */
    public const KIND_RESTORE = 'restore';

    public const STATES = ['open', 'started', 'closed', 'undone', 'returned'];

    /** Status, den Ordo nach einem `relocate` in einen anderen Abschnitt setzt (5.34.6). */
    public const SECTION_STATE = [
        'production' => PositionState::IN_PRODUCTION,
        'shipping' => PositionState::READY_TO_SHIP,
    ];

    public const TEXTS = [
        'shipped' => 'Schon versendet – nichts mehr zu verschieben.',
        'no_source' => 'Die Position liegt an keiner Station, die du bearbeiten darfst.',
        'artwork_not_released' => 'Erst nach der Datenfreigabe.',
        'payment_open' => 'Erst wenn die Zahlung geklärt ist.',
        'reroute_privilege' => 'Lieferant wechseln nur mit Recht „Aufträge bearbeiten“.',
        'artwork_request_open' => 'Anfrage an die Datenprüfung läuft.',
        'on_hold' => 'Angehalten',
        'not_accepted' => 'Diese Station nimmt nichts an.',
        // ab 1.53.6: Produktions-Ziele, wenn die Produktion der Position abgeschlossen ist (vorher erst `POST /move` abgelehnt, von Opus)
        'production_done' => 'Schon fertig produziert. Bitte an den Kundenservice geben, er stößt über eine Reklamation Ersatz an.',
    ];

    /** Englische Texte (ab 1.53.6) für Sperren, die Ordo in der Sprache des Benutzers ausgibt; die übrigen bleiben deutsch wie bisher. */
    public const TEXTS_EN = [
        'production_done' => 'Already produced. Please hand it to customer service; they trigger a replacement via a complaint.',
    ];

    /** Art einer Verschiebung (1.53.7, `ld_ordo_move.kind`): frei gewählt bzw. „Zu mir holen“ */
    public const MOVE_KIND_MOVE = 'move';
    public const MOVE_KIND_FETCH = 'fetch';

    /** `moveButton.mode` (1.53.7, 5.34.15) */
    public const MODE_MOVE = 'move';
    public const MODE_FETCH = 'fetch';
    public const MODE_NONE = 'none';

    /** `returnButton.target.via` (1.53.7) */
    public const VIA_MOVE = 'move';
    public const VIA_PATH = 'path';

    /** Offene Datenanfrage beim Kunden (Stand, auch angehalten von dort): kein „Zu mir holen“ (5.34.15) */
    public const CUSTOMER_REQUEST_STATES = [
        PositionState::AWAITING_INFO, PositionState::AWAITING_ARTWORK, PositionState::ARTWORK_REJECTED, PositionState::AWAITING_APPROVAL,
    ];

    /**
     * Texte des Werkzeugkastens (1.53.7, feste Wörter aus BEGRIFFE-VERSCHIEBEN.md): Code => [de-DE, en-GB]; `%1$s` Arbeitsplatz, `%2$s` Station.
     */
    public const TOOLBOX_TEXTS = [
        'move' => ['Verschieben', 'Move'],
        'fetch' => ['Zu mir holen', 'Bring to me'],
        'return' => ['Zurückgeben', 'Return'],
        'elsewhere' => ['Liegt gerade bei %1$s, %2$s. Verschieben kann nur, wer dort arbeitet.', 'Currently at %1$s, %2$s. Only people working there can move it.'],
        'elsewhere_station' => ['Liegt gerade bei %2$s. Verschieben kann nur, wer dort arbeitet.', 'Currently at %2$s. Only people working there can move it.'],
        // vor dem Zahlungstor (E30): die Position liegt schon beim Kundenservice und wartet auf die Zahlung (Proba-Test 2610117)
        'elsewhere_payment' => ['Liegt schon bei %1$s, %2$s, und wartet auf die Zahlung. Verschieben kann nur, wer dort arbeitet.', 'Already at %1$s, %2$s, waiting for payment. Only people working there can move it.'],
        'elsewhere_payment_station' => ['Liegt schon bei %2$s und wartet auf die Zahlung. Verschieben kann nur, wer dort arbeitet.', 'Already at %2$s, waiting for payment. Only people working there can move it.'],
        'no_station' => ['Liegt an keiner Station, die du bearbeiten darfst.', 'Not at a station you can work on.'],
        'shipped' => ['Schon versendet. Ändern geht nur über eine Reklamation.', 'Already shipped. Changes only via a complaint.'],
        'closed' => ['Abgeschlossen.', 'Closed.'],
        'no_right' => ['Dir fehlt das Recht zum Verschieben.', 'You do not have the right to move positions.'],
        'no_user' => ['Nur für angemeldete Benutzer.', 'Only for signed-in users.'],
        'fetch_customer' => ['Wartet auf den Kunden (Datenanfrage offen). Zu dir holen geht erst danach.', 'Waiting for the customer (open data request). Bring to me only afterwards.'],
        'fetch_supplier' => ['Liegt beim Lieferanten. Dafür gibt es „Lieferant wechseln“.', 'At the supplier. Use “Change supplier” instead.'],
        'no_origin' => ['Kam nicht von einer anderen Station.', 'Did not come from another station.'],
    ];

    /** Warnung beim Holen, wenn an der Quelle schon gearbeitet wird (5.34.15): mit bzw. ohne Person */
    public const FETCH_WARNING = [
        'Daran wird gerade gearbeitet: %1$s, %2$s. Trotzdem zu dir holen?', 'Someone is working on it: %1$s, %2$s. Bring it to you anyway?',
    ];
    public const FETCH_WARNING_STATION = ['Daran wird gerade gearbeitet: %1$s. Trotzdem zu dir holen?', 'Someone is working on it: %1$s. Bring it to you anyway?'];

    /**
     * Hinweis am Ziel der Datenprüfung (Ausführung `artwork_direct`), ab 1.53.6 mit dem Namen der Station und nur, wenn die Position aus der
     * Produktion bzw. dem Versand kommt (aktueller Abschnitt): Abschnitt => [de-DE, en-GB], `%s` = Stationsname.
     */
    public const ARTWORK_HINTS = [
        'production' => ['Kommt direkt an „%s“. Die Produktion wartet so lange.', 'Goes straight to “%s”. Production waits until then.'],
        'shipping' => ['Kommt direkt an „%s“. Der Versand wartet so lange.', 'Goes straight to “%s”. Shipping waits until then.'],
    ];

    public const HINTS = [
        self::KIND_SERVICE => 'Die Position wird angehalten; der Kundenservice bekommt eine Aufgabe.',
        self::KIND_REROUTE => 'Lieferant wechseln bitte über „Lieferant wechseln“ im Menü „⋯“.',
        self::KIND_TASK => 'Die Bestellung geht als Aufgabe an diesen Arbeitsplatz.',
    ];

    /** Datenfreigabe erteilt: ab `awaiting_payment` (Daten geprüft, nur die Zahlung fehlt → Sicherung `payment_open`). */
    private const RELEASED = [
        PositionState::AWAITING_PAYMENT, PositionState::RELEASED, PositionState::SUPPLIER_ORDERED, PositionState::IN_PRODUCTION,
        PositionState::READY_TO_SHIP, PositionState::SHIPPED, PositionState::DELIVERED,
    ];

    /**
     * Abschnitt einer Station: Schritt im Weg, der sie in `stationIds` trägt → `setStationSection` des Eigentümers → `section` des
     * Typs; sonst null (5.34.6).
     *
     * @param array<string, mixed>|null $path
     * @param array<string, string> $stationSections
     */
    public static function section(string $stationId, ?array $path, array $stationSections, ?string $typeSection): ?string
    {
        foreach ($path['steps'] ?? [] as $step) {
            if (\in_array($stationId, $step['stationIds'] ?? [], true)) {
                return $step['section'];
            }
        }
        $section = $stationSections[$stationId] ?? $typeSection;

        return \in_array($section, PathRules::SECTIONS, true) ? $section : null;
    }

    /**
     * Quelle einer Verschiebung (5.34.2): Arbeitsplätze, die die aktuelle Station enthalten und die der Benutzer bearbeiten darf; ist
     * `$requested` darunter, nur er. Chef/Admin: der angefragte bzw. alle mit der aktuellen Station (darf ohnehin überall hin).
     *
     * @param list<string> $currentStationIds
     * @param list<array<string, mixed>> $editWorkspaces Arbeitsplätze, die der Benutzer bearbeiten darf
     * @param list<array<string, mixed>> $workspaces alle aktiven
     *
     * @return list<array<string, mixed>>
     */
    public static function sources(array $currentStationIds, array $editWorkspaces, ?string $requested, bool $chef, array $workspaces): array
    {
        $pool = $chef ? $workspaces : $editWorkspaces;
        if ($chef && $requested !== null) {
            foreach ($pool as $workspace) {
                if ($workspace['id'] === $requested) {
                    return [$workspace];
                }
            }
        }
        $sources = array_values(array_filter($pool, static fn (array $workspace): bool => array_intersect($currentStationIds, $workspace['stationIds']) !== []));
        foreach ($sources as $workspace) {
            if ($workspace['id'] === $requested) {
                return [$workspace];
            }
        }

        return $sources;
    }

    /**
     * Darf der Benutzer die Position verschieben (1.53.5, `canMove` in `GET /order/{id}/actions`)? Gleiche Regel wie
     * `move-targets`: Recht zum Verschieben und eine Quelle (sources()); Chef/Admin braucht keine Quelle (sonst `no_source`).
     *
     * @param list<string> $currentStationIds
     * @param list<array<string, mixed>> $editWorkspaces Arbeitsplätze, die der Benutzer bearbeiten darf
     */
    public static function canMove(array $currentStationIds, array $editWorkspaces, bool $chef, bool $mayMove): bool
    {
        return $mayMove && ($chef || self::sources($currentStationIds, $editWorkspaces, null, false, $editWorkspaces) !== []);
    }

    /**
     * Quelle bei `level = order` (5.34.7): ohne aktuelle Station der angefragte Arbeitsplatz bzw. alle, die der Benutzer bearbeiten darf.
     *
     * @param list<array<string, mixed>> $editWorkspaces
     *
     * @return list<array<string, mixed>>
     */
    public static function orderSources(array $editWorkspaces, ?string $requested): array
    {
        foreach ($editWorkspaces as $workspace) {
            if ($workspace['id'] === $requested) {
                return [$workspace];
            }
        }

        return $editWorkspaces;
    }

    /**
     * Erlaubte Ziele (5.34.2): eigene Stationen jeder Quelle, `moveToAll`, Regeln mit `scope` all/stations/path; Chef/Admin alle.
     * Ergebnis Station-ID => Arbeitsplatz-ID (der erste, über den das Ziel erlaubt ist, für die Anzeige).
     *
     * @param list<array<string, mixed>> $sources
     * @param list<array<string, mixed>> $workspaces alle aktiven, in Reihenfolge
     * @param list<array<string, mixed>> $rules
     * @param list<string> $pathStationIds Stationen des nächsten offenen Schritts im Weg (für `scope = path`)
     *
     * @return array<string, string>
     */
    public static function allowed(array $sources, array $workspaces, array $rules, array $pathStationIds, bool $chef): array
    {
        $byId = [];
        foreach ($workspaces as $workspace) {
            $byId[$workspace['id']] = $workspace;
        }
        $result = [];
        $add = static function (array $workspace, array $stationIds) use (&$result): void {
            foreach ($stationIds as $stationId) {
                if (\in_array($stationId, $workspace['stationIds'], true)) {
                    $result[$stationId] ??= $workspace['id'];
                }
            }
        };
        if ($chef) {
            foreach ($workspaces as $workspace) {
                $add($workspace, $workspace['stationIds']);
            }

            return $result;
        }
        foreach ($sources as $source) {
            $add($source, $source['stationIds']);
        }
        foreach ($sources as $source) {
            if (!empty($source['moveToAll'])) {
                foreach ($workspaces as $workspace) {
                    $add($workspace, $workspace['stationIds']);
                }
                continue;
            }
            foreach ($rules as $rule) {
                $to = $byId[$rule['toWorkspaceId']] ?? null;
                if ($rule['fromWorkspaceId'] !== $source['id'] || $to === null) {
                    continue;
                }
                $add($to, match ($rule['scope']) {
                    'stations' => array_values((array) ($rule['stationIds'] ?? [])),
                    'path' => $pathStationIds,
                    default => $to['stationIds'],
                });
            }
        }

        return $result;
    }

    /**
     * Stationen des nächsten offenen Schritts nach dem aktuellen (`scope = path`); ohne aktuellen Schritt der erste offene.
     *
     * @param array<string, mixed> $path
     *
     * @return list<string>
     */
    public static function nextStepStations(array $path): array
    {
        $after = $path['current'] === null;
        foreach ($path['steps'] as $step) {
            if ($step['key'] === $path['current']) {
                $after = true;
                continue;
            }
            if ($after && !\in_array($step['state'], ['done', 'skipped'], true) && $step['stationIds'] !== []) {
                return $step['stationIds'];
            }
        }

        return [];
    }

    /**
     * Ausführungsart je Ziel (5.34.6).
     *
     * @param array<string, mixed> $station
     * @param array<string, mixed> $path
     */
    public static function kind(array $station, ?string $section, array $path): string
    {
        $current = PathRules::currentStep($path);
        $currentSection = $current['section'] ?? null;
        if ($station['typeKey'] === 'ordo.supplier' || ($section === 'sourcing' && $currentSection !== 'sourcing')) {
            return self::KIND_REROUTE;
        }
        if ($current !== null && $section !== null && $section === $currentSection) {
            return self::isEarlier($station['id'], $path) ? self::KIND_BACK : self::KIND_MOVE;
        }

        return match ($section) {
            'artwork' => self::KIND_ARTWORK,
            'service' => self::KIND_SERVICE,
            default => self::KIND_RELOCATE,
        };
    }

    /** Trägt irgendein Schritt des Wegs die Station? */
    public static function inPath(string $stationId, array $path): bool
    {
        foreach ($path['steps'] as $step) {
            if (\in_array($stationId, $step['stationIds'], true)) {
                return true;
            }
        }

        return false;
    }

    /** Liegt die Station in einem Schritt vor dem aktuellen? */
    public static function isEarlier(string $stationId, array $path): bool
    {
        foreach ($path['steps'] as $step) {
            if ($step['key'] === $path['current']) {
                return false;
            }
            if (\in_array($stationId, $step['stationIds'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Gruppe eines Ziels (5.34.8a): `same` = `alternatives` des aktuellen Schritts, `back` = frühere Schritte bzw. Abschnitte,
     * sonst `handover`.
     */
    public static function group(string $stationId, ?string $section, array $path): string
    {
        $current = PathRules::currentStep($path);
        if ($current !== null && \in_array($stationId, $current['alternatives'] ?? [], true)) {
            return self::GROUP_SAME;
        }
        if (self::isEarlier($stationId, $path)) {
            return self::GROUP_BACK;
        }
        $from = array_search($current['section'] ?? null, PathRules::SECTIONS, true);
        $to = array_search($section, PathRules::SECTIONS, true);

        return $from !== false && $to !== false && $to < $from ? self::GROUP_BACK : self::GROUP_HANDOVER;
    }

    /**
     * Ist die Produktion der Position abgeschlossen (1.53.6)? Stand `ready_to_ship` (auch angehalten von dort) oder alle Schritte im
     * Abschnitt `production` erledigt bzw. übersprungen (mindestens einer). Dann nimmt keine Produktions-Station sie mehr an (Opus lehnt
     * mit „Die Produktion ist abgeschlossen“ ab); der Kundenservice lässt Ersatz produzieren.
     *
     * @param array<string, mixed> $position
     * @param array<string, mixed> $path
     */
    public static function productionDone(array $position, array $path): bool
    {
        if (PathRules::effectiveState($position) === PositionState::READY_TO_SHIP) {
            return true;
        }
        $steps = array_values(array_filter($path['steps'] ?? [], static fn (array $step): bool => ($step['section'] ?? null) === 'production'));

        return $steps !== [] && array_filter($steps, static fn (array $step): bool => !\in_array($step['state'] ?? null, ['done', 'skipped'], true)) === [];
    }

    /**
     * Hinweis am Ziel der Datenprüfung (1.53.6): `{de-DE, en-GB}` mit dem Stationsnamen, nur aus Produktion bzw. Versand, sonst null.
     *
     * @return array{de-DE: string, en-GB: string}|null
     */
    public static function artworkHint(string $stationName, ?string $currentSection): ?array
    {
        $texts = self::ARTWORK_HINTS[$currentSection ?? ''] ?? null;

        return $texts !== null ? ['de-DE' => \sprintf($texts[0], $stationName), 'en-GB' => \sprintf($texts[1], $stationName)] : null;
    }

    /**
     * „Zurück an Absender“ (1.53.6): Nimmt die Absender-Station grundsätzlich nichts an (`not_accepted`, auch vom Eigentümer, z. B. eine
     * Liste von Vectura), stellt Ordo den Stand von vor der Verschiebung wieder her wie beim Rückgängig, statt mit 400 abzulehnen.
     * Andere Sperren (Zahlung, Freigabe, Halt …) gelten weiter.
     *
     * @param array<string, mixed>|null $target Ziel aus targets() zur Absender-Station (null = fehlt, z. B. weil sie nichts annimmt)
     */
    public static function returnRestores(?array $target): bool
    {
        return $target !== null && empty($target['enabled']) && self::refuses($target);
    }

    /**
     * Gar nicht verschiebbar (5.34.5 `shipped`): versendet, zugestellt, storniert oder abgeschlossen.
     *
     * @return array{code: string, text: string}|null
     */
    public static function notMovable(array $position): ?array
    {
        return \in_array($position['state'] ?? null, PositionState::FINISHED, true) ? self::reason('shipped') : null;
    }

    /**
     * Sicherung für ein Ziel (5.34.5), in dieser Reihenfolge; null = frei. Stationen derselben Arbeit (`alternatives`) sperrt Ordo nie.
     *
     * `$ctx`: `editor` (bool, Umleiten), `paymentCleared` (bool, Zahlungstor frei), `openApproval` (bool, offene Kundenfreigabe in
     * Proba), `blocks` (Station-ID => {code, text} des Eigentümers).
     *
     * @param array<string, mixed> $position
     * @param array<string, mixed> $station
     * @param array<string, mixed> $ctx
     *
     * @return array{code: string, text: string}|null
     */
    public static function blocked(array $position, array $station, ?string $section, string $kind, bool $alternative, array $ctx): ?array
    {
        if ($alternative) {
            return null;
        }
        // Shop-Test 25.12.: ohne bekannten Abschnitt (weder Weg noch `setStationSection` noch Typ-`section`, z. B. Listen der
        // Buchhaltung oder Stationen eines Plugins vor 1.52) weiß Ordo nicht, was Verschieben dorthin bedeutet → nimmt nichts an
        if ($section === null || empty($station['available']) || empty($station['acceptsMove'])) {
            return self::reason('not_accepted');
        }
        if ($kind === self::KIND_REROUTE && empty($ctx['editor'])) {
            return self::reason('reroute_privilege');
        }
        $early = \in_array($section, ['service', 'artwork'], true);
        if (!empty($position['openArtworkRequest']) && !$early) {
            return self::reason('artwork_request_open');
        }
        if (($position['state'] ?? null) === PositionState::ON_HOLD && empty($position['holdByMoveId']) && empty($position['openArtworkRequest']) && !$early) {
            $reason = trim((string) ($position['holdReason'] ?? ''));

            return ['code' => 'on_hold', 'text' => self::TEXTS['on_hold'] . ($reason !== '' ? ': ' . mb_substr($reason, 0, 160) : '') . '.'];
        }
        if ($section === 'production' && !empty($ctx['productionDone'])) {
            return self::reason('production_done');
        }
        $late = \in_array($section, ['production', 'shipping'], true);
        $state = PathRules::effectiveState($position);
        if ($late && (!\in_array($state, self::RELEASED, true) || !empty($ctx['openApproval']))) {
            return self::reason('artwork_not_released');
        }
        // dieselbe Prüfung wie die Freigabe nach der Auftragsannahme (5.28); eine Position hinter dem Tor hat es schon passiert
        if ($late && empty($ctx['paymentCleared']) && !PaymentGateService::behindGate((string) $state)) {
            return self::reason('payment_open');
        }
        $owner = $ctx['blocks'][$station['id']] ?? null;

        return \is_array($owner) ? ['code' => (string) $owner['code'], 'text' => (string) $owner['text']] : null;
    }

    /**
     * Ziele einer Position, gruppiert (Antwort 5.34.8a ohne `source`, `reasons`, `moveIn`).
     *
     * @param array<string, mixed> $position
     * @param array<string, mixed> $path
     * @param list<array<string, mixed>> $stations aktive Stationen (Reihenfolge der Einrichtung)
     * @param array<string, string> $allowed Station-ID => Arbeitsplatz-ID (allowed())
     * @param array<string, array<string, mixed>> $workspaces Arbeitsplatz-ID => Arbeitsplatz
     * @param array<string, mixed> $ctx wie blocked(), dazu `sections` (setStationSection), `warnings` (Station-ID => {code, text}),
     *                                   `waiting` (Station-ID => int|null), `currentStationIds`
     *
     * @return array{movable: bool, reason?: array{code: string, text: string}, groups: list<array<string, mixed>>}
     */
    public static function targets(array $position, array $path, array $stations, array $allowed, array $workspaces, array $ctx): array
    {
        $stop = self::notMovable($position);
        if ($stop !== null) {
            return ['movable' => false, 'reason' => $stop, 'groups' => []];
        }
        $current = PathRules::currentStep($path);
        $ctx['productionDone'] ??= self::productionDone($position, $path);
        $exclude = (array) ($ctx['currentStationIds'] ?? ($current['stationIds'] ?? []));
        $groups = array_fill_keys(self::GROUPS, []);
        $rerouted = [];
        foreach ($stations as $station) {
            $id = $station['id'];
            if (!isset($allowed[$id]) || \in_array($id, $exclude, true) || ($station['kind'] ?? 'flow') === 'overview') {
                continue;
            }
            $workspace = $workspaces[$allowed[$id]] ?? null;
            $section = self::section($id, $path, (array) ($ctx['sections'] ?? []), $station['typeSection'] ?? null);
            $kind = self::kind($station, $section, $path);
            // 1.53.3: Lieferanten-Stationen (Umleiten) sind kein Ziel mehr, für alle Rollen; Lieferant wechseln läuft über „⋯“.
            // `_rerouted` merkt sie nur für die Ablehnung in `POST /move` (Text wie bisher), nie in der Antwort.
            if ($kind === self::KIND_REROUTE) {
                $rerouted[] = $id;
                continue;
            }
            $alternative = $current !== null && \in_array($id, $current['alternatives'] ?? [], true);
            $blocked = self::blocked($position, $station, $section, $kind, $alternative, $ctx);
            // Shop-Test 25.12.: Ordo-Stationen zeigen Positionen nach ihrem Stand; im selben Abschnitt erreicht Ordo nur Stationen eines
            // Schritts im Weg (sonst liefe die Verschiebung ins Leere, z. B. Auftragsannahme → Lagerprüfung)
            if ($blocked === null && !$alternative && \in_array($kind, [self::KIND_MOVE, self::KIND_BACK], true)
                && ($station['plugin'] ?? null) === 'ordo' && !self::inPath($id, $path)) {
                $blocked = self::reason('not_accepted');
            }
            $target = [
                'stationId' => $id,
                'name' => $station['name'],
                'workspaceId' => $workspace['id'] ?? null,
                'workspaceName' => $workspace['name'] ?? null,
                'waiting' => $ctx['waiting'][$id] ?? null,
                'enabled' => $blocked === null,
                'section' => $section,
                'execution' => $kind,
            ];
            if ($blocked !== null) {
                $target['blocked'] = $blocked;
            } elseif (isset($ctx['warnings'][$id])) {
                $target['warning'] = ['code' => (string) $ctx['warnings'][$id]['code'], 'text' => (string) $ctx['warnings'][$id]['text']];
            }
            $hint = $kind === self::KIND_ARTWORK ? self::artworkHint((string) $station['name'], $current['section'] ?? null) : (self::HINTS[$kind] ?? null);
            if ($hint !== null) {
                $target['hint'] = $hint;
            }
            $groups[self::group($id, $section, $path)][] = $target + ['_order' => [(int) ($workspace['position'] ?? 0), (int) ($station['position'] ?? 0)]];
        }
        usort($groups[self::GROUP_HANDOVER], static fn (array $a, array $b): int => $a['_order'] <=> $b['_order']);
        $direct = array_merge(self::pathStationIds($path), self::comingAlternatives($path));
        $sourceWorkspaceIds = array_values(array_unique(array_values(array_intersect_key($allowed, array_flip($exclude)))));

        return self::markMore(['movable' => true, 'groups' => self::groups($groups)], $direct, $workspaces, $sourceWorkspaceIds)
            + ['_rerouted' => $rerouted];
    }

    /**
     * Alle Stationen des Wegs, frühere, aktuelle und kommende Schritte (1.53.3, Grundlage für `more: false`).
     *
     * @param array<string, mixed> $path
     *
     * @return list<string>
     */
    public static function pathStationIds(array $path): array
    {
        $ids = [];
        foreach ($path['steps'] ?? [] as $step) {
            array_push($ids, ...array_map('strval', (array) ($step['stationIds'] ?? [])));
        }

        return array_values(array_unique($ids));
    }

    /**
     * `alternatives` des aktuellen und der kommenden Schritte (1.53.3): dieselbe Arbeit an einer anderen Maschine, auch für den
     * nächsten Schritt (z. B. an RIP: Druck an Mimaki C statt A+B). Ohne aktuellen Schritt alle.
     *
     * @param array<string, mixed> $path
     *
     * @return list<string>
     */
    public static function comingAlternatives(array $path): array
    {
        $ids = [];
        $from = ($path['current'] ?? null) === null;
        foreach ($path['steps'] ?? [] as $step) {
            $from = $from || $step['key'] === $path['current'];
            if ($from) {
                array_push($ids, ...array_map('strval', (array) ($step['alternatives'] ?? [])));
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Feld `more` je Ziel (1.53.3): `false` = direkt im Fenster, `true` = eingeklappt unter „Weitere Ziele“. Direkt sind
     * - jede Station aus `$direct` (Weg der Position bzw. Vereinigung der Wege, dazu comingAlternatives()),
     * - je anderem Arbeitsplatz genau ein Einstieg, wenn dort keine Station aus `$direct` als Ziel vorkommt: die erste freie Station
     *   in der Reihenfolge des Arbeitsplatzes, sonst die erste, die Verschiebungen grundsätzlich annimmt (gesperrt nur aus einem
     *   Grund der Position, z. B. Zahlung offen). Die Quell-Arbeitsplätze bekommen keinen Einstieg.
     * Eine Station aus `$direct`, die grundsätzlich nichts annimmt (`not_accepted`), bleibt eingeklappt und zählt nicht als Einstieg.
     * Alles andere ist `true`, gesperrt oder frei. Nur aus Daten (Weg, Reihenfolge, Sperrcode), nie aus Namen.
     *
     * @param array<string, mixed> $result Ergebnis mit `groups`
     * @param list<string> $direct
     * @param array<string, array<string, mixed>> $workspaces Arbeitsplatz-ID => Arbeitsplatz (`stationIds` in Reihenfolge)
     * @param list<string> $sourceWorkspaceIds
     *
     * @return array<string, mixed>
     */
    public static function markMore(array $result, array $direct, array $workspaces, array $sourceWorkspaceIds = []): array
    {
        $direct = array_flip($direct);
        $flat = [];
        $covered = [];
        foreach ($result['groups'] ?? [] as $group) {
            foreach ($group['targets'] as $target) {
                $id = $target['stationId'];
                $flat[$id] = $target;
                if (isset($direct[$id]) && self::refuses($target)) {
                    unset($direct[$id]);
                } elseif (isset($direct[$id]) && ($target['workspaceId'] ?? null) !== null) {
                    $covered[$target['workspaceId']] = true;
                }
            }
        }
        foreach ($workspaces as $workspaceId => $workspace) {
            $workspaceId = (string) ($workspace['id'] ?? $workspaceId);
            if (isset($covered[$workspaceId]) || \in_array($workspaceId, $sourceWorkspaceIds, true)) {
                continue;
            }
            $entry = null;
            foreach ((array) ($workspace['stationIds'] ?? []) as $stationId) {
                $target = $flat[$stationId] ?? null;
                if ($target === null || ($target['workspaceId'] ?? null) !== $workspaceId) {
                    continue;
                }
                if (!empty($target['enabled'])) {
                    $entry = $stationId;
                    break;
                }
                $entry ??= self::refuses($target) ? null : $stationId;
            }
            if ($entry !== null) {
                $direct[$entry] = true;
            }
        }
        // 1.53.6: fertig produziert → je Arbeitsplatz nur eine gesperrte Zeile direkt (die erste in seiner Reihenfolge), nicht jede Maschine
        $done = [];
        foreach ($flat as $id => $target) {
            if (($target['blocked']['code'] ?? null) === 'production_done') {
                unset($direct[$id]);
                $done[(string) ($target['workspaceId'] ?? '')][] = $id;
            }
        }
        $orderOf = [];
        foreach ($workspaces as $key => $workspace) {
            $orderOf[(string) ($workspace['id'] ?? $key)] = array_values((array) ($workspace['stationIds'] ?? []));
        }
        foreach ($done as $workspaceId => $ids) {
            $order = $orderOf[$workspaceId] ?? [];
            usort($ids, static fn (string $a, string $b): int => (array_search($a, $order, true) === false ? \PHP_INT_MAX : array_search($a, $order, true))
                <=> (array_search($b, $order, true) === false ? \PHP_INT_MAX : array_search($b, $order, true)));
            $direct[$ids[0]] = true;
        }
        foreach ($result['groups'] ?? [] as $g => $group) {
            foreach ($group['targets'] as $t => $target) {
                $result['groups'][$g]['targets'][$t]['more'] = !isset($direct[$target['stationId']]);
            }
        }

        return $result;
    }

    /** Nimmt die Station grundsätzlich nichts an (`not_accepted`, auch vom Eigentümer `owner:not_accepted`)? */
    private static function refuses(array $target): bool
    {
        $code = (string) ($target['blocked']['code'] ?? '');

        return $code === 'not_accepted' || str_ends_with($code, ':not_accepted');
    }

    /**
     * Ziele bei `level = order` (5.34.7): nur erlaubte, annehmende Stationen, alle als `handover`, Ausführung `task`.
     * Ab 1.53.3 ohne Lieferanten-Stationen (`ordo.supplier` bzw. Abschnitt `sourcing`, wie kind() ohne Weg) und mit `more`:
     * direkt sind die Stationen aus `$pathStationIds` (Vereinigung der Wege aller Positionen) und je Arbeitsplatz ein Einstieg.
     *
     * @param list<string> $pathStationIds
     * @param list<array<string, mixed>> $stations
     * @param array<string, string> $allowed
     * @param array<string, array<string, mixed>> $workspaces
     * @param array<string, int|null> $waiting
     *
     * @return array{movable: bool, groups: list<array<string, mixed>>}
     */
    public static function orderTargets(array $stations, array $allowed, array $workspaces, array $waiting, array $sourceStationIds = [], array $pathStationIds = []): array
    {
        $list = [];
        $rerouted = [];
        foreach ($stations as $station) {
            $id = $station['id'];
            if (!isset($allowed[$id]) || ($station['kind'] ?? 'flow') === 'overview' || \in_array($id, $sourceStationIds, true)) {
                continue;
            }
            if (self::kind($station, $station['typeSection'] ?? null, ['current' => null, 'steps' => []]) === self::KIND_REROUTE) {
                $rerouted[] = $id;
                continue;
            }
            $workspace = $workspaces[$allowed[$id]] ?? null;
            $blocked = empty($station['available']) || empty($station['acceptsMove']) ? self::reason('not_accepted') : null;
            $list[] = ['stationId' => $id, 'name' => $station['name'], 'workspaceId' => $workspace['id'] ?? null, 'workspaceName' => $workspace['name'] ?? null,
                'waiting' => $waiting[$id] ?? null, 'enabled' => $blocked === null, 'section' => $station['typeSection'] ?? null, 'execution' => self::KIND_TASK,
                'hint' => self::HINTS[self::KIND_TASK], '_order' => [(int) ($workspace['position'] ?? 0), (int) ($station['position'] ?? 0)]]
                + ($blocked !== null ? ['blocked' => $blocked] : []);
        }
        usort($list, static fn (array $a, array $b): int => $a['_order'] <=> $b['_order']);
        $sourceWorkspaceIds = array_values(array_unique(array_values(array_intersect_key($allowed, array_flip($sourceStationIds)))));

        return self::markMore(['movable' => true, 'groups' => self::groups([self::GROUP_HANDOVER => $list])], $pathStationIds, $workspaces, $sourceWorkspaceIds)
            + ['_rerouted' => $rerouted];
    }

    /**
     * Mehrere Positionen zusammen (`POST /move-targets`): ein Ziel ist `enabled` nur, wenn es für alle gilt; `blockedFor` = Anzahl der
     * Positionen, für die es gesperrt ist oder fehlt. Ziele, die bei keiner Position vorkommen, fehlen.
     *
     * @param list<array<string, mixed>> $results je Position das Ergebnis von targets()
     *
     * @return array<string, mixed>
     */
    public static function combine(array $results): array
    {
        $count = \count($results);
        $merged = [];
        $rerouted = [];
        $groupOf = [];
        $seen = [];
        $movable = false;
        foreach ($results as $result) {
            if (!$result['movable']) {
                continue;
            }
            $movable = true;
            array_push($rerouted, ...($result['_rerouted'] ?? []));
            foreach ($result['groups'] as $group) {
                foreach ($group['targets'] as $target) {
                    $id = $target['stationId'];
                    $groupOf[$id] ??= $group['key'];
                    $merged[$id] ??= $target;
                    $seen[$id] = ($seen[$id] ?? 0) + ($target['enabled'] ? 1 : 0);
                    if (!$target['enabled'] && !isset($merged[$id]['blocked'])) {
                        $merged[$id]['blocked'] = $target['blocked'] ?? null;
                    }
                    if (isset($target['warning']) && !isset($merged[$id]['warning'])) {
                        $merged[$id]['warning'] = $target['warning'];
                    }
                    // 1.53.3: direkt, sobald es für eine der Positionen direkt ist
                    $merged[$id]['more'] = ($merged[$id]['more'] ?? true) && ($target['more'] ?? true);
                }
            }
        }
        $groups = array_fill_keys(self::GROUPS, []);
        foreach ($merged as $id => $target) {
            $target['blockedFor'] = $count - $seen[$id];
            $target['enabled'] = $target['blockedFor'] === 0;
            if ($target['enabled']) {
                unset($target['blocked']);
            }
            $groups[$groupOf[$id]][] = $target;
        }
        if (!$movable) {
            $first = $results[0]['reason'] ?? self::reason('shipped');

            return ['movable' => false, 'reason' => $first, 'groups' => []];
        }

        return ['movable' => true, 'groups' => self::groups($groups), '_rerouted' => array_values(array_unique($rerouted))];
    }

    /** @return array{code: string, text: string} */
    public static function reason(string $code): array
    {
        return ['code' => $code, 'text' => self::TEXTS[$code] ?? $code];
    }

    /**
     * Ziel aus der berechneten Liste (für `POST /move`): null = keine Regel erlaubt es (403).
     *
     * @param array<string, mixed> $targets Ergebnis von targets()
     *
     * @return array<string, mixed>|null
     */
    public static function find(array $targets, string $stationId): ?array
    {
        foreach ($targets['groups'] ?? [] as $group) {
            foreach ($group['targets'] as $target) {
                if ($target['stationId'] === $stationId) {
                    return $target + ['group' => $group['key']];
                }
            }
        }

        return null;
    }

    /**
     * Grund prüfen (5.34.3): nie Pflicht; ein angegebener Grund muss aktiv sein und für die Quelle gelten.
     *
     * @param list<array<string, mixed>> $reasons alle Gründe `{id, label, active, workspaceIds}`
     * @param list<string> $sourceWorkspaceIds
     *
     * @return array<string, mixed>|null der Grund oder null ohne Angabe
     */
    public static function reasonFor(?string $reasonId, array $reasons, array $sourceWorkspaceIds): ?array
    {
        if ($reasonId === null) {
            return null;
        }
        foreach (self::reasonsFor($reasons, $sourceWorkspaceIds) as $reason) {
            if ($reason['id'] === $reasonId) {
                return $reason;
            }
        }
        throw new \DomainException('Diesen Grund gibt es nicht mehr. Bitte die Seite neu laden.');
    }

    /**
     * Aktive Gründe für die Quelle, nach `position` (`workspaceIds` null = überall).
     *
     * @param list<array<string, mixed>> $reasons
     * @param list<string> $sourceWorkspaceIds leer = keine Einschränkung bekannt (Chef ohne Quelle)
     *
     * @return list<array<string, mixed>>
     */
    public static function reasonsFor(array $reasons, array $sourceWorkspaceIds): array
    {
        // „Station abgeschaltet“ nur beim Abschalten einer Station (5.34.11), nicht in der normalen Auswahl (Shop-Test 25.12.)
        $list = array_values(array_filter($reasons, static fn (array $reason): bool => !empty($reason['active'])
            && (\is_array($reason['label']) ? ($reason['label']['de-DE'] ?? null) : $reason['label']) !== MoveDefaults::REASON_STATION_OFF
            && ($reason['workspaceIds'] === null || $sourceWorkspaceIds === [] || array_intersect($reason['workspaceIds'], $sourceWorkspaceIds) !== [])));
        usort($list, static fn (array $a, array $b): int => [(int) $a['position'], self::label($a['label'], 'de-DE')] <=> [(int) $b['position'], self::label($b['label'], 'de-DE')]);

        return $list;
    }

    /**
     * 5.34.4: Hat die Position die Zielstation einer offenen/begonnenen Verschiebung verlassen? Ja, wenn der aktuelle Schritt des Wegs
     * die Zielstation nicht mehr trägt (Weitergabe über ein Fach-Plugin, Freigabe, Statuswechsel, gesammelt verlegt). Ohne aktuellen
     * Schritt (Weg nicht lesbar) oder ohne Zielstation: nein.
     *
     * @param array<string, mixed>|null $currentStep
     */
    public static function leftTarget(?string $toStationId, ?array $currentStep): bool
    {
        if ($toStationId === null || $currentStep === null) {
            return false;
        }

        return !\in_array($toStationId, \is_array($currentStep['stationIds'] ?? null) ? $currentStep['stationIds'] : [], true);
    }

    /**
     * Quelle einer Verschiebung auf Bestellebene (1.53.1): `fromStationId` nur, wenn sie zum Quell-Arbeitsplatz gehört und aktiv ist.
     *
     * @param list<string> $workspaceStationIds
     * @param array<string, array<string, mixed>> $stationsById
     *
     * @return array{stationId: ?string, stationName: ?string}
     */
    public static function orderSourceStation(?string $fromStationId, array $workspaceStationIds, array $stationsById): array
    {
        if ($fromStationId === null || !\in_array($fromStationId, $workspaceStationIds, true) || !isset($stationsById[$fromStationId])) {
            return ['stationId' => null, 'stationName' => null];
        }

        return ['stationId' => $fromStationId, 'stationName' => (string) $stationsById[$fromStationId]['name']];
    }

    /**
     * Erste Station eines Arbeitsplatzes in seiner Reihenfolge, die es (aktiv, nicht ausgeblendet) gibt; Ausweichziel für
     * „Zurück an Absender“ ohne alte Station (1.53.1).
     *
     * @param list<string> $workspaceStationIds
     * @param array<string, array<string, mixed>> $stationsById
     */
    public static function firstStationOf(array $workspaceStationIds, array $stationsById): ?string
    {
        foreach ($workspaceStationIds as $stationId) {
            if (isset($stationsById[$stationId])) {
                return $stationId;
            }
        }

        return null;
    }

    /** `getReason()` an den Eigentümer (1.52.1): nur Grund und Freitext („Grund – Text“), leer ohne beides. */
    public static function ownerReason(?string $reasonLabel, ?string $text): string
    {
        return implode(' – ', array_filter([$reasonLabel, $text], static fn (?string $part): bool => $part !== null && trim($part) !== ''));
    }

    /** Text in der Sprache des Benutzers (`de-DE`/`en-GB`), Rückfall Deutsch. */
    public static function label(mixed $label, string $locale): string
    {
        if (!\is_array($label)) {
            return (string) $label;
        }

        return (string) ($label[$locale] ?? $label['de-DE'] ?? reset($label) ?: '');
    }

    /**
     * Regeln aus `POST /move/rules` prüfen: bekannte Arbeitsplätze, kein Paar doppelt, nicht auf sich selbst, `scope` bekannt,
     * `stationIds` nur bei `stations` und nur Stationen des Ziel-Arbeitsplatzes.
     *
     * @param mixed $rules
     * @param array<string, list<string>> $workspaceStations Arbeitsplatz-ID => Stations-IDs (alle, auch inaktive)
     *
     * @return list<array{fromWorkspaceId: string, toWorkspaceId: string, scope: string, stationIds: list<string>|null}>
     */
    public static function normalizeRules(mixed $rules, array $workspaceStations): array
    {
        if (!\is_array($rules)) {
            throw new \DomainException('Bitte die Regeln als Liste senden.');
        }
        $result = [];
        foreach ($rules as $rule) {
            $from = \is_array($rule) ? strtolower((string) ($rule['fromWorkspaceId'] ?? '')) : '';
            $to = \is_array($rule) ? strtolower((string) ($rule['toWorkspaceId'] ?? '')) : '';
            $scope = \is_array($rule) ? (string) ($rule['scope'] ?? '') : '';
            if (!isset($workspaceStations[$from], $workspaceStations[$to])) {
                throw new \DomainException('Einen Arbeitsplatz aus den Regeln gibt es nicht mehr. Bitte die Seite neu laden.');
            }
            if ($from === $to) {
                continue; // eigene Stationen gelten immer, ohne Zeile
            }
            if (!\in_array($scope, self::SCOPES, true)) {
                throw new \DomainException('Bitte je Regel „alle Stationen“, „nur erste Station des Wegs“ oder „ausgewählte Stationen“ wählen.');
            }
            $stationIds = null;
            if ($scope === 'stations') {
                $stationIds = array_values(array_unique(array_map(static fn (mixed $id): string => strtolower((string) $id), (array) ($rule['stationIds'] ?? []))));
                if ($stationIds === [] || array_diff($stationIds, $workspaceStations[$to]) !== []) {
                    throw new \DomainException('Bitte bei „ausgewählte Stationen“ mindestens eine Station des Ziel-Arbeitsplatzes wählen.');
                }
            }
            $result[$from . '>' . $to] = ['fromWorkspaceId' => $from, 'toWorkspaceId' => $to, 'scope' => $scope, 'stationIds' => $stationIds];
        }

        return array_values($result);
    }

    /**
     * Kennzeichen beim Empfänger (5.34.4 `moveIn`) aus einem Datensatz `ld_ordo_move` (Felder wie die Entity), solange `open`/`started`.
     *
     * @param array<string, mixed>|null $move
     *
     * @return array<string, mixed>|null
     */
    public static function moveIn(?array $move, bool $canUndo, bool $canReturn): ?array
    {
        if ($move === null || !\in_array($move['state'] ?? null, ['open', 'started'], true)) {
            return null;
        }

        return [
            'moveId' => $move['id'],
            'fromWorkspaceName' => $move['fromWorkspaceName'] ?? null,
            'fromStationName' => $move['fromStationName'] ?? null,
            // ab 1.53.6 (Wunsch Vectura): Ziel der Verschiebung; bei „Zurück an Absender“ die Ursprungsstation, dazu `returnOfMoveId`
            'toStationId' => $move['toStationId'] ?? null,
            'toStationName' => $move['toStationName'] ?? null,
            'returnOfMoveId' => $move['returnOfMoveId'] ?? null,
            // G19 (Gesamttest 25.12.): `fetch` = „Zu mir holen“ (userName hat geholt, from… ist die Station, an der die Position lag), sonst `move`
            'kind' => ($move['kind'] ?? null) === self::MOVE_KIND_FETCH ? self::MOVE_KIND_FETCH : self::MOVE_KIND_MOVE,
            'userName' => $move['userName'] ?? null,
            'reason' => $move['reasonLabel'] ?? null,
            'text' => $move['text'] ?? null,
            'at' => $move['createdAt'] ?? null,
            'canUndo' => $canUndo && $move['state'] === 'open' && ($move['execution']['kind'] ?? null) !== self::KIND_RESTORE,
            'canReturn' => $canReturn,
        ];
    }

    // ----------------------------------------------------------------------------------------------------------------------------
    // Werkzeugkasten (1.53.7, 5.34.15)

    /**
     * Stationen, an denen die Position schon lag (`fetchScope = visited`): Stationen erledigter Schritte im Weg und Absender-Stationen ihrer
     * Verschiebungen (Protokoll).
     *
     * @param array<string, mixed> $path
     * @param list<array<string, mixed>> $moves Verschiebungen der Position (`fromStationId`)
     *
     * @return list<string>
     */
    public static function visitedStations(array $path, array $moves): array
    {
        $ids = [];
        foreach ($path['steps'] ?? [] as $step) {
            if (($step['state'] ?? null) === 'done') {
                array_push($ids, ...array_map('strval', (array) ($step['stationIds'] ?? [])));
            }
        }
        foreach ($moves as $move) {
            // Rückgängig zählt nicht: Die Position lag nur kurz an der Station der aufgehobenen Verschiebung (Test 2610110, Lisa)
            if (!empty($move['undoOfMoveId'])) {
                continue;
            }
            if (\is_string($move['fromStationId'] ?? null) && $move['fromStationId'] !== '') {
                $ids[] = $move['fromStationId'];
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Arbeitsplätze des Benutzers, die die Position zu sich holen dürfen (`fetchScope`): nicht die, in denen sie schon liegt (das ist
     * Verschieben); `any` immer, `visited` nur, wenn sie schon an einer ihrer Stationen lag, `none` nie. Ist `$requested` darunter, nur er.
     *
     * @param list<array<string, mixed>> $editWorkspaces `{id, stationIds, fetchScope}`
     * @param list<string> $currentStationIds
     * @param list<string> $visitedStationIds visitedStations()
     *
     * @return list<array<string, mixed>>
     */
    public static function fetchWorkspaces(array $editWorkspaces, array $currentStationIds, array $visitedStationIds, ?string $requested = null): array
    {
        $result = [];
        foreach ($editWorkspaces as $workspace) {
            $stationIds = (array) ($workspace['stationIds'] ?? []);
            if ($stationIds === [] || array_intersect($currentStationIds, $stationIds) !== []) {
                continue;
            }
            $scope = (string) ($workspace['fetchScope'] ?? MoveDefaults::FETCH_VISITED);
            if ($scope === MoveDefaults::FETCH_ANY || ($scope === MoveDefaults::FETCH_VISITED && array_intersect($stationIds, $visitedStationIds) !== [])) {
                $result[] = $workspace;
            }
        }
        foreach ($result as $workspace) {
            if ($workspace['id'] === $requested) {
                return [$workspace];
            }
        }

        return $result;
    }

    /**
     * Sperre für „Zu mir holen“ (5.34.15) außer versendet/abgeschlossen (notMovable): offene Datenanfrage beim Kunden, Lieferanten-Station.
     *
     * @param array<string, mixed> $position
     * @param list<array<string, mixed>> $currentStations Stationen, an denen sie liegt (`typeKey`, `typeSection`)
     *
     * @return string|null Code aus TOOLBOX_TEXTS
     */
    public static function fetchBlocked(array $position, ?array $currentStep, array $currentStations): ?string
    {
        if (\in_array(PathRules::effectiveState($position), self::CUSTOMER_REQUEST_STATES, true)) {
            return 'fetch_customer';
        }
        foreach ($currentStations as $station) {
            if (($station['typeKey'] ?? null) === 'ordo.supplier' || ($station['typeSection'] ?? null) === 'sourcing') {
                return 'fetch_supplier';
            }
        }

        return ($currentStep['section'] ?? null) === 'sourcing' ? 'fetch_supplier' : null;
    }

    /**
     * `moveButton` ohne Texte (5.34.15): `mode` und Code des Grundes (nur bei `none`).
     *
     * @param array<string, mixed> $position
     *
     * @return array{mode: string, reason: ?string}
     */
    public static function moveButton(array $position, bool $user, bool $mayMove, bool $chef, bool $hasSource, bool $canFetch, ?string $fetchBlock, bool $atStation = true): array
    {
        $none = static fn (string $reason): array => ['mode' => self::MODE_NONE, 'reason' => $reason];
        if (!$user) {
            return $none('no_user');
        }
        if (!$mayMove) {
            return $none('no_right');
        }
        $state = $position['state'] ?? null;
        if (\in_array($state, [PositionState::SHIPPED, PositionState::DELIVERED], true)) {
            return $none('shipped');
        }
        if (\in_array($state, PositionState::FINISHED, true)) {
            return $none('closed');
        }
        if ($chef || $hasSource) {
            return ['mode' => self::MODE_MOVE, 'reason' => null];
        }
        if ($canFetch) {
            return $fetchBlock === null ? ['mode' => self::MODE_FETCH, 'reason' => null] : $none($fetchBlock);
        }

        if (!$atStation) {
            return $none('no_station');
        }

        return $none($state === PositionState::AWAITING_PAYMENT ? 'elsewhere_payment' : 'elsewhere');
    }

    /**
     * Ziel von „Zurückgeben“ (5.34.15): offene Verschiebung an die Position → deren Absender (`via: move`); sonst die Station des letzten
     * erledigten Schritts vor dem aktuellen (`via: path`), bei mehreren die zuletzt benutzte (Verschiebungen), sonst die erste. Nie eine Station,
     * an der sie gerade liegt.
     *
     * @param array<string, mixed>|null $openMove offene bzw. begonnene Verschiebung der Position (MoveInfoService::row())
     * @param array<string, mixed> $path
     * @param list<string> $currentStationIds
     * @param list<array<string, mixed>> $moves alle Verschiebungen der Position, älteste zuerst
     *
     * @return array{stationId: string, via: string, moveId: ?string, workspaceName: ?string, stationName: ?string}|null
     */
    public static function returnTarget(?array $openMove, array $path, array $currentStationIds, array $moves): ?array
    {
        if ($openMove !== null && \in_array($openMove['state'] ?? null, ['open', 'started'], true) && \is_string($openMove['fromStationId'] ?? null)
            && $openMove['fromStationId'] !== '' && !\in_array($openMove['fromStationId'], $currentStationIds, true)) {
            return ['stationId' => $openMove['fromStationId'], 'via' => self::VIA_MOVE, 'moveId' => $openMove['id'] ?? null,
                'workspaceName' => $openMove['fromWorkspaceName'] ?? null, 'stationName' => $openMove['fromStationName'] ?? null];
        }
        $last = null;
        foreach ($path['steps'] ?? [] as $step) {
            if (($path['current'] ?? null) !== null && $step['key'] === $path['current']) {
                break;
            }
            $ids = array_values(array_diff(array_map('strval', (array) ($step['stationIds'] ?? [])), $currentStationIds));
            if (($step['state'] ?? null) === 'done' && $ids !== []) {
                $last = $ids;
            }
        }
        if ($last === null) {
            return null;
        }
        $chosen = $last[0];
        foreach ($moves as $move) {
            foreach (['fromStationId', 'toStationId'] as $key) {
                if (\in_array($move[$key] ?? null, $last, true)) {
                    $chosen = $move[$key];
                }
            }
        }

        return ['stationId' => $chosen, 'via' => self::VIA_PATH, 'moveId' => null, 'workspaceName' => null, 'stationName' => null];
    }

    /**
     * `returnButton` ohne Texte (5.34.15): `enabled` nur bei `moveButton.mode = move` und einem Ziel; sonst Code des Grundes.
     *
     * @param array{mode: string, reason: ?string} $moveButton
     * @param array<string, mixed>|null $target returnTarget()
     * @param string|null $state Status der Position (wie bei moveButton)
     *
     * @return array{enabled: bool, reason: ?string}
     */
    public static function returnButton(array $moveButton, ?array $target, ?string $state = null): array
    {
        if ($moveButton['mode'] === self::MODE_NONE) {
            return ['enabled' => false, 'reason' => $moveButton['reason']];
        }
        if ($moveButton['mode'] === self::MODE_FETCH) {
            // derselbe Text wie beim grauen Verschieben-Knopf (N17): vor dem Zahlungstor mit „wartet auf die Zahlung“
            return ['enabled' => false, 'reason' => $state === PositionState::AWAITING_PAYMENT ? 'elsewhere_payment' : 'elsewhere'];
        }

        return $target === null ? ['enabled' => false, 'reason' => 'no_origin'] : ['enabled' => true, 'reason' => null];
    }

    /**
     * Text des Werkzeugkastens in der Sprache des Benutzers; `elsewhere` ohne Arbeitsplatz nur mit Station, ohne beides „keine Station“.
     */
    public static function toolboxText(?string $code, string $locale, ?string $workspaceName = null, ?string $stationName = null): ?string
    {
        if ($code === null) {
            return null;
        }
        if (\in_array($code, ['elsewhere', 'elsewhere_payment'], true) && ($workspaceName === null || $workspaceName === '')) {
            $code = ($stationName === null || $stationName === '') ? 'no_station' : $code . '_station';
        }
        $texts = self::TOOLBOX_TEXTS[$code] ?? [$code, $code];

        return \sprintf($texts[$locale === 'en-GB' ? 1 : 0], (string) $workspaceName, (string) $stationName);
    }

    /** Warnung „Daran wird gerade gearbeitet“ (5.34.15) mit Station und, wenn bekannt, Person. */
    public static function fetchWarning(string $stationName, ?string $person, string $locale): string
    {
        $index = $locale === 'en-GB' ? 1 : 0;

        return $person !== null && trim($person) !== '' ? \sprintf(self::FETCH_WARNING[$index], $stationName, trim($person))
            : \sprintf(self::FETCH_WARNING_STATION[$index], $stationName);
    }

    /**
     * Wird an der Position gerade gearbeitet? Aus dem zuletzt gemeldeten Ereignis „begonnen“ eines Fach-Plugins (`ld_ordo_position.work_started`,
     * MoveEventListener): ja, wenn sein Name auf `.started` endet (z. B. Opus „Schritt begonnen“); ein späteres „erledigt“, „angehalten“ usw.
     * überschreibt es, jede Verschiebung löscht es. Ordo kennt keine fremden Namen fest, nur diese Endung.
     *
     * @param array<string, mixed>|null $work `{event, plugin, at, by}`
     */
    public static function workInProgress(?array $work): bool
    {
        return \is_string($work['event'] ?? null) && str_ends_with($work['event'], '.started');
    }

    /**
     * `moveOut` (5.34.15): die offene bzw. begonnene Verschiebung weg von der bisherigen Station, für den, der vorher daran war.
     *
     * @param array<string, mixed>|null $move MoveInfoService::row()
     *
     * @return array{moveId: string, kind: string, byUserName: ?string, workspaceName: ?string, toStationName: ?string, reason: ?string, at: ?string}|null
     */
    public static function moveOut(?array $move): ?array
    {
        if ($move === null || !\in_array($move['state'] ?? null, ['open', 'started'], true)) {
            return null;
        }
        $reason = self::ownerReason($move['reasonLabel'] ?? null, $move['text'] ?? null);

        return [
            'moveId' => (string) $move['id'],
            'kind' => ($move['kind'] ?? null) === self::MOVE_KIND_FETCH ? self::MOVE_KIND_FETCH : self::MOVE_KIND_MOVE,
            'byUserName' => $move['userName'] ?? null,
            'workspaceName' => $move['toWorkspaceName'] ?? null,
            'toStationName' => $move['toStationName'] ?? null,
            'reason' => $reason !== '' ? $reason : null,
            'at' => $move['createdAt'] ?? null,
        ];
    }

    /** @param array<string, list<array<string, mixed>>> $groups */
    private static function groups(array $groups): array
    {
        $labels = [
            // 1.53.7: feste Wörter (BEGRIFFE-VERSCHIEBEN.md), vorher „Zurück an“ bzw. „Abgeben an“
            self::GROUP_BACK => ['de-DE' => 'Frühere Schritte', 'en-GB' => 'Earlier steps'],
            self::GROUP_SAME => ['de-DE' => 'Gleiche Arbeit, andere Maschine', 'en-GB' => 'Same work, other machine'],
            self::GROUP_HANDOVER => ['de-DE' => 'Andere Stationen', 'en-GB' => 'Other stations'],
        ];
        $result = [];
        foreach (self::GROUPS as $key) {
            if (($groups[$key] ?? []) === []) {
                continue;
            }
            $result[] = ['key' => $key, 'label' => $labels[$key], 'targets' => array_map(static function (array $target): array {
                unset($target['_order']);

                return $target;
            }, $groups[$key])];
        }

        return $result;
    }
}
