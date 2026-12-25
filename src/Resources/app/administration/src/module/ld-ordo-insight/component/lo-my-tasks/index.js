import api from '../../../ld-ordo-station/station-api';
import { AREAS } from '../../../ld-ordo/constants';
import { labelOf } from '../../../ld-ordo/component/lo-order-path/path';
import { taskTypeKey } from '../../../ld-ordo/constants';
import { apiErrorText, authHeaders } from '../../../../ld-admin-design/api';
import { byUrgency } from '../../../../ld-admin-design/urgency';
import { workWithoutCards } from '../../widget-model';
import './lo-my-tasks.scss';
import { onMoved } from '../../../../ld-admin-design/move';
import { positionFlags } from '../../../ld-ordo/move-flags';
import { boxProps } from '../../../ld-ordo/toolbox';

/** Höchstens so viele Stationen und Einträge laden (VM schonen); Knöpfe nur für die obersten Akten. */
const MAX_STATIONS = 8;
const PER_STATION = 10;
const MAX_ACTIONS = 10;

/**
 * Widget „Meine Aufgaben“ (A5 „Mein Tag“, Testtag 20.12., Admin-Design 7.41): die offenen Positionen an den Stationen, die der
 * Benutzer bearbeiten darf, dringendste zuerst (`byUrgency`), als `ldd-work-list` mit `ldd-work-card dense`. Je Position die Station
 * als Chip und der Hauptknopf „Weiter an …“ aus `forward.next` (Vertrag 1.39, 5.13.3); ein Klick auf die Karte öffnet die Akte.
 * Daten: `stations/mine` → `station/{id}/positions` (sortiert nach Termin) → `order/{id}/actions`; nur lesende Routen plus `action/forward`.
 * Volltest 2 Teil 2 V-18: Aufgaben ohne Position an der Station „Aufgaben“ (z. B. „Reklamation ausführen“) stehen als eigene Karte
 * dabei (`ld_ordo_task`, gleiche Auswahl wie die Station: offen, nicht zurückgestellt, ggf. nur ihr Arbeitsplatz); Klick öffnet die Akte.
 * Ab 1.52 (DESIGN.md 7.51): neben „Weiter an …“ der Knopf „Verschieben“ und das Kennzeichen „von …: Grund“; ab 1.53 „Abweichung“.
 * Ab 1.53.7 (DESIGN.md 7.53): Werkzeugkasten aus `moveButton`/`returnButton` der Stationszeilen.
 */
export default {
    template: `
<div class="lo-my-tasks" @click.stop>
    <sw-skeleton v-if="loading && !loaded" />
    <p v-else-if="error" class="ldd-muted">{{ error }}</p>
    <ldd-work-list v-else :items="shown" item-key="positionId" :total="items.length" :limit="Math.max(items.length, 1)" :loading="loading" @more="limit += 10">
        <template #card="{ item }">
            <ldd-work-card
                dense
                openable
                :number="item.positionNumber || '–'"
                :customer="item.customer || ''"
                :due="item.dueDate || null"
                :status="{ state: stateKind(item), label: item.isTask ? $tc('ld-ordo-insight.myTasks.task') : stateName(item.state) }"
                :next-step="nextStepOf(item)"
                :move="moveOf(item).move"
                :move-button="moveOf(item).moveButton"
                :return-button="moveOf(item).returnButton"
                :move-in="item.isTask ? null : (item.moveIn || null)"
                :flags="item.isTask ? [] : flagsOf(item)"
                :busy="busy === item.positionId"
                @open="openFile(item)"
                @next="forward(item, $event)"
            >
                <template #chips>
                    <ldd-chip :label="item.stationName" :icon="item.stationIcon || null" />
                    <lo-deadline-status :deadline="item.deadline || null" quiet />
                </template>
                <template #content>{{ item.label }}</template>
            </ldd-work-card>
        </template>
        <template #empty>
            <p class="ldd-muted">{{ $tc(otherRows.length ? 'ld-ordo-insight.myTasks.emptyOrdo' : 'ld-ordo-insight.myTasks.empty') }}</p>
        </template>
    </ldd-work-list>
    <!-- G-5: Arbeit an Stationen anderer Plugins (und „Mir zugewiesen“) wie in „Jetzt zu tun“, mit Sprung dorthin -->
    <div v-if="otherRows.length" class="lo-my-tasks__others">
        <p class="ldd-muted">{{ $tc('ld-ordo-insight.myTasks.others') }}</p>
        <ul>
            <li v-for="row in otherRows" :key="row.stationId || row.label">
                <router-link v-if="row.to" :to="row.to">{{ row.label }}</router-link>
                <span v-else>{{ row.label }}</span>
                <b class="lo-my-tasks__count" :class="{ 'is--warn': row.warn }">{{ row.value }}</b>
            </li>
        </ul>
    </div>
</div>`,

    props: {
        /** Zeilen aus „Jetzt zu tun“ mit Arbeit (`otherWork`); gezeigt werden die ohne Positionskarten hier: `[{label, value, warn, to, stationId}]` */
        others: { type: Array, required: false, default: () => [] },
        /** Volltest 2 A-7: auf der Startseite eines Arbeitsplatzes nur dessen Stationen */
        workspaceId: { type: String, required: false, default: null },
    },

    inject: ['repositoryFactory'],

    mixins: [Shopware.Mixin.getByName('notification')],

    data() {
        return { items: [], cardStations: [], actionsByOrder: {}, loading: false, loaded: false, error: null, busy: null, limit: 10 };
    },

    computed: {
        httpClient() {
            return Shopware.Application.getContainer('init').httpClient;
        },
        shown() {
            return this.items.slice(0, this.limit);
        },
        /** W-3: Arbeit aus „Jetzt zu tun“, zu der hier keine Karte steht (fremde Stationen, „Mir zugewiesen“, nicht geladene Stationen). */
        otherRows() {
            return this.loaded ? workWithoutCards(this.others, this.cardStations) : [];
        },
    },

    created() {
        this.load();
        // 1.52: nach Verschieben, Rückgängig und „Zurück an Absender“ neu laden
        this.offMoved = onMoved(() => this.load());
    },

    beforeUnmount() {
        this.offMoved?.();
    },

    methods: {
        async load() {
            this.loading = true;
            this.error = null;
            try {
                const mine = await api.mine();
                const stations = [];
                const taskStations = [];
                const seen = new Set();
                (mine?.workspaces || []).filter((workspace) => workspace.mode === 'edit' && (!this.workspaceId || workspace.id === this.workspaceId)).forEach((workspace) => (workspace.stations || []).forEach((station) => {
                    // Nur Ordo-Stationen: Proba, Opus und Vectura haben eigene Warteschlangen (sonst 404).
                    if ((station.plugin || 'ordo') === 'ordo' && station.kind !== 'list' && !seen.has(station.id)) {
                        seen.add(station.id);
                        stations.push({ ...station, workspaceId: workspace.id });
                        if (station.typeKey === 'ordo.tasks') {
                            taskStations.push({ ...station, workspaceId: workspace.id });
                        }
                    }
                }));
                const lists = await this.pooled(stations.slice(0, MAX_STATIONS), async (station) => {
                    const { data } = await this.httpClient.get(`/_action/ld-ordo/station/${station.id}/positions`, {
                        headers: authHeaders(), params: { page: 1, limit: PER_STATION, sort: 'dueDate' },
                    });
                    // W-3 (Zählvertrag 1.44): nur „zu tun“ als Karte, Wartende (Info) zählen auch im Zähler nicht
                    const rows = (Array.isArray(data?.positions) ? data.positions : Object.values(data?.positions || {})).filter((row) => row.todo !== false);
                    return rows.map((row) => ({ ...row, stationId: station.id, stationName: station.shortName || station.name, stationIcon: station.icon, workspaceId: station.workspaceId }));
                });
                const byPosition = new Map();
                lists.flat().forEach((row) => {
                    if (!byPosition.has(row.positionId)) {
                        byPosition.set(row.positionId, row);
                    }
                });
                const tasks = await this.loadTasks(taskStations);
                this.cardStations = [...new Set([...lists.flat(), ...tasks].map((row) => row.stationId))];
                this.items = [...byPosition.values(), ...tasks]
                    .map((row) => ({ ...row, due: row.dueDate || null }))
                    .sort(byUrgency);
                await this.loadActions();
            } catch (error) {
                this.items = [];
                this.cardStations = [];
                this.error = apiErrorText(error, this.$tc('ld-ordo-insight.widgets.failedText'));
            } finally {
                this.loading = false;
                this.loaded = true;
            }
        },

        /** V-18: offene Aufgaben ohne Position an den Aufgaben-Stationen (mit Position erscheinen sie schon über die Positionen). */
        async loadTasks(taskStations) {
            const lists = await this.pooled(taskStations.slice(0, MAX_STATIONS), async (station) => {
                const criteria = new Shopware.Data.Criteria(1, PER_STATION);
                criteria.addFilter(Shopware.Data.Criteria.equals('status', 'open'));
                criteria.addFilter(Shopware.Data.Criteria.equals('positionId', null));
                criteria.addFilter(Shopware.Data.Criteria.not('AND', [Shopware.Data.Criteria.equals('ordoOrderId', null)]));
                criteria.addFilter(Shopware.Data.Criteria.multi('OR', [
                    Shopware.Data.Criteria.equals('snoozedUntil', null),
                    Shopware.Data.Criteria.range('snoozedUntil', { lte: new Date().toISOString() }),
                ]));
                const workspaceId = station.config?.workspaceId;
                if (typeof workspaceId === 'string' && workspaceId) {
                    criteria.addFilter(Shopware.Data.Criteria.equals('workspaceId', workspaceId));
                }
                criteria.addAssociation('ordoOrder.order.orderCustomer');
                criteria.addSorting(Shopware.Data.Criteria.sort('createdAt', 'ASC'));
                const result = await this.repositoryFactory.create('ld_ordo_task').search(criteria);
                return [...result].map((task) => this.taskItem(task, station));
            });
            const byId = new Map();
            lists.flat().forEach((item) => byId.has(item.positionId) || byId.set(item.positionId, item));
            return [...byId.values()];
        },

        taskItem(task, station) {
            const order = task.ordoOrder?.order || null;
            const customer = order?.orderCustomer ? [order.orderCustomer.company, [order.orderCustomer.firstName, order.orderCustomer.lastName].filter(Boolean).join(' ')].filter(Boolean).join(' · ') : '';
            const key = `ld-ordo.tasks.types.${taskTypeKey(task.type, task.data)}`;
            const type = this.$te(key) ? this.$tc(key) : task.type;
            const text = task.data?.supplier || task.data?.message || task.data?.text || task.data?.errorText || '';
            return {
                positionId: `task-${task.id}`,
                isTask: true,
                taskId: task.id,
                ordoOrderId: task.ordoOrderId,
                positionNumber: order?.orderNumber || task.data?.orderNumber || '',
                customer,
                dueDate: task.dueAt || null,
                label: text ? `${type} · ${text}` : type,
                stationId: station.id,
                stationName: station.shortName || station.name,
                stationIcon: station.icon,
                workspaceId: station.workspaceId,
            };
        },

        /** `run` für jeden Eintrag, höchstens drei gleichzeitig; Fehler ergeben eine leere Liste. */
        async pooled(entries, run) {
            const queue = [...entries];
            const result = [];
            const worker = async () => {
                while (queue.length) {
                    const entry = queue.shift();
                    try {
                        // eslint-disable-next-line no-await-in-loop
                        result.push(await run(entry));
                    } catch {
                        result.push([]);
                    }
                }
            };
            await Promise.all([worker(), worker(), worker()]);
            return result;
        },

        async loadActions() {
            const ids = [...new Set(this.items.slice(0, 20).map((item) => item.ordoOrderId).filter(Boolean))].slice(0, MAX_ACTIONS);
            const loaded = await this.pooled(ids, async (id) => {
                const { data } = await this.httpClient.get(`/_action/ld-ordo/order/${id}/actions`, { headers: authHeaders() });
                return [[id, data?.positions || {}]];
            });
            this.actionsByOrder = Object.fromEntries(loaded.flat());
        },

        /**
         * Werkzeugkasten an Positionskarten (1.53.7, 7.53) aus der Stationszeile; ohne `moveButton` (älterer Server) „Verschieben“ wie 1.52
         * nur mit `ld_ordo.move` (hier stehen nur Stationen zum Bearbeiten). Aufgaben ohne Position haben keinen.
         */
        moveOf(item) {
            return boxProps(item.isTask ? null : item, {
                positionId: item.isTask ? null : item.positionId,
                label: item.positionNumber || item.label || '',
                workspaceId: item.workspaceId || null,
                fallback: !!Shopware.Service('acl')?.can('ld_ordo.move'),
            });
        },

        flagsOf(item) {
            return positionFlags(item, (key, count) => this.$tc(key, count, { count }));
        },

        nextStepOf(item) {
            if (item.isTask) {
                return null;
            }
            const forward = (this.actionsByOrder[item.ordoOrderId]?.[item.positionId]?.actions || []).find((action) => action.key === 'forward');
            if (!forward) {
                return null;
            }
            const next = forward.next || {};
            return {
                next: { label: labelOf(next.label, Shopware.State.get('session')?.currentLocale || 'de-DE') || this.$tc('ld-ordo.nextStep.nextStation'), final: !!next.final },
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
                this.createNotificationError({ message: apiErrorText(error, this.$tc('ld-ordo-insight.widgets.failedText')) });
            } finally {
                this.busy = null;
            }
        },

        openFile(item) {
            const area = Object.keys(AREAS).find((name) => Shopware.Service('acl').can(AREAS[name].privilege)) || 'service';
            const query = item.isTask
                ? { station: item.stationId, ws: item.workspaceId }
                : { position: item.positionId, ordoPosition: item.positionId, station: item.stationId, ws: item.workspaceId };
            this.$router.push({ name: 'ld.ordo.workspaceOrder', params: { area, id: item.ordoOrderId }, query }).catch(() => {});
        },

        stateName(state) {
            const key = `ld-ordo.states.${state}`;
            return this.$te(key) ? this.$tc(key) : state;
        },

        stateKind(item) {
            if (item.isTask) {
                return item.dueDate && new Date(item.dueDate) < new Date() ? 'warn' : 'ok';
            }
            if (item.state === 'on_hold' || item.offPath) {
                return 'warn';
            }
            return 'ok';
        },
    },
};
