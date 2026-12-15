import { AREAS, COMPLETE, designState, positionNumber, positionTitle, stateLabel } from '../../constants';
import { commonActions, dueDay, dueFilter, dueLimit, needsConfirm, reasonRequired, runSequential, sortByUrgency, urgency } from './queue';
import { createScanReader, isId, normalizeTerm } from './scan';
import { visibleAreas } from './areas';
import { refreshWorkspaces } from './nav';
import { workspaces } from '../../../../ld-admin-design/workspace';
import './lo-workspace.scss';
import { authHeaders } from '../../../../ld-admin-design/api';
import * as fmt from '../../../../ld-admin-design/format';

const { Mixin } = Shopware;
const { Criteria } = Shopware.Data;

/**
 * Vollbild-Arbeitsplatz (KONZEPT 7, Fahrplan Schritt 4): eigene Route ohne Shopware-Menü, auch als eigenes Fenster.
 * Rahmen (Kopfleiste, Reiter, Umschalter, Erklärkarte, Scroll-Bereich) kommt aus ld-admin-design
 * (`ldd-workspace-frame`, DESIGN.md 7.12); hier nur das Fachliche: je Bereich eine Warteschlange der Positionen
 * (nach Dringlichkeit, O1), „Abschließen“ schaltet zum nächsten Schritt, „Weiterleiten“ an jede Station
 * (überspringen, zurückschieben), dazu die Akte. Häkchen je Zeile und Sammelleiste (O2): gemeinsame Aktionen der
 * Auswahl, nacheinander über die Übergangs-Route; die Rechte prüft der Server je Position.
 * Suche mit Scanner (Ü3): Suchleiste rechts in der Kopfleiste, auch bei offener Akte. Ein Leser, der wie eine Tastatur
 * tippt und Enter sendet, wirkt auch ohne Klick ins Feld (scan.js); ein eindeutiger Treffer öffnet die Akte sofort.
 */
export default {
    template: `
<ldd-workspace-frame
    class="lo-workspace"
    route="ld.ordo.workspace"
    :title="$tc('ld-ordo.workspace.title')"
    icon="regular-clipboard"
    :active="activeArea"
    :heading="activeArea ? $tc('ld-ordo.workspace.areas.' + activeArea + '.title') : null"
    :info="activeArea ? $tc('ld-ordo.workspace.areas.' + activeArea + '.info') : null"
    :file-title="ordoOrderId ? $tc('ld-ordo.detail.title', { number: openOrder?.orderNumber || '…' }) : null"
    @close-file="closeOrder"
>
        <template #search>
            <form v-if="activeArea" class="lo-workspace__search" role="search" :aria-label="$tc('ld-ordo.workspace.search.label')" @submit.prevent="search">
                <mt-text-field
                    ref="searchField"
                    v-model="term"
                    class="lo-workspace__search-field"
                    :aria-label="$tc('ld-ordo.workspace.search.label')"
                    :help-text="$tc('ld-ordo.workspace.search.help')"
                    :placeholder="$tc('ld-ordo.workspace.search.placeholder')"
                    size="small"
                />
                <mt-button variant="secondary" size="small" type="submit" :disabled="term.trim().length < 2 || isSearching" :is-loading="isSearching">
                    <mt-icon name="regular-search" size="14px" />
                    {{ $tc('ld-ordo.workspace.search.button') }}
                </mt-button>
            </form>
        </template>

        <!-- Welle 5 (DESIGN.md 7.30): Stationsleiste unter der Überschrift; Fälligkeit („Heute fällig“) und Status als Filter -->
        <template v-if="activeArea && !ordoOrderId && !searchIds" #station-bar>
            <ldd-station-bar
                name="ordo-bereich"
                :active-filters="activeFilterCount"
                :filter-summary="filterSummary"
                @reset-filters="resetFilters"
            >
                <template #filters>
                    <!-- B4: Standard „Heute fällig“ (überfällig, heute, ohne Termin), „Alle Termine“ auf einen Klick -->
                    <div class="ldd-filters lo-workspace__due-filter" role="group" :aria-label="$tc('ld-ordo.workspace.dueFilter.label')">
                        <button
                            v-for="item in dueItems"
                            :key="item.name"
                            type="button"
                            class="ldd-filter"
                            :class="{ 'is--active': dueFilter === item.name }"
                            :aria-pressed="dueFilter === item.name ? 'true' : 'false'"
                            @click="setDueFilter(item.name)"
                        >
                            {{ item.label }} <b v-if="item.count !== null">{{ item.count }}</b>
                        </button>
                        <sw-help-text :text="$tc('ld-ordo.workspace.dueFilter.help')" />
                    </div>

                    <div class="ldd-filters" role="group" :aria-label="$tc('ld-ordo.workspace.filterLabel')">
                        <button
                            v-for="item in filterItems"
                            :key="item.name"
                            type="button"
                            class="ldd-filter"
                            :class="{ 'is--active': stateFilter === item.name }"
                            :aria-pressed="stateFilter === item.name ? 'true' : 'false'"
                            @click="setStateFilter(item.name)"
                        >
                            {{ item.label }} <b>{{ item.count }}</b>
                        </button>
                    </div>
                </template>
            </ldd-station-bar>
        </template>

        <mt-banner
            v-if="opusHint"
            variant="info"
            class="lo-workspace__opus-hint"
            :title="$tc('ld-ordo.workspace.search.opusTitle')"
            closable
            @close="opusHint = null"
        >
            {{ $tc('ld-ordo.workspace.search.opusText', 0, { term: opusHint.term }) }}
            <div class="lo-workspace__opus-hint-actions">
                <mt-button variant="secondary" size="small" @click="openOpus">
                    <mt-icon name="regular-external-link" size="14px" />
                    {{ $tc('ld-ordo.workspace.search.opusButton') }}
                </mt-button>
            </div>
        </mt-banner>

        <!-- Welle 5 (DESIGN.md 7.20/7.30): Aktionsleiste der Akte im Slot des Rahmens, direkt unter der Überschrift -->
        <template v-if="ordoOrderId && filePosition" #station-actions>
            <lo-order-file-actions
                :ordo-order-id="ordoOrderId"
                :position="filePosition"
                :order-id="openOrder?.id || null"
                :order-number="openOrder?.orderNumber || null"
                :station-id="$route?.query?.station || null"
                @changed="onFileActionChanged"
            />
        </template>

        <lo-order-file
            v-if="ordoOrderId"
            ref="orderFile"
            :ordo-order-id="ordoOrderId"
            :focus-position-id="focusPositionId"
            actions-outside
            @loaded="openOrder = $event?.order || null"
            @path-position="filePosition = $event"
        />

        <template v-else-if="activeArea">
            <mt-banner v-if="searchIds" variant="info" class="lo-workspace__search-result">
                {{ $tc('ld-ordo.search.result', searchIds.length, { count: searchIds.length, term: searchTerm }) }}
                <a href="#" @click.prevent="clearSearch">{{ $tc('ld-ordo.search.clear') }}</a>
            </mt-banner>

            <lo-task-list v-if="!searchIds" :key="'tasks-' + activeArea + '-' + taskKey" :area="activeArea" @open="openTask" />

            <mt-banner
                v-if="bulkResult"
                :variant="bulkResult.rejected.length ? 'attention' : 'positive'"
                class="lo-workspace__bulk-result"
                closable
                @close="bulkResult = null"
            >
                <strong>{{ $tc('ld-ordo.workspace.bulk.result', 0, { done: bulkResult.done, rejected: bulkResult.rejected.length }) }}</strong>
                <ul v-if="bulkResult.rejected.length">
                    <li v-for="entry in bulkResult.rejected" :key="entry.id">{{ entry.title }}: {{ entry.reason }}</li>
                </ul>
            </mt-banner>

            <div
                v-if="canWork && selectedIds.length"
                class="lo-workspace__bulk"
                role="region"
                :aria-label="$tc('ld-ordo.workspace.bulk.label')"
            >
                <strong class="lo-workspace__bulk-count">{{ $tc('ld-ordo.workspace.bulk.selected', selectedIds.length, { count: selectedIds.length }) }}</strong>
                <span v-if="bulkLoading" class="ldd-muted">{{ $tc('ld-ordo.workspace.bulk.loading') }}</span>
                <template v-else>
                    <mt-button
                        v-for="item in bulkActions.actions"
                        :key="item.action"
                        :variant="bulkVariant(item.action)"
                        size="large"
                        :disabled="bulkRunning"
                        @click="startBulk(item.action)"
                    >
                        {{ $tc('ld-ordo.actions.' + item.action) }}
                    </mt-button>
                    <mt-button v-if="bulkActions.moves.length" variant="secondary" size="large" :disabled="bulkRunning" @click="startBulk(null)">
                        {{ $tc('ld-ordo.transition.forward') }}…
                    </mt-button>
                    <span v-if="!bulkActions.actions.length && !bulkActions.moves.length" class="ldd-muted">
                        {{ $tc('ld-ordo.workspace.bulk.none') }}
                    </span>
                </template>
                <mt-button variant="secondary" size="large" :disabled="bulkRunning" @click="clearSelection">
                    {{ $tc('ld-ordo.workspace.bulk.clear') }}
                </mt-button>
            </div>

            <div v-if="positions.length" class="lo-workspace__queue-scroll">
            <table class="lo-workspace__queue">
                <thead>
                    <tr>
                        <th v-if="canWork" class="lo-workspace__select">
                            <mt-checkbox
                                :checked="allSelected"
                                :partial="someSelected"
                                :aria-label="$tc('ld-ordo.workspace.bulk.selectAll')"
                                :title="$tc('ld-ordo.workspace.bulk.selectAll')"
                                @update:checked="toggleAll"
                            />
                        </th>
                        <th>{{ $tc('ld-ordo.workspace.columnOrder') }}</th>
                        <th>{{ $tc('ld-ordo.detail.columnPosition') }}</th>
                        <th class="lo-num">{{ $tc('ld-ordo.detail.columnQuantity') }}</th>
                        <th class="lo-workspace__due-head">
                            {{ $tc('ld-ordo.workspace.columnDue') }}
                            <sw-help-text :text="$tc('ld-ordo.workspace.dueHelp')" />
                        </th>
                        <th>{{ $tc('ld-ordo.detail.columnState') }}</th>
                        <th>{{ $tc('ld-ordo.workspace.columnActions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="position in positions" :key="position.id" :class="{ 'is--selected': isSelected(position) }">
                        <td v-if="canWork" class="lo-workspace__select">
                            <mt-checkbox
                                :checked="isSelected(position)"
                                :aria-label="$tc('ld-ordo.workspace.bulk.selectOne', 0, { position: title(position) })"
                                @update:checked="toggle(position, $event)"
                            />
                        </td>
                        <td>
                            <a href="#" class="lo-workspace__order" @click.prevent="openFile(position)">{{ number(position) }}</a>
                            <div class="ldd-muted">{{ customerName(position) }} · {{ formatDate(order(position)?.orderDateTime) }}</div>
                        </td>
                        <td>
                            <strong>{{ position.orderLineItem?.label }}</strong>
                            <div v-if="position.orderLineItem?.payload?.productNumber" class="ldd-muted">{{ position.orderLineItem.payload.productNumber }}</div>
                            <div v-if="position.supplierReference" class="ldd-muted" :title="$tc('ld-ordo.supplierReference.label')">
                                {{ $tc('ld-ordo.supplierReference.short', 0, { reference: position.supplierReference }) }}
                            </div>
                        </td>
                        <td class="lo-num">{{ position.orderLineItem?.quantity }}</td>
                        <td class="lo-workspace__due">
                            <template v-if="due(position).day">
                                <div>{{ formatDay(due(position).day) }}</div>
                                <ldd-status v-if="due(position).state" :state="due(position).state" :label="due(position).label" />
                                <div v-else class="ldd-muted">{{ due(position).label }}</div>
                            </template>
                            <span v-else class="ldd-muted">{{ $tc('ld-ordo.workspace.due.none') }}</span>
                        </td>
                        <td>
                            <lo-position-state :state="position.stateMachineState" />
                            <div v-if="position.holdReason" class="ldd-muted">{{ position.holdReason }}</div>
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

            <p v-if="!searchIds && dueFilter === 'today' && hiddenLater > 0" class="lo-workspace__hidden-later">
                {{ $tc('ld-ordo.workspace.dueFilter.hidden', hiddenLater, { count: hiddenLater }) }}
                <a href="#" @click.prevent="setDueFilter('all')">{{ $tc('ld-ordo.workspace.dueFilter.showAll') }}</a>
            </p>

            <mt-empty-state
                v-if="!isLoading && !positions.length && !searchIds && dueFilter === 'today'"
                :headline="$tc('ld-ordo.workspace.dueFilter.emptyTitle')"
                :description="$tc('ld-ordo.workspace.dueFilter.emptyText')"
                icon="regular-checkmark"
            />
            <mt-empty-state
                v-else-if="!isLoading && !positions.length"
                :headline="$tc('ld-ordo.workspace.emptyTitle')"
                :description="$tc('ld-ordo.workspace.emptyText')"
                icon="regular-checkmark"
            />
        </template>

    <sw-modal
        v-if="bulk && bulk.confirm"
        class="lo-workspace__bulk-modal"
        :title="bulk.action ? $tc('ld-ordo.actions.' + bulk.action) : $tc('ld-ordo.transition.forward')"
        variant="small"
        @modal-close="closeBulk"
    >
        <p>{{ $tc(bulk.action ? 'ld-ordo.workspace.bulk.confirmText' : 'ld-ordo.workspace.bulk.forwardText', bulk.positions.length, { count: bulk.positions.length, state: stateNames[bulkTo] || bulkTo || '–' }) }}</p>
        <ul class="lo-workspace__bulk-list">
            <li v-for="position in bulk.positions.slice(0, 8)" :key="position.id">{{ title(position) }}</li>
            <li v-if="bulk.positions.length > 8" class="ldd-muted">{{ $tc('ld-ordo.workspace.bulk.more', 0, { count: bulk.positions.length - 8 }) }}</li>
        </ul>
        <mt-select
            v-if="!bulk.action"
            v-model="bulk.target"
            :label="$tc('ld-ordo.transition.target')"
            :help-text="$tc('ld-ordo.workspace.bulk.targetHelp')"
            :options="bulkTargetOptions"
            required
        />
        <mt-textarea
            v-model="bulk.reason"
            :label="$tc(bulkReasonRequired ? 'ld-ordo.detail.reasonRequired' : 'ld-ordo.detail.reasonLabel')"
            :help-text="$tc('ld-ordo.workspace.bulk.reasonHelp')"
            :placeholder="$tc(bulk.action ? 'ld-ordo.detail.reasonPlaceholder' : 'ld-ordo.transition.reasonPlaceholder')"
            :required="bulkReasonRequired"
        />
        <p v-if="bulkRunning" class="ldd-muted" role="status">{{ $tc('ld-ordo.workspace.bulk.progress', 0, { done: bulkProgress, count: bulk.positions.length }) }}</p>
        <template #modal-footer>
            <mt-button variant="secondary" size="small" :disabled="bulkRunning" @click="closeBulk">{{ $tc('global.default.cancel') }}</mt-button>
            <mt-button
                :variant="bulk.action === 'cancel' ? 'critical' : 'primary'"
                size="small"
                :disabled="!bulkCanSubmit"
                :is-loading="bulkRunning"
                @click="runBulk"
            >
                {{ $tc('ld-ordo.workspace.bulk.run', bulk.positions.length, { count: bulk.positions.length }) }}
            </mt-button>
        </template>
    </sw-modal>

    <lo-transition-modal
        v-if="pending && pending.transitions"
        :position="pending.position"
        :transitions="pending.transitions"
        :action="pending.action"
        :state-names="stateNames"
        @close="pending = null"
        @done="onTransitionDone"
    />
</ldd-workspace-frame>`,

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
            // Position der Aktionsleiste in der Akte (lo-order-file meldet sie, Welle 5)
            filePosition: null,
            // B4: Warteschlange öffnet mit „Heute fällig“; die Wahl bleibt beim Wechsel des Bereichs
            dueFilter: 'today',
            dueTotals: { today: null, all: null },
            stateNames: {},
            isLoading: false,
            pending: null,
            openOrder: null,
            term: '',
            searchTerm: '',
            searchIds: null,
            isSearching: false,
            opusHint: null,
            scanReader: null,
            taskKey: 0,
            selectedIds: [],
            transitionsById: {},
            bulkLoading: false,
            bulk: null,
            bulkRunning: false,
            bulkProgress: 0,
            bulkResult: null,
            today: new Date(),
        };
    },

    computed: {
        repository() {
            return this.repositoryFactory.create('ld_ordo_position');
        },
        allowedAreas() {
            // A1 (Vertrag 1.20, 5.11.3): Datenprüfung, Produktion und Versand entfallen, wenn Proba, Opus bzw. der
            // Versand-Arbeitsplatz (Vectura) registriert ist; ohne das Plugin erscheinen sie wieder
            const areas = visibleAreas(Object.keys(AREAS).filter((name) => this.acl.can(AREAS[name].privilege)), workspaces());
            // Leitstand-Berechtigte ohne eigenen Bereich arbeiten in der Kundenservice-Sicht
            return areas.length || !this.acl.can('ld_ordo.viewer') ? areas : ['service'];
        },
        activeArea() {
            if (this.allowedAreas.includes(this.area)) {
                return this.area;
            }
            // Welle 1 O5: Eine Station kann einen von einem Fach-Arbeitsplatz ersetzten Bereich gezielt öffnen (z. B. „Versandvorbereitung“
            // = `list:ld.ordo.workspace/shipping`). Mit dem Bereichsrecht zeigt sie diesen Bereich, nicht die Kundenservice-Sicht.
            if (this.area && AREAS[this.area] && this.acl.can(AREAS[this.area].privilege)) {
                return this.area;
            }
            return this.allowedAreas[0] || null;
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
        /** Aktive Filter der Stationsleiste: „Heute fällig“ (Vorfilter, zählt wie jeder Filter) und ein gewählter Status. */
        activeFilterCount() {
            return (this.dueFilter === 'today' ? 1 : 0) + (this.stateFilter !== 'all' ? 1 : 0);
        },
        filterSummary() {
            const parts = [];
            if (this.dueFilter === 'today') {
                parts.push(this.$tc('ld-ordo.workspace.dueFilter.today'));
            }
            if (this.stateFilter !== 'all') {
                parts.push(this.filterItems.find((item) => item.name === this.stateFilter)?.label || this.stateFilter);
            }

            return parts.join(' · ');
        },
        dueItems() {
            return [
                { name: 'today', label: this.$tc('ld-ordo.workspace.dueFilter.today'), count: this.dueTotals.today },
                { name: 'all', label: this.$tc('ld-ordo.workspace.dueFilter.all'), count: this.dueTotals.all },
            ];
        },
        /** Positionen des Bereichs, die „Heute fällig“ ausblendet (später fällig). */
        hiddenLater() {
            const { today, all } = this.dueTotals;
            return today !== null && all !== null ? Math.max(all - today, 0) : 0;
        },
        /** Position, zu der die Suche springt (Query `position` der Akte-Route). */
        focusPositionId() {
            return this.$route?.query?.position || null;
        },
        /** Bearbeiten im Arbeitsplatz; bei „Nur ansehen“ (2.3.0, editPrivilege fehlt) alle Aktionen ausblenden. */
        canWork() {
            if (workspaces()?.canEdit?.('ld.ordo.workspace') === false) {
                return false;
            }
            return ['ld_ordo.editor', 'ld_ordo.artwork', 'ld_ordo.production', 'ld_ordo.shipping'].some((key) => this.acl.can(key));
        },
        httpClient() {
            return Shopware.Application.getContainer('init').httpClient;
        },
        selectedPositions() {
            return this.positions.filter((position) => this.selectedIds.includes(position.id));
        },
        allSelected() {
            return this.positions.length > 0 && this.selectedPositions.length === this.positions.length;
        },
        someSelected() {
            return this.selectedPositions.length > 0 && !this.allSelected;
        },
        /** Aktionen, die alle ausgewählten Positionen gemeinsam haben (O2); Rechte und Status liefert der Server je Position. */
        bulkActions() {
            return commonActions(this.selectedPositions, this.transitionsById, {
                complete: Object.values(COMPLETE),
                allow: (position, action) => action !== 'start_production' || position.target === 'internal',
            });
        },
        bulkTargetOptions() {
            return this.bulkActions.moves.map((move) => ({ value: move.action, label: this.stateNames[move.to] || move.to }));
        },
        bulkAction() {
            return this.bulk ? (this.bulk.action || this.bulk.target) : null;
        },
        bulkTo() {
            const all = [...this.bulkActions.actions, ...this.bulkActions.moves];
            return all.find((item) => item.action === this.bulkAction)?.to || null;
        },
        bulkReasonRequired() {
            return !this.bulk?.action || reasonRequired(this.bulk.action);
        },
        bulkCanSubmit() {
            return !!this.bulk && !this.bulkRunning && !!this.bulkAction
                && (!this.bulkReasonRequired || this.bulk.reason.trim() !== '');
        },
    },

    watch: {
        ordoOrderId() {
            this.filePosition = null;
        },
        activeArea() {
            this.searchIds = null;
            this.stateFilter = 'all';
            this.dueTotals = { today: null, all: null };
            this.page = 1;
            this.load();
        },
    },

    created() {
        this.loadStateNames();
        this.load();
    },

    mounted() {
        // Ü3: Scan ohne Klick ins Feld; Erfassungsphase, damit Enter keinen fokussierten Knopf auslöst
        this.scanReader = createScanReader({ onScan: (term) => this.onScan(term) });
        document.addEventListener('keydown', this.onKeydown, true);
    },

    beforeUnmount() {
        document.removeEventListener('keydown', this.onKeydown, true);
    },

    methods: {
        criteria(states, due = this.dueFilter) {
            const criteria = new Criteria(this.page, this.limit);
            criteria.addFilter(Criteria.equalsAny('stateMachineState.technicalName', states));
            if (due === 'today') {
                criteria.addFilter(this.dueTodayFilter());
            }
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
                // Dringlichkeit (O1) innerhalb der geladenen Seite: Die DAL kann nicht nach Termin der Position mit
                // Ersatz aus der Bestellung und „ohne Termin zuletzt“ sortieren; der Server liefert älteste Bestellung zuerst.
                this.today = new Date();
                this.positions = sortByUrgency([...result], this.today);
                this.total = result.total;
                this.selectedIds = this.selectedIds.filter((id) => this.positions.some((position) => position.id === id));
                this.transitionsById = {};
                this.loadSelectedTransitions();
            } finally {
                this.isLoading = false;
            }
            if (!this.searchIds) {
                this.loadCounts();
            }
        },

        /** Ü3: Tastendruck an den Scan-Leser; nicht, solange ein Dialog offen ist (Scan soll keine Eingabe verwerfen). */
        onKeydown(event) {
            if (!this.activeArea || this.pending || this.bulk || document.querySelector('.sw-modal, .mt-modal')) {
                this.scanReader?.reset();
                return;
            }
            if (this.scanReader?.handle(event)) {
                event.preventDefault();
                event.stopPropagation();
            }
        },

        /** Ü3: Scan ohne Fokus im Feld: Begriff ins Feld übernehmen und suchen wie mit „Suchen“. */
        onScan(term) {
            this.term = term;
            this.search();
        },

        /**
         * Suche über GET /search (Vertrag 1.9, 5.6): „269453 - 1“, „269453-1“, „269453“ oder „com-409914“, aus jedem
         * Bereich und bei offener Akte (Ü3). Ein Auftrag → direkt in die Akte (bei genau einer Position dorthin);
         * mehrere → Treffer in der Warteschlange. Eine ID (32 Hex) sucht Ordo-Auftrag, Position, Bestellung und
         * Bestellposition; findet Ordo nichts und ist Opus installiert, ist es wohl ein Opus-Laufzettel (Hinweis).
         */
        async search() {
            const term = normalizeTerm(this.term);
            this.term = term;
            if (term.length < 2 || this.isSearching) {
                return;
            }
            this.isSearching = true;
            this.opusHint = null;
            try {
                const { orders, positions } = isId(term) ? await this.searchId(term) : await this.searchNumber(term);
                if (!orders.length && !positions.length) {
                    if (isId(term) && this.hasOpus()) {
                        this.opusHint = { term };
                    } else {
                        this.createNotificationInfo({ message: this.$tc('ld-ordo.search.none', 0, { term }) });
                    }
                    return;
                }
                this.term = '';
                if (orders.length === 1) {
                    this.openTask({ ordoOrderId: orders[0], positionId: positions.length === 1 ? positions[0] : null });
                    return;
                }
                if (this.ordoOrderId) {
                    // Akte offen, mehrere Treffer: zurück in die Warteschlange des Bereichs, dort die Treffer
                    await this.$router.push({ name: 'ld.ordo.workspace', params: { area: this.activeArea } });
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

        async searchNumber(term) {
            const headers = authHeaders();
            const { data } = await this.httpClient.get('/_action/ld-ordo/search', { headers, params: { term } });
            return { orders: data?.ordoOrderIds || [], positions: data?.positionIds || [] };
        },

        /** ID aus Scan oder Sprung: Position, Ordo-Auftrag, Shopware-Bestellung oder -Bestellposition. */
        async searchId(term) {
            const id = term.toLowerCase();
            const criteria = new Criteria(1, 50);
            criteria.addFilter(Criteria.multi('OR', [
                Criteria.equals('id', id),
                Criteria.equals('ordoOrderId', id),
                Criteria.equals('orderLineItemId', id),
                Criteria.equals('ordoOrder.orderId', id),
            ]));
            const result = await this.repository.search(criteria);
            const found = [...result];
            const orders = [...new Set(found.map((position) => position.ordoOrderId))];
            // Position direkt getroffen: diese hervorheben; sonst (ganzer Auftrag) alle Positionen
            const direct = found.filter((position) => position.id === id || position.orderLineItemId === id);
            return { orders, positions: (direct.length ? direct : found).map((position) => position.id) };
        },

        hasOpus() {
            return Shopware.Module.getModuleRegistry().has('ld-opus');
        },

        /** Hinweis „Laufzettel aus Opus?“: Opus sucht die Job-ID selbst (#/opus?term=…, Ü1); nur Admin-Adresse, kein Opus-Code. */
        openOpus() {
            const term = this.opusHint?.term;
            this.opusHint = null;
            if (term) {
                this.$router.push({ path: '/opus', query: { term } });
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
            // Gesamtzahl der anderen Wahl für den Zähler am Knopf (nur die Zahl, limit 1)
            const other = this.dueFilter === 'today' ? 'all' : 'today';
            const otherCriteria = this.criteria(this.areaStates, other);
            otherCriteria.setPage(1);
            otherCriteria.setLimit(1);
            otherCriteria.setTotalCountMode(1);
            const [result, otherResult] = await Promise.all([
                this.repository.search(criteria),
                this.repository.search(otherCriteria),
            ]);
            const buckets = result.aggregations?.states?.buckets || [];
            this.counts = Object.fromEntries(buckets.map((bucket) => [bucket.key, bucket.count]));
            const current = Object.values(this.counts).reduce((sum, count) => sum + count, 0);
            this.dueTotals = { [this.dueFilter]: current, [other]: otherResult.total };
        },

        /** „Heute fällig“ (B4): Termin vor morgen oder ohne Termin; Überfälliges steht durch sortByUrgency oben. */
        dueTodayFilter() {
            return dueFilter(Criteria, dueLimit(new Date()));
        },

        onFileActionChanged() {
            this.$refs.orderFile?.load?.();
        },

        resetFilters() {
            this.dueFilter = 'all';
            this.stateFilter = 'all';
            this.page = 1;
            this.load();
        },

        setDueFilter(name) {
            if (this.dueFilter === name) {
                return;
            }
            this.dueFilter = name;
            this.page = 1;
            this.load();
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

        openFile(position) {
            this.$router.push({ name: 'ld.ordo.workspaceOrder', params: { area: this.activeArea, id: position.ordoOrderId } });
        },

        closeOrder() {
            this.$router.push({ name: 'ld.ordo.workspace', params: { area: this.activeArea } }).then(() => {
                // In der Akte kann sich viel geändert haben (Status, Zahlung, Reklamation): Leiste und Hinweise neu
                refreshWorkspaces();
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
                const headers = authHeaders();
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

        title(position) {
            return positionTitle(position);
        },

        /** Termin der Position mit Hinweis (O1): überfällig/heute als Status, morgen und später als Text. */
        due(position) {
            const day = dueDay(position);
            const { kind, days } = urgency(day, this.today);
            if (kind === 'overdue') {
                return { day, state: 'err', label: this.$tc('ld-ordo.workspace.due.overdue', -days, { days: -days }) };
            }
            if (kind === 'today') {
                return { day, state: 'warn', label: this.$tc('ld-ordo.workspace.due.today') };
            }
            if (kind === 'tomorrow') {
                return { day, state: 'warn', label: this.$tc('ld-ordo.workspace.due.tomorrow') };
            }
            return { day, state: null, label: day ? this.$tc('ld-ordo.workspace.due.later', days, { days }) : '' };
        },

        formatDay(day) {
            // Mittag: bleibt in jeder Zeitzone derselbe Tag
            return fmt.formatDate(day);
        },

        isSelected(position) {
            return this.selectedIds.includes(position.id);
        },

        toggle(position, checked) {
            this.selectedIds = checked
                ? [...new Set([...this.selectedIds, position.id])]
                : this.selectedIds.filter((id) => id !== position.id);
            this.loadSelectedTransitions();
        },

        toggleAll(checked) {
            this.selectedIds = checked ? this.positions.map((position) => position.id) : [];
            this.loadSelectedTransitions();
        },

        clearSelection() {
            this.selectedIds = [];
        },

        /** Erlaubte Wechsel der ausgewählten Positionen (je Position einmal, bis zum nächsten Laden). */
        async loadSelectedTransitions() {
            const missing = this.selectedIds.filter((id) => !this.transitionsById[id]);
            if (!missing.length) {
                return;
            }
            this.bulkLoading = true;
            const headers = authHeaders();
            try {
                const loaded = await Promise.all(missing.map((id) => this.httpClient
                    .get(`/_action/ld-ordo/position/${id}/transitions`, { headers })
                    .then(({ data }) => [id, data?.transitions || []])
                    .catch(() => [id, []])));
                this.transitionsById = { ...this.transitionsById, ...Object.fromEntries(loaded) };
            } finally {
                this.bulkLoading = this.selectedIds.some((id) => !this.transitionsById[id]);
            }
        },

        bulkVariant(action) {
            if (action === 'cancel') {
                return 'critical';
            }
            return Object.values(COMPLETE).includes(action) ? 'primary' : 'secondary';
        },

        /** Sammelaktion starten: Bestätigung nur bei Pflichtgrund, Stornieren oder mehr als einer Position. */
        startBulk(action) {
            const positions = [...this.selectedPositions];
            const confirm = !action || needsConfirm(action, positions.length);
            this.bulk = { action, target: null, reason: '', positions, confirm };
            if (!confirm) {
                this.runBulk();
            }
        },

        closeBulk() {
            if (!this.bulkRunning) {
                this.bulk = null;
            }
        },

        async runBulk() {
            const action = this.bulkAction;
            if (!action || this.bulkRunning) {
                return;
            }
            const { positions, reason } = this.bulk;
            const headers = authHeaders();
            this.bulkRunning = true;
            this.bulkProgress = 0;
            try {
                const { done, rejected } = await runSequential(
                    positions,
                    (position) => this.httpClient.post(
                        `/_action/ld-ordo/position/${position.id}/transition/${action}`,
                        { reason: reason.trim() },
                        { headers },
                    ),
                    (count) => { this.bulkProgress = count; },
                );
                this.bulkResult = {
                    done: done.length,
                    rejected: rejected.map((entry) => ({
                        id: entry.position.id,
                        title: this.title(entry.position),
                        reason: this.rejectionText(entry),
                    })),
                };
                this.selectedIds = rejected.map((entry) => entry.position.id);
            } finally {
                this.bulkRunning = false;
                this.bulk = null;
            }
            refreshWorkspaces();
            this.load();
        },

        /** Grund einer Ablehnung: 403 = nicht dein Bereich (Server-Text ist dort technisch), sonst Text des Servers. */
        rejectionText({ status, detail }) {
            if (status === 403) {
                return this.$tc('ld-ordo.workspace.bulk.denied');
            }
            if (status === 404) {
                return this.$tc('ld-ordo.workspace.bulk.notFound');
            }
            return detail || this.$tc('ld-ordo.workspace.bulk.failed', 0, { status: status || '–' });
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
            return value ? fmt.formatDate(value) : '–';
        },
    },
};
