import { LOCKED_TYPES, isLocked } from './lock';
import './sw-order-detail.scss';
import { authHeaders } from '../../../../ld-admin-design/api';
import { AREAS } from '../../constants';

const { Component } = Shopware;
const { Criteria } = Shopware.Data;

/**
 * Die Akte ist die Shopware-Bestellansicht (Vertrag 1.22, admin-api.md 5.13.10/5.13.11):
 * - `sw-order-detail`: Seitenleiste `lo-order-panel` als rechte Spalte auf allen Reitern; Stationslisten öffnen die Position mit
 *   `?ordoPosition=<positionId>&station=<id>&ws=<id>`.
 * - `sw-order-general-info` und `sw-order-details-state-card`: Bestell- und Lieferstatus führt Ordo; Ändern nur nach „Trotzdem ändern“
 *   mit Grund (Shop-Admin, Notiz im Protokoll der Akte).
 */

/**
 * Testtag B17 (zu A5): Mitarbeiter öffnen eine Bestellung immer als Ordo-Akte, nie die Shopware-Bestellung. Nur Shop-Admin, Chef
 * (`ld_ordo.chef`) und Buchhaltung (`ld_pecunia.payment`) bleiben hier. Ohne Ordo-Recht ändert sich nichts (kein Arbeitsplatz-Benutzer).
 */
export function staysInShopwareOrder(acl) {
    return acl.isAdmin() || acl.can('ld_ordo.chef') || acl.can('ld_pecunia.payment') || !acl.can('ld_ordo_order:read');
}

/** Ordo-Akte und Einstellung je Bestellung, einmal geladen. */
const files = new Map();

function fileOf(orderId, repositoryFactory, acl) {
    if (!orderId || !acl.can('ld_ordo_order:read')) {
        return Promise.resolve({ ordoOrderId: null, setting: null });
    }
    if (!files.has(orderId)) {
        const criteria = new Criteria(1, 1);
        criteria.addFilter(Criteria.equals('orderId', orderId));
        // Ohne `system_config:read` (Alltagsrollen) nicht fragen, sonst 403 in der Konsole; null = Vorgabe „Ordo führt den Status“
        const setting = (acl.can('system_config:read') && Shopware.Service('systemConfigApiService')?.getValues('LdOrdo.config')
            .then((values) => values?.['LdOrdo.config.ordoControlsOrderState'])
            .catch(() => null)) || Promise.resolve(null);
        files.set(orderId, Promise.all([
            repositoryFactory.create('ld_ordo_order').searchIds(criteria).then((result) => result.data?.[0] || null).catch(() => null),
            setting,
        ]).then(([ordoOrderId, value]) => ({ ordoOrderId, setting: value })));
    }

    return files.get(orderId);
}

Component.register('lo-order-state-lock', {
    template: `
<div v-if="locked" class="lo-order-state-lock">
    <ldd-status state="off" :label="$tc('ld-ordo.orderLock.hint')" />
    <template v-if="acl.isAdmin()">
        <button v-if="!asking" type="button" class="lo-order-state-lock__link" @click="asking = true">{{ $tc('ld-ordo.orderLock.unlock') }}</button>
        <form v-else class="lo-order-state-lock__form" @submit.prevent="unlock">
            <mt-textarea
                v-model="reason"
                :label="$tc('ld-ordo.orderLock.reason')"
                :placeholder="$tc('ld-ordo.orderLock.reasonPlaceholder')"
                :help-text="$tc('ld-ordo.orderLock.reasonHelp')"
                required
            />
            <div class="lo-order-state-lock__buttons">
                <mt-button size="small" variant="secondary" @click="asking = false">{{ $tc('global.default.cancel') }}</mt-button>
                <mt-button size="small" variant="primary" type="submit" :disabled="!reason.trim() || saving" :is-loading="saving">
                    {{ $tc('ld-ordo.orderLock.unlockConfirm') }}
                </mt-button>
            </div>
        </form>
    </template>
</div>`,

    inject: ['acl'],

    emits: ['unlocked'],

    props: {
        locked: { type: Boolean, required: true },
        ordoOrderId: { type: String, default: null },
    },

    data() {
        return { asking: false, reason: '', saving: false };
    },

    methods: {
        async unlock() {
            if (!this.reason.trim() || !this.ordoOrderId) {
                return;
            }
            this.saving = true;
            try {
                await Shopware.Application.getContainer('init').httpClient.post(
                    `/_action/ld-ordo/order/${this.ordoOrderId}/note`,
                    { text: this.$tc('ld-ordo.orderLock.note', 0, { reason: this.reason.trim() }) },
                    { headers: authHeaders() },
                );
                this.asking = false;
                this.$emit('unlocked');
            } finally {
                this.saving = false;
            }
        },
    },
});

/** Gemeinsame Teile der Überschreibungen: Akte laden, Sperre prüfen (acl und repositoryFactory injizieren beide Komponenten selbst). */
const lockMixin = {
    data() {
        return { loOrdoOrderId: null, loSetting: null, loUnlocked: false };
    },

    computed: {
        loOrderLocked() {
            return isLocked('order', this.loSetting, this.loOrdoOrderId, this.loUnlocked);
        },
    },

    watch: {
        'order.id': {
            immediate: true,
            handler(orderId) {
                fileOf(orderId, this.repositoryFactory, this.acl).then(({ ordoOrderId, setting }) => {
                    this.loOrdoOrderId = ordoOrderId;
                    this.loSetting = setting;
                });
            },
        },
    },

    methods: {
        loBlocked(stateType) {
            if (!isLocked(stateType, this.loSetting, this.loOrdoOrderId, this.loUnlocked)) {
                return false;
            }
            this.createNotificationWarning({ message: this.$tc('ld-ordo.orderLock.blocked') });

            return true;
        },
    },
};

/** Auswahl eines Status abfangen (beide Komponenten haben `onStateSelected(stateType, actionName)`). */
const onStateSelected = {
    onStateSelected(stateType, actionName) {
        if (this.loBlocked(stateType)) {
            return Promise.resolve();
        }

        return this.$super('onStateSelected', stateType, actionName);
    },
};

Component.override('sw-order-detail', {
    template: `
{% block sw_order_detail_content_view %}
<div class="lo-order-detail" :class="{ 'has--panel': loShowPanel }">
    <div class="lo-order-detail__main">
        {% parent %}
    </div>
    <aside v-if="loShowPanel && order" class="lo-order-detail__side">
        <lo-order-panel
            :order-id="orderId"
            :line-item-id="loLineItemId"
            :station-id="loStationId"
            @changed="loPanelChanged"
        />
    </aside>
</div>
{% endblock %}`,

    computed: {
        loShowPanel() {
            return this.acl.can('ld_ordo_order:read') && this.acl.can('ld_ordo_position:read');
        },
        loStationId() {
            return typeof this.$route?.query?.station === 'string' ? this.$route.query.station : null;
        },
        loLineItemId() {
            const positionId = this.$route?.query?.ordoPosition;
            if (!positionId || !this.order?.lineItems) {
                return null;
            }

            return this.loPositionLineItem || null;
        },
    },

    data() {
        return { loPositionLineItem: null };
    },


    watch: {
        '$route.query.ordoPosition': {
            immediate: true,
            handler(positionId) {
                this.loPositionLineItem = null;
                if (typeof positionId !== 'string' || !positionId) {
                    return;
                }
                const criteria = new Criteria(1, 1);
                criteria.setIds([positionId]);
                this.repositoryFactory.create('ld_ordo_position').search(criteria).then((result) => {
                    this.loPositionLineItem = result.first()?.orderLineItemId || null;
                }).catch(() => null);
            },
        },
    },

    methods: {
        createdComponent() {
            if (!staysInShopwareOrder(this.acl)) {
                // Testtag B17: Shopware-Bestellung gar nicht erst laden, direkt in die Akte
                this.loRedirectToFile();
                return;
            }
            this.$super('createdComponent');
        },

        /** Testtag B17: Arbeitsplatz-Benutzer in die Ordo-Akte (Route ld.ordo.workspaceOrder) umleiten. */
        async loRedirectToFile() {
            if (staysInShopwareOrder(this.acl)) {
                return;
            }
            const { ordoOrderId } = await fileOf(this.orderId, this.repositoryFactory, this.acl);
            const area = Object.keys(AREAS).find((name) => this.acl.can(AREAS[name].privilege)) || 'service';
            const query = { ...(this.$route?.query || {}) };
            if (typeof query.ordoPosition === 'string') {
                query.position = query.ordoPosition;
            }
            const target = ordoOrderId ? { name: 'ld.ordo.workspaceOrder', params: { area, id: ordoOrderId }, query } : { name: 'ld.ordo.home' };
            // Beim ersten Laden (Adresse direkt aufgerufen) bricht die laufende Navigation ein replace ab: so lange wiederholen,
            // wie die Seite noch auf der Shopware-Bestellung steht (höchstens 10×)
            const go = (tries) => {
                if (!String(this.$route?.name || '').startsWith('sw.order.detail') || tries <= 0) {
                    return;
                }
                this.$router.replace(target).catch(() => null).finally(() => window.setTimeout(() => go(tries - 1), 300));
            };
            go(10);
        },
        loPanelChanged() {
            // Status der Bestellung kann sich geändert haben (Ordo setzt ihn, 5.13.11)
            // ohne Argument merkt Shopware die Bestellung als „bearbeitet“ (ungespeicherte Änderungen beim Verlassen)
            this.reloadEntityData?.(false);
        },
    },
});

Component.override('sw-order-general-info', {
    template: `
{% block sw_order_detail_base_general_info_order_states %}
{% parent %}
<lo-order-state-lock :locked="loOrderLocked" :ordo-order-id="loOrdoOrderId" @unlocked="loUnlocked = true" />
{% endblock %}`,

    mixins: [lockMixin],

    watch: {
        // ab 1.24 (5.15.11): Sperre steht erst nach dem Laden der Akte fest (oder wird von Hand gelöst) → Auswahl neu aufbauen
        loOrderLocked(locked, before) {
            if (locked !== before && this.order?.id) {
                this.getTransitionOptions?.();
            }
        },
    },

    methods: {
        ...onStateSelected,
        /** Gesperrte Statusfelder ausgrauen statt die Auswahl abzufangen (1.24, 5.15.11); onStateSelected bleibt als Netz. */
        buildTransitionOptions(stateMachineName, allTransitions, possibleTransitions) {
            const options = this.$super('buildTransitionOptions', stateMachineName, allTransitions, possibleTransitions);
            const stateType = String(stateMachineName || '').replace(/\.state$/, '');

            return isLocked(stateType, this.loSetting, this.loOrdoOrderId, this.loUnlocked)
                ? options.map((option) => ({ ...option, disabled: true }))
                : options;
        },
    },
});

Component.override('sw-order-details-state-card', {
    template: `
{% block sw_order_detail_state_card_state %}
{% parent %}
<lo-order-state-lock v-if="loLockedType" :locked="loOrderLocked" :ordo-order-id="loOrdoOrderId" @unlocked="loUnlocked = true" />
{% endblock %}`,

    mixins: [lockMixin],

    computed: {
        loLockedType() {
            return LOCKED_TYPES.includes(this.entityName);
        },
        /** Gesperrt: alle Ziele ausgegraut (1.24, 5.15.11). */
        stateOptions() {
            const options = this.$super('stateOptions');

            return this.loLockedType && this.loOrderLocked ? options.map((option) => ({ ...option, disabled: true })) : options;
        },
    },

    methods: { ...onStateSelected },
});
