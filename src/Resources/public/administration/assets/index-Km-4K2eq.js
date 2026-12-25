import{y as l,J as p,L as d}from"./ld-ordo-CFlk1Tnz.js";const{Mixin:c}=Shopware,m={template:`
<sw-modal :title="$tc('ld-ordo.shippingReset.title')" variant="small" class="lo-shipping-reset-modal" @modal-close="close">
    <p>{{ $tc('ld-ordo.shippingReset.text', 0, { position: label }) }}</p>
    <mt-banner variant="attention" :title="$tc('ld-ordo.shippingReset.warningTitle')">
        {{ $tc('ld-ordo.shippingReset.warning') }}
    </mt-banner>
    <mt-textarea
        v-model="reason"
        :label="$tc('ld-ordo.shippingReset.reason')"
        :help-text="$tc('ld-ordo.shippingReset.reasonHelp')"
        :placeholder="$tc('ld-ordo.shippingReset.reasonPlaceholder')"
        required
    />
    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="close">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="primary" size="small" :disabled="!canSubmit" :is-loading="isSaving" @click="submit">
            {{ $tc('ld-ordo.shippingReset.submit') }}
        </mt-button>
    </template>
</sw-modal>`,mixins:[c.getByName("notification")],emits:["close","done"],props:{position:{type:Object,required:!0}},data(){return{reason:"",isSaving:!1}},computed:{label(){return d(this.position)},canSubmit(){return!this.isSaving&&this.reason.trim()!==""}},methods:{close(){this.isSaving||this.$emit("close")},async submit(){const t=Shopware.Application.getContainer("init").httpClient,e=l();this.isSaving=!0;try{await t.post(`/_action/ld-ordo/position/${this.position.id}/reset-partially-shipped`,{reason:this.reason.trim()},{headers:e}),this.createNotificationSuccess({message:this.$tc("ld-ordo.shippingReset.done",0,{position:this.label})}),p(),this.$emit("done")}catch(i){this.createNotificationError({message:this.errorText(i)})}finally{this.isSaving=!1}},errorText(t){var s,o,a,n,r;const e=(s=t==null?void 0:t.response)==null?void 0:s.status,i=(r=(n=(a=(o=t==null?void 0:t.response)==null?void 0:o.data)==null?void 0:a.errors)==null?void 0:n[0])==null?void 0:r.detail;return e===403?this.$tc("ld-ordo.shippingReset.error403"):e===409?i?`${i} ${this.$tc("ld-ordo.shippingReset.error409")}`:this.$tc("ld-ordo.shippingReset.error409"):e===404?this.$tc("ld-ordo.shippingReset.error404"):i||this.$tc("ld-ordo.shippingReset.error")}}};export{m as default};
