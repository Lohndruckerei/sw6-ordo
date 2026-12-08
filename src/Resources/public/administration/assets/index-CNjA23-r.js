import{W as n}from"./ld-ordo-DfH5329v.js";const l={template:`
<nav v-if="targets.length" class="lo-workplace-jump" :aria-label="$tc('lo-design.workplaceJump.label')">
    <a
        v-for="target in targets"
        :key="target.key"
        class="lo-workplace-jump__link"
        :href="target.href"
    >
        <mt-icon :name="target.icon" size="14px" />
        <span>{{ $t('lo-design.workplaceJump.open', { name: target.name }) }}</span>
    </a>
</nav>`,props:{orderId:{type:String,default:null},lineItemId:{type:String,default:null},orderNumber:{type:String,default:null},positionNumber:{type:[String,Number],default:null}},computed:{targets(){const t=Shopware.Module.getModuleRegistry(),r={orderId:this.orderId,lineItemId:this.lineItemId,orderNumber:this.orderNumber,positionNumber:this.positionNumber};return n.filter(e=>e.prefix!=="lo"&&t.has(e.module)).map(e=>({place:e,location:e.target(r)})).filter(({location:e})=>e).map(({place:e,location:o})=>({key:e.key,icon:e.icon,name:this.$tc(`lo-design.workplaceJump.names.${e.key}`),href:this.$router.resolve(o).href}))}}};export{l as default};
