import{u as a,i as n}from"./ld-ordo-BFwqRC59.js";function s({canRead:e,workspaceOnly:t,fileWindow:o=!1,area:d=null,id:i,query:r={}}){return e?t||o?{kind:"frame",to:{name:"ld.ordo.workspaceOrder",params:{area:d||"service",id:i},query:{...r}}}:{kind:"page"}:{kind:"note"}}const{Mixin:l}=Shopware,u={template:`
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
</sw-page>`,inject:["acl"],mixins:[l.getByName("ldd-design")],props:{ordoOrderId:{type:String,required:!0}},metaInfo(){return{title:this.$createTitle()}},data(){return{order:null,stationsLoaded:0}},created(){var t;const e=window.ldAdminWorkspaces;Promise.resolve((t=e==null?void 0:e.loadStations)==null?void 0:t.call(e)).catch(()=>null).finally(()=>{this.stationsLoaded+=1})},computed:{focusPositionId(){var e,t;return((t=(e=this.$route)==null?void 0:e.query)==null?void 0:t.position)||null},decision(){var t,o,d;const e=window.ldAdminWorkspaces;return this.stationsLoaded,s({canRead:!!((t=this.acl)!=null&&t.can("ld_ordo.viewer")),workspaceOnly:!!((o=e==null?void 0:e.isWorkspaceOnly)!=null&&o.call(e)),fileWindow:n(),area:Object.keys(a).find(i=>{var r;return(r=this.acl)==null?void 0:r.can(a[i].privilege)})||null,id:this.ordoOrderId,query:((d=this.$route)==null?void 0:d.query)||{}})}},watch:{decision:{immediate:!0,handler(e){e.kind==="frame"&&this.$router.replace(e.to).catch(()=>{})}}}};export{u as default};
