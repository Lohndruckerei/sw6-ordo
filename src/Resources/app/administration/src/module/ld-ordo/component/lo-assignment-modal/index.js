import { positionTitle } from '../../constants';

const { Mixin } = Shopware;

/**
 * Position umleiten (KONZEPT E18/E20, Z3): Auswahl = Lieferanten des Materials (Standard zuerst), ohne Material die
 * LieferLotse-Kandidaten; „INTERN“ (interne Produktion) ist immer wählbar. Nur solange die Position nicht gesperrt ist
 * (bestellt bzw. in Produktion); der Grund ist Pflicht und landet im Protokoll.
 *
 * Mit `cancel` (Z4): „Stornieren und umleiten“ für eine beim Lieferanten bestellte Position. Deutliche Warnung mit
 * Lieferant und Bestellnummer, Vorschau der Storno-Mail (LieferLotse `previewCancel`), dann Storno, Rückholen auf
 * „Freigegeben“ und neue Zuteilung. Ohne Storno-Dienst im LieferLotse (ab 0.18.0): Hinweis „Storno nicht verfügbar“.
 * Muss beim Lieferanten von Hand storniert werden (`manual`, `mode` portal/phone/blocked): nur der Hinweis mit Portal-Link
 * und Storno-Text bzw. Telefonnummer, kein Senden und kein Umschalten.
 */
export default {
    template: `
<sw-modal :title="$tc(cancel ? 'ld-ordo.cancel.title' : 'ld-ordo.assignment.title')" variant="small" @modal-close="$emit('close')">
    <p>{{ $tc(cancel ? 'ld-ordo.cancel.text' : 'ld-ordo.assignment.text', { position: positionTitle(position) }) }}</p>
    <template v-if="cancel">
        <sw-skeleton v-if="!cancelInfo" />
        <template v-else>
            <mt-banner v-if="!cancelInfo.available" variant="attention">{{ $tc('ld-ordo.cancel.unavailable') }}</mt-banner>
            <mt-banner v-else-if="cancelInfo.manual" variant="attention" :title="$tc(manualTitle)">
                {{ cancelInfo.manualMessage }}
                <template v-if="cancelInfo.mode === 'phone'">
                    <br>
                    <template v-if="cancelInfo.phone">{{ $tc('ld-ordo.cancel.phoneLabel') }} <a :href="phoneHref">{{ cancelInfo.phone }}</a></template>
                    <template v-else>{{ $tc('ld-ordo.cancel.phoneMissing') }}</template>
                </template>
                <template v-if="cancelInfo.mode === 'portal' && cancelInfo.portalUrl">
                    <br><a :href="cancelInfo.portalUrl" target="_blank" rel="noopener">{{ $tc('ld-ordo.cancel.portalLink') }}</a>
                </template>
                <br>{{ $tc('ld-ordo.cancel.manualSteps') }}
            </mt-banner>
            <p v-if="!cancelPossible">{{ $tc('ld-ordo.cancel.orderInfo', { supplier: cancelInfo.supplierName || '–', number: cancelInfo.number }) }}</p>
            <pre v-if="cancelInfo.manual && cancelInfo.manualText" class="lo-order-detail__message">{{ cancelInfo.manualText }}</pre>
            <mt-button
                v-if="cancelInfo.mode === 'portal' && cancelInfo.manualText"
                variant="secondary"
                size="small"
                :disabled="!reason.trim() || isPreviewing"
                @click="loadPreview"
            >
                {{ $tc('ld-ordo.cancel.portalTextWithReason') }}
            </mt-button>
            <mt-banner v-if="cancelPossible" variant="critical" :title="$tc('ld-ordo.cancel.warningTitle')">
                {{ $tc('ld-ordo.cancel.warning', { supplier: cancelInfo.supplierName || '–', number: cancelInfo.number }) }}
                {{ cancelInfo.complete ? $tc('ld-ordo.cancel.complete') : $tc('ld-ordo.cancel.partial', { count: cancelInfo.remaining - 1 }) }}
            </mt-banner>
        </template>
    </template>
    <mt-banner v-else variant="info" icon="regular-info-circle">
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
        :help-text="$tc(cancel ? 'ld-ordo.cancel.reasonHelp' : 'ld-ordo.assignment.reasonHelp')"
        :placeholder="$tc(cancel ? 'ld-ordo.cancel.reasonPlaceholder' : 'ld-ordo.assignment.reasonPlaceholder')"
        required
    />
    <div v-if="cancel && cancelPossible" class="lo-assignment-modal__preview">
        <mt-button variant="secondary" size="small" :disabled="!reason.trim() || isPreviewing" @click="loadPreview">
            {{ $tc('ld-ordo.cancel.preview') }}
        </mt-button>
        <dl v-if="mail" class="lo-order-detail__facts">
            <dt>{{ $tc('ld-ordo.cancel.recipient') }}</dt><dd>{{ mailRecipients }}</dd>
            <dt>{{ $tc('ld-ordo.cancel.subject') }}</dt><dd>{{ mail.subject || '–' }}</dd>
        </dl>
        <pre v-if="mail && mailText" class="lo-order-detail__message">{{ mailText }}</pre>
        <p v-if="mail" class="lo-assignment-modal__hint">{{ $tc('ld-ordo.cancel.noAttachments') }}</p>
    </div>
    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button v-if="cancel" variant="critical" size="small" :disabled="!canSubmit || !cancelPossible" @click="submitCancel">
            {{ $tc('ld-ordo.cancel.submit') }}
        </mt-button>
        <mt-button v-else variant="primary" size="small" :disabled="!canSubmit" @click="submit">{{ $tc('ld-ordo.assignment.save') }}</mt-button>
    </template>
</sw-modal>`,

    mixins: [Mixin.getByName('notification')],

    emits: ['close', 'done'],

    props: {
        position: { type: Object, required: true },
        assignment: { type: Object, required: true },
        cancel: { type: Boolean, required: false, default: false },
    },

    data() {
        return {
            choice: this.cancel ? null : this.currentChoice(),
            otherSupplierId: null,
            reason: '',
            isSaving: false,
            cancelInfo: null,
            mail: null,
            isPreviewing: false,
        };
    },

    async created() {
        if (this.cancel) {
            this.cancelInfo = await this.loadCancelInfo();
        }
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
                const name = this.assignment.supplierName || this.assignment.supplierId;
                options.unshift({
                    value: `supplier:${this.assignment.supplierId}`,
                    label: this.assignment.internal ? `${this.$tc('ld-ordo.assignment.internal')} (${name})` : name,
                });
            }
            // ohne Material: jeder aktive Lieferant wählbar; mit Material nur dessen Lieferanten (E20)
            if (this.hasLieferLotse && this.assignment.candidateSource !== 'material') {
                options.push({ value: 'other', label: this.$tc('ld-ordo.assignment.other') });
            }
            if (!this.hasInternalCandidate) {
                options.push({ value: 'internal', label: this.$tc('ld-ordo.assignment.internal') });
            }
            // Stornieren und umleiten: der Lieferant der Bestellung ist keine Wahl
            const ordered = this.cancelInfo?.supplierId || this.assignment.supplierId;
            return this.cancel ? options.filter((option) => option.value !== `supplier:${ordered}`) : options;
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
        cancelPossible() {
            return !!this.cancelInfo?.available && !this.cancelInfo?.manual;
        },
        manualTitle() {
            return {
                phone: 'ld-ordo.cancel.manualPhoneTitle',
                portal: 'ld-ordo.cancel.manualPortalTitle',
            }[this.cancelInfo?.mode] || 'ld-ordo.cancel.manualTitle';
        },
        phoneHref() {
            return `tel:${String(this.cancelInfo?.phone || '').replace(/[^\d+]/g, '')}`;
        },
        canSubmit() {
            return !this.isSaving && this.payload !== null && this.reason.trim() !== '';
        },
        mailRecipients() {
            const recipients = this.mail?.recipients ?? this.mail?.recipient ?? this.mail?.to;
            if (Array.isArray(recipients)) {
                return recipients.join(', ');
            }
            if (recipients && typeof recipients === 'object') {
                return Object.keys(recipients).join(', ');
            }
            return recipients || '–';
        },
        mailText() {
            return this.mail?.text ?? this.mail?.body ?? this.mail?.plain ?? '';
        },
        api() {
            return {
                httpClient: Shopware.Application.getContainer('init').httpClient,
                headers: { Authorization: `Bearer ${Shopware.Service('loginService').getToken()}` },
            };
        },
    },

    methods: {
        positionTitle,

        /**
         * Aktuelle Zuteilung als Option. Mit gespeichertem Lieferanten immer `supplier:<id>` – auch bei Ziel intern
         * (INTERN steht dann als Kandidat in der Liste bzw. wird in `options` vorn ergänzt; eine eigene Option
         * „internal“ gibt es dann nicht). Ziel intern ohne Lieferant (ohne LieferLotse): der interne Kandidat, sonst
         * die Option „internal“.
         */
        currentChoice() {
            const { target, supplierId, candidates = [] } = this.assignment;
            if (supplierId) {
                return `supplier:${supplierId}`;
            }
            if (target === 'internal') {
                const internal = candidates.find((candidate) => candidate.internal);
                return internal ? `supplier:${internal.supplierId}` : 'internal';
            }
            return null;
        },

        async loadCancelInfo(reason = '') {
            const { httpClient, headers } = this.api;
            try {
                const { data } = await httpClient.post(`/_action/ld-ordo/position/${this.position.id}/cancel-redirect/preview`, { reason }, { headers });
                return data;
            } catch (error) {
                this.createNotificationError({ message: error?.response?.data?.errors?.[0]?.detail || this.$tc('ld-ordo.cancel.error') });
                if (!reason) {
                    this.$emit('close');
                }
                return null;
            }
        },

        async loadPreview() {
            this.isPreviewing = true;
            const data = await this.loadCancelInfo(this.reason.trim());
            this.isPreviewing = false;
            if (data) {
                this.cancelInfo = data;
                this.mail = data.mail || null;
            }
        },

        async submitCancel() {
            const { httpClient, headers } = this.api;
            this.isSaving = true;
            try {
                const { data } = await httpClient.post(
                    `/_action/ld-ordo/position/${this.position.id}/cancel-redirect/send`,
                    { ...this.payload, reason: this.reason },
                    { headers },
                );
                if (data.success) {
                    this.createNotificationSuccess({ message: this.$tc('ld-ordo.cancel.done', { number: data.number, message: data.message || '' }) });
                    this.$emit('done');
                } else {
                    const phone = data.phone ? ` ${this.$tc('ld-ordo.cancel.phoneLabel')} ${data.phone}` : '';
                    this.createNotificationError({ message: this.$tc('ld-ordo.cancel.failed', { number: data.number, message: (data.message || '') + phone }) });
                }
            } catch (error) {
                this.createNotificationError({ message: error?.response?.data?.errors?.[0]?.detail || this.$tc('ld-ordo.cancel.error') });
            } finally {
                this.isSaving = false;
            }
        },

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
