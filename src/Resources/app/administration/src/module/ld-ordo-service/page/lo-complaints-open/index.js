import '../lo-service-page.scss';
import { complaintStateKind, formatDate, keyLabel } from '../../../ld-ordo/component/lo-complaint-file/complaint';
import { COMPLAINT_FILTERS } from '../../../ld-ordo/page/lo-complaint-list';
import { loadToolboxes } from '../../../ld-ordo/toolbox';
import { onMoved } from '../../../../ld-admin-design/move';

const { Criteria } = Shopware.Data;
const LIMIT = 25;
/** Reiter der Station (Status-Gruppen wie die Reklamationsliste, 5.7.15); „Offen“ = alles außer „erledigt“. */
const TABS = { open: 'regular-inbox', review: 'regular-search', supplier: 'regular-truck', customer: 'regular-comments', executing: 'regular-cog', late: 'regular-clock' };

/**
 * „Reklamationen“ (F16, Benutzer 22.12., Vertrag 1.43.5, admin-api.md 5.17.9), Station `ordo.complaints`, Route `ld.ordo.complaints-open`.
 * Offene Reklamationen (nicht abgeschlossen), verspätete und neue zuerst; Klick öffnet die Reklamation (lo-complaint-file, derselbe Inhalt
 * wie die Reklamations-Seite der Administration) im Fenster, damit reine Arbeitsplatz-Benutzer im Rahmen bleiben. Bearbeiten nur mit
 * `ld_ordo.complaint` (prüft lo-complaint-file und der Server); die Chefin sieht die Station nur an.
 * Ab 1.53.7 (DESIGN.md 7.53): je reklamierter Position der Werkzeugkasten (`ldd-position-tools compact`) vor „Öffnen“; die Knöpfe kommen mit
 * einer DAL-Anfrage für die ganze Seite (`ld_ordo_position`, Laufzeitfelder `moveButton`/`returnButton`).
 */
export default {
    template: `
<ldd-workspace-frame
    class="lo-service-page lo-complaints-open"
    route="ld.ordo.workspace"
    :title="$tc('ld-ordo.workspace.title')"
    icon="regular-exclamation-triangle"
    :heading="$tc('ld-ordo-service.complaints.title')"
    :info="$tc('ld-ordo-service.complaints.info')"
>
    <template #search>
        <mt-search :model-value="term" :placeholder="$tc('ld-ordo-service.complaints.search')" size="small" @update:model-value="onSearch" />
    </template>

    <div class="lo-service-page__body">
        <ldd-view-note v-if="!canEdit" :station="$tc('ld-ordo-service.complaints.title')" :who="$tc('ld-ordo-service.complaints.who')" />
        <ldd-tabs :items="tabs" :active="filter" :aria-label="$tc('ld-ordo-service.complaints.title')" @select="select" />

        <mt-banner v-if="error" variant="critical">{{ error }}</mt-banner>
        <ldd-empty-state
            v-else-if="!loaded || (!loading && !items.length)"
            :loading="!loaded"
            :variant="filter === 'open' && !term ? 'nothing-to-do' : 'filter'"
            :filter="filterLabel"
            :text="$tc('ld-ordo-service.complaints.emptyText')"
        />
        <template v-else>
            <table class="lo-service-page__table">
                <thead>
                    <tr>
                        <th>{{ $tc('ld-ordo.complaint.columns.number') }}</th>
                        <th>{{ $tc('ld-ordo.complaint.columns.order') }}</th>
                        <th>{{ $tc('ld-ordo.complaint.columns.problem') }}</th>
                        <th>{{ $tc('ld-ordo.complaint.columns.state') }}</th>
                        <th>{{ $tc('ld-ordo.complaint.columns.deadline') }}</th>
                        <th />
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="item in items" :key="item.id" @click="openId = item.id">
                        <td>
                            <a href="#" @click.prevent.stop="openId = item.id"><b>{{ item.number }}</b></a>
                            <div class="ldd-muted">{{ formatDate(item.createdAt) }}</div>
                        </td>
                        <td>
                            <router-link v-if="item.orderId" :to="{ name: 'sw.order.detail', params: { id: item.orderId } }" @click.stop>{{ item.ordoOrder?.order?.orderNumber || '–' }}</router-link>
                            <template v-else>–</template>
                            <div class="ldd-muted">{{ customerName(item) }}</div>
                        </td>
                        <td>{{ keyLabel('problemTypes', item.problemType) }}</td>
                        <td><ldd-status :state="kind(item)" :label="keyLabel('states', item.state)" /></td>
                        <td>
                            {{ item.deadlineAt ? formatDate(item.deadlineAt) : '–' }}
                            <ldd-status v-if="item.late" state="err" :label="$tc('ld-ordo.complaint.late')" />
                        </td>
                        <td class="lo-service-page__actions">
                            <template v-for="position in toolPositions(item)" :key="position.positionId">
                                <span v-if="toolPositions(item).length > 1" class="ldd-muted">{{ position.reference }}</span>
                                <ldd-position-tools
                                    compact
                                    :move="{ positionIds: [position.positionId], labels: { [position.positionId]: position.reference || '' } }"
                                    :move-button="boxes[position.positionId].moveButton"
                                    :return-button="boxes[position.positionId].returnButton"
                                />
                            </template>
                            <mt-button size="small" variant="secondary" @click.stop="openId = item.id">{{ $tc('ld-ordo-service.complaints.open') }}</mt-button>
                        </td>
                    </tr>
                </tbody>
            </table>
            <div v-if="total > limit" class="lo-service-page__pages">
                <mt-button size="small" variant="secondary" :disabled="page <= 1 || loading" @click="go(page - 1)">{{ $tc('ld-ordo-station.queue.prev') }}</mt-button>
                <span class="ldd-muted">{{ $tc('ld-ordo-station.queue.page', 0, { page, pages }) }}</span>
                <mt-button size="small" variant="secondary" :disabled="page >= pages || loading" @click="go(page + 1)">{{ $tc('ld-ordo-station.queue.next') }}</mt-button>
            </div>
        </template>
    </div>

    <sw-modal v-if="openId" :title="$tc('ld-ordo.complaint.order.window')" variant="full" @modal-close="openId = null">
        <!-- Bestellnummer verlinkt die Akte schon in der Liste; ld.ordo.detail ist für reine Arbeitsplatz-Benutzer gesperrt -->
        <lo-complaint-file :complaint-id="openId" :show-order-link="false" @changed="load" />
        <template #modal-footer>
            <mt-button variant="secondary" size="small" @click="openId = null">{{ $tc('global.default.close') }}</mt-button>
        </template>
    </sw-modal>
</ldd-workspace-frame>`,

    inject: ['repositoryFactory', 'acl'],

    mixins: [Shopware.Mixin.getByName('lo-edit')],

    data() {
        return { items: [], total: 0, page: 1, limit: LIMIT, term: '', filter: 'open', loading: false, loaded: false, error: null, openId: null, searchTimer: null, boxes: {} };
    },

    computed: {
        repository() {
            return this.repositoryFactory.create('ld_ordo_complaint');
        },
        canEdit() {
            return this.acl.can('ld_ordo.complaint');
        },
        pages() {
            return Math.max(1, Math.ceil(this.total / this.limit));
        },
        tabs() {
            return Object.keys(TABS).map((name) => ({ name, icon: TABS[name], label: this.$tc(`ld-ordo.complaint.list.filter.${name}`) }));
        },
        filterLabel() {
            return this.$tc(`ld-ordo.complaint.list.filter.${this.filter}`);
        },
    },

    created() {
        const term = this.$route?.query?.term;
        if (typeof term === 'string' && term) {
            this.term = term;
        }
        this.load();
        // nach Verschieben, Rückgängig oder Zurückgeben ändern sich die Knöpfe
        this.offMoved = onMoved(() => this.loadBoxes());
    },

    beforeUnmount() {
        this.offMoved?.();
    },

    methods: {
        formatDate,

        keyLabel(group, key) {
            return keyLabel(this, group, key);
        },

        kind(item) {
            return complaintStateKind(item.state, item.resolution);
        },

        customerName(item) {
            const customer = item.ordoOrder?.order?.orderCustomer;
            if (!customer) {
                return '';
            }
            return customer.company || `${customer.firstName || ''} ${customer.lastName || ''}`.trim();
        },

        criteria() {
            const criteria = new Criteria(this.page, this.limit);
            const filter = COMPLAINT_FILTERS[this.filter] || COMPLAINT_FILTERS.open;
            // Offene Reklamationen: auch „nach Frist“ nur, solange nicht erledigt
            criteria.addFilter(Criteria.equalsAny('state', filter.states || COMPLAINT_FILTERS.open.states));
            if (filter.late) {
                criteria.addFilter(Criteria.equals('late', true));
            }
            const term = (this.term || '').trim();
            if (term) {
                criteria.addFilter(Criteria.multi('OR', [
                    Criteria.contains('number', term),
                    Criteria.contains('positions.reference', term),
                    Criteria.contains('ordoOrder.order.orderNumber', term),
                ]));
            }
            criteria.addAssociation('ordoOrder.order.orderCustomer');
            criteria.addAssociation('positions');
            criteria.addSorting(Criteria.sort('late', 'DESC'));
            criteria.addSorting(Criteria.sort('createdAt', 'ASC'));
            criteria.setTotalCountMode(1);

            return criteria;
        },

        async load() {
            this.loading = true;
            this.error = null;
            try {
                const result = await this.repository.search(this.criteria());
                this.items = [...result];
                this.total = result.total || 0;
                this.loadBoxes();
            } catch {
                this.items = [];
                this.total = 0;
                this.error = this.$tc('ld-ordo-service.complaints.loadError');
            } finally {
                this.loading = false;
                this.loaded = true;
            }
        },

        /** Reklamierte Positionen mit Werkzeugkasten (nur beim Bearbeiten und wenn der Server ihn liefert). */
        toolPositions(item) {
            return this.loCanEdit ? (item.positions || []).filter((position) => this.boxes[position.positionId]) : [];
        },

        /** Werkzeugkasten aller gezeigten Positionen, eine Anfrage; ohne Leserecht bleibt die Liste ohne. */
        async loadBoxes() {
            const positionIds = this.items.flatMap((item) => (item.positions || []).map((position) => position.positionId));
            if (!positionIds.length || !this.acl.can('ld_ordo_position:read')) {
                this.boxes = {};
                return;
            }
            this.boxes = (await loadToolboxes(this.repositoryFactory, Criteria, { positionIds })).byPosition;
        },

        select(key) {
            this.filter = key;
            this.go(1);
        },

        go(page) {
            this.page = page;
            this.load();
        },

        onSearch(value) {
            this.term = value || '';
            window.clearTimeout(this.searchTimer);
            this.searchTimer = window.setTimeout(() => this.go(1), 300);
        },
    },
};
