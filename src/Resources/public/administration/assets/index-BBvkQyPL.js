import{a as n}from"./station-api-BdpNq-2P.js";const{Mixin:r}=Shopware,c=25,h={template:`
<ldd-workspace-frame
    class="lo-station-queue"
    route="ld.ordo.workspace"
    :title="$tc('ld-ordo.workspace.title')"
    icon="regular-clipboard"
    :heading="station ? station.name : $tc('ld-ordo-station.queue.title')"
    :info="$tc('ld-ordo-station.queue.info')"
>
    <template #search>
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
</ldd-workspace-frame>`,mixins:[r.getByName("notification")],props:{stationId:{type:String,required:!0}},data(){return{items:[],total:0,page:1,limit:c,term:"",loading:!1,loaded:!1,error:null,selected:null,searchTimer:null,station:null,workspaceId:null}},computed:{pages(){return Math.max(1,Math.ceil(this.total/this.limit))},selectedItem(){return this.items.find(e=>e.positionId===this.selected)||null},httpClient(){return Shopware.Application.getContainer("init").httpClient}},watch:{stationId(){this.page=1,this.term="",this.selected=null,this.load(),this.loadStation()}},created(){this.load(),this.loadStation()},beforeUnmount(){window.clearTimeout(this.searchTimer)},methods:{async load(){var e,i,o,a,s;this.loading=!0,this.error=null;try{const{data:t}=await this.httpClient.get(`/_action/ld-ordo/station/${this.stationId}/positions`,{headers:{Authorization:`Bearer ${Shopware.Service("loginService").getToken()}`},params:{page:this.page,limit:this.limit,term:this.term||void 0}});this.items=Array.isArray(t==null?void 0:t.positions)?t.positions:Object.values((t==null?void 0:t.positions)||{}),this.total=Number((t==null?void 0:t.total)||0)}catch(t){this.items=[],this.total=0,this.error=((e=t==null?void 0:t.response)==null?void 0:e.status)===404?this.$tc("ld-ordo-station.queue.notFound"):((s=(a=(o=(i=t==null?void 0:t.response)==null?void 0:i.data)==null?void 0:o.errors)==null?void 0:a[0])==null?void 0:s.detail)||this.$tc("ld-ordo-station.queue.error")}finally{this.loading=!1,this.loaded=!0}},async loadStation(){var e,i;try{const o=await n.mine(),a=((i=(e=this.$route)==null?void 0:e.query)==null?void 0:i.ws)||null,s=[];((o==null?void 0:o.workspaces)||[]).forEach(l=>(l.stations||[]).forEach(d=>{d.id===this.stationId&&s.push({workspace:l,station:d})}));const t=s.find(l=>l.workspace.id===a)||s[0]||null;this.station=(t==null?void 0:t.station)||null,this.workspaceId=(t==null?void 0:t.workspace.id)||null}catch{this.station=null}},onSearch(e){this.term=e||"",window.clearTimeout(this.searchTimer),this.searchTimer=window.setTimeout(()=>{this.page=1,this.load()},300)},go(e){this.page=e,this.selected=null,this.load()},async onChanged(){await this.load(),this.selectedItem||(this.selected=null)},fileRoute(e){const i={ordoPosition:e.positionId,station:this.stationId};return this.workspaceId&&(i.ws=this.workspaceId),{name:"sw.order.detail",params:{id:e.orderId},query:i}},stateName(e){const i=`ld-ordo.states.${e}`;return this.$te(i)?this.$tc(i):e},stateKind(e){return e.state==="on_hold"||e.offPath?"warn":["delivered","cancelled","completed"].includes(e.state)?"off":"ok"}}};export{h as default};
