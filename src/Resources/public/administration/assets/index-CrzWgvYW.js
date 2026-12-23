import{r,g as o,v as d,y as n}from"./ld-ordo-BOYt2TCh.js";const s={template:`
<div class="lo-customer-glance">
    <p v-if="loading" class="ldd-muted">{{ $tc('ld-ordo.customerGlance.loading') }}</p>
    <p v-else-if="error" class="ldd-muted">{{ error }}</p>
    <template v-else-if="data">
        <p class="lo-customer-glance__who">
            <b>{{ data.company || data.name || data.email }}</b>
            <span v-if="data.company && data.name"> · {{ data.name }}</span>
            <span v-if="data.customerNumber" class="ldd-muted"> · {{ $tc('ld-ordo.customerGlance.customerNumber', 0, { number: data.customerNumber }) }}</span>
        </p>

        <div class="lo-customer-glance__facts">
            <span>{{ $tc('ld-ordo.customerGlance.orderCount', data.orderCount, { count: data.orderCount }) }}</span>
            <span>
                {{ $tc('ld-ordo.customerGlance.complaints', data.complaints.total, { count: data.complaints.total }) }}
                <template v-if="data.complaints.open"> ({{ $tc('ld-ordo.customerGlance.complaintsOpen', data.complaints.open, { count: data.complaints.open }) }})</template>
            </span>
        </div>

        <div v-if="data.dunning !== null" class="lo-customer-glance__dunning">
            <ldd-status v-if="data.dunning.invoiceBlocked" state="err" :label="$tc('ld-ordo.customerGlance.blocked')" />
            <ldd-status v-if="data.dunning.collection" state="err" :label="$tc('ld-ordo.customerGlance.collection')" />
            <span v-if="!data.dunning.openCount">{{ $tc('ld-ordo.customerGlance.noOpen') }}</span>
            <span v-else>
                {{ $tc('ld-ordo.customerGlance.open', data.dunning.openCount, { count: data.dunning.openCount, amount: money(data.dunning.openAmount) }) }}
                <template v-if="data.dunning.overdueCount">
                    · <ldd-status state="warn" :label="$tc('ld-ordo.customerGlance.overdue', data.dunning.overdueCount, { count: data.dunning.overdueCount })" />
                </template>
                <template v-if="data.dunning.levelName"> · {{ data.dunning.levelName }}</template>
            </span>
            <a v-if="accountsLink" :href="accountsLink" class="lo-customer-glance__more">{{ $tc('ld-ordo.customerGlance.more') }}</a>
        </div>

        <ul v-if="data.orders.length" class="lo-customer-glance__orders">
            <li v-for="order in data.orders" :key="order.orderId">
                <a v-if="order.ordoOrderId" href="#" @click.prevent="openOrder(order)">{{ order.orderNumber }}</a>
                <span v-else>{{ order.orderNumber }}</span>
                <span class="ldd-muted"> · {{ formatDate(order.orderDate) }}</span>
                <span v-if="order.amountTotal !== null" class="ldd-muted"> · {{ money(order.amountTotal, order.currency) }}</span>
                <span v-if="order.state" class="ldd-muted"> · {{ orderState(order.state) }}</span>
            </li>
        </ul>
        <p v-else class="ldd-muted">{{ $tc('ld-ordo.customerGlance.firstOrder') }}</p>
    </template>
</div>`,props:{orderId:{type:String,required:!1,default:null},ordoOrderId:{type:String,required:!1,default:null},lineItemIds:{type:Array,required:!1,default:()=>[]},focusLineItemId:{type:String,required:!1,default:null}},data(){return{data:null,loading:!1,error:null}},computed:{httpClient(){return Shopware.Application.getContainer("init").httpClient},accountsLink(){var t,a;if(!Shopware.Module.getModuleRegistry().has("ld-pecunia"))return null;const e=((t=this.data)==null?void 0:t.customerNumber)||((a=this.data)==null?void 0:a.email)||"";return`#/buchhaltung/kundenkonten?filter=all${e?`&term=${encodeURIComponent(e)}`:""}`}},watch:{ordoOrderId:{immediate:!0,handler:"load"}},methods:{async load(){if(!this.ordoOrderId){this.data=null;return}this.loading=!0,this.error=null;try{const{data:e}=await this.httpClient.get(`/_action/ld-ordo/order/${this.ordoOrderId}/customer`,{headers:d()});this.data=e}catch(e){this.data=null,this.error=n(e,this.$tc("ld-ordo.customerGlance.failed"))}finally{this.loading=!1}},openOrder(e){var a;const t=(a=this.$route.params)==null?void 0:a.area;this.$router.push(t?{name:"ld.ordo.workspaceOrder",params:{area:t,id:e.ordoOrderId}}:{name:"ld.ordo.detail",params:{id:e.ordoOrderId}}).catch(()=>{})},orderState(e){const t=`ld-ordo.customerGlance.orderStates.${e}`;return this.$te(t)?this.$tc(t):e},formatDate(e){return o(e)},money(e,t=null){return r(Number(e||0),{currency:t||"EUR"})}}};export{s as default};
