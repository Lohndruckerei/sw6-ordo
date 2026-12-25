import { isWorkspaceWindow, workspaces } from '../../../../ld-admin-design/workspace';
import { onMoved } from '../../../../ld-admin-design/move';
import { refreshWorkspaces } from '../../page/lo-workspace/nav';
import { ORDO_SPECIFIC, actionButtons, findAction, formReady, goodsInPossible, goodsInReady, labelOf, latest, mayMove, mayReroute, moveButtons, pathSteps,
    productionDone, serverKey, targetOptions } from './path';
import { boxProps } from '../../toolbox';
import './lo-order-path.scss';
import { authHeaders } from '../../../../ld-admin-design/api';
import * as fmt from '../../../../ld-admin-design/format';

const { Mixin } = Shopware;
const { Criteria } = Shopware.Data;

/** Weg und Knöpfe einer Akte, einmal je Akte geladen und von allen Positionen geteilt (eine Anfrage je Route, 5.13.2/5.13.3). */
const cache = new Map();
const CACHE_MS = 15000;
// 1.52: nach Verschieben, Rückgängig oder „Zurück an Absender“ ist jeder Weg veraltet. Einmal je Modul und vor den Hörern der Komponenten
// angemeldet, damit alle Positionen einer Akte danach wieder dieselbe neue Anfrage teilen.
onMoved(() => cache.clear());

/**
 * Auftragsweg einer Position mit Aktionsleiste (Vertrag 1.22, admin-api.md 5.13.10; DESIGN.md 7.20): `ldd-order-path`, Kennzeichen
 * „Weg verlassen“, `ldd-station-actions` mit den Knöpfen, die der Server liefert, Dialog für Problem melden,
 * Wiedervorlage und das Protokoll über alle Stationen (E19).
 * Ab 1.52 (5.34, DESIGN.md 7.51): „Weiter an …“, daneben „Verschieben“ (`ldd-move`), alles Übrige im Menü „⋯“; „Zurück“, „Verschieben“ (alt)
 * und „Umleiten“ entfallen, der Wechsel intern ↔ Lieferant bleibt als „Lieferant wechseln“ im Menü (nur `ld_ordo.editor`/Chef).
 * Ab 1.53.7 (5.34.15, DESIGN.md 7.53): Werkzeugkasten aus `moveButton`/`returnButton` (`GET …/actions`); „Zurück auf den Weg“ bleibt im Menü.
 * Fertig produziert: grauer Hinweis und Menüeintrag „Ersatz über Reklamation“ (Formular mit der Position, Wunsch „Neuproduktion“).
 * Kennzeichen „von …: Grund“ (`moveIn`), „Kunde sieht: …“ (`customerFreeze`, 5.34.14) und „Abweichung“ (`deviation`, 5.35.3). Ausführen über `POST /position/{id}/action/{key}`; Fachaktionen
 * anderer Plugins über deren `registerStationType … actions`.
 *
 *   <lo-order-path :ordo-order-id="file.id" :position-id="position.id" :position="position" :station-id="stationId" @changed="reload" />
 */
export default {
    template: `
<div class="lo-order-path" :class="{ 'is--compact': compact }">
    <sw-skeleton v-if="!loaded" />
    <template v-else-if="entry">
        <div v-if="entry.path.offPath?.active" class="lo-order-path__off">
            <ldd-chip
                color="neutral"
                icon="regular-exclamation-triangle"
                :label="$tc('ld-ordo.path.offPath')"
                :title="offPathTitle"
            />
            <span class="ldd-muted">{{ offPathTitle }}</span>
        </div>
        <!-- 1.52/1.53: Kennzeichen der Position – Abweichung von der Bestellung, eingefrorener Kundenstand -->
        <div v-if="entry.path.deviation || entry.path.customerFreeze" class="lo-order-path__flags">
            <ldd-chip
                v-if="entry.path.deviation"
                color="c3"
                icon="regular-exclamation-triangle"
                :label="deviationLabel"
                :title="$tc('ld-ordo.deviation.flagHelp')"
            />
            <span v-if="entry.path.customerFreeze" class="lo-order-path__customer">
                <mt-icon name="regular-eye" size="12px" />
                {{ $tc('ld-ordo.move.customerSees', 0, { stage: entry.path.customerFreeze.label || '–' }) }}
                <sw-help-text :text="$tc('ld-ordo.move.customerSeesHelp')" />
            </span>
        </div>
        <!-- 1.52 (5.34.4, DESIGN.md 7.51/7.53): „von Produktion, Sepp: Material fehlt“ mit „Rückgängig“; „Zurückgeben“ steht im Werkzeugkasten -->
        <ldd-move-note v-if="entry.path.moveIn" :move-in="entry.path.moveIn" @changed="onMoved" />

        <ldd-order-path :steps="steps" @select="onSelect" />

        <!-- Fertig produziert (Vertrag 1.53.6, Sperre production_done): Ersatz nur über eine Reklamation, direkt von hier mit der Position vorausgewählt -->
        <p v-if="canReplace" class="lo-order-path__replacement ldd-muted">
            <mt-icon name="regular-info-circle" size="12px" />
            {{ $tc('ld-ordo.path.replacement.hint') }}
            <a href="#" @click.prevent="startReplacement">{{ $tc('ld-ordo.path.replacement.button') }}</a>
        </p>

        <!-- 1.53.7 (5.34.15, DESIGN.md 7.53): Werkzeugkasten mit moveButton/returnButton vom Server; ohne sie wie bisher „Verschieben“ nach Recht -->
        <ldd-station-actions
            v-if="buttons.length || showContact || move || box.moveButton"
            :actions="buttons"
            :move="move"
            :move-button="box.moveButton"
            :return-button="box.returnButton"
            :move-in="hideMove ? null : (entry.path.moveIn || null)"
            :busy="isSaving"
            @action="onAction"
            @moved="onMoved"
        >
            <!-- Kontakt (Mail/Anrufen über Outlook/Starface mit Textbausteinen, 5.16.3): ab Admin-Design 4.22 fest vor „⋯“ -->
            <template v-if="showContact" #contact>
                <lo-contact-buttons compact :order-id="orderId" :line-item-id="position?.orderLineItemId || null" />
            </template>
        </ldd-station-actions>

        <form v-if="goodsIn" class="lo-order-path__form" @submit.prevent="submitGoodsIn">
            <p class="lo-order-path__form-title">{{ $tc('ld-ordo.path.goodsIn.title') }}</p>
            <mt-select
                v-model="goodsIn.next"
                :label="$tc('ld-ordo.path.goodsIn.next')"
                :options="goodsInOptions"
                :help-text="$tc('ld-ordo.path.goodsIn.nextHelp')"
                required
            />
            <mt-select
                v-if="goodsIn.next === 'production' && processOptions.length"
                v-model="goodsIn.processes"
                :label="$tc('ld-ordo.path.goodsIn.processes')"
                :options="processOptions"
                :help-text="$tc('ld-ordo.path.goodsIn.processesHelp')"
                enable-multi-selection
                required
            />
            <mt-textarea
                v-model="goodsIn.reason"
                :label="$tc('ld-ordo.detail.reasonRequired')"
                :placeholder="$tc('ld-ordo.path.goodsIn.reasonPlaceholder')"
                :help-text="$tc('ld-ordo.path.reasonHelp')"
                required
            />
            <div class="lo-order-path__form-buttons">
                <mt-button size="small" variant="secondary" :disabled="isSaving" @click="goodsIn = null">{{ $tc('global.default.cancel') }}</mt-button>
                <mt-button size="small" variant="primary" type="submit" :disabled="isSaving || !goodsInIsReady" :is-loading="isSaving">
                    {{ $tc('ld-ordo.path.goodsIn.save') }}
                </mt-button>
            </div>
            <p v-if="!goodsInIsReady" class="ldd-muted">{{ $tc(goodsIn.next === 'production' && processOptions.length ? 'ld-ordo.path.goodsIn.missingProcesses' : 'ld-ordo.path.missing') }}</p>
        </form>

        <form v-if="form" class="lo-order-path__form" @submit.prevent="submitForm">
            <p class="lo-order-path__form-title">{{ formTitle }}</p>
            <mt-select
                v-if="form.options.length"
                v-model="form.target"
                :label="$tc('ld-ordo.path.target')"
                :options="form.options"
                :help-text="$tc(form.key === 'move' ? 'ld-ordo.path.moveHelp' : 'ld-ordo.path.backHelp')"
                required
            />
            <template v-if="form.key === 'problem'">
                <mt-select
                    v-if="workspaceOptions.length"
                    v-model="form.workspaceId"
                    :label="$tc('ld-ordo.path.problemWorkspace')"
                    :options="workspaceOptions"
                    :help-text="$tc('ld-ordo.path.problemWorkspaceHelp')"
                />
                <mt-checkbox
                    v-if="form.holdJobAvailable"
                    :checked="form.holdJob"
                    :label="$tc('ld-ordo.path.holdJob')"
                    :help-text="$tc('ld-ordo.path.holdJobHelp')"
                    @update:checked="form.holdJob = $event"
                />
            </template>
            <mt-textarea
                v-model="form.reason"
                :label="$tc(form.key === 'problem' ? 'ld-ordo.path.problemText' : 'ld-ordo.detail.reasonRequired')"
                :placeholder="$tc(form.key === 'problem' ? 'ld-ordo.path.problemPlaceholder' : 'ld-ordo.path.reasonPlaceholder')"
                :help-text="$tc(form.key === 'problem' ? 'ld-ordo.path.problemHelp' : 'ld-ordo.path.reasonHelp')"
                required
            />
            <p v-if="form.key === 'move'" class="ldd-muted">{{ $tc('ld-ordo.path.offPathWarning') }}</p>
            <div class="lo-order-path__form-buttons">
                <mt-button size="small" variant="secondary" :disabled="isSaving" @click="form = null">{{ $tc('global.default.cancel') }}</mt-button>
                <mt-button size="small" variant="primary" type="submit" :disabled="isSaving || !ready" :is-loading="isSaving">
                    {{ formTitle }}
                </mt-button>
            </div>
            <p v-if="!ready" class="ldd-muted">{{ $tc('ld-ordo.path.missing') }}</p>
        </form>

        <div v-if="!compact && canReadHistory" class="lo-order-path__history">
            <button type="button" class="lo-order-path__history-toggle" :aria-expanded="showHistory ? 'true' : 'false'" @click="toggleHistory">
                <mt-icon :name="showHistory ? 'regular-chevron-up-s' : 'regular-chevron-down-s'" size="12px" />
                {{ $tc('ld-ordo.path.history') }}
            </button>
            <ol v-if="showHistory && history.length" class="lo-order-path__history-list">
                <li v-for="item in history" :key="item.id" :class="{ 'is--off-path': item.offPath }">
                    <span class="ldd-muted">
                        {{ formatDate(item.at) }} · {{ item.actor }}
                        <template v-if="item.stationName || item.section"> · {{ item.stationName || sectionName(item.section) }}</template>
                    </span>
                    <div>{{ historyText(item) }}</div>
                    <div v-if="item.reason && item.reason !== item.message" class="ldd-muted">{{ item.reason }}</div>
                </li>
            </ol>
            <p v-else-if="showHistory" class="ldd-muted">{{ $tc('ld-ordo.panel.noLog') }}</p>
        </div>
    </template>

    <lo-assignment-modal
        v-if="rerouting"
        :position="position"
        :assignment="rerouting"
        @close="rerouting = null"
        @done="onRerouted"
    />

    <!-- „Ersatz über Reklamation“: Position und Wunsch „Neuproduktion“ vorausgewählt; danach öffnet die Reklamation („Neuproduktion anstoßen“) -->
    <lo-complaint-create-modal
        v-if="replacing"
        :ordo-order-id="ordoOrderId"
        :position-id="positionId"
        proposal="reproduction"
        @close="replacing = false"
        @created="onComplaintCreated"
    />
    <sw-modal v-if="complaintId" :title="$tc('ld-ordo.complaint.order.window')" variant="full" @modal-close="closeComplaint">
        <lo-complaint-file :complaint-id="complaintId" :show-order-link="false" />
        <template #modal-footer>
            <mt-button variant="secondary" size="small" @click="closeComplaint">{{ $tc('global.default.close') }}</mt-button>
        </template>
    </sw-modal>
</div>`,

    inject: ['acl', 'repositoryFactory'],

    mixins: [Mixin.getByName('notification'), Mixin.getByName('lo-edit')],

    emits: ['changed', 'loaded'],

    props: {
        ordoOrderId: { type: String, required: true },
        positionId: { type: String, required: true },
        // Entity der Position (für „Umleiten“), optional
        position: { type: Object, required: false, default: null },
        // geöffnete Station (Hervorhebung, Vorauswahl), 5.13.10
        stationId: { type: String, required: false, default: null },
        // nur Weg und Knöpfe
        compact: { type: Boolean, required: false, default: false },
        // 1.52: Anzeigename der Position im Fenster „Verschieben“, z. B. „270061 - 1“
        positionLabel: { type: String, required: false, default: null },
        // Welle 5: Shopware order.id für Mail/Anrufen in der Aktionsleiste (ohne: kein Kontakt)
        orderId: { type: String, required: false, default: null },
        // „Verschieben“ ausblenden (z. B. Opus-Akte, die es selbst zeigt); Hinweis „von …“ bleibt
        hideMove: { type: Boolean, required: false, default: false },
    },

    data() {
        return {
            data: null,
            loaded: false,
            isSaving: false,
            form: null,
            showHistory: false,
            history: [],
            rerouting: null,
            goodsIn: null,
            processOptions: [],
            replacing: false,
            complaintId: null,
        };
    },

    computed: {
        locale() {
            return Shopware.Store.get('session')?.currentLocale || 'de-DE';
        },
        entry() {
            const path = this.data?.path?.positions?.[this.positionId];
            if (!path) {
                return null;
            }

            return { path, actions: this.data.actions?.positions?.[this.positionId] || { canEdit: false, actions: [] } };
        },
        steps() {
            return pathSteps(this.entry?.path.steps, this.locale, (stationId) => ({ name: 'ld.ordo.station.queue', params: { stationId } }))
                .map((step, index) => {
                    const raw = this.entry.path.steps[index];
                    // Sprung nur zu Ordo-Stationen (Listen), fremde Stationen öffnen über die Leiste
                    return raw.stationTypeKey && raw.stationTypeKey.startsWith('ordo.') ? step : { ...step, to: undefined };
                });
        },
        actions() {
            return this.entry?.actions.actions || [];
        },
        /**
         * Knöpfe des Servers plus Wiedervorlage (gemeinsamer Knopf der Vorlage, Datum tippbar, Welle 5). Ab 1.52 ohne „Zurück“,
         * „Verschieben“ (alt), „Überspringen“ und „Umleiten“ (`moveButtons`); „Lieferant wechseln“ und „Ware kommt über uns“ im Menü „⋯“.
         */
        buttons() {
            const list = moveButtons(actionButtons(this.actions, this.locale, {
                return: { label: this.$tc('ld-ordo.path.return'), icon: 'regular-undo' },
            }), {
                reroute: mayReroute(this.acl) ? { label: this.$tc('ld-ordo.move.switchSupplier'), icon: 'regular-exchange-s' } : null,
            });
            if (this.canGoodsIn) {
                list.push({ key: 'goods_in', label: this.$tc('ld-ordo.path.goodsIn.button'), icon: 'regular-inbox' });
            }
            if (this.canReplace) {
                // Heiner (fertig produziert): Ersatz über eine Reklamation, im Menü „⋯“ höchstens zwei Klicks bis zum Formular
                list.push({ key: 'complaint_replacement', label: this.$tc('ld-ordo.path.replacement.button'), icon: 'regular-exclamation-triangle' });
            }

            return this.canFollowUp ? [...list, { key: 'followup', label: this.$tc('ld-ordo.path.followUp') }] : list;
        },
        /**
         * 1.53.7 (5.34.15, DESIGN.md 7.53): Werkzeugkasten aus `positions[id].moveButton`/`returnButton` von `GET …/actions`; dann steht
         * er immer da (was nicht geht, grau mit Grund). Ohne die Felder (älterer Server) wie 1.53.5: „Verschieben“ nur mit `ld_ordo.move`
         * und `canMove`, kein Knopf, der nur „liegt an keiner Station, die du bearbeiten darfst“ sagt.
         */
        box() {
            if (this.hideMove || !this.entry) {
                return { move: null, moveButton: null, returnButton: null };
            }

            return boxProps(this.entry.actions, {
                positionId: this.positionId,
                label: this.positionLabel || this.position?.orderLineItem?.label || '',
                workspaceId: this.$route?.query?.ws || null,
                fallback: mayMove(this.entry.actions, this.acl),
            });
        },
        /** Props für `ldd-move` im Kasten */
        move() {
            return this.box.move;
        },
        /**
         * Heiner (Benutzer 25.12.): Ist die Position fertig produziert, nimmt keine Produktions-Station sie mehr an (`production_done`);
         * der Kundenservice stößt Ersatz über eine Reklamation an. Nur mit `ld_ordo.complaint` und beim Bearbeiten.
         */
        canReplace() {
            return !!this.entry && this.loCanEdit && this.acl.can('ld_ordo.complaint')
                && Shopware.Component.getComponentRegistry().has('lo-complaint-create-modal')
                && productionDone(this.position || this.entry.path, this.entry.path);
        },
        inWorkspace() {
            return isWorkspaceWindow() || String(this.$route?.name || '').startsWith('ld.ordo.workspace');
        },
        deviationLabel() {
            const flag = this.entry?.path.deviation || {};

            return flag.open
                ? this.$tc('ld-ordo.deviation.flagOpen', flag.count || 1, { count: flag.count || 1 })
                : this.$tc('ld-ordo.deviation.flag', flag.count || 1, { count: flag.count || 1 });
        },
        showContact() {
            return !!this.orderId && Shopware.Component.getComponentRegistry().has('lo-contact-buttons') && this.acl.can('order:read');
        },
        canFollowUp() {
            return this.entry?.actions.canEdit && this.acl.can('ld_ordo_position:update');
        },
        canGoodsIn() {
            return this.acl.can('ld_ordo.editor') && goodsInPossible(this.position);
        },
        goodsInOptions() {
            return ['production', 'shipping', 'none'].map((value) => ({ value, label: this.$tc(`ld-ordo.path.goodsIn.options.${value}`) }));
        },
        goodsInIsReady() {
            return goodsInReady(this.goodsIn, this.processOptions.length);
        },
        canReadHistory() {
            return this.acl.can('ld_ordo_event:read');
        },
        offPathTitle() {
            const info = this.entry?.path.offPath || {};
            return [info.userName, info.reason].filter(Boolean).join(': ');
        },
        workspaceOptions() {
            return (findAction(this.actions, 'problem')?.options?.workspaces || []).map((workspace) => ({ value: workspace.id, label: workspace.name }));
        },
        formTitle() {
            return this.form ? this.$tc(`ldd-design.stationActions.${this.form.key}`) : '';
        },
        ready() {
            return formReady(this.form);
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
        positionId() {
            this.form = null;
            this.goodsIn = null;
            this.showHistory = false;
        },
    },

    created() {
        this.load();
        // 1.52: nach jedem Verschieben, Rückgängig oder „Zurück an Absender“ Weg und Knöpfe neu (alle Positionen derselben Akte teilen den Cache)
        this.offMoved = onMoved(() => this.load());
    },

    beforeUnmount() {
        this.offMoved?.();
    },

    methods: {
        async load(force = false) {
            const key = this.ordoOrderId;
            const cached = cache.get(key);
            if (force || !cached || Date.now() - cached.at > CACHE_MS) {
                const promise = Promise.all([
                    this.httpClient.get(`/_action/ld-ordo/order/${key}/path`, { headers: this.headers }).then((response) => response.data),
                    this.httpClient.get(`/_action/ld-ordo/order/${key}/actions`, { headers: this.headers }).then((response) => response.data).catch(() => null),
                ]).then(([path, actions]) => ({ path, actions }));
                cache.set(key, { at: Date.now(), promise });
            }
            try {
                this.data = await cache.get(key).promise;
            } catch {
                cache.delete(key);
                this.data = null;
            }
            this.loaded = true;
            this.$emit('loaded', { ok: !!this.entry });
        },

        onSelect(step) {
            if (step.to) {
                return;
            }
            this.$emit('changed', { action: 'select', positionId: this.positionId, stepKey: step.key });
        },

        onAction({ key, reason, date }) {
            if (key === 'followup') {
                this.submitFollowUp(date, reason);
                return;
            }
            if (key === 'goods_in') {
                this.startGoodsIn();
                return;
            }
            if (key === 'switch_supplier') {
                this.startReroute();
                return;
            }
            if (key === 'complaint_replacement') {
                this.startReplacement();
                return;
            }
            const action = findAction(this.actions, serverKey(key));
            if (!action) {
                return;
            }
            if (key === 'problem') {
                if (action.options?.handler) {
                    // eigener Dialog des Eigentümers (z. B. Opus), Ordo legt die Aufgabe aus dessen Meldung an (5.13.3)
                    this.runForeign(action, null, action.options.handler);
                    return;
                }
                const options = targetOptions(action, this.locale);
                this.form = {
                    key,
                    options,
                    target: options.length === 1 ? options[0].value : null,
                    reason: '',
                    workspaceId: null,
                    holdJob: false,
                    holdJobAvailable: !!action.options?.holdJob,
                };
                return;
            }
            if (action.kind === 'specific' && !ORDO_SPECIFIC.includes(key)) {
                this.runForeign(action, reason, action.options?.handler);
                return;
            }
            this.execute(serverKey(key), { reason });
        },

        submitForm() {
            if (!this.ready) {
                return;
            }
            const form = this.form;
            const body = { reason: form.reason.trim(), target: form.target || undefined };
            if (form.key === 'problem') {
                Object.assign(body, { text: body.reason, workspaceId: form.workspaceId || undefined, holdJob: form.holdJob });
            }
            this.execute(form.key, body).then((ok) => {
                if (ok) {
                    this.form = null;
                }
            });
        },

        async execute(key, body) {
            if (this.isSaving) {
                return false;
            }
            this.isSaving = true;
            try {
                await this.httpClient.post(`/_action/ld-ordo/position/${this.positionId}/action/${key}`, body, { headers: this.headers });
                this.createNotificationSuccess({ message: this.$tc('ld-ordo.path.done', 0, { action: this.actionName(key) }) });
                await this.afterChange(key);

                return true;
            } catch (error) {
                this.createNotificationError({ message: error?.response?.data?.errors?.[0]?.detail || this.$tc('ld-ordo.path.error') });

                return false;
            } finally {
                this.isSaving = false;
            }
        },

        /** 1.52: verschoben (auch Rückgängig, „Zurück an Absender“); den Weg lädt der Hörer aus `onMoved`, hier nur Bescheid geben. */
        onMoved() {
            refreshWorkspaces();
            if (this.showHistory) {
                this.loadHistory();
            }
            this.$emit('changed', { action: 'move', positionId: this.positionId });
        },

        async afterChange(key) {
            refreshWorkspaces();
            await this.load(true);
            if (this.showHistory) {
                await this.loadHistory();
            }
            this.$emit('changed', { action: key.startsWith('specific:') ? 'specific' : key, positionId: this.positionId });
        },

        /** Fachaktion eines anderen Plugins: über dessen registerStationType-`actions` (Handler im Browser). */
        async runForeign(action, reason, handlerName) {
            const step = (this.entry?.path.steps || []).find((item) => item.key === this.entry.path.current);
            if (action.key === 'specific:order_supplier' || handlerName === 'ordo.order_supplier') {
                this.openOrdoFile();
                return;
            }
            const registry = workspaces();
            const type = step?.stationTypeKey && registry?.types instanceof Map ? registry.types.get(step.stationTypeKey) : null;
            const context = { positionId: this.positionId, ordoOrderId: this.ordoOrderId, lineItemId: this.position?.orderLineItemId || null, stepKey: step?.key, reason };
            try {
                const list = type && typeof type.actions === 'function'
                    ? (await type.actions({ typeKey: step.stationTypeKey, config: {}, id: (step.stationIds || [])[0] || null }, context)) || []
                    : [];
                const handler = list.find((item) => item.key === action.key || item.key === handlerName || item.handlerName === handlerName);
                if (!handler || typeof handler.handler !== 'function') {
                    this.createNotificationInfo({ message: this.$tc('ld-ordo.path.foreignOnly') });
                    return;
                }
                this.isSaving = true;
                await handler.handler(context);
                await this.afterChange(action.key);
            } catch (error) {
                this.createNotificationError({ message: error?.response?.data?.errors?.[0]?.detail || this.$tc('ld-ordo.path.error') });
            } finally {
                this.isSaving = false;
            }
        },

        openOrdoFile() {
            this.$router.push({ name: 'ld.ordo.workspaceOrder', params: { area: 'service', id: this.ordoOrderId }, query: { position: this.positionId } });
        },

        async startReroute() {
            if (!this.position) {
                this.openOrdoFile();
                return;
            }
            try {
                const { data } = await this.httpClient.get(`/_action/ld-ordo/order/${this.ordoOrderId}/supplier-candidates`, { headers: this.headers });
                this.rerouting = data?.positions?.[this.positionId] || null;
                if (!this.rerouting) {
                    this.openOrdoFile();
                }
            } catch {
                this.openOrdoFile();
            }
        },

        /** „Ersatz über Reklamation“: Formular mit dieser Position und dem Wunsch „Neuproduktion“. */
        startReplacement() {
            this.form = null;
            this.goodsIn = null;
            this.replacing = true;
        },

        /** Angelegt: Reklamation öffnen (im Arbeitsplatz als Fenster, sonst ihre Seite); dort steht „Neuproduktion anstoßen“ vorn. */
        onComplaintCreated(complaint) {
            this.replacing = false;
            refreshWorkspaces();
            if (complaint?.id && this.inWorkspace) {
                // Bescheid an die Akte erst beim Schließen: Sie lädt dann neu und baut diese Komponente samt Fenster neu auf
                this.complaintId = complaint.id;
                return;
            }
            this.$emit('changed', { action: 'complaint', positionId: this.positionId });
            if (complaint?.id) {
                this.$router.push({ name: 'ld.ordo.complaint', params: { id: complaint.id } });
            }
        },

        closeComplaint() {
            this.complaintId = null;
            this.$emit('changed', { action: 'complaint', positionId: this.positionId });
        },

        async onRerouted() {
            this.rerouting = null;
            await this.afterChange('reroute');
        },

        async startGoodsIn() {
            this.form = null;
            const current = this.position?.goodsIn || null;
            this.goodsIn = { next: current?.next || 'production', processes: [...(current?.processes || [])], reason: '' };
            await this.loadProcesses();
        },

        /** Opus-Prozesse (lesend, nur wenn Opus aktiv ist und das Leserecht da ist); sonst ohne Auswahl. */
        async loadProcesses() {
            if (this.processOptions.length || !Shopware.EntityDefinition.has('ld_opus_process')) {
                return;
            }
            try {
                const criteria = new Criteria(1, 100);
                criteria.addFilter(Criteria.equals('active', true));
                criteria.addSorting(Criteria.sort('position', 'ASC'));
                const result = await this.repositoryFactory.create('ld_opus_process').search(criteria);
                const english = String(this.locale).startsWith('en');
                this.processOptions = result.map((process) => ({ value: process.id, label: (english && process.nameEn) || process.name }));
            } catch {
                this.processOptions = [];
            }
        },

        async submitGoodsIn() {
            if (!this.goodsInIsReady || this.isSaving) {
                return;
            }
            const form = this.goodsIn;
            this.isSaving = true;
            try {
                await this.httpClient.post(`/_action/ld-ordo/position/${this.positionId}/goods-in`, {
                    next: form.next === 'none' ? null : form.next,
                    processes: form.next === 'production' ? form.processes : [],
                    reason: form.reason.trim(),
                }, { headers: this.headers });
                this.goodsIn = null;
                this.createNotificationSuccess({ message: this.$tc('ld-ordo.path.goodsIn.done') });
                await this.afterChange('goods_in');
            } catch (error) {
                this.createNotificationError({ message: error?.response?.data?.errors?.[0]?.detail || this.$tc('ld-ordo.path.error') });
            } finally {
                this.isSaving = false;
            }
        },

        async submitFollowUp(dueAt, text) {
            if (!dueAt || !String(text || '').trim() || this.isSaving) {
                return;
            }
            this.isSaving = true;
            try {
                await this.httpClient.post('/_action/ld-ordo/follow-up', {
                    positionId: this.positionId,
                    dueAt,
                    text: String(text).trim(),
                }, { headers: this.headers });
                this.createNotificationSuccess({ message: this.$tc('ld-ordo.path.followUpDone') });
                await this.afterChange('follow_up');
            } catch (error) {
                this.createNotificationError({ message: error?.response?.data?.errors?.[0]?.detail || this.$tc('ld-ordo.path.error') });
            } finally {
                this.isSaving = false;
            }
        },

        async toggleHistory() {
            this.showHistory = !this.showHistory;
            if (this.showHistory) {
                await this.loadHistory();
            }
        },

        async loadHistory() {
            try {
                const { data } = await this.httpClient.get(`/_action/ld-ordo/order/${this.ordoOrderId}/history`, {
                    headers: this.headers,
                    params: { positionId: this.positionId },
                });
                this.history = latest(data?.entries, 15);
            } catch {
                this.history = [];
            }
        },

        actionName(key) {
            const action = findAction(this.actions, key);
            if (action?.kind === 'specific') {
                return labelOf(action.label, this.locale) || key;
            }

            return this.$te(`ldd-design.stationActions.${key}`) ? this.$tc(`ldd-design.stationActions.${key}`) : key;
        },

        sectionName(section) {
            return section ? this.$tc(`ld-ordo.path.sections.${section}`) : '';
        },

        historyText(item) {
            const own = `ld-ordo.path.historyTypes.${item.type}`;
            const known = `ld-ordo.events.${item.type}`;
            let text;
            if (this.$te(own)) {
                text = this.$tc(own);
            } else if (this.$te(known)) {
                // vorhandene Protokolltexte der Akte, Platzhalter aus dem Payload
                text = this.$tc(known, 0, { ...(item.payload || {}), position: item.positionLabel || '' });
            } else {
                text = this.$tc('ld-ordo.path.historyTypes.other', 0, { type: item.type });
            }

            return item.message && item.message !== text ? `${text}: ${item.message}` : text;
        },

        formatDate(value) {
            return value ? fmt.formatDateTime(value) : '';
        },
    },
};
