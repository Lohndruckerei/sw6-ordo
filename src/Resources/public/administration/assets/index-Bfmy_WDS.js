const{Mixin:n}=Shopware,c={template:`
<sw-modal :title="$tc('ld-ordo.dispatch.partial.title')" variant="default" class="lo-partial-delivery-modal" @modal-close="close">
    <ldd-help-hint :title="$tc('ld-ordo.dispatch.partial.hintTitle')">{{ $tc('ld-ordo.dispatch.partial.hint') }}</ldd-help-hint>
    <sw-skeleton v-if="!view && !loadError" />
    <mt-banner v-else-if="loadError" variant="critical">{{ loadError }}</mt-banner>
    <template v-else>
        <mt-banner v-if="!view.allowed" variant="info">{{ view.reasonIfNot }}</mt-banner>
        <mt-banner v-else-if="!canRelease" variant="info">{{ $tc('ld-ordo.dispatch.partial.requestOnly') }}</mt-banner>

        <fieldset class="lo-partial-delivery-modal__positions">
            <legend>
                {{ $tc('ld-ordo.dispatch.partial.positions') }}
                <sw-help-text :text="$tc('ld-ordo.dispatch.partial.positionsHelp')" />
            </legend>
            <label
                v-for="position in view.positions"
                :key="position.positionId"
                class="lo-partial-delivery-modal__position"
                :class="{ 'is--off': !selectable(position) }"
            >
                <input
                    v-model="selected"
                    type="checkbox"
                    :value="position.positionId"
                    :disabled="!selectable(position)"
                >
                <span class="lo-posnr">{{ position.positionNumber || '–' }}</span>
                <span class="lo-partial-delivery-modal__label">{{ position.label }}</span>
                <ldd-status :state="positionState(position)" :label="positionText(position)" />
            </label>
        </fieldset>

        <mt-textarea
            v-model="reason"
            :label="$tc(canRelease ? 'ld-ordo.dispatch.partial.reason' : 'ld-ordo.dispatch.partial.requestText')"
            :help-text="$tc('ld-ordo.dispatch.partial.reasonHelp')"
            :placeholder="$tc('ld-ordo.dispatch.partial.reasonPlaceholder')"
            required
        />

        <template v-if="canRelease">
            <mt-select
                v-model="costMode"
                :label="$tc('ld-ordo.dispatch.partial.cost')"
                :help-text="$tc('ld-ordo.dispatch.partial.costHelp')"
                :options="costOptions"
            />
            <mt-number-field
                v-if="costMode === 'customer'"
                v-model="costAmount"
                :label="$tc('ld-ordo.dispatch.partial.costAmount')"
                :help-text="$tc('ld-ordo.dispatch.partial.costAmountHelp')"
                :min="0"
                :digits="2"
                number-type="float"
                required
            />
            <p v-if="costMode === 'customer'" class="ldd-muted">{{ $tc('ld-ordo.dispatch.partial.costHint') }}</p>
        </template>

        <p v-if="missing.length" class="lo-partial-delivery-modal__missing ldd-muted">
            {{ $tc('ld-ordo.dispatch.partial.missing', 0, { fields: missing.join(', ') }) }}
        </p>
    </template>

    <template #modal-footer>
        <mt-button variant="secondary" size="small" :disabled="isSaving" @click="close">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="primary" size="small" :disabled="!canSubmit" :is-loading="isSaving" @click="submit">
            {{ $tc(canRelease ? 'ld-ordo.dispatch.partial.submit' : 'ld-ordo.dispatch.partial.requestSubmit') }}
        </mt-button>
    </template>
</sw-modal>`,inject:["acl"],mixins:[n.getByName("notification")],emits:["close","done","released","requested"],props:{ordoOrderId:{type:String,required:!0},preselect:{type:Array,default:()=>[]},lineItemIds:{type:Array,default:()=>[]}},data(){return{view:null,loadError:null,selected:[],reason:"",costMode:"none",costAmount:null,isSaving:!1}},computed:{canRelease(){return this.acl.isAdmin()||this.acl.can("ld_ordo.chef")||this.acl.can("ld_ordo.editor")||this.acl.can("ld_ordo.service")},costOptions(){return[{value:"none",label:this.$tc("ld-ordo.dispatch.partial.costNone")},{value:"customer",label:this.$tc("ld-ordo.dispatch.partial.costCustomer")}]},missing(){if(!this.view)return[];const t=[];return this.selected.length||t.push(this.$tc("ld-ordo.dispatch.partial.positions")),this.reason.trim()||t.push(this.$tc(this.canRelease?"ld-ordo.dispatch.partial.reason":"ld-ordo.dispatch.partial.requestText")),this.canRelease&&this.costMode==="customer"&&!(Number(this.costAmount)>0)&&t.push(this.$tc("ld-ordo.dispatch.partial.costAmount")),t},canSubmit(){return!!this.view&&!this.isSaving&&this.missing.length===0&&(this.view.allowed||!this.canRelease)},http(){return Shopware.Application.getContainer("init").httpClient},headers(){return{Authorization:`Bearer ${Shopware.Service("loginService").getToken()}`}},base(){return`/_action/ld-ordo/order/${this.ordoOrderId}/partial-delivery`}},created(){this.load()},methods:{async load(){var t,a,o,l;try{const{data:e}=await this.http.get(this.base,{headers:this.headers});this.view=e;const r=this.lineItemIds.map(i=>String(i).toLowerCase()),s=this.preselect.length?this.preselect:e.positions.filter(i=>r.includes(i.orderLineItemId)).map(i=>i.positionId);this.selected=(s.length?s:e.positions.filter(i=>this.selectable(i)).map(i=>i.positionId)).filter(i=>e.positions.some(d=>d.positionId===i&&this.selectable(d)))}catch(e){this.loadError=((l=(o=(a=(t=e==null?void 0:e.response)==null?void 0:t.data)==null?void 0:a.errors)==null?void 0:o[0])==null?void 0:l.detail)||this.$tc("ld-ordo.dispatch.loadError")}},selectable(t){return t.ready&&!t.inPartialDelivery},positionState(t){return t.shipped?"ok":t.ready?"warn":"off"},positionText(t){return t.shipped?this.$tc("ld-ordo.dispatch.partial.shipped"):t.inPartialDelivery?this.$tc("ld-ordo.dispatch.partial.inPartial"):t.ready?this.$tc("ld-ordo.dispatch.partial.ready"):this.$tc("ld-ordo.dispatch.partial.notReady")},close(){this.isSaving||this.$emit("close")},async submit(){var t,a,o,l,e,r;if(this.canSubmit){this.isSaving=!0;try{this.canRelease?(await this.http.post(this.base,{positionIds:this.selected,reason:this.reason.trim(),shippingCost:{mode:this.costMode,amountGross:this.costMode==="customer"?Number(this.costAmount):null}},{headers:this.headers}),this.createNotificationSuccess({message:this.$tc("ld-ordo.dispatch.partial.done")}),this.$emit("released")):(await this.http.post(`${this.base}/request`,{positionIds:this.selected,text:this.reason.trim()},{headers:this.headers}),this.createNotificationSuccess({message:this.$tc("ld-ordo.dispatch.partial.requested")}),this.$emit("requested")),(a=(t=window.ldAdminWorkspaces)==null?void 0:t.refresh)==null||a.call(t),this.$emit("done")}catch(s){this.createNotificationError({message:((r=(e=(l=(o=s==null?void 0:s.response)==null?void 0:o.data)==null?void 0:l.errors)==null?void 0:e[0])==null?void 0:r.detail)||this.$tc("ld-ordo.dispatch.error")})}finally{this.isSaving=!1}}}}};export{c as default};
