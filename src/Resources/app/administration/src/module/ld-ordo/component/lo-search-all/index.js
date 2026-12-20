import { globalSearchRoute } from '../../global-search';

/** Knopf im Leerzustand einer gefilterten Liste: „In allen Bestellungen suchen“ (W1, 1.41); nur mit Begriff (ab 2 Zeichen). */
export default {
    template: `
<div v-if="show" class="lo-search-all">
    <mt-button variant="secondary" size="small" @click="go">
        <mt-icon name="regular-search" size="14px" />
        {{ $tc('ld-ordo.searchHits.searchAll', 0, { term: term.trim() }) }}
    </mt-button>
</div>`,

    props: {
        term: { type: String, required: false, default: '' },
    },

    computed: {
        show() {
            return String(this.term || '').trim().length >= 2;
        },
    },

    methods: {
        go() {
            this.$router.push(globalSearchRoute(this.term)).catch(() => {});
        },
    },
};
