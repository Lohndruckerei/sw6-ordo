import{g as i}from"./ld-ordo-DrACa258.js";/* empty css                       */const o={order:"regular-shopping-bag",position:"regular-shopping-bag",opus:"regular-barcode",tracking:"regular-truck",supplier:"regular-handshake",customer:"regular-user"},h={template:`
<div class="lo-search-hits" role="dialog" :aria-label="$tc('ld-ordo.searchHits.title', hits.length, { count: hits.length, term })" @keydown.esc.stop="$emit('close')">
    <div class="lo-search-hits__head">
        <strong>{{ $tc('ld-ordo.searchHits.title', hits.length, { count: hits.length, term }) }}</strong>
        <span v-if="more" class="ldd-muted">{{ $tc('ld-ordo.searchHits.more') }}</span>
        <button type="button" class="lo-search-hits__close" :aria-label="$tc('ld-ordo.searchHits.close')" @click="$emit('close')">
            <mt-icon name="regular-times-s" size="12px" />
        </button>
    </div>
    <ul class="lo-search-hits__list">
        <li v-for="(hit, index) in hits" :key="hit.ordoOrderId">
            <button :ref="index === 0 ? 'first' : null" type="button" class="lo-search-hits__hit" @click="$emit('open', hit)">
                <mt-icon class="lo-search-hits__icon" :name="icon(hit)" size="14px" />
                <span class="lo-search-hits__main">
                    <b>{{ hit.orderNumber }}</b>
                    <span v-if="hit.customer"> · {{ hit.customer }}</span>
                </span>
                <span class="lo-search-hits__meta ldd-muted">
                    {{ matchLabel(hit) }}<template v-if="hit.orderDate"> · {{ formatDate(hit.orderDate) }}</template>
                </span>
            </button>
        </li>
    </ul>
    <div v-if="listable" class="lo-search-hits__foot">
        <a href="#" @click.prevent="$emit('list')">{{ $tc('ld-ordo.searchHits.showList') }}</a>
    </div>
</div>`,props:{hits:{type:Array,required:!0},term:{type:String,required:!1,default:""},listable:{type:Boolean,required:!1,default:!1},more:{type:Boolean,required:!1,default:!1}},emits:["open","list","close"],mounted(){this.$nextTick(()=>{var t,e,r,s,a;return((r=(e=(t=this.$refs.first)==null?void 0:t[0])==null?void 0:e.focus)==null?void 0:r.call(e))??((a=(s=this.$refs.first)==null?void 0:s.focus)==null?void 0:a.call(s))})},methods:{icon(t){return o[t.match]||"regular-search"},matchLabel(t){const e=this.$tc(`ld-ordo.searchHits.match.${t.match||"order"}`);return t.matchText&&t.matchText!==t.orderNumber?`${e}: ${t.matchText}`:e},formatDate(t){return i(t)}}};export{h as default};
