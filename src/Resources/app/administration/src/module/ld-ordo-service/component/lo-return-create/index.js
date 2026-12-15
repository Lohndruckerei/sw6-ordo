import '../../page/lo-service-page.scss';
import api from '../../service-api';
import { apiErrorText } from '../../../../ld-admin-design/api';

const REASONS = ['withdrawal', 'wrong_delivery', 'complaint', 'goodwill', 'other'];

/**
 * Dialog „Retoure anlegen“ (E14, Vertrag 1.26, 5.17.5): Positionen mit Menge (höchstens versendet minus schon
 * zurückgemeldet), Grund, Notiz. Aus einer Anfrage (`inquiryId`) bzw. Reklamation (`complaintId`) mit Bezug.
 * Bei individuell gefertigter Ware und Grund „Widerruf“ ein Hinweis, keine Sperre.
 */
export default {
    template: `
<sw-modal :title="$tc('ld-ordo-service.returns.create')" @modal-close="$emit('close')">
    <sw-skeleton v-if="loading" />
    <mt-banner v-else-if="error" variant="critical">{{ error }}</mt-banner>
    <template v-else>
        <mt-select v-model="reason" required :label="$tc('ld-ordo-service.returns.reason')" :help-text="$tc('ld-ordo-service.returns.reasonHelp')" :options="reasonOptions" />
        <mt-banner v-if="customHint" variant="attention">{{ $tc('ld-ordo-service.returns.customHint') }}</mt-banner>
        <table class="lo-service-page__table">
            <thead>
                <tr>
                    <th>{{ $tc('ld-ordo-service.returns.position') }}</th>
                    <th class="is--number">{{ $tc('ld-ordo-service.returns.available') }}</th>
                    <th class="is--number">{{ $tc('ld-ordo-service.returns.quantity') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="p in positions" :key="p.orderLineItemId">
                    <td>
                        {{ p.positionNumber ? p.positionNumber + ' · ' : '' }}{{ p.label }}
                        <ldd-chip v-if="p.custom" color="neutral" icon="regular-cog" :label="$tc('ld-ordo-service.returns.custom')" :title="$tc('ld-ordo-service.returns.customHint')" />
                    </td>
                    <td class="is--number">{{ max(p) }}</td>
                    <td class="is--number">
                        <mt-number-field v-model="quantities[p.orderLineItemId]" size="small" :min="0" :max="max(p)" :disabled="max(p) === 0" number-type="int" />
                    </td>
                </tr>
            </tbody>
        </table>
        <p class="ldd-muted">{{ $tc('ld-ordo-service.returns.quantityHelp') }}</p>
        <mt-textarea v-model="note" :label="$tc('ld-ordo-service.returns.note')" :help-text="$tc('ld-ordo-service.returns.noteHelp')" />
    </template>
    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="primary" size="small" :disabled="!valid || saving" :is-loading="saving" @click="save">{{ $tc('ld-ordo-service.returns.createSave') }}</mt-button>
    </template>
</sw-modal>`,

    mixins: [Shopware.Mixin.getByName('notification')],

    emits: ['close', 'created'],

    props: {
        orderId: { type: String, required: true },
        inquiryId: { type: String, default: null },
        complaintId: { type: String, default: null },
    },

    data() {
        return { loading: true, error: null, saving: false, positions: [], quantities: {}, reason: this.complaintId ? 'complaint' : null, note: '' };
    },

    computed: {
        reasonOptions() {
            return REASONS.map((value) => ({ value, label: this.$tc(`ld-ordo-service.returns.reasons.${value}`) }));
        },
        selected() {
            return this.positions.filter((p) => Number(this.quantities[p.orderLineItemId] || 0) > 0)
                .map((p) => ({ orderLineItemId: p.orderLineItemId, quantity: Number(this.quantities[p.orderLineItemId]) }));
        },
        customHint() {
            return this.reason === 'withdrawal' && this.positions.some((p) => p.custom && Number(this.quantities[p.orderLineItemId] || 0) > 0);
        },
        valid() {
            return !!this.reason && this.selected.length > 0;
        },
    },

    async created() {
        try {
            this.positions = await api.returnOptions(this.orderId);
        } catch (error) {
            this.error = apiErrorText(error, this.$tc('ld-ordo-service.returns.loadError'));
        } finally {
            this.loading = false;
        }
    },

    methods: {
        max(p) {
            return Math.max(0, Number(p.quantity || 0) - Number(p.returned || 0));
        },
        async save() {
            this.saving = true;
            const body = { orderId: this.orderId, positions: this.selected, reason: this.reason, note: this.note || null, complaintId: this.complaintId || undefined };
            try {
                const created = this.inquiryId ? await api.inquiryReturn(this.inquiryId, body) : await api.createReturn(body);
                this.createNotificationSuccess({ message: this.$tc('ld-ordo-service.returns.created', 0, { number: created.number }) });
                this.$emit('created', created);
            } catch (error) {
                this.createNotificationError({ message: apiErrorText(error, this.$tc('ld-ordo-service.returns.saveError')) });
            } finally {
                this.saving = false;
            }
        },
    },
};
