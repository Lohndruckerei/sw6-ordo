import{n as a,t as s,m as n,f as e}from"./contact-DKwU6TIE.js";const r={template:`
<span class="ldd-contact" :class="[lddDesignClass, { 'is--compact': compact }]">
    <a
        v-if="show !== 'call'"
        class="ldd-contact__button"
        :class="{ 'is--disabled': !mailHref }"
        :href="mailHref || undefined"
        :aria-disabled="mailHref ? null : 'true'"
        :aria-label="mailLabel"
        v-tooltip="mailTooltip"
        @click="onClick($event, 'mail', mailHref)"
    >
        <mt-icon name="regular-envelope" size="14px" />
        <span v-if="!compact" class="ldd-contact__text">{{ $tc('ldd-design.contact.mail') }}</span>
    </a>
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
</span>`,mixins:[Shopware.Mixin.getByName("ldd-design")],emits:["contact"],props:{email:{type:[String,Array],default:null},phone:{type:String,default:null},name:{type:String,default:""},subject:{type:String,default:""},body:{type:String,default:""},cc:{type:[String,Array],default:null},country:{type:String,default:"49"},compact:{type:Boolean,default:!1},show:{type:String,default:"both",validator:t=>["both","mail","call"].includes(t)}},computed:{values(){return{name:this.name,subject:this.subject}},mailHref(){return n({to:this.email,cc:this.cc,subject:e(this.subject,this.values),body:e(this.body,this.values)})},callHref(){return s(this.phone,this.country)},firstEmail(){return Array.isArray(this.email)?this.email[0]:String(this.email||"").split(/[;,]/)[0].trim()},mailLabel(){return this.mailHref?this.$t("ldd-design.contact.mailTo",{to:this.name||this.firstEmail}):this.$tc("ldd-design.contact.noMail")},callLabel(){return this.callHref?this.$t("ldd-design.contact.callTo",{to:this.name||this.phone,number:a(this.phone,this.country)}):this.$tc("ldd-design.contact.noPhone")},mailTooltip(){return{message:this.mailHref?`${this.mailLabel} (${this.firstEmail})`:this.mailLabel}},callTooltip(){return{message:this.callHref?`${this.callLabel} (${this.phone})`:this.callLabel}}},methods:{onClick(t,l,i){if(!i){t.preventDefault();return}this.$emit("contact",{kind:l,to:l==="mail"?this.firstEmail:a(this.phone,this.country)})}}};export{r as default};
