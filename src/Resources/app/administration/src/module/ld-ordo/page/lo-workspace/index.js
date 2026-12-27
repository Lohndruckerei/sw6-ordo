import { AREAS, COMPLETE, designState, positionNumber, positionTitle, stateLabel } from '../../constants';
import { commonActions, defaultDueFilter, dueDay, dueFilter, dueLimit, needsConfirm, reasonRequired, rejection, runSequential, sortByUrgency, urgency } from './queue';
import { createScanReader, isId, normalizeTerm } from './scan';
import { visibleAreas } from './areas';
import { refreshWorkspaces } from './nav';
import { workspaces } from '../../../../ld-admin-design/workspace';
import './lo-workspace.scss';
import { authHeaders } from '../../../../ld-admin-design/api';
import { fetchDeadlines, worstDeadline } from '../../deadline';
import * as fmt from '../../../../ld-admin-design/format';
import { onMoved } from '../../../../ld-admin-design/move';
import { deviationFlags, latestMoves, moveInFromEntity, positionFlags } from '../../move-flags';
import { boxProps, bulkMovable } from '../../toolbox';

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
 * Ab 1.52 (5.34, DESIGN.md 7.51): je Position „Weiter an …“ und „Verschieben“, in der Sammelleiste „Verschieben“ für alle gewählten;
 * „Umleiten“ (Statussprung) entfällt. Kennzeichen „von …: Grund“ und „Abweichung“ aus `ld_ordo_move` bzw. `ld_ordo_deviation` (DAL).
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
                <mt-button
                    variant="secondary"
                    size="small"
                    type="submit"
                    :aria-label="$tc('ld-ordo.workspace.search.button')"
                    :disabled="term.trim().length < 2 || isSearching"
                    :is-loading="isSearching"
                >
                    <mt-icon name="regular-search" size="14px" />
                    <span class="lo-workspace__search-label">{{ $tc('ld-ordo.workspace.search.button') }}</span>
                </mt-button>
                <!-- 1.41 W1: mehrere Treffer als kurze Liste; „In der Liste zeigen“ filtert wie bisher die Warteschlange -->
                <lo-search-hits
                    v-if="searchHits"
                    :hits="searchHits.hits"
                    :term="searchHits.term"
                    :more="searchHits.more"
                    listable
                    @open="openHit"
                    @list="showHitsInList"
                    @close="searchHits = null"
                />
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

            <!-- 1.39 (Admin-Design 7.41): Karten statt Tabelle; je Bestellung eine Karte, je Position eine Zeile mit Häkchen,
                 Termin, Status und „Weiter an …“. Ab 4.14 zählt ldd-work-list die Auswahl je Position (selection-keys). -->
            <ldd-work-list
                v-if="positions.length"
                class="lo-workspace__cards"
                :items="groups"
                item-key="ordoOrderId"
                :selectable="canWork"
                :selected="selectedIds"
                :selection-keys="positionKeys"
                :total="total"
                :page="page"
                :limit="limit"
                :loading="isLoading"
                @page="onPageChange({ page: $event })"
                @more="loadMore"
                :next-step-of="(item, key) => bulkNextStepOf(key)"
                :move="bulkMove"
                @next-all="onNextAll"
                @update:selected="setSelection"
            >
                <template #bulk>
                    <span v-if="bulkLoading" class="ldd-muted">{{ $tc('ld-ordo.workspace.bulk.loading') }}</span>
                    <!-- 7.51 / Admin-Design 4.22: „Weiter an …“ und „Verschieben“ setzt ldd-work-list selbst, hier nur die übrigen Aktionen -->
                    <template v-else>
                        <mt-button
                            v-for="item in bulkSorted.rest"
                            :key="item.action"
                            :variant="bulkVariant(item.action)"
                            size="small"
                            :disabled="bulkRunning"
                            @click="startBulk(item.action)"
                        >
                            {{ bulkLabel(item.action) }}
                        </mt-button>
                        <span v-if="!bulkActions.actions.length && !canBulkMove" class="ldd-muted">
                            {{ $tc('ld-ordo.workspace.bulk.none') }}
                        </span>
                    </template>
                </template>
                <template #card="{ item }">
                    <ldd-work-card
                        dense
                        openable
                        :number="item.orderNumber"
                        :customer="item.customer"
                        :selectable="canWork"
                        :selected-ids="selectedIds"
                        :positions="item.rows"
                        :busy="busyOrder === item.ordoOrderId"
                        @update:selected-ids="setGroupSelection(item, $event)"
                        @open="openFile(item.positions[0])"
                        @next="onCardNext(item, $event)"
                        @substep="onCardSubstep(item, $event)"
                    >
                        <template #chips>
                            <lo-deadline-status v-if="deadlineOf(item)" :deadline="deadlineOf(item).deadline" :prefix="deadlineOf(item).prefix" />
                        </template>
                        <template #content>
                            <span class="ldd-muted">{{ $tc('ld-ordo.workspace.orderedAt', 0, { date: formatDate(item.orderDate) }) }}</span>
                        </template>
                    </ldd-work-card>
                </template>
            </ldd-work-list>

            <!-- G16 (Gesamttest 25.12.): Ist heute nichts fällig, aber später etwas, genügt diese eine Zeile. Der leere Zustand darunter
                 sagte dasselbe noch einmal, und bei 900 px Höhe blieb von ihm nur das Häkchen-Symbol unten links sichtbar. -->
            <p v-if="!searchIds && dueFilter === 'today' && hiddenLater > 0" class="lo-workspace__hidden-later">
                <strong v-if="!isLoading && !positions.length">{{ $tc('ld-ordo.workspace.dueFilter.emptyTitle') }}.</strong>
                {{ $tc('ld-ordo.workspace.dueFilter.hidden', hiddenLater, { count: hiddenLater }) }}
                <a href="#" @click.prevent="setDueFilter('all')">{{ $tc('ld-ordo.workspace.dueFilter.showAll') }}</a>
            </p>

            <template v-if="!isLoading && !positions.length && !searchIds && dueFilter === 'today'">
                <mt-empty-state
                    v-if="!hiddenLater"
                    :headline="$tc('ld-ordo.workspace.dueFilter.emptyTitle')"
                    :description="$tc('ld-ordo.workspace.dueFilter.emptyText')"
                    icon="regular-checkmark"
                />
            </template>
            <mt-empty-state
                v-else-if="!isLoading && !positions.length"
                :headline="$tc('ld-ordo.workspace.emptyTitle')"
                :description="$tc('ld-ordo.workspace.emptyText')"
                icon="regular-checkmark"
            />
        </template>

    <!-- 7.41 Regel 6: Dialog über ldd-reason-modal; „Abbrechen“ links, die Handlung rechts (7.40) -->
    <ldd-reason-modal
        v-if="bulk && bulk.confirm"
        class="lo-workspace__bulk-modal"
        :title="actionName(bulk.action)"
        :text="$tc('ld-ordo.workspace.bulk.confirmText', bulk.positions.length, { count: bulk.positions.length, state: stateNames[bulkTo] || bulkTo || '–' })"
        :label="$tc(bulkReasonRequired ? 'ld-ordo.detail.reasonRequired' : 'ld-ordo.detail.reasonLabel')"
        :help-text="$tc('ld-ordo.workspace.bulk.reasonHelp')"
        :placeholder="$tc('ld-ordo.detail.reasonPlaceholder')"
        :required="bulkReasonRequired"
        :confirm-label="bulkLabel(bulk.action)"
        :variant="bulk.action === 'cancel' ? 'critical' : 'primary'"
        :can-confirm="!!bulkAction"
        :busy="bulkRunning"
        @confirm="runBulk($event)"
        @close="closeBulk"
    >
        <ul class="lo-workspace__bulk-list">
            <li v-for="position in bulk.positions.slice(0, 8)" :key="position.id">{{ title(position) }}</li>
            <li v-if="bulk.positions.length > 8" class="ldd-muted">{{ $tc('ld-ordo.workspace.bulk.more', 0, { count: bulk.positions.length - 8 }) }}</li>
        </ul>
        <p v-if="bulkRunning" class="ldd-muted" role="status">{{ $tc('ld-ordo.workspace.bulk.progress', 0, { done: bulkProgress, count: bulk.positions.length }) }}</p>
    </ldd-reason-modal>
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
            // B4: Warteschlange öffnet mit „Heute fällig“, die Versandvorbereitung mit „Alle Termine“ (G-7); eine eigene Wahl bleibt
            // beim Wechsel des Bereichs
            dueFilter: defaultDueFilter(this.area),
            dueFilterChosen: false,
            dueTotals: { today: null, all: null },
            stateNames: {},
            isLoading: false,
            openOrder: null,
            term: '',
            searchTerm: '',
            searchIds: null,
            isSearching: false,
            opusHint: null,
            /** 1.41 W1: Trefferliste {term, hits[], positions[], more} */
            searchHits: null,
            scanReader: null,
            taskKey: 0,
            selectedIds: [],
            /** 1.41 W3: Liefertermin-Ampel je Position (GET /deadlines), nachgeladen nach der Liste */
            deadlines: {},
            transitionsById: {},
            bulkLoading: false,
            bulk: null,
            bulkRunning: false,
            bulkProgress: 0,
            bulkResult: null,
            busyOrder: null,
            today: new Date(),
            /** 1.52/1.53: Kennzeichen je Position (nachgeladen nach der Liste): offene Verschiebung an sie, Abweichungen */
            moveIns: {},
            deviations: {},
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
            // Volltest 2 A-5: Eine fremde Liste (Station „ansehen“, z. B. Versandvorbereitung für den Kundenservice) zeigt ihren eigenen
            // Inhalt zum Ansehen statt still eine andere Liste; Aktionen gibt es dort nur mit dem Bereichsrecht (canWork)
            if (this.area && AREAS[this.area] && this.acl.can('ld_ordo.viewer')) {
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
            // Volltest 2 A-5: angesehener Bereich ohne eigenes Bereichsrecht nur lesen
            if (this.activeArea && AREAS[this.activeArea] && !this.acl.can(AREAS[this.activeArea].privilege)) {
                return false;
            }
            return ['ld_ordo.editor', 'ld_ordo.artwork', 'ld_ordo.production', 'ld_ordo.shipping'].some((key) => this.acl.can(key));
        },
        httpClient() {
            return Shopware.Application.getContainer('init').httpClient;
        },
        /** Karten (1.39, 7.41): Positionen je Bestellung, Reihenfolge wie die Dringlichkeit der ersten Position. */
        groups() {
            const groups = new Map();
            this.positions.forEach((position) => {
                const key = position.ordoOrderId;
                if (!groups.has(key)) {
                    const order = this.order(position);
                    groups.set(key, {
                        ordoOrderId: key,
                        orderNumber: order?.orderNumber || this.number(position) || '–',
                        customer: this.customerName(position),
                        orderDate: order?.orderDateTime || null,
                        positions: [],
                        rows: [],
                    });
                }
                const group = groups.get(key);
                group.positions.push(position);
                group.rows.push(this.row(position));
            });

            return [...groups.values()];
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
        /** 7.51: Weiter-Aktionen vor „Verschieben“, alle übrigen danach. */
        /** Admin-Design 4.22: „Verschieben“ der Sammelleiste (Auswahl = positionIds). */
        bulkMove() {
            return this.canBulkMove ? { labels: this.selectedLabels, disabled: this.bulkRunning } : null;
        },
        /** 1.53.7 (7.53): Sammelleiste nach alter Regel oder wenn der Server mindestens eine gezeigte Position bewegbar meldet. */
        canBulkMove() {
            return this.canWork && this.acl.can('ld_ordo.move') && bulkMovable(this.positions, this.canMove);
        },
        bulkSorted() {
            const actions = this.bulkActions.actions;

            return { first: actions.filter((item) => this.nextOf(item.action)), rest: actions.filter((item) => !this.nextOf(item.action)) };
        },
        bulkAction() {
            return this.bulk ? this.bulk.action : null;
        },
        bulkTo() {
            return this.bulkActions.actions.find((item) => item.action === this.bulkAction)?.to || null;
        },
        bulkReasonRequired() {
            return !!this.bulk?.action && reasonRequired(this.bulk.action);
        },
        /** 1.52 (7.51): „Verschieben“ mit `ld_ordo.move` im Bereich, den der Benutzer bearbeitet; der Server prüft je Position die Quelle. */
        canMove() {
            return this.canWork && this.acl.can('ld_ordo.move');
        },
        selectedLabels() {
            return Object.fromEntries(this.selectedPositions.map((position) => [position.id, this.title(position)]));
        },
        bulkCanSubmit() {
            return !!this.bulk && !this.bulkRunning && !!this.bulkAction
                && (!this.bulkReasonRequired || this.bulk.reason.trim() !== '');
        },
    },

    watch: {
        '$route.query.term'(term) {
            if (term) {
                this.searchFromRoute();
            }
        },
        ordoOrderId() {
            this.filePosition = null;
        },
        activeArea(area) {
            this.searchIds = null;
            this.limit = 25;
            this.stateFilter = 'all';
            if (!this.dueFilterChosen) {
                this.dueFilter = defaultDueFilter(area);
            }
            this.dueTotals = { today: null, all: null };
            this.page = 1;
            this.load();
        },
    },

    created() {
        this.loadStateNames();
        this.load();
        // 1.52: nach Verschieben, Rückgängig und „Zurück an Absender“ (auch aus dem Balken) die Liste neu laden
        this.offMoved = onMoved(() => {
            this.selectedIds = [];
            this.load();
        });
    },

    mounted() {
        // Ü3: Scan ohne Klick ins Feld; Erfassungsphase, damit Enter keinen fokussierten Knopf auslöst
        this.scanReader = createScanReader({ onScan: (term) => this.onScan(term) });
        document.addEventListener('keydown', this.onKeydown, true);
        this.searchFromRoute();
    },

    beforeUnmount() {
        document.removeEventListener('keydown', this.onKeydown, true);
        this.offMoved?.();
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
            const area = this.activeArea;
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
                if (area !== this.activeArea) {
                    return; // Volltest 2 A-4 (b): Liste eines inzwischen verlassenen Bereichs verwerfen
                }
                // Dringlichkeit (O1) innerhalb der geladenen Seite: Die DAL kann nicht nach Termin der Position mit
                // Ersatz aus der Bestellung und „ohne Termin zuletzt“ sortieren; der Server liefert älteste Bestellung zuerst.
                this.today = new Date();
                this.positions = sortByUrgency([...result], this.today);
                this.total = result.total;
                this.selectedIds = this.selectedIds.filter((id) => this.positions.some((position) => position.id === id));
                this.transitionsById = {};
                this.loadSelectedTransitions();
                this.loadDeadlines();
                this.loadMarks();
            } finally {
                this.isLoading = false;
            }
            if (!this.searchIds) {
                this.loadCounts();
            }
        },

        /** Ü3: Tastendruck an den Scan-Leser; nicht, solange ein Dialog offen ist (Scan soll keine Eingabe verwerfen). */
        onKeydown(event) {
            if (!this.activeArea || this.bulk || document.querySelector('.sw-modal, .mt-modal')) {
                this.scanReader?.reset();
                return;
            }
            if (this.scanReader?.handle(event)) {
                event.preventDefault();
                event.stopPropagation();
            }
        },

        /** 1.41 W1: Begriff aus `?term=` (Leerzustand anderer Listen, gescannter Laufzettel) suchen wie in der Leiste. */
        searchFromRoute() {
            const term = this.$route?.query?.term;
            if (typeof term !== 'string' || term.trim().length < 2) {
                return;
            }
            const query = { ...this.$route.query };
            delete query.term;
            this.$router.replace({ name: this.$route.name, params: this.$route.params, query }).catch(() => {});
            this.term = term;
            this.search();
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
            this.searchHits = null;
            try {
                let found = isId(term) ? await this.searchId(term) : await this.searchNumber(term);
                if (!found.orders.length && isId(term)) {
                    // 1.41: ID ohne Ordo-Treffer → Server fragt Opus (findByCode, QR-Code vom Laufzettel)
                    found = await this.searchNumber(term);
                }
                const { orders, positions, hits } = found;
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
                if (hits?.length > 1) {
                    this.searchHits = { term, hits, positions, more: orders.length > hits.length };
                    return;
                }
                await this.showInList(term, positions);
            } catch (error) {
                this.createNotificationError({ message: error?.response?.data?.errors?.[0]?.detail || this.$tc('ld-ordo.search.error') });
            } finally {
                this.isSearching = false;
            }
        },

        async searchNumber(term) {
            const headers = authHeaders();
            const { data } = await this.httpClient.get('/_action/ld-ordo/search', { headers, params: { term } });
            return { orders: data?.ordoOrderIds || [], positions: data?.positionIds || [], hits: data?.hits || [] };
        },

        /** Treffer in der Warteschlange des Bereichs zeigen (Akte offen: erst zurück zur Liste). */
        async showInList(term, positions) {
            if (this.ordoOrderId) {
                await this.$router.push({ name: 'ld.ordo.workspace', params: { area: this.activeArea } });
            }
            this.searchTerm = term;
            this.searchIds = positions.length ? positions : ['00000000000000000000000000000000'];
            this.page = 1;
            this.load();
        },

        openHit(hit) {
            this.searchHits = null;
            this.openTask({ ordoOrderId: hit.ordoOrderId, positionId: hit.positionId || null });
        },

        showHitsInList() {
            const { term, positions } = this.searchHits || {};
            this.searchHits = null;
            this.showInList(term || '', positions || []);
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
            const area = this.activeArea;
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
            if (area !== this.activeArea) {
                return; // Volltest 2 A-4 (b): Zähler eines inzwischen verlassenen Bereichs nicht übernehmen
            }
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
            this.dueFilterChosen = true;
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

        /** Ziel des Hauptknopfs je Abschluss-Aktion (7.38): Name der nächsten Station, beim Versand „Abschließen“. */
        nextOf(action) {
            const area = { release: 'production', ready: 'shipping' }[action];
            if (area) {
                return { label: this.$tc(`ld-ordo.workspace.areas.${area}.title`), final: false };
            }
            return action === 'ship' ? { label: '', final: true } : null;
        },

        /**
         * Admin-Design 4.22: nächster Schritt einer gewählten Position für das Sammel-„Weiter“; „In Produktion geben“ (Nebenschritt)
         * und Positionen ohne Schritt zählen als „kein gemeinsamer Schritt“ (ldd-work-list zeigt dann einen Hinweis).
         */
        bulkNextStepOf(positionId) {
            const position = this.positions.find((item) => item.id === positionId);
            const step = position ? this.nextStep(position) : null;

            return step && !step.requiresSubsteps ? step : null;
        },
        /** Sammel-„Weiter“: dieselbe gemeinsame Aktion wie bisher (Server-Bulk), nur der Knopf sitzt jetzt in ldd-work-list. */
        onNextAll() {
            const item = this.bulkSorted.first[0];
            if (item && !this.bulkRunning) {
                this.startBulk(item.action);
            }
        },

        /** Props von `ldd-next-step` für eine Position; „In Produktion geben“ ist der Nebenschritt „Start“ vor „Weiter an Versand“. */
        nextStep(position) {
            const action = this.canWork ? this.completeAction(position) : null;
            if (!action) {
                return null;
            }
            if (action === 'start_production') {
                return {
                    next: this.nextOf('ready'),
                    substeps: [{ key: action, label: this.$tc('ld-ordo.nextStep.start'), icon: 'regular-play', done: false }],
                    requiresSubsteps: true,
                };
            }
            const next = this.nextOf(action);
            return next ? {
                next,
                // Abschließen meldet den Versand an den Kunden (Versandmail): nie ohne kurze Bestätigung (7.42 A3)
                outbound: action === 'ship' ? this.$tc('ld-ordo.nextStep.customer') : '',
                consequence: action === 'ship' ? this.$tc('ld-ordo.nextStep.shipConsequence') : '',
            } : null;
        },

        /** Zeile einer Position in der Karte (`ldd-work-card positions`). */
        row(position) {
            const state = position.stateMachineState?.technicalName;
            const flags = [];
            if (position.holdReason) {
                flags.push({ key: 'hold', label: position.holdReason, color: 'c4' });
            }
            if (position.supplierReference) {
                flags.push({ key: 'ref', label: this.$tc('ld-ordo.supplierReference.short', 0, { reference: position.supplierReference }) });
            }
            flags.push(...positionFlags({ deviation: this.deviations[position.id] }, (key, count) => this.$tc(key, count, { count })));
            return {
                id: position.id,
                label: this.title(position),
                quantity: position.orderLineItem?.quantity ? this.$tc('ld-ordo.workspace.quantity', 0, { count: position.orderLineItem.quantity }) : '',
                due: dueDay(position),
                status: state ? { state: designState(state), label: this.stateNames[state] || state } : null,
                flags,
                nextStep: this.nextStep(position),
                // 1.53.7 (7.53): Werkzeugkasten aus den Laufzeitfeldern der DAL (`moveButton`, `returnButton`), auch beim Ansehen (Benutzer 25.12.:
                // „für jeden Mitarbeiter an gleicher Stelle“; der Server sagt move/fetch/none); ohne die Felder „Verschieben“ nach Recht wie 1.52
                ...boxProps(position, { positionId: position.id, label: this.title(position), fallback: this.canWork && this.canMove }),
                moveIn: this.moveIns[position.id] || null,
            };
        },

        /** Name einer Aktion für Titel und Knopf (7.40): „Weiter an …“, „Abschließen“, „Start“, sonst der Aktionsname. */
        actionName(action) {
            const next = this.nextOf(action);
            if (next) {
                return next.final ? this.$tc('ld-ordo.nextStep.finish') : this.$tc('ld-ordo.nextStep.to', 0, { station: next.label });
            }
            return action === 'start_production' ? this.$tc('ld-ordo.nextStep.start') : this.$tc(`ld-ordo.actions.${action}`);
        },

        bulkLabel(action) {
            const count = this.selectedIds.length;
            const next = this.nextOf(action);
            if (next) {
                return next.final
                    ? `${this.$tc('ld-ordo.nextStep.finish')} (${count})`
                    : this.$tc('ld-ordo.nextStep.toCount', 0, { station: next.label, count });
            }
            const label = action === 'start_production' ? this.$tc('ld-ordo.nextStep.start') : this.$tc(`ld-ordo.actions.${action}`);
            return `${label} (${count})`;
        },

        setGroupSelection(group, ids) {
            this.setSelection(ids);
        },

        /** Auswahl je Position (4.14 `selection-keys`): aus der Sammelleiste von ldd-work-list und aus den Karten. */
        setSelection(ids) {
            this.selectedIds = [...new Set(ids || [])];
            this.loadSelectedTransitions();
        },

        /**
         * 1.52/1.53: Kennzeichen der gezeigten Positionen aus der DAL (je eine Abfrage): offene Verschiebung an sie (`moveIn`,
         * „von …: Grund“) und Abweichungen (`deviation`). Die Liste wartet nicht darauf; ohne Leserecht bleiben sie weg.
         */
        async loadMarks() {
            const ids = this.positions.map((position) => position.id);
            if (!ids.length) {
                this.moveIns = {};
                this.deviations = {};
                return;
            }
            const userId = Shopware.Store.get('session')?.currentUser?.id || null;
            const chef = this.acl.can('ld_ordo.chef');
            const moves = new Criteria(1, 100);
            moves.addFilter(Criteria.equalsAny('positionId', ids));
            moves.addFilter(Criteria.equalsAny('state', ['open', 'started']));
            moves.addSorting(Criteria.sort('createdAt', 'DESC'));
            const deviations = new Criteria(1, 200);
            deviations.addFilter(Criteria.equalsAny('positionId', ids));
            deviations.addFilter(Criteria.not('AND', [Criteria.equals('state', 'withdrawn')]));
            const [moveRows, deviationRows] = await Promise.all([
                this.acl.can('ld_ordo_move:read') ? this.repositoryFactory.create('ld_ordo_move').search(moves).catch(() => []) : [],
                this.acl.can('ld_ordo_deviation:read') ? this.repositoryFactory.create('ld_ordo_deviation').search(deviations).catch(() => []) : [],
            ]);
            const latest = latestMoves([...moveRows]);
            this.moveIns = Object.fromEntries(Object.entries(latest)
                .map(([positionId, move]) => [positionId, moveInFromEntity(move, { userId, chef, canReturn: this.canWork })]));
            this.deviations = deviationFlags([...deviationRows]);
        },

        /** W3: Ampeln der gezeigten Positionen; die Liste wartet nicht darauf. */
        async loadDeadlines() {
            const ids = this.positions.map((position) => position.id);
            this.deadlines = ids.length ? await fetchDeadlines(this.httpClient, authHeaders(), ids) : {};
        },

        /** Schlechteste Ampel einer Karte; bei mehreren Positionen mit „Pos. n“ davor. */
        deadlineOf(group) {
            const list = (group.positions || []).map((position) => (this.deadlines[position.id] ? { ...this.deadlines[position.id], position } : null));
            const worst = worstDeadline(list);
            if (!worst) {
                return null;
            }
            const prefix = group.positions.length > 1 ? this.$tc('ld-ordo.deadline.position', 0, { number: worst.position.positionIndex ?? worst.position.orderLineItem?.position ?? '' }) : '';
            return { deadline: worst, prefix };
        },

        positionKeys(group) {
            return (group.positions || []).map((position) => position.id);
        },

        positionOf(group, row) {
            return group.positions.find((position) => position.id === row?.id) || null;
        },

        onCardNext(group, { position: row, reason }) {
            const position = this.positionOf(group, row);
            const action = position ? this.completeAction(position) : null;
            if (action && action !== 'start_production') {
                this.runAction(group, position, action, reason);
            }
        },

        onCardSubstep(group, { position: row, key }) {
            const position = this.positionOf(group, row);
            if (position && key === 'start_production') {
                this.runAction(group, position, key, '');
            }
        },

        async runAction(group, position, action, reason) {
            if (this.busyOrder) {
                return;
            }
            this.busyOrder = group.ordoOrderId;
            try {
                await this.httpClient.post(`/_action/ld-ordo/position/${position.id}/transition/${action}`, { reason: (reason || '').trim() }, { headers: authHeaders() });
                this.createNotificationSuccess({ message: this.$tc('ld-ordo.workspace.actionDone', 0, { position: this.title(position) }) });
                refreshWorkspaces();
                await this.load();
            } catch (error) {
                this.createNotificationError({ message: this.rejectionText(rejection(error)) });
            } finally {
                this.busyOrder = null;
            }
        },

        /** „Mehr laden“ (7.41): nächste Seite dazu, ohne zu blättern. */
        loadMore() {
            this.limit = this.page * this.limit + 25;
            this.page = 1;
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

        async runBulk(payload = null) {
            const action = this.bulkAction;
            if (!action || this.bulkRunning) {
                return;
            }
            const { positions } = this.bulk;
            const reason = payload?.reason ?? this.bulk.reason ?? '';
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
