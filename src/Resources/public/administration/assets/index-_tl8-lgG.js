import{a,o}from"./insight-api-BI7yWceJ.js";import{e as n}from"./station-api-BdpNq-2P.js";import{t as c,m as l}from"./contact-DKwU6TIE.js";const{Mixin:s}=Shopware,u={template:`
<span class="lo-contact-buttons" :class="{ 'is--compact': compact }" @click.stop>
    <template v-if="!compact">
        <ldd-contact
            :email="contact?.email || null"
            :phone="contact?.phone || null"
            :name="contact?.name || ''"
            :subject="contact?.subject || ''"
            @contact="onContact"
        />
        <sw-context-button
            v-if="templates.length"
            class="lo-contact-buttons__templates"
            :disabled="!contact?.email"
            :title="$tc('ld-ordo-insight.contact.templates')"
            icon="regular-chevron-down-xs"
        >
            <sw-context-menu-item v-for="template in templates" :key="template.key" @click="mail(template)">
                {{ template.label }}
            </sw-context-menu-item>
        </sw-context-button>
    </template>
    <span v-else class="ldd-contact is--compact">
        <button
            type="button"
            class="ldd-contact__button"
            :class="{ 'is--disabled': busy || (loaded && !contact?.email) }"
            :aria-label="mailTitle"
            v-tooltip="{ message: mailTitle }"
            @click="mail(null)"
        >
            <mt-icon name="regular-envelope" size="14px" />
        </button>
        <button
            type="button"
            class="ldd-contact__button"
            :class="{ 'is--disabled': busy || (loaded && !contact?.phone) }"
            :aria-label="callTitle"
            v-tooltip="{ message: callTitle }"
            @click="call"
        >
            <mt-icon name="regular-phone" size="14px" />
        </button>
    </span>
</span>`,inject:["acl"],mixins:[s.getByName("notification")],emits:["logged"],props:{orderId:{type:String,required:!0},lineItemId:{type:String,default:null},compact:{type:Boolean,default:!1}},data(){return{contact:null,loaded:!1,busy:!1,pending:null}},computed:{templates(){var t;return((t=this.contact)==null?void 0:t.templates)||[]},mailTitle(){var t,e;return this.loaded&&!((t=this.contact)!=null&&t.email)?this.$tc("ld-ordo-insight.contact.noEmail"):(e=this.contact)!=null&&e.email?this.$tc("ld-ordo-insight.contact.mailTo",0,{email:this.contact.email}):this.$tc("ld-ordo-insight.contact.mailHelp")},callTitle(){var t,e;return this.loaded&&!((t=this.contact)!=null&&t.phone)?this.$tc("ld-ordo-insight.contact.noPhone"):(e=this.contact)!=null&&e.phone?this.$tc("ld-ordo-insight.contact.callTo",0,{phone:this.contact.phone}):this.$tc("ld-ordo-insight.contact.callHelp")}},watch:{orderId(){this.reset()},lineItemId(){this.reset()}},created(){this.compact||this.load().catch(()=>null)},methods:{reset(){this.contact=null,this.loaded=!1,this.pending=null,this.compact||this.load().catch(()=>null)},load(){return this.pending||(this.pending=a.contact(this.orderId,this.lineItemId).then(t=>(this.contact=t,this.loaded=!0,t)).catch(t=>{throw this.pending=null,this.createNotificationError({message:n(t,this.$tc("ld-ordo-insight.contact.loadError"))}),t})),this.pending},async mail(t){if(!this.busy){this.busy=!0;try{const e=await this.load(),i=l({to:e.email,subject:e.subject,body:(t==null?void 0:t.body)||""});if(!i){this.createNotificationWarning({message:this.$tc("ld-ordo-insight.contact.noEmail")});return}o(i),this.log("mail",(t==null?void 0:t.key)||null)}catch{}finally{this.busy=!1}}},async call(){if(!this.busy){this.busy=!0;try{const t=await this.load(),e=c(t.phone);if(!e){this.createNotificationWarning({message:this.$tc("ld-ordo-insight.contact.noPhone")});return}o(e),this.log("call",null)}catch{}finally{this.busy=!1}}},onContact({kind:t}){this.log(t==="mail"?"mail":"call",null)},log(t,e){this.acl.can("ld_ordo_event:create")&&a.contactLog(this.orderId,{channel:t,lineItemId:this.lineItemId,template:e}).then(()=>{this.$emit("logged",{channel:t,template:e})}).catch(()=>null)}}};export{u as default};
