import { positionTitle } from '../../constants';
import { refreshWorkspaces } from '../../page/lo-workspace/nav';
import { authHeaders } from '../../../../ld-admin-design/api';

const { Mixin } = Shopware;

/**
 * „Auf Teilweise versendet zurücksetzen“ (F25 a, admin-api.md 1.7, 2. und 5.2): Bestätigung mit Pflicht-Grund und
 * Warnung, dass „Abgeschlossen“ des Auftrags zurückgenommen wird. Route POST /position/{id}/reset-partially-shipped,
 * Recht ld_ordo.editor; der Server prüft Status bzw. Stand noch einmal.
 */
export default {
    template: `
<sw-modal :title="$tc('ld-ordo.shippingReset.title')" variant="small" class="lo-shipping-reset-modal" @modal-close="close">
    <p>{{ $tc('ld-ordo.shippingReset.text', 0, { position: label }) }}</p>
    <mt-banner variant="attention" :title="$tc('ld-ordo.shippingReset.warningTitle')">
        {{ $tc('ld-ordo.shippingReset.warning') }}
    </mt-banner>
    <mt-textarea
        v-model="reason"
        :label="$tc('ld-ordo.shippingReset.reason')"
        :help-text="$tc('ld-ordo.shippingReset.reasonHelp')"
        :placeholder="$tc('ld-ordo.shippingReset.reasonPlaceholder')"
        required
    />
    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="close">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="primary" size="small" :disabled="!canSubmit" :is-loading="isSaving" @click="submit">
            {{ $tc('ld-ordo.shippingReset.submit') }}
        </mt-button>
    </template>
</sw-modal>`,

    mixins: [Mixin.getByName('notification')],

    emits: ['close', 'done'],

    props: {
        position: { type: Object, required: true },
    },

    data() {
        return { reason: '', isSaving: false };
    },

    computed: {
        label() {
            return positionTitle(this.position);
        },
        canSubmit() {
            return !this.isSaving && this.reason.trim() !== '';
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
                    `/_action/ld-ordo/position/${this.position.id}/reset-partially-shipped`,
                    { reason: this.reason.trim() },
                    { headers },
                );
                this.createNotificationSuccess({ message: this.$tc('ld-ordo.shippingReset.done', 0, { position: this.label }) });
                refreshWorkspaces();
                this.$emit('done');
            } catch (error) {
                this.createNotificationError({ message: this.errorText(error) });
            } finally {
                this.isSaving = false;
            }
        },

        /** Lesbarer Fehler: Text des Servers (400), sonst je HTTP-Status eine Erklärung, was zu tun ist. */
        errorText(error) {
            const status = error?.response?.status;
            const detail = error?.response?.data?.errors?.[0]?.detail;
            if (status === 403) {
                return this.$tc('ld-ordo.shippingReset.error403');
            }
            if (status === 409) {
                return detail ? `${detail} ${this.$tc('ld-ordo.shippingReset.error409')}` : this.$tc('ld-ordo.shippingReset.error409');
            }
            if (status === 404) {
                return this.$tc('ld-ordo.shippingReset.error404');
            }
            return detail || this.$tc('ld-ordo.shippingReset.error');
        },
    },
};
