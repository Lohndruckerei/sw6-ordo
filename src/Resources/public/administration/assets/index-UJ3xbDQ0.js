import{a as u}from"./station-api-BdpNq-2P.js";import{h as n,u as r}from"./ld-ordo-DL1E0cP8.js";const{Mixin:c}=Shopware,h=25,f={template:`
<ldd-workspace-frame
    class="lo-station-queue"
    route="ld.ordo.workspace"
    :title="$tc('ld-ordo.workspace.title')"
    icon="regular-clipboard"
    :heading="station ? station.name : $tc('ld-ordo-station.queue.title')"
    :info="$tc('ld-ordo-station.queue.info')"
>
    <template #search>
        <mt-switch
            v-model="sortByDue"
            class="lo-station-queue__sort"
            :label="$tc('ld-ordo-station.queue.sortDue')"
            :help-text="$tc('ld-ordo-station.queue.sortDueHelp')"
            @update:model-value="go(1)"
        />
        <mt-search
            :model-value="term"
            :placeholder="$tc('ld-ordo-station.queue.search')"
            size="small"
            @update:model-value="onSearch"
        />
    </template>

    <div class="lo-station-queue__body">
        <ldd-help-hint :title="$tc('ld-ordo-station.queue.hintTitle')">{{ $tc('ld-ordo-station.queue.hint') }}</ldd-help-hint>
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
</ldd-workspace-frame>`,mixins:[c.getByName("notification")],props:{stationId:{type:String,required:!0}},data(){return{items:[],total:0,page:1,limit:h,term:"",loading:!1,loaded:!1,error:null,selected:null,searchTimer:null,station:null,workspaceId:null,sortByDue:!1}},computed:{hasContactButtons(){return Shopware.Component.getComponentRegistry().has("lo-contact-buttons")&&Shopware.Service("acl").can("order:read")},pages(){return Math.max(1,Math.ceil(this.total/this.limit))},selectedItem(){return this.items.find(t=>t.positionId===this.selected)||null},httpClient(){return Shopware.Application.getContainer("init").httpClient}},watch:{stationId(){this.page=1,this.term="",this.selected=null,this.load(),this.loadStation()}},created(){this.load(),this.loadStation()},beforeUnmount(){window.clearTimeout(this.searchTimer)},methods:{dueState(t){const o=r(t).kind;return o==="overdue"?"err":["today","tomorrow"].includes(o)?"warn":"off"},dueLabel(t){const{kind:o,days:i}=r(t),s=Shopware.Utils.format.date(`${t}T12:00:00`,{hour:void 0,minute:void 0});return this.$tc(`ld-ordo-station.queue.due.${o}`,0,{date:s,days:Math.abs(i??0)})},async load(){var t,o,i,s,a;this.loading=!0,this.error=null;try{const{data:e}=await this.httpClient.get(`/_action/ld-ordo/station/${this.stationId}/positions`,{headers:{Authorization:`Bearer ${Shopware.Service("loginService").getToken()}`},params:{page:this.page,limit:this.limit,term:this.term||void 0,sort:this.sortByDue?"dueDate":void 0}});this.items=Array.isArray(e==null?void 0:e.positions)?e.positions:Object.values((e==null?void 0:e.positions)||{}),this.total=Number((e==null?void 0:e.total)||0)}catch(e){this.items=[],this.total=0,this.error=((t=e==null?void 0:e.response)==null?void 0:t.status)===404?this.$tc("ld-ordo-station.queue.notFound"):((a=(s=(i=(o=e==null?void 0:e.response)==null?void 0:o.data)==null?void 0:i.errors)==null?void 0:s[0])==null?void 0:a.detail)||this.$tc("ld-ordo-station.queue.error")}finally{this.loading=!1,this.loaded=!0}},async loadStation(){var t,o;try{const i=await u.mine(),s=((o=(t=this.$route)==null?void 0:t.query)==null?void 0:o.ws)||null,a=[];((i==null?void 0:i.workspaces)||[]).forEach(d=>(d.stations||[]).forEach(l=>{l.id===this.stationId&&a.push({workspace:d,station:l})}));const e=a.find(d=>d.workspace.id===s)||a[0]||null;this.station=(e==null?void 0:e.station)||null,this.workspaceId=(e==null?void 0:e.workspace.id)||null}catch{this.station=null}},onSearch(t){this.term=t||"",window.clearTimeout(this.searchTimer),this.searchTimer=window.setTimeout(()=>{this.page=1,this.load()},300)},go(t){this.page=t,this.selected=null,this.load()},async onChanged(){await this.load(),this.selectedItem||(this.selected=null)},fileRoute(t){const o={ordoPosition:t.positionId,station:this.stationId};return this.workspaceId&&(o.ws=this.workspaceId),{name:"ld.ordo.workspaceOrder",params:{area:Object.keys(n).find(s=>Shopware.Service("acl").can(n[s].privilege))||"service",id:t.ordoOrderId},query:{...o,position:t.positionId}}},stateName(t){const o=`ld-ordo.states.${t}`;return this.$te(o)?this.$tc(o):t},stateKind(t){return t.state==="on_hold"||t.offPath?"warn":["delivered","cancelled","completed"].includes(t.state)?"off":"ok"}}};export{f as default};
