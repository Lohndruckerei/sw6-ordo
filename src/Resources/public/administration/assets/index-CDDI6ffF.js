import{a as f}from"./station-api-CWulGApk.js";import{u as h,v as p,y as m,H as I}from"./ld-ordo-BPqMzZDr.js";import{l as k}from"./path-BqqKGi2Q.js";import{h as g}from"./urgency-De2CZLLI.js";const w=8,y=10,S=10,N={template:`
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
            <p class="ldd-muted">{{ $tc(others.length ? 'ld-ordo-insight.myTasks.emptyOrdo' : 'ld-ordo-insight.myTasks.empty') }}</p>
        </template>
    </ldd-work-list>
    <!-- G-5: Arbeit an Stationen anderer Plugins (und „Mir zugewiesen“) wie in „Jetzt zu tun“, mit Sprung dorthin -->
    <div v-if="others.length" class="lo-my-tasks__others">
        <p class="ldd-muted">{{ $tc('ld-ordo-insight.myTasks.others') }}</p>
        <ul>
            <li v-for="row in others" :key="row.stationId || row.label">
                <router-link v-if="row.to" :to="row.to">{{ row.label }}</router-link>
                <span v-else>{{ row.label }}</span>
                <b class="lo-my-tasks__count" :class="{ 'is--warn': row.warn }">{{ row.value }}</b>
            </li>
        </ul>
    </div>
</div>`,props:{others:{type:Array,required:!1,default:()=>[]},workspaceId:{type:String,required:!1,default:null}},inject:["repositoryFactory"],mixins:[Shopware.Mixin.getByName("notification")],data(){return{items:[],actionsByOrder:{},loading:!1,loaded:!1,error:null,busy:null,limit:10}},computed:{httpClient(){return Shopware.Application.getContainer("init").httpClient},shown(){return this.items.slice(0,this.limit)}},created(){this.load()},methods:{async load(){this.loading=!0,this.error=null;try{const t=await f.mine(),s=[],e=[],r=new Set;((t==null?void 0:t.workspaces)||[]).filter(o=>o.mode==="edit"&&(!this.workspaceId||o.id===this.workspaceId)).forEach(o=>(o.stations||[]).forEach(i=>{(i.plugin||"ordo")==="ordo"&&i.kind!=="list"&&!r.has(i.id)&&(r.add(i.id),s.push({...i,workspaceId:o.id}),i.typeKey==="ordo.tasks"&&e.push({...i,workspaceId:o.id}))}));const a=await this.pooled(s.slice(0,w),async o=>{const{data:i}=await this.httpClient.get(`/_action/ld-ordo/station/${o.id}/positions`,{headers:p(),params:{page:1,limit:y,sort:"dueDate"}});return(Array.isArray(i==null?void 0:i.positions)?i.positions:Object.values((i==null?void 0:i.positions)||{})).map(l=>({...l,stationId:o.id,stationName:o.shortName||o.name,stationIcon:o.icon,workspaceId:o.workspaceId}))}),n=new Map;a.flat().forEach(o=>{n.has(o.positionId)||n.set(o.positionId,o)});const d=await this.loadTasks(e);this.items=[...n.values(),...d].map(o=>({...o,due:o.dueDate||null})).sort(g),await this.loadActions()}catch(t){this.items=[],this.error=m(t,this.$tc("ld-ordo-insight.widgets.failedText"))}finally{this.loading=!1,this.loaded=!0}},async loadTasks(t){const s=await this.pooled(t.slice(0,w),async r=>{var o;const a=new Shopware.Data.Criteria(1,y);a.addFilter(Shopware.Data.Criteria.equals("status","open")),a.addFilter(Shopware.Data.Criteria.equals("positionId",null)),a.addFilter(Shopware.Data.Criteria.not("AND",[Shopware.Data.Criteria.equals("ordoOrderId",null)])),a.addFilter(Shopware.Data.Criteria.multi("OR",[Shopware.Data.Criteria.equals("snoozedUntil",null),Shopware.Data.Criteria.range("snoozedUntil",{lte:new Date().toISOString()})]));const n=(o=r.config)==null?void 0:o.workspaceId;return typeof n=="string"&&n&&a.addFilter(Shopware.Data.Criteria.equals("workspaceId",n)),a.addAssociation("ordoOrder.order.orderCustomer"),a.addSorting(Shopware.Data.Criteria.sort("createdAt","ASC")),[...await this.repositoryFactory.create("ld_ordo_task").search(a)].map(i=>this.taskItem(i,r))}),e=new Map;return s.flat().forEach(r=>e.has(r.positionId)||e.set(r.positionId,r)),[...e.values()]},taskItem(t,s){var o,i,c,l,u;const e=((o=t.ordoOrder)==null?void 0:o.order)||null,r=e!=null&&e.orderCustomer?[e.orderCustomer.company,[e.orderCustomer.firstName,e.orderCustomer.lastName].filter(Boolean).join(" ")].filter(Boolean).join(" · "):"",a=`ld-ordo.tasks.types.${I(t.type,t.data)}`,n=this.$te(a)?this.$tc(a):t.type,d=((i=t.data)==null?void 0:i.supplier)||((c=t.data)==null?void 0:c.message)||((l=t.data)==null?void 0:l.errorText)||"";return{positionId:`task-${t.id}`,isTask:!0,taskId:t.id,ordoOrderId:t.ordoOrderId,positionNumber:(e==null?void 0:e.orderNumber)||((u=t.data)==null?void 0:u.orderNumber)||"",customer:r,dueDate:t.dueAt||null,label:d?`${n} · ${d}`:n,stationId:s.id,stationName:s.shortName||s.name,stationIcon:s.icon,workspaceId:s.workspaceId}},async pooled(t,s){const e=[...t],r=[],a=async()=>{for(;e.length;){const n=e.shift();try{r.push(await s(n))}catch{r.push([])}}};return await Promise.all([a(),a(),a()]),r},async loadActions(){const t=[...new Set(this.items.slice(0,20).map(e=>e.ordoOrderId).filter(Boolean))].slice(0,S),s=await this.pooled(t,async e=>{const{data:r}=await this.httpClient.get(`/_action/ld-ordo/order/${e}/actions`,{headers:p()});return[[e,(r==null?void 0:r.positions)||{}]]});this.actionsByOrder=Object.fromEntries(s.flat())},nextStepOf(t){var r,a,n;if(t.isTask)return null;const s=(((a=(r=this.actionsByOrder[t.ordoOrderId])==null?void 0:r[t.positionId])==null?void 0:a.actions)||[]).find(d=>d.key==="forward");if(!s)return null;const e=s.next||{};return{next:{label:k(e.label,((n=Shopware.State.get("session"))==null?void 0:n.currentLocale)||"de-DE")||this.$tc("ld-ordo.nextStep.nextStation"),final:!!e.final},reasonRequired:!!s.reasonRequired}},async forward(t,{reason:s}={}){if(!this.busy){this.busy=t.positionId;try{await this.httpClient.post(`/_action/ld-ordo/position/${t.positionId}/action/forward`,{reason:s||void 0},{headers:p()}),this.createNotificationSuccess({message:this.$tc("ld-ordo.workspace.actionDone",0,{position:t.positionNumber||t.label})}),await this.load()}catch(e){this.createNotificationError({message:m(e,this.$tc("ld-ordo-insight.widgets.failedText"))})}finally{this.busy=null}}},openFile(t){const s=Object.keys(h).find(r=>Shopware.Service("acl").can(h[r].privilege))||"service",e=t.isTask?{station:t.stationId,ws:t.workspaceId}:{position:t.positionId,ordoPosition:t.positionId,station:t.stationId,ws:t.workspaceId};this.$router.push({name:"ld.ordo.workspaceOrder",params:{area:s,id:t.ordoOrderId},query:e}).catch(()=>{})},stateName(t){const s=`ld-ordo.states.${t}`;return this.$te(s)?this.$tc(s):t},stateKind(t){return t.isTask?t.dueDate&&new Date(t.dueDate)<new Date?"warn":"ok":t.state==="on_hold"||t.offPath?"warn":"ok"}}};export{N as default};
