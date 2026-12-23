import { authHeaders } from '../../../../ld-admin-design/api';
/**
 * Karte „Retouren“ in der Akte (E14, Vertrag 1.26, 5.17.5): Retouren der Bestellung mit Status, „Retoure anlegen“
 * (Recht ld_ordo.complaint) und Detail mit allen Schritten. Die Karte erscheint, wenn es Retouren gibt oder der
 * Benutzer welche anlegen darf.
 */
export default {
    template: `
<section v-if="returns.length || mayCreate" :class="embedded ? 'lo-order-returns' : 'lo-order-panel__block lo-order-returns'">
    <h4 v-if="!embedded">
        {{ $tc('ld-ordo-service.returns.title') }}
        <sw-help-text :text="$tc('ld-ordo-service.returns.cardHelp')" />
    </h4>
    <ul v-if="returns.length" class="lo-order-returns__list">
        <li v-for="item in returns" :key="item.id">
            <a href="#" @click.prevent="openId = item.id"><b>{{ item.number }}</b></a>
            <ldd-status :state="state(item.state)" :label="$tc('ld-ordo-service.returns.states.' + item.state)" />
            <span v-if="item.complaintId" class="ldd-muted">· {{ $tc('ld-ordo-service.returns.fromComplaintShort') }}</span>
            <div class="ldd-muted">{{ item.positions.map((p) => p.label + ' × ' + p.quantity).join(', ') }}</div>
        </li>
    </ul>
    <div v-if="mayCreate && createRequest === null" class="lo-order-panel__actions">
        <mt-button size="small" variant="secondary" @click="creating = true">
            <mt-icon name="regular-undo" size="14px" /> {{ $tc('ld-ordo-service.returns.create') }}
        </mt-button>
    </div>
    <!-- G-34: sw-modal hängt sich an <body>; v-if an einer eigenen Hülle, sonst „insertBefore“ beim Schließen -->
    <div v-if="creating" class="lo-modal-host">
        <lo-return-create :order-id="orderId" @close="creating = false" @created="onCreated" />
    </div>
    <div v-if="openId" class="lo-modal-host">
        <lo-return-detail :return-id="openId" @close="openId = null" @changed="onChanged" />
    </div>
</section>`,

    inject: ['acl'],

    emits: ['loaded', 'changed', 'create-started'],

    props: {
        ordoOrderId: { type: String, required: true },
        orderId: { type: String, required: true },
        /** in der Akte (ldd-section mit eigenem Titel): ohne Überschrift und Rahmen */
        embedded: { type: Boolean, default: false },
        /** null = nach Recht ld_ordo.complaint; die Akte gibt im Nur-Ansehen-Modus false */
        canCreate: { type: Boolean, default: null },
        /** W-27: Die Akte zeigt „Retoure anlegen“ im Kopf des Abschnitts; jede Erhöhung öffnet den Dialog (null = eigener Knopf). */
        createRequest: { type: Number, default: null },
    },

    data() {
        return { returns: [], creating: false, openId: null };
    },

    computed: {
        mayCreate() {
            return this.canCreate !== null ? this.canCreate : this.acl.can('ld_ordo.complaint');
        },
        http() {
            return Shopware.Application.getContainer('init').httpClient;
        },
    },

    watch: {
        ordoOrderId() {
            this.load();
        },
        createRequest: {
            immediate: true,
            handler(value) {
                if (value) {
                    this.creating = true;
                    this.$emit('create-started');
                }
            },
        },
    },

    created() {
        this.load();
    },

    methods: {
        load() {
            this.http.get(`/_action/ld-ordo/order/${this.ordoOrderId}/returns`, { headers: authHeaders() })
                .then(({ data }) => { this.returns = data.returns || []; })
                .catch(() => { this.returns = []; })
                .finally(() => { this.$emit('loaded', this.returns.length); });
        },
        state(value) {
            return { requested: 'warn', approved: 'ok', label_sent: 'ok', received: 'warn', decided: 'warn', resolved: 'ok' }[value] || 'off';
        },
        onCreated(created) {
            this.creating = false;
            this.load();
            this.$emit('changed');
            // erst nach dem Schließen des Anlegen-Dialogs öffnen (zwei sw-modal im selben Takt)
            this.$nextTick(() => { this.openId = created.id; });
        },
        onChanged() {
            this.load();
            this.$emit('changed');
        },
    },
};
