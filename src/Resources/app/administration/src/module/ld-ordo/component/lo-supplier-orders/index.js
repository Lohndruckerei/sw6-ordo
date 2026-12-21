import { refreshWorkspaces } from '../../page/lo-workspace/nav';
import { authHeaders } from '../../../../ld-admin-design/api';
import * as fmt from '../../../../ld-admin-design/format';
import { knownReference, nonSandboxCodes, replyValid } from './reply';

const { Mixin } = Shopware;

/**
 * Lieferantenbestellungen in der Akte (KONZEPT E16/E17): je Lieferant die offenen Positionen, Vorschau und Senden
 * per Knopf (erst wenn alle freigegeben sind, sonst Teilbestellung der freigegebenen), darunter die gesendeten
 * bzw. fehlgeschlagenen Bestellungen mit Ergebnis.
 */
export default {
    template: `
<mt-card :title="$tc('ld-ordo.supplierOrders.title')" position-identifier="lo-supplier-orders" class="lo-supplier-orders">
    <sw-skeleton v-if="!plan" />
    <template v-else>
        <mt-banner v-if="!plan.available" variant="attention">{{ $tc('ld-ordo.supplierOrders.unavailable') }}</mt-banner>
        <mt-banner v-else-if="plan.autoSend" variant="info">{{ $tc('ld-ordo.supplierOrders.autoSendOn') }}</mt-banner>

        <div v-for="group in plan.groups" :key="group.supplierId" class="lo-supplier-orders__group">
            <div class="lo-supplier-orders__head">
                <div>
                    <strong>{{ group.supplierName || group.supplierId }}</strong>
                    <span class="ldd-muted"> · {{ $tc('ld-ordo.supplierOrders.released', { released: group.released, total: group.positions.length }) }}</span>
                </div>
                <div v-if="canSend && plan.available" class="lo-supplier-orders__buttons">
                    <mt-button variant="secondary" :disabled="isBusy" @click="preview(group)">{{ $tc('ld-ordo.supplierOrders.preview') }}</mt-button>
                    <mt-button
                        v-if="!group.complete && group.released > 0"
                        variant="secondary"
                        :disabled="isBusy"
                        @click="confirm(group, true)"
                    >
                        {{ $tc('ld-ordo.supplierOrders.sendPartial') }}
                    </mt-button>
                    <mt-button
                        variant="primary"
                        :disabled="isBusy || !group.complete"
                        :title="group.complete ? '' : $tc('ld-ordo.supplierOrders.notComplete')"
                        @click="confirm(group, false)"
                    >
                        {{ $tc('ld-ordo.supplierOrders.send') }}
                    </mt-button>
                </div>
            </div>
            <ul class="lo-supplier-orders__positions">
                <li v-for="position in group.positions" :key="position.positionId">
                    <ldd-status :state="position.released ? 'ok' : 'warn'" :label="stateName(position.state)" />
                    {{ position.quantity }} × {{ position.label }}
                </li>
            </ul>
        </div>
        <div v-if="plan.internal && plan.internal.length" class="lo-supplier-orders__group lo-supplier-orders__internal">
            <div class="lo-supplier-orders__head">
                <div>
                    <strong>{{ $tc('ld-ordo.supplierOrders.internalTitle') }}</strong>
                    <span class="ldd-muted"> · {{ $tc('ld-ordo.supplierOrders.internalHint') }}</span>
                </div>
            </div>
            <ul class="lo-supplier-orders__positions">
                <li v-for="position in plan.internal" :key="position.positionId">
                    <ldd-status :state="position.released ? 'ok' : 'warn'" :label="stateName(position.state)" />
                    {{ position.quantity }} × {{ position.label }}
                </li>
            </ul>
        </div>
        <p v-if="!plan.groups.length && !(plan.internal && plan.internal.length)" class="ldd-muted">{{ $tc('ld-ordo.supplierOrders.nothingOpen') }}</p>

        <table v-if="plan.orders.length" class="lo-order-detail__positions lo-supplier-orders__sent">
            <thead>
                <tr>
                    <th>{{ $tc('ld-ordo.supplierOrders.columnNumber') }}</th>
                    <th>{{ $tc('ld-ordo.supplierOrders.columnStatus') }}</th>
                    <th>{{ $tc('ld-ordo.supplierOrders.columnInterface') }}</th>
                    <th>{{ $tc('ld-ordo.supplierOrders.columnDelivery') }}</th>
                    <th>{{ $tc('ld-ordo.supplierOrders.columnWhen') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="order in plan.orders" :key="order.id">
                    <td>
                        <strong>{{ order.number }}</strong>
                        <div class="ldd-muted">{{ order.supplierName }} · {{ $tc('ld-ordo.supplierOrders.positions', order.positions, { count: order.positions }) }}<template v-if="order.partial"> · {{ $tc('ld-ordo.supplierOrders.partial') }}</template><template v-if="order.cancelledPositions && order.status !== 'cancelled'"> · {{ $tc('ld-ordo.supplierOrders.cancelledPositions', order.cancelledPositions, { count: order.cancelledPositions }) }}</template></div>
                    </td>
                    <td>
                        <ldd-status :state="['sent', 'confirmed'].includes(order.status) ? 'ok' : 'err'" :label="$tc('ld-ordo.supplierOrders.status.' + order.status)" />
                        <div class="ldd-muted">{{ order.resultMessage }}</div>
                        <div v-if="order.supplierReference" class="ldd-muted">{{ $tc('ld-ordo.supplierOrders.reference', 0, { reference: order.supplierReference }) }}</div>
                        <div v-for="(reply, index) in (order.replies || []).filter((r) => r.type !== 'confirmation')" :key="index" class="ldd-muted">
                            {{ reply.type === 'shipment'
                                ? $tc('ld-ordo.supplierOrders.tracking', 0, { text: [reply.carrier, (reply.trackingCodes || []).join(', ')].filter(Boolean).join(': ') || '–' })
                                : $tc('ld-ordo.supplierOrders.rejected', 0, { text: reply.errorText || reply.errorCode || '–' }) }}
                        </div>
                    </td>
                    <td>
                        {{ order.interfaceName || '–' }}
                        <div v-if="canReply(order)">
                            <mt-button size="small" variant="secondary" @click="openReply(order)">{{ $tc('ld-ordo.supplierOrders.reply.open') }}</mt-button>
                        </div>
                    </td>
                    <td>
                        {{ formatDate(order.deliveryDate) }}
                        <div v-if="order.confirmedDeliveryDate" class="ldd-muted">{{ $tc('ld-ordo.supplierOrders.confirmedDelivery', 0, { date: formatDate(order.confirmedDeliveryDate) }) }}</div>
                    </td>
                    <td>{{ formatDateTime(order.sentAt || order.createdAt) }}<div class="ldd-muted">{{ order.userName || $tc('ld-ordo.detail.automatic') }}</div></td>
                </tr>
            </tbody>
        </table>
    </template>

    <sw-modal v-if="pending" :title="pending.mode === 'preview' ? $tc('ld-ordo.supplierOrders.preview') : $tc('ld-ordo.supplierOrders.send')" @modal-close="pending = null">
        <sw-skeleton v-if="!pending.preview" />
        <template v-else>
            <p v-if="pending.mode === 'send'">{{ $tc(pending.partial ? 'ld-ordo.supplierOrders.confirmPartial' : 'ld-ordo.supplierOrders.confirm', { supplier: pending.group.supplierName }) }}</p>
            <dl class="lo-order-detail__facts">
                <dt>{{ $tc('ld-ordo.supplierOrders.columnNumber') }}</dt><dd>{{ pending.preview.number }}</dd>
                <dt>{{ $tc('ld-ordo.supplierOrders.columnInterface') }}</dt><dd>{{ pending.preview.interfaceName || $tc('ld-ordo.supplierOrders.noInterface') }}</dd>
                <dt>{{ $tc('ld-ordo.supplierOrders.columnDelivery') }}</dt><dd>{{ formatDate(pending.preview.data?.deliveryDate) }}</dd>
                <dt>{{ $tc('ld-ordo.supplierOrders.address') }}</dt><dd>{{ address(pending.preview.data?.shippingAddress) }}</dd>
            </dl>
            <table class="lo-order-detail__positions">
                <thead><tr>
                    <th>{{ $tc('ld-ordo.detail.columnPosition') }}</th>
                    <th>{{ $tc('ld-ordo.supplierOrders.supplierNumber') }}</th>
                    <th class="lo-num">{{ $tc('ld-ordo.detail.columnQuantity') }}</th>
                </tr></thead>
                <tbody>
                    <tr v-for="item in pending.preview.data?.items || []" :key="item.orderLineItemId">
                        <td>{{ item.label }}<div v-for="option in item.options || []" :key="option" class="ldd-muted">{{ option }}</div></td>
                        <td>{{ item.supplierProductNumber || '–' }}</td>
                        <td class="lo-num">{{ item.quantity }}</td>
                    </tr>
                </tbody>
            </table>
        </template>
        <template #modal-footer>
            <mt-button variant="secondary" size="small" @click="pending = null">{{ $tc(pending.mode === 'send' ? 'global.default.cancel' : 'global.default.close') }}</mt-button>
            <mt-button v-if="pending.mode === 'send'" variant="primary" size="small" :disabled="isBusy || !pending.preview" @click="send">
                {{ $tc('ld-ordo.supplierOrders.sendNow') }}
            </mt-button>
        </template>
    </sw-modal>
    <!-- Testtag B18 (Vertrag 1.38, 5.22): Antwort eines Lieferanten von Hand erfassen -->
    <sw-modal v-if="reply" :title="$tc('ld-ordo.supplierOrders.reply.title', 0, { number: reply.order.number })" @modal-close="reply = null">
        <ldd-help-hint :title="$tc('ld-ordo.supplierOrders.reply.hintTitle')">{{ $tc('ld-ordo.supplierOrders.reply.hint') }}</ldd-help-hint>
        <mt-select
            v-model="reply.kind"
            :label="$tc('ld-ordo.supplierOrders.reply.kind')"
            :options="kindOptions"
            :help-text="$tc('ld-ordo.supplierOrders.reply.kindHelp')"
        />
        <template v-if="reply.kind === 'shipment'">
            <mt-text-field v-model="reply.carrier" required :label="$tc('ld-ordo.supplierOrders.reply.carrier')" :placeholder="$tc('ld-ordo.supplierOrders.reply.carrierPlaceholder')" :help-text="$tc('ld-ordo.supplierOrders.reply.carrierHelp')" />
            <mt-textarea v-model="reply.trackingCodes" :label="$tc('ld-ordo.supplierOrders.reply.trackingCodes')" :help-text="$tc('ld-ordo.supplierOrders.reply.trackingCodesHelp')" />
            <!-- G-10/V-6: Testlieferant (Sandbox) nur mit TEST-Nummern; echte Nummern sind gesperrt (Server prüft auch) -->
            <mt-banner v-if="sandboxCodes.length" variant="critical">{{ $tc('ld-ordo.supplierOrders.reply.sandboxCodes', 0, { codes: sandboxCodes.join(', ') }) }}</mt-banner>
            <table v-if="reply.items.length" class="lo-order-detail__positions">
                <thead><tr>
                    <th>{{ $tc('ld-ordo.detail.columnPosition') }}</th>
                    <th class="lo-num">{{ $tc('ld-ordo.supplierOrders.reply.ordered') }}</th>
                    <th class="lo-num">{{ $tc('ld-ordo.supplierOrders.reply.shipped') }}</th>
                </tr></thead>
                <tbody>
                    <tr v-for="item in reply.items" :key="item.lineItemId">
                        <td>{{ item.label }}</td>
                        <td class="lo-num">{{ item.ordered }}</td>
                        <td class="lo-num"><mt-number-field v-model="item.quantity" :min="0" number-type="int" size="small" /></td>
                    </tr>
                </tbody>
            </table>
            <p class="ldd-muted">{{ $tc('ld-ordo.supplierOrders.reply.partialHelp') }}</p>
        </template>
        <ldd-date-field
            v-if="reply.kind === 'delivery_date' || reply.kind === 'confirmation'"
            v-model="reply.deliveryDate"
            date-type="date"
            :label="$tc('ld-ordo.supplierOrders.reply.deliveryDate')"
            :required="reply.kind === 'delivery_date'"
        />
        <mt-text-field v-if="reply.kind !== 'problem'" v-model="reply.reference" :label="$tc('ld-ordo.supplierOrders.reply.reference')" :help-text="$tc('ld-ordo.supplierOrders.reply.referenceHelp')" />
        <mt-textarea v-if="reply.kind === 'problem'" v-model="reply.errorText" :label="$tc('ld-ordo.supplierOrders.reply.errorText')" required />
        <mt-textarea v-model="reply.note" :label="$tc('ld-ordo.supplierOrders.reply.note')" />
        <mt-banner v-if="reply.error" variant="critical">{{ reply.error }}</mt-banner>
        <template #modal-footer>
            <mt-button variant="secondary" size="small" @click="reply = null">{{ $tc('global.default.cancel') }}</mt-button>
            <mt-button variant="primary" size="small" :disabled="isBusy || !replyValid" :is-loading="isBusy" @click="saveReply">
                {{ $tc('ld-ordo.supplierOrders.reply.save') }}
            </mt-button>
        </template>
    </sw-modal>
</mt-card>`,

    inject: ['acl'],

    mixins: [Mixin.getByName('notification'), Mixin.getByName('lo-edit')],

    emits: ['changed'],

    props: {
        ordoOrderId: { type: String, required: true },
        stateNames: { type: Object, default: () => ({}) },
    },

    data() {
        return { plan: null, pending: null, isBusy: false, reply: null, replyAccess: { available: false, allowed: false } };
    },

    computed: {
        canSend() {
            return this.loCanEdit && this.acl.can('ld_ordo.editor');
        },
        httpClient() {
            return Shopware.Application.getContainer('init').httpClient;
        },
        headers() {
            return authHeaders();
        },
        kindOptions() {
            return ['shipment', 'confirmation', 'delivery_date', 'problem'].map((value) => ({ value, label: this.$tc(`ld-ordo.supplierOrders.reply.kinds.${value}`) }));
        },
        replyValid() {
            return replyValid(this.reply) && this.sandboxCodes.length === 0;
        },
        sandboxCodes() {
            return this.reply?.kind === 'shipment' ? nonSandboxCodes(this.reply.order, this.reply.trackingCodes) : [];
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
            const { data } = await this.httpClient.get(`/_action/ld-ordo/order/${this.ordoOrderId}/supplier-orders`, { headers: this.headers });
            this.plan = data;
            if (!this.replyAccess.loaded) {
                try {
                    const access = await this.httpClient.get('/_action/ld-ordo/supplier-reply/available', { headers: this.headers });
                    this.replyAccess = { ...access.data, loaded: true };
                } catch {
                    this.replyAccess = { available: false, allowed: false, loaded: true };
                }
            }
        },

        canReply(order) {
            return this.loCanEdit && this.replyAccess.available && this.replyAccess.allowed && ['sent', 'confirmed'].includes(order.status);
        },

        openReply(order) {
            const items = (order.payload?.items || []).filter((item) => item.orderLineItemId).map((item) => ({
                lineItemId: item.orderLineItemId, label: item.label, ordered: item.quantity, quantity: item.quantity,
            }));
            this.reply = { order, kind: 'shipment', carrier: '', trackingCodes: '', reference: knownReference(order), deliveryDate: null, errorText: '', note: '', items, error: null };
        },

        async saveReply() {
            const r = this.reply;
            const body = { kind: r.kind, reference: r.reference, note: r.note, carrier: r.carrier, trackingCodes: r.trackingCodes, errorText: r.errorText,
                deliveryDate: r.deliveryDate ? String(r.deliveryDate).slice(0, 10) : null };
            // Teilversand nur, wenn eine Menge von der bestellten abweicht; sonst gilt die Meldung für die ganze Bestellung
            if (r.kind === 'shipment' && r.items.some((item) => Number(item.quantity) !== Number(item.ordered))) {
                body.positions = r.items.filter((item) => Number(item.quantity) > 0).map((item) => ({ lineItemId: item.lineItemId, quantity: Number(item.quantity) }));
            }
            this.isBusy = true;
            r.error = null;
            try {
                const { data } = await this.httpClient.post(`/_action/ld-ordo/supplier-order/${r.order.id}/reply`, body, { headers: this.headers });
                if (data.status === 'unmatched' || data.status === 'error') {
                    r.error = data.error || this.$tc('ld-ordo.supplierOrders.reply.notMatched');
                    return;
                }
                this.createNotificationSuccess({ message: this.$tc(data.status === 'duplicate' ? 'ld-ordo.supplierOrders.reply.duplicate' : 'ld-ordo.supplierOrders.reply.saved') });
                this.reply = null;
                await this.load();
                refreshWorkspaces();
                this.$emit('changed');
            } catch (error) {
                r.error = error?.response?.data?.errors?.[0]?.detail || this.$tc('ld-ordo.supplierOrders.error');
            } finally {
                this.isBusy = false;
            }
        },

        releasedIds(group) {
            return group.positions.filter((position) => position.released).map((position) => position.positionId);
        },

        url(group, mode) {
            return `/_action/ld-ordo/order/${this.ordoOrderId}/supplier/${group.supplierId}/${mode}`;
        },

        async loadPreview(group, positionIds) {
            try {
                const { data } = await this.httpClient.post(this.url(group, 'preview'), { positionIds }, { headers: this.headers });
                this.pending = { ...this.pending, preview: data };
            } catch (error) {
                this.pending = null;
                this.createNotificationError({ message: error?.response?.data?.errors?.[0]?.detail || this.$tc('ld-ordo.supplierOrders.error') });
            }
        },

        preview(group) {
            this.pending = { mode: 'preview', group, preview: null };
            this.loadPreview(group, null);
        },

        confirm(group, partial) {
            const positionIds = partial ? this.releasedIds(group) : null;
            this.pending = { mode: 'send', group, partial, positionIds, preview: null };
            this.loadPreview(group, positionIds);
        },

        async send() {
            const { group, positionIds } = this.pending;
            this.isBusy = true;
            try {
                const { data } = await this.httpClient.post(this.url(group, 'send'), { positionIds }, { headers: this.headers });
                if (data.success) {
                    this.createNotificationSuccess({ message: this.$tc('ld-ordo.supplierOrders.sent', { number: data.number, message: data.message }) });
                } else {
                    this.createNotificationError({ message: this.$tc('ld-ordo.supplierOrders.failed', { number: data.number, message: data.message }) });
                }
                this.pending = null;
                await this.load();
                refreshWorkspaces();
                this.$emit('changed');
            } catch (error) {
                this.createNotificationError({ message: error?.response?.data?.errors?.[0]?.detail || this.$tc('ld-ordo.supplierOrders.error') });
            } finally {
                this.isBusy = false;
            }
        },

        stateName(technicalName) {
            return this.stateNames[technicalName] || technicalName;
        },

        address(value) {
            if (!value) {
                return '–';
            }
            return [value.company, value.name, value.street, `${value.zipcode || ''} ${value.city || ''}`.trim(), value.country]
                .filter(Boolean).join(', ');
        },

        formatDate(value) {
            return value ? fmt.formatDate(value) : '–';
        },

        formatDateTime(value) {
            return value ? fmt.formatDateTime(value) : '–';
        },
    },
};
