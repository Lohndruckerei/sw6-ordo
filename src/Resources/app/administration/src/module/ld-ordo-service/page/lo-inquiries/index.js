import api, { day } from '../../service-api';
import '../lo-service-page.scss';
import { apiErrorText } from '../../../../ld-admin-design/api';
import { globalSearchRoute, isRunSheetCode } from '../../../ld-ordo/global-search';
import { loadToolboxes } from '../../../ld-ordo/toolbox';
import { onMoved } from '../../../../ld-admin-design/move';

const { Mixin } = Shopware;
const LIMIT = 25;
const TOPICS = ['status', 'artwork', 'approval', 'shipment', 'pickup', 'split', 'change', 'cancel', 'feasibility', 'offer', 'return', 'other'];
const ANSWER_CHANNELS = ['phone', 'mail', 'self_service', 'none'];

/**
 * „Kundenanfragen“ (E21, Vertrag 1.26, admin-api.md 5.17.6), Station `ordo.inquiries`, Route `ld.ordo.inquiries`.
 * Offene Anfragen, Rückrufe zuerst; je Zeile Mail/Anrufen mit Baustein „Antwort auf Anfrage“, Status mit Antwortweg,
 * Detail mit Nachricht (nur als Text), Selbstbedienungs-Hinweis und Verlauf. Mails und Anrufe erfasst der Kundenservice
 * über „Anfrage erfassen“.
 * Ab 1.53.7 (DESIGN.md 7.53): Anfragen zu einer Position zeigen den Werkzeugkasten (`ldd-position-tools compact`) vor „…“; die Knöpfe
 * kommen mit einer DAL-Anfrage für die ganze Seite (`ld_ordo_position` nach `orderLineItemId`, Laufzeitfelder des Servers).
 */
export default {
    template: `
<ldd-workspace-frame
    class="lo-service-page lo-inquiries"
    route="ld.ordo.workspace"
    :title="$tc('ld-ordo.workspace.title')"
    icon="regular-comments"
    :heading="$tc('ld-ordo-service.inquiries.title')"
    :info="$tc('ld-ordo-service.inquiries.info')"
>
    <template #search>
        <mt-search :model-value="term" :placeholder="$tc('ld-ordo-service.inquiries.search')" size="small" @update:model-value="onSearch" />
    </template>
    <template #heading-actions>
        <mt-button v-if="canEdit" variant="primary" size="small" @click="openCreate">{{ $tc('ld-ordo-service.inquiries.create') }}</mt-button>
    </template>

    <div class="lo-service-page__body">
        <ldd-help-hint :title="$tc('ld-ordo-service.inquiries.hintTitle')">{{ $tc('ld-ordo-service.inquiries.hint') }}</ldd-help-hint>
        <div class="lo-service-page__filters">
            <ldd-tabs :items="tabs" :active="filter" :aria-label="$tc('ld-ordo-service.inquiries.title')" @select="select" />
            <mt-select
                :model-value="topic"
                size="small"
                :placeholder="$tc('ld-ordo-service.inquiries.allTopics')"
                :options="topicOptions"
                @update:model-value="onTopic"
            />
        </div>

        <sw-skeleton v-if="loading && !loaded" />
        <mt-banner v-else-if="error" variant="critical">{{ error }}</mt-banner>
        <div v-else-if="loaded && !items.length" class="lo-search-all-empty">
            <mt-empty-state
                :headline="$tc('ld-ordo-service.inquiries.emptyTitle')"
                :description="$tc('ld-ordo-service.inquiries.emptyText')"
                icon="regular-comments"
            />
            <!-- 1.41 W1: Filter ohne Treffer → Begriff an die Suche für alles -->
            <lo-search-all :term="term" />
        </div>
        <template v-else>
            <table class="lo-service-page__table">
                <thead>
                    <tr>
                        <th>{{ $tc('ld-ordo-service.inquiries.colNumber') }}</th>
                        <th>{{ $tc('ld-ordo-service.inquiries.colCustomer') }}</th>
                        <th>{{ $tc('ld-ordo-service.inquiries.colTopic') }}</th>
                        <th>{{ $tc('ld-ordo-service.inquiries.colMessage') }}</th>
                        <th>{{ $tc('ld-ordo-service.inquiries.colState') }}</th>
                        <th>{{ $tc('ld-ordo-service.inquiries.colDue') }}</th>
                        <th />
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="item in items" :key="item.id">
                        <td>
                            <a href="#" @click.prevent="openDetail(item)"><b>{{ item.number }}</b></a>
                            <div class="ldd-muted">{{ day(item.createdAt) }} · {{ $tc('ld-ordo-service.inquiries.channels.' + item.channel) }}</div>
                        </td>
                        <td>
                            {{ item.name || '–' }}
                            <div class="ldd-muted">{{ item.email || '' }}</div>
                            <div v-if="item.phone" class="ldd-muted">{{ item.phone }}</div>
                        </td>
                        <td>
                            {{ $tc('ld-ordo-service.inquiries.topics.' + item.topic) }}
                            <div v-if="item.orderNumber" class="ldd-muted">
                                <router-link :to="{ name: 'sw.order.detail', params: { id: item.orderId } }">{{ $tc('ld-ordo-service.inquiries.order', 0, { number: item.orderNumber }) }}</router-link>
                            </div>
                        </td>
                        <td class="lo-service-page__message">
                            <ldd-chip
                                v-if="item.callbackRequested"
                                color="neutral"
                                icon="regular-phone"
                                :label="$tc('ld-ordo-service.inquiries.callback') + (item.callbackTime ? ': ' + item.callbackTime : '')"
                            />
                            <div>{{ short(item.message) }}</div>
                        </td>
                        <td>
                            <ldd-status :state="statusState(item.status)" :label="$tc('ld-ordo-service.inquiries.status.' + item.status)" />
                            <div v-if="item.answerChannel" class="ldd-muted">{{ $tc('ld-ordo-service.inquiries.answers.' + item.answerChannel) }}</div>
                        </td>
                        <td>
                            <ldd-status v-if="item.dueAt" :state="item.overdue ? 'err' : 'ok'" :label="day(item.dueAt)" />
                            <span v-else class="ldd-muted">–</span>
                        </td>
                        <td class="lo-service-page__actions">
                            <lo-contact-buttons v-if="hasContactButtons" compact context="inquiry" :context-id="item.id" @logged="load" />
                            <ldd-position-tools
                                v-if="item.lineItemId && boxes[item.lineItemId]"
                                compact
                                :move="{ positionIds: [boxes[item.lineItemId].positionId], labels: { [boxes[item.lineItemId].positionId]: item.orderNumber || '' } }"
                                :move-button="boxes[item.lineItemId].moveButton"
                                :return-button="boxes[item.lineItemId].returnButton"
                            />
                            <sw-context-button :title="$tc('ld-ordo-service.inquiries.actions')">
                                <sw-context-menu-item @click="openDetail(item)">{{ $tc('ld-ordo-service.inquiries.details') }}</sw-context-menu-item>
                                <sw-context-menu-item :disabled="!canEdit || item.status !== 'open'" @click="setState(item, 'in_progress')">
                                    {{ $tc('ld-ordo-service.inquiries.toProgress') }}
                                </sw-context-menu-item>
                                <sw-context-menu-item :disabled="!canEdit || isDone(item)" @click="openAnswer(item, 'answered')">
                                    {{ $tc('ld-ordo-service.inquiries.toAnswered') }}
                                </sw-context-menu-item>
                                <sw-context-menu-item v-if="isDone(item)" :disabled="!canEdit" @click="setState(item, 'open')">
                                    {{ $tc('ld-ordo-service.inquiries.reopen') }}
                                </sw-context-menu-item>
                                <sw-context-menu-item v-else :disabled="!canEdit" variant="danger" @click="openAnswer(item, 'closed')">
                                    {{ $tc('ld-ordo-service.inquiries.toClosed') }}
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

    <sw-modal v-if="detail" :title="detail.number + ' – ' + $tc('ld-ordo-service.inquiries.topics.' + detail.topic)" @modal-close="detail = null">
        <dl class="lo-service-page__facts">
            <dt>{{ $tc('ld-ordo-service.inquiries.colCustomer') }}</dt>
            <dd>{{ detail.name || '–' }} · {{ detail.email || '–' }}{{ detail.phone ? ' · ' + detail.phone : '' }}</dd>
            <template v-if="detail.orderNumber">
                <dt>{{ $tc('ld-ordo-service.inquiries.colOrder') }}</dt>
                <dd>{{ detail.orderNumber }}{{ detail.positionLabel ? ' · ' + detail.positionLabel : '' }}</dd>
            </template>
            <template v-if="detail.callbackRequested">
                <dt>{{ $tc('ld-ordo-service.inquiries.callback') }}</dt>
                <dd>{{ detail.callbackTime || '–' }}</dd>
            </template>
            <dt>{{ $tc('ld-ordo-service.inquiries.colState') }}</dt>
            <dd>{{ $tc('ld-ordo-service.inquiries.status.' + detail.status) }}{{ detail.answerChannel ? ' (' + $tc('ld-ordo-service.inquiries.answers.' + detail.answerChannel) + ')' : '' }}</dd>
        </dl>
        <h4>{{ $tc('ld-ordo-service.inquiries.colMessage') }}</h4>
        <div class="lo-service-page__text">{{ detail.message }}</div>
        <mt-banner v-if="detail.selfService" variant="info" :title="$tc('ld-ordo-service.inquiries.selfServiceTitle')">
            {{ detail.selfService.text }}
            <span v-if="detail.selfServiceShown" class="ldd-muted"> {{ $tc('ld-ordo-service.inquiries.selfServiceShown') }}</span>
        </mt-banner>
        <template v-if="detail.note">
            <h4>{{ $tc('ld-ordo-service.inquiries.note') }}</h4>
            <div class="lo-service-page__text">{{ detail.note }}</div>
        </template>
        <h4>{{ $tc('ld-ordo-service.inquiries.history') }}</h4>
        <ul class="lo-service-page__history">
            <li v-for="(entry, index) in detail.history" :key="index">
                <span class="ldd-muted">{{ day(entry.at) }}{{ entry.by ? ' · ' + entry.by : '' }}</span> {{ entry.message }}
            </li>
        </ul>
        <template #modal-footer>
            <lo-contact-buttons v-if="hasContactButtons" context="inquiry" :context-id="detail.id" @logged="openDetail(detail)" />
            <mt-button v-if="detail.orderId && canReturn && !detail.returnId" size="small" variant="secondary" @click="returnFor = detail">
                {{ $tc('ld-ordo-service.returns.create') }}
            </mt-button>
            <router-link v-if="detail.returnId" :to="{ name: 'ld.ordo.returns' }">{{ $tc('ld-ordo-service.inquiries.returnLinked') }}</router-link>
            <mt-button variant="secondary" size="small" @click="detail = null">{{ $tc('global.default.close') }}</mt-button>
        </template>
    </sw-modal>

    <lo-return-create v-if="returnFor" :order-id="returnFor.orderId" :inquiry-id="returnFor.id" @close="returnFor = null" @created="onReturnCreated" />

    <sw-modal v-if="answerFor" :title="$tc('ld-ordo-service.inquiries.answerTitle', 0, { number: answerFor.item.number })" variant="small" @modal-close="answerFor = null">
        <mt-select
            v-model="answerChannel"
            required
            :label="$tc('ld-ordo-service.inquiries.answerChannel')"
            :help-text="$tc('ld-ordo-service.inquiries.answerChannelHelp')"
            :options="answerOptions"
        />
        <mt-textarea
            v-model="answerNote"
            :label="$tc('ld-ordo-service.inquiries.note')"
            :help-text="$tc('ld-ordo-service.inquiries.noteHelp')"
        />
        <template #modal-footer>
            <mt-button variant="secondary" size="small" @click="answerFor = null">{{ $tc('global.default.cancel') }}</mt-button>
            <mt-button variant="primary" size="small" :disabled="!answerChannel || saving" :is-loading="saving" @click="saveAnswer">
                {{ $tc(answerFor.status === 'closed' ? 'ld-ordo-service.inquiries.toClosed' : 'ld-ordo-service.inquiries.toAnswered') }}
            </mt-button>
        </template>
    </sw-modal>

    <sw-modal v-if="createForm" :title="$tc('ld-ordo-service.inquiries.create')" @modal-close="createForm = null">
        <mt-select
            v-model="createForm.channel"
            required
            :label="$tc('ld-ordo-service.inquiries.channel')"
            :help-text="$tc('ld-ordo-service.inquiries.channelHelp')"
            :options="channelOptions"
        />
        <sw-entity-single-select
            v-model:value="createForm.orderId"
            entity="order"
            label-property="orderNumber"
            :label="$tc('ld-ordo-service.inquiries.colOrder')"
            :help-text="$tc('ld-ordo-service.inquiries.orderHelp')"
        />
        <mt-select
            v-model="createForm.topic"
            required
            :label="$tc('ld-ordo-service.inquiries.colTopic')"
            :help-text="$tc('ld-ordo-service.inquiries.topicHelp')"
            :options="topicOptions"
        />
        <mt-textarea
            v-model="createForm.message"
            required
            :label="$tc('ld-ordo-service.inquiries.colMessage')"
            :help-text="$tc('ld-ordo-service.inquiries.messageHelp')"
        />
        <template v-if="!createForm.orderId">
            <mt-text-field v-model="createForm.name" :label="$tc('ld-ordo-service.inquiries.name')" :help-text="$tc('ld-ordo-service.inquiries.nameHelp')" />
            <mt-email-field v-model="createForm.email" :label="$tc('ld-ordo-service.inquiries.email')" :help-text="$tc('ld-ordo-service.inquiries.emailHelp')" />
        </template>
        <mt-text-field v-model="createForm.phone" :label="$tc('ld-ordo-service.inquiries.phone')" :help-text="$tc('ld-ordo-service.inquiries.phoneHelp')" />
        <mt-checkbox v-model:checked="createForm.callbackRequested" :label="$tc('ld-ordo-service.inquiries.callbackRequested')" :help-text="$tc('ld-ordo-service.inquiries.callbackHelp')" />
        <template #modal-footer>
            <mt-button variant="secondary" size="small" @click="createForm = null">{{ $tc('global.default.cancel') }}</mt-button>
            <mt-button variant="primary" size="small" :disabled="!canCreate || saving" :is-loading="saving" @click="saveCreate">{{ $tc('ld-ordo-service.inquiries.createSave') }}</mt-button>
        </template>
    </sw-modal>
</ldd-workspace-frame>`,

    inject: ['acl'],

    mixins: [Mixin.getByName('notification')],

    data() {
        return {
            items: [], total: 0, page: 1, limit: LIMIT, term: '', filter: 'open', topic: null,
            loading: false, loaded: false, error: null, saving: false,
            detail: null, answerFor: null, returnFor: null, answerChannel: null, answerNote: '', createForm: null,
            searchTimer: null, boxes: {},
        };
    },

    computed: {
        canEdit() {
            return this.acl.can('ld_ordo.service') || this.acl.can('ld_ordo.editor');
        },
        canReturn() {
            return this.acl.can('ld_ordo.complaint');
        },
        hasContactButtons() {
            return Shopware.Component.getComponentRegistry().has('lo-contact-buttons');
        },
        pages() {
            return Math.max(1, Math.ceil(this.total / this.limit));
        },
        tabs() {
            const icons = { open: 'regular-inbox', answered: 'regular-comments', closed: 'regular-archive', all: 'regular-list' };
            return Object.keys(icons).map((name) => ({ name, icon: icons[name], label: this.$tc(`ld-ordo-service.inquiries.tabs.${name}`) }));
        },
        topicOptions() {
            return TOPICS.map((value) => ({ value, label: this.$tc(`ld-ordo-service.inquiries.topics.${value}`) }));
        },
        answerOptions() {
            return ANSWER_CHANNELS.map((value) => ({ value, label: this.$tc(`ld-ordo-service.inquiries.answers.${value}`) }));
        },
        channelOptions() {
            return ['phone', 'mail', 'manual'].map((value) => ({ value, label: this.$tc(`ld-ordo-service.inquiries.channels.${value}`) }));
        },
        canCreate() {
            const form = this.createForm;

            return !!form && !!form.topic && (form.message || '').trim().length >= 10
                && (!!form.orderId || !!(form.email || '').trim() || !!(form.phone || '').trim())
                && (!form.callbackRequested || !!(form.phone || '').trim());
        },
    },

    created() {
        const term = this.$route?.query?.term;
        if (typeof term === 'string' && term) {
            this.term = term;
            this.filter = 'all';
        }
        this.load();
        // nach Verschieben, Rückgängig oder Zurückgeben ändern sich die Knöpfe
        this.offMoved = onMoved(() => this.loadBoxes());
    },

    beforeUnmount() {
        this.offMoved?.();
    },

    methods: {
        day(value) {
            return day(value);
        },
        short(text) {
            const value = String(text || '');

            return value.length > 120 ? `${value.slice(0, 117)}…` : value;
        },
        isDone(item) {
            return item.status === 'answered' || item.status === 'closed';
        },
        statusState(status) {
            return { open: 'warn', in_progress: 'ok', answered: 'ok', closed: 'off' }[status] || 'off';
        },
        /** Werkzeugkasten der Anfragen mit Position (nur Bearbeiter), eine Anfrage; ohne Leserecht bleibt die Liste ohne. */
        async loadBoxes() {
            const lineItemIds = this.items.map((item) => item.lineItemId).filter(Boolean);
            if (!lineItemIds.length || !this.canEdit || !this.acl.can('ld_ordo_position:read')) {
                this.boxes = {};
                return;
            }
            this.boxes = (await loadToolboxes(Shopware.Service('repositoryFactory'), Shopware.Data.Criteria, { lineItemIds })).byLineItem;
        },
        async load() {
            this.loading = true;
            this.error = null;
            try {
                const result = await api.inquiries({
                    page: this.page, limit: this.limit, term: this.term || undefined, topic: this.topic || undefined,
                    status: this.filter === 'all' ? undefined : this.filter,
                });
                this.items = result.items || [];
                this.total = result.total || 0;
                this.loadBoxes();
            } catch (error) {
                this.error = apiErrorText(error, this.$tc('ld-ordo-service.inquiries.loadError'));
            } finally {
                this.loading = false;
                this.loaded = true;
            }
        },
        select(key) {
            this.filter = key;
            this.go(1);
        },
        onTopic(value) {
            this.topic = value || null;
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
        async openDetail(item) {
            try {
                this.detail = await api.inquiry(item.id);
            } catch (error) {
                this.createNotificationError({ message: apiErrorText(error, this.$tc('ld-ordo-service.inquiries.loadError')) });
            }
        },
        openAnswer(item, status) {
            this.answerFor = { item, status };
            this.answerChannel = status === 'closed' ? 'none' : (item.callbackRequested ? 'phone' : 'mail');
            this.answerNote = '';
        },
        async saveAnswer() {
            this.saving = true;
            try {
                await api.inquiryState(this.answerFor.item.id, { status: this.answerFor.status, answerChannel: this.answerChannel, note: this.answerNote });
                this.answerFor = null;
                this.load();
            } catch (error) {
                this.createNotificationError({ message: apiErrorText(error, this.$tc('ld-ordo-service.inquiries.saveError')) });
            } finally {
                this.saving = false;
            }
        },
        async setState(item, status) {
            try {
                await api.inquiryState(item.id, { status });
                this.load();
            } catch (error) {
                this.createNotificationError({ message: apiErrorText(error, this.$tc('ld-ordo-service.inquiries.saveError')) });
            }
        },
        onReturnCreated() {
            const id = this.returnFor.id;
            this.returnFor = null;
            this.openDetail({ id });
        },
        openCreate() {
            this.createForm = { channel: 'phone', orderId: null, topic: null, message: '', name: '', email: '', phone: '', callbackRequested: false };
        },
        async saveCreate() {
            this.saving = true;
            try {
                const created = await api.createInquiry({ ...this.createForm });
                this.createNotificationSuccess({ message: this.$tc('ld-ordo-service.inquiries.created', 0, { number: created.number }) });
                this.createForm = null;
                this.go(1);
            } catch (error) {
                this.createNotificationError({ message: apiErrorText(error, this.$tc('ld-ordo-service.inquiries.saveError')) });
            } finally {
                this.saving = false;
            }
        },
    },
};
