import{a0 as n,a1 as m,a2 as r,a3 as d}from"./ld-ordo-BFwqRC59.js";const{Mixin:a}=Shopware,{Criteria:l}=Shopware.Data,s={open:{states:["submitted","supplier_notified","supplier_decided","in_review","waiting_for_customer","decided","executing"]},review:{states:["submitted","supplier_decided","in_review"]},supplier:{states:["supplier_notified"]},customer:{states:["waiting_for_customer"]},executing:{states:["decided","executing"]},late:{late:!0},resolved:{states:["resolved"]},all:{}},p={template:`
<sw-page class="lo-complaint-list" :class="lddDesignClass">
    <template #search-bar>
        <sw-search-bar initial-search-type="ld_ordo_complaint" :placeholder="$tc('ld-ordo.complaint.list.search')" :initial-search="term" @search="onSearch" />
    </template>
    <template #smart-bar-header>
        <h2>{{ $tc('ld-ordo.complaint.list.title') }} <span v-if="total !== null" class="ldd-muted">({{ total }})</span></h2>
    </template>
    <template #smart-bar-actions>
        <mt-button variant="secondary" @click="$router.push({ name: 'ld.ordo.list' })">
            {{ $tc('ld-ordo.complaint.list.toOrders') }}
        </mt-button>
    </template>
    <template #content>
        <div class="ldd-content">
            <ldd-info-card name="complaint-list" :title="$tc('ld-ordo.complaint.list.info.title')">{{ $tc('ld-ordo.complaint.list.info.text') }}</ldd-info-card>

            <div class="ldd-filters" role="group" :aria-label="$tc('ld-ordo.complaint.list.filterLabel')">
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
                <mt-select
                    v-model="problemType"
                    class="lo-complaint-list__problem"
                    :label="$tc('ld-ordo.complaint.fields.problemType')"
                    :help-text="$tc('ld-ordo.complaint.list.problemHelp')"
                    :options="problemOptions"
                    size="small"
                    @update:model-value="setProblem"
                />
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
                detail-route="ld.ordo.complaint"
                @page-change="onPageChange"
            >
                <template #column-number="{ item }">
                    <router-link :to="{ name: 'ld.ordo.complaint', params: { id: item.id } }">{{ item.number }}</router-link>
                    <div v-if="(item.positions?.length || 0) > 1" class="ldd-muted">{{ references(item) }}</div>
                </template>
                <template #column-ordoOrder.order.orderNumber="{ item }">
                    <router-link v-if="item.ordoOrderId" :to="{ name: 'ld.ordo.detail', params: { id: item.ordoOrderId } }">{{ item.ordoOrder?.order?.orderNumber || '–' }}</router-link>
                </template>
                <template #column-customer="{ item }">{{ customerName(item) }}</template>
                <template #column-problemType="{ item }">{{ keyLabel('problemTypes', item.problemType) }}</template>
                <template #column-state="{ item }">
                    <ldd-status :state="kind(item)" :label="keyLabel('states', item.state)" />
                </template>
                <template #column-deadlineAt="{ item }">
                    {{ item.deadlineAt ? formatDate(item.deadlineAt) : '–' }}
                    <ldd-status v-if="item.late" state="err" :label="$tc('ld-ordo.complaint.late')" />
                </template>
                <template #column-origin="{ item }">{{ keyLabel('channels', item.channel || item.origin) }}</template>
                <template #column-createdAt="{ item }">{{ formatDate(item.createdAt) }}</template>
                <template #actions="{ item }">
                    <sw-context-menu-item @click="$router.push({ name: 'ld.ordo.complaint', params: { id: item.id } })">
                        {{ $tc('ld-ordo.complaint.list.open') }}
                    </sw-context-menu-item>
                    <sw-context-menu-item v-if="item.ordoOrderId" @click="$router.push({ name: 'ld.ordo.detail', params: { id: item.ordoOrderId } })">
                        {{ $tc('ld-ordo.list.open') }}
                    </sw-context-menu-item>
                </template>
            </sw-entity-listing>

            <sw-empty-state
                v-else-if="!isLoading"
                :title="$tc('ld-ordo.complaint.list.emptyTitle')"
                :subline="$tc('ld-ordo.complaint.list.emptySubline')"
                icon="regular-exclamation-triangle"
                :absolute="false"
            >
                <template #actions>
                    <mt-button variant="secondary" @click="$router.push({ name: 'ld.ordo.list' })">{{ $tc('ld-ordo.complaint.list.toOrders') }}</mt-button>
                </template>
            </sw-empty-state>
        </div>
    </template>
</sw-page>`,inject:["repositoryFactory"],mixins:[a.getByName("ldd-design"),a.getByName("listing")],metaInfo(){return{title:this.$createTitle()}},data(){return{items:null,total:null,isLoading:!0,filter:"open",problemType:null,counts:{},sortBy:"createdAt",sortDirection:"DESC"}},computed:{repository(){return this.repositoryFactory.create("ld_ordo_complaint")},filterItems(){return Object.keys(s).map(t=>({name:t,label:this.$tc(`ld-ordo.complaint.list.filter.${t}`),help:this.$tc(`ld-ordo.complaint.list.filter.${t}Help`)}))},problemOptions(){return[{value:null,label:this.$tc("ld-ordo.complaint.list.allProblems")},...d.map(t=>({value:t,label:r(this,"problemTypes",t)}))]},columns(){return[{property:"number",label:this.$tc("ld-ordo.complaint.columns.number"),primary:!0,allowResize:!0},{property:"ordoOrder.order.orderNumber",label:this.$tc("ld-ordo.complaint.columns.order"),allowResize:!0},{property:"customer",label:this.$tc("ld-ordo.list.columnCustomer"),sortable:!1,allowResize:!0},{property:"problemType",label:this.$tc("ld-ordo.complaint.columns.problem"),allowResize:!0},{property:"state",label:this.$tc("ld-ordo.complaint.columns.state"),allowResize:!0},{property:"deadlineAt",label:this.$tc("ld-ordo.complaint.columns.deadline"),allowResize:!0},{property:"origin",label:this.$tc("ld-ordo.complaint.fields.channel"),allowResize:!0},{property:"createdAt",label:this.$tc("ld-ordo.complaint.columns.createdAt"),allowResize:!0}]}},methods:{formatDate:n,keyLabel(t,e){return r(this,t,e)},kind(t){return m(t.state,t.resolution)},references(t){return(t.positions||[]).map(e=>e.reference).sort().join(", ")},customerName(t){var i,o;const e=(o=(i=t.ordoOrder)==null?void 0:i.order)==null?void 0:o.orderCustomer;return e?e.company||`${e.firstName||""} ${e.lastName||""}`.trim():"–"},baseCriteria(t){const e=new l(this.page,this.limit),i=s[t]||{};i.states&&e.addFilter(l.equalsAny("state",i.states)),i.late&&e.addFilter(l.equals("late",!0)),this.problemType&&e.addFilter(l.equals("problemType",this.problemType));const o=(this.term||"").trim();return o&&e.addFilter(l.multi("OR",[l.contains("number",o),l.contains("positions.reference",o),l.contains("ordoOrder.order.orderNumber",o)])),e},async getList(){this.isLoading=!0;const t=this.baseCriteria(this.filter);t.addAssociation("positions"),t.addAssociation("ordoOrder.order.orderCustomer"),t.addSorting(l.sort("late","DESC")),t.addSorting(l.sort("createdAt","DESC"));try{const e=await this.repository.search(t);this.items=e,this.total=e.total}catch{this.items=[],this.total=0}finally{this.isLoading=!1}this.loadCounts()},async loadCounts(){const t={};await Promise.all(this.filterItems.map(async({name:e})=>{const i=this.baseCriteria(e);i.setPage(1),i.setLimit(1),i.setTotalCountMode(1);try{t[e]=(await this.repository.searchIds(i)).total}catch{t[e]=void 0}})),this.counts=t},setFilter(t){this.filter=t,this.page=1,this.getList()},setProblem(t){this.problemType=t,this.page=1,this.getList()}}};export{s as COMPLAINT_FILTERS,p as default};
