import { complaintStateKind, formatDate, keyLabel } from '../lo-complaint-file/complaint';
import { isWorkspaceWindow } from '../../../../ld-admin-design/workspace';

const { Criteria } = Shopware.Data;

/**
 * Reklamationen einer Auftragsakte (Vertrag 5.7, Einstieg aus lo-order-file): Liste mit Status, Frist und „nach Frist“,
 * Knopf „Reklamation erfassen“ (Recht ld_ordo.complaint). In der Administration öffnet ein Klick die Seite der
 * Reklamation; im Vollbild-Arbeitsplatz ein Fenster, damit man im Arbeitsplatz bleibt.
 */
export default {
    template: `
<mt-card :title="$tc('ld-ordo.complaint.order.title')" position-identifier="lo-order-complaints" class="lo-order-complaints">
    <template #headerRight>
        <mt-button
            v-if="canCreate && createRequest === null"
            size="small"
            variant="secondary"
            :title="$tc('ld-ordo.complaint.order.createHelp')"
            @click="creating = true"
        >
            <mt-icon name="regular-plus-xs" size="12px" />
            {{ $tc('ld-ordo.complaint.order.create') }}
        </mt-button>
    </template>

    <p v-if="!isLoading && !items.length" class="ldd-muted">{{ $tc('ld-ordo.complaint.order.empty') }}</p>
    <table v-else-if="items.length" class="lo-order-detail__positions">
        <thead>
            <tr>
                <th>{{ $tc('ld-ordo.complaint.columns.number') }}</th>
                <th>{{ $tc('ld-ordo.complaint.columns.problem') }}</th>
                <th>{{ $tc('ld-ordo.complaint.columns.state') }}</th>
                <th>{{ $tc('ld-ordo.complaint.columns.deadline') }}</th>
                <th>{{ $tc('ld-ordo.complaint.columns.createdAt') }}</th>
            </tr>
        </thead>
        <tbody>
            <tr v-for="item in items" :key="item.id">
                <td>
                    <a v-if="inWorkspace" href="#" @click.prevent="openId = item.id">{{ item.number }}</a>
                    <router-link v-else :to="{ name: 'ld.ordo.complaint', params: { id: item.id } }">{{ item.number }}</router-link>
                    <div v-if="(item.positions?.length || 0) > 1" class="ldd-muted">{{ references(item) }}</div>
                </td>
                <td>{{ keyLabel('problemTypes', item.problemType) }}</td>
                <td><ldd-status :state="kind(item)" :label="keyLabel('states', item.state)" /></td>
                <td>
                    {{ item.deadlineAt ? formatDate(item.deadlineAt) : '–' }}
                    <ldd-status v-if="item.late" state="err" :label="$tc('ld-ordo.complaint.late')" />
                </td>
                <td>{{ formatDate(item.createdAt) }}</td>
            </tr>
        </tbody>
    </table>

    <lo-complaint-create-modal
        v-if="creating"
        :ordo-order-id="ordoOrderId"
        :position-id="positionId"
        @close="creating = false"
        @created="onCreated"
    />

    <sw-modal
        v-if="openId"
        :title="$tc('ld-ordo.complaint.order.window')"
        variant="full"
        @modal-close="openId = null"
    >
        <lo-complaint-file :complaint-id="openId" :show-order-link="false" @changed="load" />
        <template #modal-footer>
            <mt-button variant="secondary" size="small" @click="openId = null">{{ $tc('global.default.close') }}</mt-button>
        </template>
    </sw-modal>
</mt-card>`,

    inject: ['repositoryFactory', 'acl'],

    mixins: [Shopware.Mixin.getByName('lo-edit')],

    emits: ['changed', 'create-started'],

    props: {
        ordoOrderId: { type: String, required: true },
        /** Angesprungene Position (Suche, Einsprung): Vorauswahl beim Erfassen. */
        positionId: { type: String, default: null },
        /** W-27: Die Akte zeigt „Reklamation erfassen“ im Kopf des Abschnitts; jede Erhöhung öffnet den Dialog (null = eigener Knopf). */
        createRequest: { type: Number, default: null },
    },

    data() {
        return { items: [], isLoading: true, creating: false, openId: null };
    },

    computed: {
        canCreate() {
            return this.loCanEdit && this.acl.can('ld_ordo.complaint');
        },
        inWorkspace() {
            return isWorkspaceWindow() || String(this.$route?.name || '').startsWith('ld.ordo.workspace');
        },
    },

    watch: {
        ordoOrderId() {
            this.load();
        },
        createRequest: {
            immediate: true,
            handler(value) {
                if (value) {
                    this.creating = true;
                    this.$emit('create-started');
                }
            },
        },
    },

    created() {
        this.load();
    },

    methods: {
        formatDate,

        keyLabel(group, key) {
            return keyLabel(this, group, key);
        },

        kind(item) {
            return complaintStateKind(item.state, item.resolution);
        },

        references(item) {
            return (item.positions || []).map((position) => position.reference).sort().join(', ');
        },

        async load() {
            this.isLoading = true;
            const criteria = new Criteria(1, 50);
            criteria.addFilter(Criteria.equals('ordoOrderId', this.ordoOrderId));
            criteria.addAssociation('positions');
            criteria.addSorting(Criteria.sort('createdAt', 'DESC'));
            try {
                this.items = await this.repositoryFactory.create('ld_ordo_complaint').search(criteria);
            } catch {
                this.items = [];
            } finally {
                this.isLoading = false;
            }
        },

        onCreated(complaint) {
            this.creating = false;
            this.load();
            this.$emit('changed');
            if (this.inWorkspace) {
                this.openId = complaint.id;
            } else {
                this.$router.push({ name: 'ld.ordo.complaint', params: { id: complaint.id } });
            }
        },
    },
};
