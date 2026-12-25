import { PROPOSAL_TYPES, STAFF_CHANNELS, createComplaint, dateOnly, formatDate, getOptions, keyLabel } from '../lo-complaint-file/complaint';
import { refreshWorkspaces } from '../../page/lo-workspace/nav';
import { apiErrorText } from '../../../../ld-admin-design/api';

const { Mixin } = Shopware;

/**
 * Reklamation von Hand erfassen (Kundenservice, Vertrag 5.7.12 `POST /order/{ordoOrderId}/complaint`): z. B. nach einem
 * Anruf oder einer Mail. Positionen mit Menge, Art des Problems, Beschreibung, „erhalten am“ (für die Frist), Kanal,
 * optional Vorschlag des Kunden und Fotos. Die Frist rechnet Ordo (Werktage ohne Feiertage, 5.7.3).
 */
export default {
    template: `
<sw-modal :title="$tc('ld-ordo.complaint.create.title')" variant="large" @modal-close="$emit('close')">
    <sw-skeleton v-if="!options" />
    <template v-else>
        <ldd-info-card name="complaint-create" :title="$tc('ld-ordo.complaint.create.info.title')">{{ $tc('ld-ordo.complaint.create.info.text') }}</ldd-info-card>

        <h4 class="lo-complaint-create__head">{{ $tc('ld-ordo.complaint.create.positions') }}
            <sw-help-text :text="$tc('ld-ordo.complaint.create.positionsHelp')" />
        </h4>
        <table class="lo-complaint-create__positions">
            <thead>
                <tr>
                    <th></th>
                    <th>{{ $tc('ld-ordo.detail.columnPosition') }}</th>
                    <th class="lo-num">{{ $tc('ld-ordo.complaint.create.ordered') }}</th>
                    <th class="lo-num">{{ $tc('ld-ordo.complaint.create.complained') }}</th>
                    <th>{{ $tc('ld-ordo.complaint.create.quantity') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="position in options.positions" :key="position.positionId" :class="{ 'is--off': available(position) < 1 }">
                    <td>
                        <input
                            type="checkbox"
                            :checked="selected[position.positionId] !== undefined"
                            :disabled="available(position) < 1"
                            :aria-label="position.positionNumber"
                            @change="toggle(position, $event.target.checked)"
                        />
                    </td>
                    <td>
                        <div class="lo-posnr">{{ position.positionNumber }}</div>
                        <strong>{{ position.label }}</strong>
                        <div class="ldd-muted">{{ $tc('ld-ordo.complaint.targets.' + (position.target === 'supplier' ? 'supplier' : 'internal')) }}</div>
                    </td>
                    <td class="lo-num">{{ position.quantity }}</td>
                    <td class="lo-num">{{ position.complained || 0 }}</td>
                    <td>
                        <mt-number-field
                            v-if="selected[position.positionId] !== undefined"
                            v-model="selected[position.positionId]"
                            number-type="int"
                            :min="1"
                            :max="available(position)"
                            size="small"
                        />
                    </td>
                </tr>
            </tbody>
        </table>

        <div class="lo-complaint-create__grid">
            <mt-select
                v-model="form.problemType"
                :label="$tc('ld-ordo.complaint.fields.problemType')"
                :help-text="$tc('ld-ordo.complaint.fields.problemTypeHelp')"
                :options="problemOptions"
                required
            />
            <mt-select
                v-model="form.channel"
                :label="$tc('ld-ordo.complaint.fields.channel')"
                :help-text="$tc('ld-ordo.complaint.fields.channelHelp')"
                :options="channelOptions"
                required
            />
            <ldd-date-field
                v-model="form.receivedAt"
                date-type="date"
                :placeholder="$tc('ld-ordo.complaint.datePlaceholder')"
                :label="$tc('ld-ordo.complaint.fields.receivedAt')"
                :help-text="$tc('ld-ordo.complaint.fields.receivedAtHelp')"
                @update:model-value="loadDeadlines"
            />
            <div class="lo-complaint-create__deadline">
                <span class="ldd-muted">{{ $tc('ld-ordo.complaint.fields.deadline') }}</span>
                <strong>{{ deadlineText }}</strong>
                <ldd-status v-if="deadline?.late" state="err" :label="$tc('ld-ordo.complaint.late')" />
            </div>
        </div>

        <mt-textarea
            v-model="form.description"
            :label="$tc('ld-ordo.complaint.fields.description')"
            :help-text="$tc('ld-ordo.complaint.fields.descriptionHelp')"
            :placeholder="$tc('ld-ordo.complaint.fields.descriptionPlaceholder')"
            required
        />

        <div class="lo-complaint-create__grid">
            <mt-select
                v-model="form.proposalType"
                :label="$tc('ld-ordo.complaint.fields.proposal')"
                :help-text="$tc('ld-ordo.complaint.fields.proposalHelp')"
                :options="proposalOptions"
            />
            <template v-if="form.proposalType === 'price_reduction'">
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
        </div>

        <mt-switch
            v-model="form.visibleToCustomer"
            :label="$tc('ld-ordo.complaint.fields.visibleToCustomer')"
            :help-text="$tc('ld-ordo.complaint.fields.visibleToCustomerHelp')"
        />

        <mt-textarea
            v-model="form.comment"
            :label="$tc('ld-ordo.complaint.fields.internalComment')"
            :help-text="$tc('ld-ordo.complaint.fields.internalCommentHelp')"
            :placeholder="$tc('ld-ordo.complaint.fields.internalCommentPlaceholder')"
        />

        <h4 class="lo-complaint-create__head">{{ $tc('ld-ordo.complaint.photos.title') }}</h4>
        <lo-complaint-uploader v-model="form.uploadIds" :max-files="options.limits?.maxFiles || 10" @busy="uploading = $event" />
    </template>

    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <!-- W-27 (Volltest 3): sagen, was noch fehlt, statt den Knopf nur grau zu lassen -->
        <span v-if="missing.length && !isSaving" class="ldd-muted lo-complaint-create__missing">
            {{ $tc('ld-ordo.complaint.create.missing', 0, { fields: missing.join(', ') }) }}
        </span>
        <mt-button variant="primary" size="small" :disabled="!canSubmit" :is-loading="isSaving" @click="submit">
            {{ $tc('ld-ordo.complaint.create.submit') }}
        </mt-button>
    </template>
</sw-modal>`,

    mixins: [Mixin.getByName('notification')],

    emits: ['close', 'created'],

    props: {
        ordoOrderId: { type: String, required: true },
        /** Vorauswahl, z. B. die Position, an der „Reklamation erfassen“ geklickt wurde. */
        positionId: { type: String, default: null },
        /** Vorbelegter Wunsch des Kunden, z. B. `reproduction` bei „Ersatz über Reklamation“ (fertig produzierte Position, lo-order-path). */
        proposal: { type: String, default: null },
    },

    data() {
        return {
            options: null,
            selected: {},
            deadline: null,
            deadlines: [],
            uploading: false,
            isSaving: false,
            form: {
                problemType: null,
                channel: 'phone',
                receivedAt: null,
                description: '',
                proposalType: this.proposal,
                amountKind: 'net',
                amount: null,
                percent: null,
                visibleToCustomer: true,
                comment: '',
                uploadIds: [],
            },
        };
    },

    computed: {
        problemOptions() {
            return (this.options?.problemTypes || []).map((type) => ({ value: type.key, label: keyLabel(this, 'problemTypes', type.key, type.label) }));
        },
        proposalOptions() {
            const types = this.options?.proposalTypes?.length ? this.options.proposalTypes : PROPOSAL_TYPES.map((key) => ({ key }));
            return [
                { value: null, label: this.$tc('ld-ordo.complaint.noProposal') },
                ...types.map((type) => ({ value: type.key, label: keyLabel(this, 'proposals', type.key, type.label) })),
            ];
        },
        channelOptions() {
            return STAFF_CHANNELS.map((value) => ({ value, label: keyLabel(this, 'channels', value) }));
        },
        amountKindOptions() {
            return ['net', 'gross', 'percent'].map((value) => ({ value, label: this.$tc(`ld-ordo.complaint.amountKinds.${value}`) }));
        },
        positions() {
            return Object.entries(this.selected)
                .filter(([, quantity]) => quantity > 0)
                .map(([positionId, quantity]) => ({ positionId, quantity }));
        },
        deadlineText() {
            if (!this.form.receivedAt || !this.form.problemType) {
                return this.$tc('ld-ordo.complaint.deadlineUnknown');
            }
            if (!this.deadline) {
                return '…';
            }
            return this.deadline.until ? formatDate(this.deadline.until) : this.$tc('ld-ordo.complaint.noDeadline');
        },
        proposalValid() {
            if (this.form.proposalType !== 'price_reduction') {
                return true;
            }
            return this.form.amountKind === 'percent' ? this.form.percent > 0 : this.form.amount > 0;
        },
        /** W-27: fehlende Pflichtangaben in Formular-Reihenfolge (Hinweis neben dem Knopf) */
        missing() {
            const list = [];
            if (!this.positions.length) {
                list.push(this.$tc('ld-ordo.complaint.create.positions'));
            }
            if (!this.form.problemType) {
                list.push(this.$tc('ld-ordo.complaint.fields.problemType'));
            }
            if (!this.form.channel) {
                list.push(this.$tc('ld-ordo.complaint.fields.channel'));
            }
            if (this.form.description.trim().length < 10) {
                list.push(this.$tc('ld-ordo.complaint.create.missingDescription'));
            }
            if (!this.proposalValid) {
                list.push(this.$tc('ld-ordo.complaint.fields.amount'));
            }
            return list;
        },
        canSubmit() {
            return !this.isSaving && !this.uploading && this.positions.length > 0 && !!this.form.problemType && !!this.form.channel
                && this.form.description.trim().length >= 10 && this.proposalValid;
        },
    },

    watch: {
        'form.problemType'() {
            this.pickDeadline();
        },
    },

    async created() {
        try {
            this.options = await getOptions(this.ordoOrderId);
            const position = this.options.positions?.find((entry) => entry.positionId === this.positionId);
            // W-27: angesprungene Position vorauswählen, sonst die einzige reklamierbare
            const open = (this.options.positions || []).filter((entry) => this.available(entry) > 0);
            const pick = position && this.available(position) > 0 ? position : (open.length === 1 ? open[0] : null);
            if (pick) {
                this.selected = { [pick.positionId]: this.available(pick) };
            }
        } catch (error) {
            this.createNotificationError({ message: apiErrorText(error, this.$tc('ld-ordo.complaint.errorLoad')) });
            this.$emit('close');
        }
    },

    methods: {
        available(position) {
            return Math.max(0, (position.quantity || 0) - (position.complained || 0));
        },

        toggle(position, checked) {
            const selected = { ...this.selected };
            if (checked) {
                selected[position.positionId] = this.available(position);
            } else {
                delete selected[position.positionId];
            }
            this.selected = selected;
        },

        /** Fristen für „erhalten am“ vom Server (Werktagsrechnung nur in Ordo, 5.7.13). */
        async loadDeadlines(value) {
            const receivedAt = dateOnly(value ?? this.form.receivedAt);
            this.deadlines = [];
            this.deadline = null;
            if (!receivedAt) {
                return;
            }
            try {
                this.deadlines = (await getOptions(this.ordoOrderId, receivedAt)).deadlines || [];
            } catch {
                this.deadlines = [];
            }
            this.pickDeadline();
        },

        pickDeadline() {
            this.deadline = (this.deadlines || []).find((entry) => entry.problemType === this.form.problemType) || null;
        },

        payload() {
            const form = this.form;
            const payload = {
                positions: this.positions,
                problemType: form.problemType,
                description: form.description.trim(),
                channel: form.channel,
                receivedAt: dateOnly(form.receivedAt) || undefined,
                visibleToCustomer: form.visibleToCustomer,
                uploadIds: form.uploadIds,
                comment: form.comment.trim() || undefined,
            };
            if (form.proposalType) {
                payload.proposal = { type: form.proposalType };
                if (form.proposalType === 'price_reduction') {
                    if (form.amountKind === 'percent') {
                        payload.proposal.percent = form.percent;
                    } else {
                        payload.proposal[form.amountKind === 'gross' ? 'amountGross' : 'amountNet'] = form.amount;
                    }
                }
            }
            return payload;
        },

        async submit() {
            this.isSaving = true;
            try {
                const complaint = await createComplaint(this.ordoOrderId, this.payload());
                this.createNotificationSuccess({ message: this.$tc('ld-ordo.complaint.create.done', 0, { number: complaint.number }) });
                refreshWorkspaces();
                this.$emit('created', complaint);
            } catch (error) {
                this.createNotificationError({ message: apiErrorText(error, this.$tc('ld-ordo.complaint.create.error')) });
            } finally {
                this.isSaving = false;
            }
        },
    },
};
