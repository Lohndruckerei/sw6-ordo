import{a as y}from"./station-api-C94SDrvD.js";import{x as h,y as p,n as m,I}from"./ld-ordo-CFlk1Tnz.js";import{l as k}from"./path-C3nacGCu.js";import{h as g}from"./urgency-D8cUTbua.js";import{w as S}from"./widget-model-CHsN5G-8.js";import{o as b}from"./move-D2y5zaGY.js";import{p as v}from"./move-flags-Ci7YfP6b.js";const w=8,f=10,O=10,_={template:`
<div class="lo-my-tasks" @click.stop>
    <sw-skeleton v-if="loading && !loaded" />
    <p v-else-if="error" class="ldd-muted">{{ error }}</p>
    <ldd-work-list v-else :items="shown" item-key="positionId" :total="items.length" :limit="Math.max(items.length, 1)" :loading="loading" @more="limit += 10">
        <template #card="{ item }">
            <ldd-work-card
                dense
                openable
                :number="item.positionNumber || '–'"
                :customer="item.customer || ''"
                :due="item.dueDate || null"
                :status="{ state: stateKind(item), label: item.isTask ? $tc('ld-ordo-insight.myTasks.task') : stateName(item.state) }"
                :next-step="nextStepOf(item)"
                :move="moveOf(item)"
                :move-in="item.isTask ? null : (item.moveIn || null)"
                :flags="item.isTask ? [] : flagsOf(item)"
                :busy="busy === item.positionId"
                @open="openFile(item)"
                @next="forward(item, $event)"
            >
                <template #chips>
                    <ldd-chip :label="item.stationName" :icon="item.stationIcon || null" />
                    <lo-deadline-status :deadline="item.deadline || null" quiet />
                </template>
                <template #content>{{ item.label }}</template>
            </ldd-work-card>
        </template>
        <template #empty>
            <p class="ldd-muted">{{ $tc(otherRows.length ? 'ld-ordo-insight.myTasks.emptyOrdo' : 'ld-ordo-insight.myTasks.empty') }}</p>
        </template>
    </ldd-work-list>
    <!-- G-5: Arbeit an Stationen anderer Plugins (und „Mir zugewiesen“) wie in „Jetzt zu tun“, mit Sprung dorthin -->
    <div v-if="otherRows.length" class="lo-my-tasks__others">
        <p class="ldd-muted">{{ $tc('ld-ordo-insight.myTasks.others') }}</p>
        <ul>
            <li v-for="row in otherRows" :key="row.stationId || row.label">
                <router-link v-if="row.to" :to="row.to">{{ row.label }}</router-link>
                <span v-else>{{ row.label }}</span>
                <b class="lo-my-tasks__count" :class="{ 'is--warn': row.warn }">{{ row.value }}</b>
            </li>
        </ul>
    </div>
</div>`,props:{others:{type:Array,required:!1,default:()=>[]},workspaceId:{type:String,required:!1,default:null}},inject:["repositoryFactory"],mixins:[Shopware.Mixin.getByName("notification")],data(){return{items:[],cardStations:[],actionsByOrder:{},loading:!1,loaded:!1,error:null,busy:null,limit:10}},computed:{httpClient(){return Shopware.Application.getContainer("init").httpClient},shown(){return this.items.slice(0,this.limit)},otherRows(){return this.loaded?S(this.others,this.cardStations):[]}},created(){this.load(),this.offMoved=b(()=>this.load())},beforeUnmount(){var t;(t=this.offMoved)==null||t.call(this)},methods:{async load(){this.loading=!0,this.error=null;try{const t=await y.mine(),o=[],e=[],i=new Set;((t==null?void 0:t.workspaces)||[]).filter(s=>s.mode==="edit"&&(!this.workspaceId||s.id===this.workspaceId)).forEach(s=>(s.stations||[]).forEach(r=>{(r.plugin||"ordo")==="ordo"&&r.kind!=="list"&&!i.has(r.id)&&(i.add(r.id),o.push({...r,workspaceId:s.id}),r.typeKey==="ordo.tasks"&&e.push({...r,workspaceId:s.id}))}));const a=await this.pooled(o.slice(0,w),async s=>{const{data:r}=await this.httpClient.get(`/_action/ld-ordo/station/${s.id}/positions`,{headers:p(),params:{page:1,limit:f,sort:"dueDate"}});return(Array.isArray(r==null?void 0:r.positions)?r.positions:Object.values((r==null?void 0:r.positions)||{})).filter(l=>l.todo!==!1).map(l=>({...l,stationId:s.id,stationName:s.shortName||s.name,stationIcon:s.icon,workspaceId:s.workspaceId}))}),n=new Map;a.flat().forEach(s=>{n.has(s.positionId)||n.set(s.positionId,s)});const d=await this.loadTasks(e);this.cardStations=[...new Set([...a.flat(),...d].map(s=>s.stationId))],this.items=[...n.values(),...d].map(s=>({...s,due:s.dueDate||null})).sort(g),await this.loadActions()}catch(t){this.items=[],this.cardStations=[],this.error=m(t,this.$tc("ld-ordo-insight.widgets.failedText"))}finally{this.loading=!1,this.loaded=!0}},async loadTasks(t){const o=await this.pooled(t.slice(0,w),async i=>{var s;const a=new Shopware.Data.Criteria(1,f);a.addFilter(Shopware.Data.Criteria.equals("status","open")),a.addFilter(Shopware.Data.Criteria.equals("positionId",null)),a.addFilter(Shopware.Data.Criteria.not("AND",[Shopware.Data.Criteria.equals("ordoOrderId",null)])),a.addFilter(Shopware.Data.Criteria.multi("OR",[Shopware.Data.Criteria.equals("snoozedUntil",null),Shopware.Data.Criteria.range("snoozedUntil",{lte:new Date().toISOString()})]));const n=(s=i.config)==null?void 0:s.workspaceId;return typeof n=="string"&&n&&a.addFilter(Shopware.Data.Criteria.equals("workspaceId",n)),a.addAssociation("ordoOrder.order.orderCustomer"),a.addSorting(Shopware.Data.Criteria.sort("createdAt","ASC")),[...await this.repositoryFactory.create("ld_ordo_task").search(a)].map(r=>this.taskItem(r,i))}),e=new Map;return o.flat().forEach(i=>e.has(i.positionId)||e.set(i.positionId,i)),[...e.values()]},taskItem(t,o){var s,r,c,l,u;const e=((s=t.ordoOrder)==null?void 0:s.order)||null,i=e!=null&&e.orderCustomer?[e.orderCustomer.company,[e.orderCustomer.firstName,e.orderCustomer.lastName].filter(Boolean).join(" ")].filter(Boolean).join(" · "):"",a=`ld-ordo.tasks.types.${I(t.type,t.data)}`,n=this.$te(a)?this.$tc(a):t.type,d=((r=t.data)==null?void 0:r.supplier)||((c=t.data)==null?void 0:c.message)||((l=t.data)==null?void 0:l.errorText)||"";return{positionId:`task-${t.id}`,isTask:!0,taskId:t.id,ordoOrderId:t.ordoOrderId,positionNumber:(e==null?void 0:e.orderNumber)||((u=t.data)==null?void 0:u.orderNumber)||"",customer:i,dueDate:t.dueAt||null,label:d?`${n} · ${d}`:n,stationId:o.id,stationName:o.shortName||o.name,stationIcon:o.icon,workspaceId:o.workspaceId}},async pooled(t,o){const e=[...t],i=[],a=async()=>{for(;e.length;){const n=e.shift();try{i.push(await o(n))}catch{i.push([])}}};return await Promise.all([a(),a(),a()]),i},async loadActions(){const t=[...new Set(this.items.slice(0,20).map(e=>e.ordoOrderId).filter(Boolean))].slice(0,O),o=await this.pooled(t,async e=>{const{data:i}=await this.httpClient.get(`/_action/ld-ordo/order/${e}/actions`,{headers:p()});return[[e,(i==null?void 0:i.positions)||{}]]});this.actionsByOrder=Object.fromEntries(o.flat())},moveOf(t){var o;return t.isTask||!((o=Shopware.Service("acl"))!=null&&o.can("ld_ordo.move"))?null:{positionIds:[t.positionId],labels:{[t.positionId]:t.positionNumber||t.label||""},workspaceId:t.workspaceId||null}},flagsOf(t){return v(t,(o,e)=>this.$tc(o,e,{count:e}))},nextStepOf(t){var i,a,n;if(t.isTask)return null;const o=(((a=(i=this.actionsByOrder[t.ordoOrderId])==null?void 0:i[t.positionId])==null?void 0:a.actions)||[]).find(d=>d.key==="forward");if(!o)return null;const e=o.next||{};return{next:{label:k(e.label,((n=Shopware.State.get("session"))==null?void 0:n.currentLocale)||"de-DE")||this.$tc("ld-ordo.nextStep.nextStation"),final:!!e.final},reasonRequired:!!o.reasonRequired}},async forward(t,{reason:o}={}){if(!this.busy){this.busy=t.positionId;try{await this.httpClient.post(`/_action/ld-ordo/position/${t.positionId}/action/forward`,{reason:o||void 0},{headers:p()}),this.createNotificationSuccess({message:this.$tc("ld-ordo.workspace.actionDone",0,{position:t.positionNumber||t.label})}),await this.load()}catch(e){this.createNotificationError({message:m(e,this.$tc("ld-ordo-insight.widgets.failedText"))})}finally{this.busy=null}}},openFile(t){const o=Object.keys(h).find(i=>Shopware.Service("acl").can(h[i].privilege))||"service",e=t.isTask?{station:t.stationId,ws:t.workspaceId}:{position:t.positionId,ordoPosition:t.positionId,station:t.stationId,ws:t.workspaceId};this.$router.push({name:"ld.ordo.workspaceOrder",params:{area:o,id:t.ordoOrderId},query:e}).catch(()=>{})},stateName(t){const o=`ld-ordo.states.${t}`;return this.$te(o)?this.$tc(o):t},stateKind(t){return t.isTask?t.dueDate&&new Date(t.dueDate)<new Date?"warn":"ok":t.state==="on_hold"||t.offPath?"warn":"ok"}}};export{_ as default};
