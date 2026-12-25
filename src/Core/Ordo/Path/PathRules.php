<?php

declare(strict_types=1);

namespace Lohndruckerei\Ordo\Core\Ordo\Path;

use Lohndruckerei\Ordo\Service\PositionState;

/**
 * Reine Regeln des Auftragswegs (Vertrag 1.22, admin-api.md 5.13.2/5.13.3), ohne Shopware testbar: Schritte prüfen, Ordos
 * Rückfall je Abschnitt aus dem Positionsstatus, Weg zusammensetzen und die Knöpfe (Regelweg, Ausnahmen, Fachaktionen) ableiten.
 *
 * Eine Position (`$position`) ist ein Array `{positionId, lineItemId, state, heldFrom, holdReason, target, supplierId,
 * supplierName, goodsIn, stockCheck, isStock, offPath, offPathInfo, openArtworkRequest}`; `heldFrom` = Status vor dem Anhalten.
 */
final class PathRules
{
    public const SECTIONS = ['service', 'artwork', 'sourcing', 'production', 'shipping'];

    /** Abschnitte, die immer Ordo gehören (Fach-Plugins melden hier nichts). */
    public const ORDO_SECTIONS = ['service', 'sourcing'];

    public const STATES = ['done', 'current', 'planned', 'blocked', 'skipped'];

    public const ACTIONS = ['forward', 'back', 'move', 'skip'];

    public const RULE = 'rule';
    public const EXCEPTION = 'exception';
    public const SPECIFIC = 'specific';

    /** Ordo-Schritte (Rückfall und eigene Abschnitte). */
    public const STEP_INTAKE = 'ordo:intake';
    public const STEP_ARTWORK = 'ordo:artwork';
    public const STEP_SUPPLIER = 'ordo:supplier';
    public const STEP_ORDER = 'ordo:order_supplier';
    public const STEP_GOODS_IN = 'ordo:goods_in';
    public const STEP_PRODUCTION = 'ordo:production';
    public const STEP_SHIPPING = 'ordo:shipping';

    /** Zielstatus, wenn Ordo innerhalb eines eigenen Abschnitts auf einen Schritt verschiebt (`move`, `back` → `step:`). */
    public const STEP_STATE = [
        self::STEP_ARTWORK => PositionState::ARTWORK_CHECK,
        self::STEP_ORDER => PositionState::RELEASED,
        self::STEP_GOODS_IN => PositionState::SUPPLIER_ORDERED,
        self::STEP_PRODUCTION => PositionState::IN_PRODUCTION,
        self::STEP_SHIPPING => PositionState::READY_TO_SHIP,
    ];

    /** Ordos Fachaktionen (`specific:<name>`). */
    public const SPECIFIC_ORDER = 'specific:order_supplier';
    public const SPECIFIC_STOCK_OK = 'specific:stock_ok';
    public const SPECIFIC_STOCK_MISSING = 'specific:stock_missing';

    private const LABELS = [
        self::STEP_INTAKE => ['Auftragsannahme', 'Order intake'],
        self::STEP_ARTWORK => ['Datenprüfung', 'Artwork check'],
        self::STEP_ORDER => ['Bestellen', 'Order from supplier'],
        self::STEP_GOODS_IN => ['Wareneingang', 'Goods receipt'],
        self::STEP_PRODUCTION => ['Produktion', 'Production'],
        self::STEP_SHIPPING => ['Versand', 'Shipping'],
        'intern' => ['INTERN', 'INTERNAL'],
        'supplier' => ['Lieferant', 'Supplier'],
        'target_open' => ['Ziel offen', 'Target open'],
        'stock' => ['Lagerprüfung', 'Stock check'],
    ];

    private const ARTWORK_STATES = [
        PositionState::AWAITING_ARTWORK, PositionState::ARTWORK_CHECK, PositionState::ARTWORK_REJECTED, PositionState::AWAITING_APPROVAL,
    ];

    private const AFTER_ARTWORK = [
        PositionState::AWAITING_PAYMENT, PositionState::RELEASED, PositionState::SUPPLIER_ORDERED, PositionState::IN_PRODUCTION,
        PositionState::READY_TO_SHIP, PositionState::SHIPPED, PositionState::DELIVERED,
    ];

    private const AFTER_RELEASE = [
        PositionState::RELEASED, PositionState::SUPPLIER_ORDERED, PositionState::IN_PRODUCTION,
        PositionState::READY_TO_SHIP, PositionState::SHIPPED, PositionState::DELIVERED,
    ];

    /** @return array{de-DE: string, en-GB: string} */
    public static function label(string $key): array
    {
        $label = self::LABELS[$key] ?? [$key, $key];

        return ['de-DE' => $label[0], 'en-GB' => $label[1]];
    }

    /** Status, an dem der Weg gemessen wird: bei „Angehalten“ der Status davor. */
    public static function effectiveState(array $position): ?string
    {
        $state = $position['state'] ?? null;
        if ($state === PositionState::ON_HOLD) {
            return \is_string($position['heldFrom'] ?? null) && $position['heldFrom'] !== PositionState::ON_HOLD ? $position['heldFrom'] : PositionState::NEW;
        }

        return \is_string($state) ? $state : null;
    }

    public static function isFinished(array $position): bool
    {
        return \in_array($position['state'] ?? null, PositionState::FINISHED, true);
    }

    /**
     * Prüft und bereinigt einen gemeldeten Schritt; null bei fehlendem Schlüssel oder Text.
     *
     * @param array<string, mixed> $raw
     *
     * @return array<string, mixed>|null
     */
    public static function step(array $raw, string $section): ?array
    {
        $key = trim((string) ($raw['key'] ?? ''));
        $label = $raw['label'] ?? null;
        if ($key === '' || mb_strlen($key) > 120 || $label === null || $label === '' || $label === []) {
            return null;
        }
        $state = \in_array($raw['state'] ?? null, self::STATES, true) ? $raw['state'] : 'planned';
        $actions = [];
        foreach ((array) ($raw['actions'] ?? []) as $action) {
            if (\is_string($action) && \in_array($action, self::ACTIONS, true)) {
                $actions[] = $action;
            } elseif (\is_array($action) && str_starts_with((string) ($action['key'] ?? ''), 'specific:')) {
                $actions[] = [
                    'key' => mb_substr((string) $action['key'], 0, 80),
                    'label' => $action['label'] ?? $action['key'],
                    'icon' => isset($action['icon']) ? (string) $action['icon'] : null,
                    'handler' => isset($action['handler']) ? (string) $action['handler'] : null,
                    'primary' => (bool) ($action['primary'] ?? false),
                    'reasonRequired' => (bool) ($action['reasonRequired'] ?? false),
                ];
            }
        }
        $privileges = [];
        foreach ((array) ($raw['privileges'] ?? []) as $action => $list) {
            if (\is_string($action)) {
                $privileges[$action] = array_values(array_filter(array_map('strval', (array) $list)));
            }
        }

        return [
            'key' => $key,
            'section' => $section,
            'plugin' => (string) ($raw['plugin'] ?? 'ordo'),
            'label' => \is_array($label) ? $label : (string) $label,
            'state' => $state,
            'at' => isset($raw['at']) ? (string) $raw['at'] : null,
            'by' => isset($raw['by']) ? (string) $raw['by'] : null,
            'hint' => isset($raw['hint']) && $raw['hint'] !== '' ? mb_substr((string) $raw['hint'], 0, 200) : null,
            'stationTypeKey' => isset($raw['stationTypeKey']) ? (string) $raw['stationTypeKey'] : null,
            'stationIds' => array_values(array_filter(array_map('strval', (array) ($raw['stationIds'] ?? [])))),
            'stationRef' => isset($raw['stationRef']) ? (string) $raw['stationRef'] : null,
            'actions' => $actions,
            'privileges' => $privileges,
            // Prüfung und Freigabe werden nie übersprungen (P1 c)
            'skippable' => $section !== 'artwork' && (bool) ($raw['skippable'] ?? false),
            'problemHandler' => isset($raw['problemHandler']) ? (string) $raw['problemHandler'] : null,
            // ab 1.52 (5.34.10): Ordo-Stationen derselben Arbeit (Gruppe `same`, kein „Weg verlassen“, nie gesperrt)
            'alternatives' => array_values(array_unique(array_filter(array_map(static fn (mixed $id): string => strtolower(trim((string) $id)),
                \is_array($raw['alternatives'] ?? null) ? $raw['alternatives'] : []), static fn (string $id): bool => (bool) preg_match('/^[0-9a-f]{32}$/', $id)))),
        ];
    }

    /**
     * Ordos Schritte eines Abschnitts aus dem Status (eigene Abschnitte immer, sonst Rückfall ohne Fach-Plugin).
     *
     * @return list<array<string, mixed>>
     */
    public static function ordoSteps(array $position, string $section): array
    {
        $state = self::effectiveState($position);
        $supplier = ($position['target'] ?? null) === 'supplier';
        $internal = ($position['target'] ?? null) === 'internal';
        $goodsIn = \is_array($position['goodsIn'] ?? null) ? $position['goodsIn'] : null;
        $released = \in_array($state, self::AFTER_RELEASE, true);
        $raw = [];

        switch ($section) {
            case 'service':
                $current = \in_array($state, [PositionState::NEW, PositionState::AWAITING_INFO, PositionState::AWAITING_PAYMENT], true);
                $raw[] = ['key' => self::STEP_INTAKE, 'label' => self::label(self::STEP_INTAKE), 'state' => $current ? 'current' : 'done',
                    'stationTypeKey' => 'list:ld.ordo.workspace/service',
                    'actions' => $state === PositionState::AWAITING_INFO ? ['forward'] : []];
                if (!empty($position['isStock']) && $internal) {
                    $check = \is_array($position['stockCheck'] ?? null) ? $position['stockCheck'] : null;
                    $raw[] = ['key' => 'ordo:stock_check', 'label' => self::label('stock'), 'state' => $check !== null ? 'done' : 'planned',
                        'hint' => ($check['result'] ?? null) === 'missing' ? 'Nicht da' : null, 'stationTypeKey' => 'ordo.stock_check'];
                }
                break;
            case 'artwork':
                $raw[] = ['key' => self::STEP_ARTWORK, 'label' => self::label(self::STEP_ARTWORK),
                    'state' => \in_array($state, self::ARTWORK_STATES, true) ? 'current' : (\in_array($state, self::AFTER_ARTWORK, true) ? 'done' : 'planned'),
                    'stationTypeKey' => 'list:ld.ordo.workspace/artwork',
                    'actions' => $state === PositionState::ARTWORK_CHECK ? ['forward'] : []];
                break;
            case 'sourcing':
                if ($supplier) {
                    $ordered = \in_array($state, [PositionState::SUPPLIER_ORDERED, PositionState::IN_PRODUCTION, PositionState::READY_TO_SHIP, PositionState::SHIPPED, PositionState::DELIVERED], true);
                    $name = trim((string) ($position['supplierName'] ?? ''));
                    $raw[] = ['key' => self::STEP_SUPPLIER, 'label' => $name !== '' ? $name : self::label('supplier'),
                        'state' => $released ? 'done' : 'planned', 'stationTypeKey' => 'ordo.supplier'];
                    $raw[] = ['key' => self::STEP_ORDER, 'label' => self::label(self::STEP_ORDER),
                        'state' => $ordered ? 'done' : ($state === PositionState::RELEASED ? 'current' : 'planned'),
                        'stationTypeKey' => 'ordo.order_supplier',
                        'actions' => [['key' => self::SPECIFIC_ORDER, 'label' => self::label(self::STEP_ORDER), 'icon' => 'regular-shopping-cart',
                            'handler' => 'ordo.order_supplier', 'primary' => true]]];
                    if ($goodsIn !== null) {
                        $received = !empty($goodsIn['receivedAt']);
                        $raw[] = ['key' => self::STEP_GOODS_IN, 'label' => self::label(self::STEP_GOODS_IN),
                            'state' => $received ? 'done' : ($state === PositionState::SUPPLIER_ORDERED ? 'current' : 'planned'),
                            'at' => $received ? (string) $goodsIn['receivedAt'] : null, 'by' => $received ? ($goodsIn['receivedBy'] ?? null) : null,
                            'stationTypeKey' => 'ordo.goods_in', 'actions' => ['forward', 'move']];
                    }
                } else {
                    $raw[] = ['key' => self::STEP_SUPPLIER, 'label' => self::label($internal ? 'intern' : 'target_open'),
                        'state' => $released ? ($internal ? 'done' : 'current') : 'planned',
                        'stationTypeKey' => 'ordo.supplier'];
                }
                break;
            case 'production':
                if ($supplier && ($goodsIn['next'] ?? null) !== 'production') {
                    break;
                }
                $current = $state === PositionState::IN_PRODUCTION || ($state === PositionState::RELEASED && $internal);
                $done = \in_array($state, [PositionState::READY_TO_SHIP, PositionState::SHIPPED, PositionState::DELIVERED], true);
                $raw[] = ['key' => self::STEP_PRODUCTION, 'label' => self::label(self::STEP_PRODUCTION),
                    'state' => $done ? 'done' : ($current ? 'current' : 'planned'),
                    'stationTypeKey' => 'list:ld.ordo.workspace/production',
                    'actions' => $current ? ['forward'] : [], 'skippable' => $state === PositionState::IN_PRODUCTION];
                break;
            case 'shipping':
                $raw[] = ['key' => self::STEP_SHIPPING, 'label' => self::label(self::STEP_SHIPPING),
                    'state' => \in_array($state, [PositionState::SHIPPED, PositionState::DELIVERED], true) ? 'done' : ($state === PositionState::READY_TO_SHIP ? 'current' : 'planned'),
                    'stationTypeKey' => 'list:ld.ordo.workspace/shipping',
                    'actions' => $state === PositionState::READY_TO_SHIP ? ['forward'] : []];
                break;
        }

        $steps = [];
        foreach ($raw as $step) {
            $normalized = self::step(['plugin' => 'ordo'] + $step, $section);
            if ($normalized !== null) {
                $steps[] = $normalized;
            }
        }

        return $steps;
    }

    /**
     * Weg einer Position: Abschnitte in fester Reihenfolge; Fach-Plugins füllen `artwork`, `production`, `shipping`, sonst
     * Ordos Rückfall. Danach Überlagerung „Angehalten“ (aktueller Schritt `blocked`) und der aktuelle Schritt.
     *
     * @param array<string, list<array<string, mixed>>> $pluginSteps section => rohe Schritte der Plugins
     *
     * @return array{current: ?string, offPath: array<string, mixed>, steps: list<array<string, mixed>>}
     */
    public static function compose(array $position, array $pluginSteps): array
    {
        $steps = [];
        $seen = [];
        foreach (self::SECTIONS as $section) {
            $list = [];
            if (!\in_array($section, self::ORDO_SECTIONS, true)) {
                foreach ($pluginSteps[$section] ?? [] as $raw) {
                    $step = \is_array($raw) ? self::step($raw, $section) : null;
                    if ($step !== null && !isset($seen[$step['key']]) && $step['plugin'] !== 'ordo') {
                        $list[] = $step;
                    }
                }
            }
            if ($list === []) {
                $list = self::ordoSteps($position, $section);
            }
            foreach ($list as $step) {
                if (!isset($seen[$step['key']])) {
                    $seen[$step['key']] = true;
                    $steps[] = $step;
                }
            }
        }

        $current = null;
        $finished = self::isFinished($position);
        foreach ($steps as $index => $step) {
            if (!$finished && \in_array($step['state'], ['current', 'blocked'], true)) {
                $current ??= $index;
            }
        }
        if (($position['state'] ?? null) === PositionState::ON_HOLD) {
            $current ??= 0;
            if (isset($steps[$current])) {
                $steps[$current]['state'] = 'blocked';
                $reason = trim((string) ($position['holdReason'] ?? ''));
                $steps[$current]['hint'] = $reason !== '' ? mb_substr($reason, 0, 200) : ($steps[$current]['hint'] ?? null);
            }
        }

        $info = \is_array($position['offPathInfo'] ?? null) ? $position['offPathInfo'] : [];

        return [
            'current' => $current !== null ? ($steps[$current]['key'] ?? null) : null,
            'offPath' => ['active' => (bool) ($position['offPath'] ?? false)] + array_intersect_key($info,
                array_flip(['action', 'reason', 'at', 'userName', 'fromStep', 'toStep'])),
            'steps' => $steps,
        ];
    }

    /** @return array<string, mixed>|null */
    public static function currentStep(array $path): ?array
    {
        foreach ($path['steps'] as $step) {
            if ($step['key'] === $path['current']) {
                return $step;
            }
        }

        return null;
    }

    /**
     * Knöpfe einer Position (5.13.3). `$ctx`: `canEdit` (bool), `chef` (bool), `editor` (bool, Umleiten), `allowed`
     * (callable(array $step, string $action): bool, Rechte am Schritt inkl. `privileges`), `workspaces` (list {id, name}),
     * `stations` (section => list {id, name, plugin}: Stationen eines Abschnitts als Ziel für `move`).
     *
     * @param array<string, mixed> $ctx
     *
     * @return list<array<string, mixed>>
     */
    public static function actions(array $position, array $path, array $ctx): array
    {
        // „Lieferant wechseln“ (1.52.1): Kundenservice und Chef, auch ohne Bearbeiten am aktuellen Schritt; Sicherungen prüft die Route
        $reroute = !empty($ctx['editor']) && !self::isFinished($position) && empty($position['openArtworkRequest'])
            ? [['key' => 'reroute', 'kind' => self::EXCEPTION, 'reasonRequired' => true]] : [];
        if (empty($ctx['canEdit'])) {
            return ($position['state'] ?? null) !== PositionState::ON_HOLD || !empty($position['holdByMoveId']) ? $reroute : [];
        }
        $allowed = $ctx['allowed'] ?? static fn (): bool => true;
        $chef = !empty($ctx['chef']);
        $offPath = !empty($position['offPath']);
        $current = self::currentStep($path);
        $problem = ['key' => 'problem', 'kind' => self::RULE, 'reasonRequired' => true, 'options' => [
            'workspaces' => array_values($ctx['workspaces'] ?? []),
            'holdJob' => !self::isFinished($position),
            'handler' => $current['problemHandler'] ?? null,
        ]];
        $return = $chef && $offPath ? [['key' => 'return', 'kind' => self::EXCEPTION, 'reasonRequired' => true]] : [];

        if (self::isFinished($position) || !empty($position['openArtworkRequest'])) {
            return [$problem, ...$return];
        }
        if (($position['state'] ?? null) === PositionState::ON_HOLD) {
            // Halt aus einer Verschiebung (z. B. „Material fehlt“ an den Kundenservice): Wechsel anbieten, er löst den Halt
            return [['key' => 'resume', 'kind' => self::RULE, 'reasonRequired' => true], $problem,
                ...(!empty($position['holdByMoveId']) ? $reroute : []), ...$return];
        }

        $result = [];
        $section = $current['section'] ?? 'service';
        $own = $current !== null ? self::stepActions($current) : [];

        if ($current !== null && \in_array('forward', $own, true) && $allowed($current, 'forward')) {
            $result[] = ['key' => 'forward', 'kind' => self::RULE, 'reasonRequired' => false,
                'next' => self::next($path, $current, (array) ($ctx['stationNames'] ?? []))];
        }

        $targets = [];
        $state = self::effectiveState($position);
        if ($section !== 'artwork' && \in_array($state, self::AFTER_ARTWORK, true)) {
            $targets[] = ['key' => 'artwork', 'label' => ['de-DE' => 'Zur Datenprüfung', 'en-GB' => 'To artwork check']];
        }
        if ($section !== 'service') {
            $targets[] = ['key' => 'service', 'label' => ['de-DE' => 'Zum Kundenservice', 'en-GB' => 'To customer service']];
        }
        if ($current !== null && \in_array('back', $own, true) && $allowed($current, 'back')) {
            foreach (self::sectionSteps($path, $section) as $step) {
                if ($step['key'] === $current['key']) {
                    break;
                }
                if (\in_array($step['state'], ['done', 'skipped'], true)) {
                    $targets[] = ['key' => 'step:' . $step['key'], 'label' => $step['label']];
                }
            }
        }
        if ($targets !== []) {
            $result[] = ['key' => 'back', 'kind' => self::RULE, 'reasonRequired' => true, 'targets' => $targets];
        }

        $result[] = ['key' => 'hold', 'kind' => self::RULE, 'reasonRequired' => true];
        $result[] = $problem;

        if ($current !== null && \in_array('move', $own, true) && $allowed($current, 'move')) {
            $moves = [];
            $before = true;
            $used = [];
            foreach (self::sectionSteps($path, $section) as $step) {
                if ($step['key'] === $current['key']) {
                    $before = false;
                    continue;
                }
                array_push($used, ...$step['stationIds']);
                // im Abschnitt Datenprüfung nur zurück (P1 c)
                if ($section !== 'artwork' || $before) {
                    $moves[] = ['key' => 'step:' . $step['key'], 'label' => $step['label']];
                }
            }
            if ($section !== 'artwork') {
                foreach ($ctx['stations'][$section] ?? [] as $station) {
                    if (($station['plugin'] ?? null) === $current['plugin'] && !\in_array($station['id'], $used, true)
                        && !\in_array($station['id'], $current['stationIds'], true)) {
                        $moves[] = ['key' => 'station:' . $station['id'], 'label' => $station['name']];
                    }
                }
            }
            if ($moves !== []) {
                $result[] = ['key' => 'move', 'kind' => self::EXCEPTION, 'reasonRequired' => true, 'targets' => $moves];
            }
        }

        if ($current !== null && $current['skippable'] && $section !== 'artwork' && $allowed($current, 'skip')) {
            $result[] = ['key' => 'skip', 'kind' => self::EXCEPTION, 'reasonRequired' => true];
        }

        array_push($result, ...$reroute);
        array_push($result, ...$return);

        foreach ($current['actions'] ?? [] as $action) {
            if (\is_array($action) && $allowed($current, $action['key'])) {
                $result[] = ['key' => $action['key'], 'kind' => self::SPECIFIC, 'reasonRequired' => $action['reasonRequired'],
                    'label' => $action['label'], 'icon' => $action['icon'], 'primary' => $action['primary'],
                    'options' => ['handler' => $action['handler'], 'plugin' => $current['plugin']]];
            }
        }
        // Lagerprüfung (F6 c): kein Tor, am ganzen Auftrag möglich, solange nicht geprüft
        if (!empty($position['isStock']) && ($position['target'] ?? null) === 'internal' && ($position['stockCheck'] ?? null) === null) {
            $result[] = ['key' => self::SPECIFIC_STOCK_OK, 'kind' => self::SPECIFIC, 'reasonRequired' => false,
                'label' => ['de-DE' => 'Geprüft', 'en-GB' => 'Checked'], 'icon' => 'regular-checkmark', 'primary' => false, 'options' => ['plugin' => 'ordo']];
            $result[] = ['key' => self::SPECIFIC_STOCK_MISSING, 'kind' => self::SPECIFIC, 'reasonRequired' => true,
                'label' => ['de-DE' => 'Nicht da', 'en-GB' => 'Not in stock'], 'icon' => 'regular-times-circle', 'primary' => false, 'options' => ['plugin' => 'ordo']];
        }

        return $result;
    }

    /**
     * Ziel des Regelwegs für den Weiter-Knopf (1.39, 5.13.3 `forward.next`, Admin-Design 7.38): der nächste offene Schritt nach
     * `current`. `label` = Name der ersten bekannten Station des Schritts, sonst der Schrittname (Text oder {de-DE, en-GB});
     * ohne weiteren Schritt `final: true` („Abschließen“). `$stationNames` = Stations-ID => Name.
     *
     * @param array<string, mixed>  $current
     * @param array<string, string> $stationNames
     *
     * @return array{label: string|array<string, string>, stationIds: list<string>, final: bool}
     */
    public static function next(array $path, array $current, array $stationNames = []): array
    {
        $after = false;
        foreach ($path['steps'] as $step) {
            if ($step['key'] === $current['key']) {
                $after = true;
                continue;
            }
            if (!$after || \in_array($step['state'], ['done', 'skipped'], true)) {
                continue;
            }
            $label = $step['label'];
            foreach ($step['stationIds'] as $id) {
                if (isset($stationNames[$id]) && $stationNames[$id] !== '') {
                    $label = $stationNames[$id];
                    break;
                }
            }

            return ['label' => $label, 'stationIds' => $step['stationIds'], 'final' => false];
        }

        return ['label' => '', 'stationIds' => [], 'final' => true];
    }

    /**
     * Aktion aus der Liste nach Schlüssel; bei `back`/`move` muss das Ziel angeboten sein.
     *
     * @param list<array<string, mixed>> $actions
     *
     * @return array<string, mixed>|null
     */
    public static function find(array $actions, string $key, ?string $target): ?array
    {
        foreach ($actions as $action) {
            if ($action['key'] !== $key) {
                continue;
            }
            if (isset($action['targets'])) {
                foreach ($action['targets'] as $candidate) {
                    if ($candidate['key'] === $target) {
                        return $action;
                    }
                }

                return null;
            }

            return $action;
        }

        return null;
    }

    /** Ziel `step:<key>` bzw. `station:<id>` → [Art, Wert]. */
    public static function target(?string $target): array
    {
        if ($target !== null && str_starts_with($target, 'step:')) {
            return ['step', substr($target, 5)];
        }
        if ($target !== null && str_starts_with($target, 'station:')) {
            return ['station', substr($target, 8)];
        }

        return [$target ?? '', ''];
    }

    /** @return list<string> Standardaktionen eines Schritts */
    private static function stepActions(array $step): array
    {
        return array_values(array_filter($step['actions'], 'is_string'));
    }

    /** @return list<array<string, mixed>> */
    private static function sectionSteps(array $path, string $section): array
    {
        return array_values(array_filter($path['steps'], static fn (array $step): bool => $step['section'] === $section));
    }

    /**
     * Ab 1.36: Wohin nach „Problem gelöst“ des Fach-Plugins? Nur, wenn die Aufgabe angehalten hat (`holdJob`), die Position noch
     * `on_hold` ist und vorher kein anderer Halt galt; Ziel ist der Status davor, bei älteren Aufgaben ohne Angabe `in_production`.
     *
     * @param array<string, mixed> $taskData
     */
    public static function resumeAfterProblem(array $taskData, ?string $state): ?string
    {
        if ($state !== PositionState::ON_HOLD || empty($taskData['holdJob']) || !empty($taskData['priorHold'])) {
            return null;
        }
        $from = $taskData['fromState'] ?? null;

        return \is_string($from) && $from !== '' && $from !== PositionState::ON_HOLD ? $from : PositionState::IN_PRODUCTION;
    }
}
