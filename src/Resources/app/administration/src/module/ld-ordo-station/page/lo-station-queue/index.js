import api from '../../station-api';
import { urgency } from '../../../ld-ordo/page/lo-workspace/queue';
import { AREAS } from '../../../ld-ordo/constants';

import './lo-station-queue.scss';
import { apiErrorText, authHeaders } from '../../../../ld-admin-design/api';
import * as fmt from '../../../../ld-admin-design/format';

const { Mixin } = Shopware;
const LIMIT = 25;

/**
 * Liste einer Ordo-Station (Vertrag 1.22, admin-api.md 5.13.6/5.13.10): Positionen aus `GET /station/{id}/positions`, je Zeile Auftrag,
 * Kunde, Position, Status und „Weg verlassen“; Klick öffnet die Ordo-Akte im Arbeitsplatz (`ld.ordo.workspaceOrder`, Welle 1 O2) mit `?position=&station=`.
 * Darunter Weg und Knöpfe der gewählten Position (`lo-order-path` kompakt), damit man in der Liste weiterleiten kann.
 * Route `ld.ordo.station.queue` im Ordo-Rahmen; die Station markiert der Rahmen über `stationId`.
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
        <mt-empty-state
            v-else-if="loaded && !items.length"
            :headline="$tc(term ? 'ld-ordo-station.queue.noHits' : 'ld-ordo-station.queue.emptyTitle')"
            :description="$tc(term ? 'ld-ordo-station.queue.noHitsText' : 'ld-ordo-station.queue.emptyText')"
            icon="regular-check-circle"
        />
        <template v-else>
            <table class="lo-station-queue__table">
                <thead>
                    <tr>
                        <th>{{ $tc('ld-ordo-station.queue.colOrder') }}</th>
                        <th>{{ $tc('ld-ordo-station.queue.colPosition') }}</th>
                        <th>{{ $tc('ld-ordo-station.queue.colCustomer') }}</th>
                        <th>{{ $tc('ld-ordo-station.queue.colDue') }}</th>
                        <th>{{ $tc('ld-ordo-station.queue.colState') }}</th>
                        <th />
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="item in items"
                        :key="item.positionId"
                        :class="{ 'is--selected': selected === item.positionId }"
                        tabindex="0"
                        @click="selected = selected === item.positionId ? null : item.positionId"
                        @keydown.enter="selected = selected === item.positionId ? null : item.positionId"
                    >
                        <td><b>{{ item.positionNumber || '–' }}</b></td>
                        <td>
                            {{ item.label }}
                            <div v-if="item.supplierName" class="ldd-muted">{{ item.supplierName }}</div>
                        </td>
                        <td>{{ item.customer || '–' }}</td>
                        <td class="lo-station-queue__due">
                            <ldd-status v-if="item.dueDate" :state="dueState(item.dueDate)" :label="dueLabel(item.dueDate)" />
                            <span v-else class="ldd-muted">{{ $tc('ld-ordo-station.queue.noDue') }}</span>
                        </td>
                        <td>
                            <ldd-status :state="stateKind(item)" :label="stateName(item.state)" />
                            <ldd-chip
                                v-if="item.offPath"
                                color="neutral"
                                icon="regular-exclamation-triangle"
                                :label="$tc('ld-ordo.path.offPath')"
                                :title="$tc('ld-ordo.path.offPathHelp')"
                            />
                        </td>
                        <td class="lo-station-queue__open">
                            <!-- ab 1.25 (5.16.3, E17): Mail/Anrufen kompakt, Daten erst beim Klick -->
                            <lo-contact-buttons v-if="hasContactButtons && item.orderId" compact :order-id="item.orderId" :line-item-id="item.orderLineItemId || null" />
                            <router-link :to="fileRoute(item)" @click.stop>
                                {{ $tc('ld-ordo-station.queue.open') }}
                            </router-link>
                        </td>
                    </tr>
                </tbody>
            </table>

            <div v-if="selectedItem" class="lo-station-queue__path">
                <lo-order-path
                    :key="selectedItem.positionId"
                    :ordo-order-id="selectedItem.ordoOrderId"
                    :position-id="selectedItem.positionId"
                    :station-id="stationId"
                    compact
                    @changed="onChanged"
                />
            </div>

            <div v-if="total > limit" class="lo-station-queue__pages">
                <mt-button size="small" variant="secondary" :disabled="page <= 1 || loading" @click="go(page - 1)">{{ $tc('ld-ordo-station.queue.prev') }}</mt-button>
                <span class="ldd-muted">{{ $tc('ld-ordo-station.queue.page', 0, { page, pages }) }}</span>
                <mt-button size="small" variant="secondary" :disabled="page >= pages || loading" @click="go(page + 1)">{{ $tc('ld-ordo-station.queue.next') }}</mt-button>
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
    },

    watch: {
        stationId() {
            this.page = 1;
            this.term = '';
            this.selected = null;
            this.load();
            this.loadStation();
        },
    },

    created() {
        this.load();
        this.loadStation();
    },

    beforeUnmount() {
        window.clearTimeout(this.searchTimer);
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
            this.loading = true;
            this.error = null;
            try {
                const { data } = await this.httpClient.get(`/_action/ld-ordo/station/${this.stationId}/positions`, {
                    headers: authHeaders(),
                    params: { page: this.page, limit: this.limit, term: this.term || undefined, sort: this.sortByDue ? 'dueDate' : undefined },
                });
                this.items = Array.isArray(data?.positions) ? data.positions : Object.values(data?.positions || {});
                this.total = Number(data?.total || 0);
            } catch (error) {
                this.items = [];
                this.total = 0;
                this.error = error?.response?.status === 404
                    ? this.$tc('ld-ordo-station.queue.notFound')
                    : apiErrorText(error, this.$tc('ld-ordo-station.queue.error'));
            } finally {
                this.loading = false;
                this.loaded = true;
            }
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
            } catch {
                this.station = null;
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
