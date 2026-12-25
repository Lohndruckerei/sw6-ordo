import{a as I}from"./station-api-NYGQvmQ0.js";import{x as m,y as p,n as w,I as k}from"./ld-ordo-DrACa258.js";import{l as g}from"./path-BgKciKkx.js";import{h as S}from"./urgency-BVuM2GVl.js";import{w as b}from"./widget-model-vdk0HagP.js";import{o as v}from"./move-h1UE-2cA.js";import{p as O}from"./move-flags-Ci7YfP6b.js";import{b as T}from"./toolbox-c40IBtle.js";const f=8,y=10,C=10,F={template:`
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
                :move="moveOf(item).move"
                :move-button="moveOf(item).moveButton"
                :return-button="moveOf(item).returnButton"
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
</div>`,props:{others:{type:Array,required:!1,default:()=>[]},workspaceId:{type:String,required:!1,default:null}},inject:["repositoryFactory"],mixins:[Shopware.Mixin.getByName("notification")],data(){return{items:[],cardStations:[],actionsByOrder:{},loading:!1,loaded:!1,error:null,busy:null,limit:10}},computed:{httpClient(){return Shopware.Application.getContainer("init").httpClient},shown(){return this.items.slice(0,this.limit)},otherRows(){return this.loaded?b(this.others,this.cardStations):[]}},created(){this.load(),this.offMoved=v(()=>this.load())},beforeUnmount(){var t;(t=this.offMoved)==null||t.call(this)},methods:{async load(){this.loading=!0,this.error=null;try{const t=await I.mine(),o=[],e=[],a=new Set;((t==null?void 0:t.workspaces)||[]).filter(s=>s.mode==="edit"&&(!this.workspaceId||s.id===this.workspaceId)).forEach(s=>(s.stations||[]).forEach(i=>{(i.plugin||"ordo")==="ordo"&&i.kind!=="list"&&!a.has(i.id)&&(a.add(i.id),o.push({...i,workspaceId:s.id}),i.typeKey==="ordo.tasks"&&e.push({...i,workspaceId:s.id}))}));const r=await this.pooled(o.slice(0,f),async s=>{const{data:i}=await this.httpClient.get(`/_action/ld-ordo/station/${s.id}/positions`,{headers:p(),params:{page:1,limit:y,sort:"dueDate"}});return(Array.isArray(i==null?void 0:i.positions)?i.positions:Object.values((i==null?void 0:i.positions)||{})).filter(l=>l.todo!==!1).map(l=>({...l,stationId:s.id,stationName:s.shortName||s.name,stationIcon:s.icon,workspaceId:s.workspaceId}))}),n=new Map;r.flat().forEach(s=>{n.has(s.positionId)||n.set(s.positionId,s)});const d=await this.loadTasks(e);this.cardStations=[...new Set([...r.flat(),...d].map(s=>s.stationId))],this.items=[...n.values(),...d].map(s=>({...s,due:s.dueDate||null})).sort(S),await this.loadActions()}catch(t){this.items=[],this.cardStations=[],this.error=w(t,this.$tc("ld-ordo-insight.widgets.failedText"))}finally{this.loading=!1,this.loaded=!0}},async loadTasks(t){const o=await this.pooled(t.slice(0,f),async a=>{var s;const r=new Shopware.Data.Criteria(1,y);r.addFilter(Shopware.Data.Criteria.equals("status","open")),r.addFilter(Shopware.Data.Criteria.equals("positionId",null)),r.addFilter(Shopware.Data.Criteria.not("AND",[Shopware.Data.Criteria.equals("ordoOrderId",null)])),r.addFilter(Shopware.Data.Criteria.multi("OR",[Shopware.Data.Criteria.equals("snoozedUntil",null),Shopware.Data.Criteria.range("snoozedUntil",{lte:new Date().toISOString()})]));const n=(s=a.config)==null?void 0:s.workspaceId;return typeof n=="string"&&n&&r.addFilter(Shopware.Data.Criteria.equals("workspaceId",n)),r.addAssociation("ordoOrder.order.orderCustomer"),r.addSorting(Shopware.Data.Criteria.sort("createdAt","ASC")),[...await this.repositoryFactory.create("ld_ordo_task").search(r)].map(i=>this.taskItem(i,a))}),e=new Map;return o.flat().forEach(a=>e.has(a.positionId)||e.set(a.positionId,a)),[...e.values()]},taskItem(t,o){var s,i,c,l,u,h;const e=((s=t.ordoOrder)==null?void 0:s.order)||null,a=e!=null&&e.orderCustomer?[e.orderCustomer.company,[e.orderCustomer.firstName,e.orderCustomer.lastName].filter(Boolean).join(" ")].filter(Boolean).join(" · "):"",r=`ld-ordo.tasks.types.${k(t.type,t.data)}`,n=this.$te(r)?this.$tc(r):t.type,d=((i=t.data)==null?void 0:i.supplier)||((c=t.data)==null?void 0:c.message)||((l=t.data)==null?void 0:l.text)||((u=t.data)==null?void 0:u.errorText)||"";return{positionId:`task-${t.id}`,isTask:!0,taskId:t.id,ordoOrderId:t.ordoOrderId,positionNumber:(e==null?void 0:e.orderNumber)||((h=t.data)==null?void 0:h.orderNumber)||"",customer:a,dueDate:t.dueAt||null,label:d?`${n} · ${d}`:n,stationId:o.id,stationName:o.shortName||o.name,stationIcon:o.icon,workspaceId:o.workspaceId}},async pooled(t,o){const e=[...t],a=[],r=async()=>{for(;e.length;){const n=e.shift();try{a.push(await o(n))}catch{a.push([])}}};return await Promise.all([r(),r(),r()]),a},async loadActions(){const t=[...new Set(this.items.slice(0,20).map(e=>e.ordoOrderId).filter(Boolean))].slice(0,C),o=await this.pooled(t,async e=>{const{data:a}=await this.httpClient.get(`/_action/ld-ordo/order/${e}/actions`,{headers:p()});return[[e,(a==null?void 0:a.positions)||{}]]});this.actionsByOrder=Object.fromEntries(o.flat())},moveOf(t){var o;return T(t.isTask?null:t,{positionId:t.isTask?null:t.positionId,label:t.positionNumber||t.label||"",workspaceId:t.workspaceId||null,fallback:!!((o=Shopware.Service("acl"))!=null&&o.can("ld_ordo.move"))})},flagsOf(t){return O(t,(o,e)=>this.$tc(o,e,{count:e}))},nextStepOf(t){var a,r,n;if(t.isTask)return null;const o=(((r=(a=this.actionsByOrder[t.ordoOrderId])==null?void 0:a[t.positionId])==null?void 0:r.actions)||[]).find(d=>d.key==="forward");if(!o)return null;const e=o.next||{};return{next:{label:g(e.label,((n=Shopware.State.get("session"))==null?void 0:n.currentLocale)||"de-DE")||this.$tc("ld-ordo.nextStep.nextStation"),final:!!e.final},reasonRequired:!!o.reasonRequired}},async forward(t,{reason:o}={}){if(!this.busy){this.busy=t.positionId;try{await this.httpClient.post(`/_action/ld-ordo/position/${t.positionId}/action/forward`,{reason:o||void 0},{headers:p()}),this.createNotificationSuccess({message:this.$tc("ld-ordo.workspace.actionDone",0,{position:t.positionNumber||t.label})}),await this.load()}catch(e){this.createNotificationError({message:w(e,this.$tc("ld-ordo-insight.widgets.failedText"))})}finally{this.busy=null}}},openFile(t){const o=Object.keys(m).find(a=>Shopware.Service("acl").can(m[a].privilege))||"service",e=t.isTask?{station:t.stationId,ws:t.workspaceId}:{position:t.positionId,ordoPosition:t.positionId,station:t.stationId,ws:t.workspaceId};this.$router.push({name:"ld.ordo.workspaceOrder",params:{area:o,id:t.ordoOrderId},query:e}).catch(()=>{})},stateName(t){const o=`ld-ordo.states.${t}`;return this.$te(o)?this.$tc(o):t},stateKind(t){return t.isTask?t.dueDate&&new Date(t.dueDate)<new Date?"warn":"ok":t.state==="on_hold"||t.offPath?"warn":"ok"}}};export{F as default};
