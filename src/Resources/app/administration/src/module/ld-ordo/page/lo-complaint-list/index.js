import { PROBLEM_TYPES, complaintStateKind, formatDate, keyLabel } from '../../component/lo-complaint-file/complaint';

const { Mixin } = Shopware;
const { Criteria } = Shopware.Data;

/** Filterchips (DESIGN.md 7.7): Status-Gruppen und „nach Frist“ (5.7.15); auch für die Station „Reklamationen“ (F16). */
export const COMPLAINT_FILTERS = {
    open: { states: ['submitted', 'supplier_notified', 'supplier_decided', 'in_review', 'waiting_for_customer', 'decided', 'executing'] },
    review: { states: ['submitted', 'supplier_decided', 'in_review'] },
    supplier: { states: ['supplier_notified'] },
    customer: { states: ['waiting_for_customer'] },
    executing: { states: ['decided', 'executing'] },
    late: { late: true },
    resolved: { states: ['resolved'] },
    all: {},
};

/**
 * Reklamationen (Vertrag 1.10/1.12, 5.7.12/5.7.15): alle Reklamationen über die DAL (`ld_ordo_complaint`), Filter nach
 * Status, „nach Frist“ und Art des Problems, Suche nach Reklamationsnummer (REKLA_…) bzw. Bestellnummer.
 */
export default {
    template: `
<sw-page class="lo-complaint-list" :class="lddDesignClass">
    <template #search-bar>
        <sw-search-bar initial-search-type="ld_ordo_complaint" :placeholder="$tc('ld-ordo.complaint.list.search')" :initial-search="term" @search="onSearch" />
    </template>
    <template #smart-bar-header>
        <h2>{{ $tc('ld-ordo.complaint.list.title') }} <span v-if="total !== null" class="ldd-muted">({{ total }})</span></h2>
    </template>
    <template #smart-bar-actions>
        <mt-button variant="secondary" @click="$router.push({ name: 'ld.ordo.list' })">
            {{ $tc('ld-ordo.complaint.list.toOrders') }}
        </mt-button>
    </template>
    <template #content>
        <div class="ldd-content">
            <ldd-info-card name="complaint-list" :title="$tc('ld-ordo.complaint.list.info.title')">{{ $tc('ld-ordo.complaint.list.info.text') }}</ldd-info-card>

            <div class="ldd-filters" role="group" :aria-label="$tc('ld-ordo.complaint.list.filterLabel')">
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
                <mt-select
                    v-model="problemType"
                    class="lo-complaint-list__problem"
                    :label="$tc('ld-ordo.complaint.fields.problemType')"
                    :help-text="$tc('ld-ordo.complaint.list.problemHelp')"
                    :options="problemOptions"
                    size="small"
                    @update:model-value="setProblem"
                />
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
                detail-route="ld.ordo.complaint"
                @page-change="onPageChange"
            >
                <template #column-number="{ item }">
                    <router-link :to="{ name: 'ld.ordo.complaint', params: { id: item.id } }">{{ item.number }}</router-link>
                    <div v-if="(item.positions?.length || 0) > 1" class="ldd-muted">{{ references(item) }}</div>
                </template>
                <template #column-ordoOrder.order.orderNumber="{ item }">
                    <router-link v-if="item.ordoOrderId" :to="{ name: 'ld.ordo.detail', params: { id: item.ordoOrderId } }">{{ item.ordoOrder?.order?.orderNumber || '–' }}</router-link>
                </template>
                <template #column-customer="{ item }">{{ customerName(item) }}</template>
                <template #column-problemType="{ item }">{{ keyLabel('problemTypes', item.problemType) }}</template>
                <template #column-state="{ item }">
                    <ldd-status :state="kind(item)" :label="keyLabel('states', item.state)" />
                </template>
                <template #column-deadlineAt="{ item }">
                    {{ item.deadlineAt ? formatDate(item.deadlineAt) : '–' }}
                    <ldd-status v-if="item.late" state="err" :label="$tc('ld-ordo.complaint.late')" />
                </template>
                <template #column-origin="{ item }">{{ keyLabel('channels', item.channel || item.origin) }}</template>
                <template #column-createdAt="{ item }">{{ formatDate(item.createdAt) }}</template>
                <template #actions="{ item }">
                    <sw-context-menu-item @click="$router.push({ name: 'ld.ordo.complaint', params: { id: item.id } })">
                        {{ $tc('ld-ordo.complaint.list.open') }}
                    </sw-context-menu-item>
                    <sw-context-menu-item v-if="item.ordoOrderId" @click="$router.push({ name: 'ld.ordo.detail', params: { id: item.ordoOrderId } })">
                        {{ $tc('ld-ordo.list.open') }}
                    </sw-context-menu-item>
                </template>
            </sw-entity-listing>

            <sw-empty-state
                v-else-if="!isLoading"
                :title="$tc('ld-ordo.complaint.list.emptyTitle')"
                :subline="$tc('ld-ordo.complaint.list.emptySubline')"
                icon="regular-exclamation-triangle"
                :absolute="false"
            >
                <template #actions>
                    <mt-button variant="secondary" @click="$router.push({ name: 'ld.ordo.list' })">{{ $tc('ld-ordo.complaint.list.toOrders') }}</mt-button>
                </template>
            </sw-empty-state>
        </div>
    </template>
</sw-page>`,

    inject: ['repositoryFactory'],

    mixins: [Mixin.getByName('ldd-design'), Mixin.getByName('listing')],

    metaInfo() {
        return { title: this.$createTitle() };
    },

    data() {
        return { items: null, total: null, isLoading: true, filter: 'open', problemType: null, counts: {}, sortBy: 'createdAt', sortDirection: 'DESC' };
    },

    computed: {
        repository() {
            return this.repositoryFactory.create('ld_ordo_complaint');
        },
        filterItems() {
            return Object.keys(COMPLAINT_FILTERS).map((name) => ({
                name,
                label: this.$tc(`ld-ordo.complaint.list.filter.${name}`),
                help: this.$tc(`ld-ordo.complaint.list.filter.${name}Help`),
            }));
        },
        problemOptions() {
            return [
                { value: null, label: this.$tc('ld-ordo.complaint.list.allProblems') },
                ...PROBLEM_TYPES.map((value) => ({ value, label: keyLabel(this, 'problemTypes', value) })),
            ];
        },
        columns() {
            return [
                { property: 'number', label: this.$tc('ld-ordo.complaint.columns.number'), primary: true, allowResize: true },
                { property: 'ordoOrder.order.orderNumber', label: this.$tc('ld-ordo.complaint.columns.order'), allowResize: true },
                { property: 'customer', label: this.$tc('ld-ordo.list.columnCustomer'), sortable: false, allowResize: true },
                { property: 'problemType', label: this.$tc('ld-ordo.complaint.columns.problem'), allowResize: true },
                { property: 'state', label: this.$tc('ld-ordo.complaint.columns.state'), allowResize: true },
                { property: 'deadlineAt', label: this.$tc('ld-ordo.complaint.columns.deadline'), allowResize: true },
                { property: 'origin', label: this.$tc('ld-ordo.complaint.fields.channel'), allowResize: true },
                { property: 'createdAt', label: this.$tc('ld-ordo.complaint.columns.createdAt'), allowResize: true },
            ];
        },
    },

    methods: {
        formatDate,

        keyLabel(group, key) {
            return keyLabel(this, group, key);
        },

        kind(item) {
            return complaintStateKind(item.state, item.resolution);
        },

        references(item) {
            return (item.positions || []).map((position) => position.reference).sort().join(', ');
        },

        customerName(item) {
            const customer = item.ordoOrder?.order?.orderCustomer;
            if (!customer) {
                return '–';
            }
            return customer.company || `${customer.firstName || ''} ${customer.lastName || ''}`.trim();
        },

        baseCriteria(name) {
            const criteria = new Criteria(this.page, this.limit);
            const filter = COMPLAINT_FILTERS[name] || {};
            if (filter.states) {
                criteria.addFilter(Criteria.equalsAny('state', filter.states));
            }
            if (filter.late) {
                criteria.addFilter(Criteria.equals('late', true));
            }
            if (this.problemType) {
                criteria.addFilter(Criteria.equals('problemType', this.problemType));
            }
            const term = (this.term || '').trim();
            if (term) {
                // „REKLA2_270001 - 1“, „270001 - 1“ oder „270001“: Nummer der Reklamation, Referenz einer Position, Bestellnummer
                criteria.addFilter(Criteria.multi('OR', [
                    Criteria.contains('number', term),
                    Criteria.contains('positions.reference', term),
                    Criteria.contains('ordoOrder.order.orderNumber', term),
                ]));
            }
            return criteria;
        },

        async getList() {
            this.isLoading = true;
            const criteria = this.baseCriteria(this.filter);
            criteria.addAssociation('positions');
            criteria.addAssociation('ordoOrder.order.orderCustomer');
            criteria.addSorting(Criteria.sort('late', 'DESC'));
            criteria.addSorting(Criteria.sort('createdAt', 'DESC'));
            try {
                const result = await this.repository.search(criteria);
                this.items = result;
                this.total = result.total;
            } catch {
                this.items = [];
                this.total = 0;
            } finally {
                this.isLoading = false;
            }
            this.loadCounts();
        },

        async loadCounts() {
            const counts = {};
            await Promise.all(this.filterItems.map(async ({ name }) => {
                const criteria = this.baseCriteria(name);
                criteria.setPage(1);
                criteria.setLimit(1);
                criteria.setTotalCountMode(1);
                try {
                    counts[name] = (await this.repository.searchIds(criteria)).total;
                } catch {
                    counts[name] = undefined;
                }
            }));
            this.counts = counts;
        },

        setFilter(name) {
            this.filter = name;
            this.page = 1;
            this.getList();
        },

        setProblem(value) {
            this.problemType = value;
            this.page = 1;
            this.getList();
        },
    },
};
