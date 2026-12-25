import { AREAS, positionNumber, positionTitle, stateLabel } from '../../constants';
import { languageContext } from '../../service/admin-language';
import { eventMethods } from '../lo-order-file/events';
import { withMethodEvents } from '../lo-order-file/vectura-method';
import { visibleAreas } from '../../page/lo-workspace/areas';
import { workspaces } from '../../../../ld-admin-design/workspace';
import { ON_HOLD, hasMoves, resumeTransition, splitEvents, stateBeforeHold } from './panel';
import './lo-order-panel.scss';
import { refreshWorkspaces } from '../../page/lo-workspace/nav';
import { apiErrorText, authHeaders } from '../../../../ld-admin-design/api';

const { Mixin } = Shopware;
const { Criteria } = Shopware.Data;

/**
 * Seitenleiste „Auftrag“ für die Akten anderer Plugins (Vertrag 1.20, 5.11; DESIGN.md 7.17, Slot `side`).
 * Proba, Opus und Vectura binden sie ein, wenn sie registriert ist:
 *   <lo-order-panel :order-id="orderId" :line-item-id="lineItemId" @changed="reload" />
 * Inhalt: Kundenstand und Status je Position, Notizen (lesen, anlegen), Anhalten/Fortsetzen, die letzten
 * Protokolleinträge und „In Ordo öffnen“. Ab 1.22 (5.13.10) je Position der Auftragsweg mit den Knöpfen des Servers
 * (`lo-order-path`), Problem melden, Wiedervorlage und Protokoll über alle Stationen; `compact` zeigt nur Weg und Knöpfe. Gezeigt wird nur, was die Rolle darf; die Rechte prüft der Server
 * (Routen und Entity-Rechte), hier wird nur ausgeblendet. Keine Kopfleiste, keine Seitennavigation.
 */
export default {
    template: `
<section class="lo-order-panel" :aria-label="$tc('ld-ordo.panel.label')">
    <ldd-help-hint v-if="canRead" :title="$tc('ld-ordo.panel.hintTitle')">{{ $tc('ld-ordo.panel.hint') }}</ldd-help-hint>

    <p v-if="!canRead" class="ldd-muted">{{ $tc('ld-ordo.panel.noAccess') }}</p>

    <sw-skeleton v-else-if="isLoading && !loaded" />

    <div v-else-if="loadError" class="lo-order-panel__error" role="alert">
        <ldd-status state="err" :label="$tc('ld-ordo.panel.errorLoad')" />
        <mt-button variant="secondary" size="small" @click="load">{{ $tc('ld-ordo.panel.reload') }}</mt-button>
    </div>

    <mt-empty-state
        v-else-if="loaded && !file"
        class="lo-order-panel__empty"
        :headline="$tc('ld-ordo.panel.emptyTitle')"
        :description="$tc('ld-ordo.panel.emptyText')"
        icon="regular-clipboard"
    />

    <template v-else-if="file">
        <header class="lo-order-panel__head">
            <div>
                <strong class="lo-order-panel__number">{{ $tc('ld-ordo.detail.title', { number: order?.orderNumber || '…' }) }}</strong>
                <div class="ldd-muted">{{ customerName }}</div>
                <!-- ab 1.26 (5.17.2, E6): Angebot → Auftrag -->
                <div v-if="offers.length" class="lo-order-panel__offers">
                    <router-link v-for="offer in offers" :key="offer.id" :to="{ name: 'ld.ordo.offers-open', query: { term: offer.number } }" :title="$tc('ld-ordo-service.offers.fromOfferHelp')">
                        <ldd-chip color="c2" icon="regular-file-text" :label="$tc('ld-ordo-service.offers.fromOffer', 0, { number: offer.number })" />
                    </router-link>
                </div>
                <!-- ab 1.25 (5.16.3, E17): persönliche Kommunikation über Outlook und Starface -->
                <lo-contact-buttons v-if="hasContactButtons" class="lo-order-panel__contact" :order-id="orderId" :line-item-id="lineItemId" />
            </div>
            <a v-if="ordoLink" class="lo-order-panel__open" :href="ordoLink">
                <mt-icon name="regular-external-link" size="14px" />
                {{ $tc('ld-ordo.panel.open') }}
            </a>
        </header>

        <ul class="lo-order-panel__positions">
            <li
                v-for="position in shownPositions"
                :key="position.id"
                class="lo-order-panel__position"
                :class="{ 'is--focus': position.id === focusId }"
            >
                <div class="lo-order-panel__position-title">
                    <span class="lo-posnr">{{ number(position) }}</span>
                    <strong>{{ position.orderLineItem?.label }}</strong>
                </div>
                <!-- Welle 5: Stand in einer Zeile, „Kunde sieht“ darunter (Sprache des Benutzers) -->
                <div v-if="!compact" class="lo-order-panel__facts-line">
                    <lo-position-state :state="position.stateMachineState" />
                    <span v-if="internalStage(position)" class="ldd-muted">{{ internalStage(position) }}</span>
                    <div v-if="position.holdReason" class="ldd-muted">{{ position.holdReason }}</div>
                    <div class="lo-order-panel__customer">
                        <span class="ldd-muted">{{ $tc('ld-ordo.panel.customerStage') }}:</span>
                        {{ customerStage(position) || $tc('ld-ordo.panel.noStage') }}
                        <sw-help-text :text="$tc('ld-ordo.panel.customerStageHelp')" />
                    </div>
                </div>

                <lo-order-path
                    v-if="pathAvailable"
                    :ordo-order-id="file.id"
                    :position-id="position.id"
                    :position="position"
                    :station-id="stationId"
                    :position-label="number(position)"
                    :hide-move="hideMove"
                    :compact="compact"
                    @loaded="onPathLoaded"
                    @changed="onPathChanged"
                />
                <!-- 1.53 (5.35.3): Abweichungen von der Bestellung mit den drei Knöpfen -->
                <lo-position-deviations v-if="!compact" :ordo-order-id="file.id" :position-id="position.id" compact />

                <div v-if="!pathReady && mayAct(position) && acting?.position.id !== position.id" class="lo-order-panel__actions">
                    <mt-button v-if="holdOf(position)" variant="secondary" size="small" @click="startAct(position, 'hold')">
                        <mt-icon name="regular-pause" size="14px" />
                        {{ $tc('ld-ordo.panel.hold') }}
                    </mt-button>
                    <mt-button v-if="canResume(position)" variant="primary" size="small" @click="startAct(position, 'resume')">
                        <mt-icon name="regular-play" size="14px" />
                        {{ $tc('ld-ordo.panel.resume') }}
                    </mt-button>
                </div>

                <form v-if="acting?.position.id === position.id" class="lo-order-panel__act" @submit.prevent="submitAct">
                    <p>{{ actText }}</p>
                    <mt-textarea
                        v-model="acting.reason"
                        :label="$tc('ld-ordo.detail.reasonRequired')"
                        :help-text="$tc(acting.mode === 'hold' ? 'ld-ordo.panel.holdHelp' : 'ld-ordo.panel.resumeHelp')"
                        :placeholder="$tc(acting.mode === 'hold' ? 'ld-ordo.detail.reasonPlaceholder' : 'ld-ordo.panel.resumePlaceholder')"
                        required
                    />
                    <div class="lo-order-panel__act-buttons">
                        <mt-button variant="secondary" size="small" :disabled="isSaving" @click="acting = null">
                            {{ $tc('global.default.cancel') }}
                        </mt-button>
                        <mt-button
                            variant="primary"
                            size="small"
                            type="submit"
                            :disabled="isSaving || !acting.reason.trim()"
                            :is-loading="isSaving"
                        >
                            {{ $tc(acting.mode === 'hold' ? 'ld-ordo.panel.hold' : 'ld-ordo.panel.resume') }}
                        </mt-button>
                    </div>
                </form>
            </li>
        </ul>
        <button
            v-if="otherPositions.length"
            type="button"
            class="lo-order-panel__more"
            :aria-expanded="showOthers ? 'true' : 'false'"
            @click="showOthers = !showOthers"
        >
            <mt-icon :name="showOthers ? 'regular-chevron-up-s' : 'regular-chevron-down-s'" size="12px" />
            {{ $tc(showOthers ? 'ld-ordo.panel.lessPositions' : 'ld-ordo.panel.morePositions', otherPositions.length, { count: otherPositions.length }) }}
        </button>

        <!-- Welle 5 (DESIGN.md 7.31): Kopf, Position und Aktionsleiste offen; Zahlung (mit Nachberechnungen), Versand, Rechnung,
             Notizen und letzte Einträge eingeklappt, feste Reihenfolge. Inhalte laden erst beim Öffnen. -->
        <ldd-sections v-if="!compact && file" class="lo-order-panel__sections">
            <ldd-section kind="payment" name="ordo-panel">
                <!-- ab 1.24 (5.15): Zahlstatus, Nachweis, Nachberechnungen (1.26), Übergabe an die Buchhaltung -->
                <lo-order-dispatch :ordo-order-id="file.id" part="payment" @changed="onDispatchChanged" />
            </ldd-section>
            <ldd-section kind="shipping" name="ordo-panel">
                <lo-order-dispatch :ordo-order-id="file.id" part="shipping" @changed="onDispatchChanged" />
                <!-- ab 1.26 (5.17.5): Retouren der Bestellung -->
                <lo-order-returns :ordo-order-id="file.id" :order-id="orderId" />
            </ldd-section>
            <ldd-section kind="invoice" name="ordo-panel">
                <lo-order-dispatch :ordo-order-id="file.id" part="invoice" @changed="onDispatchChanged" />
            </ldd-section>
            <ldd-section v-if="canReadEvents" kind="notes" name="ordo-panel" :count="events.notes.length || null">
                <form v-if="canNote" class="lo-order-panel__note" @submit.prevent="saveNote">
                    <mt-textarea
                        v-model="noteText"
                        :label="$tc('ld-ordo.detail.noteLabel')"
                        :help-text="$tc('ld-ordo.detail.noteHelp')"
                        :placeholder="$tc('ld-ordo.detail.notePlaceholder')"
                    />
                    <mt-button variant="secondary" size="small" type="submit" :disabled="!noteText.trim() || isSaving" :is-loading="isSavingNote">
                        {{ $tc('ld-ordo.detail.noteSave') }}
                    </mt-button>
                </form>
                <ldd-timeline :entries="timelineEntries(events.notes)" :limit="5" :empty-text="$tc('ld-ordo.panel.noNotes')" />
            </ldd-section>
            <!-- B2 (1.40): Mails an den Kunden – eigener Abschnitt vor „Protokoll“ (7.31), lädt erst beim Öffnen -->
            <ldd-section
                v-if="canSeeMails && mailCount"
                name="ordo-panel"
                icon="regular-envelope"
                :title="$tc('ld-ordo.mails.title')"
                :count="mailCount"
            >
                <lo-order-mails :ordo-order-id="file.id" />
            </ldd-section>
            <ldd-section v-if="canReadEvents && events.log.length" kind="log" name="ordo-panel" :title="$tc('ld-ordo.panel.log')" :count="events.log.length">
                <ldd-timeline :entries="timelineEntries(events.log)" :limit="5" />
            </ldd-section>
        </ldd-sections>
    </template>

    <lo-transition-modal
        v-if="forwarding"
        :position="forwarding"
        :transitions="transitions[forwarding.id] || []"
        :state-names="states"
        @close="forwarding = null"
        @done="onForwarded"
    />
</section>`,

    inject: ['repositoryFactory', 'acl'],

    mixins: [Mixin.getByName('notification')],

    emits: ['changed'],

    props: {
        // Shopware order.id (Vertrag 1.20, 5.11.1)
        orderId: { type: String, required: true },
        // Shopware order_line_item.id der Position der Akte (optional)
        lineItemId: { type: String, default: null },
        // ab 1.22 (5.13.10): geöffnete Station (Hervorhebung, Vorauswahl) und Kurzform „nur Weg und Knöpfe“
        stationId: { type: String, default: null },
        compact: { type: Boolean, default: false },
        // Opus-Akte: „Verschieben“ steht dort schon selbst (Ersatz-Aufträge ND/REKLA); hier ausblenden, „von …“ bleibt
        hideMove: { type: Boolean, default: false },
    },

    data() {
        return {
            file: null,
            loaded: false,
            loadError: false,
            isLoading: false,
            transitions: {},
            states: {},
            acting: null,
            forwarding: null,
            isSaving: false,
            isSavingNote: false,
            noteText: '',
            showOthers: false,
            requestId: 0,
            // Auftragsweg geladen (Route aus 1.22 vorhanden): dann ersetzen dessen Knöpfe Anhalten/Fortsetzen
            pathReady: false,
            pathAvailable: true,
            // ab 1.26 (5.17.2): Angebote, aus denen Positionen stammen
            offers: [],
        };
    },

    computed: {
        canRead() {
            return this.acl.can('ld_ordo_order:read') && this.acl.can('ld_ordo_position:read');
        },
        /** Gesendete Mails im geladenen Verlauf (B2); die Karte lädt beim Öffnen selbst alle. */
        mailCount() {
            return (this.file?.events || []).filter((event) => event.type === 'mail_sent' && event.payload?.toCustomer).length;
        },
        /** Kundenmails nur für Kundenservice, Chef und Ordo-Bearbeiter (das Panel erscheint auch in Proba, Opus und Vectura). */
        canSeeMails() {
            return this.canReadEvents && ['ld_ordo.service', 'ld_ordo.chef'].some((privilege) => this.acl.can(privilege));
        },
        canReadEvents() {
            return this.acl.can('ld_ordo_event:read');
        },
        canNote() {
            return this.acl.can('ld_ordo_event:create');
        },
        canUpdate() {
            return this.acl.can('ld_ordo_position:update');
        },
        order() {
            return this.file?.order || null;
        },
        hasContactButtons() {
            return Shopware.Component.getComponentRegistry().has('lo-contact-buttons') && this.acl.can('order:read');
        },
        customerName() {
            const customer = this.order?.orderCustomer;
            return customer ? (customer.company || `${customer.firstName || ''} ${customer.lastName || ''}`.trim()) : '–';
        },
        positions() {
            return [...(this.file?.positions || [])]
                .sort((a, b) => (a.orderLineItem?.position ?? 0) - (b.orderLineItem?.position ?? 0));
        },
        focusId() {
            const lineItemId = this.lineItemId?.toLowerCase();
            return lineItemId ? (this.positions.find((position) => position.orderLineItemId === lineItemId)?.id || null) : null;
        },
        /** Mit `line-item-id`: diese Position oben, die anderen aufklappbar; sonst alle. */
        focusPositions() {
            return this.focusId ? this.positions.filter((position) => position.id === this.focusId) : this.positions;
        },
        otherPositions() {
            return this.focusId ? this.positions.filter((position) => position.id !== this.focusId) : [];
        },
        shownPositions() {
            return this.showOthers ? [...this.focusPositions, ...this.otherPositions] : this.focusPositions;
        },
        allEvents() {
            return withMethodEvents(this.file?.events, this.file?.order);
        },
        events() {
            return splitEvents(this.allEvents, this.focusId);
        },
        /** „In Ordo öffnen“: Akte im Ordo-Arbeitsplatz, im ersten sichtbaren Bereich der Rolle (wie lo-workspace). */
        ordoLink() {
            if (!this.file || !this.acl.can('ld_ordo.viewer') || !this.$router) {
                return null;
            }
            const areas = visibleAreas(Object.keys(AREAS).filter((name) => this.acl.can(AREAS[name].privilege)), workspaces());
            const query = this.focusId ? { position: this.focusId } : {};
            try {
                return this.$router.resolve({
                    name: 'ld.ordo.workspaceOrder',
                    params: { area: areas[0] || 'service', id: this.file.id },
                    query,
                }).href;
            } catch {
                return null;
            }
        },
        actText() {
            if (!this.acting) {
                return '';
            }
            const position = positionTitle(this.acting.position, this.order?.orderNumber);
            return this.acting.mode === 'hold'
                ? this.$tc('ld-ordo.panel.holdText', 0, { position })
                : this.$tc('ld-ordo.panel.resumeText', 0, { position, state: this.stateName(this.acting.transition?.to) });
        },
        httpClient() {
            return Shopware.Application.getContainer('init').httpClient;
        },
        headers() {
            return authHeaders();
        },
    },

    watch: {
        orderId() {
            this.reset();
            this.load();
        },
        lineItemId() {
            this.acting = null;
            this.showOthers = false;
        },
    },

    created() {
        this.load();
        this.loadStateNames();
    },

    methods: {
        async onDispatchChanged() {
            await this.load();
            this.$emit('changed');
        },

        reset() {
            this.file = null;
            this.loaded = false;
            this.acting = null;
            this.forwarding = null;
            this.transitions = {};
            this.showOthers = false;
        },

        async load() {
            if (!this.canRead || !this.orderId) {
                return;
            }
            const requestId = ++this.requestId;
            this.isLoading = true;
            this.loadError = false;
            const criteria = new Criteria(1, 1);
            criteria.addFilter(Criteria.equals('orderId', this.orderId.toLowerCase()));
            criteria.addAssociation('order.orderCustomer');
            criteria.getAssociation('positions')
                .addAssociation('stateMachineState')
                .addAssociation('orderLineItem')
                .addAssociation('stage')
                .addAssociation('customerStage');
            if (this.canReadEvents) {
                // genug Verlauf für „Fortsetzen“ (Status vor dem Anhalten) wie in der Akte
                criteria.getAssociation('events').addSorting(Criteria.sort('createdAt', 'DESC')).setLimit(200);
            }
            try {
                const result = await this.repositoryFactory.create('ld_ordo_order').search(criteria, await languageContext());
                if (requestId !== this.requestId) {
                    return;
                }
                this.file = result.first() || null;
                this.loaded = true;
                this.loadOffers();
                await this.loadTransitions(requestId);
            } catch {
                if (requestId === this.requestId) {
                    this.loadError = true;
                }
            } finally {
                if (requestId === this.requestId) {
                    this.isLoading = false;
                }
            }
        },

        /** Angebot → Auftrag (Vertrag 1.26, 5.17.2); ohne Route (älterer Kern) bleibt die Liste leer. */
        loadOffers() {
            if (!this.file?.id) {
                this.offers = [];

                return;
            }
            this.httpClient.get(`/_action/ld-ordo/order/${this.file.id}/offers`, { headers: authHeaders() }).then((response) => {
                this.offers = response.data?.offers || [];
            }).catch(() => {
                this.offers = [];
            });
        },

        /** Erlaubte Wechsel aller Positionen in einer Anfrage (Vertrag 1.11); nur mit Schreibrecht, sonst keine Knöpfe. */
        async loadTransitions(requestId) {
            if (!this.file || !this.canUpdate) {
                this.transitions = {};
                return;
            }
            try {
                const { data } = await this.httpClient.get(`/_action/ld-ordo/order/${this.file.id}/transitions`, { headers: this.headers });
                if (requestId === this.requestId) {
                    this.transitions = data?.positions || {};
                }
            } catch {
                this.transitions = {};
            }
        },

        async loadStateNames() {
            if (!this.acl.can('state_machine_state:read')) {
                return;
            }
            const criteria = new Criteria(1, 50);
            criteria.addFilter(Criteria.equals('stateMachine.technicalName', 'ld_ordo_position.state'));
            try {
                const states = await this.repositoryFactory.create('state_machine_state').search(criteria);
                this.states = Object.fromEntries(states.map((state) => [state.technicalName, stateLabel(this, state)]));
            } catch {
                this.states = {};
            }
        },

        number(position) {
            return positionNumber(position, this.order?.orderNumber);
        },

        stageName(stage) {
            return stage?.translated?.name || stage?.name || '';
        },

        /** Was der Kunde sieht: Text für den Kunden, sonst Name des letzten kundensichtbaren Stands (Vertrag 5.2). */
        customerStage(position) {
            const stage = position.customerStage;
            return stage ? (stage.translated?.customerText || stage.customerText || this.stageName(stage)) : '';
        },

        /** Interner Stand, nur wenn er vom Kundenstand abweicht. */
        internalStage(position) {
            return position.stage && position.stageId !== position.customerStageId ? this.stageName(position.stage) : '';
        },

        stateName(technicalName) {
            return this.states[technicalName] || stateLabel(this, technicalName) || '–';
        },

        positionLabel(positionId) {
            return this.positions.find((position) => position.id === positionId)?.orderLineItem?.label || '';
        },

        /** Anhalten/Fortsetzen: mit `line-item-id` nur für diese Position (5.11.1). */
        mayAct(position) {
            return this.canUpdate && (!this.focusId || position.id === this.focusId);
        },

        holdOf(position) {
            return (this.transitions[position.id] || []).find((transition) => transition.action === 'hold') || null;
        },

        isOnHold(position) {
            return position.stateMachineState?.technicalName === ON_HOLD;
        },

        resumeOf(position) {
            return resumeTransition(stateBeforeHold(this.allEvents, position.id), this.transitions[position.id]);
        },

        canResume(position) {
            return this.isOnHold(position) && (!!this.resumeOf(position) || hasMoves(this.transitions[position.id]));
        },

        startAct(position, mode) {
            if (mode === 'resume' && !this.resumeOf(position)) {
                // Kein Wechsel zurück in den Status vor dem Anhalten: Ziel wählen wie in der Akte („Weiterleiten“)
                this.forwarding = position;
                return;
            }
            this.acting = { position, mode, transition: mode === 'hold' ? this.holdOf(position) : this.resumeOf(position), reason: '' };
        },

        async submitAct() {
            const acting = this.acting;
            if (!acting?.transition || !acting.reason.trim() || this.isSaving) {
                return;
            }
            this.isSaving = true;
            try {
                await this.httpClient.post(
                    `/_action/ld-ordo/position/${acting.position.id}/transition/${acting.transition.action}`,
                    { reason: acting.reason.trim() },
                    { headers: this.headers },
                );
                this.acting = null;
                this.createNotificationSuccess({ message: this.$tc(acting.mode === 'hold' ? 'ld-ordo.panel.holdDone' : 'ld-ordo.panel.resumeDone') });
                refreshWorkspaces();
                this.$emit('changed', { action: acting.mode, positionId: acting.position.id });
                await this.load();
            } catch (error) {
                this.createNotificationError({ message: apiErrorText(error, this.$tc('ld-ordo.detail.errorTransition')) });
            } finally {
                this.isSaving = false;
            }
        },

        async onForwarded() {
            const position = this.forwarding;
            this.forwarding = null;
            refreshWorkspaces();
            this.$emit('changed', { action: 'resume', positionId: position?.id || null });
            await this.load();
        },

        async saveNote() {
            const text = this.noteText.trim();
            if (!text || !this.file || this.isSavingNote) {
                return;
            }
            this.isSavingNote = true;
            try {
                await this.httpClient.post(`/_action/ld-ordo/order/${this.file.id}/note`, { text }, { headers: this.headers });
                this.noteText = '';
                this.$emit('changed', { action: 'note', positionId: null });
                await this.load();
            } catch (error) {
                this.createNotificationError({ message: apiErrorText(error, this.$tc('ld-ordo.detail.errorNote')) });
            } finally {
                this.isSavingNote = false;
            }
        },

        onPathLoaded({ ok }) {
            if (ok) {
                this.pathReady = true;
            }
        },

        async onPathChanged(event) {
            if (event?.action === 'select') {
                return;
            }
            this.$emit('changed', { action: event?.action || 'changed', positionId: event?.positionId || null });
            await this.load();
        },

        ...eventMethods,
    },
};
