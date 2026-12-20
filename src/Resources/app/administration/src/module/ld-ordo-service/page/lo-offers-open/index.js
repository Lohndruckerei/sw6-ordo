import api, { day, download, isDue } from '../../service-api';
import '../lo-service-page.scss';
import { apiErrorText } from '../../../../ld-admin-design/api';
import * as fmt from '../../../../ld-admin-design/format';
import { globalSearchRoute, isRunSheetCode } from '../../../ld-ordo/global-search';

const { Mixin } = Shopware;
const LIMIT = 25;

/**
 * „Angebote offen / nachfassen“ (E6, Vertrag 1.26, admin-api.md 5.17.2), Station `ordo.offers_open`, Route `ld.ordo.offers-open`.
 * Offene Angebote mit fälliger Wiedervorlage zuerst; je Zeile Mail/Anrufen mit Baustein „Angebot nachfassen“, Wiedervorlage setzen,
 * erledigen (mit Grund), wieder öffnen, PDF, erneut senden. Bestellte Angebote zeigen die Bestellung (Angebot → Auftrag).
 */
export default {
    template: `
<ldd-workspace-frame
    class="lo-service-page lo-offers-open"
    route="ld.ordo.workspace"
    :title="$tc('ld-ordo.workspace.title')"
    icon="regular-file-text"
    :heading="$tc('ld-ordo-service.offers.title')"
    :info="$tc('ld-ordo-service.offers.info')"
>
    <template #search>
        <mt-search :model-value="term" :placeholder="$tc('ld-ordo-service.offers.search')" size="small" @update:model-value="onSearch" />
    </template>

    <div class="lo-service-page__body">
        <ldd-help-hint :title="$tc('ld-ordo-service.offers.hintTitle')">{{ $tc('ld-ordo-service.offers.hint') }}</ldd-help-hint>
        <ldd-tabs :items="tabs" :active="filter" :aria-label="$tc('ld-ordo-service.offers.title')" @select="select" />

        <sw-skeleton v-if="loading && !loaded" />
        <mt-banner v-else-if="error" variant="critical">{{ error }}</mt-banner>
        <div v-else-if="loaded && !items.length" class="lo-search-all-empty">
            <mt-empty-state
                :headline="$tc('ld-ordo-service.offers.emptyTitle')"
                :description="$tc('ld-ordo-service.offers.emptyText')"
                icon="regular-file-text"
            />
            <!-- 1.41 W1: Filter ohne Treffer → Begriff an die Suche für alles -->
            <lo-search-all :term="term" />
        </div>
        <template v-else>
            <table class="lo-service-page__table">
                <thead>
                    <tr>
                        <th>{{ $tc('ld-ordo-service.offers.colOffer') }}</th>
                        <th>{{ $tc('ld-ordo-service.offers.colCustomer') }}</th>
                        <th class="is--number">{{ $tc('ld-ordo-service.offers.colTotal') }}</th>
                        <th>{{ $tc('ld-ordo-service.offers.colValid') }}</th>
                        <th>{{ $tc('ld-ordo-service.offers.colState') }}</th>
                        <th>{{ $tc('ld-ordo-service.offers.colFollowUp') }}</th>
                        <th />
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="item in items" :key="item.id">
                        <td><b>{{ item.number }}</b><div class="ldd-muted">{{ day(item.date) }}</div></td>
                        <td>{{ item.customerName || '–' }}<div class="ldd-muted">{{ item.email || '' }}</div></td>
                        <td class="is--number">{{ money(item.totalNet, item.currency) }}</td>
                        <td>
                            <ldd-status v-if="item.expired && item.status !== 'ordered'" state="warn" :label="$tc('ld-ordo-service.offers.expired', 0, { date: day(item.validUntil) })" />
                            <span v-else>{{ day(item.validUntil) }}</span>
                        </td>
                        <td>
                            <ldd-status :state="statusState(item)" :label="statusLabel(item)" />
                            <div v-if="item.status === 'ordered' && item.orderNumber" class="ldd-muted">
                                <router-link :to="orderRoute(item)">{{ $tc('ld-ordo-service.offers.order', 0, { number: item.orderNumber }) }}</router-link>
                            </div>
                            <div v-if="item.status === 'closed' && item.closedReason" class="ldd-muted">{{ $tc('ld-ordo-service.offers.reasons.' + item.closedReason) }}</div>
                        </td>
                        <td>
                            <ldd-status v-if="item.followUpAt" :state="isDue(item.followUpAt) ? 'warn' : 'ok'" :label="day(item.followUpAt)" />
                            <span v-else class="ldd-muted">–</span>
                        </td>
                        <td class="lo-service-page__actions">
                            <lo-contact-buttons v-if="hasContactButtons" compact context="offer" :context-id="item.id" @logged="load" />
                            <sw-context-button :title="$tc('ld-ordo-service.offers.actions')">
                                <sw-context-menu-item :disabled="!canEdit || isClosed(item)" @click="openFollowUp(item)">
                                    {{ $tc('ld-ordo-service.offers.followUp') }}
                                </sw-context-menu-item>
                                <sw-context-menu-item @click="pdf(item)">{{ $tc('ld-ordo-service.offers.pdf') }}</sw-context-menu-item>
                                <sw-context-menu-item :disabled="!canEdit || !item.email" @click="resend(item)">{{ $tc('ld-ordo-service.offers.resend') }}</sw-context-menu-item>
                                <sw-context-menu-item v-if="item.status === 'closed'" :disabled="!canEdit" @click="reopen(item)">
                                    {{ $tc('ld-ordo-service.offers.reopen') }}
                                </sw-context-menu-item>
                                <sw-context-menu-item v-else :disabled="!canEdit || item.status === 'ordered'" variant="danger" @click="openClose(item)">
                                    {{ $tc('ld-ordo-service.offers.close') }}
                                </sw-context-menu-item>
                            </sw-context-button>
                        </td>
                    </tr>
                </tbody>
            </table>
            <div v-if="total > limit" class="lo-service-page__pages">
                <mt-button size="small" variant="secondary" :disabled="page <= 1 || loading" @click="go(page - 1)">{{ $tc('ld-ordo-station.queue.prev') }}</mt-button>
                <span class="ldd-muted">{{ $tc('ld-ordo-station.queue.page', 0, { page, pages }) }}</span>
                <mt-button size="small" variant="secondary" :disabled="page >= pages || loading" @click="go(page + 1)">{{ $tc('ld-ordo-station.queue.next') }}</mt-button>
            </div>
        </template>
    </div>

    <sw-modal v-if="followUpFor" :title="$tc('ld-ordo-service.offers.followUpTitle', 0, { number: followUpFor.number })" variant="small" @modal-close="followUpFor = null">
        <ldd-date-field
            v-model="followUpAt"
            date-type="date"
            required
            :label="$tc('ld-ordo-service.offers.followUpAt')"
            :help-text="$tc('ld-ordo-service.offers.followUpAtHelp')"
        />
        <mt-text-field
            v-model="followUpText"
            :label="$tc('ld-ordo-service.offers.followUpText')"
            :help-text="$tc('ld-ordo-service.offers.followUpTextHelp')"
        />
        <template #modal-footer>
            <mt-button variant="secondary" size="small" @click="followUpFor = null">{{ $tc('global.default.cancel') }}</mt-button>
            <mt-button variant="primary" size="small" :disabled="!followUpAt || saving" :is-loading="saving" @click="saveFollowUp">
                {{ $tc('ld-ordo-service.offers.followUpSave') }}
            </mt-button>
        </template>
    </sw-modal>

    <sw-modal v-if="closeFor" :title="$tc('ld-ordo-service.offers.closeTitle', 0, { number: closeFor.number })" variant="small" @modal-close="closeFor = null">
        <mt-select
            v-model="closeReason"
            required
            :label="$tc('ld-ordo-service.offers.closeReason')"
            :help-text="$tc('ld-ordo-service.offers.closeReasonHelp')"
            :options="reasonOptions"
        />
        <mt-textarea
            v-model="closeNote"
            :required="closeReason === 'other'"
            :label="$tc('ld-ordo-service.offers.closeNote')"
            :help-text="$tc('ld-ordo-service.offers.closeNoteHelp')"
        />
        <template #modal-footer>
            <mt-button variant="secondary" size="small" @click="closeFor = null">{{ $tc('global.default.cancel') }}</mt-button>
            <mt-button variant="primary" size="small" :disabled="!closeReason || (closeReason === 'other' && !closeNote.trim()) || saving" :is-loading="saving" @click="saveClose">
                {{ $tc('ld-ordo-service.offers.closeSave') }}
            </mt-button>
        </template>
    </sw-modal>
</ldd-workspace-frame>`,

    inject: ['acl'],

    mixins: [Mixin.getByName('notification')],

    data() {
        return {
            items: [], total: 0, page: 1, limit: LIMIT, term: '', filter: 'open',
            loading: false, loaded: false, error: null, saving: false,
            followUpFor: null, followUpAt: null, followUpText: '',
            closeFor: null, closeReason: null, closeNote: '',
            searchTimer: null,
        };
    },

    computed: {
        /** Welle 1 O13: Datum per Tastatur tippbar („08.12.2026“), unabhängig von der Admin-Sprache. */
        canEdit() {
            return this.acl.can('ld_ordo.service') || this.acl.can('ld_ordo.editor');
        },
        hasContactButtons() {
            return Shopware.Component.getComponentRegistry().has('lo-contact-buttons');
        },
        pages() {
            return Math.max(1, Math.ceil(this.total / this.limit));
        },
        tabs() {
            return [
                { name: 'open', icon: 'regular-file-text', label: this.$tc('ld-ordo-service.offers.tabOpen') },
                { name: 'due', icon: 'regular-clock', label: this.$tc('ld-ordo-service.offers.tabDue') },
                { name: 'closed', icon: 'regular-times-circle', label: this.$tc('ld-ordo-service.offers.tabClosed') },
                { name: 'ordered', icon: 'regular-shopping-bag', label: this.$tc('ld-ordo-service.offers.tabOrdered') },
                { name: 'all', icon: 'regular-list', label: this.$tc('ld-ordo-service.offers.tabAll') },
            ];
        },
        reasonOptions() {
            return ['lost', 'no_response', 'replaced', 'other'].map((value) => ({ value, label: this.$tc(`ld-ordo-service.offers.reasons.${value}`) }));
        },
    },

    created() {
        // Sprung aus der Akte („aus Angebot AN-…“): gleich danach suchen, in allen Angeboten
        const term = this.$route?.query?.term;
        if (typeof term === 'string' && term) {
            this.term = term;
            this.filter = 'all';
        }
        this.load();
    },

    methods: {
        day(value) {
            return day(value);
        },
        isDue,
        isClosed(item) {
            return item.status === 'closed' || item.status === 'ordered';
        },
        money(value, currency) {
            return fmt.formatMoney(Number(value || 0), { currency: currency || null });
        },
        statusState(item) {
            return { ordered: 'ok', closed: 'off', opened: 'ok', sent: 'ok', created: 'warn', expired: 'warn' }[item.status] || 'off';
        },
        statusLabel(item) {
            return this.$tc(`ld-ordo-service.offers.status.${item.status}`);
        },
        orderRoute(item) {
            return { name: 'sw.order.detail', params: { id: item.orderId } };
        },
        params() {
            const params = { page: this.page, limit: this.limit, term: this.term || undefined };
            if (this.filter === 'open' || this.filter === 'due') {
                params.open = 1;
                params.sort = 'followUpAt';
            }
            if (this.filter === 'due') {
                params.followUpDue = 1;
            }
            if (this.filter === 'closed' || this.filter === 'ordered') {
                params.status = this.filter;
            }

            return params;
        },
        async load() {
            this.loading = true;
            this.error = null;
            try {
                const result = await api.offers(this.params());
                this.items = result.items || [];
                this.total = result.total || 0;
            } catch (error) {
                this.error = apiErrorText(error, this.$tc('ld-ordo-service.offers.loadError'));
            } finally {
                this.loading = false;
                this.loaded = true;
            }
        },
        select(key) {
            this.filter = key;
            this.go(1);
        },
        go(page) {
            this.page = page;
            this.load();
        },
        onSearch(value) {
            this.term = value || '';
            window.clearTimeout(this.searchTimer);
            if (isRunSheetCode(this.term)) {
                // 1.41 W1: gescannter Laufzettel-Code geht direkt an die Suche für alles
                this.searchTimer = window.setTimeout(() => this.$router.push(globalSearchRoute(this.term)).catch(() => {}), 300);
                return;
            }
            this.searchTimer = window.setTimeout(() => this.go(1), 300);
        },
        openFollowUp(item) {
            const date = new Date();
            date.setDate(date.getDate() + 3);
            this.followUpFor = item;
            this.followUpAt = date.toISOString().slice(0, 10);
            this.followUpText = this.$tc('ld-ordo-service.offers.followUpDefault', 0, { number: item.number });
        },
        async saveFollowUp() {
            this.saving = true;
            try {
                await api.followUp({ offerId: this.followUpFor.id, dueAt: this.followUpAt, text: this.followUpText || this.followUpFor.number });
                this.createNotificationSuccess({ message: this.$tc('ld-ordo-service.offers.followUpDone') });
                this.followUpFor = null;
                this.load();
            } catch (error) {
                this.createNotificationError({ message: apiErrorText(error, this.$tc('ld-ordo-service.offers.saveError')) });
            } finally {
                this.saving = false;
            }
        },
        openClose(item) {
            this.closeFor = item;
            this.closeReason = null;
            this.closeNote = '';
        },
        async saveClose() {
            this.saving = true;
            try {
                await api.closeOffer(this.closeFor.id, { reason: this.closeReason, note: this.closeNote });
                this.closeFor = null;
                this.load();
            } catch (error) {
                this.createNotificationError({ message: apiErrorText(error, this.$tc('ld-ordo-service.offers.saveError')) });
            } finally {
                this.saving = false;
            }
        },
        async reopen(item) {
            try {
                await api.reopenOffer(item.id);
                this.load();
            } catch (error) {
                this.createNotificationError({ message: apiErrorText(error, this.$tc('ld-ordo-service.offers.saveError')) });
            }
        },
        async resend(item) {
            try {
                await api.resendOffer(item.id);
                this.createNotificationSuccess({ message: this.$tc('ld-ordo-service.offers.resent', 0, { email: item.email }) });
                this.load();
            } catch (error) {
                this.createNotificationError({ message: apiErrorText(error, this.$tc('ld-ordo-service.offers.saveError')) });
            }
        },
        async pdf(item) {
            try {
                download(await api.offerPdf(item.id), `${item.number}.pdf`);
            } catch (error) {
                this.createNotificationError({ message: apiErrorText(error, this.$tc('ld-ordo-service.offers.loadError')) });
            }
        },
    },
};
