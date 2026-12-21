import { refreshWorkspaces } from '../../page/lo-workspace/nav';
import { authHeaders } from '../../../../ld-admin-design/api';
import * as fmt from '../../../../ld-admin-design/format';
import { isPrepaymentMethod } from '../../constants';
import * as invoiceDunningModel from './invoice-dunning';

const { Mixin } = Shopware;

/** Aktionen am Zahlungstor (admin-api.md 2, 5.3, 5.4): Route, Grund Pflicht, Knopfvariante. */
const ACTIONS = {
    release: { path: 'release', reasonRequired: true },
    withdraw: { path: 'withdraw', reasonRequired: true, critical: true },
    markPaid: { path: 'mark-paid', reasonRequired: true },
    remind: { path: 'remind', reasonRequired: false },
    resendInfo: { path: 'resend-info', reasonRequired: false },
    request: { path: 'request', reasonRequired: false },
};

/** Belegtyp der Zahlungsaufforderung (Pecunia, admin-api.md 5.5). */
const REQUEST_DOCUMENT_TYPE = 'ld_pecunia_payment_request';

/** Zahlungsstatus, bei denen das Geld da ist (gleich ArtworkGate::PAYMENT_DONE). */
const PAYMENT_DONE = ['paid', 'authorized', 'refunded_partially'];

/**
 * Bereich „Zahlung“ der Auftragsakte (KONZEPT E30 Zahlungstor, E32 Zahlungserinnerungen; admin-api.md 5.3, 5.4).
 * Zeigt, ob die Zahlung geklärt ist, seit wann sie aussteht, Freigaben von Hand und die Erinnerungsstufe.
 * Knöpfe nur mit Recht ld_ordo.payment_release (sonst deaktiviert mit Hinweis); jede Aktion fragt vorher nach,
 * Freigeben, Zurücknehmen und „Als bezahlt markieren“ nur mit Grund. Der Server prüft alles noch einmal.
 */
/** Pecunia installiert (Buchhaltung bucht Zahlungen, Recht `ld_pecunia.payment`)? */
function hasPecunia() {
    const bundles = Shopware.Context?.app?.config?.bundles || {};

    return Object.prototype.hasOwnProperty.call(bundles, 'LdPecunia');
}

export default {
    template: `
<mt-card :title="$tc('ld-ordo.payment.title')" position-identifier="lo-payment-gate" class="lo-payment-gate">
    <!-- Welle 5: Erklärung zum Zahlungstor steht eingeklappt im Abschnitt „Hilfe“ der Akte (DESIGN.md 7.31) -->

    <sw-skeleton v-if="!gate && !loadError" />
    <mt-banner v-else-if="loadError" variant="critical">{{ $tc('ld-ordo.payment.loadError') }}</mt-banner>
    <template v-else>
        <div class="lo-payment-gate__state">
            <ldd-status :state="statusState" :label="statusLabel" />
            <!-- G-36: Mahnstand der Rechnung aus Pecunia (forOrders, ab 1.3) -->
            <ldd-status v-if="invoiceDunning" :state="invoiceStatusState" :label="invoiceStatusLabel" />
            <ldd-chip
                v-if="gate.payment?.deferred"
                color="c1"
                icon="regular-clock"
                :label="$tc('ld-ordo.payment.deferredChip')"
                :title="$tc('ld-ordo.payment.deferredChipHelp')"
            />
        </div>
        <p v-if="!gate.payment" class="ldd-muted">{{ $tc('ld-ordo.payment.noPayment') }}</p>

        <dl class="lo-order-detail__facts lo-payment-gate__facts">
            <template v-if="gate.payment">
                <dt>{{ $tc('ld-ordo.payment.method') }}</dt>
                <dd>{{ gate.payment.methodName || gate.payment.technicalName || '–' }}</dd>
                <dt>{{ $tc('ld-ordo.payment.paymentState') }}</dt>
                <dd>{{ paymentStateName(gate.payment.state) }}</dd>
            </template>
            <template v-if="gate.release">
                <dt>{{ $tc('ld-ordo.payment.release') }}</dt>
                <dd>{{ byLine(gate.release) }}<div v-if="gate.release.reason" class="ldd-muted">{{ gate.release.reason }}</div></dd>
            </template>
            <template v-if="gate.markedPaid">
                <dt>{{ $tc('ld-ordo.payment.markedPaid') }}</dt>
                <dd>{{ byLine(gate.markedPaid) }}<div v-if="gate.markedPaid.reason" class="ldd-muted">{{ gate.markedPaid.reason }}</div></dd>
            </template>
            <template v-if="gate.withdrawal && !gate.release">
                <dt>{{ $tc('ld-ordo.payment.withdrawal') }}</dt>
                <dd>{{ byLine(gate.withdrawal) }}<div v-if="gate.withdrawal.reason" class="ldd-muted">{{ gate.withdrawal.reason }}</div></dd>
            </template>
            <template v-if="invoiceDunning">
                <template v-for="row in invoiceRows" :key="row.term">
                    <dt>{{ $tc('ld-ordo.payment.invoice.terms.' + row.term) }}</dt>
                    <dd>{{ $tc('ld-ordo.payment.invoice.' + row.key, 0, row.values) }}</dd>
                </template>
            </template>
            <template v-if="reminder && gate.payment && showPrepaymentReminder">
                <dt>{{ $tc('ld-ordo.payment.reminderLevel') }}</dt>
                <dd>
                    {{ reminderLevelText }}
                    <div class="ldd-muted">{{ $tc(reminder.automatic ? (canOpenSettings ? 'ld-ordo.payment.automaticOnSetup' : 'ld-ordo.payment.automaticOn') : 'ld-ordo.payment.automaticOff') }}</div>
                </dd>
                <dt>{{ $tc('ld-ordo.payment.reminderNext') }}</dt>
                <dd>{{ reminderNextText }}</dd>
            </template>
        </dl>

        <div v-if="showRequest" class="lo-payment-gate__request">
            <h4 class="lo-payment-gate__subtitle">
                {{ $tc('ld-ordo.payment.request.title') }}
                <sw-help-text :text="$tc('ld-ordo.payment.request.help')" />
            </h4>
            <template v-if="paymentRequest">
                <dl class="lo-order-detail__facts lo-payment-gate__facts">
                    <dt>{{ $tc('ld-ordo.payment.request.number') }}</dt>
                    <dd>{{ paymentRequest.documentNumber || '–' }}</dd>
                    <dt>{{ $tc('ld-ordo.payment.request.amount') }}</dt>
                    <dd class="lo-num lo-payment-gate__amount">{{ requestAmount }}</dd>
                    <dt>{{ $tc('ld-ordo.payment.request.createdAt') }}</dt>
                    <dd>
                        {{ formatDateTime(paymentRequest.createdAt) }}
                        <div class="ldd-muted">{{ $tc('ld-ordo.payment.request.source.' + (paymentRequest.source === 'manual' ? 'manual' : 'automatic')) }}</div>
                    </dd>
                    <dt>{{ $tc('ld-ordo.payment.request.count') }}</dt>
                    <dd>{{ $tc('ld-ordo.payment.request.countValue', paymentRequest.count || 1, { count: paymentRequest.count || 1 }) }}</dd>
                </dl>
                <!-- Welle 5: ohne Leserecht auf Belege keine Knöpfe (statt grau) -->
                <div v-if="paymentRequest.documentId && canReadDocument" class="lo-payment-gate__documents">
                    <mt-button size="small" variant="secondary" :disabled="isDocumentBusy" @click="openDocument(false)">
                        <mt-icon name="regular-file-text" size="16px" />
                        {{ $tc('ld-ordo.payment.request.open') }}
                    </mt-button>
                    <mt-button size="small" variant="secondary" :disabled="isDocumentBusy" @click="openDocument(true)">
                        <mt-icon name="regular-cloud-download" size="16px" />
                        {{ $tc('ld-ordo.payment.request.download') }}
                    </mt-button>
                </div>
            </template>
            <p v-else class="ldd-muted">{{ $tc('ld-ordo.payment.request.none') }}</p>
        </div>
        <p v-else-if="gate.payment && requestTypeAvailable === false" class="ldd-muted lo-payment-gate__request-missing">
            {{ $tc('ld-ordo.payment.request.unavailable') }}
        </p>

        <div v-if="gate.release && !gate.withdrawable && gate.blockingPositions?.length" class="lo-payment-gate__blocking">
            <mt-banner variant="info">
                {{ $tc('ld-ordo.payment.blocking') }}
                <ul>
                    <li v-for="position in gate.blockingPositions" :key="position.positionId">
                        <template v-if="positionNumbers[position.lineItemId]">{{ positionNumbers[position.lineItemId] }} · </template>„{{ position.label }}“ – {{ stateNames[position.state] || position.state }}
                    </li>
                </ul>
            </mt-banner>
        </div>

        <mt-banner v-if="gate.payment && !paymentDone && !visibleActions.length" variant="info" class="lo-payment-gate__noright">
            {{ $tc('ld-ordo.payment.noRight') }}
        </mt-banner>

        <div v-if="visibleActions.length" class="lo-payment-gate__buttons">
            <span v-for="action in visibleActions" :key="action.key" class="lo-payment-gate__button">
                <span v-tooltip="{ message: action.tooltip || '', disabled: !action.tooltip }">
                    <mt-button
                        :variant="action.primary ? 'primary' : 'secondary'"
                        size="small"
                        :disabled="isBusy || action.disabled"
                        @click="open(action.key)"
                    >
                        {{ $tc('ld-ordo.payment.actions.' + actionSnippet(action.key) + '.button') }}
                    </mt-button>
                </span>
                <sw-help-text :text="$tc('ld-ordo.payment.actions.' + actionSnippet(action.key) + '.help')" />
            </span>
        </div>
    </template>

    <sw-modal v-if="pending" :title="$tc('ld-ordo.payment.actions.' + actionSnippet(pending) + '.button')" variant="small" @modal-close="close">
        <p>{{ $tc('ld-ordo.payment.actions.' + actionSnippet(pending) + '.confirm') }}</p>
        <mt-banner v-if="pending === 'request' && paymentRequest" variant="attention" class="lo-payment-gate__replace">
            {{ $tc('ld-ordo.payment.request.replace', 0, { number: paymentRequest.documentNumber || '–' }) }}
        </mt-banner>
        <mt-textarea
            v-model="reason"
            :label="$tc(pendingAction.reasonRequired ? 'ld-ordo.payment.reasonRequired' : 'ld-ordo.payment.reasonOptional')"
            :help-text="$tc('ld-ordo.payment.actions.' + actionSnippet(pending) + '.reasonHelp')"
            :placeholder="$tc('ld-ordo.payment.actions.' + actionSnippet(pending) + '.reasonPlaceholder')"
            :required="pendingAction.reasonRequired"
        />
        <template #modal-footer>
            <mt-button variant="secondary" size="small" @click="close">{{ $tc('global.default.cancel') }}</mt-button>
            <mt-button
                :variant="pendingAction.critical ? 'critical' : 'primary'"
                size="small"
                :disabled="!canSubmit"
                :is-loading="isBusy"
                @click="submit"
            >
                {{ $tc('ld-ordo.payment.actions.' + actionSnippet(pending) + '.submit') }}
            </mt-button>
        </template>
    </sw-modal>
</mt-card>`,

    inject: ['acl', 'repositoryFactory'],

    mixins: [Mixin.getByName('notification'), Mixin.getByName('lo-edit')],

    emits: ['changed'],

    props: {
        ordoOrderId: { type: String, required: true },
        orderDate: { type: String, default: null },
        /** ld_ordo_order.paymentRequest (Vertrag 1.8, 5.5): letzte Zahlungsaufforderung oder null. */
        paymentRequest: { type: Object, default: null },
        stateNames: { type: Object, default: () => ({}) },
        /** „Best.-Nr. - Pos.“ je orderLineItemId (Vertrag 1.9, 5.6), aus der Akte. */
        positionNumbers: { type: Object, default: () => ({}) },
    },

    data() {
        return { gate: null, loadError: false, pending: null, reason: '', isBusy: false, requestTypeAvailable: null, isDocumentBusy: false };
    },

    computed: {
        canRelease() {
            return this.loCanEdit && this.acl.can('ld_ordo.payment_release');
        },
        /**
         * Welle 1 O4 (Vertrag 1.27, 5.3, Bruch vom Benutzer freigegeben 14.12.): „Als bezahlt markieren“ nur Chef oder Buchhaltung
         * (`ld_pecunia.payment`; ohne Pecunia wie bisher `ld_ordo.payment_release`). Der Kundenservice gibt nur frei (auch auf Nachweis).
         */
        canBook() {
            if (this.acl.can('ld_ordo.chef') || this.acl.can('ld_pecunia.payment')) {
                return true;
            }
            return !hasPecunia() && this.canRelease;
        },
        /** Welle 1 O15: Hinweis auf die Plugin-Einstellungen nur für Benutzer, die sie öffnen dürfen. */
        canOpenSettings() {
            return this.acl.can('system.plugin_maintain') || this.acl.can('system_config:update');
        },
        /** Erinnerung, Zahlungsinformation, Zahlungsaufforderung: Kundenservice, Buchhaltung und Chef. */
        canRemind() {
            return this.canRelease || this.canBook;
        },
        canReadDocument() {
            return this.acl.can('document:read');
        },
        /**
         * Block „Zahlungsaufforderung“: mit vorhandenem Beleg immer; sonst nur, wenn der Belegtyp da ist (Pecunia)
         * oder sich das nicht lesen lässt (dann entscheidet der Server beim Erzeugen).
         */
        showRequest() {
            return !!this.paymentRequest || (!!this.gate?.payment && this.requestTypeAvailable !== false);
        },
        requestAmount() {
            const request = this.paymentRequest;
            if (!request || request.amount === undefined || request.amount === null) {
                return '–';
            }
            return fmt.formatMoney(Number(request.amount), { currency: request.currencyIsoCode || null });
        },
        reminder() {
            return this.gate?.reminder || null;
        },
        paymentDone() {
            return PAYMENT_DONE.includes(this.gate?.payment?.state);
        },
        /**
         * Seit wann die Zahlung aussteht: Bestelldatum, auch nach „Freigabe zurücknehmen“ (die Rücknahme beendet nur
         * die Freigabe von Hand, die Zahlung stand schon vorher aus). Einen Wechsel in den Zahlungsweg (z. B. neue
         * Zahlart im Kundenkonto) liefert die API nicht; dafür bräuchte GET …/payment ein eigenes Datum vom Kern.
         */
        waitingSince() {
            return this.orderDate;
        },
        /** G-36: Mahnstand der Rechnung (Pecunia 1.3, nur mit Recht) oder null. */
        invoiceDunning() {
            return this.gate?.invoiceDunning || null;
        },
        /** Rechnung offen und Mahnwesen läuft: dann nie „Zahlung geklärt“ (G-36). */
        invoiceDunningActive() {
            return invoiceDunningModel.isDunning(this.invoiceDunning);
        },
        invoiceStatusState() {
            return invoiceDunningModel.statusState(this.invoiceDunning);
        },
        invoiceStatusLabel() {
            const text = invoiceDunningModel.statusText(this.invoiceDunning);
            return this.$tc(`ld-ordo.payment.invoice.${text.key}`, 0, text.values);
        },
        invoiceRows() {
            return invoiceDunningModel.rows(this.invoiceDunning, {
                day: (value) => (value ? this.formatDate(value) : ''),
                money: (value) => fmt.formatMoney(Number(value)),
            });
        },
        /** Ordos Vorkasse-Erinnerungen nur zeigen, wenn es keine Rechnung mit Mahnstand gibt oder schon eine verschickt ist. */
        showPrepaymentReminder() {
            return !this.invoiceDunning || (this.reminder?.level || 0) > 0;
        },
        statusState() {
            if (!this.gate.payment) {
                return 'off';
            }
            if (this.gate.cleared && this.invoiceDunningActive) {
                return 'warn';
            }
            return this.gate.cleared ? 'ok' : 'warn';
        },
        statusLabel() {
            if (!this.gate.payment) {
                return this.$tc('ld-ordo.payment.stateUnknown');
            }
            if (!this.gate.cleared) {
                return this.$tc('ld-ordo.payment.waiting', 0, { since: this.formatDate(this.waitingSince) });
            }
            const reasonKey = `ld-ordo.payment.reasons.${this.gate.reason}`;
            if (this.invoiceDunningActive) {
                // G-36: Das Tor ist offen (Produktion läuft), die Rechnung aber nicht bezahlt
                return this.$tc('ld-ordo.payment.gateOpenUnpaid', 0, {
                    reason: this.$te(reasonKey) ? this.$tc(reasonKey) : (this.gate.reason || ''),
                    at: this.formatDate(this.gate.at),
                });
            }
            return this.$tc('ld-ordo.payment.cleared', 0, {
                reason: this.$te(reasonKey) ? this.$tc(reasonKey) : (this.gate.reason || ''),
                at: this.formatDate(this.gate.at),
            });
        },
        reminderLevelText() {
            const level = this.reminder?.level || 0;
            if (!level) {
                return this.$tc('ld-ordo.payment.levelNone');
            }
            return this.$tc(`ld-ordo.payment.level${level >= 2 ? 2 : 1}`, 0, { at: this.formatDateTime(this.reminder.lastAt) });
        },
        reminderNextText() {
            const next = this.reminder?.next;
            if (!this.gate.cleared && this.reminder && !this.reminder.automatic) {
                // Automatik aus: GET …/payment rechnet `next` trotzdem aus, es geht aber nichts automatisch raus
                return this.$tc('ld-ordo.payment.nextNoneOff');
            }
            if (next) {
                return this.$tc(next.level >= 2 ? 'ld-ordo.payment.nextFinal' : 'ld-ordo.payment.nextFirst', 0, {
                    at: this.formatDateTime(next.dueAt),
                });
            }
            if (this.gate.cleared) {
                return this.$tc(this.invoiceDunningActive ? 'ld-ordo.payment.nextNoneInvoice' : 'ld-ordo.payment.nextNoneCleared');
            }
            if ((this.reminder?.level || 0) >= 2) {
                return this.$tc('ld-ordo.payment.nextNoneFinal');
            }
            return this.$tc('ld-ordo.payment.nextNone');
        },
        /**
         * Knöpfe je Lage (wie der Server sie zulässt). Ohne Recht bleiben sie sichtbar, aber deaktiviert.
         * „Freigabe zurücknehmen“ ist mit blockierenden Positionen deaktiviert und erklärt sie im Tooltip.
         */
        visibleActions() {
            const gate = this.gate;
            if (!gate?.payment) {
                return [];
            }
            // Welle 1 O12: Knöpfe ohne Recht ausblenden statt grau
            const noRight = null;
            const actions = [];
            if (!gate.cleared && this.canRelease) {
                actions.push({ key: 'release', primary: true, tooltip: noRight });
            }
            if (gate.release && this.canRelease) {
                const blocked = !gate.withdrawable;
                actions.push({
                    key: 'withdraw',
                    disabled: blocked,
                    tooltip: noRight || (blocked ? this.$tc('ld-ordo.payment.withdrawBlocked', 0, { positions: this.blockingText }) : null),
                });
            }
            if (!this.paymentDone && this.canBook) {
                actions.push({ key: 'markPaid', primary: !this.canRelease, tooltip: noRight });
            }
            if (!gate.cleared && this.canRemind) {
                actions.push({ key: 'remind', tooltip: noRight });
            }
            if (!this.paymentDone && this.canRemind) {
                actions.push({ key: 'resendInfo', tooltip: noRight });
            }
            if (!this.paymentDone && this.showRequest && this.canRemind) {
                actions.push({ key: 'request', tooltip: noRight });
            }
            return actions;
        },
        /** G-14: Erinnerung heißt nur bei Vorkasse „Vorkasse-Erinnerung“, sonst „Zahlungserinnerung“ (z. B. Testzahlung, PayPal). */
        isPrepayment() {
            return isPrepaymentMethod(this.gate?.payment?.technicalName);
        },
        blockingText() {
            return (this.gate?.blockingPositions || [])
                .map((position) => [this.positionNumbers[position.lineItemId], `„${position.label}“`].filter(Boolean).join(' '))
                .join(', ');
        },
        pendingAction() {
            return ACTIONS[this.pending] || {};
        },
        canSubmit() {
            return !this.isBusy && !!this.pending && (!this.pendingAction.reasonRequired || this.reason.trim() !== '');
        },
        httpClient() {
            return Shopware.Application.getContainer('init').httpClient;
        },
        headers() {
            return authHeaders();
        },
        baseUrl() {
            return `/_action/ld-ordo/order/${this.ordoOrderId}/payment`;
        },
    },

    watch: {
        ordoOrderId() {
            this.load();
        },
    },

    created() {
        this.load();
        this.loadRequestType();
    },

    methods: {
        actionSnippet(key) {
            return key === 'remind' && !this.isPrepayment ? 'remindPayment' : key;
        },

        async load() {
            this.loadError = false;
            try {
                const { data } = await this.httpClient.get(this.baseUrl, { headers: this.headers });
                this.gate = data;
            } catch {
                this.loadError = true;
            }
        },

        /** Gibt es den Belegtyp der Zahlungsaufforderung (Pecunia)? null = unbekannt (z. B. ohne Leserecht). */
        async loadRequestType() {
            if (!this.acl.can('document_type:read')) {
                return;
            }
            try {
                const criteria = new Shopware.Data.Criteria(1, 1);
                criteria.addFilter(Shopware.Data.Criteria.equals('technicalName', REQUEST_DOCUMENT_TYPE));
                const result = await this.repositoryFactory.create('document_type').searchIds(criteria);
                this.requestTypeAvailable = result.total > 0;
            } catch {
                this.requestTypeAvailable = null;
            }
        },

        /** Beleg über Shopwares Dokument-Route öffnen bzw. herunterladen (deepLinkCode aus dem Dokument). */
        async openDocument(download) {
            const documentId = this.paymentRequest?.documentId;
            if (!documentId) {
                return;
            }
            const popup = download ? null : window.open('', '_blank');
            this.isDocumentBusy = true;
            try {
                const document = await this.repositoryFactory.create('document').get(documentId);
                if (!document?.deepLinkCode) {
                    throw new Error('missing');
                }
                const response = await this.httpClient.get(
                    `/_action/document/${documentId}/${document.deepLinkCode}?fileType=pdf${download ? '&download=1' : ''}`,
                    { headers: this.headers, responseType: 'blob' },
                );
                if (!response?.data?.size) {
                    throw new Error('empty');
                }
                const url = window.URL.createObjectURL(response.data);
                if (download) {
                    const link = window.document.createElement('a');
                    link.href = url;
                    link.download = `${this.paymentRequest.documentNumber || 'zahlungsaufforderung'}.pdf`;
                    link.click();
                    window.setTimeout(() => window.URL.revokeObjectURL(url), 10000);
                } else if (popup) {
                    popup.location.href = url;
                } else {
                    window.open(url, '_blank');
                }
            } catch {
                popup?.close();
                this.createNotificationError({ message: this.$tc('ld-ordo.payment.request.documentError') });
            } finally {
                this.isDocumentBusy = false;
            }
        },

        open(key) {
            // Testtag 15.12.: Recht je Knopf wie in visibleActions (Buchhaltung bucht ohne ld_ordo.payment_release)
            if (!this.visibleActions.some((action) => action.key === key && !action.disabled)) {
                return;
            }
            this.reason = '';
            this.pending = key;
        },

        close() {
            if (!this.isBusy) {
                this.pending = null;
            }
        },

        async submit() {
            const key = this.pending;
            this.isBusy = true;
            try {
                const { data } = await this.httpClient.post(
                    `${this.baseUrl}/${ACTIONS[key].path}`,
                    { reason: this.reason.trim() || null },
                    { headers: this.headers },
                );
                this.gate = data;
                this.pending = null;
                this.createNotificationSuccess({ message: this.$tc(`ld-ordo.payment.actions.${this.actionSnippet(key)}.done`) });
                refreshWorkspaces();
                this.$emit('changed');
            } catch (error) {
                this.createNotificationError({
                    message: error?.response?.data?.errors?.[0]?.detail || this.$tc('ld-ordo.payment.error'),
                });
            } finally {
                this.isBusy = false;
            }
        },

        paymentStateName(state) {
            const key = `ld-ordo.payment.states.${state}`;
            return this.$te(key) ? this.$tc(key) : (state || '–');
        },

        byLine(entry) {
            return this.$tc('ld-ordo.payment.byLine', 0, {
                at: this.formatDateTime(entry.at),
                user: entry.userName || this.$tc('ld-ordo.detail.automatic'),
            });
        },

        formatDate(value) {
            return value ? fmt.formatDate(value) : '–';
        },

        formatDateTime(value) {
            return value ? fmt.formatDateTime(value) : '–';
        },
    },
};
