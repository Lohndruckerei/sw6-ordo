import{s as c,e as m,b as p,A as n,O as l,F as u,B as h}from"./ld-ordo-BS8QIBsb.js";import{c as y}from"./scan-BIlm7BLf.js";const{Mixin:d}=Shopware,{Criteria:i}=Shopware.Data,w={template:`
<sw-page class="lo-order-list" :class="lddDesignClass">
    <template #search-bar>
        <sw-search-bar initial-search-type="ld_ordo_order" :placeholder="$tc('ld-ordo.search.placeholder')" :initial-search="term" @search="onSearchTerm" />
    </template>
    <template #smart-bar-header>
        <h2>{{ $tc('ld-ordo.list.title') }} <span v-if="total !== null" class="ldd-muted">({{ total }})</span></h2>
    </template>
    <template #smart-bar-actions>
        <ldd-design-switch />
        <mt-button variant="secondary" :title="$tc('ld-ordo.complaint.list.openHelp')" @click="$router.push({ name: 'ld.ordo.complaints' })">
            {{ $tc('ld-ordo.complaint.list.title') }}
        </mt-button>
        <mt-button variant="primary" :title="$tc('ld-ordo.workspace.openWindowHelp')" @click="openWorkspace">
            <mt-icon name="regular-external-link" size="14px" />
            {{ $tc('ld-ordo.workspace.openWindow') }}
        </mt-button>
    </template>
    <template #content>
        <div class="ldd-content">
            <ldd-info-card name="list" :title="$tc('ld-ordo.list.info.title')">{{ $tc('ld-ordo.list.info.text') }}</ldd-info-card>

            <mt-banner v-if="entry" variant="info" class="lo-order-list__entry">
                {{ $tc('ld-ordo.list.entry.active') }}
                <router-link :to="{ name: 'ld.ordo.list' }">{{ $tc('ld-ordo.list.entry.clear') }}</router-link>
            </mt-banner>

            <div v-if="!entry" class="ldd-filters" role="group">
                <button
                    v-for="item in filterItems"
                    :key="item.name"
                    type="button"
                    class="ldd-filter"
                    :class="{ 'is--active': filter === item.name }"
                    :aria-pressed="filter === item.name ? 'true' : 'false'"
                    :title="item.help"
                    @click="setFilter(item.name)"
                >
                    {{ item.label }}
                    <b v-if="counts[item.name] !== undefined">{{ counts[item.name] }}</b>
                </button>
            </div>

            <sw-entity-listing
                v-if="items && items.length"
                :items="items"
                :repository="repository"
                :columns="columns"
                :is-loading="isLoading"
                :show-selection="false"
                :allow-inline-edit="false"
                :allow-column-edit="false"
                :full-page="false"
                detail-route="ld.ordo.detail"
                @page-change="onPageChange"
            >
                <template #column-order.orderNumber="{ item }">
                    <router-link :to="{ name: 'ld.ordo.detail', params: { id: item.id } }">{{ item.order?.orderNumber }}</router-link>
                </template>
                <template #column-order.orderDateTime="{ item }">{{ formatDate(item.order?.orderDateTime) }}</template>
                <template #column-customer="{ item }">
                    {{ customerName(item) }}
                    <!-- ab 1.25 (5.16.3, E17) -->
                    <lo-contact-buttons v-if="hasContactButtons && item.orderId" compact :order-id="item.orderId" />
                </template>
                <template #column-positions="{ item }">
                    <span class="lo-order-list__states">
                        <ldd-status v-for="group in stateGroups(item)" :key="group.key" :state="group.kind" :label="group.count + ' × ' + group.label" />
                    </span>
                </template>
                <template #column-order.amountNet="{ item }">
                    <span class="lo-num">{{ currency(item.order?.amountNet) }}</span>
                </template>
                <template #actions="{ item }">
                    <sw-context-menu-item @click="$router.push({ name: 'ld.ordo.detail', params: { id: item.id } })">
                        {{ $tc('ld-ordo.list.open') }}
                    </sw-context-menu-item>
                </template>
            </sw-entity-listing>

            <sw-empty-state
                v-else-if="!isLoading && entry"
                :title="$tc('ld-ordo.list.entry.emptyTitle')"
                :subline="$tc('ld-ordo.list.entry.emptySubline')"
                icon="regular-search"
                :absolute="false"
            >
                <template #actions>
                    <mt-button variant="secondary" @click="$router.push({ name: 'ld.ordo.list' })">
                        {{ $tc('ld-ordo.list.entry.toList') }}
                    </mt-button>
                </template>
            </sw-empty-state>

            <sw-empty-state
                v-else-if="!isLoading"
                :title="$tc('ld-ordo.list.emptyTitle')"
                :subline="$tc('ld-ordo.list.emptySubline')"
                icon="regular-clipboard"
                :absolute="false"
            />
        </div>
    </template>
</sw-page>`,inject:["repositoryFactory","acl"],mixins:[d.getByName("ldd-design"),d.getByName("listing")],metaInfo(){return{title:this.$createTitle()}},data(){var r;const t=((r=this.$route)==null?void 0:r.query)||{},e=!!t.term||!!t.order;return{items:null,total:null,isLoading:!0,filter:e?"all":"action",counts:{},sortBy:"createdAt",sortDirection:"DESC",openSingle:e,searchPositionIds:[]}},computed:{repository(){return this.repositoryFactory.create("ld_ordo_order")},entry(){var o;const t=((o=this.$route)==null?void 0:o.query)||{},e=s=>/^[0-9a-f]{32}$/i.test(String(s||""))?String(s).toLowerCase():null,r=e(t.order);return r?{order:r,lineItem:e(t.lineItem)}:null},filterItems(){return["action","open","finished","all"].map(t=>({name:t,label:this.$tc(`ld-ordo.list.filter.${t}`),help:this.$tc(`ld-ordo.list.filter.${t}Help`)}))},hasContactButtons(){return Shopware.Component.getComponentRegistry().has("lo-contact-buttons")&&Shopware.Service("acl").can("order:read")},columns(){return[{property:"order.orderNumber",label:this.$tc("ld-ordo.list.columnNumber"),primary:!0,allowResize:!0},{property:"order.orderDateTime",label:this.$tc("ld-ordo.list.columnDate"),allowResize:!0},{property:"customer",label:this.$tc("ld-ordo.list.columnCustomer"),sortable:!1,allowResize:!0},{property:"positions",label:this.$tc("ld-ordo.list.columnPositions"),sortable:!1,allowResize:!0},{property:"order.amountNet",label:this.$tc("ld-ordo.list.columnAmount"),align:"right",allowResize:!0}]}},mounted(){this.scanReader=y({onScan:t=>this.onSearchTerm(t)}),document.addEventListener("keydown",this.onScanKeydown,!0)},beforeUnmount(){document.removeEventListener("keydown",this.onScanKeydown,!0)},methods:{onScanKeydown(t){var e,r;if(document.querySelector(".sw-modal, .mt-modal")){(e=this.scanReader)==null||e.reset();return}(r=this.scanReader)!=null&&r.handle(t)&&(t.preventDefault(),t.stopPropagation())},stateFilter(t){const e={action:h,open:l,finished:u}[t];return e?[i.equalsAny("positions.stateMachineState.technicalName",e)]:[]},baseCriteria(t){const e=new i(this.page,this.limit);return this.stateFilter(t).forEach(r=>e.addFilter(r)),t==="finished"&&e.addFilter(i.not("AND",[i.equalsAny("positions.stateMachineState.technicalName",l)])),e},async getList(){if(this.isLoading=!0,this.isWorkspaceOnly()&&!this.entry&&!this.term){this.$router.replace({name:"ld.ordo.workspace"});return}const t=this.entry,e=this.baseCriteria(t?"all":this.filter);this.searchPositionIds=[],t?(e.addFilter(i.equals("orderId",t.order)),t.lineItem&&e.addFilter(i.equals("positions.orderLineItemId",t.lineItem))):await this.applySearch(e),e.addAssociation("order.orderCustomer"),e.getAssociation("positions").addAssociation("stateMachineState"),e.addSorting(i.sort("order.orderDateTime","DESC"));const r=this.openSingle;this.openSingle=!1;try{const o=await this.repository.search(e);if(r&&o.total===1&&this.openFile(o.first()))return;if(this.isWorkspaceOnly()){this.$router.replace({name:"ld.ordo.workspace"});return}this.items=o,this.total=o.total}finally{this.isLoading=!1}this.loadCounts()},openFile(t){if(!(t!=null&&t.id))return!1;const e=this.focusPosition(t),r=e?{position:e}:{};return this.isWorkspaceOnly()?(this.$router.replace({name:"ld.ordo.workspaceOrder",params:{area:this.workspaceArea(),id:t.id},query:r}),!0):(this.$router.replace({name:"ld.ordo.detail",params:{id:t.id},query:r}),!0)},focusPosition(t){if(this.entry){const r=this.entry.lineItem?(t.positions||[]).find(o=>o.orderLineItemId===this.entry.lineItem):null;return(r==null?void 0:r.id)||null}const e=(t.positions||[]).filter(r=>this.searchPositionIds.includes(r.id));return e.length===1?e[0].id:null},isWorkspaceOnly(){var t,e;return!!((e=(t=window.ldAdminWorkspaces)==null?void 0:t.isWorkspaceOnly)!=null&&e.call(t))},workspaceArea(){return Object.keys(n).find(t=>this.acl.can(n[t].privilege))||"service"},onSearchTerm(t){this.openSingle=!!(t||"").trim(),this.openSingle&&(this.filter="all"),this.onSearch(t)},async applySearch(t){var r;const e=(this.term||"").trim();if(e.length<2){t.setTerm(this.term);return}try{const o=Shopware.Application.getContainer("init").httpClient,s={Authorization:`Bearer ${Shopware.Service("loginService").getToken()}`},{data:a}=await o.get("/_action/ld-ordo/search",{headers:s,params:{term:e}});if((r=a==null?void 0:a.ordoOrderIds)!=null&&r.length){t.addFilter(i.equalsAny("id",a.ordoOrderIds)),this.searchPositionIds=a.positionIds||[];return}}catch{}t.setTerm(this.term)},async loadCounts(){const t={};await Promise.all(this.filterItems.map(async({name:e})=>{const r=this.baseCriteria(e);r.setLimit(1),r.setTotalCountMode(1),t[e]=(await this.repository.searchIds(r)).total})),this.counts=t},openWorkspace(){p("ld.ordo.workspace")},setFilter(t){this.filter=t,this.page=1,this.getList()},stateGroups(t){const e={};return(t.positions||[]).forEach(r=>{var s;const o=r.stateMachineState;o&&(e[s=o.technicalName]??(e[s]={key:o.technicalName,label:c(this,o),count:0}),e[o.technicalName].count+=1)}),Object.values(e).map(r=>({...r,kind:m(r.key)}))},customerName(t){var r;const e=(r=t.order)==null?void 0:r.orderCustomer;return e?e.company||`${e.firstName||""} ${e.lastName||""}`.trim():"–"},formatDate(t){return t?Shopware.Utils.format.date(t):"–"},currency(t){return t==null?"–":Shopware.Utils.format.currency(t,"EUR")}}};export{w as default};
