import{a0 as a,a1 as i,a2 as r,c as d}from"./ld-ordo-D0lmn29b.js";const{Criteria:o}=Shopware.Data,s={template:`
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
</mt-card>`,inject:["repositoryFactory","acl"],mixins:[Shopware.Mixin.getByName("lo-edit")],emits:["changed","create-started"],props:{ordoOrderId:{type:String,required:!0},positionId:{type:String,default:null},createRequest:{type:Number,default:null}},data(){return{items:[],isLoading:!0,creating:!1,openId:null}},computed:{canCreate(){return this.loCanEdit&&this.acl.can("ld_ordo.complaint")},inWorkspace(){var t;return d()||String(((t=this.$route)==null?void 0:t.name)||"").startsWith("ld.ordo.workspace")}},watch:{ordoOrderId(){this.load()},createRequest:{immediate:!0,handler(t){t&&(this.creating=!0,this.$emit("create-started"))}}},created(){this.load()},methods:{formatDate:a,keyLabel(t,e){return r(this,t,e)},kind(t){return i(t.state,t.resolution)},references(t){return(t.positions||[]).map(e=>e.reference).sort().join(", ")},async load(){this.isLoading=!0;const t=new o(1,50);t.addFilter(o.equals("ordoOrderId",this.ordoOrderId)),t.addAssociation("positions"),t.addSorting(o.sort("createdAt","DESC"));try{this.items=await this.repositoryFactory.create("ld_ordo_complaint").search(t)}catch{this.items=[]}finally{this.isLoading=!1}},onCreated(t){this.creating=!1,this.load(),this.$emit("changed"),this.inWorkspace?this.openId=t.id:this.$router.push({name:"ld.ordo.complaint",params:{id:t.id}})}}};export{s as default};
