import { authHeaders } from '../../../../ld-admin-design/api';
import * as fmt from '../../../../ld-admin-design/format';
const { Mixin } = Shopware;

/**
 * „Bestellnummer mit Jahr (JJnnnn)“ – Stand auf der Einstellungsseite (config.xml, Vertrag 1.9, 5.6).
 * Liest GET /order-number-year (Recht ld_ordo.admin): Schalter an/aus, Ziel des laufenden Jahres, je Nummernkreis
 * Startwert, letzte und nächste Nummer, und den Verlauf der Anhebungen. Nur Anzeige; der Schalter selbst ist das Feld
 * `orderNumberYear` darüber. Den Wert, den Shopware als `value` hineingibt, braucht die Karte nicht.
 */
export default {
    template: `
<div class="lo-order-number-year" :class="lddDesignClass">
    <mt-banner v-if="!canRead" variant="info">{{ $tc('ld-ordo.orderNumberYear.noRight') }}</mt-banner>
    <sw-skeleton v-else-if="isLoading" />
    <mt-banner v-else-if="loadError" variant="critical">{{ $tc('ld-ordo.orderNumberYear.loadError') }}</mt-banner>
    <template v-else-if="view">
        <div class="lo-order-number-year__state">
            <ldd-status
                :state="view.active ? 'ok' : 'off'"
                :label="$tc(view.active ? 'ld-ordo.orderNumberYear.active' : 'ld-ordo.orderNumberYear.inactive')"
            />
            <span class="ldd-muted">{{ $tc('ld-ordo.orderNumberYear.target', 0, { year: view.year, target: view.target }) }}</span>
        </div>
        <p class="ldd-muted">{{ $tc('ld-ordo.orderNumberYear.savedHint') }}</p>

        <table v-if="view.ranges?.length" class="lo-order-detail__positions lo-order-number-year__ranges">
            <thead>
                <tr>
                    <th>{{ $tc('ld-ordo.orderNumberYear.columnPattern') }}</th>
                    <th>{{ $tc('ld-ordo.orderNumberYear.columnScope') }}</th>
                    <th class="lo-num">{{ $tc('ld-ordo.orderNumberYear.columnStart') }}</th>
                    <th class="lo-num">{{ $tc('ld-ordo.orderNumberYear.columnLast') }}</th>
                    <th class="lo-num">{{ $tc('ld-ordo.orderNumberYear.columnNext') }}</th>
                    <th>{{ $tc('ld-ordo.orderNumberYear.columnState') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="range in view.ranges" :key="range.id">
                    <td><code>{{ range.pattern }}</code></td>
                    <td>{{ scope(range) }}</td>
                    <td class="lo-num">{{ range.start ?? '–' }}</td>
                    <td class="lo-num">{{ range.lastValue ?? '–' }}</td>
                    <td class="lo-num"><strong>{{ range.next ?? '–' }}</strong></td>
                    <td>
                        <ldd-status v-if="!applies(range)" state="off" :label="$tc('ld-ordo.orderNumberYear.otherPattern')" :title="$tc('ld-ordo.orderNumberYear.otherPatternHelp', 0, { pattern: '{n}' })" />
                        <ldd-status v-else-if="range.raised" state="ok" :label="$tc('ld-ordo.orderNumberYear.raised', 0, { year: view.year })" />
                        <ldd-status v-else state="warn" :label="$tc('ld-ordo.orderNumberYear.notRaised')" :title="$tc('ld-ordo.orderNumberYear.notRaisedHelp')" />
                    </td>
                </tr>
            </tbody>
        </table>
        <p v-else class="ldd-muted">{{ $tc('ld-ordo.orderNumberYear.noRanges') }}</p>

        <h4 class="lo-order-number-year__subtitle">{{ $tc('ld-ordo.orderNumberYear.history') }}</h4>
        <ol v-if="history.length" class="lo-order-number-year__history">
            <li v-for="(entry, index) in history" :key="index">
                <span class="ldd-muted">{{ formatDateTime(entry.at) }}</span>
                {{ $tc('ld-ordo.orderNumberYear.historyEntry', 0, { year: entry.year, from: entry.from ?? '–', to: entry.to ?? '–' }) }}
            </li>
        </ol>
        <p v-else class="ldd-muted">{{ $tc('ld-ordo.orderNumberYear.historyEmpty') }}</p>
    </template>
</div>`,

    inject: ['acl'],

    mixins: [Mixin.getByName('ldd-design')],

    props: {
        // von sw-system-config übergeben, hier ungenutzt (reine Anzeige)
        value: { required: false, default: null },
    },

    data() {
        return { view: null, isLoading: false, loadError: false };
    },

    computed: {
        canRead() {
            return this.acl.can('ld_ordo.admin');
        },
        /** Neueste zuerst. */
        history() {
            return [...(this.view?.history || [])].sort((a, b) => (String(a.at) < String(b.at) ? 1 : -1));
        },
    },

    created() {
        this.load();
    },

    methods: {
        async load() {
            if (!this.canRead) {
                return;
            }
            this.isLoading = true;
            this.loadError = false;
            try {
                const httpClient = Shopware.Application.getContainer('init').httpClient;
                const headers = authHeaders();
                const { data } = await httpClient.get('/_action/ld-ordo/order-number-year', { headers });
                this.view = data;
            } catch {
                this.loadError = true;
            } finally {
                this.isLoading = false;
            }
        },

        /** Nur Muster „{n}“ hebt Ordo an (gleich NumberRangeYearRules::applies). */
        applies(range) {
            return String(range.pattern || '').trim() === '{n}';
        },

        scope(range) {
            const count = range.salesChannelIds?.length || 0;
            return count
                ? this.$tc('ld-ordo.orderNumberYear.salesChannels', count, { count })
                : this.$tc('ld-ordo.orderNumberYear.allSalesChannels');
        },

        formatDateTime(value) {
            return value ? fmt.formatDateTime(value) : '–';
        },
    },
};
