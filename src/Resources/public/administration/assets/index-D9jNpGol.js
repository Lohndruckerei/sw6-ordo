import{a as p}from"./constants-Bcu8buSt.js";const{Mixin:d}=Shopware,n=128,u={template:`
<sw-modal :title="$tc('ld-ordo.supplierReference.title')" variant="small" class="lo-supplier-reference-modal" @modal-close="close">
    <p>{{ $tc('ld-ordo.supplierReference.text', 0, { position: title }) }}</p>
    <mt-banner v-if="automatic" variant="info">{{ $tc('ld-ordo.supplierReference.automaticHint') }}</mt-banner>
    <mt-text-field
        v-model="reference"
        :label="$tc('ld-ordo.supplierReference.label')"
        :help-text="$tc('ld-ordo.supplierReference.help')"
        :placeholder="$tc('ld-ordo.supplierReference.placeholder')"
        :maxlength="maxLength"
        :error="tooLong ? { detail: $tc('ld-ordo.supplierReference.tooLong', 0, { max: maxLength }) } : null"
    />
    <p class="lo-muted lo-supplier-reference-modal__hint">{{ $tc('ld-ordo.supplierReference.clearHint') }}</p>
    <mt-textarea
        v-model="reason"
        :label="$tc('ld-ordo.supplierReference.reason')"
        :help-text="$tc('ld-ordo.supplierReference.reasonHelp')"
        :placeholder="$tc('ld-ordo.supplierReference.reasonPlaceholder')"
    />
    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="close">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="primary" size="small" :disabled="!canSubmit" :is-loading="isSaving" @click="submit">
            {{ $tc(cleared ? 'ld-ordo.supplierReference.remove' : 'ld-ordo.supplierReference.save') }}
        </mt-button>
    </template>
</sw-modal>`,mixins:[d.getByName("notification")],emits:["close","done"],props:{position:{type:Object,required:!0}},data(){return{reference:this.position.supplierReference||"",reason:"",isSaving:!1,maxLength:n}},computed:{title(){return p(this.position)},automatic(){return!!this.position.supplierReference&&this.position.supplierReferenceSource!=="manual"},trimmed(){return this.reference.trim()},cleared(){return this.trimmed===""},tooLong(){return this.trimmed.length>n},canSubmit(){const t=this.trimmed!==(this.position.supplierReference||"");return!this.isSaving&&!this.tooLong&&t}},methods:{close(){this.isSaving||this.$emit("close")},async submit(){var i,r,o,s,l;const t=Shopware.Application.getContainer("init").httpClient,a={Authorization:`Bearer ${Shopware.Service("loginService").getToken()}`};this.isSaving=!0;try{await t.post(`/_action/ld-ordo/position/${this.position.id}/supplier-reference`,{supplierReference:this.cleared?null:this.trimmed,reason:this.reason.trim()||null},{headers:a}),this.createNotificationSuccess({message:this.$tc(this.cleared?"ld-ordo.supplierReference.removed":"ld-ordo.supplierReference.saved",0,{position:this.title})}),this.$emit("done")}catch(e){const c=(i=e==null?void 0:e.response)==null?void 0:i.status;this.createNotificationError({message:c===403?this.$tc("ld-ordo.supplierReference.error403"):((l=(s=(o=(r=e==null?void 0:e.response)==null?void 0:r.data)==null?void 0:o.errors)==null?void 0:s[0])==null?void 0:l.detail)||this.$tc("ld-ordo.supplierReference.error")})}finally{this.isSaving=!1}}}};export{u as default};
