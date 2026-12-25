import{y as t}from"./ld-ordo-DrACa258.js";const d={template:`
<section v-if="returns.length || mayCreate" :class="embedded ? 'lo-order-returns' : 'lo-order-panel__block lo-order-returns'">
    <h4 v-if="!embedded">
        {{ $tc('ld-ordo-service.returns.title') }}
        <sw-help-text :text="$tc('ld-ordo-service.returns.cardHelp')" />
    </h4>
    <ul v-if="returns.length" class="lo-order-returns__list">
        <li v-for="item in returns" :key="item.id">
            <a href="#" @click.prevent="openId = item.id"><b>{{ item.number }}</b></a>
            <ldd-status :state="state(item.state)" :label="$tc('ld-ordo-service.returns.states.' + item.state)" />
            <span v-if="item.complaintId" class="ldd-muted">· {{ $tc('ld-ordo-service.returns.fromComplaintShort') }}</span>
            <div class="ldd-muted">{{ item.positions.map((p) => p.label + ' × ' + p.quantity).join(', ') }}</div>
        </li>
    </ul>
    <div v-if="mayCreate && createRequest === null" class="lo-order-panel__actions">
        <mt-button size="small" variant="secondary" @click="creating = true">
            <mt-icon name="regular-undo" size="14px" /> {{ $tc('ld-ordo-service.returns.create') }}
        </mt-button>
    </div>
    <!-- G-34: sw-modal hängt sich an <body>; v-if an einer eigenen Hülle, sonst „insertBefore“ beim Schließen -->
    <div v-if="creating" class="lo-modal-host">
        <lo-return-create :order-id="orderId" @close="creating = false" @created="onCreated" />
    </div>
    <div v-if="openId" class="lo-modal-host">
        <lo-return-detail :return-id="openId" @close="openId = null" @changed="onChanged" />
    </div>
</section>`,inject:["acl"],emits:["loaded","changed","create-started"],props:{ordoOrderId:{type:String,required:!0},orderId:{type:String,required:!0},embedded:{type:Boolean,default:!1},canCreate:{type:Boolean,default:null},createRequest:{type:Number,default:null}},data(){return{returns:[],creating:!1,openId:null}},computed:{mayCreate(){return this.canCreate!==null?this.canCreate:this.acl.can("ld_ordo.complaint")},http(){return Shopware.Application.getContainer("init").httpClient}},watch:{ordoOrderId(){this.load()},createRequest:{immediate:!0,handler(e){e&&(this.creating=!0,this.$emit("create-started"))}}},created(){this.load()},methods:{load(){this.http.get(`/_action/ld-ordo/order/${this.ordoOrderId}/returns`,{headers:t()}).then(({data:e})=>{this.returns=e.returns||[]}).catch(()=>{this.returns=[]}).finally(()=>{this.$emit("loaded",this.returns.length)})},state(e){return{requested:"warn",approved:"ok",label_sent:"ok",received:"warn",decided:"warn",resolved:"ok"}[e]||"off"},onCreated(e){this.creating=!1,this.load(),this.$emit("changed"),this.$nextTick(()=>{this.openId=e.id})},onChanged(){this.load(),this.$emit("changed")}}};export{d as default};
