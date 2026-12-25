import api from '../../station-api';
import { urgency } from '../../../ld-ordo/page/lo-workspace/queue';
import { AREAS } from '../../../ld-ordo/constants';
import { labelOf } from '../../../ld-ordo/component/lo-order-path/path';

import './lo-station-queue.scss';
import { apiErrorText, authHeaders } from '../../../../ld-admin-design/api';
import * as fmt from '../../../../ld-admin-design/format';
import { globalSearchRoute, isRunSheetCode } from '../../../ld-ordo/global-search';
import { onMoved } from '../../../../ld-admin-design/move';
import { positionFlags } from '../../../ld-ordo/move-flags';
import { boxProps, bulkMovable } from '../../../ld-ordo/toolbox';

const { Mixin } = Shopware;
const LIMIT = 25;

/**
 * Liste einer Ordo-Station (Vertrag 1.22, admin-api.md 5.13.6/5.13.10): Positionen aus `GET /station/{id}/positions`, je Zeile Auftrag,
 * Kunde, Position, Status und „Weg verlassen“; Klick öffnet die Ordo-Akte im Arbeitsplatz (`ld.ordo.workspaceOrder`, Welle 1 O2) mit `?position=&station=`.
 * Darunter Weg und Knöpfe der gewählten Position (`lo-order-path` kompakt), damit man in der Liste weiterleiten kann.
 * Route `ld.ordo.station.queue` im Ordo-Rahmen; die Station markiert der Rahmen über `stationId`.
 * Ab 1.52 (5.34, DESIGN.md 7.51): je Karte „Weiter an …“ und „Verschieben“, Mehrfachauswahl verschiebt alle gewählten (`POST /move`),
 * Kennzeichen „von …: Grund“ aus `moveIn`; ab 1.53 Kennzeichen „Abweichung“ aus `deviation`.
 * Ab 1.53.7 (5.34.15, DESIGN.md 7.53): Werkzeugkasten je Karte und in der Sammelleiste aus `moveButton`/`returnButton` der Zeilen.
 */
export default {
    template: `
<ldd-workspace-frame
    class="lo-station-queue"
    route="ld.ordo.workspace"
    :title="$tc('ld-ordo.workspace.title')"
    icon="regular-clipboard"
    :active="'station-' + stationId"
    :heading="station ? station.name : $tc('ld-ordo-station.queue.title')"
    :info="$tc('ld-ordo-station.queue.info')"
>
    <!-- Welle 5 (DESIGN.md 7.30): Stationsleiste unter der Überschrift, links Filter und Suche, rechts Sonderfunktionen -->
    <template #station-bar>
        <ldd-station-bar
            name="ordo-station"
            :active-filters="sortByDue ? 1 : 0"
            :filter-summary="sortByDue ? $tc('ld-ordo-station.queue.sortDue') : ''"
            :tools="tools"
            @tool="onTool"
            @reset-filters="sortByDue = false; go(1)"
        >
            <template #search>
                <mt-search
                    :model-value="term"
                    :placeholder="$tc('ld-ordo-station.queue.search')"
                    size="small"
                    @update:model-value="onSearch"
                />
            </template>
            <template #filters>
                <mt-switch
                    v-model="sortByDue"
                    class="lo-station-queue__sort"
                    :label="$tc('ld-ordo-station.queue.sortDue')"
                    :help-text="$tc('ld-ordo-station.queue.sortDueHelp')"
                    @update:model-value="go(1)"
                />
            </template>
        </ldd-station-bar>
    </template>

    <div class="lo-station-queue__body">
        <ldd-help-hint :title="$tc('ld-ordo-station.queue.hintTitle')">{{ $tc('ld-ordo-station.queue.hint') }}</ldd-help-hint>
        <!-- Testtag B13: Station „Aufgaben“ zeigt die Aufgaben selbst (Erledigen, Zurückstellen), darunter die betroffenen Positionen -->
        <lo-task-list
            v-if="isTaskStation"
            :key="'tasks-' + stationId"
            area="chef"
            :workspace-id="taskWorkspaceId"
            @open="openTask"
            @changed="onTaskChanged"
        />
        <sw-skeleton v-if="loading && !loaded" />
        <mt-banner v-else-if="error" variant="critical">{{ error }}</mt-banner>
        <!-- Station „Aufgaben“ (B13): kein zweiter Leerzustand unter der Aufgabenliste -->
        <p v-else-if="loaded && !items.length && isTaskStation" class="ldd-muted">{{ $tc('ld-ordo-station.queue.noPositionsAffected') }}</p>
        <div v-else-if="loaded && !items.length" class="lo-search-all-empty">
            <mt-empty-state
                :headline="$tc(term ? 'ld-ordo-station.queue.noHits' : 'ld-ordo-station.queue.emptyTitle')"
                :description="$tc(term ? 'ld-ordo-station.queue.noHitsText' : 'ld-ordo-station.queue.emptyText')"
                icon="regular-check-circle"
            />
            <!-- 1.41 W1: Filter ohne Treffer → Begriff an die Suche für alles -->
            <lo-search-all :term="term" />
        </div>
        <template v-else>
            <!-- 1.39 (Admin-Design 7.41): eine Karte je Position, Hauptknopf „Weiter an …“ aus forward.next (Vertrag 5.13.3);
                 Klick auf die Karte zeigt darunter Weg und alle Knöpfe der Position (lo-order-path) -->
            <ldd-work-list
                ref="list"
                :items="items"
                item-key="positionId"
                :selectable="canBulkMove || bulkNext !== null || picked.length > 0"
                :selected="picked"
                :total="total"
                :page="page"
                :limit="limit"
                :loading="loading || bulkRunning"
                @update:selected="picked = $event"
                @page="go"
                @more="loadMore"
                :next-step-of="(item) => nextStepOf(item)"
                :move="bulkMove"
                @next-all="forwardPicked"
            >
                <template #card="{ item, selected: isPicked, toggle }">
                    <ldd-work-card
                        dense
                        openable
                        :class="{ 'is--focused': selected === item.positionId }"
                        :number="item.positionNumber || '–'"
                        :customer="item.customer || ''"
                        :due="item.dueDate || null"
                        :status="{ state: stateKind(item), label: stateName(item.state) }"
                        :flags="flagsOf(item)"
                        :selectable="canBulkMove || !!nextStepOf(item)"
                        :selected="isPicked"
                        :next-step="nextStepOf(item)"
                        :move="boxOf(item).move"
                        :move-button="boxOf(item).moveButton"
                        :return-button="boxOf(item).returnButton"
                        :move-in="item.moveIn || null"
                        :busy="busy === item.positionId"
                        @update:selected="toggle"
                        @open="selected = selected === item.positionId ? null : item.positionId"
                        @next="forward(item, $event)"
                    >
                        <template #chips>
                            <lo-deadline-status :deadline="item.deadline || null" />
                        </template>
                        <template #content>
                            {{ item.label }}<span v-if="item.supplierName" class="ldd-muted"> · {{ item.supplierName }}</span>
                        </template>
                        <template #footer>
                            <span class="lo-station-queue__open">
                                <!-- ab 1.25 (5.16.3, E17): Mail/Anrufen kompakt, Daten erst beim Klick -->
                                <lo-contact-buttons v-if="hasContactButtons && item.orderId" compact :order-id="item.orderId" :line-item-id="item.orderLineItemId || null" />
                                <router-link :to="fileRoute(item)" @click.stop>{{ $tc('ld-ordo-station.queue.open') }}</router-link>
                            </span>
                        </template>
                    </ldd-work-card>
                </template>
            </ldd-work-list>

            <div v-if="selectedItem" class="lo-station-queue__path">
                <lo-order-path
                    :key="selectedItem.positionId"
                    :ordo-order-id="selectedItem.ordoOrderId"
                    :position-id="selectedItem.positionId"
                    :station-id="stationId"
                    :position-label="selectedItem.positionNumber || selectedItem.label || ''"
                    compact
                    @changed="onChanged"
                />
            </div>

        </template>
    </div>
</ldd-workspace-frame>`,

    mixins: [Mixin.getByName('notification')],

    props: {
        stationId: { type: String, required: true },
    },

    data() {
        return {
            items: [], total: 0, page: 1, limit: LIMIT, term: '', loading: false, loaded: false, error: null, selected: null, searchTimer: null,
            // Station und Arbeitsplatz aus `stations/mine` (Überschrift, `?ws=` beim Öffnen der Akte)
            station: null, workspaceId: null, sortByDue: false,
            // 1.52: darf der Benutzer hier verschieben? (Arbeitsplatz zum Bearbeiten oder Chef; der Server prüft je Position erneut)
            mayMoveHere: false,
            // 1.39: Knöpfe je Akte aus `GET order/{id}/actions` (für „Weiter an …“), Auswahl je Position, laufende Aktion
            actionsByOrder: {}, picked: [], busy: null, bulkRunning: false,
        };
    },

    computed: {
        isTaskStation() {
            return this.station?.typeKey === 'ordo.tasks';
        },
        taskWorkspaceId() {
            const id = this.station?.config?.workspaceId;

            return typeof id === 'string' && id ? id : null;
        },
        hasContactButtons() {
            return Shopware.Component.getComponentRegistry().has('lo-contact-buttons') && Shopware.Service('acl').can('order:read');
        },
        pages() {
            return Math.max(1, Math.ceil(this.total / this.limit));
        },
        selectedItem() {
            return this.items.find((item) => item.positionId === this.selected) || null;
        },
        /**
         * Sonderfunktionen rechts in der Stationsleiste (DESIGN.md 7.30, Ordo: Lieferantenbestellung): an der Station
         * „Beim Lieferanten bestellen“ öffnet sie die Akte der gewählten Position, wo die Bestellung ausgelöst wird.
         */
        tools() {
            if (this.station?.typeKey !== 'ordo.order_supplier') {
                return [];
            }

            return [{
                key: 'supplier-order',
                label: this.$tc('ld-ordo-station.queue.supplierOrder'),
                icon: 'regular-shopping-cart',
                disabled: !this.selectedItem,
                tooltip: this.selectedItem ? null : this.$tc('ld-ordo-station.queue.supplierOrderHelp'),
                edit: true,
            }];
        },
        httpClient() {
            return Shopware.Application.getContainer('init').httpClient;
        },
        /** 1.52 (7.51): „Verschieben“ nur mit `ld_ordo.move` und an einer Station, die der Benutzer bearbeitet (Chef immer). */
        canMove() {
            const acl = Shopware.Service('acl');

            return !!acl?.can('ld_ordo.move') && (this.mayMoveHere || !!acl?.can('ld_ordo.chef'));
        },
        pickedLabels() {
            return Object.fromEntries(this.items.filter((item) => this.picked.includes(item.positionId))
                .map((item) => [item.positionId, item.positionNumber || item.label || '']));
        },
        /**
         * Sammelleiste mit „Verschieben“: alte Regel (`canMove`) oder ab 1.53.7 mindestens eine Zeile, die sich laut Server bewegen lässt;
         * gemischte Auswahl zählt und begründet ldd-work-list selbst aus `moveButton` der Zeilen.
         */
        canBulkMove() {
            return !!Shopware.Service('acl')?.can('ld_ordo.move') && bulkMovable(this.items, this.canMove);
        },
        /** Admin-Design 4.22/4.25: „Verschieben“ in der Sammelleiste setzt ldd-work-list selbst (Auswahl = positionIds). */
        bulkMove() {
            return this.canBulkMove ? { labels: this.pickedLabels, workspaceId: this.workspaceId, disabled: this.bulkRunning } : null;
        },
        /** Gemeinsames Ziel der gewählten Positionen für die Sammelleiste; null, wenn sie verschieden weitergehen. */
        bulkNext() {
            const steps = this.items.filter((item) => this.picked.includes(item.positionId)).map((item) => this.nextStepOf(item));
            if (!steps.length || steps.some((step) => !step || step.reasonRequired)) {
                return steps.length ? null : this.anyNext;
            }
            const [first] = steps;
            return steps.every((step) => step.next.label === first.next.label && step.next.final === first.next.final) ? first.next : null;
        },
        /** Häkchen nur zeigen, wenn mindestens eine Position einen Weiter-Knopf hat. */
        anyNext() {
            const step = this.items.map((item) => this.nextStepOf(item)).find(Boolean);
            return step ? step.next : null;
        },
    },

    watch: {
        stationId() {
            // Volltest 2 A-4 (a): beim Wechsel der Station in der Leiste nie den leeren Zustand der vorigen zeigen
            this.items = [];
            this.total = 0;
            this.loaded = false;
            this.page = 1;
            this.limit = LIMIT;
            this.picked = [];
            this.term = '';
            this.selected = null;
            this.load();
            this.loadStation();
        },
    },

    created() {
        this.load();
        this.loadStation();
        // 1.52: nach Verschieben, Rückgängig und „Zurück an Absender“ (auch aus dem Balken) die Liste neu laden
        this.offMoved = onMoved(() => {
            this.picked = [];
            this.load();
        });
    },

    beforeUnmount() {
        window.clearTimeout(this.searchTimer);
        this.offMoved?.();
    },

    methods: {
        /** Termin (Vertrag 1.24, 5.15.10): überfällig rot, heute/morgen Warnung, später neutral (gleiche Regel wie der Arbeitsplatz). */
        dueState(day) {
            const kind = urgency(day).kind;
            if (kind === 'overdue') {
                return 'err';
            }
            return ['today', 'tomorrow'].includes(kind) ? 'warn' : 'off';
        },
        dueLabel(day) {
            const { kind, days } = urgency(day);
            const date = fmt.formatDate(day);
            return this.$tc(`ld-ordo-station.queue.due.${kind}`, 0, { date, days: Math.abs(days ?? 0) });
        },

        async load() {
            const stationId = this.stationId;
            this.loading = true;
            this.error = null;
            try {
                const { data } = await this.httpClient.get(`/_action/ld-ordo/station/${stationId}/positions`, {
                    headers: authHeaders(),
                    params: { page: this.page, limit: this.limit, term: this.term || undefined, sort: this.sortByDue ? 'dueDate' : undefined },
                });
                if (stationId !== this.stationId) {
                    return; // Antwort einer Station, die schon verlassen ist (Volltest 2 A-4 a)
                }
                this.items = Array.isArray(data?.positions) ? data.positions : Object.values(data?.positions || {});
                this.total = Number(data?.total || 0);
                this.picked = this.picked.filter((id) => this.items.some((item) => item.positionId === id));
                this.loadActions();
            } catch (error) {
                if (stationId !== this.stationId) {
                    return;
                }
                this.items = [];
                this.total = 0;
                this.error = error?.response?.status === 404
                    ? this.$tc('ld-ordo-station.queue.notFound')
                    : apiErrorText(error, this.$tc('ld-ordo-station.queue.error'));
            } finally {
                if (stationId === this.stationId) {
                    this.loading = false;
                    this.loaded = true;
                }
            }
        },

        /** Knöpfe je Akte (Vertrag 5.13.3), höchstens drei Anfragen gleichzeitig, damit die VM nicht stockt. */
        async loadActions() {
            const ids = [...new Set(this.items.map((item) => item.ordoOrderId).filter(Boolean))];
            const result = {};
            const queue = [...ids];
            const worker = async () => {
                while (queue.length) {
                    const id = queue.shift();
                    try {
                        // eslint-disable-next-line no-await-in-loop
                        const { data } = await this.httpClient.get(`/_action/ld-ordo/order/${id}/actions`, { headers: authHeaders() });
                        result[id] = data?.positions || {};
                    } catch {
                        result[id] = {};
                    }
                }
            };
            await Promise.all([worker(), worker(), worker()]);
            this.actionsByOrder = result;
        },

        /** 1.53.7 (7.53): Werkzeugkasten der Karte aus der Zeile; ohne `moveButton` (älterer Server) „Verschieben“ wie 1.52 nach `canMove`. */
        boxOf(item) {
            return boxProps(item, {
                positionId: item.positionId,
                label: item.positionNumber || item.label || '',
                workspaceId: this.workspaceId,
                fallback: this.canMove,
            });
        },

        /** Kennzeichen der Karte: „Weg verlassen“, ab 1.53 „Abweichung“. */
        flagsOf(item) {
            return positionFlags(item, (key, count) => this.$tc(key, count, { count }));
        },

        /** Props von `ldd-next-step` aus `forward` (ab 1.39 mit `next`); ohne `forward` kein Hauptknopf. */
        nextStepOf(item) {
            const forward = (this.actionsByOrder[item.ordoOrderId]?.[item.positionId]?.actions || []).find((action) => action.key === 'forward');
            if (!forward) {
                return null;
            }
            const next = forward.next || {};
            return {
                next: { label: labelOf(next.label, Shopware.State.get('session')?.currentLocale || 'de-DE') || this.$tc('ld-ordo.nextStep.nextStation'), final: !!next.final, stationIds: next.stationIds || [] },
                reasonRequired: !!forward.reasonRequired,
            };
        },

        async forward(item, { reason } = {}) {
            if (this.busy) {
                return;
            }
            this.busy = item.positionId;
            try {
                await this.httpClient.post(`/_action/ld-ordo/position/${item.positionId}/action/forward`, { reason: reason || undefined }, { headers: authHeaders() });
                this.createNotificationSuccess({ message: this.$tc('ld-ordo.workspace.actionDone', 0, { position: item.positionNumber || item.label }) });
                await this.load();
            } catch (error) {
                this.createNotificationError({ message: apiErrorText(error, this.$tc('ld-ordo-station.queue.error')) });
            } finally {
                this.busy = null;
            }
        },

        /** Sammelleiste: nacheinander „Weiter“ für alle gewählten Positionen; Fehler je Position als Meldung. */
        async forwardPicked() {
            const chosen = this.items.filter((item) => this.picked.includes(item.positionId));
            if (!chosen.length || this.bulkRunning) {
                return;
            }
            this.bulkRunning = true;
            let done = 0;
            const failed = [];
            for (const item of chosen) {
                try {
                    // eslint-disable-next-line no-await-in-loop
                    await this.httpClient.post(`/_action/ld-ordo/position/${item.positionId}/action/forward`, {}, { headers: authHeaders() });
                    done += 1;
                } catch (error) {
                    failed.push(`${item.positionNumber || item.label}: ${apiErrorText(error, this.$tc('ld-ordo-station.queue.error'))}`);
                }
            }
            this.bulkRunning = false;
            this.picked = [];
            if (done) {
                this.createNotificationSuccess({ message: this.$tc('ld-ordo.workspace.bulk.result', 0, { done, rejected: failed.length }) });
            }
            failed.forEach((message) => this.createNotificationError({ message }));
            await this.load();
        },

        /** „Mehr laden“ (7.41): mehr Einträge ab Seite 1, ohne zu blättern. */
        loadMore() {
            this.limit = this.page * this.limit + LIMIT;
            this.page = 1;
            this.load();
        },

        async loadStation() {
            try {
                const mine = await api.mine();
                const wanted = this.$route?.query?.ws || null;
                const hits = [];
                (mine?.workspaces || []).forEach((workspace) => (workspace.stations || []).forEach((station) => {
                    if (station.id === this.stationId) {
                        hits.push({ workspace, station });
                    }
                }));
                const hit = hits.find((item) => item.workspace.id === wanted) || hits[0] || null;
                this.station = hit?.station || null;
                this.workspaceId = hit?.workspace.id || null;
                this.mayMoveHere = hits.some((item) => item.workspace.mode === 'edit');
            } catch {
                this.station = null;
                this.mayMoveHere = false;
            }
        },

        onTool(key) {
            if (key === 'supplier-order' && this.selectedItem) {
                this.$router.push(this.fileRoute(this.selectedItem));
            }
        },

        onSearch(value) {
            this.term = value || '';
            window.clearTimeout(this.searchTimer);
            if (isRunSheetCode(this.term)) {
                // 1.41 W1: gescannter Laufzettel-Code geht direkt an die Suche für alles
                this.searchTimer = window.setTimeout(() => this.$router.push(globalSearchRoute(this.term)).catch(() => {}), 300);
                return;
            }
            this.searchTimer = window.setTimeout(() => {
                this.page = 1;
                this.load();
            }, 300);
        },

        go(page) {
            this.page = page;
            this.selected = null;
            this.load();
        },

        async onChanged() {
            await this.load();
            if (!this.selectedItem) {
                this.selected = null;
            }
        },

        openTask({ ordoOrderId, positionId }) {
            this.$router.push(this.fileRoute({ ordoOrderId, positionId: positionId || null }));
        },

        onTaskChanged() {
            this.load();
        },

        fileRoute(item) {
            const query = { ordoPosition: item.positionId, station: this.stationId };
            if (this.workspaceId) {
                query.ws = this.workspaceId;
            }

            // Welle 1 O2: Ordo-Akte im Arbeitsplatz (dort liegen „An Lieferant senden“ und die Zahlung), nicht die Shopware-Bestellung;
            // die braucht order:read, das Arbeitsplatz-Rollen und der Chefin fehlt
            const area = Object.keys(AREAS).find((name) => Shopware.Service('acl').can(AREAS[name].privilege)) || 'service';

            return { name: 'ld.ordo.workspaceOrder', params: { area, id: item.ordoOrderId }, query: { ...query, position: item.positionId } };
        },

        stateName(state) {
            const key = `ld-ordo.states.${state}`;

            return this.$te(key) ? this.$tc(key) : state;
        },

        stateKind(item) {
            if (item.state === 'on_hold' || item.offPath) {
                return 'warn';
            }

            return ['delivered', 'cancelled', 'completed'].includes(item.state) ? 'off' : 'ok';
        },
    },
};
