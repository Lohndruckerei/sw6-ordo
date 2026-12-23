import{f as s}from"./ld-ordo-BOYt2TCh.js";const{Criteria:a}=Shopware.Data,r={template:`
<div class="lo-order-mails">
    <p v-if="isLoading" class="ldd-muted">{{ $tc('ld-ordo.mails.loading') }}</p>
    <template v-else>
        <ul v-if="visible.length" class="lo-order-mails__list">
            <li v-for="mail in visible" :key="mail.id" class="lo-order-mails__item">
                <div class="lo-order-mails__head">
                    <span class="ldd-muted">{{ at(mail.createdAt) }}</span>
                    <ldd-chip
                        :color="mail.payload?.toCustomer ? 'c1' : 'neutral'"
                        :label="mail.payload?.toCustomer ? $tc('ld-ordo.mails.toCustomer') : $tc('ld-ordo.mails.toOther')"
                        :title="(mail.payload?.recipients || []).join(', ')"
                    />
                </div>
                <b class="lo-order-mails__subject">{{ mail.payload?.subject || mail.message }}</b>
                <div class="ldd-muted">{{ $tc('ld-ordo.mails.trigger', 0, { trigger: trigger(mail) }) }}</div>
            </li>
        </ul>
        <p v-else class="ldd-muted">{{ $tc(onlyCustomer && others ? 'ld-ordo.mails.emptyCustomer' : 'ld-ordo.mails.empty') }}</p>
        <mt-switch
            v-if="others"
            v-model="showOthers"
            :label="$tc('ld-ordo.mails.showOthers', others, { count: others })"
            :help-text="$tc('ld-ordo.mails.showOthersHelp')"
        />
        <p class="ldd-muted lo-order-mails__note">{{ $tc('ld-ordo.mails.note') }}</p>
    </template>
</div>`,inject:["repositoryFactory"],props:{ordoOrderId:{type:String,required:!0}},data(){return{mails:[],isLoading:!1,showOthers:!1}},computed:{onlyCustomer(){return!this.showOthers},others(){return this.mails.filter(t=>{var e;return!((e=t.payload)!=null&&e.toCustomer)}).length},visible(){return this.showOthers?this.mails:this.mails.filter(t=>{var e;return(e=t.payload)==null?void 0:e.toCustomer})}},watch:{ordoOrderId(){this.load()}},created(){this.load()},methods:{async load(){this.isLoading=!0;const t=new a(1,100);t.addFilter(a.equals("ordoOrderId",this.ordoOrderId)),t.addFilter(a.equals("type","mail_sent")),t.addSorting(a.sort("createdAt","DESC"));try{const e=await this.repositoryFactory.create("ld_ordo_event").search(t,Shopware.Context.api);this.mails=Array.from(e)}catch{this.mails=[]}finally{this.isLoading=!1}},at(t){return s(t,{short:!0,weekday:!0})},trigger(t){const e=t.payload||{};return e.templateName||e.eventName||e.templateType||this.$tc("ld-ordo.mails.manual")}}};export{r as default};
