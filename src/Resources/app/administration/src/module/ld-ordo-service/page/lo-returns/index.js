import api, { day } from '../../service-api';
import { RETURN_STATES } from '../../component/lo-return-detail';
import '../lo-service-page.scss';
import { apiErrorText } from '../../../../ld-admin-design/api';
import { globalSearchRoute, isRunSheetCode } from '../../../ld-ordo/global-search';
import { loadToolboxes } from '../../../ld-ordo/toolbox';
import { onMoved } from '../../../../ld-admin-design/move';

const { Criteria } = Shopware.Data;

const LIMIT = 25;

/**
 * „Retouren“ (E14, Vertrag 1.26, admin-api.md 5.17.5), Station `ordo.returns`, Route `ld.ordo.returns`.
 * Offene Retouren nach Status (eingegangene zuerst); Detail mit allen Schritten. Angelegt werden Retouren in der Akte
 * bzw. aus einer Kundenanfrage.
 * Ab 1.53.7 (DESIGN.md 7.53): je Position der Werkzeugkasten (`ldd-position-tools compact`); die Retoure kennt nur die Shopware-Bestellposition,
 * die Knöpfe kommen mit einer DAL-Anfrage für die ganze Seite (`ld_ordo_position` nach `orderLineItemId`, Laufzeitfelder des Servers).
 */
export default {
    template: `
<ldd-workspace-frame
    class="lo-service-page lo-returns"
    route="ld.ordo.workspace"
    :title="$tc('ld-ordo.workspace.title')"
    icon="regular-undo"
    :heading="$tc('ld-ordo-service.returns.title')"
    :info="$tc('ld-ordo-service.returns.info')"
>
    <template #search>
        <mt-search :model-value="term" :placeholder="$tc('ld-ordo-service.returns.search')" size="small" @update:model-value="onSearch" />
    </template>

    <div class="lo-service-page__body">
        <ldd-help-hint :title="$tc('ld-ordo-service.returns.hintTitle')">{{ $tc('ld-ordo-service.returns.hint') }}</ldd-help-hint>
        <ldd-tabs :items="tabs" :active="filter" :aria-label="$tc('ld-ordo-service.returns.title')" @select="select" />

        <sw-skeleton v-if="loading && !loaded" />
        <mt-banner v-else-if="error" variant="critical">{{ error }}</mt-banner>
        <div v-else-if="loaded && !items.length" class="lo-search-all-empty">
            <mt-empty-state
                :headline="$tc('ld-ordo-service.returns.emptyTitle')"
                :description="$tc('ld-ordo-service.returns.emptyText')"
                icon="regular-undo"
            />
            <!-- 1.41 W1: Filter ohne Treffer → Begriff an die Suche für alles -->
            <lo-search-all :term="term" />
        </div>
        <template v-else>
            <table class="lo-service-page__table">
                <thead>
                    <tr>
                        <th>{{ $tc('ld-ordo-service.returns.one') }}</th>
                        <th>{{ $tc('ld-ordo-service.returns.colOrder') }}</th>
                        <th>{{ $tc('ld-ordo-service.returns.colPositions') }}</th>
                        <th>{{ $tc('ld-ordo-service.returns.reason') }}</th>
                        <th>{{ $tc('ld-ordo-service.returns.colState') }}</th>
                        <th />
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="item in items" :key="item.id">
                        <td><a href="#" @click.prevent="openId = item.id"><b>{{ item.number }}</b></a><div class="ldd-muted">{{ day(item.createdAt) }}</div></td>
                        <td>
                            <router-link :to="{ name: 'sw.order.detail', params: { id: item.orderId } }">{{ item.orderNumber }}</router-link>
                            <div class="ldd-muted">{{ item.customerName }}</div>
                        </td>
                        <td>
                            <div v-for="p in item.positions" :key="p.orderLineItemId" class="lo-returns__position">
                                {{ p.label }} × {{ p.quantity }}
                                <ldd-position-tools
                                    v-if="boxes[p.orderLineItemId]"
                                    compact
                                    :move="{ positionIds: [boxes[p.orderLineItemId].positionId], labels: { [boxes[p.orderLineItemId].positionId]: p.label || '' } }"
                                    :move-button="boxes[p.orderLineItemId].moveButton"
                                    :return-button="boxes[p.orderLineItemId].returnButton"
                                />
                            </div>
                        </td>
                        <td>
                            {{ $tc('ld-ordo-service.returns.reasons.' + item.reason) }}
                            <ldd-chip v-if="item.customHint" color="neutral" icon="regular-exclamation-triangle" :label="$tc('ld-ordo-service.returns.custom')" :title="item.customHint" />
                        </td>
                        <td><ldd-status :state="state(item.state)" :label="$tc('ld-ordo-service.returns.states.' + item.state)" /></td>
                        <td class="lo-service-page__actions">
                            <lo-contact-buttons v-if="hasContactButtons" compact context="return" :context-id="item.id" />
                            <mt-button size="small" variant="secondary" @click="openId = item.id">{{ $tc('ld-ordo-service.returns.open') }}</mt-button>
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

    <lo-return-detail v-if="openId" :return-id="openId" @close="openId = null" @changed="load" />
</ldd-workspace-frame>`,

    data() {
        return { items: [], total: 0, page: 1, limit: LIMIT, term: '', filter: 'open', loading: false, loaded: false, error: null, openId: null, searchTimer: null, boxes: {} };
    },

    computed: {
        hasContactButtons() {
            return Shopware.Component.getComponentRegistry().has('lo-contact-buttons');
        },
        pages() {
            return Math.max(1, Math.ceil(this.total / this.limit));
        },
        tabs() {
            const icons = { open: 'regular-inbox', received: 'regular-box', decided: 'regular-flag', resolved: 'regular-archive', all: 'regular-list' };
            return Object.keys(icons).map((name) => ({ name, icon: icons[name], label: this.$tc(`ld-ordo-service.returns.tabs.${name}`) }));
        },
    },

    created() {
        const term = this.$route?.query?.term;
        if (typeof term === 'string' && term) {
            this.term = term;
            this.filter = 'all';
        }
        this.load();
        // nach Verschieben, Rückgängig oder Zurückgeben ändern sich die Knöpfe
        this.offMoved = onMoved(() => this.loadBoxes());
    },

    beforeUnmount() {
        this.offMoved?.();
    },

    methods: {
        day(value) {
            return day(value);
        },
        state(value) {
            return RETURN_STATES[value] || 'off';
        },
        async load() {
            this.loading = true;
            this.error = null;
            try {
                const result = await api.returns({ page: this.page, limit: this.limit, term: this.term || undefined, state: this.filter === 'all' ? undefined : this.filter });
                this.items = result.items || [];
                this.total = result.total || 0;
                this.loadBoxes();
            } catch (error) {
                this.error = apiErrorText(error, this.$tc('ld-ordo-service.returns.loadError'));
            } finally {
                this.loading = false;
                this.loaded = true;
            }
        },
        /** Werkzeugkasten je Bestellposition der gezeigten Retouren, eine Anfrage; ohne Leserecht bleibt die Liste ohne. */
        async loadBoxes() {
            const lineItemIds = this.items.flatMap((item) => (item.positions || []).map((position) => position.orderLineItemId));
            if (!lineItemIds.length || !Shopware.Service('acl')?.can('ld_ordo_position:read')) {
                this.boxes = {};
                return;
            }
            this.boxes = (await loadToolboxes(Shopware.Service('repositoryFactory'), Criteria, { lineItemIds })).byLineItem;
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
            if (isRunSheetCode(this.term)) {
                // 1.41 W1: gescannter Laufzettel-Code geht direkt an die Suche für alles
                this.searchTimer = window.setTimeout(() => this.$router.push(globalSearchRoute(this.term)).catch(() => {}), 300);
                return;
            }
            this.searchTimer = window.setTimeout(() => this.go(1), 300);
        },
    },
};
