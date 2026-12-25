import{g as d,t as c,y as h}from"./ld-ordo-CFlk1Tnz.js";const{Mixin:m}=Shopware,u={booked:"ok",manual:"warn",failed:"err"},p={template:`
<div class="lo-order-charges">
    <template v-if="!dialogOnly">
    <h4>
        {{ $tc('ld-ordo.charges.title') }}
        <sw-help-text :text="$tc('ld-ordo.charges.help')" />
    </h4>
    <p v-if="error" class="ldd-muted">{{ error }}</p>
    <ul v-else-if="charges.length" class="lo-order-charges__list">
        <li v-for="charge in charges" :key="charge.id">
            <ldd-status :state="state(charge.status)" :label="$tc('ld-ordo.charges.status.' + charge.status)" />
            <b>{{ charge.label }}</b> · {{ currency(charge.amountNet) }} {{ $tc('ld-ordo.charges.net') }}
            <div class="ldd-muted">
                {{ $tc('ld-ordo.charges.agreed', 0, { how: $tc('ld-ordo.charges.channels.' + (charge.agreement?.channel || 'phone')), user: charge.userName || '–', at: date(charge.createdAt) }) }}
                · {{ charge.reason }}
            </div>
            <div v-if="charge.error" class="ldd-muted">{{ charge.error }}</div>
        </li>
    </ul>
    <p v-else class="ldd-muted">{{ $tc('ld-ordo.charges.empty') }}</p>
    <!-- Welle 1 O12: ohne Recht kein Knopf (statt grau) -->
    <div v-if="canCharge" class="lo-order-panel__actions">
        <span v-tooltip="{ message: tooltip, disabled: !tooltip }">
            <mt-button size="small" variant="secondary" :disabled="!!tooltip" @click="open">
                <mt-icon name="regular-receipt" size="14px" /> {{ $tc('ld-ordo.charges.button') }}
            </mt-button>
        </span>
    </div>
    </template>

    <sw-modal v-if="form" :title="$tc('ld-ordo.charges.button')" @modal-close="close">
        <mt-banner variant="info">{{ $tc('ld-ordo.charges.only') }}</mt-banner>
        <mt-banner v-if="invoiceError" variant="attention" :title="$tc('ld-ordo.charges.invoiceTitle')">
            {{ invoiceError }}
            <mt-button v-if="!dialogOnly" size="small" variant="secondary" @click="handover">{{ $tc('ld-ordo.charges.handover') }}</mt-button>
        </mt-banner>
        <p v-if="preset && preset.deviationId" class="ldd-muted">{{ $tc('ld-ordo.deviation.chargeHint') }}</p>
        <mt-select v-model="form.kind" required :label="$tc('ld-ordo.charges.kind')" :help-text="$tc('ld-ordo.charges.kindHelp')" :options="kindOptions" />
        <mt-text-field v-model="form.label" required :label="$tc('ld-ordo.charges.label')" :help-text="$tc('ld-ordo.charges.labelHelp')" />
        <div class="lo-order-charges__row">
            <mt-number-field
                v-model="form.minutes"
                :label="$tc('ld-ordo.charges.minutes')"
                :help-text="$tc('ld-ordo.charges.minutesHelp', 0, { rate: currency(rate) })"
                :min="0"
                number-type="int"
                @update:model-value="onMinutes"
            />
            <mt-number-field
                v-model="form.amountNet"
                required
                :label="$tc('ld-ordo.charges.amount')"
                :help-text="$tc('ld-ordo.charges.amountHelp', 0, { max: currency(maxNet) })"
                :min="0"
                :digits="2"
                number-type="float"
            />
        </div>
        <mt-select v-model="form.agreementChannel" required :label="$tc('ld-ordo.charges.agreement')" :help-text="$tc('ld-ordo.charges.agreementHelp')" :options="channelOptions" />
        <mt-text-field v-model="form.agreementNote" :label="$tc('ld-ordo.charges.agreementNote')" :help-text="$tc('ld-ordo.charges.agreementNoteHelp')" />
        <mt-textarea v-model="form.reason" required :label="$tc('ld-ordo.charges.reason')" :help-text="$tc('ld-ordo.charges.reasonHelp')" />
        <p v-if="!pecunia" class="ldd-muted">{{ $tc('ld-ordo.charges.withoutPecunia') }}</p>
        <template #modal-footer>
            <mt-button size="small" variant="secondary" :disabled="saving" @click="close">{{ $tc('global.default.cancel') }}</mt-button>
            <mt-button size="small" variant="primary" :disabled="!valid || saving" :is-loading="saving" @click="save">{{ $tc('ld-ordo.charges.save') }}</mt-button>
        </template>
    </sw-modal>
</div>`,inject:["acl"],mixins:[m.getByName("notification")],emits:["changed","handover","close"],props:{ordoOrderId:{type:String,required:!0},dialogOnly:{type:Boolean,required:!1,default:!1},preset:{type:Object,required:!1,default:null}},data(){return{charges:[],invoiceExists:!1,rate:60,maxNet:500,pecunia:!1,error:null,form:null,saving:!1,invoiceError:null,handoverTopic:"other"}},computed:{canCharge(){return this.acl.isAdmin()||this.acl.can("ld_ordo.charge")},tooltip(){return this.canCharge?this.invoiceExists?this.$tc("ld-ordo.charges.invoiceExists"):null:this.$tc("ld-ordo.charges.right")},kindOptions(){var t;return(((t=this.preset)==null?void 0:t.kind)==="deviation"?["deviation","data_service","other"]:["data_service","other"]).map(r=>({value:r,label:this.$tc(`ld-ordo.charges.kinds.${r}`)}))},channelOptions(){return["phone","mail","in_person"].map(e=>({value:e,label:this.$tc(`ld-ordo.charges.channels.${e}`)}))},valid(){const e=this.form;return!!e&&!!e.kind&&!!(e.label||"").trim()&&Number(e.amountNet)>0&&Number(e.amountNet)<=this.maxNet&&!!e.agreementChannel&&!!(e.reason||"").trim()},http(){return Shopware.Application.getContainer("init").httpClient},headers(){return h()}},watch:{ordoOrderId(){this.load()}},created(){this.load(),this.dialogOnly&&this.open()},methods:{load(){this.http.get(`/_action/ld-ordo/order/${this.ordoOrderId}/charges`,{headers:this.headers}).then(({data:e})=>{Object.assign(this,{charges:e.charges||[],invoiceExists:!!e.invoiceExists,rate:e.rate,maxNet:e.maxNet,pecunia:!!e.pecunia}),this.error=null}).catch(e=>{this.error=this.errorText(e)})},open(){var e,t;this.invoiceError=null,this.form={kind:((e=this.preset)==null?void 0:e.kind)||"data_service",label:((t=this.preset)==null?void 0:t.label)||this.$tc("ld-ordo.charges.labelDefault"),minutes:null,amountNet:null,agreementChannel:null,agreementNote:"",reason:""}},close(){this.saving||(this.form=null,this.dialogOnly&&this.$emit("close"))},onMinutes(e){const t=Number(e||0);t>0&&this.rate>0&&(this.form.amountNet=Math.ceil(t/60*this.rate*2)/2)},async save(){var t,r,a,o,i,l;this.saving=!0,this.invoiceError=null;const e=this.form;try{await this.http.post(`/_action/ld-ordo/order/${this.ordoOrderId}/charge`,{kind:e.kind,label:e.label.trim(),minutes:e.minutes||null,amountNet:e.amountNet,reason:e.reason.trim(),agreement:{channel:e.agreementChannel,note:e.agreementNote||null},...(t=this.preset)!=null&&t.lineItemId?{lineItemId:this.preset.lineItemId}:{},...(r=this.preset)!=null&&r.deviationId?{deviationId:this.preset.deviationId}:{}},{headers:this.headers}),this.createNotificationSuccess({message:this.$tc("ld-ordo.charges.saved")}),this.form=null,this.load(),this.$emit("changed"),this.dialogOnly&&this.$emit("close")}catch(s){const n=(l=(i=(o=(a=s==null?void 0:s.response)==null?void 0:a.data)==null?void 0:o.errors)==null?void 0:i[0])==null?void 0:l.code;["LD_ORDO__INVOICE_EXISTS","LD_ORDO__ALREADY_PAID"].includes(n)?(this.invoiceError=this.errorText(s),this.handoverTopic=n==="LD_ORDO__ALREADY_PAID"?"payment":"other"):this.createNotificationError({message:this.errorText(s)})}finally{this.saving=!1}},handover(){const e=this.form;this.$emit("handover",this.$tc("ld-ordo.charges.handoverText",0,{label:e.label,amount:this.currency(e.amountNet),reason:e.reason}),this.handoverTopic),this.form=null},state(e){return u[e]||"off"},currency(e){return c(Number(e||0))},date(e){return e?d(e):"–"},errorText(e){var t,r,a,o,i;return((t=e==null?void 0:e.response)==null?void 0:t.status)===403?this.$tc("sw-privileges.tooltip.warning"):((i=(o=(a=(r=e==null?void 0:e.response)==null?void 0:r.data)==null?void 0:a.errors)==null?void 0:o[0])==null?void 0:i.detail)||this.$tc("ld-ordo.dispatch.error")}}};export{p as default};
