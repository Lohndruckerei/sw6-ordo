import { AREAS } from '../../constants';
import { createScanReader, normalizeTerm } from '../../page/lo-workspace/scan';
import { authHeaders, notifyApiError } from '../../../../ld-admin-design/api';
// G1 (Gesamttest 25.12.): eigene Stile mit der Komponente laden, nicht über die Trefferliste
import './lo-search.scss';

/**
 * Eine Suche für alles in der Leiste (W1, Vertrag 1.41, 5.6.1) für Ordo-Seiten außerhalb von `lo-workspace` (Stationen, Startseite,
 * Statistik, Kundenservice). Bestellnummer, „Nr. - Pos.“, Kunde, Sendungsnummer, Auftragsnummer des Lieferanten, Laufzettel-Code
 * `LD:…` und Opus-Codes. Ein Treffer öffnet die Akte, mehrere zeigen `lo-search-hits`. Ein Handscanner tippt wie eine Tastatur:
 * ohne Klick ins Feld erkennt `createScanReader` den Scan (nicht in Eingabefeldern und nicht bei offenem Dialog).
 *
 *   <template #search><lo-search /></template>
 */
export default {
    template: `
<form class="lo-search" role="search" :aria-label="$tc('ld-ordo.workspace.search.label')" @submit.prevent="search">
    <mt-text-field
        v-model="term"
        class="lo-search__field"
        :aria-label="$tc('ld-ordo.workspace.search.label')"
        :help-text="$tc('ld-ordo.workspace.search.help')"
        :placeholder="$tc('ld-ordo.workspace.search.placeholder')"
        size="small"
    />
    <mt-button
        variant="secondary"
        size="small"
        type="submit"
        :aria-label="$tc('ld-ordo.workspace.search.button')"
        :disabled="term.trim().length < 2 || isSearching"
        :is-loading="isSearching"
    >
        <mt-icon name="regular-search" size="14px" />
        <span class="lo-search__label">{{ $tc('ld-ordo.workspace.search.button') }}</span>
    </mt-button>
    <lo-search-hits v-if="hits" :hits="hits.list" :term="hits.term" :more="hits.more" @open="open" @close="hits = null" />
</form>`,

    inject: ['acl'],

    mixins: [Shopware.Mixin.getByName('notification')],

    data() {
        return { term: '', isSearching: false, hits: null, scanReader: null };
    },

    computed: {
        httpClient() {
            return Shopware.Application.getContainer('init').httpClient;
        },
    },

    mounted() {
        this.scanReader = createScanReader({ onScan: (term) => { this.term = term; this.search(); } });
        document.addEventListener('keydown', this.onKeydown, true);
    },

    beforeUnmount() {
        document.removeEventListener('keydown', this.onKeydown, true);
    },

    methods: {
        onKeydown(event) {
            if (document.querySelector('.sw-modal, .mt-modal')) {
                this.scanReader?.reset();
                return;
            }
            if (this.scanReader?.handle(event)) {
                event.preventDefault();
                event.stopPropagation();
            }
        },

        async search() {
            const term = normalizeTerm(this.term);
            this.term = term;
            if (term.length < 2 || this.isSearching) {
                return;
            }
            this.isSearching = true;
            this.hits = null;
            try {
                const { data } = await this.httpClient.get('/_action/ld-ordo/search', { headers: authHeaders(), params: { term } });
                const list = Array.isArray(data?.hits) ? data.hits : [];
                if (!list.length) {
                    this.createNotificationInfo({ message: this.$tc('ld-ordo.search.none', 0, { term }) });
                    return;
                }
                if (list.length === 1) {
                    this.open(list[0]);
                    return;
                }
                this.hits = { term, list, more: (data?.ordoOrderIds?.length || 0) > list.length };
            } catch (error) {
                notifyApiError(error, this.$tc('ld-ordo.search.error'));
            } finally {
                this.isSearching = false;
            }
        },

        /** Akte im Ordo-Arbeitsplatz öffnen; Bereich = der erste, den der Benutzer sehen darf. */
        open(hit) {
            this.hits = null;
            this.term = '';
            const area = Object.keys(AREAS).find((name) => this.acl.can(AREAS[name].privilege)) || 'service';
            this.$router.push({
                name: 'ld.ordo.workspaceOrder',
                params: { area, id: hit.ordoOrderId },
                query: hit.positionId ? { position: hit.positionId } : {},
            }).catch(() => {});
        },
    },
};
