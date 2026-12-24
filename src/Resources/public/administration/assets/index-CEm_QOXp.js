/* empty css                        */import{a as r}from"./service-api-DqgjZVRe.js";import{y as i}from"./ld-ordo-hZ8tD-sg.js";const s=["withdrawal","wrong_delivery","complaint","goodwill","other"],l={template:`
<sw-modal :title="$tc('ld-ordo-service.returns.create')" @modal-close="$emit('close')">
    <sw-skeleton v-if="loading" />
    <mt-banner v-else-if="error" variant="critical">{{ error }}</mt-banner>
    <template v-else>
        <mt-select v-model="reason" required :label="$tc('ld-ordo-service.returns.reason')" :help-text="$tc('ld-ordo-service.returns.reasonHelp')" :options="reasonOptions" />
        <mt-banner v-if="customHint" variant="attention">{{ $tc('ld-ordo-service.returns.customHint') }}</mt-banner>
        <table class="lo-service-page__table">
            <thead>
                <tr>
                    <th>{{ $tc('ld-ordo-service.returns.position') }}</th>
                    <th class="is--number">{{ $tc('ld-ordo-service.returns.available') }}</th>
                    <th class="is--number">{{ $tc('ld-ordo-service.returns.quantity') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="p in positions" :key="p.orderLineItemId">
                    <td>
                        {{ p.positionNumber ? p.positionNumber + ' · ' : '' }}{{ p.label }}
                        <ldd-chip v-if="p.custom" color="neutral" icon="regular-cog" :label="$tc('ld-ordo-service.returns.custom')" :title="$tc('ld-ordo-service.returns.customHint')" />
                    </td>
                    <td class="is--number">{{ max(p) }}</td>
                    <td class="is--number">
                        <mt-number-field v-model="quantities[p.orderLineItemId]" size="small" :min="0" :max="max(p)" :disabled="max(p) === 0" number-type="int" />
                    </td>
                </tr>
            </tbody>
        </table>
        <p class="ldd-muted">{{ $tc('ld-ordo-service.returns.quantityHelp') }}</p>
        <mt-textarea v-model="note" :label="$tc('ld-ordo-service.returns.note')" :help-text="$tc('ld-ordo-service.returns.noteHelp')" />
    </template>
    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="primary" size="small" :disabled="!valid || saving" :is-loading="saving" @click="save">{{ $tc('ld-ordo-service.returns.createSave') }}</mt-button>
    </template>
</sw-modal>`,mixins:[Shopware.Mixin.getByName("notification")],emits:["close","created"],props:{orderId:{type:String,required:!0},inquiryId:{type:String,default:null},complaintId:{type:String,default:null}},data(){return{loading:!0,error:null,saving:!1,positions:[],quantities:{},reason:this.complaintId?"complaint":null,note:""}},computed:{reasonOptions(){return s.map(t=>({value:t,label:this.$tc(`ld-ordo-service.returns.reasons.${t}`)}))},selected(){return this.positions.filter(t=>Number(this.quantities[t.orderLineItemId]||0)>0).map(t=>({orderLineItemId:t.orderLineItemId,quantity:Number(this.quantities[t.orderLineItemId])}))},customHint(){return this.reason==="withdrawal"&&this.positions.some(t=>t.custom&&Number(this.quantities[t.orderLineItemId]||0)>0)},valid(){return!!this.reason&&this.selected.length>0}},async created(){try{this.positions=await r.returnOptions(this.orderId)}catch(t){this.error=i(t,this.$tc("ld-ordo-service.returns.loadError"))}finally{this.loading=!1}},methods:{max(t){return Math.max(0,Number(t.quantity||0)-Number(t.returned||0))},async save(){this.saving=!0;const t={orderId:this.orderId,positions:this.selected,reason:this.reason,note:this.note||null,complaintId:this.complaintId||void 0};try{const e=this.inquiryId?await r.inquiryReturn(this.inquiryId,t):await r.createReturn(t);this.createNotificationSuccess({message:this.$tc("ld-ordo-service.returns.created",0,{number:e.number})}),this.$emit("created",e)}catch(e){this.createNotificationError({message:i(e,this.$tc("ld-ordo-service.returns.saveError"))})}finally{this.saving=!1}}}};export{l as default};
