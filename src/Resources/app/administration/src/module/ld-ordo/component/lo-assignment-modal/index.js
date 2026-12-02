const { Mixin } = Shopware;

/**
 * Position umleiten (KONZEPT E18/E20, Z3): Auswahl = Lieferanten des Materials (Standard zuerst), ohne Material die
 * LieferLotse-Kandidaten; „INTERN“ (interne Produktion) ist immer wählbar. Nur solange die Position nicht gesperrt ist
 * (bestellt bzw. in Produktion); der Grund ist Pflicht und landet im Protokoll.
 */
export default {
    template: `
<sw-modal :title="$tc('ld-ordo.assignment.title')" variant="small" @modal-close="$emit('close')">
    <p>{{ $tc('ld-ordo.assignment.text', { position: position.orderLineItem?.label || '' }) }}</p>
    <mt-banner variant="info" icon="regular-info-circle">
        {{ $tc('ld-ordo.assignment.explain') }}
        <template v-if="assignment.standardSupplierName"><br>{{ $tc('ld-ordo.assignment.standardIs', { supplier: assignment.standardSupplierName }) }}</template>
    </mt-banner>
    <mt-select
        v-model="choice"
        :label="$tc('ld-ordo.assignment.target')"
        :help-text="$tc(assignment.candidateSource === 'material' ? 'ld-ordo.assignment.targetHelpMaterial' : 'ld-ordo.assignment.targetHelp')"
        :options="options"
        required
    />
    <sw-entity-single-select
        v-if="choice === 'other'"
        v-model:value="otherSupplierId"
        entity="ld_supplier"
        label-property="name"
        :label="$tc('ld-ordo.assignment.otherSupplier')"
        :help-text="$tc('ld-ordo.assignment.otherSupplierHelp')"
        required
    />
    <mt-banner v-if="isRedirect" variant="attention">{{ $tc('ld-ordo.assignment.redirectWarning') }}</mt-banner>
    <mt-textarea
        v-model="reason"
        :label="$tc('ld-ordo.assignment.reasonLabel')"
        :help-text="$tc('ld-ordo.assignment.reasonHelp')"
        :placeholder="$tc('ld-ordo.assignment.reasonPlaceholder')"
        required
    />
    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="primary" size="small" :disabled="!canSubmit" @click="submit">{{ $tc('ld-ordo.assignment.save') }}</mt-button>
    </template>
</sw-modal>`,

    mixins: [Mixin.getByName('notification')],

    emits: ['close', 'done'],

    props: {
        position: { type: Object, required: true },
        assignment: { type: Object, required: true },
    },

    data() {
        const current = this.assignment.target === 'internal'
            ? 'internal'
            : (this.assignment.supplierId ? `supplier:${this.assignment.supplierId}` : null);
        return { choice: current, otherSupplierId: null, reason: '', isSaving: false };
    },

    computed: {
        hasLieferLotse() {
            return Shopware.EntityDefinition.has('ld_supplier');
        },
        hasInternalCandidate() {
            return (this.assignment.candidates || []).some((candidate) => candidate.internal);
        },
        options() {
            const options = (this.assignment.candidates || []).map((candidate) => ({
                value: `supplier:${candidate.supplierId}`,
                label: [
                    candidate.internal
                        ? `${this.$tc('ld-ordo.assignment.internal')} (${candidate.name || 'INTERN'})`
                        : (candidate.name || candidate.supplierId),
                    candidate.standard ? this.$tc('ld-ordo.assignment.standard') : null,
                    candidate.mensura ? this.$tc('ld-ordo.assignment.suggestedMensura') : null,
                    candidate.materialDefault && !candidate.standard ? this.$tc('ld-ordo.assignment.materialDefault') : null,
                    candidate.priority ? this.$tc('ld-ordo.assignment.priority', { priority: candidate.priority }) : null,
                    candidate.active ? null : this.$tc('ld-ordo.assignment.inactive'),
                ].filter(Boolean).join(' · '),
            }));
            // aktueller Lieferant, falls er nicht unter den Vorschlägen ist (früher von Hand gewählt)
            if (this.assignment.supplierId && !options.some((option) => option.value === `supplier:${this.assignment.supplierId}`)) {
                options.unshift({ value: `supplier:${this.assignment.supplierId}`, label: this.assignment.supplierName || this.assignment.supplierId });
            }
            // ohne Material: jeder aktive Lieferant wählbar; mit Material nur dessen Lieferanten (E20)
            if (this.hasLieferLotse && this.assignment.candidateSource !== 'material') {
                options.push({ value: 'other', label: this.$tc('ld-ordo.assignment.other') });
            }
            if (!this.hasInternalCandidate) {
                options.push({ value: 'internal', label: this.$tc('ld-ordo.assignment.internal') });
            }
            return options;
        },
        chosenSupplierId() {
            if (this.choice === 'other') {
                return this.otherSupplierId;
            }
            return this.choice?.startsWith('supplier:') ? this.choice.slice('supplier:'.length) : null;
        },
        isRedirect() {
            const standard = this.assignment.standardSupplierId;
            if (!standard || !this.choice) {
                return false;
            }
            return this.choice === 'internal' ? !this.hasInternalCandidate : this.chosenSupplierId !== standard;
        },
        payload() {
            if (this.choice === 'internal') {
                return { target: 'internal' };
            }
            if (this.choice === 'other') {
                return this.otherSupplierId ? { target: 'supplier', supplierId: this.otherSupplierId } : null;
            }
            return this.choice ? { target: 'supplier', supplierId: this.choice.slice('supplier:'.length) } : null;
        },
        canSubmit() {
            return !this.isSaving && this.payload !== null && this.reason.trim() !== '';
        },
    },

    methods: {
        async submit() {
            const httpClient = Shopware.Application.getContainer('init').httpClient;
            const headers = { Authorization: `Bearer ${Shopware.Service('loginService').getToken()}` };
            this.isSaving = true;
            try {
                await httpClient.post(`/_action/ld-ordo/position/${this.position.id}/assign`, { ...this.payload, reason: this.reason }, { headers });
                this.$emit('done');
            } catch (error) {
                this.createNotificationError({ message: error?.response?.data?.errors?.[0]?.detail || this.$tc('ld-ordo.assignment.error') });
            } finally {
                this.isSaving = false;
            }
        },
    },
};
