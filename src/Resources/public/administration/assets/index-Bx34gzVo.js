/* empty css                        */import{a1 as l,a2 as d,a3 as n}from"./ld-ordo-DrACa258.js";import{COMPLAINT_FILTERS as r}from"./index-G0YKKZkr.js";import{l as c}from"./toolbox-c40IBtle.js";import{o as m}from"./move-h1UE-2cA.js";const{Criteria:i}=Shopware.Data,p=25,s={open:"regular-inbox",review:"regular-search",supplier:"regular-truck",customer:"regular-comments",executing:"regular-cog",late:"regular-clock"},g={template:`
<ldd-workspace-frame
    class="lo-service-page lo-complaints-open"
    route="ld.ordo.workspace"
    :title="$tc('ld-ordo.workspace.title')"
    icon="regular-exclamation-triangle"
    :heading="$tc('ld-ordo-service.complaints.title')"
    :info="$tc('ld-ordo-service.complaints.info')"
>
    <template #search>
        <mt-search :model-value="term" :placeholder="$tc('ld-ordo-service.complaints.search')" size="small" @update:model-value="onSearch" />
    </template>

    <div class="lo-service-page__body">
        <ldd-view-note v-if="!canEdit" :station="$tc('ld-ordo-service.complaints.title')" :who="$tc('ld-ordo-service.complaints.who')" />
        <ldd-tabs :items="tabs" :active="filter" :aria-label="$tc('ld-ordo-service.complaints.title')" @select="select" />

        <mt-banner v-if="error" variant="critical">{{ error }}</mt-banner>
        <ldd-empty-state
            v-else-if="!loaded || (!loading && !items.length)"
            :loading="!loaded"
            :variant="filter === 'open' && !term ? 'nothing-to-do' : 'filter'"
            :filter="filterLabel"
            :text="$tc('ld-ordo-service.complaints.emptyText')"
        />
        <template v-else>
            <table class="lo-service-page__table">
                <thead>
                    <tr>
                        <th>{{ $tc('ld-ordo.complaint.columns.number') }}</th>
                        <th>{{ $tc('ld-ordo.complaint.columns.order') }}</th>
                        <th>{{ $tc('ld-ordo.complaint.columns.problem') }}</th>
                        <th>{{ $tc('ld-ordo.complaint.columns.state') }}</th>
                        <th>{{ $tc('ld-ordo.complaint.columns.deadline') }}</th>
                        <th />
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="item in items" :key="item.id" @click="openId = item.id">
                        <td>
                            <a href="#" @click.prevent.stop="openId = item.id"><b>{{ item.number }}</b></a>
                            <div class="ldd-muted">{{ formatDate(item.createdAt) }}</div>
                        </td>
                        <td>
                            <router-link v-if="item.orderId" :to="{ name: 'sw.order.detail', params: { id: item.orderId } }" @click.stop>{{ item.ordoOrder?.order?.orderNumber || '–' }}</router-link>
                            <template v-else>–</template>
                            <div class="ldd-muted">{{ customerName(item) }}</div>
                        </td>
                        <td>{{ keyLabel('problemTypes', item.problemType) }}</td>
                        <td><ldd-status :state="kind(item)" :label="keyLabel('states', item.state)" /></td>
                        <td>
                            {{ item.deadlineAt ? formatDate(item.deadlineAt) : '–' }}
                            <ldd-status v-if="item.late" state="err" :label="$tc('ld-ordo.complaint.late')" />
                        </td>
                        <td class="lo-service-page__actions">
                            <template v-for="position in toolPositions(item)" :key="position.positionId">
                                <span v-if="toolPositions(item).length > 1" class="ldd-muted">{{ position.reference }}</span>
                                <ldd-position-tools
                                    compact
                                    :move="{ positionIds: [position.positionId], labels: { [position.positionId]: position.reference || '' } }"
                                    :move-button="boxes[position.positionId].moveButton"
                                    :return-button="boxes[position.positionId].returnButton"
                                />
                            </template>
                            <mt-button size="small" variant="secondary" @click.stop="openId = item.id">{{ $tc('ld-ordo-service.complaints.open') }}</mt-button>
                        </td>
                    </tr>
                </tbody>
            </table>
            <div v-if="total > limit" class="lo-service-page__pages">
                <mt-button size="small" variant="secondary" :disabled="page <= 1 || loading" @click="go(page - 1)">{{ $tc('ld-ordo-station.queue.prev') }}</mt-button>
                <span class="ldd-muted">{{ $tc('ld-ordo-station.queue.page', 0, { page, pages }) }}</span>
                <mt-button size="small" variant="secondary" :disabled="page >= pages || loading" @click="go(page + 1)">{{ $tc('ld-ordo-station.queue.next') }}</mt-button>
            </div>
        </template>
    </div>

    <sw-modal v-if="openId" :title="$tc('ld-ordo.complaint.order.window')" variant="full" @modal-close="openId = null">
        <!-- Bestellnummer verlinkt die Akte schon in der Liste; ld.ordo.detail ist für reine Arbeitsplatz-Benutzer gesperrt -->
        <lo-complaint-file :complaint-id="openId" :show-order-link="false" @changed="load" />
        <template #modal-footer>
            <mt-button variant="secondary" size="small" @click="openId = null">{{ $tc('global.default.close') }}</mt-button>
        </template>
    </sw-modal>
</ldd-workspace-frame>`,inject:["repositoryFactory","acl"],mixins:[Shopware.Mixin.getByName("lo-edit")],data(){return{items:[],total:0,page:1,limit:p,term:"",filter:"open",loading:!1,loaded:!1,error:null,openId:null,searchTimer:null,boxes:{}}},computed:{repository(){return this.repositoryFactory.create("ld_ordo_complaint")},canEdit(){return this.acl.can("ld_ordo.complaint")},pages(){return Math.max(1,Math.ceil(this.total/this.limit))},tabs(){return Object.keys(s).map(t=>({name:t,icon:s[t],label:this.$tc(`ld-ordo.complaint.list.filter.${t}`)}))},filterLabel(){return this.$tc(`ld-ordo.complaint.list.filter.${this.filter}`)}},created(){var e,o;const t=(o=(e=this.$route)==null?void 0:e.query)==null?void 0:o.term;typeof t=="string"&&t&&(this.term=t),this.load(),this.offMoved=m(()=>this.loadBoxes())},beforeUnmount(){var t;(t=this.offMoved)==null||t.call(this)},methods:{formatDate:l,keyLabel(t,e){return n(this,t,e)},kind(t){return d(t.state,t.resolution)},customerName(t){var o,a;const e=(a=(o=t.ordoOrder)==null?void 0:o.order)==null?void 0:a.orderCustomer;return e?e.company||`${e.firstName||""} ${e.lastName||""}`.trim():""},criteria(){const t=new i(this.page,this.limit),e=r[this.filter]||r.open;t.addFilter(i.equalsAny("state",e.states||r.open.states)),e.late&&t.addFilter(i.equals("late",!0));const o=(this.term||"").trim();return o&&t.addFilter(i.multi("OR",[i.contains("number",o),i.contains("positions.reference",o),i.contains("ordoOrder.order.orderNumber",o)])),t.addAssociation("ordoOrder.order.orderCustomer"),t.addAssociation("positions"),t.addSorting(i.sort("late","DESC")),t.addSorting(i.sort("createdAt","ASC")),t.setTotalCountMode(1),t},async load(){this.loading=!0,this.error=null;try{const t=await this.repository.search(this.criteria());this.items=[...t],this.total=t.total||0,this.loadBoxes()}catch{this.items=[],this.total=0,this.error=this.$tc("ld-ordo-service.complaints.loadError")}finally{this.loading=!1,this.loaded=!0}},toolPositions(t){return this.loCanEdit?(t.positions||[]).filter(e=>this.boxes[e.positionId]):[]},async loadBoxes(){const t=this.items.flatMap(e=>(e.positions||[]).map(o=>o.positionId));if(!t.length||!this.acl.can("ld_ordo_position:read")){this.boxes={};return}this.boxes=(await c(this.repositoryFactory,i,{positionIds:t})).byPosition},select(t){this.filter=t,this.go(1)},go(t){this.page=t,this.load()},onSearch(t){this.term=t||"",window.clearTimeout(this.searchTimer),this.searchTimer=window.setTimeout(()=>this.go(1),300)}}};export{g as default};
