import{v as s}from"./ld-ordo-BPqMzZDr.js";function i(t){if(!t)return[];const e=[t.zipcode,t.city].filter(Boolean).join(" ");return[t.company,t.name,t.street,e,t.countryIso&&t.countryIso!=="DE"?t.countryIso:null].filter(Boolean)}const d={template:`
<mt-card v-if="notes && !notes.empty" class="lo-dispatch-notes" position-identifier="lo-dispatch-notes" :title="$tc('ld-ordo.dispatchNotes.title')">
    <div v-if="notes.deliveryNote" class="lo-dispatch-notes__enclose">
        <ldd-status state="warn" :label="$tc('ld-ordo.dispatchNotes.enclose')" />
        <span v-if="notes.deliveryNote.missing">{{ $tc('ld-ordo.dispatchNotes.fileMissing') }}</span>
        <mt-button v-else size="small" variant="secondary" :is-loading="opening" @click="openDeliveryNote">
            {{ $tc('ld-ordo.dispatchNotes.open', 0, { name: notes.deliveryNote.fileName || '' }) }}
        </mt-button>
        <sw-help-text :text="$tc('ld-ordo.dispatchNotes.encloseHelp')" />
    </div>
    <dl class="lo-order-detail__facts">
        <template v-if="notes.neutral">
            <dt>{{ $tc('ld-ordo.dispatchNotes.sender') }}</dt>
            <dd>
                <ldd-status state="warn" :label="$tc('ld-ordo.dispatchNotes.neutral')" />
                <span v-if="sender.length" class="lo-dispatch-notes__sender">{{ sender.join(', ') }}</span>
                <sw-help-text :text="$tc('ld-ordo.dispatchNotes.neutralHelp')" />
            </dd>
        </template>
        <template v-if="notes.reference">
            <dt>{{ $tc('ld-ordo.dispatchNotes.reference') }}</dt>
            <dd><b>{{ notes.reference }}</b></dd>
        </template>
        <template v-if="notes.commission">
            <dt>{{ $tc('ld-ordo.dispatchNotes.commission') }}</dt>
            <dd>{{ commissionText(notes.commission) }}</dd>
        </template>
        <template v-for="(commission, lineItemId) in notes.positionCommissions" :key="lineItemId">
            <dt>{{ $tc('ld-ordo.dispatchNotes.commissionPosition', 0, { position: positionNumbers[lineItemId] || '–' }) }}</dt>
            <dd>{{ commissionText(commission) }}</dd>
        </template>
    </dl>
</mt-card>`,mixins:[Shopware.Mixin.getByName("notification")],props:{ordoOrderId:{type:String,required:!0},positionNumbers:{type:Object,default:()=>({})}},data(){return{notes:null,opening:!1}},computed:{httpClient(){return Shopware.Application.getContainer("init").httpClient},sender(){var t;return i((t=this.notes)==null?void 0:t.sender)}},watch:{ordoOrderId(){this.load()}},created(){this.load()},methods:{async load(){try{const{data:t}=await this.httpClient.get(`/_action/ld-ordo/order/${this.ordoOrderId}/dispatch-notes`,{headers:s()});this.notes=t||null}catch{this.notes=null}},commissionText(t){return[t==null?void 0:t.name,t==null?void 0:t.reference].filter(Boolean).join(" · ")},async openDeliveryNote(){const t=window.open("","_blank");this.opening=!0;try{const e=await this.httpClient.get(`/_action/ld-ordo/order/${this.ordoOrderId}/delivery-note`,{headers:s(),responseType:"blob"}),o=window.URL.createObjectURL(e.data);t?t.location.href=o:window.open(o,"_blank"),window.setTimeout(()=>window.URL.revokeObjectURL(o),6e4)}catch{t==null||t.close(),this.createNotificationError({message:this.$tc("ld-ordo.dispatchNotes.openFailed")})}finally{this.opening=!1}}}};export{d as default};
