import { MOVE_PREFIX, positionTitle } from '../../constants';
import { refreshWorkspaces } from '../../page/lo-workspace/nav';
import { apiClient, apiErrorText } from '../../../../ld-admin-design/api';

/**
 * Bestätigung eines Statuswechsels (Auftragsakte, Arbeitsplatz) über den gemeinsamen Dialog mit Grund `ldd-reason-modal`
 * (DESIGN.md 7.27). Mit `action` wird genau dieser Wechsel bestätigt; ohne `action` wählt man das Ziel zum Weiterleiten
 * (Station überspringen oder zurückschieben, Grund Pflicht) im Slot des Dialogs. Jeder Wechsel landet mit Grund im Protokoll.
 * Server-Fehler bleiben im Dialog (`error`); die Erfolgsmeldung gibt der Aufrufer (eine je Aktion, 7.26).
 */
export default {
    template: `
<ldd-reason-modal
    :title="title"
    :text="isForward ? $tc('ld-ordo.transition.forwardText', { position: label }) : $tc('ld-ordo.detail.confirmText', { position: label, state: stateName(current?.to) })"
    :label="$tc(reasonRequired ? 'ld-ordo.detail.reasonRequired' : 'ld-ordo.detail.reasonLabel')"
    :help-text="$tc('ld-ordo.detail.reasonHelp')"
    :placeholder="$tc(isForward ? 'ld-ordo.transition.reasonPlaceholder' : 'ld-ordo.detail.reasonPlaceholder')"
    :confirm-label="buttonLabel"
    :variant="current?.action === 'cancel' ? 'critical' : 'primary'"
    :required="reasonRequired"
    :can-confirm="!!current"
    :busy="isSaving"
    :error="error"
    @confirm="submit"
    @close="$emit('close')"
>
    <mt-select
        v-if="isForward"
        v-model="target"
        :label="$tc('ld-ordo.transition.target')"
        :help-text="$tc('ld-ordo.transition.targetHelp')"
        :options="targetOptions"
        required
    />
</ldd-reason-modal>`,

    emits: ['close', 'done'],

    props: {
        position: { type: Object, required: true },
        transitions: { type: Array, default: () => [] },
        action: { type: String, default: null },
        stateNames: { type: Object, default: () => ({}) },
    },

    data() {
        return { target: null, isSaving: false, error: null };
    },
    computed: {
        isForward() {
            return !this.action;
        },
        label() {
            // „269453 - 1 · Flyer A5“ (Vertrag 1.9, 5.6)
            return positionTitle(this.position);
        },
        targetOptions() {
            return this.transitions
                .filter((transition) => transition.action.startsWith(MOVE_PREFIX))
                .map((transition) => ({ value: transition.action, label: this.stateName(transition.to) }));
        },
        current() {
            const action = this.action || this.target;
            return this.transitions.find((transition) => transition.action === action) || null;
        },
        reasonRequired() {
            return this.isForward || this.action === 'hold';
        },
        title() {
            return this.isForward ? this.$tc('ld-ordo.transition.forward') : this.$tc(`ld-ordo.actions.${this.action}`);
        },
        buttonLabel() {
            return this.isForward ? this.$tc('ld-ordo.transition.forwardButton') : this.$tc(`ld-ordo.actions.${this.action}`);
        },
    },

    methods: {
        stateName(technicalName) {
            return this.stateNames[technicalName] || technicalName || '–';
        },

        async submit({ reason }) {
            if (!this.current || this.isSaving) {
                return;
            }
            this.isSaving = true;
            this.error = null;
            try {
                await apiClient('/_action/ld-ordo').post(`/position/${this.position.id}/transition/${this.current.action}`, { reason });
                refreshWorkspaces();
                this.$emit('done');
            } catch (error) {
                this.error = apiErrorText(error, this.$tc('ld-ordo.detail.errorTransition'));
            } finally {
                this.isSaving = false;
            }
        },
    },
};
