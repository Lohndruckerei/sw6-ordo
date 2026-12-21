import { authHeaders } from '../../../../ld-admin-design/api';
import { senderLines } from './dispatch-notes';

/**
 * Versandangaben des Kunden in der Akte (Gesamttest G-26, Vertrag 1.42, admin-api.md 5.25): Referenz/PO, Kommission (abweichende
 * je Position), neutraler Absender und der deutliche Hinweis „Lieferschein des Kunden beilegen“ mit der Datei zum Öffnen.
 * Steht in der Akte von Kundenservice (Heiner) und Versand (Lisa); ohne solche Angaben erscheint nichts.
 *
 *   <lo-dispatch-notes :ordo-order-id="id" :position-numbers="{ lineItemId: '2610037 - 1' }" />
 */
export default {
    template: `
<mt-card v-if="notes && !notes.empty" class="lo-dispatch-notes" position-identifier="lo-dispatch-notes" :title="$tc('ld-ordo.dispatchNotes.title')">
    <div v-if="notes.deliveryNote" class="lo-dispatch-notes__enclose">
        <ldd-status state="warn" :label="$tc('ld-ordo.dispatchNotes.enclose')" />
        <span v-if="notes.deliveryNote.missing">{{ $tc('ld-ordo.dispatchNotes.fileMissing') }}</span>
        <mt-button v-else size="small" variant="secondary" :is-loading="opening" @click="openDeliveryNote">
            {{ $tc('ld-ordo.dispatchNotes.open', 0, { name: notes.deliveryNote.fileName || '' }) }}
        </mt-button>
        <sw-help-text :text="$tc('ld-ordo.dispatchNotes.encloseHelp')" />
    </div>
    <dl class="lo-order-detail__facts">
        <template v-if="notes.neutral">
            <dt>{{ $tc('ld-ordo.dispatchNotes.sender') }}</dt>
            <dd>
                <ldd-status state="warn" :label="$tc('ld-ordo.dispatchNotes.neutral')" />
                <span v-if="sender.length" class="lo-dispatch-notes__sender">{{ sender.join(', ') }}</span>
                <sw-help-text :text="$tc('ld-ordo.dispatchNotes.neutralHelp')" />
            </dd>
        </template>
        <template v-if="notes.reference">
            <dt>{{ $tc('ld-ordo.dispatchNotes.reference') }}</dt>
            <dd><b>{{ notes.reference }}</b></dd>
        </template>
        <template v-if="notes.commission">
            <dt>{{ $tc('ld-ordo.dispatchNotes.commission') }}</dt>
            <dd>{{ commissionText(notes.commission) }}</dd>
        </template>
        <template v-for="(commission, lineItemId) in notes.positionCommissions" :key="lineItemId">
            <dt>{{ $tc('ld-ordo.dispatchNotes.commissionPosition', 0, { position: positionNumbers[lineItemId] || '–' }) }}</dt>
            <dd>{{ commissionText(commission) }}</dd>
        </template>
    </dl>
</mt-card>`,

    mixins: [Shopware.Mixin.getByName('notification')],

    props: {
        ordoOrderId: { type: String, required: true },
        positionNumbers: { type: Object, default: () => ({}) },
    },

    data() {
        return { notes: null, opening: false };
    },

    computed: {
        httpClient() {
            return Shopware.Application.getContainer('init').httpClient;
        },
        sender() {
            return senderLines(this.notes?.sender);
        },
    },

    watch: {
        ordoOrderId() {
            this.load();
        },
    },

    created() {
        this.load();
    },

    methods: {
        async load() {
            try {
                const { data } = await this.httpClient.get(`/_action/ld-ordo/order/${this.ordoOrderId}/dispatch-notes`, { headers: authHeaders() });
                this.notes = data || null;
            } catch {
                // ohne Recht `order:read` oder ältere Version: Karte weglassen, die Akte bleibt nutzbar
                this.notes = null;
            }
        },

        commissionText(commission) {
            return [commission?.name, commission?.reference].filter(Boolean).join(' · ');
        },

        /** Private Datei über die Admin-Route holen und in einem neuen Tab öffnen (Fenster vor dem Laden, sonst blockt der Browser). */
        async openDeliveryNote() {
            const popup = window.open('', '_blank');
            this.opening = true;
            try {
                const response = await this.httpClient.get(`/_action/ld-ordo/order/${this.ordoOrderId}/delivery-note`, { headers: authHeaders(), responseType: 'blob' });
                const url = window.URL.createObjectURL(response.data);
                if (popup) {
                    popup.location.href = url;
                } else {
                    window.open(url, '_blank');
                }
                window.setTimeout(() => window.URL.revokeObjectURL(url), 60000);
            } catch {
                popup?.close();
                this.createNotificationError({ message: this.$tc('ld-ordo.dispatchNotes.openFailed') });
            } finally {
                this.opening = false;
            }
        },
    },
};
