import{a as o,o as a}from"./insight-api-Df04OiSi.js";import{e as l}from"./station-api-BdpNq-2P.js";import{c as r,m as s}from"./contact-C_4KOgai.js";const{Mixin:d}=Shopware,{mailtoHref:h,telHref:u}=r;function m(t,i,n){return typeof s=="function"?s({to:t,subject:i,body:n}):{href:h({to:t,subject:i,body:n}),clipboard:null}}const b={template:`
<span class="lo-contact-buttons" :class="{ 'is--compact': compact }" @click.stop>
    <template v-if="!compact">
        <!-- ab Vorlage 4.3 (DESIGN.md 7.25): Menü der Bausteine und Zwischenablage in ldd-contact -->
        <ldd-contact
            :email="contact?.email || null"
            :phone="contact?.phone || null"
            :name="contact?.name || ''"
            :subject="contact?.subject || ''"
            :templates="templates"
            @contact="onContact"
        />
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
</span>`,inject:["acl"],mixins:[d.getByName("notification")],emits:["logged"],props:{orderId:{type:String,default:null},lineItemId:{type:String,default:null},compact:{type:Boolean,default:!1},context:{type:String,default:"order"},contextId:{type:String,default:null}},data(){return{contact:null,loaded:!1,busy:!1,pending:null}},computed:{isOrder(){return!this.context||this.context==="order"||!this.contextId},templates(){var t;return((t=this.contact)==null?void 0:t.templates)||[]},mailTitle(){var t,i;return this.loaded&&!((t=this.contact)!=null&&t.email)?this.$tc("ld-ordo-insight.contact.noEmail"):(i=this.contact)!=null&&i.email?this.$tc("ld-ordo-insight.contact.mailTo",0,{email:this.contact.email}):this.$tc("ld-ordo-insight.contact.mailHelp")},callTitle(){var t,i;return this.loaded&&!((t=this.contact)!=null&&t.phone)?this.$tc("ld-ordo-insight.contact.noPhone"):(i=this.contact)!=null&&i.phone?this.$tc("ld-ordo-insight.contact.callTo",0,{phone:this.contact.phone}):this.$tc("ld-ordo-insight.contact.callHelp")}},watch:{orderId(){this.reset()},lineItemId(){this.reset()},contextId(){this.reset()}},created(){this.compact||this.load().catch(()=>null)},methods:{reset(){this.contact=null,this.loaded=!1,this.pending=null,this.compact||this.load().catch(()=>null)},load(){if(!this.pending){const t=this.isOrder?o.contact(this.orderId,this.lineItemId):o.contactFor(this.context,this.contextId);this.pending=t.then(i=>(this.contact=i,this.loaded=!0,i)).catch(i=>{throw this.pending=null,this.createNotificationError({message:l(i,this.$tc("ld-ordo-insight.contact.loadError"))}),i})}return this.pending},async mail(t){var i;if(!this.busy){this.busy=!0;try{const n=await this.load(),c=m(n.email,(t==null?void 0:t.subject)||n.subject,(t==null?void 0:t.body)||""),e=c.href;if(e&&c.clipboard&&(await Promise.resolve((i=navigator.clipboard)==null?void 0:i.writeText(c.clipboard)).catch(()=>null),this.createNotificationInfo({message:this.$tc("ld-ordo-insight.contact.clipboard")})),!e){this.createNotificationWarning({message:this.$tc("ld-ordo-insight.contact.noEmail")});return}a(e),this.log("mail",(t==null?void 0:t.key)||null)}catch{}finally{this.busy=!1}}},async call(){if(!this.busy){this.busy=!0;try{const t=await this.load(),i=u(t.phone);if(!i){this.createNotificationWarning({message:this.$tc("ld-ordo-insight.contact.noPhone")});return}a(i),this.log("call",null)}catch{}finally{this.busy=!1}}},onContact({kind:t,template:i}){this.log(t==="mail"?"mail":"call",i||null)},log(t,i){if(!this.acl.can("ld_ordo_event:create"))return;(this.isOrder?o.contactLog(this.orderId,{channel:t,lineItemId:this.lineItemId,template:i}):o.contactLogFor({context:this.context,id:this.contextId,channel:t,template:i})).then(()=>{this.$emit("logged",{channel:t,template:i})}).catch(()=>null)}}};export{b as default,m as mailPlan};
