import { DATE_INPUT_FORMAT, PROBLEM_TYPES, RESOLUTIONS, SUPPLIER_RESULTS, dateOnly, errorText, formatDate, keyLabel, localDay, parseDateInput, loadOffDays, replacementDueSuggestion, runAction } from '../lo-complaint-file/complaint';
import { refreshWorkspaces } from '../../page/lo-workspace/nav';

const { Mixin } = Shopware;
const { Criteria } = Shopware.Data;

/** Pflichtangaben je Aktion (Vertrag 5.7.12); `reason` Pflicht bei resume, resolve, reopen und decide. */
const REASON_REQUIRED = ['resume', 'resolve', 'reopen', 'decide'];

/**
 * Eine Aktion an einer Reklamation bestätigen (5.7.2/5.7.12): Mängelrüge, Antwort des Lieferanten, Prüfung, Rückfrage,
 * Weiter ohne Antwort, Entscheidung, Neuproduktion, Regulierung, Abschließen, Wieder öffnen, Angaben ändern.
 * Jeder Wechsel landet mit Grund in der Historie und im Protokoll der Akte (macht der Server).
 */
export default {
    template: `
<sw-modal :title="$tc('ld-ordo.complaint.actions.' + action + '.title')" variant="default" @modal-close="$emit('close')">
    <p class="lo-complaint-action__intro">{{ $tc('ld-ordo.complaint.actions.' + action + '.text', 0, { number: complaint.number }) }}</p>

    <template v-if="action === 'notify_supplier' || action === 'supplier_decision'">
        <mt-select
            v-model="form.supplierId"
            :label="$tc('ld-ordo.complaint.fields.supplier')"
            :help-text="$tc('ld-ordo.complaint.fields.supplierHelp')"
            :options="supplierOptions"
            required
        />
    </template>

    <template v-if="action === 'notify_supplier'">
        <mt-select
            v-model="form.mode"
            :label="$tc('ld-ordo.complaint.fields.mode')"
            :help-text="$tc('ld-ordo.complaint.fields.modeHelp')"
            :options="modeOptions"
            required
        />
        <mt-textarea
            v-model="form.note"
            :label="$tc('ld-ordo.complaint.fields.note')"
            :help-text="$tc('ld-ordo.complaint.fields.noteHelp')"
            :placeholder="$tc('ld-ordo.complaint.fields.notePlaceholder')"
        />
    </template>

    <template v-if="action === 'supplier_decision'">
        <mt-select
            v-model="form.result"
            :label="$tc('ld-ordo.complaint.fields.supplierResult')"
            :help-text="$tc('ld-ordo.complaint.fields.supplierResultHelp')"
            :options="resultOptions"
            required
        />
        <mt-textarea
            v-model="form.text"
            :label="$tc('ld-ordo.complaint.fields.supplierText')"
            :help-text="$tc('ld-ordo.complaint.fields.supplierTextHelp')"
            :placeholder="$tc('ld-ordo.complaint.fields.supplierTextPlaceholder')"
            required
        />
        <mt-text-field
            v-model="form.supplierReference"
            :label="$tc('ld-ordo.complaint.fields.supplierReference')"
            :help-text="$tc('ld-ordo.complaint.fields.supplierReferenceHelp')"
            :placeholder="$tc('ld-ordo.complaint.fields.supplierReferencePlaceholder')"
        />
    </template>

    <template v-if="action === 'request_info'">
        <mt-textarea
            v-model="form.message"
            :label="$tc('ld-ordo.complaint.fields.messageToCustomer')"
            :help-text="$tc('ld-ordo.complaint.fields.requestInfoHelp')"
            :placeholder="$tc('ld-ordo.complaint.fields.requestInfoPlaceholder')"
            required
        />
    </template>

    <template v-if="action === 'decide'">
        <mt-select
            v-model="form.resolution"
            :label="$tc('ld-ordo.complaint.fields.resolution')"
            :help-text="$tc('ld-ordo.complaint.fields.resolutionHelp')"
            :options="resolutionOptions"
            required
        />
        <template v-if="form.resolution === 'price_reduction'">
            <mt-select
                v-model="form.amountKind"
                :label="$tc('ld-ordo.complaint.fields.amountKind')"
                :help-text="$tc('ld-ordo.complaint.fields.amountKindHelp')"
                :options="amountKindOptions"
            />
            <mt-number-field
                v-if="form.amountKind !== 'percent'"
                v-model="form.amount"
                :label="$tc('ld-ordo.complaint.fields.amount')"
                :help-text="$tc('ld-ordo.complaint.fields.amountHelp')"
                :min="0"
                :digits="2"
                number-type="float"
            />
            <mt-number-field
                v-else
                v-model="form.percent"
                :label="$tc('ld-ordo.complaint.fields.percent')"
                :help-text="$tc('ld-ordo.complaint.fields.percentHelp')"
                :min="0"
                :max="100"
                :digits="2"
                number-type="float"
            />
        </template>
        <template v-if="form.resolution === 'reproduction'">
            <mt-switch
                v-model="form.startReplacement"
                :label="$tc('ld-ordo.complaint.fields.startReplacement')"
                :help-text="$tc('ld-ordo.complaint.fields.startReplacementHelp')"
            />
            <mt-datepicker
                v-if="form.startReplacement"
                v-model="form.dueDate"
                date-type="date"
                :format="dateInputFormat"
                :placeholder="$tc('ld-ordo.complaint.datePlaceholder')"
                :label="$tc('ld-ordo.complaint.fields.dueDate')"
                :help-text="$tc('ld-ordo.complaint.fields.dueDateHelp')"
                :required="dueRequired"
                :hint="dueHint"
            />
        </template>
        <mt-textarea
            v-model="form.messageToCustomer"
            :label="$tc('ld-ordo.complaint.fields.decisionMessage')"
            :help-text="$tc('ld-ordo.complaint.fields.decisionMessageHelp')"
            :placeholder="$tc('ld-ordo.complaint.fields.decisionMessagePlaceholder')"
        />
    </template>

    <template v-if="action === 'update'">
        <mt-select
            v-model="form.problemType"
            :label="$tc('ld-ordo.complaint.fields.problemType')"
            :help-text="$tc('ld-ordo.complaint.fields.problemTypeHelp')"
            :options="problemOptions"
        />
        <mt-datepicker
            v-model="form.receivedAt"
            date-type="date"
            :format="dateInputFormat"
            :placeholder="$tc('ld-ordo.complaint.datePlaceholder')"
            :label="$tc('ld-ordo.complaint.fields.receivedAt')"
            :help-text="$tc('ld-ordo.complaint.fields.receivedAtHelp')"
        />
        <mt-textarea
            v-model="form.description"
            :label="$tc('ld-ordo.complaint.fields.description')"
            :help-text="$tc('ld-ordo.complaint.fields.descriptionHelp')"
        />
        <mt-switch
            v-model="form.visibleToCustomer"
            :label="$tc('ld-ordo.complaint.fields.visibleToCustomer')"
            :help-text="$tc('ld-ordo.complaint.fields.visibleToCustomerHelp')"
        />
    </template>

    <mt-textarea
        v-if="action !== 'request_info' && action !== 'supplier_decision' && action !== 'notify_supplier'"
        v-model="form.reason"
        :label="$tc(reasonRequired ? 'ld-ordo.complaint.fields.reasonRequired' : 'ld-ordo.complaint.fields.reason')"
        :help-text="$tc('ld-ordo.complaint.actions.' + action + '.reasonHelp')"
        :placeholder="$tc('ld-ordo.complaint.actions.' + action + '.reasonPlaceholder')"
        :required="reasonRequired"
        :hint="reasonRequired ? $tc('ld-ordo.complaint.missing.reasonHint') : null"
    />

    <template #modal-footer>
        <span v-if="missingText" class="lo-complaint-action__missing" role="status">{{ missingText }}</span>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button
            :variant="critical ? 'critical' : 'primary'"
            size="small"
            :disabled="!canSubmit"
            :title="missingText || undefined"
            :is-loading="isSaving"
            @click="submit"
        >
            {{ $tc('ld-ordo.complaint.actions.' + action + '.submit') }}
        </mt-button>
    </template>
</sw-modal>`,

    inject: ['repositoryFactory'],

    mixins: [Mixin.getByName('notification')],

    emits: ['close', 'done'],

    props: {
        complaint: { type: Object, required: true },
        action: { type: String, required: true },
        /** Lieferanten der Reklamation: [{id, name, notice}] (notice aus supplierNotices). */
        suppliers: { type: Array, default: () => [] },
    },

    data() {
        const complaint = this.complaint;
        return {
            isSaving: false,
            /** Vorschlag für den Ersatz-Termin (replacementDueSuggestion), nur bei decide. */
            dueInfo: null,
            form: {
                supplierId: null,
                mode: 'send',
                note: '',
                result: null,
                text: '',
                supplierReference: '',
                message: '',
                resolution: null,
                amountKind: 'net',
                amount: null,
                percent: null,
                startReplacement: true,
                dueDate: null,
                messageToCustomer: '',
                problemType: complaint.problemType,
                receivedAt: complaint.receivedAt,
                description: complaint.description || '',
                visibleToCustomer: !!complaint.visibleToCustomer,
                reason: '',
            },
        };
    },

    computed: {
        dateInputFormat() {
            return DATE_INPUT_FORMAT;
        },
        /** Prüfung ohne Mängelrüge (submitted mit Lieferanten-Position): Grund Pflicht (5.7.2). */
        reasonRequired() {
            if (this.action === 'review') {
                return this.complaint.state === 'submitted' && this.suppliers.length > 0;
            }
            return REASON_REQUIRED.includes(this.action);
        },
        critical() {
            return this.action === 'resolve' || (this.action === 'decide' && this.form.resolution === 'rejected');
        },
        supplierOptions() {
            const open = this.action === 'notify_supplier'
                ? this.suppliers.filter((supplier) => !supplier.notice?.sentAt)
                : this.suppliers.filter((supplier) => supplier.notice?.sentAt && !supplier.notice?.decidedAt);
            return open.map((supplier) => ({ value: supplier.id, label: supplier.name }));
        },
        modeOptions() {
            return ['send', 'manual'].map((value) => ({ value, label: this.$tc(`ld-ordo.complaint.modes.${value}`) }));
        },
        resultOptions() {
            return SUPPLIER_RESULTS.map((value) => ({ value, label: keyLabel(this, 'supplierResults', value) }));
        },
        resolutionOptions() {
            return RESOLUTIONS.map((value) => ({ value, label: keyLabel(this, 'resolutions', value) }));
        },
        problemOptions() {
            return PROBLEM_TYPES.map((value) => ({ value, label: keyLabel(this, 'problemTypes', value) }));
        },
        amountKindOptions() {
            return ['net', 'gross', 'percent'].map((value) => ({ value, label: this.$tc(`ld-ordo.complaint.amountKinds.${value}`) }));
        },
        /**
         * Was zum Speichern noch fehlt (Schlüssel unter ld-ordo.complaint.missing). Der Knopf bleibt gesperrt, solange die
         * Liste nicht leer ist, und der Dialog sagt, warum.
         */
        missing() {
            const form = this.form;
            const missing = [];
            switch (this.action) {
                case 'notify_supplier':
                    if (!form.supplierId) {
                        missing.push('supplier');
                    }
                    if (!form.mode) {
                        missing.push('mode');
                    }
                    break;
                case 'supplier_decision':
                    if (!form.supplierId) {
                        missing.push('supplier');
                    }
                    if (!form.result) {
                        missing.push('result');
                    }
                    if (!form.text.trim()) {
                        missing.push('answer');
                    }
                    break;
                case 'request_info':
                    if (!form.message.trim()) {
                        missing.push('message');
                    }
                    break;
                case 'decide':
                    if (!form.resolution) {
                        missing.push('resolution');
                    } else if (form.resolution === 'price_reduction') {
                        if (form.amountKind === 'percent' ? !(form.percent > 0) : !(form.amount > 0)) {
                            missing.push(form.amountKind === 'percent' ? 'percent' : 'amount');
                        }
                    }
                    break;
                default:
                    break;
            }
            if (this.dueRequired && !dateOnly(form.dueDate)) {
                missing.push('dueDate');
            }
            if (this.reasonRequired && !form.reason.trim()) {
                missing.push('reason');
            }
            return missing;
        },
        /** Originaltermin vorbei: ohne neuen Termin wäre der Ersatzjob in Opus sofort überfällig. */
        dueRequired() {
            return this.action === 'decide' && this.form.resolution === 'reproduction' && this.form.startReplacement && !!this.dueInfo?.past;
        },
        dueHint() {
            const info = this.dueInfo;
            if (!info) {
                return null;
            }
            const values = { original: formatDate(info.originalDue), days: info.runtime };
            const suggested = this.$tc('ld-ordo.complaint.fields.dueDateSuggested', 0, values);
            return info.past ? `${this.$tc('ld-ordo.complaint.fields.dueDatePast', 0, values)} ${suggested}` : suggested;
        },
        missingText() {
            if (!this.missing.length) {
                return '';
            }
            const items = this.missing.map((key) => this.$tc(`ld-ordo.complaint.missing.${key}`)).join(', ');
            return this.$tc('ld-ordo.complaint.missing.text', 0, { items });
        },
        canSubmit() {
            return !this.isSaving && !this.missing.length;
        },
    },

    created() {
        if (this.action === 'decide') {
            this.loadDueInfo();
        }
        if (this.supplierOptions.length === 1) {
            this.form.supplierId = this.supplierOptions[0].value;
        }
    },

    methods: {
        /**
         * Originaltermin und Bestelldatum der reklamierten Positionen (wie Opus: `ldDeliveryDate` der Position, sonst
         * `ld_delivery_date` der Bestellung) und daraus den Ersatz-Termin vorbelegen.
         */
        async loadDueInfo() {
            const ids = (this.complaint.positions || []).map((position) => position.positionId).filter(Boolean);
            if (!ids.length) {
                return;
            }
            const criteria = new Criteria(1, ids.length);
            criteria.setIds(ids);
            criteria.addAssociation('orderLineItem');
            criteria.addAssociation('ordoOrder.order');
            try {
                const positions = await this.repositoryFactory.create('ld_ordo_position').search(criteria);
                const sources = Array.from(positions).map((position) => {
                    const order = position.ordoOrder?.order;
                    return {
                        due: localDay(position.orderLineItem?.payload?.ldDeliveryDate) || localDay(order?.customFields?.ld_delivery_date),
                        ordered: localDay(order?.orderDateTime || order?.orderDate),
                    };
                });
                this.dueInfo = replacementDueSuggestion(sources, new Date(), await loadOffDays('production'));
            } catch {
                this.dueInfo = null;
            }
            if (this.dueInfo && !this.form.dueDate) {
                this.form.dueDate = parseDateInput(this.dueInfo.date);
            }
        },

        payload() {
            const form = this.form;
            const reason = form.reason.trim() || undefined;
            switch (this.action) {
                case 'notify_supplier':
                    return { supplierId: form.supplierId, mode: form.mode, note: form.note.trim() || undefined };
                case 'supplier_decision':
                    return {
                        supplierId: form.supplierId,
                        result: form.result,
                        text: form.text.trim(),
                        supplierReference: form.supplierReference.trim() || undefined,
                    };
                case 'request_info':
                    return { message: form.message.trim() };
                case 'decide': {
                    const payload = { resolution: form.resolution, reason, messageToCustomer: form.messageToCustomer.trim() || undefined };
                    if (form.resolution === 'price_reduction') {
                        if (form.amountKind === 'percent') {
                            payload.percent = form.percent;
                        } else {
                            payload[form.amountKind === 'gross' ? 'amountGross' : 'amountNet'] = form.amount;
                        }
                    }
                    if (form.resolution === 'reproduction') {
                        payload.startReplacement = form.startReplacement;
                        payload.dueDate = form.startReplacement ? dateOnly(form.dueDate) || undefined : undefined;
                    }
                    return payload;
                }
                case 'update':
                    return this.changes(reason);
                default:
                    return { reason };
            }
        },

        /** Nur geänderte Angaben schicken (Protokoll alt → neu). */
        changes(reason) {
            const form = this.form;
            const complaint = this.complaint;
            const payload = { reason };
            if (form.problemType !== complaint.problemType) {
                payload.problemType = form.problemType;
            }
            const received = dateOnly(form.receivedAt);
            if (received !== dateOnly(complaint.receivedAt)) {
                payload.receivedAt = received;
            }
            if (form.description.trim() !== (complaint.description || '')) {
                payload.description = form.description.trim();
            }
            if (form.visibleToCustomer !== !!complaint.visibleToCustomer) {
                payload.visibleToCustomer = form.visibleToCustomer;
            }
            return payload;
        },

        async submit() {
            this.isSaving = true;
            try {
                const result = await runAction(this.complaint.id, this.action, this.payload());
                this.createNotificationSuccess({ message: this.$tc(`ld-ordo.complaint.actions.${this.action}.done`) });
                refreshWorkspaces();
                this.$emit('done', result);
            } catch (error) {
                this.createNotificationError({ message: errorText(error, this.$tc('ld-ordo.complaint.errorAction')) });
            } finally {
                this.isSaving = false;
            }
        },
    },
};
