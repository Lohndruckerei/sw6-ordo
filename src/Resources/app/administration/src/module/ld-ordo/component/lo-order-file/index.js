import { MOVE_PREFIX, positionNumber, stateLabel } from '../../constants';
import { dueDay } from '../../page/lo-workspace/queue';
import { ON_HOLD, resumeTransition, stateBeforeHold } from '../lo-order-panel/panel';
import { languageContext } from '../../service/admin-language';
import { activeBlock, blockLink } from './invoice-blocked';
import { mayReroute } from '../lo-order-path/path';
import { eventMethods } from './events';
import { withMethodEvents } from './vectura-method';
import { apiErrorText, authHeaders } from '../../../../ld-admin-design/api';
import * as fmt from '../../../../ld-admin-design/format';
import { fetchDeadlines } from '../../deadline';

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
        <!-- 1.39 (Admin-Design 7.41 Regel 5): Kopf der Akte über ldd-station-head statt handgebautem ldd-header; Termin-Chip = frühester
             Termin der Positionen, rechts der Sprung in andere Arbeitsplätze (7.15), darunter „Rechnungskauf gesperrt“ (Vertrag 1.17).
             G8 (Gesamttest 25.12.): Die Bestellnummer steht schon in Pfad und Überschrift; die Kopfkarte (DESIGN.md 7.5) nennt den Kunden
             als Titel, die Meta-Zeile Betrag und Datum. -->
        <ldd-station-head
            class="lo-order-file__header"
            name="ordo-akte"
            :title="headTitle"
            :info="$tc('ld-ordo.detail.info.text')"
        >
            <template #title-extra>
                <ldd-urgency-chip v-if="earliestDue" :due="earliestDue" />
            </template>
            <template #chips>
                <ldd-shopware-order-button v-if="order?.id" :order-id="order.id" />
                <ldd-workplace-jump
                    :order-id="order?.id || null"
                    :order-number="order?.orderNumber || null"
                    :line-item-id="jumpPosition?.orderLineItemId || null"
                    :position-number="jumpPositionIndex"
                />
            </template>
            <template #meta>
                <span>{{ $tc('ld-ordo.list.columnAmount') }}: <b>{{ currency(order?.amountNet) }}</b></span>
                <span>{{ $tc('ld-ordo.list.columnDate') }}: <b>{{ formatDate(order?.orderDateTime) }}</b></span>
            </template>
            <template v-if="invoiceBlocked" #notice>
                <ldd-status state="warn" :label="$tc('ld-ordo.detail.invoiceBlocked.label')" />
                <span>{{ invoiceBlockedText }}</span>
                <router-link v-if="invoiceBlockedLink" :to="invoiceBlockedLink">
                    {{ $tc('ld-ordo.detail.invoiceBlocked.order', 0, { number: invoiceBlocked.orderNumber || '–' }) }}
                </router-link>
                <sw-help-text :text="$tc('ld-ordo.detail.invoiceBlocked.help')" />
            </template>
        </ldd-station-head>

        <!-- Welle 5 (DESIGN.md 7.20/7.30): Aktionsleiste mit allen gemeinsamen Knöpfen, Hauptschritt zuerst. Im Arbeitsplatz steht sie
             im Slot station-actions des Rahmens (actions-outside), hier nur auf der Admin-Seite der Akte -->
        <mt-card v-if="pathPosition && !actionsOutside" class="lo-order-file__path" position-identifier="lo-order-file-path">
            <lo-order-file-actions
                :key="'actions-' + pathPosition.id + '-' + reloadKey"
                :ordo-order-id="ordoOrderId"
                :position="pathPosition"
                :order-id="order?.id || null"
                :order-number="order?.orderNumber || null"
                :station-id="$route?.query?.station || null"
                @changed="load"
            />
        </mt-card>

        <!-- G-26: Versandangaben des Kunden (Referenz, Kommission, neutraler Absender, Lieferschein beilegen) für Heiner und Lisa -->
        <lo-dispatch-notes :key="'dispatch-' + reloadKey" :ordo-order-id="ordoOrderId" :position-numbers="lineItemNumbers" />

        <lo-payment-gate
            :key="'payment-' + reloadKey"
            :ordo-order-id="ordoOrderId"
            :order-date="order?.orderDateTime || null"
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
                            <!-- 1.53 (5.35.3): Abweichungen von der Bestellung mit Hinweis / Nachberechnen / Stillschweigend -->
                            <lo-position-deviations :ordo-order-id="ordoOrderId" :position-id="position.id" @changed="load" />
                        </td>
                        <td class="lo-num">{{ position.orderLineItem?.quantity }}</td>
                        <td>
                            <lo-position-state :state="position.stateMachineState" />
                            <div v-if="deadlines[position.id]" class="lo-order-file__deadline"><lo-deadline-status :deadline="deadlines[position.id]" /></div>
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
                                    v-if="canReroute && assignments[position.id].changeable"
                                    size="x-small"
                                    variant="secondary"
                                    @click="assigningCancel = false; assigning = position"
                                >
                                    {{ $tc('ld-ordo.assignment.change') }}
                                </mt-button>
                                <mt-button
                                    v-else-if="canReroute && assignments[position.id].cancelable"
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
                            <!-- Welle 5: ohne Recht oder ohne möglichen Wechsel kein Knopf (statt grau) -->
                            <!-- 1.52: „Weiterleiten…“ (Sprung an jede Station) entfällt, dafür „Verschieben“ in der Aktionsleiste (7.51) -->
                            <sw-context-button v-if="canEdit && (menuTransitions(position).length || resumeOf(position))">
                                <template #button>
                                    <mt-button size="small" variant="secondary">
                                        {{ $tc('ld-ordo.detail.changeState') }}
                                        <mt-icon name="regular-chevron-down-xs" size="12px" />
                                    </mt-button>
                                </template>
                                <!-- Testtag B14: bei „Angehalten“ zuerst „Fortsetzen“ (zurück in den Status davor), wie in der Seitenleiste -->
                                <sw-context-menu-item v-if="resumeOf(position)" @click="openTransition(position, resumeOf(position))">
                                    {{ $tc('ld-ordo.panel.resume') }} → {{ stateName(resumeOf(position).to) }}
                                </sw-context-menu-item>
                                <sw-context-menu-item
                                    v-for="transition in menuTransitions(position)"
                                    :key="transition.action"
                                    :variant="transition.action === 'cancel' ? 'danger' : undefined"
                                    @click="openTransition(position, transition)"
                                >
                                    {{ $tc('ld-ordo.actions.' + transition.action) }}
                                </sw-context-menu-item>
                            </sw-context-button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </mt-card>

        <!-- Welle 5 (DESIGN.md 7.31): Zusatzinfos unten, eingeklappt, feste Reihenfolge; leere Abschnitte entfallen -->
        <ldd-sections class="lo-order-file__sections">
            <ldd-section kind="order" name="ordo-akte" :count="positions.length" :summary="customerSummary">
                <ul class="lo-order-file__customer">
                    <li v-for="position in positions" :key="position.id">
                        <span class="lo-posnr">{{ number(position) }}</span>
                        <strong>{{ position.orderLineItem?.label }}</strong>
                        <div>
                            <span class="ldd-muted">{{ $tc('ld-ordo.panel.customerStage') }}:</span>
                            {{ customerStage(position) || $tc('ld-ordo.panel.noStage') }}
                            <span v-if="internalStage(position)" class="ldd-muted">
                                · {{ $tc('ld-ordo.panel.internalStage', 0, { stage: internalStage(position) }) }}
                            </span>
                        </div>
                    </li>
                </ul>
            </ldd-section>

            <ldd-section v-if="canReadEvents" kind="notes" name="ordo-akte" :count="notes.length || null" :summary="notesSummary">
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
                <ldd-timeline v-if="notes.length" :entries="timelineEntries(notes)" :limit="5" />
            </ldd-section>

            <ldd-section
                v-if="hasSupplierPositions"
                name="ordo-akte-lieferant"
                icon="regular-shopping-cart"
                :title="$tc('ld-ordo.supplierOrders.title')"
                :count="supplierPositionCount"
            >
                <lo-supplier-orders :key="reloadKey" :ordo-order-id="ordoOrderId" :state-names="states" @changed="load" />
            </ldd-section>

            <!-- Reklamationen der Akte (Vertrag 5.7): mit Einträgen oder mit dem Recht, eine zu erfassen -->
            <ldd-section
                v-if="complaintCount || canCreateComplaint"
                ref="complaintSection"
                name="ordo-akte-reklamation"
                icon="regular-exclamation-triangle"
                :title="$tc('ld-ordo.complaint.order.title')"
                :count="complaintCount || null"
                :summary="complaintCount ? '' : $tc('ld-ordo.complaint.order.empty')"
            >
                <!-- W-27 (Volltest 3): Knopf im Kopf, auch bei zugeklapptem Abschnitt sichtbar -->
                <template v-if="canCreateComplaint" #actions>
                    <mt-button size="small" variant="secondary" :title="$tc('ld-ordo.complaint.order.createHelp')" @click="requestCreate('complaint')">
                        <mt-icon name="regular-plus-xs" size="12px" /> {{ $tc('ld-ordo.complaint.order.create') }}
                    </mt-button>
                </template>
                <lo-order-complaints
                    :ordo-order-id="ordoOrderId"
                    :position-id="focusPositionId"
                    :create-request="canCreateComplaint ? complaintCreate : null"
                    @create-started="complaintCreate = 0"
                    @changed="onComplaintsChanged"
                />
            </ldd-section>

            <!-- G-34 (Gesamttest 21.12.): Retouren der Akte mit „Retoure anlegen“ (Vertrag 5.17.5), auch im Kundenservice-Arbeitsplatz -->
            <ldd-section
                v-if="order?.id && (returnCount || canCreateReturn)"
                ref="returnSection"
                name="ordo-akte-retouren"
                icon="regular-undo"
                :title="$tc('ld-ordo-service.returns.title')"
                :count="returnCount || null"
                :summary="returnCount ? '' : $tc('ld-ordo-service.returns.orderEmpty')"
            >
                <template v-if="canCreateReturn" #actions>
                    <mt-button size="small" variant="secondary" @click="requestCreate('return')">
                        <mt-icon name="regular-undo" size="14px" /> {{ $tc('ld-ordo-service.returns.create') }}
                    </mt-button>
                </template>
                <lo-order-returns
                    :key="'returns-' + reloadKey"
                    :ordo-order-id="ordoOrderId"
                    :order-id="order.id"
                    embedded
                    :can-create="canCreateReturn"
                    :create-request="canCreateReturn ? returnCreate : null"
                    @create-started="returnCreate = 0"
                    @loaded="returnCount = $event"
                />
            </ldd-section>

            <ldd-section v-if="acl.can('ld_ordo.archive')" name="ordo-akte-archiv" icon="regular-archive" :title="$tc('ld-ordo.archive.title')">
                <lo-archive-files
                    :key="'archive-' + reloadKey"
                    :ordo-order-id="ordoOrderId"
                    :position-numbers="lineItemNumbers"
                />
            </ldd-section>

            <!-- B2 (1.40): Mails an den Kunden, eingeklappt vor „Protokoll“ (7.31); lädt erst beim Öffnen -->
            <ldd-section v-if="canSeeMails && mailCount" name="ordo-akte-mails" icon="regular-envelope" :title="$tc('ld-ordo.mails.title')" :count="mailCount">
                <lo-order-mails :ordo-order-id="ordoOrderId" />
            </ldd-section>

            <ldd-section v-if="log.length" kind="log" name="ordo-akte" :count="log.length">
                <ldd-timeline :entries="timelineEntries(log)" :limit="10" group-by-day />
            </ldd-section>

            <!-- 1.39 (5.11.5): Einschübe anderer Plugins (window.ldOrdoFileSlots), eingeklappt unter Ordos Karten -->
            <ldd-section
                v-for="slot in fileSlots"
                :key="'slot-' + slot.key"
                :name="'ordo-akte-' + slot.key"
                icon="regular-puzzle-piece"
                :title="slot.title"
                :default-open="slot.open"
            >
                <component
                    :is="slot.component"
                    :order-id="order?.id || null"
                    :ordo-order-id="ordoOrderId"
                    :line-item-ids="positions.map((position) => position.orderLineItemId)"
                    :focus-line-item-id="jumpPosition?.orderLineItemId || null"
                    @changed="load"
                />
            </ldd-section>

            <!-- Erklärung zum Zahlungstor (früher offen im Bereich Zahlung) -->
            <ldd-section kind="help" name="ordo-akte">
                <p><strong>{{ $tc('ld-ordo.payment.info.title') }}</strong></p>
                <p>{{ $tc('ld-ordo.payment.info.text') }}</p>
            </ldd-section>
        </ldd-sections>
    </template>
    <!-- Volltest 3 W-25: falsche ID (z. B. Shopware-Bestell-ID statt Akte) – Meldung statt endlosem „Bestellung …“ -->
    <ldd-empty-state
        v-else
        variant="filter"
        icon="regular-search"
        :title="$tc('ld-ordo.detail.notFound.title')"
        :text="$tc('ld-ordo.detail.notFound.text')"
    />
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

    mixins: [Mixin.getByName('notification'), Mixin.getByName('lo-edit')],

    emits: ['loaded', 'path-position'],

    props: {
        ordoOrderId: { type: String, required: true },
        /** Position, zu der die Suche gesprungen ist (Vertrag 1.9, 5.6): wird hervorgehoben und angescrollt. */
        focusPositionId: { type: String, default: null },
        /** Welle 5: Aktionsleiste steht im Slot `station-actions` des Arbeitsplatz-Rahmens; die Akte meldet nur die Position. */
        actionsOutside: { type: Boolean, default: false },
    },

    data() {
        return { file: null, transitions: {}, states: {}, isLoading: true, isSaving: false, pending: null, noteText: '', assignments: {}, assigning: null, assigningCancel: false, reloadKey: 0, resetting: null, editingReference: null, complaintCount: 0, returnCount: 0, deadlines: {}, complaintCreate: 0, returnCreate: 0 };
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
            // Versandart umgestellt (Vectura sendungen.md 8.4): nur gelesen aus order.customFields, im Protokoll mit Ordos Ereignissen
            return withMethodEvents(this.file?.events, this.file?.order);
        },
        canEdit() {
            // Arbeitsbereiche (Datenprüfung, Produktion, Versand) dürfen in ihrer Warteschlange schalten; der Server prüft
            return this.loCanEdit && ['ld_ordo.editor', 'ld_ordo.artwork', 'ld_ordo.production', 'ld_ordo.shipping'].some((key) => this.acl.can(key));
        },
        canAssign() {
            return this.loCanEdit && this.acl.can('ld_ordo.editor');
        },
        /** Lieferant wechseln bzw. stornieren und umleiten: nur Kundenservice und Chef (1.52.1, wie der Server). */
        canReroute() {
            return this.loCanEdit && mayReroute(this.acl);
        },
        /** „Best.-Nr. - Pos.“ je Bestellposition, für das Archiv (Dateien kennen nur die orderLineItemId). */
        lineItemNumbers() {
            return Object.fromEntries((this.file?.positions || []).map((position) => [position.orderLineItemId, this.number(position)]));
        },
        /** Position für den Sprung in andere Arbeitsplätze: die angesprungene (Suche, Einsprung), sonst keine. */
        /** Position für die Wegknöpfe: die gewählte, sonst die erste noch offene, sonst die erste. */
        pathPosition() {
            const positions = this.positions;
            const closed = ['shipped', 'delivered', 'cancelled', 'completed'];

            return this.jumpPosition
                || positions.find((position) => !closed.includes(position.stateMachineState?.technicalName))
                || positions[0]
                || null;
        },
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
            return this.loCanEdit && this.acl.can('ld_ordo.editor');
        },
        canNote() {
            return this.canEdit;
        },
        canReadEvents() {
            return this.acl.can('ld_ordo_event:read');
        },
        /** Notizen (Typ note) und übriges Protokoll getrennt, neueste zuerst. */
        notes() {
            return this.events.filter((event) => event.type === 'note');
        },
        /** Frühester Termin der offenen Positionen (Kopf der Akte, 7.41). */
        earliestDue() {
            const days = this.positions
                .filter((position) => !['shipped', 'delivered', 'cancelled'].includes(position.stateMachineState?.technicalName))
                .map((position) => dueDay({ ...position, ordoOrder: { order: this.order } }))
                .filter(Boolean)
                .sort();
            return days[0] || null;
        },
        /** Einschübe anderer Plugins (Vertrag 1.39, 5.11.5): registriert, Recht vorhanden, nach `order` sortiert. */
        fileSlots() {
            const registry = Shopware.Component.getComponentRegistry();
            const list = Array.isArray(window.ldOrdoFileSlots) ? window.ldOrdoFileSlots : [];
            return list
                .filter((slot) => slot && slot.key && slot.component && registry.has(slot.component) && (!slot.privilege || this.acl.can(slot.privilege)))
                .map((slot) => ({
                    key: String(slot.key),
                    component: slot.component,
                    order: Number(slot.order ?? 500),
                    open: !!slot.open,
                    title: slot.label && this.$te(slot.label) ? this.$tc(slot.label) : (slot.label || slot.key),
                }))
                .sort((a, b) => a.order - b.order);
        },
        log() {
            return this.events.filter((event) => event.type !== 'note');
        },
        /** B2: gesendete Mails an den Kunden im geladenen Verlauf; die Karte lädt beim Öffnen selbst alle. */
        mailCount() {
            return this.events.filter((event) => event.type === 'mail_sent' && event.payload?.toCustomer).length;
        },
        /** Kundenmails nur für Kundenservice, Chef und Ordo-Bearbeiter. */
        canSeeMails() {
            return this.canReadEvents && ['ld_ordo.service', 'ld_ordo.chef'].some((privilege) => this.acl.can(privilege));
        },
        notesSummary() {
            const latest = this.notes[0];
            return latest ? String(latest.message || '').slice(0, 80) : '';
        },
        /** Zugeklappt: „Kunde sieht …“ der ersten offenen Position (bzw. der gewählten). */
        customerSummary() {
            const position = this.pathPosition;
            const text = position ? this.customerStage(position) : '';
            return text ? `${this.$tc('ld-ordo.panel.customerStage')}: ${text}` : '';
        },
        supplierPositionCount() {
            return this.positions.filter((position) => position.target === 'supplier').length;
        },
        hasSupplierPositions() {
            return this.supplierPositionCount > 0 || Object.values(this.assignments || {}).some((assignment) => assignment?.target && assignment.target !== 'internal');
        },
        canCreateReturn() {
            return this.loCanEdit && this.acl.can('ld_ordo.complaint') && Shopware.Component.getComponentRegistry().has('lo-return-create');
        },
        canCreateComplaint() {
            return this.loCanEdit && this.acl.can('ld_ordo.complaint');
        },
        customerName() {
            const customer = this.order?.orderCustomer;
            return customer ? (customer.company || `${customer.firstName || ''} ${customer.lastName || ''}`.trim()) : '–';
        },
        /** G8: Titel der Kopfkarte = Kunde; ohne Kunden die Bestellnummer wie bisher. */
        headTitle() {
            const name = this.customerName;
            return name && name !== '–' ? name : this.$tc('ld-ordo.detail.title', { number: this.order?.orderNumber || '…' });
        },
        httpClient() {
            return Shopware.Application.getContainer('init').httpClient;
        },
        headers() {
            return authHeaders();
        },
    },

    watch: {
        ordoOrderId() {
            this.load();
        },
        pathPosition: {
            handler(position) {
                this.$emit('path-position', position || null);
            },
        },
    },

    created() {
        this.load();
        this.loadStateNames();
    },

    methods: {
        /** W-27: Abschnitt aufklappen (falls zu) und den Dialog „Reklamation erfassen“ bzw. „Retoure anlegen“ öffnen. */
        requestCreate(kind) {
            const section = this.$refs[kind === 'return' ? 'returnSection' : 'complaintSection'];
            if (section && !section.isOpen) {
                section.toggle();
            }
            if (kind === 'return') {
                this.returnCreate += 1;
            } else {
                this.complaintCreate += 1;
            }
        },

        async load() {
            this.isLoading = true;
            const criteria = new Criteria(1, 1);
            criteria.setIds([this.ordoOrderId]);
            criteria.addAssociation('order.orderCustomer');
            criteria.getAssociation('positions').addAssociation('stateMachineState').addAssociation('orderLineItem').addAssociation('stage')
                .addAssociation('customerStage');
            criteria.getAssociation('events').setLimit(200);
            try {
                this.file = (await this.repository.search(criteria, await languageContext())).first();
                this.$emit('loaded', this.file);
                if (!this.file) {
                    // W-25: keine Akte zu dieser ID – keine Folgeanfragen (die liefen sonst in 500er)
                    return;
                }
                this.reloadKey += 1;
                this.$emit('path-position', this.pathPosition || null);
                await Promise.all([this.loadTransitions(), this.loadAssignments(), this.loadComplaintCount(), this.loadReturnCount(), this.loadDeadlines()]);
                this.$nextTick(() => this.scrollToFocus());
            } finally {
                this.isLoading = false;
            }
        },

        /** 1.41 W3: Liefertermin-Ampel je Position (nur Zusatz, Fehler ohne Meldung). */
        async loadDeadlines() {
            const ids = (this.file?.positions ? [...this.file.positions] : []).map((position) => position.id);
            this.deadlines = ids.length ? await fetchDeadlines(this.httpClient, this.headers, ids) : {};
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

        /** Zahl der Reklamationen der Akte (Abschnitt nur mit Einträgen oder Recht zum Erfassen). */
        async loadComplaintCount() {
            if (!this.acl.can('ld_ordo_complaint:read')) {
                this.complaintCount = 0;
                return;
            }
            try {
                const criteria = new Criteria(1, 1);
                criteria.addFilter(Criteria.equals('ordoOrderId', this.ordoOrderId));
                criteria.setTotalCountMode(1);
                const result = await this.repositoryFactory.create('ld_ordo_complaint').search(criteria);
                this.complaintCount = result.total || 0;
            } catch {
                this.complaintCount = 0;
            }
        },

        /**
         * G-44 (Schlussprüfung 21.12.): Zahl der Retouren schon beim Öffnen der Akte, nicht erst beim Aufklappen –
         * sonst zeigt der eingeklappte Abschnitt „Noch keine Retoure“, obwohl es welche gibt.
         */
        async loadReturnCount() {
            try {
                const { data } = await this.httpClient.get(`/_action/ld-ordo/order/${this.ordoOrderId}/returns`, { headers: this.headers });
                this.returnCount = (data?.returns || []).length;
            } catch {
                this.returnCount = 0;
            }
        },

        onComplaintsChanged() {
            this.loadComplaintCount();
            this.load();
        },

        stageName(stage) {
            return stage?.translated?.name || stage?.name || '';
        },

        /** Was der Kunde sieht: Text für den Kunden, sonst Name des letzten kundensichtbaren Stands (Vertrag 5.2). */
        customerStage(position) {
            const stage = position.customerStage;
            return stage ? (stage.translated?.customerText || stage.customerText || this.stageName(stage)) : '';
        },

        internalStage(position) {
            return position.stage && position.stageId !== position.customerStageId ? this.stageName(position.stage) : '';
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

        /** Testtag B14: Wechsel zurück in den Status vor „Angehalten“ oder null. */
        resumeOf(position) {
            if (position.stateMachineState?.technicalName !== ON_HOLD) {
                return null;
            }

            return resumeTransition(stateBeforeHold(this.file?.events || [], position.id), this.transitions[position.id]);
        },

        openTransition(position, transition) {
            this.pending = { position, action: transition.action };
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
                this.createNotificationError({ message: apiErrorText(error, this.$tc('ld-ordo.detail.errorNote')) });
            } finally {
                this.isSaving = false;
            }
        },

        positionLabel(positionId) {
            return this.file?.positions?.find((position) => position.id === positionId)?.orderLineItem?.label || '';
        },

        ...eventMethods,

        currency(value) {
            return value === undefined || value === null ? '–' : fmt.formatMoney(value);
        },
    },
};
