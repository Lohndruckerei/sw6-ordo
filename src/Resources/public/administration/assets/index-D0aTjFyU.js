import{a as p}from"./station-api-ByI8rJr7.js";import{u as l,v as n,y as d}from"./ld-ordo-D-SCnFdq.js";import{l as h}from"./path-BqqKGi2Q.js";import{h as u}from"./urgency-CpEueTvd.js";const m=8,w=10,f=10,S={template:`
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
</div>`,props:{others:{type:Array,required:!1,default:()=>[]}},mixins:[Shopware.Mixin.getByName("notification")],data(){return{items:[],actionsByOrder:{},loading:!1,loaded:!1,error:null,busy:null,limit:10}},computed:{httpClient(){return Shopware.Application.getContainer("init").httpClient},shown(){return this.items.slice(0,this.limit)}},created(){this.load()},methods:{async load(){this.loading=!0,this.error=null;try{const t=await p.mine(),o=[],s=new Set;((t==null?void 0:t.workspaces)||[]).filter(e=>e.mode==="edit").forEach(e=>(e.stations||[]).forEach(i=>{(i.plugin||"ordo")==="ordo"&&i.kind!=="list"&&!s.has(i.id)&&(s.add(i.id),o.push({...i,workspaceId:e.id}))}));const a=await this.pooled(o.slice(0,m),async e=>{const{data:i}=await this.httpClient.get(`/_action/ld-ordo/station/${e.id}/positions`,{headers:n(),params:{page:1,limit:w,sort:"dueDate"}});return(Array.isArray(i==null?void 0:i.positions)?i.positions:Object.values((i==null?void 0:i.positions)||{})).map(c=>({...c,stationId:e.id,stationName:e.shortName||e.name,stationIcon:e.icon,workspaceId:e.workspaceId}))}),r=new Map;a.flat().forEach(e=>{r.has(e.positionId)||r.set(e.positionId,e)}),this.items=[...r.values()].map(e=>({...e,due:e.dueDate||null})).sort(u),await this.loadActions()}catch(t){this.items=[],this.error=d(t,this.$tc("ld-ordo-insight.widgets.failedText"))}finally{this.loading=!1,this.loaded=!0}},async pooled(t,o){const s=[...t],a=[],r=async()=>{for(;s.length;){const e=s.shift();try{a.push(await o(e))}catch{a.push([])}}};return await Promise.all([r(),r(),r()]),a},async loadActions(){const t=[...new Set(this.items.slice(0,20).map(s=>s.ordoOrderId).filter(Boolean))].slice(0,f),o=await this.pooled(t,async s=>{const{data:a}=await this.httpClient.get(`/_action/ld-ordo/order/${s}/actions`,{headers:n()});return[[s,(a==null?void 0:a.positions)||{}]]});this.actionsByOrder=Object.fromEntries(o.flat())},nextStepOf(t){var a,r,e;const o=(((r=(a=this.actionsByOrder[t.ordoOrderId])==null?void 0:a[t.positionId])==null?void 0:r.actions)||[]).find(i=>i.key==="forward");if(!o)return null;const s=o.next||{};return{next:{label:h(s.label,((e=Shopware.State.get("session"))==null?void 0:e.currentLocale)||"de-DE")||this.$tc("ld-ordo.nextStep.nextStation"),final:!!s.final},reasonRequired:!!o.reasonRequired}},async forward(t,{reason:o}={}){if(!this.busy){this.busy=t.positionId;try{await this.httpClient.post(`/_action/ld-ordo/position/${t.positionId}/action/forward`,{reason:o||void 0},{headers:n()}),this.createNotificationSuccess({message:this.$tc("ld-ordo.workspace.actionDone",0,{position:t.positionNumber||t.label})}),await this.load()}catch(s){this.createNotificationError({message:d(s,this.$tc("ld-ordo-insight.widgets.failedText"))})}finally{this.busy=null}}},openFile(t){const o=Object.keys(l).find(a=>Shopware.Service("acl").can(l[a].privilege))||"service",s={position:t.positionId,ordoPosition:t.positionId,station:t.stationId,ws:t.workspaceId};this.$router.push({name:"ld.ordo.workspaceOrder",params:{area:o,id:t.ordoOrderId},query:s}).catch(()=>{})},stateName(t){const o=`ld-ordo.states.${t}`;return this.$te(o)?this.$tc(o):t},stateKind(t){return t.state==="on_hold"||t.offPath?"warn":"ok"}}};export{S as default};
