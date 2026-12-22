import{a as p}from"./station-api-BfIvMZnn.js";import{u as l,v as n,y as d}from"./ld-ordo-CBAfxxUT.js";import{l as h}from"./path-BqqKGi2Q.js";import{h as u}from"./urgency-CP4_W9N7.js";const m=8,w=10,f=10,S={template:`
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
                :status="{ state: stateKind(item), label: stateName(item.state) }"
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
</div>`,props:{others:{type:Array,required:!1,default:()=>[]},workspaceId:{type:String,required:!1,default:null}},mixins:[Shopware.Mixin.getByName("notification")],data(){return{items:[],actionsByOrder:{},loading:!1,loaded:!1,error:null,busy:null,limit:10}},computed:{httpClient(){return Shopware.Application.getContainer("init").httpClient},shown(){return this.items.slice(0,this.limit)}},created(){this.load()},methods:{async load(){this.loading=!0,this.error=null;try{const t=await p.mine(),s=[],i=new Set;((t==null?void 0:t.workspaces)||[]).filter(e=>e.mode==="edit"&&(!this.workspaceId||e.id===this.workspaceId)).forEach(e=>(e.stations||[]).forEach(o=>{(o.plugin||"ordo")==="ordo"&&o.kind!=="list"&&!i.has(o.id)&&(i.add(o.id),s.push({...o,workspaceId:e.id}))}));const r=await this.pooled(s.slice(0,m),async e=>{const{data:o}=await this.httpClient.get(`/_action/ld-ordo/station/${e.id}/positions`,{headers:n(),params:{page:1,limit:w,sort:"dueDate"}});return(Array.isArray(o==null?void 0:o.positions)?o.positions:Object.values((o==null?void 0:o.positions)||{})).map(c=>({...c,stationId:e.id,stationName:e.shortName||e.name,stationIcon:e.icon,workspaceId:e.workspaceId}))}),a=new Map;r.flat().forEach(e=>{a.has(e.positionId)||a.set(e.positionId,e)}),this.items=[...a.values()].map(e=>({...e,due:e.dueDate||null})).sort(u),await this.loadActions()}catch(t){this.items=[],this.error=d(t,this.$tc("ld-ordo-insight.widgets.failedText"))}finally{this.loading=!1,this.loaded=!0}},async pooled(t,s){const i=[...t],r=[],a=async()=>{for(;i.length;){const e=i.shift();try{r.push(await s(e))}catch{r.push([])}}};return await Promise.all([a(),a(),a()]),r},async loadActions(){const t=[...new Set(this.items.slice(0,20).map(i=>i.ordoOrderId).filter(Boolean))].slice(0,f),s=await this.pooled(t,async i=>{const{data:r}=await this.httpClient.get(`/_action/ld-ordo/order/${i}/actions`,{headers:n()});return[[i,(r==null?void 0:r.positions)||{}]]});this.actionsByOrder=Object.fromEntries(s.flat())},nextStepOf(t){var r,a,e;const s=(((a=(r=this.actionsByOrder[t.ordoOrderId])==null?void 0:r[t.positionId])==null?void 0:a.actions)||[]).find(o=>o.key==="forward");if(!s)return null;const i=s.next||{};return{next:{label:h(i.label,((e=Shopware.State.get("session"))==null?void 0:e.currentLocale)||"de-DE")||this.$tc("ld-ordo.nextStep.nextStation"),final:!!i.final},reasonRequired:!!s.reasonRequired}},async forward(t,{reason:s}={}){if(!this.busy){this.busy=t.positionId;try{await this.httpClient.post(`/_action/ld-ordo/position/${t.positionId}/action/forward`,{reason:s||void 0},{headers:n()}),this.createNotificationSuccess({message:this.$tc("ld-ordo.workspace.actionDone",0,{position:t.positionNumber||t.label})}),await this.load()}catch(i){this.createNotificationError({message:d(i,this.$tc("ld-ordo-insight.widgets.failedText"))})}finally{this.busy=null}}},openFile(t){const s=Object.keys(l).find(r=>Shopware.Service("acl").can(l[r].privilege))||"service",i={position:t.positionId,ordoPosition:t.positionId,station:t.stationId,ws:t.workspaceId};this.$router.push({name:"ld.ordo.workspaceOrder",params:{area:s,id:t.ordoOrderId},query:i}).catch(()=>{})},stateName(t){const s=`ld-ordo.states.${t}`;return this.$te(s)?this.$tc(s):t},stateKind(t){return t.state==="on_hold"||t.offPath?"warn":"ok"}}};export{S as default};
