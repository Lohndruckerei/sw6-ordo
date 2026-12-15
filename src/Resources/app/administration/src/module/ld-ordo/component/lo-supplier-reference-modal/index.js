import { positionTitle } from '../../constants';
import { authHeaders } from '../../../../ld-admin-design/api';

const { Mixin } = Shopware;

/** Höchstlänge laut Vertrag 1.9 (5.6). */
const MAX_LENGTH = 128;

/**
 * Auftragsnummer des Lieferanten je Position von Hand setzen, ändern oder leeren (F28 a, Vertrag 1.9, 5.6).
 * Route POST /position/{id}/supplier-reference, Recht ld_ordo.editor; Quelle danach „von Hand“ (geleert: wieder
 * Automatik). Grund optional, steht im Protokoll (supplier_reference_set).
 */
export default {
    template: `
<sw-modal :title="$tc('ld-ordo.supplierReference.title')" variant="small" class="lo-supplier-reference-modal" @modal-close="close">
    <p>{{ $tc('ld-ordo.supplierReference.text', 0, { position: title }) }}</p>
    <mt-banner v-if="automatic" variant="info">{{ $tc('ld-ordo.supplierReference.automaticHint') }}</mt-banner>
    <mt-text-field
        v-model="reference"
        :label="$tc('ld-ordo.supplierReference.label')"
        :help-text="$tc('ld-ordo.supplierReference.help')"
        :placeholder="$tc('ld-ordo.supplierReference.placeholder')"
        :maxlength="maxLength"
        :error="tooLong ? { detail: $tc('ld-ordo.supplierReference.tooLong', 0, { max: maxLength }) } : null"
    />
    <p class="ldd-muted lo-supplier-reference-modal__hint">{{ $tc('ld-ordo.supplierReference.clearHint') }}</p>
    <mt-textarea
        v-model="reason"
        :label="$tc('ld-ordo.supplierReference.reason')"
        :help-text="$tc('ld-ordo.supplierReference.reasonHelp')"
        :placeholder="$tc('ld-ordo.supplierReference.reasonPlaceholder')"
    />
    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="close">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="primary" size="small" :disabled="!canSubmit" :is-loading="isSaving" @click="submit">
            {{ $tc(cleared ? 'ld-ordo.supplierReference.remove' : 'ld-ordo.supplierReference.save') }}
        </mt-button>
    </template>
</sw-modal>`,

    mixins: [Mixin.getByName('notification')],

    emits: ['close', 'done'],

    props: {
        position: { type: Object, required: true },
    },

    data() {
        return { reference: this.position.supplierReference || '', reason: '', isSaving: false, maxLength: MAX_LENGTH };
    },

    computed: {
        title() {
            return positionTitle(this.position);
        },
        automatic() {
            return !!this.position.supplierReference && this.position.supplierReferenceSource !== 'manual';
        },
        trimmed() {
            return this.reference.trim();
        },
        cleared() {
            return this.trimmed === '';
        },
        tooLong() {
            return this.trimmed.length > MAX_LENGTH;
        },
        canSubmit() {
            const changed = this.trimmed !== (this.position.supplierReference || '');
            return !this.isSaving && !this.tooLong && changed;
        },
    },

    methods: {
        close() {
            if (!this.isSaving) {
                this.$emit('close');
            }
        },

        async submit() {
            const httpClient = Shopware.Application.getContainer('init').httpClient;
            const headers = authHeaders();
            this.isSaving = true;
            try {
                await httpClient.post(
                    `/_action/ld-ordo/position/${this.position.id}/supplier-reference`,
                    { supplierReference: this.cleared ? null : this.trimmed, reason: this.reason.trim() || null },
                    { headers },
                );
                this.createNotificationSuccess({
                    message: this.$tc(this.cleared ? 'ld-ordo.supplierReference.removed' : 'ld-ordo.supplierReference.saved', 0, { position: this.title }),
                });
                this.$emit('done');
            } catch (error) {
                const status = error?.response?.status;
                this.createNotificationError({
                    message: status === 403
                        ? this.$tc('ld-ordo.supplierReference.error403')
                        : (error?.response?.data?.errors?.[0]?.detail || this.$tc('ld-ordo.supplierReference.error')),
                });
            } finally {
                this.isSaving = false;
            }
        },
    },
};
