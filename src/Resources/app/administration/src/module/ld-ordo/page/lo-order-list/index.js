import { AREAS, BLOCKING, OPEN, FINISHED, designState, stateLabel } from '../../constants';
import { openWorkspaceWindow } from '../../../../ld-admin-design/workspace';
import { createScanReader } from '../lo-workspace/scan';
import { authHeaders } from '../../../../ld-admin-design/api';
import * as fmt from '../../../../ld-admin-design/format';

const { Mixin } = Shopware;
const { Criteria } = Shopware.Data;

/**
 * Leitstand: alle Aufträge mit dem Status ihrer Positionen (KONZEPT 4/7).
 * Filter: Braucht Aktion (wartet auf Kunde oder angehalten), Offen, Abgeschlossen.
 *
 * O3 (KOORDINATION-BEDIENUNG): Findet eine Suche genau einen Auftrag, öffnet sich sofort die Akte (bei genau einer
 * Position mit Sprung auf diese Position); bei mehreren Treffern bleibt die gefilterte Liste. Eine Suche gilt für alle
 * Aufträge (Filter „Alle“), damit ein Treffer nicht hinter „Braucht Aktion“ verschwindet.
 *
 * Ü1 (DESIGN.md 7.15): Einsprung aus anderen Arbeitsplätzen `#/ld/ordo/list?order=<orderId>&lineItem=<lineItemId>`
 * (Shopware-IDs). Gefiltert wird auf den Auftrag der Bestellung; eindeutig → Akte (mit Position), sonst gefilterte
 * Liste, ohne Treffer ein leerer Zustand mit „Zur Liste“. Wer nur Arbeitsplatz-Rechte hat, landet im Vollbild
 * (`ld.ordo.workspaceOrder`, ohne Treffer `ld.ordo.workspace`); dafür lässt der Workspace-Guard diese Route offen.
 *
 * Ü3: Ein Scanner wirkt auch ohne Klick in die Suchleiste (wie im Vollbild-Arbeitsplatz, lo-workspace/scan.js) und
 * sucht wie die Suchleiste; Eingaben in Felder und offene Dialoge bleiben unberührt.
 */
export default {
    template: `
<sw-page class="lo-order-list" :class="lddDesignClass">
    <template #search-bar>
        <sw-search-bar initial-search-type="ld_ordo_order" :placeholder="$tc('ld-ordo.search.placeholder')" :initial-search="term" @search="onSearchTerm" />
    </template>
    <template #smart-bar-header>
        <h2>{{ $tc('ld-ordo.list.title') }} <span v-if="total !== null" class="ldd-muted">({{ total }})</span></h2>
    </template>
    <template #smart-bar-actions>
        <ldd-design-switch />
        <mt-button variant="secondary" :title="$tc('ld-ordo.complaint.list.openHelp')" @click="$router.push({ name: 'ld.ordo.complaints' })">
            {{ $tc('ld-ordo.complaint.list.title') }}
        </mt-button>
        <mt-button variant="primary" :title="$tc('ld-ordo.workspace.openWindowHelp')" @click="openWorkspace">
            <mt-icon name="regular-external-link" size="14px" />
            {{ $tc('ld-ordo.workspace.openWindow') }}
        </mt-button>
    </template>
    <template #content>
        <div class="ldd-content">
            <ldd-info-card name="list" :title="$tc('ld-ordo.list.info.title')">{{ $tc('ld-ordo.list.info.text') }}</ldd-info-card>

            <mt-banner v-if="entry" variant="info" class="lo-order-list__entry">
                {{ $tc('ld-ordo.list.entry.active') }}
                <router-link :to="{ name: 'ld.ordo.list' }">{{ $tc('ld-ordo.list.entry.clear') }}</router-link>
            </mt-banner>

            <div v-if="!entry" class="ldd-filters" role="group">
                <button
                    v-for="item in filterItems"
                    :key="item.name"
                    type="button"
                    class="ldd-filter"
                    :class="{ 'is--active': filter === item.name }"
                    :aria-pressed="filter === item.name ? 'true' : 'false'"
                    :title="item.help"
                    @click="setFilter(item.name)"
                >
                    {{ item.label }}
                    <b v-if="counts[item.name] !== undefined">{{ counts[item.name] }}</b>
                </button>
            </div>

            <sw-entity-listing
                v-if="items && items.length"
                :items="items"
                :repository="repository"
                :columns="columns"
                :is-loading="isLoading"
                :show-selection="false"
                :allow-inline-edit="false"
                :allow-column-edit="false"
                :full-page="false"
                detail-route="ld.ordo.detail"
                @page-change="onPageChange"
            >
                <template #column-order.orderNumber="{ item }">
                    <router-link :to="{ name: 'ld.ordo.detail', params: { id: item.id } }">{{ item.order?.orderNumber }}</router-link>
                </template>
                <template #column-order.orderDateTime="{ item }">{{ formatDate(item.order?.orderDateTime) }}</template>
                <template #column-customer="{ item }">
                    {{ customerName(item) }}
                    <!-- ab 1.25 (5.16.3, E17) -->
                    <lo-contact-buttons v-if="hasContactButtons && item.orderId" compact :order-id="item.orderId" />
                </template>
                <template #column-positions="{ item }">
                    <span class="lo-order-list__states">
                        <ldd-status v-for="group in stateGroups(item)" :key="group.key" :state="group.kind" :label="group.count + ' × ' + group.label" />
                    </span>
                </template>
                <template #column-order.amountNet="{ item }">
                    <span class="lo-num">{{ currency(item.order?.amountNet) }}</span>
                </template>
                <template #actions="{ item }">
                    <sw-context-menu-item @click="$router.push({ name: 'ld.ordo.detail', params: { id: item.id } })">
                        {{ $tc('ld-ordo.list.open') }}
                    </sw-context-menu-item>
                </template>
            </sw-entity-listing>

            <sw-empty-state
                v-else-if="!isLoading && entry"
                :title="$tc('ld-ordo.list.entry.emptyTitle')"
                :subline="$tc('ld-ordo.list.entry.emptySubline')"
                icon="regular-search"
                :absolute="false"
            >
                <template #actions>
                    <mt-button variant="secondary" @click="$router.push({ name: 'ld.ordo.list' })">
                        {{ $tc('ld-ordo.list.entry.toList') }}
                    </mt-button>
                </template>
            </sw-empty-state>

            <sw-empty-state
                v-else-if="!isLoading"
                :title="$tc('ld-ordo.list.emptyTitle')"
                :subline="$tc('ld-ordo.list.emptySubline')"
                icon="regular-clipboard"
                :absolute="false"
            />
        </div>
    </template>
</sw-page>`,

    inject: ['repositoryFactory', 'acl'],

    mixins: [Mixin.getByName('ldd-design'), Mixin.getByName('listing')],

    metaInfo() {
        return { title: this.$createTitle() };
    },

    data() {
        const query = this.$route?.query || {};
        const searching = !!query.term || !!query.order;

        return {
            items: null,
            total: null,
            isLoading: true,
            filter: searching ? 'all' : 'action',
            counts: {},
            sortBy: 'createdAt',
            sortDirection: 'DESC',
            // O3: nach einer neuen Suche einen eindeutigen Treffer gleich als Akte öffnen (nicht beim Blättern)
            openSingle: searching,
            searchPositionIds: [],
        };
    },

    computed: {
        repository() {
            return this.repositoryFactory.create('ld_ordo_order');
        },
        /** Einsprung aus einem anderen Arbeitsplatz (Ü1): Shopware-IDs aus der Adresse, sonst null. */
        entry() {
            const query = this.$route?.query || {};
            const id = (value) => (/^[0-9a-f]{32}$/i.test(String(value || '')) ? String(value).toLowerCase() : null);
            const order = id(query.order);

            return order ? { order, lineItem: id(query.lineItem) } : null;
        },
        filterItems() {
            return ['action', 'open', 'finished', 'all'].map((name) => ({
                name,
                label: this.$tc(`ld-ordo.list.filter.${name}`),
                help: this.$tc(`ld-ordo.list.filter.${name}Help`),
            }));
        },
        hasContactButtons() {
            return Shopware.Component.getComponentRegistry().has('lo-contact-buttons') && Shopware.Service('acl').can('order:read');
        },
        columns() {
            return [
                { property: 'order.orderNumber', label: this.$tc('ld-ordo.list.columnNumber'), primary: true, allowResize: true },
                { property: 'order.orderDateTime', label: this.$tc('ld-ordo.list.columnDate'), allowResize: true },
                { property: 'customer', label: this.$tc('ld-ordo.list.columnCustomer'), sortable: false, allowResize: true },
                { property: 'positions', label: this.$tc('ld-ordo.list.columnPositions'), sortable: false, allowResize: true },
                { property: 'order.amountNet', label: this.$tc('ld-ordo.list.columnAmount'), align: 'right', allowResize: true },
            ];
        },
    },

    mounted() {
        this.scanReader = createScanReader({ onScan: (term) => this.onSearchTerm(term) });
        document.addEventListener('keydown', this.onScanKeydown, true);
    },

    beforeUnmount() {
        document.removeEventListener('keydown', this.onScanKeydown, true);
    },

    methods: {
        /** Ü3: Tastendruck an den Scan-Leser, nicht bei offenem Dialog. */
        onScanKeydown(event) {
            if (document.querySelector('.sw-modal, .mt-modal')) {
                this.scanReader?.reset();
                return;
            }
            if (this.scanReader?.handle(event)) {
                event.preventDefault();
                event.stopPropagation();
            }
        },

        stateFilter(name) {
            const states = { action: BLOCKING, open: OPEN, finished: FINISHED }[name];
            return states ? [Criteria.equalsAny('positions.stateMachineState.technicalName', states)] : [];
        },

        baseCriteria(name) {
            const criteria = new Criteria(this.page, this.limit);
            this.stateFilter(name).forEach((filter) => criteria.addFilter(filter));
            if (name === 'finished') {
                // abgeschlossen = keine offene Position mehr
                criteria.addFilter(Criteria.not('AND', [Criteria.equalsAny('positions.stateMachineState.technicalName', OPEN)]));
            }
            return criteria;
        },

        async getList() {
            this.isLoading = true;
            if (this.isWorkspaceOnly() && !this.entry && !this.term) {
                // Arbeitsplatz-Benutzer ohne Einsprung: wie bisher der Guard, auf den Arbeitsplatz
                this.$router.replace({ name: 'ld.ordo.workspace' });
                return;
            }
            const entry = this.entry;
            const criteria = this.baseCriteria(entry ? 'all' : this.filter);
            this.searchPositionIds = [];
            if (entry) {
                criteria.addFilter(Criteria.equals('orderId', entry.order));
                if (entry.lineItem) {
                    criteria.addFilter(Criteria.equals('positions.orderLineItemId', entry.lineItem));
                }
            } else {
                await this.applySearch(criteria);
            }
            criteria.addAssociation('order.orderCustomer');
            criteria.getAssociation('positions').addAssociation('stateMachineState');
            criteria.addSorting(Criteria.sort('order.orderDateTime', 'DESC'));
            const openSingle = this.openSingle;
            this.openSingle = false;
            try {
                const result = await this.repository.search(criteria);
                if (openSingle && result.total === 1 && this.openFile(result.first())) {
                    return;
                }
                if (this.isWorkspaceOnly()) {
                    this.$router.replace({ name: 'ld.ordo.workspace' });
                    return;
                }
                this.items = result;
                this.total = result.total;
            } finally {
                this.isLoading = false;
            }
            this.loadCounts();
        },

        /**
         * O3: eindeutigen Treffer als Akte öffnen. `replace`, damit „Zurück“ nicht wieder in der Liste landet, die
         * sofort weiterleitet. Gibt false zurück, wenn es nichts zu öffnen gibt.
         */
        openFile(item) {
            if (!item?.id) {
                return false;
            }
            const positionId = this.focusPosition(item);
            const query = positionId ? { position: positionId } : {};
            if (this.isWorkspaceOnly()) {
                this.$router.replace({ name: 'ld.ordo.workspaceOrder', params: { area: this.workspaceArea(), id: item.id }, query });
                return true;
            }
            this.$router.replace({ name: 'ld.ordo.detail', params: { id: item.id }, query });

            return true;
        },

        /** Position, auf die die Akte springt: beim Einsprung die Bestellposition, sonst genau eine gefundene Position. */
        focusPosition(item) {
            if (this.entry) {
                const position = this.entry.lineItem
                    ? (item.positions || []).find((entry) => entry.orderLineItemId === this.entry.lineItem)
                    : null;
                return position?.id || null;
            }
            const found = (item.positions || []).filter((position) => this.searchPositionIds.includes(position.id));

            return found.length === 1 ? found[0].id : null;
        },

        /** Nur Arbeitsplatz-Rechte (Workspace-Guard, DESIGN.md 7.12)? Dann Vollbild statt Administration. */
        isWorkspaceOnly() {
            return !!window.ldAdminWorkspaces?.isWorkspaceOnly?.();
        },

        /** Erster Bereich, den der Benutzer darf (wie lo-workspace); Kundenservice als Rückfall. */
        workspaceArea() {
            return Object.keys(AREAS).find((name) => this.acl.can(AREAS[name].privilege)) || 'service';
        },

        /** Neue Suche aus der Suchleiste: über alle Aufträge, eindeutiger Treffer öffnet die Akte (O3). */
        onSearchTerm(value) {
            this.openSingle = !!(value || '').trim();
            if (this.openSingle) {
                this.filter = 'all';
            }
            this.onSearch(value);
        },

        /**
         * Suche (Vertrag 1.9, 5.6): erst GET /search („269453 - 1“, „269453-1“, „269453“, „com-409914“), Treffer als
         * ID-Filter; findet sie nichts, die normale Volltextsuche der Akte.
         */
        async applySearch(criteria) {
            const term = (this.term || '').trim();
            if (term.length < 2) {
                criteria.setTerm(this.term);
                return;
            }
            try {
                const httpClient = Shopware.Application.getContainer('init').httpClient;
                const headers = authHeaders();
                const { data } = await httpClient.get('/_action/ld-ordo/search', { headers, params: { term } });
                if (data?.ordoOrderIds?.length) {
                    criteria.addFilter(Criteria.equalsAny('id', data.ordoOrderIds));
                    this.searchPositionIds = data.positionIds || [];
                    return;
                }
            } catch {
                // Suche nicht erreichbar: Volltext wie bisher
            }
            criteria.setTerm(this.term);
        },

        async loadCounts() {
            const counts = {};
            await Promise.all(this.filterItems.map(async ({ name }) => {
                const criteria = this.baseCriteria(name);
                criteria.setLimit(1);
                criteria.setTotalCountMode(1);
                counts[name] = (await this.repository.searchIds(criteria)).total;
            }));
            this.counts = counts;
        },

        openWorkspace() {
            // eigenes Browserfenster (DESIGN.md 7.12); ein zweiter Klick holt dasselbe Fenster nach vorn
            openWorkspaceWindow('ld.ordo.workspace');
        },

        setFilter(name) {
            this.filter = name;
            this.page = 1;
            this.getList();
        },

        stateGroups(item) {
            const groups = {};
            (item.positions || []).forEach((position) => {
                const state = position.stateMachineState;
                if (!state) {
                    return;
                }
                groups[state.technicalName] ??= { key: state.technicalName, label: stateLabel(this, state), count: 0 };
                groups[state.technicalName].count += 1;
            });
            return Object.values(groups).map((group) => ({ ...group, kind: designState(group.key) }));
        },

        customerName(item) {
            const customer = item.order?.orderCustomer;
            if (!customer) {
                return '–';
            }
            return customer.company || `${customer.firstName || ''} ${customer.lastName || ''}`.trim();
        },

        formatDate(value) {
            return value ? fmt.formatDateTime(value) : '–';
        },

        currency(value) {
            return value === undefined || value === null ? '–' : fmt.formatMoney(value);
        },
    },
};
