import { DEADLINE_STATUS, shortDay } from '../../deadline';

/**
 * Liefertermin-Ampel (W3, Vertrag 1.41, 5.24.2) als `ldd-status`: „Termin passt“ (grün), „Wird knapp“ (gelb), „Schafft es nicht“ (rot).
 * Der Tooltip nennt die Begründung: fertig voraussichtlich am …, Liefertermin …, Puffer in Arbeitstagen und worauf die Schätzung beruht.
 *
 *   <lo-deadline-status :deadline="row.deadline" />                 → nichts ohne Aussage
 *   <lo-deadline-status :deadline="worst" :prefix="'Pos. 2'" quiet />   → nur gelb/rot, mit Position
 */
export default {
    template: `
<ldd-status
    v-if="show"
    class="lo-deadline-status"
    :state="status"
    :label="label"
    :title="help"
    :aria-label="label + ' – ' + help"
/>`,

    props: {
        deadline: { type: Object, required: false, default: null },
        prefix: { type: String, required: false, default: '' },
        quiet: { type: Boolean, required: false, default: false },
    },

    computed: {
        status() {
            return DEADLINE_STATUS[this.deadline?.state] || null;
        },

        show() {
            return !!this.status && !(this.quiet && this.deadline.state === 'green');
        },

        label() {
            const text = this.$tc(`ld-ordo.deadline.state.${this.deadline.state}`);
            return this.prefix ? `${this.prefix}: ${text}` : text;
        },

        help() {
            const d = this.deadline || {};
            const parts = [
                this.$tc(`ld-ordo.deadline.basis.${d.basis}`, 0, { finish: shortDay(d.finishDate) }),
                this.$tc('ld-ordo.deadline.due', 0, { due: shortDay(d.dueDate) }),
                this.$tc('ld-ordo.deadline.buffer', Math.abs(Number(d.bufferDays) || 0), { count: d.bufferDays }),
            ];
            if (d.transitDays) {
                parts.push(this.$tc('ld-ordo.deadline.transit', d.transitDays, { count: d.transitDays }));
            }
            return parts.join(' · ');
        },
    },
};
