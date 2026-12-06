import { AREAS, COMPLETE, designState, positionNumber, stateLabel } from '../../constants';
import './lo-workspace.scss';

const { Mixin } = Shopware;
const { Criteria } = Shopware.Data;

/**
 * Vollbild-Arbeitsplatz (KONZEPT 7, Fahrplan Schritt 4): eigene Route ohne Shopware-Menü, auch als eigenes Fenster.
 * Rahmen (Kopfleiste, Reiter, Umschalter, Erklärkarte, Scroll-Bereich) kommt aus ld-admin-design
 * (`lo-workspace-frame`, DESIGN.md 7.12); hier nur das Fachliche: je Bereich eine Warteschlange der Positionen
 * (älteste Bestellung zuerst), „Abschließen“ schaltet zum nächsten Schritt, „Weiterleiten“ an jede Station
 * (überspringen, zurückschieben), dazu die Akte. Termin und Ampel folgen mit den Terminen (Fahrplan Schritt 7).
 */
export default {
    template: `
<lo-workspace-frame
    class="lo-workspace"
    route="ld.ordo.workspace"
    :title="$tc('ld-ordo.workspace.title')"
    icon="regular-clipboard"
    :areas="areaItems"
    :active="activeArea"
    :heading="activeArea ? $tc('ld-ordo.workspace.areas.' + activeArea + '.title') : null"
    :info="activeArea ? $tc('ld-ordo.workspace.areas.' + activeArea + '.info') : null"
    :file-title="ordoOrderId ? $tc('ld-ordo.detail.title', { number: openOrder?.orderNumber || '…' }) : null"
    @select="selectArea"
    @close-file="closeOrder"
>
        <lo-order-file
            v-if="ordoOrderId"
            :ordo-order-id="ordoOrderId"
            :focus-position-id="focusPositionId"
            @loaded="openOrder = $event?.order || null"
        />

        <template v-else-if="activeArea">
            <form class="lo-workspace__search" role="search" @submit.prevent="search">
                <mt-text-field
                    v-model="term"
                    :label="$tc('ld-ordo.search.label')"
                    :help-text="$tc('ld-ordo.search.help')"
                    :placeholder="$tc('ld-ordo.search.placeholder')"
                />
                <mt-button variant="secondary" type="submit" :disabled="term.trim().length < 2 || isSearching" :is-loading="isSearching">
                    <mt-icon name="regular-search" size="16px" />
                    {{ $tc('ld-ordo.search.button') }}
                </mt-button>
            </form>
            <mt-banner v-if="searchIds" variant="info" class="lo-workspace__search-result">
                {{ $tc('ld-ordo.search.result', searchIds.length, { count: searchIds.length, term: searchTerm }) }}
                <a href="#" @click.prevent="clearSearch">{{ $tc('ld-ordo.search.clear') }}</a>
            </mt-banner>

            <lo-task-list v-if="!searchIds" :key="'tasks-' + activeArea + '-' + taskKey" :area="activeArea" @open="openTask" />

            <div v-if="!searchIds" class="lo-filters" role="group" :aria-label="$tc('ld-ordo.workspace.filterLabel')">
                <button
                    v-for="item in filterItems"
                    :key="item.name"
                    type="button"
                    class="lo-filter"
                    :class="{ 'is--active': stateFilter === item.name }"
                    :aria-pressed="stateFilter === item.name ? 'true' : 'false'"
                    @click="setStateFilter(item.name)"
                >
                    {{ item.label }} <b>{{ item.count }}</b>
                </button>
            </div>

            <div v-if="positions.length" class="lo-workspace__queue-scroll">
            <table class="lo-workspace__queue">
                <thead>
                    <tr>
                        <th>{{ $tc('ld-ordo.workspace.columnOrder') }}</th>
                        <th>{{ $tc('ld-ordo.detail.columnPosition') }}</th>
                        <th class="lo-num">{{ $tc('ld-ordo.detail.columnQuantity') }}</th>
                        <th>{{ $tc('ld-ordo.detail.columnState') }}</th>
                        <th>{{ $tc('ld-ordo.workspace.columnActions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="position in positions" :key="position.id">
                        <td>
                            <a href="#" class="lo-workspace__order" @click.prevent="openFile(position)">{{ number(position) }}</a>
                            <div class="lo-muted">{{ customerName(position) }} · {{ formatDate(order(position)?.orderDateTime) }}</div>
                        </td>
                        <td>
                            <strong>{{ position.orderLineItem?.label }}</strong>
                            <div v-if="position.orderLineItem?.payload?.productNumber" class="lo-muted">{{ position.orderLineItem.payload.productNumber }}</div>
                            <div v-if="position.supplierReference" class="lo-muted" :title="$tc('ld-ordo.supplierReference.label')">
                                {{ $tc('ld-ordo.supplierReference.short', 0, { reference: position.supplierReference }) }}
                            </div>
                        </td>
                        <td class="lo-num">{{ position.orderLineItem?.quantity }}</td>
                        <td>
                            <lo-position-state :state="position.stateMachineState" />
                            <div v-if="position.holdReason" class="lo-muted">{{ position.holdReason }}</div>
                        </td>
                        <td class="lo-workspace__actions">
                            <mt-button
                                v-if="completeAction(position) && canWork"
                                variant="primary"
                                size="large"
                                @click="openTransition(position, completeAction(position))"
                            >
                                {{ $tc('ld-ordo.actions.' + completeAction(position)) }}
                            </mt-button>
                            <mt-button v-if="canWork" variant="secondary" size="large" @click="openTransition(position, null)">
                                {{ $tc('ld-ordo.transition.forward') }}…
                            </mt-button>
                            <mt-button variant="secondary" size="large" @click="openFile(position)">
                                {{ $tc('ld-ordo.workspace.openFile') }}
                            </mt-button>
                        </td>
                    </tr>
                </tbody>
            </table>
            </div>

            <sw-pagination
                v-if="total > limit"
                :page="page"
                :limit="limit"
                :total="total"
                :steps="[limit]"
                @page-change="onPageChange"
            />

            <mt-empty-state
                v-if="!isLoading && !positions.length"
                :headline="$tc('ld-ordo.workspace.emptyTitle')"
                :description="$tc('ld-ordo.workspace.emptyText')"
                icon="regular-checkmark"
            />
        </template>

    <lo-transition-modal
        v-if="pending && pending.transitions"
        :position="pending.position"
        :transitions="pending.transitions"
        :action="pending.action"
        :state-names="stateNames"
        @close="pending = null"
        @done="onTransitionDone"
    />
</lo-workspace-frame>`,

    inject: ['repositoryFactory', 'acl', 'loginService'],

    mixins: [Mixin.getByName('notification')],

    props: {
        area: { type: String, default: null },
        ordoOrderId: { type: String, default: null },
    },

    data() {
        return {
            positions: [],
            total: 0,
            page: 1,
            limit: 25,
            counts: {},
            stateFilter: 'all',
            stateNames: {},
            isLoading: false,
            pending: null,
            openOrder: null,
            term: '',
            searchTerm: '',
            searchIds: null,
            isSearching: false,
            taskKey: 0,
        };
    },

    computed: {
        repository() {
            return this.repositoryFactory.create('ld_ordo_position');
        },
        allowedAreas() {
            const areas = Object.keys(AREAS).filter((name) => this.acl.can(AREAS[name].privilege));
            // Leitstand-Berechtigte ohne eigenen Bereich arbeiten in der Kundenservice-Sicht
            return areas.length || !this.acl.can('ld_ordo.viewer') ? areas : ['service'];
        },
        activeArea() {
            return this.allowedAreas.includes(this.area) ? this.area : (this.allowedAreas[0] || null);
        },
        areaItems() {
            return this.allowedAreas.map((name) => ({
                name,
                label: this.$tc(`ld-ordo.workspace.areas.${name}.tab`),
                icon: AREAS[name].icon,
            }));
        },
        areaStates() {
            return this.activeArea ? AREAS[this.activeArea].states : [];
        },
        filterItems() {
            const total = Object.values(this.counts).reduce((sum, count) => sum + count, 0);
            return [
                { name: 'all', label: this.$tc('ld-ordo.workspace.filterAll'), count: total },
                ...this.areaStates
                    .filter((state) => this.activeArea !== 'chef' || this.counts[state])
                    .map((state) => ({ name: state, label: this.stateNames[state] || state, count: this.counts[state] || 0 })),
            ];
        },
        /** Position, zu der die Suche springt (Query `position` der Akte-Route). */
        focusPositionId() {
            return this.$route?.query?.position || null;
        },
        canWork() {
            return ['ld_ordo.editor', 'ld_ordo.artwork', 'ld_ordo.production', 'ld_ordo.shipping'].some((key) => this.acl.can(key));
        },
        httpClient() {
            return Shopware.Application.getContainer('init').httpClient;
        },
    },

    watch: {
        activeArea() {
            this.searchIds = null;
            this.stateFilter = 'all';
            this.page = 1;
            this.load();
        },
    },

    created() {
        this.loadStateNames();
        this.load();
    },

    methods: {
        criteria(states) {
            const criteria = new Criteria(this.page, this.limit);
            criteria.addFilter(Criteria.equalsAny('stateMachineState.technicalName', states));
            if (this.activeArea === 'production') {
                // Produktion: freigegebene Positionen nur, wenn sie intern gefertigt werden (Zuteilung, KONZEPT E18)
                criteria.addFilter(Criteria.multi('OR', [
                    Criteria.not('AND', [Criteria.equals('stateMachineState.technicalName', 'released')]),
                    Criteria.equals('target', 'internal'),
                ]));
            }
            return criteria;
        },

        async load() {
            if (!this.activeArea || this.ordoOrderId) {
                return;
            }
            this.isLoading = true;
            const states = this.stateFilter === 'all' ? this.areaStates : [this.stateFilter];
            // Suchtreffer (Vertrag 1.9, 5.6): genau diese Positionen, über alle Bereiche und Status
            const criteria = this.searchIds ? new Criteria(this.page, this.limit) : this.criteria(states);
            if (this.searchIds) {
                criteria.addFilter(Criteria.equalsAny('id', this.searchIds));
            }
            criteria.addAssociation('stateMachineState').addAssociation('orderLineItem');
            criteria.addAssociation('ordoOrder.order.orderCustomer');
            criteria.addSorting(Criteria.sort('ordoOrder.order.orderDateTime', 'ASC'));
            criteria.addSorting(Criteria.sort('orderLineItem.position', 'ASC'));
            criteria.setTotalCountMode(1);
            try {
                const result = await this.repository.search(criteria);
                this.positions = [...result];
                this.total = result.total;
            } finally {
                this.isLoading = false;
            }
            if (!this.searchIds) {
                this.loadCounts();
            }
        },

        /**
         * Suche über GET /search (Vertrag 1.9, 5.6): „269453 - 1“, „269453-1“, „269453“ oder „com-409914“.
         * Ein Auftrag → direkt in die Akte (bei genau einer Position dorthin); mehrere → Treffer in der Warteschlange.
         */
        async search() {
            const term = this.term.trim();
            if (term.length < 2) {
                return;
            }
            this.isSearching = true;
            try {
                const headers = { Authorization: `Bearer ${this.loginService.getToken()}` };
                const { data } = await this.httpClient.get('/_action/ld-ordo/search', { headers, params: { term } });
                const orders = data?.ordoOrderIds || [];
                const positions = data?.positionIds || [];
                if (!orders.length && !positions.length) {
                    this.createNotificationInfo({ message: this.$tc('ld-ordo.search.none', 0, { term }) });
                    return;
                }
                if (orders.length === 1) {
                    this.openTask({ ordoOrderId: orders[0], positionId: positions.length === 1 ? positions[0] : null });
                    return;
                }
                this.searchTerm = term;
                this.searchIds = positions.length ? positions : ['00000000000000000000000000000000'];
                this.page = 1;
                this.load();
            } catch (error) {
                this.createNotificationError({ message: error?.response?.data?.errors?.[0]?.detail || this.$tc('ld-ordo.search.error') });
            } finally {
                this.isSearching = false;
            }
        },

        clearSearch() {
            this.searchIds = null;
            this.searchTerm = '';
            this.term = '';
            this.page = 1;
            this.load();
        },

        /** Akte eines Auftrags öffnen, optional mit Sprung zur Position (Aufgabe, Suche). */
        openTask({ ordoOrderId, positionId }) {
            if (!ordoOrderId) {
                return;
            }
            this.$router.push({
                name: 'ld.ordo.workspaceOrder',
                params: { area: this.activeArea, id: ordoOrderId },
                query: positionId ? { position: positionId } : {},
            });
        },

        number(position) {
            return positionNumber(position);
        },

        async loadCounts() {
            const criteria = this.criteria(this.areaStates);
            criteria.setLimit(1);
            criteria.addAggregation(Criteria.terms('states', 'stateMachineState.technicalName', null, null, null));
            const result = await this.repository.search(criteria);
            const buckets = result.aggregations?.states?.buckets || [];
            this.counts = Object.fromEntries(buckets.map((bucket) => [bucket.key, bucket.count]));
        },

        async loadStateNames() {
            const criteria = new Criteria(1, 50);
            criteria.addFilter(Criteria.equals('stateMachine.technicalName', 'ld_ordo_position.state'));
            const states = await this.repositoryFactory.create('state_machine_state').search(criteria);
            this.stateNames = Object.fromEntries(states.map((state) => [state.technicalName, stateLabel(this, state)]));
        },

        setStateFilter(name) {
            this.stateFilter = name;
            this.page = 1;
            this.load();
        },

        onPageChange({ page }) {
            this.page = page;
            this.load();
        },

        selectArea(name) {
            this.$router.push({ name: 'ld.ordo.workspace', params: { area: name } });
        },

        openFile(position) {
            this.$router.push({ name: 'ld.ordo.workspaceOrder', params: { area: this.activeArea, id: position.ordoOrderId } });
        },

        closeOrder() {
            this.$router.push({ name: 'ld.ordo.workspace', params: { area: this.activeArea } }).then(() => {
                this.taskKey += 1;
                this.load();
            });
        },

        completeAction(position) {
            const action = COMPLETE[position.stateMachineState?.technicalName] || null;
            // In Produktion geben nur bei interner Fertigung; Lieferanten-Positionen gehen über die Akte an den Lieferanten
            return action === 'start_production' && position.target !== 'internal' ? null : action;
        },

        async openTransition(position, action) {
            this.pending = { position, action, transitions: null };
            try {
                const headers = { Authorization: `Bearer ${this.loginService.getToken()}` };
                const { data } = await this.httpClient.get(`/_action/ld-ordo/position/${position.id}/transitions`, { headers });
                if (action && !data.transitions.some((transition) => transition.action === action)) {
                    this.createNotificationError({ message: this.$tc('ld-ordo.detail.errorTransition') });
                    this.pending = null;
                    return;
                }
                this.pending = { ...this.pending, transitions: data.transitions };
            } catch {
                this.pending = null;
                this.createNotificationError({ message: this.$tc('ld-ordo.detail.errorTransition') });
            }
        },

        onTransitionDone() {
            this.pending = null;
            this.load();
        },

        order(position) {
            return position.ordoOrder?.order || null;
        },

        customerName(position) {
            const customer = this.order(position)?.orderCustomer;
            return customer ? (customer.company || `${customer.firstName || ''} ${customer.lastName || ''}`.trim()) : '–';
        },

        designState,

        formatDate(value) {
            return value ? Shopware.Utils.format.date(value, { hour: undefined, minute: undefined }) : '–';
        },
    },
};
