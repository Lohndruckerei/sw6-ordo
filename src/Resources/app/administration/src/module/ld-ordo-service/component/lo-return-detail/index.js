import '../../page/lo-service-page.scss';
import api, { day } from '../../service-api';
import { apiErrorText } from '../../../../ld-admin-design/api';
import * as fmt from '../../../../ld-admin-design/format';
import { decidePayload, needsConfirmation, nothingLeft, showWarning, suggestedQuantities } from './double-settlement';

/** Status der Retoure → Status-Baustein (DESIGN.md 3). */
export const RETURN_STATES = { requested: 'warn', approved: 'ok', label_sent: 'ok', received: 'warn', decided: 'warn', resolved: 'ok', rejected: 'off', cancelled: 'off' };

/**
 * Retoure ansehen und weiterschalten (E14, Vertrag 1.26, 5.17.5): Positionen, Rücksendeschein, Eingang, Entscheidung,
 * Erstattung, Verlauf. Aktionen je Status: annehmen (Schein über Vectura, von Hand, ohne), Schein hochladen, Eingang
 * erfassen, entscheiden (Recht ld_ordo.complaint_decide), Erstattung anstoßen, abschließen, ablehnen, abbrechen.
 */
export default {
    template: `
<sw-modal :title="title" variant="large" @modal-close="$emit('close')">
    <sw-skeleton v-if="!item" />
    <template v-else>
        <dl class="lo-service-page__facts">
            <dt>{{ $tc('ld-ordo-service.returns.colState') }}</dt>
            <dd><ldd-status :state="state(item.state)" :label="$tc('ld-ordo-service.returns.states.' + item.state)" /></dd>
            <dt>{{ $tc('ld-ordo-service.returns.colOrder') }}</dt>
            <dd>{{ item.orderNumber || '–' }} · {{ item.customerName || '–' }}</dd>
            <dt>{{ $tc('ld-ordo-service.returns.reason') }}</dt>
            <dd>{{ $tc('ld-ordo-service.returns.reasons.' + item.reason) }}{{ item.note ? ' – ' + item.note : '' }}</dd>
            <template v-if="item.label">
                <dt>{{ $tc('ld-ordo-service.returns.label') }}</dt>
                <dd>{{ [item.label.carrier, item.label.trackingCode].filter(Boolean).join(' ') || '–' }} · {{ $tc(item.label.manual ? 'ld-ordo-service.returns.labelManual' : 'ld-ordo-service.returns.labelAuto') }}</dd>
            </template>
            <template v-if="item.receipt">
                <dt>{{ $tc('ld-ordo-service.returns.receipt') }}</dt>
                <dd>{{ day(item.receipt.receivedAt) }} · {{ $tc('ld-ordo-service.returns.conditions.' + item.receipt.condition) }}{{ item.receipt.note ? ' – ' + item.receipt.note : '' }}</dd>
            </template>
            <template v-if="item.resolution">
                <dt>{{ $tc('ld-ordo-service.returns.resolution') }}</dt>
                <dd>{{ $tc('ld-ordo-service.returns.resolutions.' + item.resolution) }}{{ amountText }}</dd>
            </template>
            <template v-if="item.customerNote">
                <dt>{{ $tc('ld-ordo-service.returns.customerNote') }}</dt>
                <dd>{{ item.customerNote }}</dd>
            </template>
            <template v-if="item.settlement">
                <dt>{{ $tc('ld-ordo-service.returns.settlement') }}</dt>
                <dd>{{ item.settlement.documentNumber || '–' }} · {{ currency(item.settlement.amountGross) }} · {{ item.settlement.refundState }}</dd>
            </template>
        </dl>
        <mt-banner v-if="item.customHint" variant="attention">{{ item.customHint }}</mt-banner>
        <ul class="lo-service-page__history">
            <li v-for="p in item.positions" :key="p.orderLineItemId">{{ p.positionNumber ? p.positionNumber + ' · ' : '' }}{{ p.label }} × {{ p.quantity }}</li>
        </ul>

        <div v-if="action" class="lo-service-page__form lo-return-detail__action">
            <h4>{{ $tc('ld-ordo-service.returns.actions.' + action) }}</h4>
            <template v-if="action === 'approve'">
                <mt-select v-model="form.label" required :label="$tc('ld-ordo-service.returns.labelMode')" :help-text="$tc('ld-ordo-service.returns.labelModeHelp')" :options="labelOptions" />
            </template>
            <template v-if="action === 'upload'">
                <input type="file" accept="application/pdf,image/png" :aria-label="$tc('ld-ordo-service.returns.file')" @change="onFile">
                <mt-text-field v-model="form.carrier" :label="$tc('ld-ordo-service.returns.carrier')" :help-text="$tc('ld-ordo-service.returns.carrierHelp')" />
                <mt-text-field v-model="form.trackingCode" :label="$tc('ld-ordo-service.returns.tracking')" :help-text="$tc('ld-ordo-service.returns.trackingHelp')" />
            </template>
            <template v-if="action === 'received'">
                <mt-select v-model="form.condition" required :label="$tc('ld-ordo-service.returns.condition')" :help-text="$tc('ld-ordo-service.returns.conditionHelp')" :options="conditionOptions" />
            </template>
            <template v-if="action === 'decide'">
                <mt-select v-model="form.resolution" required :label="$tc('ld-ordo-service.returns.resolution')" :help-text="$tc('ld-ordo-service.returns.resolutionHelp')" :options="resolutionOptions" />
                <div v-if="form.resolution === 'refund_partial'" class="lo-service-page__row">
                    <mt-number-field v-model="form.amountNet" :label="$tc('ld-ordo-service.returns.amountNet')" :help-text="$tc('ld-ordo-service.returns.amountNetHelp')" :min="0" :digits="2" number-type="float" />
                    <mt-number-field v-model="form.percent" :label="$tc('ld-ordo-service.returns.percent')" :help-text="$tc('ld-ordo-service.returns.percentHelp')" :min="0" :max="99" number-type="float" />
                </div>
                <mt-textarea
                    v-if="form.resolution === 'none'"
                    v-model="form.customerNote"
                    :label="$tc('ld-ordo-service.returns.customerNote')"
                    :help-text="$tc('ld-ordo-service.returns.customerNoteHelp')"
                    :max-length="1000"
                />
                <template v-if="doubleWarning">
                    <mt-banner variant="attention" :title="$tc('ld-ordo-service.returns.double.title')">
                        {{ $tc('ld-ordo-service.returns.double.text') }}
                        <ul>
                            <li v-for="c in item.replacementConflicts" :key="c.orderLineItemId">
                                {{ c.positionNumber ? c.positionNumber + ' · ' : '' }}{{ c.label }}: {{ $tc('ld-ordo-service.returns.double.line', 0, { replaced: c.replaced, returned: c.returned, sources: c.sources.join(', ') }) }}
                            </li>
                        </ul>
                    </mt-banner>
                    <div class="lo-service-page__row">
                        <mt-number-field
                            v-for="c in item.replacementConflicts"
                            :key="c.orderLineItemId"
                            v-model="form.quantities[c.orderLineItemId]"
                            :label="$tc('ld-ordo-service.returns.double.quantity', 0, { label: c.label })"
                            :help-text="$tc('ld-ordo-service.returns.double.quantityHelp', 0, { suggested: c.suggested })"
                            :min="0"
                            :max="c.returned"
                            number-type="int"
                        />
                    </div>
                    <mt-banner v-if="doubleNothingLeft" variant="info">{{ $tc('ld-ordo-service.returns.double.nothingLeft') }}</mt-banner>
                    <mt-checkbox
                        v-if="doubleConfirm"
                        v-model:checked="form.confirmDouble"
                        :label="$tc('ld-ordo-service.returns.double.confirm')"
                        :help-text="$tc('ld-ordo-service.returns.double.confirmHelp')"
                    />
                </template>
            </template>
            <mt-textarea
                v-model="form.note"
                :required="noteRequired"
                :label="$tc(noteRequired ? 'ld-ordo-service.returns.reasonText' : 'ld-ordo-service.returns.note')"
                :help-text="$tc('ld-ordo-service.returns.noteHelp')"
            />
            <div class="lo-order-panel__actions">
                <mt-button size="small" variant="secondary" :disabled="saving" @click="action = null">{{ $tc('global.default.cancel') }}</mt-button>
                <mt-button size="small" :variant="['rejected', 'cancelled'].includes(action) ? 'critical' : 'primary'" :disabled="!formValid || saving" :is-loading="saving" @click="submit">
                    {{ $tc('ld-ordo-service.returns.actions.' + action) }}
                </mt-button>
            </div>
        </div>

        <h4>{{ $tc('ld-ordo-service.inquiries.history') }}</h4>
        <ul class="lo-service-page__history">
            <li v-for="(entry, index) in item.history" :key="index"><span class="ldd-muted">{{ day(entry.at) }}{{ entry.by ? ' · ' + entry.by : '' }}</span> {{ entry.message }}</li>
        </ul>
    </template>
    <template #modal-footer>
        <template v-if="item && !action">
            <lo-contact-buttons v-if="hasContactButtons" context="return" :context-id="item.id" />
            <mt-button v-for="a in actions" :key="a" size="small" :variant="['rejected', 'cancelled'].includes(a) ? 'secondary' : 'primary'" :disabled="!allowed(a)" @click="start(a)">
                {{ $tc('ld-ordo-service.returns.actions.' + a) }}
            </mt-button>
        </template>
        <mt-button size="small" variant="secondary" @click="$emit('close')">{{ $tc('global.default.close') }}</mt-button>
    </template>
</sw-modal>`,

    inject: ['acl'],

    mixins: [Shopware.Mixin.getByName('notification')],

    emits: ['close', 'changed'],

    props: {
        returnId: { type: String, required: true },
    },

    data() {
        return { item: null, action: null, form: {}, file: null, saving: false };
    },

    computed: {
        title() {
            return this.item ? `${this.$tc('ld-ordo-service.returns.one')} ${this.item.number}` : this.$tc('ld-ordo-service.returns.one');
        },
        hasContactButtons() {
            return Shopware.Component.getComponentRegistry().has('lo-contact-buttons');
        },
        actions() {
            return {
                requested: ['approve', 'rejected', 'cancelled'],
                approved: ['upload', 'received', 'cancelled'],
                label_sent: ['received', 'cancelled'],
                received: ['decide'],
                decided: ['settle', 'resolved'],
            }[this.item?.state] || [];
        },
        labelOptions() {
            return ['auto', 'manual', 'none'].map((value) => ({ value, label: this.$tc(`ld-ordo-service.returns.labelModes.${value}`) }));
        },
        conditionOptions() {
            return ['ok', 'damaged', 'incomplete'].map((value) => ({ value, label: this.$tc(`ld-ordo-service.returns.conditions.${value}`) }));
        },
        resolutionOptions() {
            return ['refund_full', 'refund_partial', 'replacement', 'none'].map((value) => ({ value, label: this.$tc(`ld-ordo-service.returns.resolutions.${value}`) }));
        },
        noteRequired() {
            return ['rejected', 'cancelled', 'decide', 'resolved'].includes(this.action);
        },
        formValid() {
            const f = this.form;
            const note = (f.note || '').trim();
            switch (this.action) {
                case 'approve': return !!f.label;
                case 'upload': return !!this.file;
                case 'received': return !!f.condition;
                case 'decide':
                    return !!f.resolution && !!note && (f.resolution !== 'refund_partial' || (Number(f.amountNet) > 0) !== (Number(f.percent) > 0))
                        && !this.doubleNothingLeft && (!this.doubleConfirm || f.confirmDouble === true)
                        // W-35: Begründung für den Kunden höchstens 1000 Zeichen (Server lehnt mehr ab, statt zu kürzen)
                        && (f.resolution !== 'none' || (f.customerNote || '').trim().length <= 1000);
                default: return !this.noteRequired || !!note;
            }
        },
        doubleWarning() {
            return this.action === 'decide' && showWarning(this.form.resolution, this.item?.replacementConflicts);
        },
        doubleConfirm() {
            return this.doubleWarning && needsConfirmation(this.form.resolution, this.item.replacementConflicts, this.form.quantities);
        },
        doubleNothingLeft() {
            return this.doubleWarning && nothingLeft(this.item.positions, this.item.replacementConflicts, this.form.quantities);
        },
        amountText() {
            const a = this.item?.amount;
            if (!a) {
                return '';
            }

            return a.percent ? ` (${a.percent} %)` : ` (${this.currency(a.net)} ${this.$tc('ld-ordo.charges.net')})`;
        },
    },

    created() {
        this.load();
    },

    methods: {
        day(value) {
            return day(value);
        },
        currency(value) {
            return value === null || value === undefined ? '–' : fmt.formatMoney(Number(value));
        },
        state(value) {
            return RETURN_STATES[value] || 'off';
        },
        allowed(action) {
            if (action === 'settle') {
                return this.item.pecunia && this.acl.can('ld_ordo.complaint_decide');
            }
            if (action === 'decide') {
                return this.acl.can('ld_ordo.complaint_decide');
            }

            return this.acl.can('ld_ordo.complaint');
        },
        async load() {
            try {
                this.item = await api.returnDetail(this.returnId);
            } catch (error) {
                this.createNotificationError({ message: apiErrorText(error, this.$tc('ld-ordo-service.returns.loadError')) });
                this.$emit('close');
            }
        },
        start(action) {
            if (action === 'settle') {
                this.run(() => api.returnAction(this.item.id, 'settle'));

                return;
            }
            this.action = action;
            this.file = null;
            this.form = { label: this.item.vectura ? 'auto' : 'manual', condition: 'ok', resolution: null, amountNet: null, percent: null, note: '', customerNote: '', carrier: '', trackingCode: '', quantities: suggestedQuantities(this.item.replacementConflicts), confirmDouble: false };
        },
        onFile(event) {
            this.file = event.target.files?.[0] || null;
        },
        submit() {
            const f = this.form;
            const id = this.item.id;
            const calls = {
                approve: () => api.returnAction(id, 'approve', { label: f.label, note: f.note || null }),
                upload: () => {
                    const form = new FormData();
                    form.append('file', this.file);
                    form.append('carrier', f.carrier || '');
                    form.append('trackingCode', f.trackingCode || '');

                    return api.returnLabelUpload(id, form);
                },
                received: () => api.returnAction(id, 'received', { condition: f.condition, note: f.note || null }),
                decide: () => api.returnAction(id, 'decide', {
                    resolution: f.resolution, amountNet: f.amountNet || null, percent: f.percent || null, note: f.note,
                    customerNote: f.resolution === 'none' ? (f.customerNote || '').trim() || null : null,
                    ...decidePayload(f.resolution, this.item.replacementConflicts, f.quantities, f.confirmDouble),
                }),
                rejected: () => api.returnAction(id, 'state', { state: 'rejected', reason: f.note }),
                cancelled: () => api.returnAction(id, 'state', { state: 'cancelled', reason: f.note }),
                resolved: () => api.returnAction(id, 'state', { state: 'resolved', reason: f.note }),
            };
            this.run(calls[this.action]);
        },
        async run(call) {
            this.saving = true;
            try {
                this.item = await call();
                this.action = null;
                this.$emit('changed');
            } catch (error) {
                this.createNotificationError({ message: apiErrorText(error, this.$tc('ld-ordo-service.returns.saveError')) });
            } finally {
                this.saving = false;
            }
        },
    },
};
