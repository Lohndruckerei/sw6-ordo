import './lo-position-deviations.scss';
import { apiErrorText, authHeaders } from '../../../../ld-admin-design/api';
import * as fmt from '../../../../ld-admin-design/format';
import { decideBody, decisionState, deviationLock, deviationsFor, textOf } from './deviation-model';

const { Mixin } = Shopware;

/** Abweichungen einer Akte, einmal je Akte geladen und von allen Positionen geteilt (eine Anfrage, 5.35.3). */
const cache = new Map();
const CACHE_MS = 10000;

/** Nach einer Entscheidung oder Nachberechnung alle Abschnitte derselben Akte neu laden. */
const EVENT = 'lo-deviations-changed';

/**
 * Abweichungen von der Bestellung je Position (Vertrag 1.53, admin-api.md 5.35): was bestellt war, was die Produktion geändert hat, und
 * die drei Knöpfe **„Hinweis“** (Vorgabe: Text auf Rechnung und Lieferschein), **„Nachberechnen“** (vorhandener Dialog, vorbelegt mit
 * `kind: deviation`, Text, Position und Abweichung) und **„Stillschweigend“** (nur intern). Der Hinweistext ist änderbar und wird mit der
 * Entscheidung gespeichert. Gesperrt, wenn nachberechnet oder entschieden und die Rechnung schon erstellt ist (Grund steht darunter).
 *
 *   <lo-position-deviations :ordo-order-id="file.id" :position-id="position.id" @changed="reload" />   <!-- Akte, je Position -->
 *   <lo-position-deviations :ordo-order-id="task.ordoOrderId" :deviation-id="task.data.deviationId" />  <!-- Aufgabe `deviation` -->
 */
export default {
    template: `
<div v-if="shown.length" class="lo-position-deviations" :class="{ 'is--compact': compact }">
    <div v-for="deviation in shown" :key="deviation.id" class="lo-position-deviations__item">
        <div class="lo-position-deviations__head">
            <ldd-chip color="c3" icon="regular-exclamation-triangle" :label="$tc('ld-ordo.deviation.chip')" :title="$tc('ld-ordo.deviation.flagHelp')" />
            <span class="lo-position-deviations__what">
                <strong>{{ text(deviation.label) }}:</strong>
                {{ text(deviation.ordered) }} → <strong>{{ text(deviation.changed) }}</strong>
            </span>
            <ldd-status :state="stateOf(deviation).state" :label="$tc('ld-ordo.deviation.state.' + stateOf(deviation).key)" />
        </div>
        <p class="ldd-muted lo-position-deviations__meta">
            {{ $tc('ld-ordo.deviation.reported', 0, { who: deviation.reportedBy?.name || $tc('ld-ordo.detail.automatic'), at: dateTime(deviation.reportedAt) }) }}
            <template v-if="deviation.decidedAt"> · {{ $tc('ld-ordo.deviation.decided', 0, { who: deviation.decidedBy?.name || '–', at: dateTime(deviation.decidedAt) }) }}</template>
            <template v-if="deviation.reason"> · {{ deviation.reason }}</template>
        </p>

        <mt-text-field
            v-model="drafts[deviation.id].text"
            class="lo-position-deviations__text"
            :label="$tc('ld-ordo.deviation.text')"
            :help-text="$tc('ld-ordo.deviation.textHelp')"
            :maxlength="500"
            :disabled="!canAct(deviation)"
        />
        <mt-text-field
            v-if="canAct(deviation)"
            v-model="drafts[deviation.id].reason"
            class="lo-position-deviations__reason"
            :label="$tc('ld-ordo.deviation.reason')"
            :help-text="$tc('ld-ordo.deviation.reasonHelp')"
            :maxlength="1000"
        />

        <div class="lo-position-deviations__buttons" role="group" :aria-label="$tc('ld-ordo.deviation.choose')">
            <span v-tooltip="{ message: blockedTooltip(deviation), disabled: !blockedTooltip(deviation), showOnDisabledElements: true }">
                <mt-button
                    size="small"
                    :variant="isCurrent(deviation, 'notice') ? 'primary' : 'secondary'"
                    :disabled="!canAct(deviation) || busy === deviation.id"
                    :aria-pressed="isCurrent(deviation, 'notice') ? 'true' : 'false'"
                    @click="decide(deviation, 'notice')"
                >
                    <mt-icon name="regular-file-text" size="12px" />
                    {{ $tc('ld-ordo.deviation.decisions.notice') }}
                </mt-button>
            </span>
            <span v-tooltip="{ message: chargeTooltip(deviation), disabled: !chargeTooltip(deviation), showOnDisabledElements: true }">
                <mt-button
                    size="small"
                    :variant="isCurrent(deviation, 'surcharge') ? 'primary' : 'secondary'"
                    :disabled="!!chargeTooltip(deviation) || busy === deviation.id"
                    :aria-pressed="isCurrent(deviation, 'surcharge') ? 'true' : 'false'"
                    @click="openCharge(deviation)"
                >
                    <mt-icon name="regular-receipt" size="12px" />
                    {{ $tc('ld-ordo.deviation.decisions.surcharge') }}
                </mt-button>
            </span>
            <span v-tooltip="{ message: blockedTooltip(deviation), disabled: !blockedTooltip(deviation), showOnDisabledElements: true }">
                <mt-button
                    size="small"
                    :variant="isCurrent(deviation, 'silent') ? 'primary' : 'secondary'"
                    :disabled="!canAct(deviation) || busy === deviation.id"
                    :aria-pressed="isCurrent(deviation, 'silent') ? 'true' : 'false'"
                    @click="decide(deviation, 'silent')"
                >
                    <mt-icon name="regular-eye-slash" size="12px" />
                    {{ $tc('ld-ordo.deviation.decisions.silent') }}
                </mt-button>
            </span>
            <sw-help-text :text="$tc('ld-ordo.deviation.choiceHelp')" />
        </div>
        <p v-if="lockText(deviation)" class="ldd-muted lo-position-deviations__lock">
            <mt-icon name="regular-lock" size="12px" /> {{ lockText(deviation) }}
        </p>
        <p v-else-if="invoiceExists" class="ldd-muted lo-position-deviations__lock">{{ $tc('ld-ordo.deviation.invoiceHint') }}</p>
    </div>

    <lo-order-charges
        v-if="charging"
        dialog-only
        :ordo-order-id="ordoOrderId"
        :preset="charging"
        @changed="onCharged"
        @close="charging = null"
    />
</div>`,

    inject: { acl: 'acl', lddWorkspace: { default: null } },

    mixins: [Mixin.getByName('notification')],

    emits: ['changed', 'loaded'],

    props: {
        ordoOrderId: { type: String, required: true },
        /** nur die Abweichungen dieser Position */
        positionId: { type: String, required: false, default: null },
        /** nur diese Abweichung (Aufgabe `deviation`) */
        deviationId: { type: String, required: false, default: null },
        compact: { type: Boolean, required: false, default: false },
    },

    data() {
        return { list: [], invoiceExists: false, drafts: {}, busy: null, charging: null };
    },

    computed: {
        locale() {
            return Shopware.Store.get('session')?.currentLocale || 'de-DE';
        },
        shown() {
            return deviationsFor(this.list, { positionId: this.positionId, deviationId: this.deviationId });
        },
        readOnly() {
            return !!this.lddWorkspace && this.lddWorkspace.canEdit === false;
        },
        /** Entscheiden: Kundenservice, „Aufträge bearbeiten“ oder Chef (Server: DeviationController::DECIDE_PRIVILEGES). */
        mayDecide() {
            return !this.readOnly && ['ld_ordo.service', 'ld_ordo.editor', 'ld_ordo.chef'].some((key) => this.acl.can(key));
        },
        mayCharge() {
            return !this.readOnly && (this.acl.isAdmin() || this.acl.can('ld_ordo.charge'));
        },
        http() {
            return Shopware.Application.getContainer('init').httpClient;
        },
    },

    watch: {
        ordoOrderId() {
            this.load();
        },
    },

    created() {
        this.load();
        window.addEventListener(EVENT, this.onOtherChanged);
    },

    beforeUnmount() {
        window.removeEventListener(EVENT, this.onOtherChanged);
    },

    methods: {
        async load(force = false) {
            const key = this.ordoOrderId;
            const cached = cache.get(key);
            if (force || !cached || Date.now() - cached.at > CACHE_MS) {
                cache.set(key, {
                    at: Date.now(),
                    promise: this.http.get(`/_action/ld-ordo/order/${key}/deviations`, { headers: authHeaders() }).then((response) => response.data || {}),
                });
            }
            try {
                const data = await cache.get(key).promise;
                this.list = data.deviations || [];
                this.invoiceExists = !!data.invoiceExists;
            } catch {
                cache.delete(key);
                this.list = [];
            }
            const drafts = {};
            this.list.forEach((deviation) => {
                const known = this.drafts[deviation.id];
                drafts[deviation.id] = known && known.base === deviation.customerText
                    ? known
                    : { text: deviation.customerText || '', reason: '', base: deviation.customerText };
            });
            this.drafts = drafts;
            this.$emit('loaded', { count: this.shown.length });
        },

        onOtherChanged(event) {
            if (event.detail?.ordoOrderId === this.ordoOrderId && event.detail?.source !== this) {
                this.load();
            }
        },

        async afterChange() {
            cache.delete(this.ordoOrderId);
            await this.load(true);
            window.dispatchEvent(new CustomEvent(EVENT, { detail: { ordoOrderId: this.ordoOrderId, source: this } }));
            this.$emit('changed');
        },

        text(value) {
            return textOf(value, this.locale);
        },

        stateOf(deviation) {
            return decisionState(deviation);
        },

        isCurrent(deviation, decision) {
            return deviation.state === 'decided' && deviation.decision === decision;
        },

        lock(deviation) {
            return deviationLock(deviation, this.invoiceExists);
        },

        lockText(deviation) {
            const lock = this.lock(deviation);

            return lock ? this.$tc(`ld-ordo.deviation.locked.${lock}`) : '';
        },

        canAct(deviation) {
            return this.mayDecide && !this.lock(deviation);
        },

        /** 7.46: ohne Recht „Nur … kann …“, gesperrt mit Grund. */
        blockedTooltip(deviation) {
            if (!this.mayDecide) {
                return this.$tc('ld-ordo.deviation.noRight');
            }

            return this.lockText(deviation);
        },

        chargeTooltip(deviation) {
            if (!this.mayCharge) {
                return this.$tc('ld-ordo.charges.right');
            }
            if (this.lock(deviation)) {
                return this.lockText(deviation);
            }

            return this.invoiceExists ? this.$tc('ld-ordo.charges.invoiceExists') : '';
        },

        async decide(deviation, decision) {
            if (!this.canAct(deviation) || this.busy) {
                return;
            }
            const draft = this.drafts[deviation.id] || {};
            this.busy = deviation.id;
            try {
                await this.http.post(`/_action/ld-ordo/deviation/${deviation.id}/decide`, decideBody(deviation, decision, draft.text, draft.reason), { headers: authHeaders() });
                this.createNotificationSuccess({ message: this.$tc(`ld-ordo.deviation.done.${decision}`) });
                await this.afterChange();
            } catch (error) {
                this.createNotificationError({ message: apiErrorText(error, this.$tc('ld-ordo.deviation.error')) });
            } finally {
                this.busy = null;
            }
        },

        openCharge(deviation) {
            if (this.chargeTooltip(deviation)) {
                return;
            }
            const text = String(this.drafts[deviation.id]?.text || deviation.customerText || '').trim();
            this.charging = { kind: 'deviation', label: text.slice(0, 255), lineItemId: deviation.lineItemId || null, deviationId: deviation.id };
        },

        async onCharged() {
            await this.afterChange();
        },

        dateTime(value) {
            return value ? fmt.formatDateTime(value) : '–';
        },
    },
};
