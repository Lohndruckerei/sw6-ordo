import { AREAS } from '../../constants';
import { isFileWindow } from '../../../../ld-admin-design/workspace';
import { detailTarget } from './detail-target';

const { Mixin } = Shopware;

/**
 * Auftragsakte in der Shopware-Administration (mit Menü); Inhalt in lo-order-file.
 *
 * Befund Buchhaltung 22.12. (DESIGN.md 7.46/7.48, E-1): Die Route verlangt kein `meta.privilege` mehr und gehört zum Ordo-Arbeitsplatz
 * (`registerWorkspace.routes`), damit der Guard nicht still umleitet. Arbeitsplatz-Benutzer bekommen dieselbe Akte im Rahmen
 * (`ld.ordo.workspaceOrder`); ohne Ordo-Leserecht steht eine Hinweiszeile da.
 */
export default {
    template: `
<sw-page class="lo-order-detail" :class="lddDesignClass">
    <template #smart-bar-header>
        <h2>{{ $tc('ld-ordo.detail.title', { number: order?.orderNumber || '…' }) }}</h2>
    </template>
    <template #smart-bar-actions>
        <mt-button
            v-if="decision.kind === 'page' && order && acl.can('order.viewer')"
            variant="secondary"
            @click="$router.push({ name: 'sw.order.detail', params: { id: order.id } })"
        >
            {{ $tc('ld-ordo.detail.openOrder') }}
        </mt-button>
    </template>
    <template #content>
        <sw-card-view>
            <ldd-view-note
                v-if="decision.kind === 'note'"
                :subject="$tc('ld-ordo.detail.noRight.subject')"
                :who="$tc('ld-ordo.detail.noRight.who')"
            />
            <lo-order-file
                v-else-if="decision.kind === 'page' && stationsLoaded"
                :ordo-order-id="ordoOrderId"
                :focus-position-id="focusPositionId"
                @loaded="order = $event?.order || null"
            />
        </sw-card-view>
    </template>
</sw-page>`,

    inject: ['acl'],

    mixins: [Mixin.getByName('ldd-design')],

    props: {
        ordoOrderId: { type: String, required: true },
    },

    metaInfo() {
        return { title: this.$createTitle() };
    },

    data() {
        // Zähler: nach dem Laden der Ordo-Arbeitsplätze (stations/mine, fullBackend) neu entscheiden
        return { order: null, stationsLoaded: 0 };
    },

    created() {
        const registry = window.ldAdminWorkspaces;
        Promise.resolve(registry?.loadStations?.()).catch(() => null).finally(() => {
            this.stationsLoaded += 1;
        });
    },

    computed: {
        /** Position, zu der Suche oder Einsprung gesprungen sind (Query `position`, O3/Ü1): hervorgehoben und angescrollt. */
        focusPositionId() {
            return this.$route?.query?.position || null;
        },

        decision() {
            const registry = window.ldAdminWorkspaces;
            // eslint-disable-next-line no-unused-expressions
            this.stationsLoaded;

            return detailTarget({
                canRead: !!this.acl?.can('ld_ordo.viewer'),
                workspaceOnly: !!registry?.isWorkspaceOnly?.(),
                fileWindow: isFileWindow(),
                area: Object.keys(AREAS).find((name) => this.acl?.can(AREAS[name].privilege)) || null,
                id: this.ordoOrderId,
                query: this.$route?.query || {},
            });
        },
    },

    watch: {
        decision: {
            immediate: true,
            handler(decision) {
                if (decision.kind === 'frame') {
                    this.$router.replace(decision.to).catch(() => {});
                }
            },
        },
    },
};
