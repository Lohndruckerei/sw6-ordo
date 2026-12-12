const{Mixin:t}=Shopware,o={template:`
<sw-page class="lo-order-detail" :class="lddDesignClass">
    <template #smart-bar-header>
        <h2>{{ $tc('ld-ordo.detail.title', { number: order?.orderNumber || '…' }) }}</h2>
    </template>
    <template #smart-bar-actions>
        <mt-button
            v-if="order && acl.can('order.viewer')"
            variant="secondary"
            @click="$router.push({ name: 'sw.order.detail', params: { id: order.id } })"
        >
            {{ $tc('ld-ordo.detail.openOrder') }}
        </mt-button>
    </template>
    <template #content>
        <sw-card-view>
            <lo-order-file :ordo-order-id="ordoOrderId" :focus-position-id="focusPositionId" @loaded="order = $event?.order || null" />
        </sw-card-view>
    </template>
</sw-page>`,inject:["acl"],mixins:[t.getByName("ldd-design")],props:{ordoOrderId:{type:String,required:!0}},metaInfo(){return{title:this.$createTitle()}},data(){return{order:null}},computed:{focusPositionId(){var e,r;return((r=(e=this.$route)==null?void 0:e.query)==null?void 0:r.position)||null}}};export{o as default};
