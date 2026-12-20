const i={template:`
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
            <slot name="bulk" />
            <mt-button v-if="nextLabel" size="small" variant="primary" :disabled="loading" @click="$emit('next-all', selected)">
                <mt-icon name="regular-long-arrow-right" size="12px" />
                {{ $tc('ldd-design.workList.nextAll', 0, { station: nextLabel, count: selected.length }) }}
            </mt-button>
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
</section>`,mixins:[Shopware.Mixin.getByName("ldd-design")],emits:["update:selected","next-all","page","more"],props:{items:{type:Array,default:()=>[]},itemKey:{type:String,default:"id"},selectable:{type:Boolean,default:!1},selected:{type:Array,default:()=>[]},total:{type:Number,default:0},page:{type:Number,default:1},limit:{type:Number,default:25},loading:{type:Boolean,default:!1},nextLabel:{type:String,default:""}},computed:{pages(){return this.limit>0?Math.ceil(this.total/this.limit):1},keys(){return this.items.map(e=>e[this.itemKey])},allSelected(){return this.keys.length>0&&this.keys.every(e=>this.selected.includes(e))},someSelected(){return!this.allSelected&&this.keys.some(e=>this.selected.includes(e))}},methods:{isSelected(e){return this.selected.includes(e[this.itemKey])},toggle(e,t){this.select(e[this.itemKey],t)},select(e,t=!0){const l=this.selected.filter(s=>s!==e);this.$emit("update:selected",t?[...l,e]:l)},toggleAll(e){const t=this.selected.filter(l=>!this.keys.includes(l));this.$emit("update:selected",e?[...t,...this.keys]:t)},focusStep(e){var s;const t=Array.from(this.$el.querySelectorAll(".ldd-work-card.is--clickable, .ldd-work-card[tabindex]")),l=t.indexOf(document.activeElement);(s=t[Math.min(t.length-1,Math.max(0,l+e))])==null||s.focus()}}};export{i as default};
