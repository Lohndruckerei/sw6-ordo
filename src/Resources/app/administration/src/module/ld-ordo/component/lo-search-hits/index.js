import * as fmt from '../../../../ld-admin-design/format';
import './lo-search-hits.scss';

/** Symbol je Fundstelle (5.6.1 `match`). */
const MATCH_ICONS = {
    order: 'regular-shopping-bag', position: 'regular-shopping-bag', opus: 'regular-barcode', tracking: 'regular-truck',
    supplier: 'regular-handshake', customer: 'regular-user',
};

/**
 * Kurze Trefferliste der Suche in der Leiste (W1, Vertrag 1.41, 5.6.1): je Bestellung Nummer, Kunde, Datum und Fundstelle.
 * Klick bzw. Enter öffnet die Akte (`open` mit dem Treffer); `listable` zeigt „In der Liste zeigen“ (`list`). Esc schließt (`close`).
 */
export default {
    template: `
<div class="lo-search-hits" role="dialog" :aria-label="$tc('ld-ordo.searchHits.title', hits.length, { count: hits.length, term })" @keydown.esc.stop="$emit('close')">
    <div class="lo-search-hits__head">
        <strong>{{ $tc('ld-ordo.searchHits.title', hits.length, { count: hits.length, term }) }}</strong>
        <span v-if="more" class="ldd-muted">{{ $tc('ld-ordo.searchHits.more') }}</span>
        <button type="button" class="lo-search-hits__close" :aria-label="$tc('ld-ordo.searchHits.close')" @click="$emit('close')">
            <mt-icon name="regular-times-s" size="12px" />
        </button>
    </div>
    <ul class="lo-search-hits__list">
        <li v-for="(hit, index) in hits" :key="hit.ordoOrderId">
            <button :ref="index === 0 ? 'first' : null" type="button" class="lo-search-hits__hit" @click="$emit('open', hit)">
                <mt-icon class="lo-search-hits__icon" :name="icon(hit)" size="14px" />
                <span class="lo-search-hits__main">
                    <b>{{ hit.orderNumber }}</b>
                    <span v-if="hit.customer"> · {{ hit.customer }}</span>
                </span>
                <span class="lo-search-hits__meta ldd-muted">
                    {{ matchLabel(hit) }}<template v-if="hit.orderDate"> · {{ formatDate(hit.orderDate) }}</template>
                </span>
            </button>
        </li>
    </ul>
    <div v-if="listable" class="lo-search-hits__foot">
        <a href="#" @click.prevent="$emit('list')">{{ $tc('ld-ordo.searchHits.showList') }}</a>
    </div>
</div>`,

    props: {
        hits: { type: Array, required: true },
        term: { type: String, required: false, default: '' },
        listable: { type: Boolean, required: false, default: false },
        more: { type: Boolean, required: false, default: false },
    },

    emits: ['open', 'list', 'close'],

    mounted() {
        this.$nextTick(() => this.$refs.first?.[0]?.focus?.() ?? this.$refs.first?.focus?.());
    },

    methods: {
        icon(hit) {
            return MATCH_ICONS[hit.match] || 'regular-search';
        },

        matchLabel(hit) {
            const kind = this.$tc(`ld-ordo.searchHits.match.${hit.match || 'order'}`);
            return hit.matchText && hit.matchText !== hit.orderNumber ? `${kind}: ${hit.matchText}` : kind;
        },

        formatDate(value) {
            return fmt.formatDate(value);
        },
    },
};
