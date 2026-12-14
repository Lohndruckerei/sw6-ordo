import{n,f as s,m as c,t as o}from"./contact-C_4KOgai.js";const d={template:`
<span class="ldd-contact" :class="[lddDesignClass, { 'is--compact': compact }]">
    <span v-if="show !== 'call'" class="ldd-contact__mail">
        <a
            class="ldd-contact__button"
            :class="{ 'is--disabled': !mailHref }"
            :href="hasTemplates ? undefined : (mailHref || undefined)"
            :role="hasTemplates ? 'button' : null"
            :aria-haspopup="hasTemplates ? 'menu' : null"
            :aria-expanded="hasTemplates ? (menuOpen ? 'true' : 'false') : null"
            :aria-disabled="mailHref ? null : 'true'"
            :aria-label="mailLabel"
            v-tooltip="mailTooltip"
            @click="onMailClick($event)"
        >
            <mt-icon name="regular-envelope" size="14px" />
            <span v-if="!compact" class="ldd-contact__text">{{ $tc('ldd-design.contact.mail') }}</span>
            <mt-icon v-if="hasTemplates && mailHref" name="regular-chevron-down-xs" size="10px" />
        </a>
        <div v-if="menuOpen" class="ldd-contact__menu" role="menu">
            <button type="button" role="menuitem" class="ldd-contact__menu-item" @click="send(null)">{{ $tc('ldd-design.contact.withoutText') }}</button>
            <button
                v-for="template in templates"
                :key="template.key"
                type="button"
                role="menuitem"
                class="ldd-contact__menu-item"
                @click="send(template)"
            >{{ template.label }}</button>
        </div>
    </span>
    <a
        v-if="show !== 'mail'"
        class="ldd-contact__button"
        :class="{ 'is--disabled': !callHref }"
        :href="callHref || undefined"
        :aria-disabled="callHref ? null : 'true'"
        :aria-label="callLabel"
        v-tooltip="callTooltip"
        @click="onClick($event, 'call', callHref)"
    >
        <mt-icon name="regular-phone" size="14px" />
        <span v-if="!compact" class="ldd-contact__text">{{ $tc('ldd-design.contact.call') }}</span>
    </a>
</span>`,mixins:[Shopware.Mixin.getByName("ldd-design")],emits:["contact"],props:{email:{type:[String,Array],default:null},phone:{type:String,default:null},name:{type:String,default:""},subject:{type:String,default:""},body:{type:String,default:""},cc:{type:[String,Array],default:null},templates:{type:Array,default:()=>[]},country:{type:String,default:"49"},compact:{type:Boolean,default:!1},show:{type:String,default:"both",validator:t=>["both","mail","call"].includes(t)}},data(){return{menuOpen:!1}},computed:{hasTemplates(){return this.templates.length>0},values(){return{name:this.name,subject:this.subject}},plan(){return this.planFor(null)},mailHref(){return this.plan.href},callHref(){return o(this.phone,this.country)},firstEmail(){return Array.isArray(this.email)?this.email[0]:String(this.email||"").split(/[;,]/)[0].trim()},mailLabel(){return this.mailHref?this.$t("ldd-design.contact.mailTo",{to:this.name||this.firstEmail}):this.$tc("ldd-design.contact.noMail")},callLabel(){return this.callHref?this.$t("ldd-design.contact.callTo",{to:this.name||this.phone,number:n(this.phone,this.country)}):this.$tc("ldd-design.contact.noPhone")},mailTooltip(){return{message:this.mailHref?`${this.mailLabel} (${this.firstEmail})`:this.mailLabel}},callTooltip(){return{message:this.callHref?`${this.callLabel} (${this.phone})`:this.callLabel}}},created(){document.addEventListener("click",this.onDocumentClick),document.addEventListener("keydown",this.onKeydown)},beforeUnmount(){document.removeEventListener("click",this.onDocumentClick),document.removeEventListener("keydown",this.onKeydown)},methods:{planFor(t){const e=s(t&&t.subject?t.subject:this.subject,this.values),a=t?t.body:s(this.body,this.values);return c({to:this.email,cc:this.cc,subject:e,body:a})},onMailClick(t){if(t.preventDefault(),!!this.mailHref){if(this.hasTemplates){this.menuOpen=!this.menuOpen;return}this.send(null)}},send(t){var a,l,i;this.menuOpen=!1;const e=this.planFor(t);e.href&&(e.clipboard&&(Promise.resolve((a=navigator.clipboard)==null?void 0:a.writeText(e.clipboard)).catch(()=>null),(i=(l=Shopware.Store.get("notification"))==null?void 0:l.createNotification)==null||i.call(l,{variant:"info",message:this.$tc("ldd-design.contact.clipboard")})),this.$emit("contact",{kind:"mail",to:this.firstEmail,template:t?t.key:null}),window.location.href=e.href)},onDocumentClick(t){var e,a;this.menuOpen&&!((a=(e=t.target)==null?void 0:e.closest)!=null&&a.call(e,".ldd-contact__mail"))&&(this.menuOpen=!1)},onKeydown(t){t.key==="Escape"&&(this.menuOpen=!1)},onClick(t,e,a){if(!a){t.preventDefault();return}this.$emit("contact",{kind:e,to:e==="mail"?this.firstEmail:n(this.phone,this.country)})}}};export{d as default};
