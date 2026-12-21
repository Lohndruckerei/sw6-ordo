import{a as p}from"./station-api-DX7j52IC.js";import{u,v as r,y as l,R as h,g as m}from"./ld-ordo-CaSpetmA.js";import{l as f}from"./path-BqqKGi2Q.js";import{i as k,g}from"./global-search-D2eNEA8d.js";const{Mixin:b}=Shopware,d=25,$={template:`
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
        <!-- Station „Aufgaben“ (B13): kein zweiter Leerzustand unter der Aufgabenliste -->
        <p v-else-if="loaded && !items.length && isTaskStation" class="ldd-muted">{{ $tc('ld-ordo-station.queue.noPositionsAffected') }}</p>
        <div v-else-if="loaded && !items.length" class="lo-search-all-empty">
            <mt-empty-state
                :headline="$tc(term ? 'ld-ordo-station.queue.noHits' : 'ld-ordo-station.queue.emptyTitle')"
                :description="$tc(term ? 'ld-ordo-station.queue.noHitsText' : 'ld-ordo-station.queue.emptyText')"
                icon="regular-check-circle"
            />
            <!-- 1.41 W1: Filter ohne Treffer → Begriff an die Suche für alles -->
            <lo-search-all :term="term" />
        </div>
        <template v-else>
            <!-- 1.39 (Admin-Design 7.41): eine Karte je Position, Hauptknopf „Weiter an …“ aus forward.next (Vertrag 5.13.3);
                 Klick auf die Karte zeigt darunter Weg und alle Knöpfe der Position (lo-order-path) -->
            <ldd-work-list
                ref="list"
                :items="items"
                item-key="positionId"
                :selectable="bulkNext !== null || picked.length > 0"
                :selected="picked"
                :total="total"
                :page="page"
                :limit="limit"
                :loading="loading || bulkRunning"
                :next-label="bulkNext && !bulkNext.final ? bulkNext.label : ''"
                @update:selected="picked = $event"
                @page="go"
                @more="loadMore"
                @next-all="forwardPicked"
            >
                <template #bulk>
                    <mt-button v-if="bulkNext && bulkNext.final" size="small" variant="primary" :disabled="bulkRunning" @click="forwardPicked">
                        <mt-icon name="regular-checkmark" size="12px" />
                        {{ $tc('ld-ordo.nextStep.finish') }} ({{ picked.length }})
                    </mt-button>
                </template>
                <template #card="{ item, selected: isPicked, toggle }">
                    <ldd-work-card
                        dense
                        openable
                        :class="{ 'is--focused': selected === item.positionId }"
                        :number="item.positionNumber || '–'"
                        :customer="item.customer || ''"
                        :due="item.dueDate || null"
                        :status="{ state: stateKind(item), label: stateName(item.state) }"
                        :flags="item.offPath ? [{ key: 'offPath', label: $tc('ld-ordo.path.offPath'), color: 'c4' }] : []"
                        :selectable="!!nextStepOf(item)"
                        :selected="isPicked"
                        :next-step="nextStepOf(item)"
                        :busy="busy === item.positionId"
                        @update:selected="toggle"
                        @open="selected = selected === item.positionId ? null : item.positionId"
                        @next="forward(item, $event)"
                    >
                        <template #chips>
                            <lo-deadline-status :deadline="item.deadline || null" />
                        </template>
                        <template #content>
                            {{ item.label }}<span v-if="item.supplierName" class="ldd-muted"> · {{ item.supplierName }}</span>
                        </template>
                        <template #footer>
                            <span class="lo-station-queue__open">
                                <!-- ab 1.25 (5.16.3, E17): Mail/Anrufen kompakt, Daten erst beim Klick -->
                                <lo-contact-buttons v-if="hasContactButtons && item.orderId" compact :order-id="item.orderId" :line-item-id="item.orderLineItemId || null" />
                                <router-link :to="fileRoute(item)" @click.stop>{{ $tc('ld-ordo-station.queue.open') }}</router-link>
                            </span>
                        </template>
                    </ldd-work-card>
                </template>
            </ldd-work-list>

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

        </template>
    </div>
</ldd-workspace-frame>`,mixins:[b.getByName("notification")],props:{stationId:{type:String,required:!0}},data(){return{items:[],total:0,page:1,limit:d,term:"",loading:!1,loaded:!1,error:null,selected:null,searchTimer:null,station:null,workspaceId:null,sortByDue:!1,actionsByOrder:{},picked:[],busy:null,bulkRunning:!1}},computed:{isTaskStation(){var t;return((t=this.station)==null?void 0:t.typeKey)==="ordo.tasks"},taskWorkspaceId(){var e,i;const t=(i=(e=this.station)==null?void 0:e.config)==null?void 0:i.workspaceId;return typeof t=="string"&&t?t:null},hasContactButtons(){return Shopware.Component.getComponentRegistry().has("lo-contact-buttons")&&Shopware.Service("acl").can("order:read")},pages(){return Math.max(1,Math.ceil(this.total/this.limit))},selectedItem(){return this.items.find(t=>t.positionId===this.selected)||null},tools(){var t;return((t=this.station)==null?void 0:t.typeKey)!=="ordo.order_supplier"?[]:[{key:"supplier-order",label:this.$tc("ld-ordo-station.queue.supplierOrder"),icon:"regular-shopping-cart",disabled:!this.selectedItem,tooltip:this.selectedItem?null:this.$tc("ld-ordo-station.queue.supplierOrderHelp"),edit:!0}]},httpClient(){return Shopware.Application.getContainer("init").httpClient},bulkNext(){const t=this.items.filter(i=>this.picked.includes(i.positionId)).map(i=>this.nextStepOf(i));if(!t.length||t.some(i=>!i||i.reasonRequired))return t.length?null:this.anyNext;const[e]=t;return t.every(i=>i.next.label===e.next.label&&i.next.final===e.next.final)?e.next:null},anyNext(){const t=this.items.map(e=>this.nextStepOf(e)).find(Boolean);return t?t.next:null}},watch:{stationId(){this.page=1,this.limit=d,this.picked=[],this.term="",this.selected=null,this.load(),this.loadStation()}},created(){this.load(),this.loadStation()},beforeUnmount(){window.clearTimeout(this.searchTimer)},methods:{dueState(t){const e=h(t).kind;return e==="overdue"?"err":["today","tomorrow"].includes(e)?"warn":"off"},dueLabel(t){const{kind:e,days:i}=h(t),o=m(t);return this.$tc(`ld-ordo-station.queue.due.${e}`,0,{date:o,days:Math.abs(i??0)})},async load(){var t;this.loading=!0,this.error=null;try{const{data:e}=await this.httpClient.get(`/_action/ld-ordo/station/${this.stationId}/positions`,{headers:r(),params:{page:this.page,limit:this.limit,term:this.term||void 0,sort:this.sortByDue?"dueDate":void 0}});this.items=Array.isArray(e==null?void 0:e.positions)?e.positions:Object.values((e==null?void 0:e.positions)||{}),this.total=Number((e==null?void 0:e.total)||0),this.picked=this.picked.filter(i=>this.items.some(o=>o.positionId===i)),this.loadActions()}catch(e){this.items=[],this.total=0,this.error=((t=e==null?void 0:e.response)==null?void 0:t.status)===404?this.$tc("ld-ordo-station.queue.notFound"):l(e,this.$tc("ld-ordo-station.queue.error"))}finally{this.loading=!1,this.loaded=!0}},async loadActions(){const t=[...new Set(this.items.map(s=>s.ordoOrderId).filter(Boolean))],e={},i=[...t],o=async()=>{for(;i.length;){const s=i.shift();try{const{data:a}=await this.httpClient.get(`/_action/ld-ordo/order/${s}/actions`,{headers:r()});e[s]=(a==null?void 0:a.positions)||{}}catch{e[s]={}}}};await Promise.all([o(),o(),o()]),this.actionsByOrder=e},nextStepOf(t){var o,s,a;const e=(((s=(o=this.actionsByOrder[t.ordoOrderId])==null?void 0:o[t.positionId])==null?void 0:s.actions)||[]).find(n=>n.key==="forward");if(!e)return null;const i=e.next||{};return{next:{label:f(i.label,((a=Shopware.State.get("session"))==null?void 0:a.currentLocale)||"de-DE")||this.$tc("ld-ordo.nextStep.nextStation"),final:!!i.final,stationIds:i.stationIds||[]},reasonRequired:!!e.reasonRequired}},async forward(t,{reason:e}={}){if(!this.busy){this.busy=t.positionId;try{await this.httpClient.post(`/_action/ld-ordo/position/${t.positionId}/action/forward`,{reason:e||void 0},{headers:r()}),this.createNotificationSuccess({message:this.$tc("ld-ordo.workspace.actionDone",0,{position:t.positionNumber||t.label})}),await this.load()}catch(i){this.createNotificationError({message:l(i,this.$tc("ld-ordo-station.queue.error"))})}finally{this.busy=null}}},async forwardPicked(){const t=this.items.filter(o=>this.picked.includes(o.positionId));if(!t.length||this.bulkRunning)return;this.bulkRunning=!0;let e=0;const i=[];for(const o of t)try{await this.httpClient.post(`/_action/ld-ordo/position/${o.positionId}/action/forward`,{},{headers:r()}),e+=1}catch(s){i.push(`${o.positionNumber||o.label}: ${l(s,this.$tc("ld-ordo-station.queue.error"))}`)}this.bulkRunning=!1,this.picked=[],e&&this.createNotificationSuccess({message:this.$tc("ld-ordo.workspace.bulk.result",0,{done:e,rejected:i.length})}),i.forEach(o=>this.createNotificationError({message:o})),await this.load()},loadMore(){this.limit=this.page*this.limit+d,this.page=1,this.load()},async loadStation(){var t,e;try{const i=await p.mine(),o=((e=(t=this.$route)==null?void 0:t.query)==null?void 0:e.ws)||null,s=[];((i==null?void 0:i.workspaces)||[]).forEach(n=>(n.stations||[]).forEach(c=>{c.id===this.stationId&&s.push({workspace:n,station:c})}));const a=s.find(n=>n.workspace.id===o)||s[0]||null;this.station=(a==null?void 0:a.station)||null,this.workspaceId=(a==null?void 0:a.workspace.id)||null}catch{this.station=null}},onTool(t){t==="supplier-order"&&this.selectedItem&&this.$router.push(this.fileRoute(this.selectedItem))},onSearch(t){if(this.term=t||"",window.clearTimeout(this.searchTimer),k(this.term)){this.searchTimer=window.setTimeout(()=>this.$router.push(g(this.term)).catch(()=>{}),300);return}this.searchTimer=window.setTimeout(()=>{this.page=1,this.load()},300)},go(t){this.page=t,this.selected=null,this.load()},async onChanged(){await this.load(),this.selectedItem||(this.selected=null)},openTask({ordoOrderId:t,positionId:e}){this.$router.push(this.fileRoute({ordoOrderId:t,positionId:e||null}))},onTaskChanged(){this.load()},fileRoute(t){const e={ordoPosition:t.positionId,station:this.stationId};return this.workspaceId&&(e.ws=this.workspaceId),{name:"ld.ordo.workspaceOrder",params:{area:Object.keys(u).find(o=>Shopware.Service("acl").can(u[o].privilege))||"service",id:t.ordoOrderId},query:{...e,position:t.positionId}}},stateName(t){const e=`ld-ordo.states.${t}`;return this.$te(e)?this.$tc(e):t},stateKind(t){return t.state==="on_hold"||t.offPath?"warn":["delivered","cancelled","completed"].includes(t.state)?"off":"ok"}}};export{$ as default};
