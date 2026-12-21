import './lo-order-dispatch.scss';
import { apiErrorText, authHeaders } from '../../../../ld-admin-design/api';
import * as fmt from '../../../../ld-admin-design/format';

const { Mixin } = Shopware;

/** Zahlstatus (Vertrag 1.24, 5.15.2) → Status-Baustein (Wort + Icon, DESIGN.md 3). */
const PAYMENT_STATES = { paid: 'ok', invoice_open: 'ok', proof_unconfirmed: 'warn', released_manual: 'warn', awaiting: 'warn', paid_partially: 'warn' };

/** Themen des Übergabekorbs (5.15.8). */
const TOPICS = ['refund', 'credit', 'payment', 'dunning', 'other'];

/**
 * Zahlung und Versand in der Seitenleiste der Akte (Stationen Stufe 4, Vertrag 1.24, admin-api.md 5.15):
 * - Zahlstatus je Zahlart, „Freigabe auf Nachweis“ (Beleg Pflicht, Recht ld_ordo.payment_release), Bestätigen/Ablehnen durch die Buchhaltung;
 * - Teillieferungen, Sammelhinweis, „eine Rechnung am Ende“;
 * - „An Buchhaltung übergeben“ (Übergabekorb, ld_pecunia.handover).
 * Knöpfe ohne Recht sind ausgeblendet (Welle 1 O12/Welle 5); der Server prüft alles erneut.
 */
export default {
    template: `
<section class="lo-order-dispatch" :aria-label="$tc('ld-ordo.dispatch.label')">
    <ldd-help-hint v-if="part === 'all'" :title="$tc('ld-ordo.dispatch.hintTitle')">{{ $tc('ld-ordo.dispatch.hint') }}</ldd-help-hint>

    <div v-if="showPayment" class="lo-order-panel__block">
        <h4 v-if="part === 'all'">
            {{ $tc('ld-ordo.dispatch.payment.title') }}
            <sw-help-text :text="$tc('ld-ordo.dispatch.payment.help')" />
        </h4>
        <sw-skeleton v-if="!payment && !paymentError" />
        <p v-else-if="paymentError" class="ldd-muted">{{ paymentError }}</p>
        <template v-else>
            <ldd-status :state="paymentState" :label="$tc('ld-ordo.dispatch.payment.status.' + payment.paymentStatus)" />
            <!-- ab 1.25 (5.16.7): Hinweis bei hoher Mahnstufe aus Pecunia; nur Hinweis, keine Sperre -->
            <mt-banner v-if="dunningHint" class="lo-order-dispatch__dunning" variant="attention" :title="$tc('ld-ordo-insight.dunning.title')">
                {{ dunningText }}
            </mt-banner>
            <dl v-if="proof" class="lo-order-panel__facts">
                <dt>{{ $tc('ld-ordo.dispatch.payment.proof') }}</dt>
                <dd>
                    {{ $tc('ld-ordo.dispatch.payment.proofBy', 0, { at: formatDateTime(proof.at), user: proof.userName || '–' }) }}
                    <div v-if="proof.note" class="ldd-muted">{{ proof.note }}</div>
                    <div v-if="proof.status === 'confirmed'" class="ldd-muted">
                        {{ $tc(proof.confirmedHow === 'paid' ? 'ld-ordo.dispatch.payment.confirmedPaid' : 'ld-ordo.dispatch.payment.confirmedBy', 0, { at: formatDateTime(proof.confirmedAt), user: proof.confirmedBy || '–' }) }}
                    </div>
                    <div v-if="proof.status === 'rejected'" class="ldd-muted">
                        {{ $tc('ld-ordo.dispatch.payment.rejectedBy', 0, { at: formatDateTime(proof.rejectedAt), user: proof.rejectedBy || '–', reason: proof.rejectReason }) }}
                    </div>
                    <ul class="lo-order-dispatch__files">
                        <li v-for="file in proof.files || []" :key="file.mediaId">
                            <a href="#" @click.prevent="openProof(file)">
                                <mt-icon name="regular-file-text" size="14px" /> {{ file.fileName || $tc('ld-ordo.dispatch.payment.receipt') }}
                            </a>
                        </li>
                    </ul>
                </dd>
            </dl>
            <div class="lo-order-panel__actions">
                <!-- Welle 1 O12: Knöpfe ohne Recht ausblenden statt grau -->
                <span v-if="payment.paymentStatus === 'awaiting' && canProof">
                    <mt-button size="small" variant="primary" @click="openModal('proof')">
                        <mt-icon name="regular-file-signature" size="14px" /> {{ $tc('ld-ordo.dispatch.payment.proofButton') }}
                    </mt-button>
                </span>
                <template v-if="proof && proof.status === 'unconfirmed' && canConfirm">
                    <span>
                        <mt-button size="small" variant="primary" @click="openModal('confirm')">
                            {{ $tc('ld-ordo.dispatch.payment.confirmButton') }}
                        </mt-button>
                    </span>
                    <span>
                        <mt-button size="small" variant="secondary" @click="openModal('reject')">
                            {{ $tc('ld-ordo.dispatch.payment.rejectButton') }}
                        </mt-button>
                    </span>
                </template>
                <template v-if="canHandover">
                    <span>
                        <mt-button size="small" variant="secondary" @click="openModal('handover')">
                            <mt-icon name="regular-inbox" size="14px" /> {{ $tc('ld-ordo.dispatch.handover.button') }}
                        </mt-button>
                    </span>
                    <sw-help-text :text="$tc('ld-ordo.dispatch.handover.help')" />
                </template>
            </div>
            <!-- ab 1.26 (5.17.4): Nachberechnungen, bei vorhandener Rechnung Übergabe an die Buchhaltung -->
            <lo-order-charges :ordo-order-id="ordoOrderId" @changed="$emit('changed')" @handover="onChargeHandover" />
        </template>
    </div>

    <div v-if="showShipping || showInvoice" class="lo-order-panel__block">
        <h4 v-if="part === 'all'">
            {{ $tc('ld-ordo.dispatch.shipping.title') }}
            <sw-help-text :text="$tc('ld-ordo.dispatch.shipping.help')" />
        </h4>
        <sw-skeleton v-if="!shipping && !shippingError" />
        <p v-else-if="shippingError" class="ldd-muted">{{ shippingError }}</p>
        <template v-else>
            <template v-if="showShipping">
            <ul v-if="shipping.partialDeliveries.length" class="lo-order-dispatch__partials">
                <li v-for="partial in shipping.partialDeliveries" :key="partial.id">
                    <ldd-status :state="partialState(partial)" :label="$tc('ld-ordo.dispatch.shipping.partial.' + partial.status, 0, { number: partial.number })" />
                    <span class="ldd-muted">{{ partialPositions(partial) }} · {{ partial.reason }}</span>
                    <div v-if="partial.shippingCost?.mode === 'customer'" class="ldd-muted">
                        {{ $tc('ld-ordo.dispatch.shipping.costCustomer', 0, { amount: currency(partial.shippingCost.amountGross) }) }}
                    </div>
                    <button
                        v-if="partial.status === 'released' && canPartial"
                        type="button"
                        class="lo-order-dispatch__link"
                        @click="cancelling = partial"
                    >{{ $tc('ld-ordo.dispatch.shipping.cancel') }}</button>
                </li>
            </ul>
            <p v-else class="ldd-muted">{{ $tc('ld-ordo.dispatch.shipping.noPartials') }}</p>

            <div v-if="canRequestPartial" class="lo-order-panel__actions">
                <span v-tooltip="{ message: partialTooltip, disabled: !partialTooltip }">
                    <mt-button size="small" variant="secondary" :disabled="!!partialTooltip" @click="partialOpen = true">
                        <mt-icon name="regular-truck" size="14px" /> {{ $tc(canPartial ? 'ld-ordo.dispatch.shipping.partialButton' : 'ld-ordo.dispatch.shipping.requestButton') }}
                    </mt-button>
                </span>
            </div>

            <!-- Welle 1 O12: Sammelhinweis nur für die Logistik; G-26 (Benutzer 21.12.): vor dem Test nur der Hinweis, gemeinsame Sendung später -->
            <mt-banner v-if="shipping.bundleHint?.length && isLogistics" variant="info" class="lo-order-dispatch__bundle">
                {{ $tc('ld-ordo.dispatch.shipping.bundle', shipping.bundleHint.length, { count: shipping.bundleHint.length, numbers: shipping.bundleHint.map((hint) => hint.orderNumber).join(', ') }) }}
                <ul>
                    <li v-for="hint in shipping.bundleHint" :key="hint.orderId">
                        <router-link :to="{ name: 'sw.order.detail', params: { id: hint.orderId } }">{{ hint.orderNumber }}</router-link>
                        · {{ $tc('ld-ordo.dispatch.shipping.bundleReady', hint.readyPositions, { ready: hint.readyPositions, open: hint.openPositions }) }}
                        <span v-if="hint.sameAddress"> · {{ $tc('ld-ordo.dispatch.shipping.sameAddress') }}</span>
                    </li>
                </ul>
            </mt-banner>

            </template>

            <dl v-if="showInvoice" class="lo-order-panel__facts">
                <dt>
                    {{ $tc('ld-ordo.dispatch.shipping.invoice') }}
                    <sw-help-text :text="$tc('ld-ordo.dispatch.shipping.invoiceHelp')" />
                </dt>
                <dd>
                    <template v-if="shipping.invoice">
                        {{ $tc('ld-ordo.dispatch.shipping.invoiceCreated', 0, { number: shipping.invoice.number || '–', at: formatDate(shipping.invoice.createdAt) }) }}
                        <div v-if="shipping.invoice.early" class="lo-order-dispatch__warn">
                            <ldd-status state="warn" :label="$tc('ld-ordo.dispatch.shipping.invoiceEarly')" />
                        </div>
                    </template>
                    <span v-else class="ldd-muted">{{ $tc('ld-ordo.dispatch.shipping.invoicePending') }}</span>
                </dd>
            </dl>
        </template>
    </div>

    <lo-partial-delivery-modal v-if="partialOpen" :ordo-order-id="ordoOrderId" @close="partialOpen = false" @done="afterChange('partialOpen')" />

    <sw-modal v-if="cancelling" :title="$tc('ld-ordo.dispatch.shipping.cancelTitle', 0, { number: cancelling.number })" variant="small" @modal-close="cancelling = null">
        <mt-textarea
            v-model="text"
            :label="$tc('ld-ordo.dispatch.reason')"
            :help-text="$tc('ld-ordo.dispatch.shipping.cancelHelp')"
            :placeholder="$tc('ld-ordo.dispatch.shipping.cancelPlaceholder')"
            required
        />
        <template #modal-footer>
            <mt-button size="small" variant="secondary" @click="cancelling = null">{{ $tc('global.default.cancel') }}</mt-button>
            <mt-button size="small" variant="critical" :disabled="!text.trim() || isSaving" :is-loading="isSaving" @click="cancelPartial">
                {{ $tc('ld-ordo.dispatch.shipping.cancel') }}
            </mt-button>
        </template>
    </sw-modal>

    <sw-modal v-if="modal" :title="$tc('ld-ordo.dispatch.modal.' + modal + '.title')" variant="small" @modal-close="closeModal">
        <p>{{ $tc('ld-ordo.dispatch.modal.' + modal + '.text') }}</p>
        <template v-if="modal === 'proof'">
            <label class="lo-order-dispatch__file">
                <span>
                    {{ $tc('ld-ordo.dispatch.modal.proof.file') }} *
                    <sw-help-text :text="$tc('ld-ordo.dispatch.modal.proof.fileHelp')" />
                </span>
                <input type="file" multiple accept=".pdf,.jpg,.jpeg,.png,.heic,.heif,application/pdf,image/*" @change="onFiles">
            </label>
            <mt-number-field
                v-model="amount"
                :label="$tc('ld-ordo.dispatch.modal.proof.amount')"
                :help-text="$tc('ld-ordo.dispatch.modal.proof.amountHelp')"
                :min="0"
                :digits="2"
                number-type="float"
            />
        </template>
        <mt-select
            v-if="modal === 'handover'"
            v-model="topic"
            :label="$tc('ld-ordo.dispatch.handover.topic')"
            :help-text="$tc('ld-ordo.dispatch.handover.topicHelp')"
            :options="topicOptions"
            required
        />
        <mt-number-field
            v-if="modal === 'handover' && ['refund', 'credit'].includes(topic)"
            v-model="amount"
            :label="$tc('ld-ordo.dispatch.handover.amount')"
            :help-text="$tc('ld-ordo.dispatch.handover.amountHelp')"
            :min="0"
            :digits="2"
            number-type="float"
        />
        <mt-textarea
            v-model="text"
            :label="$tc('ld-ordo.dispatch.modal.' + modal + '.field')"
            :help-text="$tc('ld-ordo.dispatch.modal.' + modal + '.fieldHelp')"
            :placeholder="$tc('ld-ordo.dispatch.modal.' + modal + '.placeholder')"
            :required="textRequired"
        />
        <p v-if="modalMissing.length" class="ldd-muted">{{ $tc('ld-ordo.dispatch.partial.missing', 0, { fields: modalMissing.join(', ') }) }}</p>
        <template #modal-footer>
            <mt-button size="small" variant="secondary" :disabled="isSaving" @click="closeModal">{{ $tc('global.default.cancel') }}</mt-button>
            <mt-button
                size="small"
                :variant="modal === 'reject' ? 'critical' : 'primary'"
                :disabled="modalMissing.length > 0 || isSaving"
                :is-loading="isSaving"
                @click="submitModal"
            >
                {{ $tc('ld-ordo.dispatch.modal.' + modal + '.submit') }}
            </mt-button>
        </template>
    </sw-modal>
</section>`,

    inject: ['acl'],

    mixins: [Mixin.getByName('notification')],

    emits: ['changed'],

    props: {
        ordoOrderId: { type: String, required: true },
        /** „Best.-Nr. - Pos.“ je Position (für Teillieferungen) */
        positionNumbers: { type: Object, default: () => ({}) },
        /** Welle 5: nur ein Teil für die eingeklappten Abschnitte des Seitenpanels (DESIGN.md 7.31): all, payment, shipping, invoice */
        part: { type: String, default: 'all', validator: (value) => ['all', 'payment', 'shipping', 'invoice'].includes(value) },
    },

    data() {
        return {
            payment: null, paymentError: null, shipping: null, shippingError: null,
            modal: null, text: '', files: [], amount: null, topic: 'refund', isSaving: false,
            partialOpen: false, cancelling: null,
        };
    },

    computed: {
        proof() {
            return this.payment?.proof || null;
        },
        dunningHint() {
            const dunning = this.payment?.dunning;

            return !!dunning && (dunning.high === true || dunning.invoiceBlocked === true);
        },
        dunningText() {
            const d = this.payment?.dunning || {};
            const parts = [];
            if (d.levelName) {
                parts.push(d.levelName);
            }
            if (d.openCount) {
                parts.push(this.$tc('ld-ordo-insight.dunning.open', d.openCount, { count: d.openCount, overdue: d.overdueCount || 0 }));
            }
            if (d.openAmount !== null && d.openAmount !== undefined) {
                parts.push(fmt.formatMoney(d.openAmount));
            }
            if (d.collection) {
                parts.push(this.$tc('ld-ordo-insight.dunning.collection'));
            }
            if (d.invoiceBlocked) {
                parts.push(this.$tc('ld-ordo-insight.dunning.invoiceBlocked'));
            }

            return `${parts.join(' · ')} – ${this.$tc('ld-ordo-insight.dunning.onlyHint')}`;
        },
        paymentState() {
            return PAYMENT_STATES[this.payment?.paymentStatus] || 'off';
        },
        canProof() {
            return this.acl.can('ld_ordo.payment_release');
        },
        /** Bestätigen/Ablehnen: Buchhaltung (ld_pecunia.payment) oder Chef; ohne Pecunia ld_ordo.payment_release (Server entscheidet). */
        canConfirm() {
            return this.acl.isAdmin() || this.acl.can('ld_ordo.chef') || this.acl.can('ld_pecunia.payment')
                || (!this.pecuniaActive && this.acl.can('ld_ordo.payment_release'));
        },
        showPayment() {
            return ['all', 'payment'].includes(this.part);
        },
        showShipping() {
            return ['all', 'shipping'].includes(this.part);
        },
        showInvoice() {
            return ['all', 'invoice'].includes(this.part);
        },
        canHandover() {
            return this.acl.isAdmin() || this.acl.can('ld_ordo.chef') || this.acl.can('ld_pecunia.handover')
                || (!this.pecuniaActive && this.acl.can('ld_ordo.editor'));
        },
        canPartial() {
            return this.acl.isAdmin() || this.acl.can('ld_ordo.chef') || this.acl.can('ld_ordo.editor') || this.acl.can('ld_ordo.service');
        },
        isLogistics() {
            return this.acl.can('ld_ordo.shipping') || this.acl.can('ld_vectura.ship');
        },
        canRequestPartial() {
            return this.canPartial || this.acl.can('ld_ordo.shipping') || this.acl.can('ld_vectura.ship');
        },
        partialTooltip() {
            if (!this.canRequestPartial) {
                return this.$tc('sw-privileges.tooltip.warning');
            }
            return this.shipping && !this.shipping.allowed ? this.shipping.reasonIfNot : null;
        },
        pecuniaActive() {
            return !!Shopware.Context.app?.config?.bundles?.LdPecunia;
        },
        topicOptions() {
            return TOPICS.map((value) => ({ value, label: this.$tc(`ld-ordo.dispatch.handover.topics.${value}`) }));
        },
        textRequired() {
            return ['reject', 'handover'].includes(this.modal);
        },
        modalMissing() {
            const missing = [];
            if (this.modal === 'proof' && !this.files.length) {
                missing.push(this.$tc('ld-ordo.dispatch.modal.proof.file'));
            }
            if (this.textRequired && !this.text.trim()) {
                missing.push(this.$tc(`ld-ordo.dispatch.modal.${this.modal}.field`));
            }
            return missing;
        },
        http() {
            return Shopware.Application.getContainer('init').httpClient;
        },
        headers() {
            return authHeaders();
        },
        base() {
            return `/_action/ld-ordo/order/${this.ordoOrderId}`;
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
        load() {
            if (this.showPayment) {
                this.http.get(`${this.base}/payment`, { headers: this.headers })
                    .then(({ data }) => { this.payment = data; this.paymentError = null; })
                    .catch((error) => { this.paymentError = apiErrorText(error, this.$tc('ld-ordo.dispatch.error')); });
            }
            if (!this.showShipping && !this.showInvoice) {
                return;
            }
            this.http.get(`${this.base}/partial-delivery`, { headers: this.headers })
                .then(({ data }) => { this.shipping = data; this.shippingError = null; })
                .catch((error) => { this.shippingError = apiErrorText(error, this.$tc('ld-ordo.dispatch.error')); });
        },

        openModal(name) {
            this.modal = name;
            this.text = '';
            this.files = [];
            this.amount = null;
            this.topic = 'refund';
        },

        /** Nachberechnung bei vorhandener Rechnung: Übergabekorb mit vorbefülltem Text (5.17.4). */
        onChargeHandover(text, topic = 'other') {
            this.openModal('handover');
            this.topic = topic;
            this.text = text;
        },

        closeModal() {
            if (!this.isSaving) {
                this.modal = null;
            }
        },

        onFiles(event) {
            this.files = Array.from(event.target.files || []).slice(0, 5);
        },

        async submitModal() {
            if (this.modalMissing.length) {
                return;
            }
            this.isSaving = true;
            const name = this.modal;
            try {
                if (name === 'proof') {
                    const form = new FormData();
                    this.files.forEach((file) => form.append('files[]', file));
                    form.append('note', this.text.trim());
                    if (this.amount !== null && this.amount !== '') {
                        form.append('amount', String(this.amount));
                    }
                    const { data } = await this.http.post(`${this.base}/payment/proof`, form, { headers: { ...this.headers, 'Content-Type': 'multipart/form-data' } });
                    this.payment = data;
                } else if (name === 'confirm' || name === 'reject') {
                    const { data } = await this.http.post(`${this.base}/payment/proof/${name}`,
                        name === 'confirm' ? { note: this.text.trim() || null } : { reason: this.text.trim() }, { headers: this.headers });
                    this.payment = data;
                } else if (name === 'handover') {
                    await this.http.post(`${this.base}/handover`, { topic: this.topic, text: this.text.trim(), amountGross: this.amount }, { headers: this.headers });
                }
                this.createNotificationSuccess({ message: this.$tc(`ld-ordo.dispatch.modal.${name}.done`) });
                this.afterChange('modal');
            } catch (error) {
                this.createNotificationError({ message: apiErrorText(error, this.$tc('ld-ordo.dispatch.error')) });
            } finally {
                this.isSaving = false;
            }
        },

        async cancelPartial() {
            this.isSaving = true;
            try {
                const { data } = await this.http.post(`${this.base}/partial-delivery/${this.cancelling.id}/cancel`, { reason: this.text.trim() }, { headers: this.headers });
                this.shipping = data;
                this.text = '';
                this.afterChange('cancelling');
            } catch (error) {
                this.createNotificationError({ message: apiErrorText(error, this.$tc('ld-ordo.dispatch.error')) });
            } finally {
                this.isSaving = false;
            }
        },

        afterChange(field) {
            this[field] = field === 'partialOpen' ? false : null;
            this.load();
            window.ldAdminWorkspaces?.refresh?.();
            this.$emit('changed');
        },

        async openProof(file) {
            const popup = window.open('', '_blank');
            try {
                const response = await this.http.get(`${this.base}/payment/proof/file/${file.mediaId}`, { headers: this.headers, responseType: 'blob' });
                const url = window.URL.createObjectURL(response.data);
                if (popup) {
                    popup.location.href = url;
                } else {
                    window.open(url, '_blank');
                }
            } catch (error) {
                popup?.close();
                this.createNotificationError({ message: apiErrorText(error, this.$tc('ld-ordo.dispatch.error')) });
            }
        },

        partialState(partial) {
            return { shipped: 'ok', released: 'warn', cancelled: 'off' }[partial.status] || 'off';
        },

        partialPositions(partial) {
            return (partial.lineItems || []).map((item) => this.positionNumbers[item.orderLineItemId]
                || (this.shipping?.positions || []).find((p) => p.positionId === item.positionId)?.positionNumber || '–').join(', ');
        },

        currency(value) {
            return fmt.formatMoney(Number(value || 0));
        },

        formatDate(value) {
            return value ? fmt.formatDate(value) : '–';
        },

        formatDateTime(value) {
            return value ? fmt.formatDateTime(value) : '–';
        },
    },
};
