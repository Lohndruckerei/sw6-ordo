import{a as p}from"./station-api-D-VFP-k_.js";import{u as d,v as n,y as l}from"./ld-ordo-ByHIDsuz.js";import{l as h}from"./path-BqqKGi2Q.js";import{h as m}from"./urgency-BlHcfqBd.js";const u=8,f=10,w=10,S={template:`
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
            <p class="ldd-muted">{{ $tc('ld-ordo-insight.myTasks.empty') }}</p>
        </template>
    </ldd-work-list>
</div>`,mixins:[Shopware.Mixin.getByName("notification")],data(){return{items:[],actionsByOrder:{},loading:!1,loaded:!1,error:null,busy:null,limit:10}},computed:{httpClient(){return Shopware.Application.getContainer("init").httpClient},shown(){return this.items.slice(0,this.limit)}},created(){this.load()},methods:{async load(){this.loading=!0,this.error=null;try{const t=await p.mine(),i=[],o=new Set;((t==null?void 0:t.workspaces)||[]).filter(e=>e.mode==="edit").forEach(e=>(e.stations||[]).forEach(s=>{(s.plugin||"ordo")==="ordo"&&s.kind!=="list"&&!o.has(s.id)&&(o.add(s.id),i.push({...s,workspaceId:e.id}))}));const a=await this.pooled(i.slice(0,u),async e=>{const{data:s}=await this.httpClient.get(`/_action/ld-ordo/station/${e.id}/positions`,{headers:n(),params:{page:1,limit:f,sort:"dueDate"}});return(Array.isArray(s==null?void 0:s.positions)?s.positions:Object.values((s==null?void 0:s.positions)||{})).map(c=>({...c,stationId:e.id,stationName:e.shortName||e.name,stationIcon:e.icon,workspaceId:e.workspaceId}))}),r=new Map;a.flat().forEach(e=>{r.has(e.positionId)||r.set(e.positionId,e)}),this.items=[...r.values()].map(e=>({...e,due:e.dueDate||null})).sort(m),await this.loadActions()}catch(t){this.items=[],this.error=l(t,this.$tc("ld-ordo-insight.widgets.failedText"))}finally{this.loading=!1,this.loaded=!0}},async pooled(t,i){const o=[...t],a=[],r=async()=>{for(;o.length;){const e=o.shift();try{a.push(await i(e))}catch{a.push([])}}};return await Promise.all([r(),r(),r()]),a},async loadActions(){const t=[...new Set(this.items.slice(0,20).map(o=>o.ordoOrderId).filter(Boolean))].slice(0,w),i=await this.pooled(t,async o=>{const{data:a}=await this.httpClient.get(`/_action/ld-ordo/order/${o}/actions`,{headers:n()});return[[o,(a==null?void 0:a.positions)||{}]]});this.actionsByOrder=Object.fromEntries(i.flat())},nextStepOf(t){var a,r,e;const i=(((r=(a=this.actionsByOrder[t.ordoOrderId])==null?void 0:a[t.positionId])==null?void 0:r.actions)||[]).find(s=>s.key==="forward");if(!i)return null;const o=i.next||{};return{next:{label:h(o.label,((e=Shopware.State.get("session"))==null?void 0:e.currentLocale)||"de-DE")||this.$tc("ld-ordo.nextStep.nextStation"),final:!!o.final},reasonRequired:!!i.reasonRequired}},async forward(t,{reason:i}={}){if(!this.busy){this.busy=t.positionId;try{await this.httpClient.post(`/_action/ld-ordo/position/${t.positionId}/action/forward`,{reason:i||void 0},{headers:n()}),this.createNotificationSuccess({message:this.$tc("ld-ordo.workspace.actionDone",0,{position:t.positionNumber||t.label})}),await this.load()}catch(o){this.createNotificationError({message:l(o,this.$tc("ld-ordo-insight.widgets.failedText"))})}finally{this.busy=null}}},openFile(t){const i=Object.keys(d).find(a=>Shopware.Service("acl").can(d[a].privilege))||"service",o={position:t.positionId,ordoPosition:t.positionId,station:t.stationId,ws:t.workspaceId};this.$router.push({name:"ld.ordo.workspaceOrder",params:{area:i,id:t.ordoOrderId},query:o}).catch(()=>{})},stateName(t){const i=`ld-ordo.states.${t}`;return this.$te(i)?this.$tc(i):t},stateKind(t){return t.state==="on_hold"||t.offPath?"warn":"ok"}}};export{S as default};
