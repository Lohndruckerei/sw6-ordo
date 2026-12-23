import{g as t}from"./global-search-BO1IrGkg.js";import"./ld-ordo-DyJBriPw.js";const s={template:`
<div v-if="show" class="lo-search-all">
    <mt-button variant="secondary" size="small" @click="go">
        <mt-icon name="regular-search" size="14px" />
        {{ $tc('ld-ordo.searchHits.searchAll', 0, { term: term.trim() }) }}
    </mt-button>
</div>`,props:{term:{type:String,required:!1,default:""}},computed:{show(){return String(this.term||"").trim().length>=2}},methods:{go(){this.$router.push(t(this.term)).catch(()=>{})}}};export{s as default};
