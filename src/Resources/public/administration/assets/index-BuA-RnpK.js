const t={template:`
<section v-if="returns.length || canCreate" class="lo-order-panel__block lo-order-returns">
    <h4>
        {{ $tc('ld-ordo-service.returns.title') }}
        <sw-help-text :text="$tc('ld-ordo-service.returns.cardHelp')" />
    </h4>
    <ul v-if="returns.length" class="lo-order-returns__list">
        <li v-for="item in returns" :key="item.id">
            <a href="#" @click.prevent="openId = item.id"><b>{{ item.number }}</b></a>
            <ldd-status :state="state(item.state)" :label="$tc('ld-ordo-service.returns.states.' + item.state)" />
            <div class="ldd-muted">{{ item.positions.map((p) => p.label + ' × ' + p.quantity).join(', ') }}</div>
        </li>
    </ul>
    <div v-if="canCreate" class="lo-order-panel__actions">
        <mt-button size="small" variant="secondary" @click="creating = true">
            <mt-icon name="regular-undo" size="14px" /> {{ $tc('ld-ordo-service.returns.create') }}
        </mt-button>
    </div>
    <lo-return-create v-if="creating" :order-id="orderId" @close="creating = false" @created="onCreated" />
    <lo-return-detail v-if="openId" :return-id="openId" @close="openId = null" @changed="load" />
</section>`,inject:["acl"],props:{ordoOrderId:{type:String,required:!0},orderId:{type:String,required:!0}},data(){return{returns:[],creating:!1,openId:null}},computed:{canCreate(){return this.acl.can("ld_ordo.complaint")},http(){return Shopware.Application.getContainer("init").httpClient}},watch:{ordoOrderId(){this.load()}},created(){this.load()},methods:{load(){this.http.get(`/_action/ld-ordo/order/${this.ordoOrderId}/returns`,{headers:{Authorization:`Bearer ${Shopware.Service("loginService").getToken()}`}}).then(({data:e})=>{this.returns=e.returns||[]}).catch(()=>{this.returns=[]})},state(e){return{requested:"warn",approved:"ok",label_sent:"ok",received:"warn",decided:"warn",resolved:"ok"}[e]||"off"},onCreated(e){this.creating=!1,this.load(),this.openId=e.id}}};export{t as default};
