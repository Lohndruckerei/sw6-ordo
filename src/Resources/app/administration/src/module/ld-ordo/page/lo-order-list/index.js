import { BLOCKING, OPEN, FINISHED, designState, stateLabel } from '../../constants';
import { openWorkspaceWindow } from '../../../../ld-admin-design/workspace';

const { Mixin } = Shopware;
const { Criteria } = Shopware.Data;

/**
 * Leitstand: alle Aufträge mit dem Status ihrer Positionen (KONZEPT 4/7).
 * Filter: Braucht Aktion (wartet auf Kunde oder angehalten), Offen, Abgeschlossen.
 *
 * O3 (KOORDINATION-BEDIENUNG): Findet eine Suche genau einen Auftrag, öffnet sich sofort die Akte (bei genau einer
 * Position mit Sprung auf diese Position); bei mehreren Treffern bleibt die gefilterte Liste. Eine Suche gilt für alle
 * Aufträge (Filter „Alle“), damit ein Treffer nicht hinter „Braucht Aktion“ verschwindet.
 */
export default {
    template: `
<sw-page class="lo-order-list" :class="loDesignClass">
    <template #search-bar>
        <sw-search-bar initial-search-type="ld_ordo_order" :placeholder="$tc('ld-ordo.search.placeholder')" :initial-search="term" @search="onSearchTerm" />
    </template>
    <template #smart-bar-header>
        <h2>{{ $tc('ld-ordo.list.title') }} <span v-if="total !== null" class="lo-muted">({{ total }})</span></h2>
    </template>
    <template #smart-bar-actions>
        <lo-design-switch />
        <mt-button variant="primary" :title="$tc('ld-ordo.workspace.openWindowHelp')" @click="openWorkspace">
            <mt-icon name="regular-external-link" size="14px" />
            {{ $tc('ld-ordo.workspace.openWindow') }}
        </mt-button>
    </template>
    <template #content>
        <div class="lo-content">
            <lo-info-card name="list" :title="$tc('ld-ordo.list.info.title')">{{ $tc('ld-ordo.list.info.text') }}</lo-info-card>

            <div class="lo-filters" role="group">
                <button
                    v-for="item in filterItems"
                    :key="item.name"
                    type="button"
                    class="lo-filter"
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
                <template #column-customer="{ item }">{{ customerName(item) }}</template>
                <template #column-positions="{ item }">
                    <span class="lo-order-list__states">
                        <lo-status v-for="group in stateGroups(item)" :key="group.key" :state="group.kind" :label="group.count + ' × ' + group.label" />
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
                v-else-if="!isLoading"
                :title="$tc('ld-ordo.list.emptyTitle')"
                :subline="$tc('ld-ordo.list.emptySubline')"
                icon="regular-clipboard"
                :absolute="false"
            />
        </div>
    </template>
</sw-page>`,

    inject: ['repositoryFactory'],

    mixins: [Mixin.getByName('lo-design'), Mixin.getByName('listing')],

    metaInfo() {
        return { title: this.$createTitle() };
    },

    data() {
        const query = this.$route?.query || {};
        const searching = !!query.term;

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
        filterItems() {
            return ['action', 'open', 'finished', 'all'].map((name) => ({
                name,
                label: this.$tc(`ld-ordo.list.filter.${name}`),
                help: this.$tc(`ld-ordo.list.filter.${name}Help`),
            }));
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

    methods: {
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
            const criteria = this.baseCriteria(this.filter);
            this.searchPositionIds = [];
            await this.applySearch(criteria);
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
            this.$router.replace({
                name: 'ld.ordo.detail',
                params: { id: item.id },
                query: positionId ? { position: positionId } : {},
            });

            return true;
        },

        /** Position, auf die die Akte springt: genau eine gefundene Position des Auftrags, sonst keine. */
        focusPosition(item) {
            const found = (item.positions || []).filter((position) => this.searchPositionIds.includes(position.id));

            return found.length === 1 ? found[0].id : null;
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
                const headers = { Authorization: `Bearer ${Shopware.Service('loginService').getToken()}` };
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
            return value ? Shopware.Utils.format.date(value) : '–';
        },

        currency(value) {
            return value === undefined || value === null ? '–' : Shopware.Utils.format.currency(value, 'EUR');
        },
    },
};
