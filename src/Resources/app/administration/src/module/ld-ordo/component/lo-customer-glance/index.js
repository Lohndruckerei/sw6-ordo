import { authHeaders, apiErrorText } from '../../../../ld-admin-design/api';
import * as fmt from '../../../../ld-admin-design/format';

/**
 * „Kunde auf einen Blick“ (W4, Vertrag 1.41, 5.24.3) als Einschub der Akte (`window.ldOrdoFileSlots`, 5.11.5): letzte Bestellungen,
 * Reklamationen und – nur mit `ld_pecunia.viewer`, `ld_ordo.service` oder `ld_ordo.chef` – offene Rechnungen und Mahnsperre aus Pecunia.
 * Lädt erst, wenn der Abschnitt sichtbar wird (Props wie alle Einschübe).
 */
export default {
    template: `
<div class="lo-customer-glance">
    <p v-if="loading" class="ldd-muted">{{ $tc('ld-ordo.customerGlance.loading') }}</p>
    <p v-else-if="error" class="ldd-muted">{{ error }}</p>
    <template v-else-if="data">
        <p class="lo-customer-glance__who">
            <b>{{ data.company || data.name || data.email }}</b>
            <span v-if="data.company && data.name"> · {{ data.name }}</span>
            <span v-if="data.customerNumber" class="ldd-muted"> · {{ $tc('ld-ordo.customerGlance.customerNumber', 0, { number: data.customerNumber }) }}</span>
        </p>

        <div class="lo-customer-glance__facts">
            <span>{{ $tc('ld-ordo.customerGlance.orderCount', data.orderCount, { count: data.orderCount }) }}</span>
            <span>
                {{ $tc('ld-ordo.customerGlance.complaints', data.complaints.total, { count: data.complaints.total }) }}
                <template v-if="data.complaints.open"> ({{ $tc('ld-ordo.customerGlance.complaintsOpen', data.complaints.open, { count: data.complaints.open }) }})</template>
            </span>
        </div>

        <div v-if="data.dunning !== null" class="lo-customer-glance__dunning">
            <ldd-status v-if="data.dunning.invoiceBlocked" state="err" :label="$tc('ld-ordo.customerGlance.blocked')" />
            <ldd-status v-if="data.dunning.collection" state="err" :label="$tc('ld-ordo.customerGlance.collection')" />
            <span v-if="!data.dunning.openCount">{{ $tc('ld-ordo.customerGlance.noOpen') }}</span>
            <span v-else>
                {{ $tc('ld-ordo.customerGlance.open', data.dunning.openCount, { count: data.dunning.openCount, amount: money(data.dunning.openAmount) }) }}
                <template v-if="data.dunning.overdueCount">
                    · <ldd-status state="warn" :label="$tc('ld-ordo.customerGlance.overdue', data.dunning.overdueCount, { count: data.dunning.overdueCount })" />
                </template>
                <template v-if="data.dunning.levelName"> · {{ data.dunning.levelName }}</template>
            </span>
            <a v-if="accountsLink" :href="accountsLink" class="lo-customer-glance__more">{{ $tc('ld-ordo.customerGlance.more') }}</a>
        </div>

        <ul v-if="data.orders.length" class="lo-customer-glance__orders">
            <li v-for="order in data.orders" :key="order.orderId">
                <a v-if="order.ordoOrderId" href="#" @click.prevent="openOrder(order)">{{ order.orderNumber }}</a>
                <span v-else>{{ order.orderNumber }}</span>
                <span class="ldd-muted"> · {{ formatDate(order.orderDate) }}</span>
                <span v-if="order.amountTotal !== null" class="ldd-muted"> · {{ money(order.amountTotal, order.currency) }}</span>
                <span v-if="order.state" class="ldd-muted"> · {{ orderState(order.state) }}</span>
            </li>
        </ul>
        <p v-else class="ldd-muted">{{ $tc('ld-ordo.customerGlance.firstOrder') }}</p>
    </template>
</div>`,

    props: {
        orderId: { type: String, required: false, default: null },
        ordoOrderId: { type: String, required: false, default: null },
        lineItemIds: { type: Array, required: false, default: () => [] },
        focusLineItemId: { type: String, required: false, default: null },
    },

    data() {
        return { data: null, loading: false, error: null };
    },

    computed: {
        httpClient() {
            return Shopware.Application.getContainer('init').httpClient;
        },

        /** „Mehr“ auf Pecunias Kundenkonten (nur wenn Pecunia installiert ist). */
        accountsLink() {
            if (!Shopware.Module.getModuleRegistry().has('ld-pecunia')) {
                return null;
            }
            const term = this.data?.customerNumber || this.data?.email || '';
            return `#/buchhaltung/kundenkonten?filter=all${term ? `&term=${encodeURIComponent(term)}` : ''}`;
        },
    },

    watch: {
        ordoOrderId: { immediate: true, handler: 'load' },
    },

    methods: {
        async load() {
            if (!this.ordoOrderId) {
                this.data = null;
                return;
            }
            this.loading = true;
            this.error = null;
            try {
                const { data } = await this.httpClient.get(`/_action/ld-ordo/order/${this.ordoOrderId}/customer`, { headers: authHeaders() });
                this.data = data;
            } catch (error) {
                this.data = null;
                this.error = apiErrorText(error, this.$tc('ld-ordo.customerGlance.failed'));
            } finally {
                this.loading = false;
            }
        },

        openOrder(order) {
            const area = this.$route.params?.area;
            this.$router.push(area
                ? { name: 'ld.ordo.workspaceOrder', params: { area, id: order.ordoOrderId } }
                : { name: 'ld.ordo.detail', params: { id: order.ordoOrderId } }).catch(() => {});
        },

        orderState(state) {
            const key = `ld-ordo.customerGlance.orderStates.${state}`;
            return this.$te(key) ? this.$tc(key) : state;
        },

        formatDate(value) {
            return fmt.formatDate(value);
        },

        money(value, currency = null) {
            return fmt.formatMoney(Number(value || 0), { currency: currency || 'EUR' });
        },
    },
};
