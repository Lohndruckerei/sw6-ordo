import './lo-order-charges.scss';
import { authHeaders } from '../../../../ld-admin-design/api';
import * as fmt from '../../../../ld-admin-design/format';

const { Mixin } = Shopware;

/** Status der Nachberechnung → Status-Baustein (DESIGN.md 3). */
const STATES = { booked: 'ok', manual: 'warn', failed: 'err' };

/**
 * Nachberechnungen in der Akte (E20, Vertrag 1.26, admin-api.md 5.17.4): Liste und Dialog „Nachberechnen“.
 * Nur von Hand mit Recht ld_ordo.charge, nur nach Absprache mit dem Kunden (Pflicht), Grund Pflicht. Gebucht wird über
 * Pecunia; ohne Pecunia oder bei Fehler entsteht die Aufgabe „Position von Hand ergänzen“. Ist die Rechnung schon da,
 * bietet der Dialog die Übergabe an die Buchhaltung an (Ereignis `handover` mit vorbefülltem Text).
 * Ab 1.53 (5.35.3) auch nur als Dialog, vorbelegt aus einer Abweichung von der Bestellung:
 *   <lo-order-charges dialog-only :ordo-order-id="id" :preset="{ kind: 'deviation', label, lineItemId, deviationId }" @changed="reload" @close="…" />
 */
export default {
    template: `
<div class="lo-order-charges">
    <template v-if="!dialogOnly">
    <h4>
        {{ $tc('ld-ordo.charges.title') }}
        <sw-help-text :text="$tc('ld-ordo.charges.help')" />
    </h4>
    <p v-if="error" class="ldd-muted">{{ error }}</p>
    <ul v-else-if="charges.length" class="lo-order-charges__list">
        <li v-for="charge in charges" :key="charge.id">
            <ldd-status :state="state(charge.status)" :label="$tc('ld-ordo.charges.status.' + charge.status)" />
            <b>{{ charge.label }}</b> · {{ currency(charge.amountNet) }} {{ $tc('ld-ordo.charges.net') }}
            <div class="ldd-muted">
                {{ $tc('ld-ordo.charges.agreed', 0, { how: $tc('ld-ordo.charges.channels.' + (charge.agreement?.channel || 'phone')), user: charge.userName || '–', at: date(charge.createdAt) }) }}
                · {{ charge.reason }}
            </div>
            <div v-if="charge.error" class="ldd-muted">{{ charge.error }}</div>
        </li>
    </ul>
    <p v-else class="ldd-muted">{{ $tc('ld-ordo.charges.empty') }}</p>
    <!-- Welle 1 O12: ohne Recht kein Knopf (statt grau) -->
    <div v-if="canCharge" class="lo-order-panel__actions">
        <span v-tooltip="{ message: tooltip, disabled: !tooltip }">
            <mt-button size="small" variant="secondary" :disabled="!!tooltip" @click="open">
                <mt-icon name="regular-receipt" size="14px" /> {{ $tc('ld-ordo.charges.button') }}
            </mt-button>
        </span>
    </div>
    </template>

    <sw-modal v-if="form" :title="$tc('ld-ordo.charges.button')" @modal-close="close">
        <mt-banner variant="info">{{ $tc('ld-ordo.charges.only') }}</mt-banner>
        <mt-banner v-if="invoiceError" variant="attention" :title="$tc('ld-ordo.charges.invoiceTitle')">
            {{ invoiceError }}
            <mt-button v-if="!dialogOnly" size="small" variant="secondary" @click="handover">{{ $tc('ld-ordo.charges.handover') }}</mt-button>
        </mt-banner>
        <p v-if="preset && preset.deviationId" class="ldd-muted">{{ $tc('ld-ordo.deviation.chargeHint') }}</p>
        <mt-select v-model="form.kind" required :label="$tc('ld-ordo.charges.kind')" :help-text="$tc('ld-ordo.charges.kindHelp')" :options="kindOptions" />
        <mt-text-field v-model="form.label" required :label="$tc('ld-ordo.charges.label')" :help-text="$tc('ld-ordo.charges.labelHelp')" />
        <div class="lo-order-charges__row">
            <mt-number-field
                v-model="form.minutes"
                :label="$tc('ld-ordo.charges.minutes')"
                :help-text="$tc('ld-ordo.charges.minutesHelp', 0, { rate: currency(rate) })"
                :min="0"
                number-type="int"
                @update:model-value="onMinutes"
            />
            <mt-number-field
                v-model="form.amountNet"
                required
                :label="$tc('ld-ordo.charges.amount')"
                :help-text="$tc('ld-ordo.charges.amountHelp', 0, { max: currency(maxNet) })"
                :min="0"
                :digits="2"
                number-type="float"
            />
        </div>
        <mt-select v-model="form.agreementChannel" required :label="$tc('ld-ordo.charges.agreement')" :help-text="$tc('ld-ordo.charges.agreementHelp')" :options="channelOptions" />
        <mt-text-field v-model="form.agreementNote" :label="$tc('ld-ordo.charges.agreementNote')" :help-text="$tc('ld-ordo.charges.agreementNoteHelp')" />
        <mt-textarea v-model="form.reason" required :label="$tc('ld-ordo.charges.reason')" :help-text="$tc('ld-ordo.charges.reasonHelp')" />
        <p v-if="!pecunia" class="ldd-muted">{{ $tc('ld-ordo.charges.withoutPecunia') }}</p>
        <template #modal-footer>
            <mt-button size="small" variant="secondary" :disabled="saving" @click="close">{{ $tc('global.default.cancel') }}</mt-button>
            <mt-button size="small" variant="primary" :disabled="!valid || saving" :is-loading="saving" @click="save">{{ $tc('ld-ordo.charges.save') }}</mt-button>
        </template>
    </sw-modal>
</div>`,

    inject: ['acl'],

    mixins: [Mixin.getByName('notification')],

    emits: ['changed', 'handover', 'close'],

    props: {
        ordoOrderId: { type: String, required: true },
        /** 1.53: nur der Dialog, sofort offen; `close` nach Abbrechen bzw. Speichern */
        dialogOnly: { type: Boolean, required: false, default: false },
        /** 1.53: Vorbelegung { kind, label, lineItemId, deviationId } (Abweichung von der Bestellung) */
        preset: { type: Object, required: false, default: null },
    },

    data() {
        return { charges: [], invoiceExists: false, rate: 60, maxNet: 500, pecunia: false, error: null, form: null, saving: false, invoiceError: null, handoverTopic: 'other' };
    },

    computed: {
        canCharge() {
            return this.acl.isAdmin() || this.acl.can('ld_ordo.charge');
        },
        tooltip() {
            if (!this.canCharge) {
                return this.$tc('ld-ordo.charges.right');
            }

            return this.invoiceExists ? this.$tc('ld-ordo.charges.invoiceExists') : null;
        },
        kindOptions() {
            const kinds = this.preset?.kind === 'deviation' ? ['deviation', 'data_service', 'other'] : ['data_service', 'other'];

            return kinds.map((value) => ({ value, label: this.$tc(`ld-ordo.charges.kinds.${value}`) }));
        },
        channelOptions() {
            return ['phone', 'mail', 'in_person'].map((value) => ({ value, label: this.$tc(`ld-ordo.charges.channels.${value}`) }));
        },
        valid() {
            const f = this.form;

            return !!f && !!f.kind && !!(f.label || '').trim() && Number(f.amountNet) > 0 && Number(f.amountNet) <= this.maxNet
                && !!f.agreementChannel && !!(f.reason || '').trim();
        },
        http() {
            return Shopware.Application.getContainer('init').httpClient;
        },
        headers() {
            return authHeaders();
        },
    },

    watch: {
        ordoOrderId() {
            this.load();
        },
    },

    created() {
        this.load();
        if (this.dialogOnly) {
            this.open();
        }
    },

    methods: {
        load() {
            this.http.get(`/_action/ld-ordo/order/${this.ordoOrderId}/charges`, { headers: this.headers })
                .then(({ data }) => {
                    Object.assign(this, { charges: data.charges || [], invoiceExists: !!data.invoiceExists, rate: data.rate, maxNet: data.maxNet, pecunia: !!data.pecunia });
                    this.error = null;
                })
                .catch((error) => { this.error = this.errorText(error); });
        },
        open() {
            this.invoiceError = null;
            this.form = {
                kind: this.preset?.kind || 'data_service', label: this.preset?.label || this.$tc('ld-ordo.charges.labelDefault'), minutes: null, amountNet: null,
                agreementChannel: null, agreementNote: '', reason: '',
            };
        },
        close() {
            if (!this.saving) {
                this.form = null;
                if (this.dialogOnly) {
                    this.$emit('close');
                }
            }
        },
        onMinutes(value) {
            const minutes = Number(value || 0);
            if (minutes > 0 && this.rate > 0) {
                this.form.amountNet = Math.ceil((minutes / 60) * this.rate * 2) / 2;
            }
        },
        async save() {
            this.saving = true;
            this.invoiceError = null;
            const f = this.form;
            try {
                await this.http.post(`/_action/ld-ordo/order/${this.ordoOrderId}/charge`, {
                    kind: f.kind, label: f.label.trim(), minutes: f.minutes || null, amountNet: f.amountNet, reason: f.reason.trim(),
                    agreement: { channel: f.agreementChannel, note: f.agreementNote || null },
                    // 1.53 (5.35.3): Position und Abweichung, damit Ordo die Abweichung nach dem Buchen auf „Nachberechnet“ setzt
                    ...(this.preset?.lineItemId ? { lineItemId: this.preset.lineItemId } : {}),
                    ...(this.preset?.deviationId ? { deviationId: this.preset.deviationId } : {}),
                }, { headers: this.headers });
                this.createNotificationSuccess({ message: this.$tc('ld-ordo.charges.saved') });
                this.form = null;
                this.load();
                this.$emit('changed');
                if (this.dialogOnly) {
                    this.$emit('close');
                }
            } catch (error) {
                const code = error?.response?.data?.errors?.[0]?.code;
                if (['LD_ORDO__INVOICE_EXISTS', 'LD_ORDO__ALREADY_PAID'].includes(code)) {
                    this.invoiceError = this.errorText(error);
                    this.handoverTopic = code === 'LD_ORDO__ALREADY_PAID' ? 'payment' : 'other';
                } else {
                    this.createNotificationError({ message: this.errorText(error) });
                }
            } finally {
                this.saving = false;
            }
        },
        handover() {
            const f = this.form;
            this.$emit('handover', this.$tc('ld-ordo.charges.handoverText', 0, { label: f.label, amount: this.currency(f.amountNet), reason: f.reason }), this.handoverTopic);
            this.form = null;
        },
        state(status) {
            return STATES[status] || 'off';
        },
        currency(value) {
            return fmt.formatMoney(Number(value || 0));
        },
        date(value) {
            return value ? fmt.formatDate(value) : '–';
        },
        errorText(error) {
            if (error?.response?.status === 403) {
                return this.$tc('sw-privileges.tooltip.warning');
            }

            return error?.response?.data?.errors?.[0]?.detail || this.$tc('ld-ordo.dispatch.error');
        },
    },
};
