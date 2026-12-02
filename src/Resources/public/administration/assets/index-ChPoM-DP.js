const{Mixin:l}=Shopware,o={template:`
<sw-modal :title="$tc('ld-ordo.assignment.title')" variant="small" @modal-close="$emit('close')">
    <p>{{ $tc('ld-ordo.assignment.text', { position: position.orderLineItem?.label || '' }) }}</p>
    <mt-banner variant="info" icon="regular-info-circle">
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
        :help-text="$tc('ld-ordo.assignment.reasonHelp')"
        :placeholder="$tc('ld-ordo.assignment.reasonPlaceholder')"
        required
    />
    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="primary" size="small" :disabled="!canSubmit" @click="submit">{{ $tc('ld-ordo.assignment.save') }}</mt-button>
    </template>
</sw-modal>`,mixins:[l.getByName("notification")],emits:["close","done"],props:{position:{type:Object,required:!0},assignment:{type:Object,required:!0}},data(){return{choice:this.currentChoice(),otherSupplierId:null,reason:"",isSaving:!1}},computed:{hasLieferLotse(){return Shopware.EntityDefinition.has("ld_supplier")},hasInternalCandidate(){return(this.assignment.candidates||[]).some(t=>t.internal)},options(){const t=(this.assignment.candidates||[]).map(e=>({value:`supplier:${e.supplierId}`,label:[e.internal?`${this.$tc("ld-ordo.assignment.internal")} (${e.name||"INTERN"})`:e.name||e.supplierId,e.standard?this.$tc("ld-ordo.assignment.standard"):null,e.mensura?this.$tc("ld-ordo.assignment.suggestedMensura"):null,e.materialDefault&&!e.standard?this.$tc("ld-ordo.assignment.materialDefault"):null,e.priority?this.$tc("ld-ordo.assignment.priority",{priority:e.priority}):null,e.active?null:this.$tc("ld-ordo.assignment.inactive")].filter(Boolean).join(" · ")}));if(this.assignment.supplierId&&!t.some(e=>e.value===`supplier:${this.assignment.supplierId}`)){const e=this.assignment.supplierName||this.assignment.supplierId;t.unshift({value:`supplier:${this.assignment.supplierId}`,label:this.assignment.internal?`${this.$tc("ld-ordo.assignment.internal")} (${e})`:e})}return this.hasLieferLotse&&this.assignment.candidateSource!=="material"&&t.push({value:"other",label:this.$tc("ld-ordo.assignment.other")}),this.hasInternalCandidate||t.push({value:"internal",label:this.$tc("ld-ordo.assignment.internal")}),t},chosenSupplierId(){var t;return this.choice==="other"?this.otherSupplierId:(t=this.choice)!=null&&t.startsWith("supplier:")?this.choice.slice(9):null},isRedirect(){const t=this.assignment.standardSupplierId;return!t||!this.choice?!1:this.choice==="internal"?!this.hasInternalCandidate:this.chosenSupplierId!==t},payload(){return this.choice==="internal"?{target:"internal"}:this.choice==="other"?this.otherSupplierId?{target:"supplier",supplierId:this.otherSupplierId}:null:this.choice?{target:"supplier",supplierId:this.choice.slice(9)}:null},canSubmit(){return!this.isSaving&&this.payload!==null&&this.reason.trim()!==""}},methods:{currentChoice(){const{target:t,supplierId:e,candidates:s=[]}=this.assignment;if(e)return`supplier:${e}`;if(t==="internal"){const i=s.find(n=>n.internal);return i?`supplier:${i.supplierId}`:"internal"}return null},async submit(){var s,i,n,a;const t=Shopware.Application.getContainer("init").httpClient,e={Authorization:`Bearer ${Shopware.Service("loginService").getToken()}`};this.isSaving=!0;try{await t.post(`/_action/ld-ordo/position/${this.position.id}/assign`,{...this.payload,reason:this.reason},{headers:e}),this.$emit("done")}catch(r){this.createNotificationError({message:((a=(n=(i=(s=r==null?void 0:r.response)==null?void 0:s.data)==null?void 0:i.errors)==null?void 0:n[0])==null?void 0:a.detail)||this.$tc("ld-ordo.assignment.error")})}finally{this.isSaving=!1}}}};export{o as default};
