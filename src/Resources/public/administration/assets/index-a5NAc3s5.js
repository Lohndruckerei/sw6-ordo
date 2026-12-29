import{x as a,y as i,z as o}from"./ld-ordo-Dr5lztpI.js";import{n,c as l}from"./scan-BIlm7BLf.js";const d={template:`
<form class="lo-search" role="search" :aria-label="$tc('ld-ordo.workspace.search.label')" @submit.prevent="search">
    <mt-text-field
        v-model="term"
        class="lo-search__field"
        :aria-label="$tc('ld-ordo.workspace.search.label')"
        :help-text="$tc('ld-ordo.workspace.search.help')"
        :placeholder="$tc('ld-ordo.workspace.search.placeholder')"
        size="small"
    />
    <mt-button
        variant="secondary"
        size="small"
        type="submit"
        :aria-label="$tc('ld-ordo.workspace.search.button')"
        :disabled="term.trim().length < 2 || isSearching"
        :is-loading="isSearching"
    >
        <mt-icon name="regular-search" size="14px" />
        <span class="lo-search__label">{{ $tc('ld-ordo.workspace.search.button') }}</span>
    </mt-button>
    <lo-search-hits v-if="hits" :hits="hits.list" :term="hits.term" :more="hits.more" @open="open" @close="hits = null" />
</form>`,inject:["acl"],mixins:[Shopware.Mixin.getByName("notification")],data(){return{term:"",isSearching:!1,hits:null,scanReader:null}},computed:{httpClient(){return Shopware.Application.getContainer("init").httpClient}},mounted(){this.scanReader=l({onScan:e=>{this.term=e,this.search()}}),document.addEventListener("keydown",this.onKeydown,!0)},beforeUnmount(){document.removeEventListener("keydown",this.onKeydown,!0)},methods:{onKeydown(e){var r,t;if(document.querySelector(".sw-modal, .mt-modal")){(r=this.scanReader)==null||r.reset();return}(t=this.scanReader)!=null&&t.handle(e)&&(e.preventDefault(),e.stopPropagation())},async search(){var r;const e=n(this.term);if(this.term=e,!(e.length<2||this.isSearching)){this.isSearching=!0,this.hits=null;try{const{data:t}=await this.httpClient.get("/_action/ld-ordo/search",{headers:i(),params:{term:e}}),s=Array.isArray(t==null?void 0:t.hits)?t.hits:[];if(!s.length){this.createNotificationInfo({message:this.$tc("ld-ordo.search.none",0,{term:e})});return}if(s.length===1){this.open(s[0]);return}this.hits={term:e,list:s,more:(((r=t==null?void 0:t.ordoOrderIds)==null?void 0:r.length)||0)>s.length}}catch(t){o(t,this.$tc("ld-ordo.search.error"))}finally{this.isSearching=!1}}},open(e){this.hits=null,this.term="";const r=Object.keys(a).find(t=>this.acl.can(a[t].privilege))||"service";this.$router.push({name:"ld.ordo.workspaceOrder",params:{area:r,id:e.ordoOrderId},query:e.positionId?{position:e.positionId}:{}}).catch(()=>{})}}};export{d as default};
