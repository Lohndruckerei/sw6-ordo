import { positionNumber } from '../../constants';

/**
 * Aktionsleiste der Ordo-Akte (Welle 5, DESIGN.md 7.20/7.30): Weg der Position und alle gemeinsamen Knöpfe an fester Stelle,
 * Hauptschritt zuerst, dann Zurück, Problem melden, Wiedervorlage, Mail/Anrufen und Fachaktionen (`lo-order-path`).
 * Im Arbeitsplatz steht sie im Slot `station-actions` des Rahmens direkt unter der Überschrift; auf der Admin-Seite der Akte
 * (lo-order-detail) unter der Kopfkarte. Mit mehreren Positionen nennt sie, für welche Position die Knöpfe gelten.
 *
 *   <lo-order-file-actions :ordo-order-id="id" :position="position" :order-id="order.id" :order-number="order.orderNumber" @changed="reload" />
 */
export default {
    template: `
<div class="lo-order-file-actions">
    <p class="lo-order-file-actions__position ldd-muted">
        {{ $tc('ld-ordo.detail.pathTitle', 0, { number: number }) }}<template v-if="position.orderLineItem?.label"> · {{ position.orderLineItem.label }}</template>
    </p>
    <lo-order-path
        :key="'path-' + position.id"
        :ordo-order-id="ordoOrderId"
        :position-id="position.id"
        :position="position"
        :station-id="stationId"
        :order-id="orderId"
        :position-label="number"
        compact
        @changed="$emit('changed', $event)"
    />
</div>`,

    emits: ['changed'],

    props: {
        ordoOrderId: { type: String, required: true },
        position: { type: Object, required: true },
        orderId: { type: String, default: null },
        orderNumber: { type: String, default: null },
        stationId: { type: String, default: null },
    },

    computed: {
        number() {
            return positionNumber(this.position, this.orderNumber);
        },
    },
};
