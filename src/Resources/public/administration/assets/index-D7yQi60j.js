import{M as p,d as S,C as h,a as A,s as _,p as R,A as u}from"./constants-Bcu8buSt.js";import{l as b}from"./complaint-DHOwGgn2.js";import{n as T,i as g,c as O}from"./scan-BIlm7BLf.js";const N=1440*60*1e3,f=["hold","cancel"];function w(t){var e,s,o,i,r;return b((s=(e=t==null?void 0:t.orderLineItem)==null?void 0:e.payload)==null?void 0:s.ldDeliveryDate)||b((r=(i=(o=t==null?void 0:t.ordoOrder)==null?void 0:o.order)==null?void 0:i.customFields)==null?void 0:r.ld_delivery_date)||null}function x(t){const e=s=>String(s).padStart(2,"0");return`${t.getFullYear()}-${e(t.getMonth()+1)}-${e(t.getDate())}`}function v(t,e=new Date){if(!t)return{kind:"none",days:null};const s=i=>new Date(`${i}T12:00:00`).getTime(),o=Math.round((s(t)-s(x(e)))/N);return o<0?{kind:"overdue",days:o}:o===0?{kind:"today",days:o}:{kind:o===1?"tomorrow":"later",days:o}}function F(t,e=new Date){const s={overdue:0,today:1,tomorrow:1,later:1,none:2};return t.map((o,i)=>{const r=w(o);return{position:o,index:i,day:r,rank:s[v(r,e).kind]}}).sort((o,i)=>o.rank-i.rank||(o.day&&i.day?o.day.localeCompare(i.day):0)||o.index-i.index).map(o=>o.position)}function y(t){return t==="hold"||String(t||"").startsWith(p)}function L(t,e,{complete:s=[],allow:o=()=>!0}={}){if(!t.length)return{actions:[],moves:[]};const i=t.map(n=>(e[n.id]||[]).filter(d=>o(n,d.action))),[r,...a]=i,c=r.filter(n=>a.every(d=>d.some(k=>k.action===n.action&&k.to===n.to))),m=n=>s.includes(n)?0:f.includes(n)?2+f.indexOf(n):1,$=c.filter(n=>!n.action.startsWith(p)).map((n,d)=>({...n,index:d})).sort((n,d)=>m(n.action)-m(d.action)||n.index-d.index).map(({action:n,to:d})=>({action:n,to:d})),I=c.filter(n=>n.action.startsWith(p));return{actions:$,moves:I}}function q(t,e){return e>1||y(t)||t==="cancel"}function C(t){var s,o,i;const e=t==null?void 0:t.response;return{status:(e==null?void 0:e.status)||null,detail:((i=(o=(s=e==null?void 0:e.data)==null?void 0:s.errors)==null?void 0:o[0])==null?void 0:i.detail)||null}}async function B(t,e,s=()=>{}){const o=[],i=[];for(const r of t){try{await e(r),o.push(r)}catch(a){i.push({position:r,...C(a)})}s(o.length+i.length)}return{done:o,rejected:i}}const{Mixin:D}=Shopware,{Criteria:l}=Shopware.Data,M={template:`
<lo-workspace-frame
    class="lo-workspace"
    route="ld.ordo.workspace"
    :title="$tc('ld-ordo.workspace.title')"
    icon="regular-clipboard"
    :areas="areaItems"
    :active="activeArea"
    :heading="activeArea ? $tc('ld-ordo.workspace.areas.' + activeArea + '.title') : null"
    :info="activeArea ? $tc('ld-ordo.workspace.areas.' + activeArea + '.info') : null"
    :file-title="ordoOrderId ? $tc('ld-ordo.detail.title', { number: openOrder?.orderNumber || '…' }) : null"
    @select="selectArea"
    @close-file="closeOrder"
>
        <template #actions>
            <form v-if="activeArea" class="lo-workspace__search" role="search" @submit.prevent="search">
                <mt-text-field
                    ref="searchField"
                    v-model="term"
                    class="lo-workspace__search-field"
                    :label="$tc('ld-ordo.workspace.search.label')"
                    :help-text="$tc('ld-ordo.workspace.search.help')"
                    :placeholder="$tc('ld-ordo.workspace.search.placeholder')"
                    size="small"
                />
                <mt-button variant="secondary" size="small" type="submit" :disabled="term.trim().length < 2 || isSearching" :is-loading="isSearching">
                    <mt-icon name="regular-search" size="14px" />
                    {{ $tc('ld-ordo.workspace.search.button') }}
                </mt-button>
            </form>
        </template>

        <mt-banner
            v-if="opusHint"
            variant="info"
            class="lo-workspace__opus-hint"
            :title="$tc('ld-ordo.workspace.search.opusTitle')"
            closable
            @close="opusHint = null"
        >
            {{ $tc('ld-ordo.workspace.search.opusText', 0, { term: opusHint.term }) }}
            <div class="lo-workspace__opus-hint-actions">
                <mt-button variant="secondary" size="small" @click="openOpus">
                    <mt-icon name="regular-external-link" size="14px" />
                    {{ $tc('ld-ordo.workspace.search.opusButton') }}
                </mt-button>
            </div>
        </mt-banner>

        <lo-order-file
            v-if="ordoOrderId"
            :ordo-order-id="ordoOrderId"
            :focus-position-id="focusPositionId"
            @loaded="openOrder = $event?.order || null"
        />

        <template v-else-if="activeArea">
            <mt-banner v-if="searchIds" variant="info" class="lo-workspace__search-result">
                {{ $tc('ld-ordo.search.result', searchIds.length, { count: searchIds.length, term: searchTerm }) }}
                <a href="#" @click.prevent="clearSearch">{{ $tc('ld-ordo.search.clear') }}</a>
            </mt-banner>

            <lo-task-list v-if="!searchIds" :key="'tasks-' + activeArea + '-' + taskKey" :area="activeArea" @open="openTask" />

            <div v-if="!searchIds" class="lo-filters" role="group" :aria-label="$tc('ld-ordo.workspace.filterLabel')">
                <button
                    v-for="item in filterItems"
                    :key="item.name"
                    type="button"
                    class="lo-filter"
                    :class="{ 'is--active': stateFilter === item.name }"
                    :aria-pressed="stateFilter === item.name ? 'true' : 'false'"
                    @click="setStateFilter(item.name)"
                >
                    {{ item.label }} <b>{{ item.count }}</b>
                </button>
            </div>

            <mt-banner
                v-if="bulkResult"
                :variant="bulkResult.rejected.length ? 'attention' : 'positive'"
                class="lo-workspace__bulk-result"
                closable
                @close="bulkResult = null"
            >
                <strong>{{ $tc('ld-ordo.workspace.bulk.result', 0, { done: bulkResult.done, rejected: bulkResult.rejected.length }) }}</strong>
                <ul v-if="bulkResult.rejected.length">
                    <li v-for="entry in bulkResult.rejected" :key="entry.id">{{ entry.title }}: {{ entry.reason }}</li>
                </ul>
            </mt-banner>

            <div
                v-if="canWork && selectedIds.length"
                class="lo-workspace__bulk"
                role="region"
                :aria-label="$tc('ld-ordo.workspace.bulk.label')"
            >
                <strong class="lo-workspace__bulk-count">{{ $tc('ld-ordo.workspace.bulk.selected', selectedIds.length, { count: selectedIds.length }) }}</strong>
                <span v-if="bulkLoading" class="lo-muted">{{ $tc('ld-ordo.workspace.bulk.loading') }}</span>
                <template v-else>
                    <mt-button
                        v-for="item in bulkActions.actions"
                        :key="item.action"
                        :variant="bulkVariant(item.action)"
                        size="large"
                        :disabled="bulkRunning"
                        @click="startBulk(item.action)"
                    >
                        {{ $tc('ld-ordo.actions.' + item.action) }}
                    </mt-button>
                    <mt-button v-if="bulkActions.moves.length" variant="secondary" size="large" :disabled="bulkRunning" @click="startBulk(null)">
                        {{ $tc('ld-ordo.transition.forward') }}…
                    </mt-button>
                    <span v-if="!bulkActions.actions.length && !bulkActions.moves.length" class="lo-muted">
                        {{ $tc('ld-ordo.workspace.bulk.none') }}
                    </span>
                </template>
                <mt-button variant="secondary" size="large" :disabled="bulkRunning" @click="clearSelection">
                    {{ $tc('ld-ordo.workspace.bulk.clear') }}
                </mt-button>
            </div>

            <div v-if="positions.length" class="lo-workspace__queue-scroll">
            <table class="lo-workspace__queue">
                <thead>
                    <tr>
                        <th v-if="canWork" class="lo-workspace__select">
                            <mt-checkbox
                                :checked="allSelected"
                                :partial="someSelected"
                                :aria-label="$tc('ld-ordo.workspace.bulk.selectAll')"
                                :title="$tc('ld-ordo.workspace.bulk.selectAll')"
                                @update:checked="toggleAll"
                            />
                        </th>
                        <th>{{ $tc('ld-ordo.workspace.columnOrder') }}</th>
                        <th>{{ $tc('ld-ordo.detail.columnPosition') }}</th>
                        <th class="lo-num">{{ $tc('ld-ordo.detail.columnQuantity') }}</th>
                        <th class="lo-workspace__due-head">
                            {{ $tc('ld-ordo.workspace.columnDue') }}
                            <sw-help-text :text="$tc('ld-ordo.workspace.dueHelp')" />
                        </th>
                        <th>{{ $tc('ld-ordo.detail.columnState') }}</th>
                        <th>{{ $tc('ld-ordo.workspace.columnActions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="position in positions" :key="position.id" :class="{ 'is--selected': isSelected(position) }">
                        <td v-if="canWork" class="lo-workspace__select">
                            <mt-checkbox
                                :checked="isSelected(position)"
                                :aria-label="$tc('ld-ordo.workspace.bulk.selectOne', 0, { position: title(position) })"
                                @update:checked="toggle(position, $event)"
                            />
                        </td>
                        <td>
                            <a href="#" class="lo-workspace__order" @click.prevent="openFile(position)">{{ number(position) }}</a>
                            <div class="lo-muted">{{ customerName(position) }} · {{ formatDate(order(position)?.orderDateTime) }}</div>
                        </td>
                        <td>
                            <strong>{{ position.orderLineItem?.label }}</strong>
                            <div v-if="position.orderLineItem?.payload?.productNumber" class="lo-muted">{{ position.orderLineItem.payload.productNumber }}</div>
                            <div v-if="position.supplierReference" class="lo-muted" :title="$tc('ld-ordo.supplierReference.label')">
                                {{ $tc('ld-ordo.supplierReference.short', 0, { reference: position.supplierReference }) }}
                            </div>
                        </td>
                        <td class="lo-num">{{ position.orderLineItem?.quantity }}</td>
                        <td class="lo-workspace__due">
                            <template v-if="due(position).day">
                                <div>{{ formatDay(due(position).day) }}</div>
                                <lo-status v-if="due(position).state" :state="due(position).state" :label="due(position).label" />
                                <div v-else class="lo-muted">{{ due(position).label }}</div>
                            </template>
                            <span v-else class="lo-muted">{{ $tc('ld-ordo.workspace.due.none') }}</span>
                        </td>
                        <td>
                            <lo-position-state :state="position.stateMachineState" />
                            <div v-if="position.holdReason" class="lo-muted">{{ position.holdReason }}</div>
                        </td>
                        <td class="lo-workspace__actions">
                            <mt-button
                                v-if="completeAction(position) && canWork"
                                variant="primary"
                                size="large"
                                @click="openTransition(position, completeAction(position))"
                            >
                                {{ $tc('ld-ordo.actions.' + completeAction(position)) }}
                            </mt-button>
                            <mt-button v-if="canWork" variant="secondary" size="large" @click="openTransition(position, null)">
                                {{ $tc('ld-ordo.transition.forward') }}…
                            </mt-button>
                            <mt-button variant="secondary" size="large" @click="openFile(position)">
                                {{ $tc('ld-ordo.workspace.openFile') }}
                            </mt-button>
                        </td>
                    </tr>
                </tbody>
            </table>
            </div>

            <sw-pagination
                v-if="total > limit"
                :page="page"
                :limit="limit"
                :total="total"
                :steps="[limit]"
                @page-change="onPageChange"
            />

            <mt-empty-state
                v-if="!isLoading && !positions.length"
                :headline="$tc('ld-ordo.workspace.emptyTitle')"
                :description="$tc('ld-ordo.workspace.emptyText')"
                icon="regular-checkmark"
            />
        </template>

    <sw-modal
        v-if="bulk && bulk.confirm"
        class="lo-workspace__bulk-modal"
        :title="bulk.action ? $tc('ld-ordo.actions.' + bulk.action) : $tc('ld-ordo.transition.forward')"
        variant="small"
        @modal-close="closeBulk"
    >
        <p>{{ $tc(bulk.action ? 'ld-ordo.workspace.bulk.confirmText' : 'ld-ordo.workspace.bulk.forwardText', bulk.positions.length, { count: bulk.positions.length, state: stateNames[bulkTo] || bulkTo || '–' }) }}</p>
        <ul class="lo-workspace__bulk-list">
            <li v-for="position in bulk.positions.slice(0, 8)" :key="position.id">{{ title(position) }}</li>
            <li v-if="bulk.positions.length > 8" class="lo-muted">{{ $tc('ld-ordo.workspace.bulk.more', 0, { count: bulk.positions.length - 8 }) }}</li>
        </ul>
        <mt-select
            v-if="!bulk.action"
            v-model="bulk.target"
            :label="$tc('ld-ordo.transition.target')"
            :help-text="$tc('ld-ordo.workspace.bulk.targetHelp')"
            :options="bulkTargetOptions"
            required
        />
        <mt-textarea
            v-model="bulk.reason"
            :label="$tc(bulkReasonRequired ? 'ld-ordo.detail.reasonRequired' : 'ld-ordo.detail.reasonLabel')"
            :help-text="$tc('ld-ordo.workspace.bulk.reasonHelp')"
            :placeholder="$tc(bulk.action ? 'ld-ordo.detail.reasonPlaceholder' : 'ld-ordo.transition.reasonPlaceholder')"
            :required="bulkReasonRequired"
        />
        <p v-if="bulkRunning" class="lo-muted" role="status">{{ $tc('ld-ordo.workspace.bulk.progress', 0, { done: bulkProgress, count: bulk.positions.length }) }}</p>
        <template #modal-footer>
            <mt-button variant="secondary" size="small" :disabled="bulkRunning" @click="closeBulk">{{ $tc('global.default.cancel') }}</mt-button>
            <mt-button
                :variant="bulk.action === 'cancel' ? 'critical' : 'primary'"
                size="small"
                :disabled="!bulkCanSubmit"
                :is-loading="bulkRunning"
                @click="runBulk"
            >
                {{ $tc('ld-ordo.workspace.bulk.run', bulk.positions.length, { count: bulk.positions.length }) }}
            </mt-button>
        </template>
    </sw-modal>

    <lo-transition-modal
        v-if="pending && pending.transitions"
        :position="pending.position"
        :transitions="pending.transitions"
        :action="pending.action"
        :state-names="stateNames"
        @close="pending = null"
        @done="onTransitionDone"
    />
</lo-workspace-frame>`,inject:["repositoryFactory","acl","loginService"],mixins:[D.getByName("notification")],props:{area:{type:String,default:null},ordoOrderId:{type:String,default:null}},data(){return{positions:[],total:0,page:1,limit:25,counts:{},stateFilter:"all",stateNames:{},isLoading:!1,pending:null,openOrder:null,term:"",searchTerm:"",searchIds:null,isSearching:!1,opusHint:null,scanReader:null,taskKey:0,selectedIds:[],transitionsById:{},bulkLoading:!1,bulk:null,bulkRunning:!1,bulkProgress:0,bulkResult:null,today:new Date}},computed:{repository(){return this.repositoryFactory.create("ld_ordo_position")},allowedAreas(){const t=Object.keys(u).filter(e=>this.acl.can(u[e].privilege));return t.length||!this.acl.can("ld_ordo.viewer")?t:["service"]},activeArea(){return this.allowedAreas.includes(this.area)?this.area:this.allowedAreas[0]||null},areaItems(){return this.allowedAreas.map(t=>({name:t,label:this.$tc(`ld-ordo.workspace.areas.${t}.tab`),icon:u[t].icon}))},areaStates(){return this.activeArea?u[this.activeArea].states:[]},filterItems(){const t=Object.values(this.counts).reduce((e,s)=>e+s,0);return[{name:"all",label:this.$tc("ld-ordo.workspace.filterAll"),count:t},...this.areaStates.filter(e=>this.activeArea!=="chef"||this.counts[e]).map(e=>({name:e,label:this.stateNames[e]||e,count:this.counts[e]||0}))]},focusPositionId(){var t,e;return((e=(t=this.$route)==null?void 0:t.query)==null?void 0:e.position)||null},canWork(){return["ld_ordo.editor","ld_ordo.artwork","ld_ordo.production","ld_ordo.shipping"].some(t=>this.acl.can(t))},httpClient(){return Shopware.Application.getContainer("init").httpClient},selectedPositions(){return this.positions.filter(t=>this.selectedIds.includes(t.id))},allSelected(){return this.positions.length>0&&this.selectedPositions.length===this.positions.length},someSelected(){return this.selectedPositions.length>0&&!this.allSelected},bulkActions(){return L(this.selectedPositions,this.transitionsById,{complete:Object.values(h),allow:(t,e)=>e!=="start_production"||t.target==="internal"})},bulkTargetOptions(){return this.bulkActions.moves.map(t=>({value:t.action,label:this.stateNames[t.to]||t.to}))},bulkAction(){return this.bulk?this.bulk.action||this.bulk.target:null},bulkTo(){var e;return((e=[...this.bulkActions.actions,...this.bulkActions.moves].find(s=>s.action===this.bulkAction))==null?void 0:e.to)||null},bulkReasonRequired(){var t;return!((t=this.bulk)!=null&&t.action)||y(this.bulk.action)},bulkCanSubmit(){return!!this.bulk&&!this.bulkRunning&&!!this.bulkAction&&(!this.bulkReasonRequired||this.bulk.reason.trim()!=="")}},watch:{activeArea(){this.searchIds=null,this.stateFilter="all",this.page=1,this.load()}},created(){this.loadStateNames(),this.load()},mounted(){this.scanReader=O({onScan:t=>this.onScan(t)}),document.addEventListener("keydown",this.onKeydown,!0)},beforeUnmount(){document.removeEventListener("keydown",this.onKeydown,!0)},methods:{criteria(t){const e=new l(this.page,this.limit);return e.addFilter(l.equalsAny("stateMachineState.technicalName",t)),this.activeArea==="production"&&e.addFilter(l.multi("OR",[l.not("AND",[l.equals("stateMachineState.technicalName","released")]),l.equals("target","internal")])),e},async load(){if(!this.activeArea||this.ordoOrderId)return;this.isLoading=!0;const t=this.stateFilter==="all"?this.areaStates:[this.stateFilter],e=this.searchIds?new l(this.page,this.limit):this.criteria(t);this.searchIds&&e.addFilter(l.equalsAny("id",this.searchIds)),e.addAssociation("stateMachineState").addAssociation("orderLineItem"),e.addAssociation("ordoOrder.order.orderCustomer"),e.addSorting(l.sort("ordoOrder.order.orderDateTime","ASC")),e.addSorting(l.sort("orderLineItem.position","ASC")),e.setTotalCountMode(1);try{const s=await this.repository.search(e);this.today=new Date,this.positions=F([...s],this.today),this.total=s.total,this.selectedIds=this.selectedIds.filter(o=>this.positions.some(i=>i.id===o)),this.transitionsById={},this.loadSelectedTransitions()}finally{this.isLoading=!1}this.searchIds||this.loadCounts()},onKeydown(t){var e,s;if(!this.activeArea||this.pending||this.bulk||document.querySelector(".sw-modal, .mt-modal")){(e=this.scanReader)==null||e.reset();return}(s=this.scanReader)!=null&&s.handle(t)&&(t.preventDefault(),t.stopPropagation())},onScan(t){this.term=t,this.search()},async search(){var e,s,o,i;const t=T(this.term);if(this.term=t,!(t.length<2||this.isSearching)){this.isSearching=!0,this.opusHint=null;try{const{orders:r,positions:a}=g(t)?await this.searchId(t):await this.searchNumber(t);if(!r.length&&!a.length){g(t)&&this.hasOpus()?this.opusHint={term:t}:this.createNotificationInfo({message:this.$tc("ld-ordo.search.none",0,{term:t})});return}if(this.term="",r.length===1){this.openTask({ordoOrderId:r[0],positionId:a.length===1?a[0]:null});return}this.ordoOrderId&&await this.$router.push({name:"ld.ordo.workspace",params:{area:this.activeArea}}),this.searchTerm=t,this.searchIds=a.length?a:["00000000000000000000000000000000"],this.page=1,this.load()}catch(r){this.createNotificationError({message:((i=(o=(s=(e=r==null?void 0:r.response)==null?void 0:e.data)==null?void 0:s.errors)==null?void 0:o[0])==null?void 0:i.detail)||this.$tc("ld-ordo.search.error")})}finally{this.isSearching=!1}}},async searchNumber(t){const e={Authorization:`Bearer ${this.loginService.getToken()}`},{data:s}=await this.httpClient.get("/_action/ld-ordo/search",{headers:e,params:{term:t}});return{orders:(s==null?void 0:s.ordoOrderIds)||[],positions:(s==null?void 0:s.positionIds)||[]}},async searchId(t){const e=t.toLowerCase(),s=new l(1,50);s.addFilter(l.multi("OR",[l.equals("id",e),l.equals("ordoOrderId",e),l.equals("orderLineItemId",e),l.equals("ordoOrder.orderId",e)]));const i=[...await this.repository.search(s)],r=[...new Set(i.map(c=>c.ordoOrderId))],a=i.filter(c=>c.id===e||c.orderLineItemId===e);return{orders:r,positions:(a.length?a:i).map(c=>c.id)}},hasOpus(){return Shopware.Module.getModuleRegistry().has("ld-opus")},openOpus(){var e;const t=(e=this.opusHint)==null?void 0:e.term;this.opusHint=null,t&&this.$router.push({path:"/opus",query:{term:t}})},clearSearch(){this.searchIds=null,this.searchTerm="",this.term="",this.page=1,this.load()},openTask({ordoOrderId:t,positionId:e}){t&&this.$router.push({name:"ld.ordo.workspaceOrder",params:{area:this.activeArea,id:t},query:e?{position:e}:{}})},number(t){return R(t)},async loadCounts(){var o,i;const t=this.criteria(this.areaStates);t.setLimit(1),t.addAggregation(l.terms("states","stateMachineState.technicalName",null,null,null));const s=((i=(o=(await this.repository.search(t)).aggregations)==null?void 0:o.states)==null?void 0:i.buckets)||[];this.counts=Object.fromEntries(s.map(r=>[r.key,r.count]))},async loadStateNames(){const t=new l(1,50);t.addFilter(l.equals("stateMachine.technicalName","ld_ordo_position.state"));const e=await this.repositoryFactory.create("state_machine_state").search(t);this.stateNames=Object.fromEntries(e.map(s=>[s.technicalName,_(this,s)]))},setStateFilter(t){this.stateFilter=t,this.page=1,this.load()},onPageChange({page:t}){this.page=t,this.load()},selectArea(t){this.$router.push({name:"ld.ordo.workspace",params:{area:t}})},openFile(t){this.$router.push({name:"ld.ordo.workspaceOrder",params:{area:this.activeArea,id:t.ordoOrderId}})},closeOrder(){this.$router.push({name:"ld.ordo.workspace",params:{area:this.activeArea}}).then(()=>{this.taskKey+=1,this.load()})},completeAction(t){var s;const e=h[(s=t.stateMachineState)==null?void 0:s.technicalName]||null;return e==="start_production"&&t.target!=="internal"?null:e},async openTransition(t,e){this.pending={position:t,action:e,transitions:null};try{const s={Authorization:`Bearer ${this.loginService.getToken()}`},{data:o}=await this.httpClient.get(`/_action/ld-ordo/position/${t.id}/transitions`,{headers:s});if(e&&!o.transitions.some(i=>i.action===e)){this.createNotificationError({message:this.$tc("ld-ordo.detail.errorTransition")}),this.pending=null;return}this.pending={...this.pending,transitions:o.transitions}}catch{this.pending=null,this.createNotificationError({message:this.$tc("ld-ordo.detail.errorTransition")})}},onTransitionDone(){this.pending=null,this.load()},title(t){return A(t)},due(t){const e=w(t),{kind:s,days:o}=v(e,this.today);return s==="overdue"?{day:e,state:"err",label:this.$tc("ld-ordo.workspace.due.overdue",-o,{days:-o})}:s==="today"?{day:e,state:"warn",label:this.$tc("ld-ordo.workspace.due.today")}:s==="tomorrow"?{day:e,state:"warn",label:this.$tc("ld-ordo.workspace.due.tomorrow")}:{day:e,state:null,label:e?this.$tc("ld-ordo.workspace.due.later",o,{days:o}):""}},formatDay(t){return Shopware.Utils.format.date(`${t}T12:00:00`,{hour:void 0,minute:void 0})},isSelected(t){return this.selectedIds.includes(t.id)},toggle(t,e){this.selectedIds=e?[...new Set([...this.selectedIds,t.id])]:this.selectedIds.filter(s=>s!==t.id),this.loadSelectedTransitions()},toggleAll(t){this.selectedIds=t?this.positions.map(e=>e.id):[],this.loadSelectedTransitions()},clearSelection(){this.selectedIds=[]},async loadSelectedTransitions(){const t=this.selectedIds.filter(s=>!this.transitionsById[s]);if(!t.length)return;this.bulkLoading=!0;const e={Authorization:`Bearer ${this.loginService.getToken()}`};try{const s=await Promise.all(t.map(o=>this.httpClient.get(`/_action/ld-ordo/position/${o}/transitions`,{headers:e}).then(({data:i})=>[o,(i==null?void 0:i.transitions)||[]]).catch(()=>[o,[]])));this.transitionsById={...this.transitionsById,...Object.fromEntries(s)}}finally{this.bulkLoading=this.selectedIds.some(s=>!this.transitionsById[s])}},bulkVariant(t){return t==="cancel"?"critical":Object.values(h).includes(t)?"primary":"secondary"},startBulk(t){const e=[...this.selectedPositions],s=!t||q(t,e.length);this.bulk={action:t,target:null,reason:"",positions:e,confirm:s},s||this.runBulk()},closeBulk(){this.bulkRunning||(this.bulk=null)},async runBulk(){const t=this.bulkAction;if(!t||this.bulkRunning)return;const{positions:e,reason:s}=this.bulk,o={Authorization:`Bearer ${this.loginService.getToken()}`};this.bulkRunning=!0,this.bulkProgress=0;try{const{done:i,rejected:r}=await B(e,a=>this.httpClient.post(`/_action/ld-ordo/position/${a.id}/transition/${t}`,{reason:s.trim()},{headers:o}),a=>{this.bulkProgress=a});this.bulkResult={done:i.length,rejected:r.map(a=>({id:a.position.id,title:this.title(a.position),reason:this.rejectionText(a)}))},this.selectedIds=r.map(a=>a.position.id)}finally{this.bulkRunning=!1,this.bulk=null}this.load()},rejectionText({status:t,detail:e}){return t===403?this.$tc("ld-ordo.workspace.bulk.denied"):t===404?this.$tc("ld-ordo.workspace.bulk.notFound"):e||this.$tc("ld-ordo.workspace.bulk.failed",0,{status:t||"–"})},order(t){var e;return((e=t.ordoOrder)==null?void 0:e.order)||null},customerName(t){var s;const e=(s=this.order(t))==null?void 0:s.orderCustomer;return e?e.company||`${e.firstName||""} ${e.lastName||""}`.trim():"–"},designState:S,formatDate(t){return t?Shopware.Utils.format.date(t,{hour:void 0,minute:void 0}):"–"}}};export{M as default};
