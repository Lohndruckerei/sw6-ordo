import { AREAS, positionNumber, taskTypeKey } from '../../constants';
import { authHeaders } from '../../../../ld-admin-design/api';
import * as fmt from '../../../../ld-admin-design/format';
import { onMoved } from '../../../../ld-admin-design/move';
import { boxProps, hasToolbox } from '../../toolbox';

const { Mixin } = Shopware;
const { Criteria } = Shopware.Data;

/**
 * Aufgabenliste eines Arbeitsbereichs (Vertrag 5.1, ab 1.9 auch Aufgaben ohne Auftrag wie `number_range_full`).
 * Zeigt offene, nicht zurückgestellte Aufgaben (Chef: alle Bereiche); „Erledigen“ (Grund optional) und
 * „Zurückstellen“ (Zeitpunkt und Grund Pflicht) über POST /task/{id}/done bzw. /snooze. Handeln nur mit dem Recht des
 * Bereichs oder ld_ordo.editor, sonst deaktiviert mit Hinweis; der Server prüft noch einmal.
 * Ab 1.52 (5.34.4/5.34.7): Aufgaben `moved`/`returned` aus einer Verschiebung zeigen „von …: Grund“ (`moveIn`, mit „Rückgängig“) und den
 * Knopf „Verschieben“ (Position bzw. ganze Bestellung bei `moved` ohne Position). Ab 1.53 (5.35.3): an der Aufgabe `deviation` dieselben drei
 * Knöpfe wie in der Akte (Hinweis, Nachberechnen, Stillschweigend).
 * Ab 1.53.7 (5.34.15, DESIGN.md 7.53): jede Aufgabe mit Position hat den Werkzeugkasten (`ldd-position-tools compact`) aus den
 * Laufzeitfeldern `moveButton`/`returnButton` der DAL; ohne sie (älterer Server) wie bisher „Verschieben“ nur an Aufgaben aus einer Verschiebung.
 */
export default {
    template: `
<div v-if="tasks.length" class="lo-task-list">
    <h3 class="lo-task-list__title">
        <mt-icon name="regular-exclamation-triangle" size="16px" />
        {{ $tc('ld-ordo.taskList.title', tasks.length, { count: tasks.length }) }}
        <sw-help-text :text="$tc('ld-ordo.taskList.help')" />
    </h3>
    <ul class="lo-task-list__items">
        <li v-for="task in tasks" :key="task.id" class="lo-task-list__item">
            <div class="lo-task-list__text">
                <strong>{{ typeLabel(task) }}</strong>
                <div class="ldd-muted">
                    <template v-if="reference(task)">
                        <a v-if="task.ordoOrderId" href="#" @click.prevent="$emit('open', { ordoOrderId: task.ordoOrderId, positionId: task.positionId })">{{ reference(task) }}</a>
                        <span v-else>{{ reference(task) }}</span> ·
                    </template>
                    <template v-else>{{ $tc('ld-ordo.taskList.noOrder') }} · </template>
                    {{ detail(task) }}{{ $tc('ld-ordo.taskList.since', 0, { date: formatDateTime(task.createdAt) }) }}
                </div>
                <ldd-move-note v-if="task.moveIn" :move-in="task.moveIn" />
                <lo-position-deviations
                    v-if="task.type === 'deviation' && task.ordoOrderId && task.data?.deviationId"
                    :ordo-order-id="task.ordoOrderId"
                    :deviation-id="task.data.deviationId"
                    compact
                    @changed="onDeviationChanged"
                />
            </div>
            <div class="lo-task-list__buttons">
                <!-- ab 1.25 (5.16.3, E17): Kunde zur Aufgabe per Mail/Telefon -->
                <lo-contact-buttons v-if="hasContactButtons && task.ordoOrder?.orderId" compact :order-id="task.ordoOrder.orderId" :line-item-id="task.position?.orderLineItemId || null" />
                <!-- Welle 1 O9: Rechnung erneut erstellen; die Aufgabe schließt dann von selbst -->
                <mt-button
                    v-if="task.type === 'invoice_failed' && canHandle(task) && task.ordoOrderId"
                    size="small"
                    variant="primary"
                    :is-loading="retrying === task.id"
                    @click="retryInvoice(task)"
                >
                    {{ $tc('ld-ordo.taskList.retryInvoice') }}
                </mt-button>
                <!-- A1 „ein Schritt, ein Knopf“ (Testtag 20.12.): Neuproduktion anstoßen führt in die Akte an die Reklamation;
                     die Aufgabe schließt der Server, sobald der Ersatz angefordert ist -->
                <mt-button
                    v-if="isReplacementStart(task) && task.ordoOrderId && canHandle(task)"
                    size="small"
                    variant="primary"
                    @click="$emit('open', { ordoOrderId: task.ordoOrderId, positionId: task.positionId, complaintId: task.data?.complaintId || null })"
                >
                    <mt-icon name="regular-long-arrow-right" size="12px" />
                    {{ $tc('ld-ordo.taskList.startReplacement') }}
                </mt-button>
                <span v-tooltip="{ message: $tc('sw-privileges.tooltip.warning'), disabled: canHandle(task) }">
                    <mt-button size="small" :variant="task.type === 'invoice_failed' || isReplacementStart(task) ? 'secondary' : 'primary'" :disabled="!canHandle(task)" @click="openAction(task, 'done')">
                        {{ $tc('ld-ordo.taskList.done') }}
                    </mt-button>
                </span>
                <span v-tooltip="{ message: $tc('sw-privileges.tooltip.warning'), disabled: canHandle(task) }">
                    <mt-button size="small" variant="secondary" :disabled="!canHandle(task)" @click="openAction(task, 'snooze')">
                        {{ $tc('ld-ordo.taskList.snooze') }}
                    </mt-button>
                </span>
                <!-- 1.53.7 (7.53): Werkzeugkasten der Position an fester Stelle (Weiter · Verschieben bzw. Zu mir holen · Zurückgeben).
                     G16 (Gesamttest 25.12.): „Verschieben“ der ganzen Bestellung (level: order, bzw. älterer Server ohne Werkzeugkasten) steht an
                     derselben Stelle, nach „Erledigen“ und „Zurückstellen“ -->
                <ldd-move
                    v-if="!boxOf(task) && moveOf(task)"
                    :level="moveOf(task).level"
                    :position-ids="moveOf(task).positionIds"
                    :order-ids="moveOf(task).orderIds"
                    :labels="moveOf(task).labels"
                    :workspace-id="moveOf(task).workspaceId"
                />
                <ldd-position-tools
                    v-if="boxOf(task)"
                    compact
                    :move="boxOf(task).move"
                    :move-button="boxOf(task).moveButton"
                    :return-button="boxOf(task).returnButton"
                    :move-in="task.moveIn || null"
                />
            </div>
        </li>
    </ul>

    <sw-modal
        v-if="pending"
        :title="$tc('ld-ordo.taskList.' + pending.mode + 'Title')"
        variant="small"
        @modal-close="close"
    >
        <p><strong>{{ typeLabel(pending.task) }}</strong></p>
        <p>{{ $tc('ld-ordo.taskList.' + pending.mode + 'Text') }}</p>
        <ldd-date-field
            v-if="pending.mode === 'snooze'"
            v-model="until"
            date-type="datetime"
            :label="$tc('ld-ordo.taskList.until')"
            :help-text="$tc('ld-ordo.taskList.untilHelp')"
            required
        />
        <mt-textarea
            v-model="reason"
            :label="$tc(pending.mode === 'snooze' ? 'ld-ordo.taskList.reasonRequired' : 'ld-ordo.taskList.reasonOptional')"
            :help-text="$tc('ld-ordo.taskList.' + pending.mode + 'ReasonHelp')"
            :placeholder="$tc('ld-ordo.taskList.' + pending.mode + 'ReasonPlaceholder')"
            :required="pending.mode === 'snooze'"
        />
        <template #modal-footer>
            <mt-button variant="secondary" size="small" @click="close">{{ $tc('global.default.cancel') }}</mt-button>
            <mt-button variant="primary" size="small" :disabled="!canSubmit" :is-loading="isBusy" @click="submit">
                {{ $tc('ld-ordo.taskList.' + pending.mode) }}
            </mt-button>
        </template>
    </sw-modal>
</div>`,

    inject: ['repositoryFactory', 'acl'],

    mixins: [Mixin.getByName('notification'), Mixin.getByName('lo-edit')],

    emits: ['open', 'changed'],

    props: {
        /** Arbeitsbereich (AREAS); `chef` sieht die Aufgaben aller Bereiche. */
        area: { type: String, required: true },
        /** Testtag B13: Stationsansicht „Aufgaben“ mit Arbeitsplatz in der Station-Einstellung – nur dessen Aufgaben (wie der Zähler). */
        workspaceId: { type: String, required: false, default: null },
    },

    data() {
        return { tasks: [], pending: null, reason: '', until: null, isBusy: false, retrying: null };
    },

    computed: {
        /** Welle 1 O13: Datum per Tastatur tippbar („08.12.2026“), unabhängig von der Admin-Sprache. */
        hasContactButtons() {
            return Shopware.Component.getComponentRegistry().has('lo-contact-buttons') && Shopware.Service('acl').can('order:read');
        },
        repository() {
            return this.repositoryFactory.create('ld_ordo_task');
        },
        canSubmit() {
            if (this.isBusy || !this.pending) {
                return false;
            }
            if (this.pending.mode === 'done') {
                return true;
            }
            return !!this.until && new Date(this.until) > new Date() && this.reason.trim() !== '';
        },
    },

    watch: {
        area() {
            this.load();
        },
    },

    created() {
        this.load();
        // 1.52: nach Verschieben, Rückgängig und „Zurück an Absender“ schließt der Server Aufgaben; Liste neu laden
        this.offMoved = onMoved(() => {
            this.load();
            this.$emit('changed');
        });
    },

    beforeUnmount() {
        this.offMoved?.();
    },

    methods: {
        /** Aufgabe „Neuproduktion anstoßen“ (complaint_execute, Schritt replacement_start, 1.40 B1). */
        isReplacementStart(task) {
            return task.type === 'complaint_execute' && task.data?.step === 'replacement_start';
        },

        async load() {
            const criteria = new Criteria(1, 50);
            criteria.addFilter(Criteria.equals('status', 'open'));
            criteria.addFilter(Criteria.multi('OR', [
                Criteria.equals('snoozedUntil', null),
                Criteria.range('snoozedUntil', { lte: new Date().toISOString() }),
            ]));
            if (this.area !== 'chef') {
                criteria.addFilter(Criteria.equals('area', this.area));
            }
            if (this.workspaceId) {
                criteria.addFilter(Criteria.equals('workspaceId', this.workspaceId));
            }
            criteria.addAssociation('ordoOrder.order');
            criteria.addAssociation('position.orderLineItem');
            criteria.addSorting(Criteria.sort('createdAt', 'ASC'));
            try {
                this.tasks = [...(await this.repository.search(criteria))];
            } catch {
                this.tasks = [];
            }
        },

        /** 1.53.7: Werkzeugkasten einer Aufgabe mit Position (Laufzeitfelder der DAL); nur beim Bearbeiten, sonst null. */
        boxOf(task) {
            if (!task.positionId || !hasToolbox(task) || !this.loCanEdit) {
                return null;
            }

            return boxProps(task, { positionId: task.positionId, label: this.reference(task), workspaceId: this.workspaceId || task.workspaceId || null });
        },

        /** 1.52: Props für `ldd-move` an Aufgaben aus einer Verschiebung (`moveIn`); ohne Recht kein Knopf. */
        moveOf(task) {
            if (!task.moveIn || !this.canHandle(task) || !this.acl.can('ld_ordo.move')) {
                return null;
            }
            const label = this.reference(task);
            if (task.positionId) {
                return { level: 'position', positionIds: [task.positionId], orderIds: [], labels: { [task.positionId]: label }, workspaceId: this.workspaceId || task.workspaceId || null };
            }

            return task.ordoOrderId
                ? { level: 'order', positionIds: [], orderIds: [task.ordoOrderId], labels: { [task.ordoOrderId]: label }, workspaceId: null }
                : null;
        },

        async onDeviationChanged() {
            await this.load();
            this.$emit('changed');
        },

        canHandle(task) {
            const privilege = AREAS[task.area]?.privilege;
            return this.loCanEdit && (this.acl.can('ld_ordo.editor') || (!!privilege && this.acl.can(privilege)));
        },

        typeLabel(task) {
            const key = `ld-ordo.tasks.types.${taskTypeKey(task.type, task.data)}`;
            return this.$te(key) ? this.$tc(key) : task.type;
        },

        /** „269453 - 1“ bzw. die Bestellnummer; ohne Auftrag (number_range_full) leer. */
        reference(task) {
            const orderNumber = task.ordoOrder?.order?.orderNumber || task.data?.orderNumber || '';
            if (task.position) {
                return positionNumber(task.position, orderNumber);
            }
            return orderNumber;
        },

        /** Kurzangaben je Art aus `data` (Text bzw. Grund, z. B. einer Rückgabe aus Opus), mit „ · “ abgeschlossen. */
        detail(task) {
            const data = task.data || {};
            if (task.type === 'number_range_full') {
                return `${this.$tc('ld-ordo.taskList.numberRangeFull', 0, { year: data.year ?? '–', lastValue: data.lastValue ?? '–' })} · `;
            }
            const text = data.supplier || data.message || data.text || data.errorText || '';
            return text ? `${text} · ` : '';
        },

        openAction(task, mode) {
            if (!this.canHandle(task)) {
                return;
            }
            const tomorrow = new Date();
            tomorrow.setDate(tomorrow.getDate() + 1);
            tomorrow.setHours(8, 0, 0, 0);
            this.reason = '';
            this.until = mode === 'snooze' ? tomorrow.toISOString() : null;
            this.pending = { task, mode };
        },

        close() {
            if (!this.isBusy) {
                this.pending = null;
            }
        },

        async submit() {
            const { task, mode } = this.pending;
            const httpClient = Shopware.Application.getContainer('init').httpClient;
            const headers = authHeaders();
            const body = mode === 'snooze'
                ? { until: new Date(this.until).toISOString(), reason: this.reason.trim() }
                : { reason: this.reason.trim() || null };
            this.isBusy = true;
            try {
                await httpClient.post(`/_action/ld-ordo/task/${task.id}/${mode}`, body, { headers });
                this.createNotificationSuccess({ message: this.$tc(`ld-ordo.taskList.${mode}Done`) });
                this.pending = null;
                await this.load();
                this.$emit('changed');
            } catch (error) {
                const status = error?.response?.status;
                this.createNotificationError({
                    message: status === 403
                        ? this.$tc('ld-ordo.taskList.error403')
                        : (error?.response?.data?.errors?.[0]?.detail || this.$tc('ld-ordo.taskList.error')),
                });
            } finally {
                this.isBusy = false;
            }
        },

        async retryInvoice(task) {
            const httpClient = Shopware.Application.getContainer('init').httpClient;
            const headers = authHeaders();
            this.retrying = task.id;
            try {
                const { data } = await httpClient.post(`/_action/ld-ordo/order/${task.ordoOrderId}/invoice/retry`, {}, { headers });
                if (data?.invoiceDocumentId) {
                    this.createNotificationSuccess({ message: data.message || this.$tc('ld-ordo.taskList.retryInvoiceDone') });
                } else {
                    this.createNotificationError({ message: this.$tc('ld-ordo.taskList.retryInvoiceFailed') });
                }
                await this.load();
                this.$emit('changed');
            } catch (error) {
                this.createNotificationError({
                    message: error?.response?.status === 403
                        ? this.$tc('ld-ordo.taskList.error403')
                        : (error?.response?.data?.errors?.[0]?.detail || this.$tc('ld-ordo.taskList.error')),
                });
            } finally {
                this.retrying = null;
            }
        },

        formatDateTime(value) {
            return value ? fmt.formatDateTime(value) : '–';
        },
    },
};
