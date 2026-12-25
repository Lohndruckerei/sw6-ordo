const o={template:`
<section class="ldd-work-list" :class="lddDesignClass" :aria-busy="loading ? 'true' : 'false'">
    <div v-if="selectable && items.length" class="ldd-work-list__bar" :class="{ 'is--active': selected.length > 0 }">
        <label class="ldd-work-list__all">
            <input type="checkbox" :checked="allSelected" :indeterminate.prop="someSelected" @change="toggleAll($event.target.checked)" />
            <span>{{ $tc('ldd-design.workList.selectAll') }}</span>
        </label>
        <template v-if="selected.length">
            <span class="ldd-work-list__count">{{ $tc('ldd-design.workList.selected', selected.length, { count: selected.length }) }}</span>
            <button type="button" class="ldd-work-list__clear" @click="$emit('update:selected', [])">{{ $tc('ldd-design.workList.clear') }}</button>
            <span class="ldd-work-list__spacer"></span>
            <mt-button v-if="bulk.text" size="small" variant="primary" class="ldd-work-list__next" :disabled="loading" @click="$emit('next-all', selected)">
                <mt-icon :name="bulk.final ? 'regular-checkmark' : 'regular-long-arrow-right'" size="12px" />
                {{ bulk.text }}
            </mt-button>
            <span v-else-if="bulk.hint" class="ldd-work-list__hint" role="status">{{ bulk.hint }}</span>
            <ldd-move v-if="move" v-bind="{ positionIds: selected, ...move }" :disabled="loading || !!move.disabled" @moved="$emit('moved', $event)" />
            <slot name="bulk" />
        </template>
    </div>

    <ul v-if="items.length" class="ldd-work-list__items" @keydown.down.prevent="focusStep(1)" @keydown.up.prevent="focusStep(-1)" @keydown.space.self.prevent>
        <li v-for="item in items" :key="item[itemKey]" class="ldd-work-list__item">
            <slot name="card" :item="item" :selected="isSelected(item)" :toggle="(on) => toggle(item, on)" />
        </li>
    </ul>
    <div v-else-if="!loading" class="ldd-work-list__empty">
        <slot name="empty"><mt-empty-state :title="$tc('ldd-design.workList.emptyTitle')" :description="$tc('ldd-design.workList.emptyText')" icon="regular-checkmark-circle" /></slot>
    </div>

    <footer v-if="total > items.length || pages > 1" class="ldd-work-list__pager">
        <span class="ldd-work-list__shown">{{ $tc('ldd-design.workList.shown', 0, { shown: items.length, total }) }}</span>
        <mt-button v-if="total > items.length" size="small" variant="secondary" :disabled="loading" @click="$emit('more')">{{ $tc('ldd-design.workList.more') }}</mt-button>
        <span v-if="pages > 1" class="ldd-work-list__pages">
            <mt-button size="small" variant="secondary" :disabled="loading || page <= 1" @click="$emit('page', page - 1)">{{ $tc('ldd-design.workList.prev') }}</mt-button>
            <span>{{ page }} / {{ pages }}</span>
            <mt-button size="small" variant="secondary" :disabled="loading || page >= pages" @click="$emit('page', page + 1)">{{ $tc('ldd-design.workList.next') }}</mt-button>
        </span>
    </footer>
</section>`,mixins:[Shopware.Mixin.getByName("ldd-design")],emits:["update:selected","next-all","page","more","moved"],props:{items:{type:Array,default:()=>[]},itemKey:{type:String,default:"id"},selectable:{type:Boolean,default:!1},selected:{type:Array,default:()=>[]},total:{type:Number,default:0},page:{type:Number,default:1},limit:{type:Number,default:25},loading:{type:Boolean,default:!1},nextLabel:{type:String,default:""},nextStepOf:{type:Function,default:null},move:{type:Object,default:null},selectionKeys:{type:Function,default:null}},computed:{pages(){return this.limit>0?Math.ceil(this.total/this.limit):1},bulk(){const e=this.selected.length,s=t=>this.$tc("ldd-design.workList.nextAll",0,{station:t,count:e});if(!this.nextStepOf)return{text:this.nextLabel?s(this.nextLabel):""};const l=new Map(this.items.flatMap(t=>this.keysOf(t).map(a=>[a,t]))),i=this.selected.map(t=>l.has(t)?this.nextStepOf(l.get(t),t):null);if(!i.some(t=>t==null?void 0:t.next))return{};if(i.some(t=>!(t!=null&&t.next)))return{hint:this.$tc("ldd-design.workList.bulkMissing")};const{label:n,final:d}=i[0].next;return i.some(t=>t.next.label!==n||!!t.next.final!=!!d)?{hint:this.$tc("ldd-design.workList.bulkDiffers")}:i.some(t=>t.reasonRequired)?{hint:this.$tc("ldd-design.workList.bulkReason")}:d?{final:!0,text:this.$tc("ldd-design.workList.finishAll",0,{count:e})}:{text:s(n)}},keys(){return this.items.flatMap(e=>this.keysOf(e))},allSelected(){return this.keys.length>0&&this.keys.every(e=>this.selected.includes(e))},someSelected(){return!this.allSelected&&this.keys.some(e=>this.selected.includes(e))}},methods:{keysOf(e){return this.selectionKeys?this.selectionKeys(e):[e[this.itemKey]]},isSelected(e){const s=this.keysOf(e);return s.length>0&&s.every(l=>this.selected.includes(l))},toggle(e,s){const l=this.keysOf(e),i=this.selected.filter(n=>!l.includes(n));this.$emit("update:selected",s?[...i,...l]:i)},select(e,s=!0){const l=this.selected.filter(i=>i!==e);this.$emit("update:selected",s?[...l,e]:l)},toggleAll(e){const s=this.selected.filter(l=>!this.keys.includes(l));this.$emit("update:selected",e?[...s,...this.keys]:s)},focusStep(e){var i;const s=Array.from(this.$el.querySelectorAll(".ldd-work-card.is--clickable, .ldd-work-card[tabindex]")),l=s.indexOf(document.activeElement);(i=s[Math.min(s.length-1,Math.max(0,l+e))])==null||i.focus()}}};export{o as default};
