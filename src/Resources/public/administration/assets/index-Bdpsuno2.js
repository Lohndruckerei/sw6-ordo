import{a as p}from"./station-api-NYGQvmQ0.js";import{x as u,y as r,n as l,R as h,g as m}from"./ld-ordo-DrACa258.js";import{l as f}from"./path-BgKciKkx.js";import{i as k,g as b}from"./global-search-CzQvulN9.js";import{o as g}from"./move-h1UE-2cA.js";import{p as w}from"./move-flags-Ci7YfP6b.js";import{b as I,a as y}from"./toolbox-c40IBtle.js";const{Mixin:v}=Shopware,d=25,B={template:`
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
                :selectable="canBulkMove || bulkNext !== null || picked.length > 0"
                :selected="picked"
                :total="total"
                :page="page"
                :limit="limit"
                :loading="loading || bulkRunning"
                @update:selected="picked = $event"
                @page="go"
                @more="loadMore"
                :next-step-of="(item) => nextStepOf(item)"
                :move="bulkMove"
                @next-all="forwardPicked"
            >
                <template #card="{ item, selected: isPicked, toggle }">
                    <ldd-work-card
                        dense
                        openable
                        :class="{ 'is--focused': selected === item.positionId }"
                        :number="item.positionNumber || '–'"
                        :customer="item.customer || ''"
                        :due="item.dueDate || null"
                        :status="{ state: stateKind(item), label: stateName(item.state) }"
                        :flags="flagsOf(item)"
                        :selectable="canBulkMove || !!nextStepOf(item)"
                        :selected="isPicked"
                        :next-step="nextStepOf(item)"
                        :move="boxOf(item).move"
                        :move-button="boxOf(item).moveButton"
                        :return-button="boxOf(item).returnButton"
                        :move-in="item.moveIn || null"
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
                    :position-label="selectedItem.positionNumber || selectedItem.label || ''"
                    compact
                    @changed="onChanged"
                />
            </div>

        </template>
    </div>
</ldd-workspace-frame>`,mixins:[v.getByName("notification")],props:{stationId:{type:String,required:!0}},data(){return{items:[],total:0,page:1,limit:d,term:"",loading:!1,loaded:!1,error:null,selected:null,searchTimer:null,station:null,workspaceId:null,sortByDue:!1,mayMoveHere:!1,actionsByOrder:{},picked:[],busy:null,bulkRunning:!1}},computed:{isTaskStation(){var t;return((t=this.station)==null?void 0:t.typeKey)==="ordo.tasks"},taskWorkspaceId(){var i,e;const t=(e=(i=this.station)==null?void 0:i.config)==null?void 0:e.workspaceId;return typeof t=="string"&&t?t:null},hasContactButtons(){return Shopware.Component.getComponentRegistry().has("lo-contact-buttons")&&Shopware.Service("acl").can("order:read")},pages(){return Math.max(1,Math.ceil(this.total/this.limit))},selectedItem(){return this.items.find(t=>t.positionId===this.selected)||null},tools(){var t;return((t=this.station)==null?void 0:t.typeKey)!=="ordo.order_supplier"?[]:[{key:"supplier-order",label:this.$tc("ld-ordo-station.queue.supplierOrder"),icon:"regular-shopping-cart",disabled:!this.selectedItem,tooltip:this.selectedItem?null:this.$tc("ld-ordo-station.queue.supplierOrderHelp"),edit:!0}]},httpClient(){return Shopware.Application.getContainer("init").httpClient},canMove(){const t=Shopware.Service("acl");return!!(t!=null&&t.can("ld_ordo.move"))&&(this.mayMoveHere||!!(t!=null&&t.can("ld_ordo.chef")))},pickedLabels(){return Object.fromEntries(this.items.filter(t=>this.picked.includes(t.positionId)).map(t=>[t.positionId,t.positionNumber||t.label||""]))},canBulkMove(){var t;return!!((t=Shopware.Service("acl"))!=null&&t.can("ld_ordo.move"))&&y(this.items,this.canMove)},bulkMove(){return this.canBulkMove?{labels:this.pickedLabels,workspaceId:this.workspaceId,disabled:this.bulkRunning}:null},bulkNext(){const t=this.items.filter(e=>this.picked.includes(e.positionId)).map(e=>this.nextStepOf(e));if(!t.length||t.some(e=>!e||e.reasonRequired))return t.length?null:this.anyNext;const[i]=t;return t.every(e=>e.next.label===i.next.label&&e.next.final===i.next.final)?i.next:null},anyNext(){const t=this.items.map(i=>this.nextStepOf(i)).find(Boolean);return t?t.next:null}},watch:{stationId(){this.items=[],this.total=0,this.loaded=!1,this.page=1,this.limit=d,this.picked=[],this.term="",this.selected=null,this.load(),this.loadStation()}},created(){this.load(),this.loadStation(),this.offMoved=g(()=>{this.picked=[],this.load()})},beforeUnmount(){var t;window.clearTimeout(this.searchTimer),(t=this.offMoved)==null||t.call(this)},methods:{dueState(t){const i=h(t).kind;return i==="overdue"?"err":["today","tomorrow"].includes(i)?"warn":"off"},dueLabel(t){const{kind:i,days:e}=h(t),o=m(t);return this.$tc(`ld-ordo-station.queue.due.${i}`,0,{date:o,days:Math.abs(e??0)})},async load(){var i;const t=this.stationId;this.loading=!0,this.error=null;try{const{data:e}=await this.httpClient.get(`/_action/ld-ordo/station/${t}/positions`,{headers:r(),params:{page:this.page,limit:this.limit,term:this.term||void 0,sort:this.sortByDue?"dueDate":void 0}});if(t!==this.stationId)return;this.items=Array.isArray(e==null?void 0:e.positions)?e.positions:Object.values((e==null?void 0:e.positions)||{}),this.total=Number((e==null?void 0:e.total)||0),this.picked=this.picked.filter(o=>this.items.some(s=>s.positionId===o)),this.loadActions()}catch(e){if(t!==this.stationId)return;this.items=[],this.total=0,this.error=((i=e==null?void 0:e.response)==null?void 0:i.status)===404?this.$tc("ld-ordo-station.queue.notFound"):l(e,this.$tc("ld-ordo-station.queue.error"))}finally{t===this.stationId&&(this.loading=!1,this.loaded=!0)}},async loadActions(){const t=[...new Set(this.items.map(s=>s.ordoOrderId).filter(Boolean))],i={},e=[...t],o=async()=>{for(;e.length;){const s=e.shift();try{const{data:a}=await this.httpClient.get(`/_action/ld-ordo/order/${s}/actions`,{headers:r()});i[s]=(a==null?void 0:a.positions)||{}}catch{i[s]={}}}};await Promise.all([o(),o(),o()]),this.actionsByOrder=i},boxOf(t){return I(t,{positionId:t.positionId,label:t.positionNumber||t.label||"",workspaceId:this.workspaceId,fallback:this.canMove})},flagsOf(t){return w(t,(i,e)=>this.$tc(i,e,{count:e}))},nextStepOf(t){var o,s,a;const i=(((s=(o=this.actionsByOrder[t.ordoOrderId])==null?void 0:o[t.positionId])==null?void 0:s.actions)||[]).find(n=>n.key==="forward");if(!i)return null;const e=i.next||{};return{next:{label:f(e.label,((a=Shopware.State.get("session"))==null?void 0:a.currentLocale)||"de-DE")||this.$tc("ld-ordo.nextStep.nextStation"),final:!!e.final,stationIds:e.stationIds||[]},reasonRequired:!!i.reasonRequired}},async forward(t,{reason:i}={}){if(!this.busy){this.busy=t.positionId;try{await this.httpClient.post(`/_action/ld-ordo/position/${t.positionId}/action/forward`,{reason:i||void 0},{headers:r()}),this.createNotificationSuccess({message:this.$tc("ld-ordo.workspace.actionDone",0,{position:t.positionNumber||t.label})}),await this.load()}catch(e){this.createNotificationError({message:l(e,this.$tc("ld-ordo-station.queue.error"))})}finally{this.busy=null}}},async forwardPicked(){const t=this.items.filter(o=>this.picked.includes(o.positionId));if(!t.length||this.bulkRunning)return;this.bulkRunning=!0;let i=0;const e=[];for(const o of t)try{await this.httpClient.post(`/_action/ld-ordo/position/${o.positionId}/action/forward`,{},{headers:r()}),i+=1}catch(s){e.push(`${o.positionNumber||o.label}: ${l(s,this.$tc("ld-ordo-station.queue.error"))}`)}this.bulkRunning=!1,this.picked=[],i&&this.createNotificationSuccess({message:this.$tc("ld-ordo.workspace.bulk.result",0,{done:i,rejected:e.length})}),e.forEach(o=>this.createNotificationError({message:o})),await this.load()},loadMore(){this.limit=this.page*this.limit+d,this.page=1,this.load()},async loadStation(){var t,i;try{const e=await p.mine(),o=((i=(t=this.$route)==null?void 0:t.query)==null?void 0:i.ws)||null,s=[];((e==null?void 0:e.workspaces)||[]).forEach(n=>(n.stations||[]).forEach(c=>{c.id===this.stationId&&s.push({workspace:n,station:c})}));const a=s.find(n=>n.workspace.id===o)||s[0]||null;this.station=(a==null?void 0:a.station)||null,this.workspaceId=(a==null?void 0:a.workspace.id)||null,this.mayMoveHere=s.some(n=>n.workspace.mode==="edit")}catch{this.station=null,this.mayMoveHere=!1}},onTool(t){t==="supplier-order"&&this.selectedItem&&this.$router.push(this.fileRoute(this.selectedItem))},onSearch(t){if(this.term=t||"",window.clearTimeout(this.searchTimer),k(this.term)){this.searchTimer=window.setTimeout(()=>this.$router.push(b(this.term)).catch(()=>{}),300);return}this.searchTimer=window.setTimeout(()=>{this.page=1,this.load()},300)},go(t){this.page=t,this.selected=null,this.load()},async onChanged(){await this.load(),this.selectedItem||(this.selected=null)},openTask({ordoOrderId:t,positionId:i}){this.$router.push(this.fileRoute({ordoOrderId:t,positionId:i||null}))},onTaskChanged(){this.load()},fileRoute(t){const i={ordoPosition:t.positionId,station:this.stationId};return this.workspaceId&&(i.ws=this.workspaceId),{name:"ld.ordo.workspaceOrder",params:{area:Object.keys(u).find(o=>Shopware.Service("acl").can(u[o].privilege))||"service",id:t.ordoOrderId},query:{...i,position:t.positionId}}},stateName(t){const i=`ld-ordo.states.${t}`;return this.$te(i)?this.$tc(i):t},stateKind(t){return t.state==="on_hold"||t.offPath?"warn":["delivered","cancelled","completed"].includes(t.state)?"off":"ok"}}};export{B as default};
