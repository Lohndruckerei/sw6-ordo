import { authHeaders } from '../../../../ld-admin-design/api';
const { Mixin } = Shopware;

/**
 * Dialog „Teillieferung“ (Vertrag 1.24, admin-api.md 5.15.3; Konzept 4.7, E13). Auch für Vecturas Ausgangskorb:
 *   <lo-partial-delivery-modal :ordo-order-id="id" @close="…" @done="reload" />
 * Versandbereite Positionen auswählen, Grund Pflicht, Versandkosten entscheidet der Kundenservice (keine zusätzlichen / Kunde trägt Betrag).
 * Ohne Kundenservice-Recht (z. B. Logistik) wird daraus eine Anfrage an den Kundenservice (`…/partial-delivery/request`).
 */
export default {
    template: `
<sw-modal :title="$tc('ld-ordo.dispatch.partial.title')" variant="default" class="lo-partial-delivery-modal" @modal-close="close">
    <ldd-help-hint :title="$tc('ld-ordo.dispatch.partial.hintTitle')">{{ $tc('ld-ordo.dispatch.partial.hint') }}</ldd-help-hint>
    <sw-skeleton v-if="!view && !loadError" />
    <mt-banner v-else-if="loadError" variant="critical">{{ loadError }}</mt-banner>
    <template v-else>
        <mt-banner v-if="!view.allowed" variant="info">{{ view.reasonIfNot }}</mt-banner>
        <mt-banner v-else-if="!canRelease" variant="info">{{ $tc('ld-ordo.dispatch.partial.requestOnly') }}</mt-banner>

        <fieldset class="lo-partial-delivery-modal__positions">
            <legend>
                {{ $tc('ld-ordo.dispatch.partial.positions') }}
                <sw-help-text :text="$tc('ld-ordo.dispatch.partial.positionsHelp')" />
            </legend>
            <label
                v-for="position in view.positions"
                :key="position.positionId"
                class="lo-partial-delivery-modal__position"
                :class="{ 'is--off': !selectable(position) }"
            >
                <input
                    v-model="selected"
                    type="checkbox"
                    :value="position.positionId"
                    :disabled="!selectable(position)"
                >
                <span class="lo-posnr">{{ position.positionNumber || '–' }}</span>
                <span class="lo-partial-delivery-modal__label">{{ position.label }}</span>
                <ldd-status :state="positionState(position)" :label="positionText(position)" />
            </label>
        </fieldset>

        <mt-textarea
            v-model="reason"
            :label="$tc(canRelease ? 'ld-ordo.dispatch.partial.reason' : 'ld-ordo.dispatch.partial.requestText')"
            :help-text="$tc('ld-ordo.dispatch.partial.reasonHelp')"
            :placeholder="$tc('ld-ordo.dispatch.partial.reasonPlaceholder')"
            required
        />

        <template v-if="canRelease">
            <mt-select
                v-model="costMode"
                :label="$tc('ld-ordo.dispatch.partial.cost')"
                :help-text="$tc('ld-ordo.dispatch.partial.costHelp')"
                :options="costOptions"
            />
            <mt-number-field
                v-if="costMode === 'customer'"
                v-model="costAmount"
                :label="$tc('ld-ordo.dispatch.partial.costAmount')"
                :help-text="$tc('ld-ordo.dispatch.partial.costAmountHelp')"
                :min="0"
                :digits="2"
                number-type="float"
                required
            />
            <p v-if="costMode === 'customer'" class="ldd-muted">{{ $tc('ld-ordo.dispatch.partial.costHint') }}</p>
        </template>

        <p v-if="missing.length" class="lo-partial-delivery-modal__missing ldd-muted">
            {{ $tc('ld-ordo.dispatch.partial.missing', 0, { fields: missing.join(', ') }) }}
        </p>
    </template>

    <template #modal-footer>
        <mt-button variant="secondary" size="small" :disabled="isSaving" @click="close">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="primary" size="small" :disabled="!canSubmit" :is-loading="isSaving" @click="submit">
            {{ $tc(canRelease ? 'ld-ordo.dispatch.partial.submit' : 'ld-ordo.dispatch.partial.requestSubmit') }}
        </mt-button>
    </template>
</sw-modal>`,

    inject: ['acl'],

    mixins: [Mixin.getByName('notification')],

    emits: ['close', 'done', 'released', 'requested'],

    props: {
        ordoOrderId: { type: String, required: true },
        /** Vorauswahl (z. B. aus dem Ausgangskorb) */
        preselect: { type: Array, default: () => [] },
        /** Vorauswahl über Shopware order_line_item.id (Vectura-Ausgangskorb, Vertrag 1.24, 5.15.3) */
        lineItemIds: { type: Array, default: () => [] },
    },

    data() {
        return { view: null, loadError: null, selected: [], reason: '', costMode: 'none', costAmount: null, isSaving: false };
    },

    computed: {
        /** Teillieferung freigeben: Chef, Kundenservice (ld_ordo.service/editor); sonst nur anfragen. Der Server prüft erneut. */
        canRelease() {
            return this.acl.isAdmin() || this.acl.can('ld_ordo.chef') || this.acl.can('ld_ordo.editor') || this.acl.can('ld_ordo.service');
        },
        costOptions() {
            return [
                { value: 'none', label: this.$tc('ld-ordo.dispatch.partial.costNone') },
                { value: 'customer', label: this.$tc('ld-ordo.dispatch.partial.costCustomer') },
            ];
        },
        missing() {
            if (!this.view) {
                return [];
            }
            const fields = [];
            if (!this.selected.length) {
                fields.push(this.$tc('ld-ordo.dispatch.partial.positions'));
            }
            if (!this.reason.trim()) {
                fields.push(this.$tc(this.canRelease ? 'ld-ordo.dispatch.partial.reason' : 'ld-ordo.dispatch.partial.requestText'));
            }
            if (this.canRelease && this.costMode === 'customer' && !(Number(this.costAmount) > 0)) {
                fields.push(this.$tc('ld-ordo.dispatch.partial.costAmount'));
            }
            return fields;
        },
        canSubmit() {
            return !!this.view && !this.isSaving && this.missing.length === 0 && (this.view.allowed || !this.canRelease);
        },
        http() {
            return Shopware.Application.getContainer('init').httpClient;
        },
        headers() {
            return authHeaders();
        },
        base() {
            return `/_action/ld-ordo/order/${this.ordoOrderId}/partial-delivery`;
        },
    },

    created() {
        this.load();
    },

    methods: {
        async load() {
            try {
                const { data } = await this.http.get(this.base, { headers: this.headers });
                this.view = data;
                const byLineItem = this.lineItemIds.map((id) => String(id).toLowerCase());
                const preselect = this.preselect.length ? this.preselect
                    : data.positions.filter((p) => byLineItem.includes(p.orderLineItemId)).map((p) => p.positionId);
                this.selected = (preselect.length ? preselect : data.positions.filter((p) => this.selectable(p)).map((p) => p.positionId))
                    .filter((id) => data.positions.some((p) => p.positionId === id && this.selectable(p)));
            } catch (error) {
                this.loadError = error?.response?.data?.errors?.[0]?.detail || this.$tc('ld-ordo.dispatch.loadError');
            }
        },
        selectable(position) {
            return position.ready && !position.inPartialDelivery;
        },
        positionState(position) {
            if (position.shipped) {
                return 'ok';
            }
            return position.ready ? 'warn' : 'off';
        },
        positionText(position) {
            if (position.shipped) {
                return this.$tc('ld-ordo.dispatch.partial.shipped');
            }
            if (position.inPartialDelivery) {
                return this.$tc('ld-ordo.dispatch.partial.inPartial');
            }
            return position.ready ? this.$tc('ld-ordo.dispatch.partial.ready') : this.$tc('ld-ordo.dispatch.partial.notReady');
        },
        close() {
            if (!this.isSaving) {
                this.$emit('close');
            }
        },
        async submit() {
            if (!this.canSubmit) {
                return;
            }
            this.isSaving = true;
            try {
                if (this.canRelease) {
                    await this.http.post(this.base, {
                        positionIds: this.selected,
                        reason: this.reason.trim(),
                        shippingCost: { mode: this.costMode, amountGross: this.costMode === 'customer' ? Number(this.costAmount) : null },
                    }, { headers: this.headers });
                    this.createNotificationSuccess({ message: this.$tc('ld-ordo.dispatch.partial.done') });
                    this.$emit('released');
                } else {
                    await this.http.post(`${this.base}/request`, { positionIds: this.selected, text: this.reason.trim() }, { headers: this.headers });
                    this.createNotificationSuccess({ message: this.$tc('ld-ordo.dispatch.partial.requested') });
                    this.$emit('requested');
                }
                window.ldAdminWorkspaces?.refresh?.();
                this.$emit('done');
            } catch (error) {
                this.createNotificationError({ message: error?.response?.data?.errors?.[0]?.detail || this.$tc('ld-ordo.dispatch.error') });
            } finally {
                this.isSaving = false;
            }
        },
    },
};
