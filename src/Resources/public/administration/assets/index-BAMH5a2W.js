const d={template:`
<div v-if="items.length || nextStep || move" class="ldd-work-card-actions">
    <ldd-next-step
        v-if="nextStep"
        v-bind="nextStep"
        truncate
        :busy="busy"
        @next="$emit('next', $event)"
        @substep="$emit('substep', $event)"
    />
    <ldd-move v-if="move" v-bind="move" :disabled="busy || !!move.disabled" @moved="$emit('moved', $event)" />
    <div v-if="items.length" class="ldd-work-card-actions__more">
        <mt-button
            size="small"
            variant="secondary"
            class="is--icon"
            aria-haspopup="menu"
            :aria-expanded="open ? 'true' : 'false'"
            :aria-label="$tc('ldd-design.stationActions.more')"
            :disabled="busy"
            v-tooltip="$tc('ldd-design.stationActions.more')"
            @click.stop="open = !open"
        >
            <mt-icon name="regular-ellipsis-h" size="12px" />
        </mt-button>
        <div v-if="open" class="ldd-work-card-actions__menu" role="menu">
            <button
                v-for="item in items"
                :key="item.key"
                type="button"
                role="menuitem"
                class="ldd-work-card-actions__item"
                :disabled="!!item.disabled"
                :title="item.tooltip || null"
                @click.stop="pick(item)"
            >{{ item.text }}</button>
        </div>
    </div>
</div>`,emits:["action","next","substep","moved"],props:{actions:{type:Array,default:()=>[]},nextStep:{type:Object,default:null},move:{type:Object,default:null},busy:{type:Boolean,default:!1}},data(){return{open:!1}},computed:{items(){var s;const o=["back","problem","followup","reroute","move","skip","hold","resume"],i=e=>{const t=o.indexOf(e.key);return t===-1?o.length:t},n=!!this.move&&(((s=Shopware.Service("acl"))==null?void 0:s.can("ld_ordo.move"))??!0);return this.actions.filter(e=>!n||!["back","move","reroute"].includes(e.key)).map((e,t)=>({item:e,position:t})).sort((e,t)=>i(e.item)-i(t.item)||e.position-t.position).map(({item:e})=>({...e,text:e.label||(o.includes(e.key)?this.$tc(`ldd-design.stationActions.${e.key}`):e.key)}))}},created(){document.addEventListener("click",this.close)},beforeUnmount(){document.removeEventListener("click",this.close)},methods:{close(){this.open=!1},pick(o){this.open=!1,this.$emit("action",o.key)}}};export{d as default};
