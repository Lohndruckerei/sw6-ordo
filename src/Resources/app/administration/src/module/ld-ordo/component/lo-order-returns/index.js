import { authHeaders } from '../../../../ld-admin-design/api';
/**
 * Karte „Retouren“ in der Akte (E14, Vertrag 1.26, 5.17.5): Retouren der Bestellung mit Status, „Retoure anlegen“
 * (Recht ld_ordo.complaint) und Detail mit allen Schritten. Die Karte erscheint, wenn es Retouren gibt oder der
 * Benutzer welche anlegen darf.
 */
export default {
    template: `
<section v-if="returns.length || canCreate" class="lo-order-panel__block lo-order-returns">
    <h4>
        {{ $tc('ld-ordo-service.returns.title') }}
        <sw-help-text :text="$tc('ld-ordo-service.returns.cardHelp')" />
    </h4>
    <ul v-if="returns.length" class="lo-order-returns__list">
        <li v-for="item in returns" :key="item.id">
            <a href="#" @click.prevent="openId = item.id"><b>{{ item.number }}</b></a>
            <ldd-status :state="state(item.state)" :label="$tc('ld-ordo-service.returns.states.' + item.state)" />
            <div class="ldd-muted">{{ item.positions.map((p) => p.label + ' × ' + p.quantity).join(', ') }}</div>
        </li>
    </ul>
    <div v-if="canCreate" class="lo-order-panel__actions">
        <mt-button size="small" variant="secondary" @click="creating = true">
            <mt-icon name="regular-undo" size="14px" /> {{ $tc('ld-ordo-service.returns.create') }}
        </mt-button>
    </div>
    <lo-return-create v-if="creating" :order-id="orderId" @close="creating = false" @created="onCreated" />
    <lo-return-detail v-if="openId" :return-id="openId" @close="openId = null" @changed="load" />
</section>`,

    inject: ['acl'],

    props: {
        ordoOrderId: { type: String, required: true },
        orderId: { type: String, required: true },
    },

    data() {
        return { returns: [], creating: false, openId: null };
    },

    computed: {
        canCreate() {
            return this.acl.can('ld_ordo.complaint');
        },
        http() {
            return Shopware.Application.getContainer('init').httpClient;
        },
    },

    watch: {
        ordoOrderId() {
            this.load();
        },
    },

    created() {
        this.load();
    },

    methods: {
        load() {
            this.http.get(`/_action/ld-ordo/order/${this.ordoOrderId}/returns`, { headers: authHeaders() })
                .then(({ data }) => { this.returns = data.returns || []; })
                .catch(() => { this.returns = []; });
        },
        state(value) {
            return { requested: 'warn', approved: 'ok', label_sent: 'ok', received: 'warn', decided: 'warn', resolved: 'ok' }[value] || 'off';
        },
        onCreated(created) {
            this.creating = false;
            this.load();
            this.openId = created.id;
        },
    },
};
