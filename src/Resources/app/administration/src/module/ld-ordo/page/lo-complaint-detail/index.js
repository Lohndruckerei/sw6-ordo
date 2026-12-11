const { Mixin } = Shopware;

/**
 * Reklamation in der Shopware-Administration (mit Menü); Inhalt in lo-complaint-file (Vertrag 5.7).
 */
export default {
    template: `
<sw-page class="lo-complaint-detail" :class="lddDesignClass">
    <template #smart-bar-header>
        <h2>{{ $tc('ld-ordo.complaint.title', 0, { number: complaint?.number || '…' }) }}</h2>
    </template>
    <template #smart-bar-actions>
        <mt-button variant="secondary" @click="$router.push({ name: 'ld.ordo.complaints' })">
            {{ $tc('ld-ordo.complaint.list.title') }}
        </mt-button>
        <mt-button
            v-if="complaint?.ordoOrderId"
            variant="secondary"
            @click="$router.push({ name: 'ld.ordo.detail', params: { id: complaint.ordoOrderId } })"
        >
            {{ $tc('ld-ordo.list.open') }}
        </mt-button>
    </template>
    <template #content>
        <sw-card-view>
            <lo-complaint-file :complaint-id="complaintId" @loaded="complaint = $event" />
        </sw-card-view>
    </template>
</sw-page>`,

    mixins: [Mixin.getByName('ldd-design')],

    props: {
        complaintId: { type: String, required: true },
    },

    metaInfo() {
        return { title: this.$createTitle() };
    },

    data() {
        return { complaint: null };
    },
};
