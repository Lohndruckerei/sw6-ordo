import{a as u}from"./station-api-BKWmxHBt.js";import{v as r,u as c,y as h,P as n,g as p}from"./ld-ordo-DP9sPljk.js";const{Mixin:m}=Shopware,f=25,I={template:`
<ldd-workspace-frame
    class="lo-station-queue"
    route="ld.ordo.workspace"
    :title="$tc('ld-ordo.workspace.title')"
    icon="regular-clipboard"
    :active="'station-' + stationId"
    :heading="station ? station.name : $tc('ld-ordo-station.queue.title')"
    :info="$tc('ld-ordo-station.queue.info')"
>
    <!-- Welle 5 (DESIGN.md 7.30): Stationsleiste unter der Überschrift, links Filter und Suche, rechts Sonderfunktionen -->
    <template #station-bar>
        <ldd-station-bar
            name="ordo-station"
            :active-filters="sortByDue ? 1 : 0"
            :filter-summary="sortByDue ? $tc('ld-ordo-station.queue.sortDue') : ''"
            :tools="tools"
            @tool="onTool"
            @reset-filters="sortByDue = false; go(1)"
        >
            <template #search>
                <mt-search
                    :model-value="term"
                    :placeholder="$tc('ld-ordo-station.queue.search')"
                    size="small"
                    @update:model-value="onSearch"
                />
            </template>
            <template #filters>
                <mt-switch
                    v-model="sortByDue"
                    class="lo-station-queue__sort"
                    :label="$tc('ld-ordo-station.queue.sortDue')"
                    :help-text="$tc('ld-ordo-station.queue.sortDueHelp')"
                    @update:model-value="go(1)"
                />
            </template>
        </ldd-station-bar>
    </template>

    <div class="lo-station-queue__body">
        <ldd-help-hint :title="$tc('ld-ordo-station.queue.hintTitle')">{{ $tc('ld-ordo-station.queue.hint') }}</ldd-help-hint>
        <!-- Testtag B13: Station „Aufgaben“ zeigt die Aufgaben selbst (Erledigen, Zurückstellen), darunter die betroffenen Positionen -->
        <lo-task-list
            v-if="isTaskStation"
            :key="'tasks-' + stationId"
            area="chef"
            :workspace-id="taskWorkspaceId"
            @open="openTask"
            @changed="onTaskChanged"
        />
        <sw-skeleton v-if="loading && !loaded" />
        <mt-banner v-else-if="error" variant="critical">{{ error }}</mt-banner>
        <mt-empty-state
            v-else-if="loaded && !items.length"
            :headline="$tc(term ? 'ld-ordo-station.queue.noHits' : 'ld-ordo-station.queue.emptyTitle')"
            :description="$tc(term ? 'ld-ordo-station.queue.noHitsText' : 'ld-ordo-station.queue.emptyText')"
            icon="regular-check-circle"
        />
        <template v-else>
            <table class="lo-station-queue__table">
                <thead>
                    <tr>
                        <th>{{ $tc('ld-ordo-station.queue.colOrder') }}</th>
                        <th>{{ $tc('ld-ordo-station.queue.colPosition') }}</th>
                        <th>{{ $tc('ld-ordo-station.queue.colCustomer') }}</th>
                        <th>{{ $tc('ld-ordo-station.queue.colDue') }}</th>
                        <th>{{ $tc('ld-ordo-station.queue.colState') }}</th>
                        <th />
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="item in items"
                        :key="item.positionId"
                        :class="{ 'is--selected': selected === item.positionId }"
                        tabindex="0"
                        @click="selected = selected === item.positionId ? null : item.positionId"
                        @keydown.enter="selected = selected === item.positionId ? null : item.positionId"
                    >
                        <td><b>{{ item.positionNumber || '–' }}</b></td>
                        <td>
                            {{ item.label }}
                            <div v-if="item.supplierName" class="ldd-muted">{{ item.supplierName }}</div>
                        </td>
                        <td>{{ item.customer || '–' }}</td>
                        <td class="lo-station-queue__due">
                            <ldd-status v-if="item.dueDate" :state="dueState(item.dueDate)" :label="dueLabel(item.dueDate)" />
                            <span v-else class="ldd-muted">{{ $tc('ld-ordo-station.queue.noDue') }}</span>
                        </td>
                        <td>
                            <ldd-status :state="stateKind(item)" :label="stateName(item.state)" />
                            <ldd-chip
                                v-if="item.offPath"
                                color="neutral"
                                icon="regular-exclamation-triangle"
                                :label="$tc('ld-ordo.path.offPath')"
                                :title="$tc('ld-ordo.path.offPathHelp')"
                            />
                        </td>
                        <td class="lo-station-queue__open">
                            <!-- ab 1.25 (5.16.3, E17): Mail/Anrufen kompakt, Daten erst beim Klick -->
                            <lo-contact-buttons v-if="hasContactButtons && item.orderId" compact :order-id="item.orderId" :line-item-id="item.orderLineItemId || null" />
                            <router-link :to="fileRoute(item)" @click.stop>
                                {{ $tc('ld-ordo-station.queue.open') }}
                            </router-link>
                        </td>
                    </tr>
                </tbody>
            </table>

            <div v-if="selectedItem" class="lo-station-queue__path">
                <lo-order-path
                    :key="selectedItem.positionId"
                    :ordo-order-id="selectedItem.ordoOrderId"
                    :position-id="selectedItem.positionId"
                    :station-id="stationId"
                    compact
                    @changed="onChanged"
                />
            </div>

            <div v-if="total > limit" class="lo-station-queue__pages">
                <mt-button size="small" variant="secondary" :disabled="page <= 1 || loading" @click="go(page - 1)">{{ $tc('ld-ordo-station.queue.prev') }}</mt-button>
                <span class="ldd-muted">{{ $tc('ld-ordo-station.queue.page', 0, { page, pages }) }}</span>
                <mt-button size="small" variant="secondary" :disabled="page >= pages || loading" @click="go(page + 1)">{{ $tc('ld-ordo-station.queue.next') }}</mt-button>
            </div>
        </template>
    </div>
</ldd-workspace-frame>`,mixins:[m.getByName("notification")],props:{stationId:{type:String,required:!0}},data(){return{items:[],total:0,page:1,limit:f,term:"",loading:!1,loaded:!1,error:null,selected:null,searchTimer:null,station:null,workspaceId:null,sortByDue:!1}},computed:{isTaskStation(){var t;return((t=this.station)==null?void 0:t.typeKey)==="ordo.tasks"},taskWorkspaceId(){var e,o;const t=(o=(e=this.station)==null?void 0:e.config)==null?void 0:o.workspaceId;return typeof t=="string"&&t?t:null},hasContactButtons(){return Shopware.Component.getComponentRegistry().has("lo-contact-buttons")&&Shopware.Service("acl").can("order:read")},pages(){return Math.max(1,Math.ceil(this.total/this.limit))},selectedItem(){return this.items.find(t=>t.positionId===this.selected)||null},tools(){var t;return((t=this.station)==null?void 0:t.typeKey)!=="ordo.order_supplier"?[]:[{key:"supplier-order",label:this.$tc("ld-ordo-station.queue.supplierOrder"),icon:"regular-shopping-cart",disabled:!this.selectedItem,tooltip:this.selectedItem?null:this.$tc("ld-ordo-station.queue.supplierOrderHelp"),edit:!0}]},httpClient(){return Shopware.Application.getContainer("init").httpClient}},watch:{stationId(){this.page=1,this.term="",this.selected=null,this.load(),this.loadStation()}},created(){this.load(),this.loadStation()},beforeUnmount(){window.clearTimeout(this.searchTimer)},methods:{dueState(t){const e=n(t).kind;return e==="overdue"?"err":["today","tomorrow"].includes(e)?"warn":"off"},dueLabel(t){const{kind:e,days:o}=n(t),s=p(t);return this.$tc(`ld-ordo-station.queue.due.${e}`,0,{date:s,days:Math.abs(o??0)})},async load(){var t;this.loading=!0,this.error=null;try{const{data:e}=await this.httpClient.get(`/_action/ld-ordo/station/${this.stationId}/positions`,{headers:c(),params:{page:this.page,limit:this.limit,term:this.term||void 0,sort:this.sortByDue?"dueDate":void 0}});this.items=Array.isArray(e==null?void 0:e.positions)?e.positions:Object.values((e==null?void 0:e.positions)||{}),this.total=Number((e==null?void 0:e.total)||0)}catch(e){this.items=[],this.total=0,this.error=((t=e==null?void 0:e.response)==null?void 0:t.status)===404?this.$tc("ld-ordo-station.queue.notFound"):h(e,this.$tc("ld-ordo-station.queue.error"))}finally{this.loading=!1,this.loaded=!0}},async loadStation(){var t,e;try{const o=await u.mine(),s=((e=(t=this.$route)==null?void 0:t.query)==null?void 0:e.ws)||null,l=[];((o==null?void 0:o.workspaces)||[]).forEach(a=>(a.stations||[]).forEach(d=>{d.id===this.stationId&&l.push({workspace:a,station:d})}));const i=l.find(a=>a.workspace.id===s)||l[0]||null;this.station=(i==null?void 0:i.station)||null,this.workspaceId=(i==null?void 0:i.workspace.id)||null}catch{this.station=null}},onTool(t){t==="supplier-order"&&this.selectedItem&&this.$router.push(this.fileRoute(this.selectedItem))},onSearch(t){this.term=t||"",window.clearTimeout(this.searchTimer),this.searchTimer=window.setTimeout(()=>{this.page=1,this.load()},300)},go(t){this.page=t,this.selected=null,this.load()},async onChanged(){await this.load(),this.selectedItem||(this.selected=null)},openTask({ordoOrderId:t,positionId:e}){this.$router.push(this.fileRoute({ordoOrderId:t,positionId:e||null}))},onTaskChanged(){this.load()},fileRoute(t){const e={ordoPosition:t.positionId,station:this.stationId};return this.workspaceId&&(e.ws=this.workspaceId),{name:"ld.ordo.workspaceOrder",params:{area:Object.keys(r).find(s=>Shopware.Service("acl").can(r[s].privilege))||"service",id:t.ordoOrderId},query:{...e,position:t.positionId}}},stateName(t){const e=`ld-ordo.states.${t}`;return this.$te(e)?this.$tc(e):t},stateKind(t){return t.state==="on_hold"||t.offPath?"warn":["delivered","cancelled","completed"].includes(t.state)?"off":"ok"}}};export{I as default};
