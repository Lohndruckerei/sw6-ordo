import{a as o}from"./constants-Bcu8buSt.js";const{Mixin:c}=Shopware,p={template:`
<sw-modal :title="$tc(cancel ? 'ld-ordo.cancel.title' : 'ld-ordo.assignment.title')" variant="small" @modal-close="$emit('close')">
    <p>{{ $tc(cancel ? 'ld-ordo.cancel.text' : 'ld-ordo.assignment.text', { position: positionTitle(position) }) }}</p>
    <template v-if="cancel">
        <sw-skeleton v-if="!cancelInfo" />
        <template v-else>
            <mt-banner v-if="!cancelInfo.available" variant="attention">{{ $tc('ld-ordo.cancel.unavailable') }}</mt-banner>
            <mt-banner v-else-if="cancelInfo.manual" variant="attention" :title="$tc(manualTitle)">
                {{ cancelInfo.manualMessage }}
                <template v-if="cancelInfo.mode === 'phone'">
                    <br>
                    <template v-if="cancelInfo.phone">{{ $tc('ld-ordo.cancel.phoneLabel') }} <a :href="phoneHref">{{ cancelInfo.phone }}</a></template>
                    <template v-else>{{ $tc('ld-ordo.cancel.phoneMissing') }}</template>
                </template>
                <template v-if="cancelInfo.mode === 'portal' && cancelInfo.portalUrl">
                    <br><a :href="cancelInfo.portalUrl" target="_blank" rel="noopener">{{ $tc('ld-ordo.cancel.portalLink') }}</a>
                </template>
                <br>{{ $tc('ld-ordo.cancel.manualSteps') }}
            </mt-banner>
            <p v-if="!cancelPossible">{{ $tc('ld-ordo.cancel.orderInfo', { supplier: cancelInfo.supplierName || '–', number: cancelInfo.number }) }}</p>
            <pre v-if="cancelInfo.manual && cancelInfo.manualText" class="lo-order-detail__message">{{ cancelInfo.manualText }}</pre>
            <mt-button
                v-if="cancelInfo.mode === 'portal' && cancelInfo.manualText"
                variant="secondary"
                size="small"
                :disabled="!reason.trim() || isPreviewing"
                @click="loadPreview"
            >
                {{ $tc('ld-ordo.cancel.portalTextWithReason') }}
            </mt-button>
            <mt-banner v-if="cancelPossible" variant="critical" :title="$tc('ld-ordo.cancel.warningTitle')">
                {{ $tc('ld-ordo.cancel.warning', { supplier: cancelInfo.supplierName || '–', number: cancelInfo.number }) }}
                {{ cancelInfo.complete ? $tc('ld-ordo.cancel.complete') : $tc('ld-ordo.cancel.partial', { count: cancelInfo.remaining - 1 }) }}
            </mt-banner>
        </template>
    </template>
    <mt-banner v-else variant="info" icon="regular-info-circle">
        {{ $tc('ld-ordo.assignment.explain') }}
        <template v-if="assignment.standardSupplierName"><br>{{ $tc('ld-ordo.assignment.standardIs', { supplier: assignment.standardSupplierName }) }}</template>
    </mt-banner>
    <mt-select
        v-model="choice"
        :label="$tc('ld-ordo.assignment.target')"
        :help-text="$tc(assignment.candidateSource === 'material' ? 'ld-ordo.assignment.targetHelpMaterial' : 'ld-ordo.assignment.targetHelp')"
        :options="options"
        required
    />
    <sw-entity-single-select
        v-if="choice === 'other'"
        v-model:value="otherSupplierId"
        entity="ld_supplier"
        label-property="name"
        :label="$tc('ld-ordo.assignment.otherSupplier')"
        :help-text="$tc('ld-ordo.assignment.otherSupplierHelp')"
        required
    />
    <mt-banner v-if="isRedirect" variant="attention">{{ $tc('ld-ordo.assignment.redirectWarning') }}</mt-banner>
    <mt-textarea
        v-model="reason"
        :label="$tc('ld-ordo.assignment.reasonLabel')"
        :help-text="$tc(cancel ? 'ld-ordo.cancel.reasonHelp' : 'ld-ordo.assignment.reasonHelp')"
        :placeholder="$tc(cancel ? 'ld-ordo.cancel.reasonPlaceholder' : 'ld-ordo.assignment.reasonPlaceholder')"
        required
    />
    <div v-if="cancel && cancelPossible" class="lo-assignment-modal__preview">
        <mt-button variant="secondary" size="small" :disabled="!reason.trim() || isPreviewing" @click="loadPreview">
            {{ $tc('ld-ordo.cancel.preview') }}
        </mt-button>
        <dl v-if="mail" class="lo-order-detail__facts">
            <dt>{{ $tc('ld-ordo.cancel.recipient') }}</dt><dd>{{ mailRecipients }}</dd>
            <dt>{{ $tc('ld-ordo.cancel.subject') }}</dt><dd>{{ mail.subject || '–' }}</dd>
        </dl>
        <pre v-if="mail && mailText" class="lo-order-detail__message">{{ mailText }}</pre>
        <p v-if="mail" class="lo-assignment-modal__hint">{{ $tc('ld-ordo.cancel.noAttachments') }}</p>
    </div>
    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button v-if="cancel" variant="critical" size="small" :disabled="!canSubmit || !cancelPossible" @click="submitCancel">
            {{ $tc('ld-ordo.cancel.submit') }}
        </mt-button>
        <mt-button v-else variant="primary" size="small" :disabled="!canSubmit" @click="submit">{{ $tc('ld-ordo.assignment.save') }}</mt-button>
    </template>
</sw-modal>`,mixins:[c.getByName("notification")],emits:["close","done"],props:{position:{type:Object,required:!0},assignment:{type:Object,required:!0},cancel:{type:Boolean,required:!1,default:!1}},data(){return{choice:this.cancel?null:this.currentChoice(),otherSupplierId:null,reason:"",isSaving:!1,cancelInfo:null,mail:null,isPreviewing:!1}},async created(){this.cancel&&(this.cancelInfo=await this.loadCancelInfo())},computed:{hasLieferLotse(){return Shopware.EntityDefinition.has("ld_supplier")},hasInternalCandidate(){return(this.assignment.candidates||[]).some(e=>e.internal)},options(){var n;const e=(this.assignment.candidates||[]).map(t=>({value:`supplier:${t.supplierId}`,label:[t.internal?`${this.$tc("ld-ordo.assignment.internal")} (${t.name||"INTERN"})`:t.name||t.supplierId,t.standard?this.$tc("ld-ordo.assignment.standard"):null,t.mensura?this.$tc("ld-ordo.assignment.suggestedMensura"):null,t.materialDefault&&!t.standard?this.$tc("ld-ordo.assignment.materialDefault"):null,t.priority?this.$tc("ld-ordo.assignment.priority",{priority:t.priority}):null,t.active?null:this.$tc("ld-ordo.assignment.inactive")].filter(Boolean).join(" · ")}));if(this.assignment.supplierId&&!e.some(t=>t.value===`supplier:${this.assignment.supplierId}`)){const t=this.assignment.supplierName||this.assignment.supplierId;e.unshift({value:`supplier:${this.assignment.supplierId}`,label:this.assignment.internal?`${this.$tc("ld-ordo.assignment.internal")} (${t})`:t})}this.hasLieferLotse&&this.assignment.candidateSource!=="material"&&e.push({value:"other",label:this.$tc("ld-ordo.assignment.other")}),this.hasInternalCandidate||e.push({value:"internal",label:this.$tc("ld-ordo.assignment.internal")});const i=((n=this.cancelInfo)==null?void 0:n.supplierId)||this.assignment.supplierId;return this.cancel?e.filter(t=>t.value!==`supplier:${i}`):e},chosenSupplierId(){var e;return this.choice==="other"?this.otherSupplierId:(e=this.choice)!=null&&e.startsWith("supplier:")?this.choice.slice(9):null},isRedirect(){const e=this.assignment.standardSupplierId;return!e||!this.choice?!1:this.choice==="internal"?!this.hasInternalCandidate:this.chosenSupplierId!==e},payload(){return this.choice==="internal"?{target:"internal"}:this.choice==="other"?this.otherSupplierId?{target:"supplier",supplierId:this.otherSupplierId}:null:this.choice?{target:"supplier",supplierId:this.choice.slice(9)}:null},cancelPossible(){var e,i;return!!((e=this.cancelInfo)!=null&&e.available)&&!((i=this.cancelInfo)!=null&&i.manual)},manualTitle(){var e;return{phone:"ld-ordo.cancel.manualPhoneTitle",portal:"ld-ordo.cancel.manualPortalTitle"}[(e=this.cancelInfo)==null?void 0:e.mode]||"ld-ordo.cancel.manualTitle"},phoneHref(){var e;return`tel:${String(((e=this.cancelInfo)==null?void 0:e.phone)||"").replace(/[^\d+]/g,"")}`},canSubmit(){return!this.isSaving&&this.payload!==null&&this.reason.trim()!==""},mailRecipients(){var i,n,t;const e=((i=this.mail)==null?void 0:i.recipients)??((n=this.mail)==null?void 0:n.recipient)??((t=this.mail)==null?void 0:t.to);return Array.isArray(e)?e.join(", "):e&&typeof e=="object"?Object.keys(e).join(", "):e||"–"},mailText(){var e,i,n;return((e=this.mail)==null?void 0:e.text)??((i=this.mail)==null?void 0:i.body)??((n=this.mail)==null?void 0:n.plain)??""},api(){return{httpClient:Shopware.Application.getContainer("init").httpClient,headers:{Authorization:`Bearer ${Shopware.Service("loginService").getToken()}`}}}},methods:{positionTitle:o,currentChoice(){const{target:e,supplierId:i,candidates:n=[]}=this.assignment;if(i)return`supplier:${i}`;if(e==="internal"){const t=n.find(l=>l.internal);return t?`supplier:${t.supplierId}`:"internal"}return null},async loadCancelInfo(e=""){var t,l,s,a;const{httpClient:i,headers:n}=this.api;try{const{data:r}=await i.post(`/_action/ld-ordo/position/${this.position.id}/cancel-redirect/preview`,{reason:e},{headers:n});return r}catch(r){return this.createNotificationError({message:((a=(s=(l=(t=r==null?void 0:r.response)==null?void 0:t.data)==null?void 0:l.errors)==null?void 0:s[0])==null?void 0:a.detail)||this.$tc("ld-ordo.cancel.error")}),e||this.$emit("close"),null}},async loadPreview(){this.isPreviewing=!0;const e=await this.loadCancelInfo(this.reason.trim());this.isPreviewing=!1,e&&(this.cancelInfo=e,this.mail=e.mail||null)},async submitCancel(){var n,t,l,s;const{httpClient:e,headers:i}=this.api;this.isSaving=!0;try{const{data:a}=await e.post(`/_action/ld-ordo/position/${this.position.id}/cancel-redirect/send`,{...this.payload,reason:this.reason},{headers:i});if(a.success)this.createNotificationSuccess({message:this.$tc("ld-ordo.cancel.done",{number:a.number,message:a.message||""})}),this.$emit("done");else{const r=a.phone?` ${this.$tc("ld-ordo.cancel.phoneLabel")} ${a.phone}`:"";this.createNotificationError({message:this.$tc("ld-ordo.cancel.failed",{number:a.number,message:(a.message||"")+r})})}}catch(a){this.createNotificationError({message:((s=(l=(t=(n=a==null?void 0:a.response)==null?void 0:n.data)==null?void 0:t.errors)==null?void 0:l[0])==null?void 0:s.detail)||this.$tc("ld-ordo.cancel.error")})}finally{this.isSaving=!1}},async submit(){var n,t,l,s;const e=Shopware.Application.getContainer("init").httpClient,i={Authorization:`Bearer ${Shopware.Service("loginService").getToken()}`};this.isSaving=!0;try{await e.post(`/_action/ld-ordo/position/${this.position.id}/assign`,{...this.payload,reason:this.reason},{headers:i}),this.$emit("done")}catch(a){this.createNotificationError({message:((s=(l=(t=(n=a==null?void 0:a.response)==null?void 0:n.data)==null?void 0:t.errors)==null?void 0:l[0])==null?void 0:s.detail)||this.$tc("ld-ordo.assignment.error")})}finally{this.isSaving=!1}}}};export{p as default};
