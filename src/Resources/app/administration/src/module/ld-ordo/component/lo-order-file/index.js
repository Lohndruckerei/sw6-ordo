import { MOVE_PREFIX, positionNumber, stateLabel } from '../../constants';
import { activeBlock, blockLink } from './invoice-blocked';

const { Mixin } = Shopware;
const { Criteria } = Shopware.Data;

/**
 * Inhalt der Auftragsakte: Zahlung (Zahlungstor E30, Erinnerungen E32), Positionen mit Status und Statuswechsel,
 * Notizen und Protokoll (KONZEPT 4, 5, 7).
 * Genutzt von der Admin-Seite (lo-order-detail) und vom Vollbild-Arbeitsplatz (lo-workspace).
 * Statuswechsel laufen über /_action/ld-ordo/…, damit jeder Wechsel mit Benutzer und Grund protokolliert wird.
 */
export default {
    template: `
<div class="lo-order-file">
    <sw-skeleton v-if="isLoading && !file" />
    <template v-else-if="file">
        <ldd-info-card name="detail" :title="$tc('ld-ordo.detail.info.title')">{{ $tc('ld-ordo.detail.info.text') }}</ldd-info-card>

        <!-- Kopfkarte (DESIGN.md 7.5), rechts der Sprung in andere Arbeitsplätze (7.15, Ü1) -->
        <section class="ldd-header lo-order-file__header" :aria-label="$tc('ld-ordo.detail.summary')">
            <div class="ldd-header__icon"><mt-icon name="regular-clipboard" size="24px" /></div>
            <div class="ldd-header__main">
                <h3 class="ldd-header__title">{{ $tc('ld-ordo.detail.title', { number: order?.orderNumber || '…' }) }}</h3>
                <div class="ldd-header__meta">
                    <span>{{ $tc('ld-ordo.list.columnCustomer') }}: <b>{{ customerName }}</b></span>
                    <span>{{ $tc('ld-ordo.list.columnDate') }}: <b>{{ formatDate(order?.orderDateTime) }}</b></span>
                    <span>{{ $tc('ld-ordo.list.columnAmount') }}: <b>{{ currency(order?.amountNet) }}</b></span>
                </div>
                <!-- Rechnungskauf gesperrt (Vertrag 1.17, 5.10.2): nur Anzeige, Sperre und Freigabe liegen bei Pecunia -->
                <div v-if="invoiceBlocked" class="lo-order-file__invoice-blocked" role="status">
                    <ldd-status state="warn" :label="$tc('ld-ordo.detail.invoiceBlocked.label')" />
                    <span>{{ invoiceBlockedText }}</span>
                    <router-link v-if="invoiceBlockedLink" :to="invoiceBlockedLink">
                        {{ $tc('ld-ordo.detail.invoiceBlocked.order', 0, { number: invoiceBlocked.orderNumber || '–' }) }}
                    </router-link>
                    <sw-help-text :text="$tc('ld-ordo.detail.invoiceBlocked.help')" />
                </div>
            </div>
            <div class="ldd-header__chips">
                <ldd-workplace-jump
                    :order-id="order?.id || null"
                    :order-number="order?.orderNumber || null"
                    :line-item-id="jumpPosition?.orderLineItemId || null"
                    :position-number="jumpPositionIndex"
                />
            </div>
        </section>

        <lo-payment-gate
            :key="'payment-' + reloadKey"
            :ordo-order-id="ordoOrderId"
            :order-date="order?.orderDateTime || null"
            :payment-request="file.paymentRequest || null"
            :position-numbers="lineItemNumbers"
            :state-names="states"
            @changed="load"
        />

        <mt-card :title="$tc('ld-ordo.detail.positions')" position-identifier="lo-order-positions">
            <table class="lo-order-detail__positions">
                <thead>
                    <tr>
                        <th>{{ $tc('ld-ordo.detail.columnPosition') }}</th>
                        <th class="lo-num">{{ $tc('ld-ordo.detail.columnQuantity') }}</th>
                        <th>{{ $tc('ld-ordo.detail.columnState') }}</th>
                        <th>{{ $tc('ld-ordo.assignment.column') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="position in positions"
                        :key="position.id"
                        :ref="'position-' + position.id"
                        :class="{ 'is--focus': position.id === focusPositionId }"
                    >
                        <td>
                            <div class="lo-posnr">{{ number(position) }}</div>
                            <strong>{{ position.orderLineItem?.label }}</strong>
                            <div v-if="position.orderLineItem?.payload?.productNumber" class="ldd-muted">{{ position.orderLineItem.payload.productNumber }}</div>
                        </td>
                        <td class="lo-num">{{ position.orderLineItem?.quantity }}</td>
                        <td>
                            <lo-position-state :state="position.stateMachineState" />
                            <div v-if="position.holdReason" class="ldd-muted">{{ position.holdReason }}</div>
                            <div v-if="canResetShipping(position)" class="lo-order-detail__reset">
                                <mt-button size="x-small" variant="secondary" @click="resetting = position">
                                    {{ $tc('ld-ordo.shippingReset.button') }}
                                </mt-button>
                                <sw-help-text :text="$tc('ld-ordo.shippingReset.help')" />
                            </div>
                        </td>
                        <td>
                            <template v-if="assignments[position.id]">
                                <ldd-status v-if="!assignments[position.id].target" state="warn" :label="$tc('ld-ordo.assignment.open')" />
                                <strong v-else>{{ targetLabel(assignments[position.id]) }}</strong>
                                <ldd-chip
                                    v-if="assignments[position.id].redirected"
                                    color="c3"
                                    :label="$tc('ld-ordo.assignment.redirected')"
                                    :title="$tc('ld-ordo.assignment.redirectedHelp', { supplier: assignments[position.id].standardSupplierName || $tc('ld-ordo.assignment.noStandard') })"
                                />
                                <div class="ldd-muted">
                                    {{ sourceLabel(assignments[position.id]) }}
                                    <template v-if="assignments[position.id].purchaseTotal !== null && assignments[position.id].purchaseTotal !== undefined">
                                        · {{ $tc('ld-ordo.assignment.purchase', { value: currency(assignments[position.id].purchaseTotal) }) }}
                                    </template>
                                </div>
                                <mt-button
                                    v-if="canAssign && assignments[position.id].changeable"
                                    size="x-small"
                                    variant="secondary"
                                    @click="assigningCancel = false; assigning = position"
                                >
                                    {{ $tc('ld-ordo.assignment.change') }}
                                </mt-button>
                                <mt-button
                                    v-else-if="canAssign && assignments[position.id].cancelable"
                                    size="x-small"
                                    variant="secondary"
                                    :title="$tc('ld-ordo.cancel.buttonHelp', { number: assignments[position.id].supplierOrderNumber || '' })"
                                    @click="openCancel(position)"
                                >
                                    {{ $tc('ld-ordo.cancel.button') }}
                                </mt-button>
                                <div v-else-if="assignments[position.id].locked && assignments[position.id].target" class="ldd-muted">
                                    {{ $tc('ld-ordo.assignment.locked') }}
                                </div>
                            </template>
                            <div v-if="position.supplierReference || (canAssign && position.target !== 'internal')" class="lo-order-detail__reference">
                                <span class="ldd-muted">{{ $tc('ld-ordo.supplierReference.label') }}:</span>
                                <strong v-if="position.supplierReference">{{ position.supplierReference }}</strong>
                                <span v-else class="ldd-muted">–</span>
                                <ldd-chip
                                    v-if="position.supplierReference && position.supplierReferenceSource"
                                    :color="position.supplierReferenceSource === 'manual' ? 'c3' : 'c1'"
                                    :label="$tc('ld-ordo.supplierReference.source.' + (position.supplierReferenceSource === 'manual' ? 'manual' : 'automatic'))"
                                    :title="$tc('ld-ordo.supplierReference.sourceHelp.' + (position.supplierReferenceSource === 'manual' ? 'manual' : 'automatic'))"
                                />
                                <mt-button
                                    v-if="canAssign"
                                    size="x-small"
                                    variant="secondary"
                                    :title="$tc('ld-ordo.supplierReference.editHelp')"
                                    @click="editingReference = position"
                                >
                                    {{ $tc(position.supplierReference ? 'ld-ordo.supplierReference.edit' : 'ld-ordo.supplierReference.add') }}
                                </mt-button>
                            </div>
                        </td>
                        <td class="lo-order-detail__action">
                            <sw-context-button
                                :disabled="!canEdit || !(transitions[position.id] || []).length"
                                v-tooltip="{ message: canEdit ? $tc('ld-ordo.detail.noTransitions') : $tc('sw-privileges.tooltip.warning'), disabled: canEdit && (transitions[position.id] || []).length > 0 }"
                            >
                                <template #button>
                                    <mt-button size="small" variant="secondary" :disabled="!canEdit || !(transitions[position.id] || []).length">
                                        {{ $tc('ld-ordo.detail.changeState') }}
                                        <mt-icon name="regular-chevron-down-xs" size="12px" />
                                    </mt-button>
                                </template>
                                <sw-context-menu-item
                                    v-for="transition in menuTransitions(position)"
                                    :key="transition.action"
                                    :variant="transition.action === 'cancel' ? 'danger' : undefined"
                                    @click="openTransition(position, transition)"
                                >
                                    {{ $tc('ld-ordo.actions.' + transition.action) }}
                                </sw-context-menu-item>
                                <sw-context-menu-item v-if="canForward(position)" @click="openForward(position)">
                                    {{ $tc('ld-ordo.transition.forward') }}…
                                </sw-context-menu-item>
                            </sw-context-button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </mt-card>

        <lo-supplier-orders :key="reloadKey" :ordo-order-id="ordoOrderId" :state-names="states" @changed="load" />

        <!-- Reklamationen der Akte (Vertrag 5.7): Liste, Erfassen von Hand, Sprung in die Reklamation -->
        <lo-order-complaints :ordo-order-id="ordoOrderId" :position-id="focusPositionId" @changed="load" />

        <lo-archive-files
            v-if="acl.can('ld_ordo.archive')"
            :key="'archive-' + reloadKey"
            :ordo-order-id="ordoOrderId"
            :position-numbers="lineItemNumbers"
        />

        <mt-card :title="$tc('ld-ordo.detail.protocol')" position-identifier="lo-order-protocol">
            <div v-if="canNote" class="lo-order-detail__note">
                <mt-textarea
                    v-model="noteText"
                    :label="$tc('ld-ordo.detail.noteLabel')"
                    :help-text="$tc('ld-ordo.detail.noteHelp')"
                    :placeholder="$tc('ld-ordo.detail.notePlaceholder')"
                />
                <mt-button variant="secondary" :disabled="!noteText.trim() || isSaving" @click="saveNote">
                    {{ $tc('ld-ordo.detail.noteSave') }}
                </mt-button>
            </div>
            <ol class="lo-order-detail__events">
                <li v-for="event in events" :key="event.id">
                    <span class="ldd-muted">{{ formatDateTime(event.createdAt) }} · {{ event.userName || $tc('ld-ordo.detail.automatic') }}</span>
                    <div>{{ eventText(event) }}</div>
                    <div v-if="event.message" class="lo-order-detail__message">{{ event.message }}</div>
                </li>
            </ol>
        </mt-card>
    </template>
        <lo-assignment-modal
            v-if="assigning"
            :position="assigning"
            :assignment="assignments[assigning.id]"
            :cancel="assigningCancel"
            @close="assigning = null; assigningCancel = false"
            @done="onAssigned"
        />
        <lo-supplier-reference-modal
            v-if="editingReference"
            :position="editingReference"
            @close="editingReference = null"
            @done="onReferenceDone"
        />
        <lo-shipping-reset-modal
            v-if="resetting"
            :position="resetting"
            @close="resetting = null"
            @done="onResetDone"
        />
        <lo-transition-modal
            v-if="pending"
            :position="pending.position"
            :transitions="transitions[pending.position.id] || []"
            :action="pending.action"
            :state-names="states"
            @close="pending = null"
            @done="onTransitionDone"
        />
</div>`,

    inject: ['repositoryFactory', 'acl'],

    mixins: [Mixin.getByName('notification')],

    emits: ['loaded'],

    props: {
        ordoOrderId: { type: String, required: true },
        /** Position, zu der die Suche gesprungen ist (Vertrag 1.9, 5.6): wird hervorgehoben und angescrollt. */
        focusPositionId: { type: String, default: null },
    },

    data() {
        return { file: null, transitions: {}, states: {}, isLoading: true, isSaving: false, pending: null, noteText: '', assignments: {}, assigning: null, assigningCancel: false, reloadKey: 0, resetting: null, editingReference: null };
    },

    computed: {
        repository() {
            return this.repositoryFactory.create('ld_ordo_order');
        },
        order() {
            return this.file?.order || null;
        },
        positions() {
            return [...(this.file?.positions || [])].sort((a, b) => (a.orderLineItem?.position ?? 0) - (b.orderLineItem?.position ?? 0));
        },
        events() {
            return [...(this.file?.events || [])].sort((a, b) => (a.createdAt < b.createdAt ? 1 : -1));
        },
        canEdit() {
            // Arbeitsbereiche (Datenprüfung, Produktion, Versand) dürfen in ihrer Warteschlange schalten; der Server prüft
            return ['ld_ordo.editor', 'ld_ordo.artwork', 'ld_ordo.production', 'ld_ordo.shipping'].some((key) => this.acl.can(key));
        },
        canAssign() {
            return this.acl.can('ld_ordo.editor');
        },
        /** „Best.-Nr. - Pos.“ je Bestellposition, für das Archiv (Dateien kennen nur die orderLineItemId). */
        lineItemNumbers() {
            return Object.fromEntries((this.file?.positions || []).map((position) => [position.orderLineItemId, this.number(position)]));
        },
        /** Position für den Sprung in andere Arbeitsplätze: die angesprungene (Suche, Einsprung), sonst keine. */
        jumpPosition() {
            return this.focusPositionId ? (this.file?.positions || []).find((position) => position.id === this.focusPositionId) || null : null;
        },
        /** Positionsnummer in der Bestellung (1, 2 …) für Opus „269453-1“. */
        jumpPositionIndex() {
            const position = this.jumpPosition;
            if (!position) {
                return null;
            }
            return position.positionIndex ?? (position.orderLineItem?.parentId ? null : position.orderLineItem?.position ?? null);
        },
        /** Sperre des Rechnungskaufs je Kunde aus Pecunias Mahnwesen (5.10.2), sonst null. */
        invoiceBlocked() {
            return activeBlock(this.file?.invoiceBlocked);
        },
        invoiceBlockedText() {
            const value = this.invoiceBlocked;
            if (!value) {
                return '';
            }
            const reason = value.reason || this.$tc('ld-ordo.detail.invoiceBlocked.noReason');
            return value.since
                ? this.$tc('ld-ordo.detail.invoiceBlocked.text', 0, { reason, date: this.formatDate(value.since) })
                : reason;
        },
        /** Verweis auf die Akte mit dem Sperr-Eintrag, nur wenn es eine andere ist; im Vollbild-Arbeitsplatz dort bleiben. */
        invoiceBlockedLink() {
            return blockLink(this.invoiceBlocked, this.ordoOrderId, this.$route);
        },
        canReset() {
            return this.acl.can('ld_ordo.editor');
        },
        canNote() {
            return this.canEdit;
        },
        customerName() {
            const customer = this.order?.orderCustomer;
            return customer ? (customer.company || `${customer.firstName || ''} ${customer.lastName || ''}`.trim()) : '–';
        },
        httpClient() {
            return Shopware.Application.getContainer('init').httpClient;
        },
        headers() {
            return { Authorization: `Bearer ${Shopware.Service('loginService').getToken()}` };
        },
    },

    watch: {
        ordoOrderId() {
            this.load();
        },
    },

    created() {
        this.load();
        this.loadStateNames();
    },

    methods: {
        async load() {
            this.isLoading = true;
            const criteria = new Criteria(1, 1);
            criteria.setIds([this.ordoOrderId]);
            criteria.addAssociation('order.orderCustomer');
            criteria.getAssociation('positions').addAssociation('stateMachineState').addAssociation('orderLineItem').addAssociation('stage');
            criteria.getAssociation('events').setLimit(200);
            try {
                this.file = (await this.repository.search(criteria)).first();
                this.$emit('loaded', this.file);
                this.reloadKey += 1;
                await Promise.all([this.loadTransitions(), this.loadAssignments()]);
                this.$nextTick(() => this.scrollToFocus());
            } finally {
                this.isLoading = false;
            }
        },

        async loadTransitions() {
            // F31 a (Vertrag 1.11): eine Anfrage für alle Positionen der Akte statt einer je Position
            if (!this.file?.id) {
                this.transitions = {};
                return;
            }
            const { data } = await this.httpClient.get(`/_action/ld-ordo/order/${this.file.id}/transitions`, { headers: this.headers });
            this.transitions = data?.positions || {};
        },

        async loadStateNames() {
            const criteria = new Criteria(1, 50);
            criteria.addFilter(Criteria.equals('stateMachine.technicalName', 'ld_ordo_position.state'));
            const states = await this.repositoryFactory.create('state_machine_state').search(criteria);
            this.states = Object.fromEntries(states.map((state) => [state.technicalName, stateLabel(this, state)]));
        },

        stateName(technicalName) {
            return this.states[technicalName] || technicalName || '–';
        },

        async loadAssignments() {
            const { data } = await this.httpClient.get(`/_action/ld-ordo/order/${this.ordoOrderId}/supplier-candidates`, { headers: this.headers });
            this.assignments = data.positions || {};
        },

        targetLabel(assignment) {
            if (assignment.target === 'internal') {
                return this.$tc('ld-ordo.assignment.internal');
            }
            return assignment.supplierName || this.$tc('ld-ordo.assignment.unknownSupplier');
        },

        sourceLabel(assignment) {
            return assignment.source ? this.$tc(`ld-ordo.assignment.source.${assignment.source}`) : this.$tc('ld-ordo.assignment.noCandidate');
        },

        async onAssigned() {
            this.assigning = null;
            this.assigningCancel = false;
            await this.load();
        },

        openCancel(position) {
            this.assigningCancel = true;
            this.assigning = position;
        },

        menuTransitions(position) {
            return (this.transitions[position.id] || []).filter((transition) => !transition.action.startsWith(MOVE_PREFIX));
        },

        canForward(position) {
            return (this.transitions[position.id] || []).some((transition) => transition.action.startsWith(MOVE_PREFIX));
        },

        openTransition(position, transition) {
            this.pending = { position, action: transition.action };
        },

        openForward(position) {
            this.pending = { position, action: null };
        },

        /** „Auf Teilweise versendet zurücksetzen“ (F25 a): nur bei Status `shipped` oder Stand „Komplett versendet“. */
        canResetShipping(position) {
            return this.canReset && (position.stateMachineState?.technicalName === 'shipped'
                || position.stage?.technicalName === 'shipping_shipped');
        },

        number(position) {
            return positionNumber(position, this.order?.orderNumber);
        },

        async onReferenceDone() {
            this.editingReference = null;
            await this.load();
        },

        scrollToFocus() {
            const row = this.focusPositionId ? this.$refs[`position-${this.focusPositionId}`] : null;
            const element = Array.isArray(row) ? row[0] : row;
            element?.scrollIntoView?.({ block: 'center', behavior: 'smooth' });
        },

        async onResetDone() {
            this.resetting = null;
            await this.load();
        },

        async onTransitionDone() {
            this.pending = null;
            await this.load();
        },

        async saveNote() {
            this.isSaving = true;
            try {
                await this.httpClient.post(`/_action/ld-ordo/order/${this.ordoOrderId}/note`, { text: this.noteText }, { headers: this.headers });
                this.noteText = '';
                await this.load();
            } catch (error) {
                this.createNotificationError({ message: error?.response?.data?.errors?.[0]?.detail || this.$tc('ld-ordo.detail.errorNote') });
            } finally {
                this.isSaving = false;
            }
        },

        positionLabel(positionId) {
            return this.file?.positions?.find((position) => position.id === positionId)?.orderLineItem?.label || '';
        },

        archiveKind(kind) {
            const key = `ld-ordo.archive.kinds.${kind}`;
            return this.$te(key) ? this.$tc(key) : kind;
        },

        eventText(event) {
            const payload = event.payload || {};
            if (event.type === 'state_changed') {
                return this.$tc('ld-ordo.events.state_changed', {
                    position: this.positionLabel(event.positionId),
                    from: this.stateName(payload.from),
                    to: this.stateName(payload.to),
                });
            }
            if (['supplier_order_confirmed', 'supplier_order_shipped', 'supplier_order_rejected'].includes(event.type)) {
                return this.$tc(`ld-ordo.events.${event.type}`, {
                    number: payload.number || '',
                    supplier: payload.supplier || '',
                    details: this.replyDetails(event.type, payload),
                });
            }
            if (['supplier_order_sent', 'supplier_order_failed', 'supplier_order_cancelled', 'supplier_order_cancel_failed'].includes(event.type)) {
                return this.$tc(`ld-ordo.events.${event.type}`, { number: payload.number || '', supplier: payload.supplier || '' });
            }
            if (['archive_stored', 'archive_read', 'archive_deleted'].includes(event.type)) {
                return this.$tc(`ld-ordo.events.${event.type}`, {
                    position: this.positionLabel(event.positionId),
                    kind: payload.kind ? this.archiveKind(payload.kind) : '',
                    version: payload.version ?? '',
                    count: payload.count ?? 0,
                });
            }
            if (['task_created', 'task_done', 'task_snoozed'].includes(event.type)) {
                const typeKey = `ld-ordo.tasks.types.${payload.type}`;
                const position = event.positionId ? this.positionLabel(event.positionId) : '';
                return this.$tc(`ld-ordo.events.${event.type}`, {
                    type: this.$te(typeKey) ? this.$tc(typeKey) : (payload.type || ''),
                    position: position ? ` – „${position}“` : (payload.supplier ? ` – ${payload.supplier}` : ''),
                    until: this.formatDateTime(payload.until),
                });
            }
            if (event.type === 'shipping_reset') {
                // Vertrag 1.7: Details (Status, Abschluss, Grund) stehen in event.message darunter
                const position = this.positionLabel(event.positionId);
                return `${this.$tc('ld-ordo.events.shipping_reset')}${position ? ` – „${position}“` : ''}`;
            }
            if (event.type === 'stage_changed') {
                // Stand je Position (Vertrag 5.2): message = Name des neuen Stands
                const reason = payload.reason ? ` – ${payload.reason}` : '';
                return this.$tc(`ld-ordo.events.stage_changed_${payload.source === 'manual' ? 'manual' : 'automatic'}`, {
                    position: this.positionLabel(event.positionId),
                    stage: event.message || payload.technicalName || '',
                    reason,
                });
            }
            if (event.type === 'assigned') {
                const target = payload.target === 'internal'
                    ? this.$tc('ld-ordo.assignment.internal')
                    : (payload.supplier || this.$tc('ld-ordo.assignment.unknownSupplier'));
                return this.$tc('ld-ordo.events.assigned', {
                    position: this.positionLabel(event.positionId),
                    target: payload.target ? target : this.$tc('ld-ordo.assignment.open'),
                    source: payload.source ? this.$tc(`ld-ordo.assignment.source.${payload.source}`) : '',
                });
            }
            return this.$tc(`ld-ordo.events.${event.type}`, { count: payload.positions ?? 0 });
        },

        /** Zusatz zu Lieferanten-Antworten (LieferLotse 0.19.0): Termin, Referenz, Sendungen, Fehlertext. */
        replyDetails(type, payload) {
            const parts = [];
            if (type === 'supplier_order_confirmed') {
                if (payload.deliveryDate) {
                    parts.push(this.$tc('ld-ordo.eventDetails.deliveryDate', 0, { date: this.formatDate(payload.deliveryDate) }));
                }
                if (payload.reference) {
                    parts.push(this.$tc('ld-ordo.eventDetails.reference', 0, { reference: payload.reference }));
                }
            } else if (type === 'supplier_order_shipped') {
                const tracking = [payload.carrier, (payload.trackingCodes || []).join(', ')].filter(Boolean).join(': ');
                if (tracking) {
                    parts.push(tracking);
                }
                parts.push(this.$tc('ld-ordo.eventDetails.shipped', payload.positions ?? 0, { count: payload.positions ?? 0 }));
                if (payload.partial) {
                    parts.push(this.$tc('ld-ordo.eventDetails.partial', payload.partial, { count: payload.partial }));
                }
                if (payload.alreadyShipped) {
                    parts.push(this.$tc('ld-ordo.eventDetails.alreadyShipped', payload.alreadyShipped, { count: payload.alreadyShipped }));
                }
                if (payload.skipped?.length) {
                    parts.push(this.$tc('ld-ordo.eventDetails.skipped', payload.skipped.length, { count: payload.skipped.length }));
                }
            } else if (payload.errorCode) {
                parts.push(payload.errorCode);
            }
            if (payload.matchedBy === 'fallback') {
                parts.push(this.$tc('ld-ordo.eventDetails.fallback'));
            }
            return parts.length ? ` – ${parts.join(' · ')}` : '';
        },

        formatDate(value) {
            return value ? Shopware.Utils.format.date(value, { hour: undefined, minute: undefined }) : '–';
        },

        formatDateTime(value) {
            return value ? Shopware.Utils.format.date(value) : '';
        },

        currency(value) {
            return value === undefined || value === null ? '–' : Shopware.Utils.format.currency(value, 'EUR');
        },
    },
};
