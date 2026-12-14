import{e as g,g as f,r as p,n as w,h as u,j as v,u as y,f as $,s as I,k as S,l as A,p as _,m as T,q as F,t as R,w as m,A as d,v as O}from"./ld-ordo-BS8QIBsb.js";import{n as L,i as k,c as N}from"./scan-BIlm7BLf.js";const{Mixin:q}=Shopware,{Criteria:r}=Shopware.Data,C={template:`
<ldd-workspace-frame
    class="lo-workspace"
    route="ld.ordo.workspace"
    :title="$tc('ld-ordo.workspace.title')"
    icon="regular-clipboard"
    :active="activeArea"
    :heading="activeArea ? $tc('ld-ordo.workspace.areas.' + activeArea + '.title') : null"
    :info="activeArea ? $tc('ld-ordo.workspace.areas.' + activeArea + '.info') : null"
    :file-title="ordoOrderId ? $tc('ld-ordo.detail.title', { number: openOrder?.orderNumber || '…' }) : null"
    @close-file="closeOrder"
>
        <template #search>
            <form v-if="activeArea" class="lo-workspace__search" role="search" :aria-label="$tc('ld-ordo.workspace.search.label')" @submit.prevent="search">
                <mt-text-field
                    ref="searchField"
                    v-model="term"
                    class="lo-workspace__search-field"
                    :aria-label="$tc('ld-ordo.workspace.search.label')"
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

            <!-- B4: Standard „Heute fällig“ (überfällig, heute, ohne Termin), „Alle Termine“ auf einen Klick -->
            <div v-if="!searchIds" class="ldd-filters lo-workspace__due-filter" role="group" :aria-label="$tc('ld-ordo.workspace.dueFilter.label')">
                <button
                    v-for="item in dueItems"
                    :key="item.name"
                    type="button"
                    class="ldd-filter"
                    :class="{ 'is--active': dueFilter === item.name }"
                    :aria-pressed="dueFilter === item.name ? 'true' : 'false'"
                    @click="setDueFilter(item.name)"
                >
                    {{ item.label }} <b v-if="item.count !== null">{{ item.count }}</b>
                </button>
                <sw-help-text :text="$tc('ld-ordo.workspace.dueFilter.help')" />
            </div>

            <div v-if="!searchIds" class="ldd-filters" role="group" :aria-label="$tc('ld-ordo.workspace.filterLabel')">
                <button
                    v-for="item in filterItems"
                    :key="item.name"
                    type="button"
                    class="ldd-filter"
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
                <span v-if="bulkLoading" class="ldd-muted">{{ $tc('ld-ordo.workspace.bulk.loading') }}</span>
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
                    <span v-if="!bulkActions.actions.length && !bulkActions.moves.length" class="ldd-muted">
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
                            <div class="ldd-muted">{{ customerName(position) }} · {{ formatDate(order(position)?.orderDateTime) }}</div>
                        </td>
                        <td>
                            <strong>{{ position.orderLineItem?.label }}</strong>
                            <div v-if="position.orderLineItem?.payload?.productNumber" class="ldd-muted">{{ position.orderLineItem.payload.productNumber }}</div>
                            <div v-if="position.supplierReference" class="ldd-muted" :title="$tc('ld-ordo.supplierReference.label')">
                                {{ $tc('ld-ordo.supplierReference.short', 0, { reference: position.supplierReference }) }}
                            </div>
                        </td>
                        <td class="lo-num">{{ position.orderLineItem?.quantity }}</td>
                        <td class="lo-workspace__due">
                            <template v-if="due(position).day">
                                <div>{{ formatDay(due(position).day) }}</div>
                                <ldd-status v-if="due(position).state" :state="due(position).state" :label="due(position).label" />
                                <div v-else class="ldd-muted">{{ due(position).label }}</div>
                            </template>
                            <span v-else class="ldd-muted">{{ $tc('ld-ordo.workspace.due.none') }}</span>
                        </td>
                        <td>
                            <lo-position-state :state="position.stateMachineState" />
                            <div v-if="position.holdReason" class="ldd-muted">{{ position.holdReason }}</div>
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

            <p v-if="!searchIds && dueFilter === 'today' && hiddenLater > 0" class="lo-workspace__hidden-later">
                {{ $tc('ld-ordo.workspace.dueFilter.hidden', hiddenLater, { count: hiddenLater }) }}
                <a href="#" @click.prevent="setDueFilter('all')">{{ $tc('ld-ordo.workspace.dueFilter.showAll') }}</a>
            </p>

            <mt-empty-state
                v-if="!isLoading && !positions.length && !searchIds && dueFilter === 'today'"
                :headline="$tc('ld-ordo.workspace.dueFilter.emptyTitle')"
                :description="$tc('ld-ordo.workspace.dueFilter.emptyText')"
                icon="regular-checkmark"
            />
            <mt-empty-state
                v-else-if="!isLoading && !positions.length"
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
            <li v-if="bulk.positions.length > 8" class="ldd-muted">{{ $tc('ld-ordo.workspace.bulk.more', 0, { count: bulk.positions.length - 8 }) }}</li>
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
        <p v-if="bulkRunning" class="ldd-muted" role="status">{{ $tc('ld-ordo.workspace.bulk.progress', 0, { done: bulkProgress, count: bulk.positions.length }) }}</p>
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
</ldd-workspace-frame>`,inject:["repositoryFactory","acl","loginService"],mixins:[q.getByName("notification")],props:{area:{type:String,default:null},ordoOrderId:{type:String,default:null}},data(){return{positions:[],total:0,page:1,limit:25,counts:{},stateFilter:"all",dueFilter:"today",dueTotals:{today:null,all:null},stateNames:{},isLoading:!1,pending:null,openOrder:null,term:"",searchTerm:"",searchIds:null,isSearching:!1,opusHint:null,scanReader:null,taskKey:0,selectedIds:[],transitionsById:{},bulkLoading:!1,bulk:null,bulkRunning:!1,bulkProgress:0,bulkResult:null,today:new Date}},computed:{repository(){return this.repositoryFactory.create("ld_ordo_position")},allowedAreas(){const t=O(Object.keys(d).filter(e=>this.acl.can(d[e].privilege)),m());return t.length||!this.acl.can("ld_ordo.viewer")?t:["service"]},activeArea(){return this.allowedAreas.includes(this.area)?this.area:this.area&&d[this.area]&&this.acl.can(d[this.area].privilege)?this.area:this.allowedAreas[0]||null},areaStates(){return this.activeArea?d[this.activeArea].states:[]},filterItems(){const t=Object.values(this.counts).reduce((e,s)=>e+s,0);return[{name:"all",label:this.$tc("ld-ordo.workspace.filterAll"),count:t},...this.areaStates.filter(e=>this.activeArea!=="chef"||this.counts[e]).map(e=>({name:e,label:this.stateNames[e]||e,count:this.counts[e]||0}))]},dueItems(){return[{name:"today",label:this.$tc("ld-ordo.workspace.dueFilter.today"),count:this.dueTotals.today},{name:"all",label:this.$tc("ld-ordo.workspace.dueFilter.all"),count:this.dueTotals.all}]},hiddenLater(){const{today:t,all:e}=this.dueTotals;return t!==null&&e!==null?Math.max(e-t,0):0},focusPositionId(){var t,e;return((e=(t=this.$route)==null?void 0:t.query)==null?void 0:e.position)||null},canWork(){var t,e;return((e=(t=m())==null?void 0:t.canEdit)==null?void 0:e.call(t,"ld.ordo.workspace"))===!1?!1:["ld_ordo.editor","ld_ordo.artwork","ld_ordo.production","ld_ordo.shipping"].some(s=>this.acl.can(s))},httpClient(){return Shopware.Application.getContainer("init").httpClient},selectedPositions(){return this.positions.filter(t=>this.selectedIds.includes(t.id))},allSelected(){return this.positions.length>0&&this.selectedPositions.length===this.positions.length},someSelected(){return this.selectedPositions.length>0&&!this.allSelected},bulkActions(){return R(this.selectedPositions,this.transitionsById,{complete:Object.values(u),allow:(t,e)=>e!=="start_production"||t.target==="internal"})},bulkTargetOptions(){return this.bulkActions.moves.map(t=>({value:t.action,label:this.stateNames[t.to]||t.to}))},bulkAction(){return this.bulk?this.bulk.action||this.bulk.target:null},bulkTo(){var e;return((e=[...this.bulkActions.actions,...this.bulkActions.moves].find(s=>s.action===this.bulkAction))==null?void 0:e.to)||null},bulkReasonRequired(){var t;return!((t=this.bulk)!=null&&t.action)||F(this.bulk.action)},bulkCanSubmit(){return!!this.bulk&&!this.bulkRunning&&!!this.bulkAction&&(!this.bulkReasonRequired||this.bulk.reason.trim()!=="")}},watch:{activeArea(){this.searchIds=null,this.stateFilter="all",this.dueTotals={today:null,all:null},this.page=1,this.load()}},created(){this.loadStateNames(),this.load()},mounted(){this.scanReader=N({onScan:t=>this.onScan(t)}),document.addEventListener("keydown",this.onKeydown,!0)},beforeUnmount(){document.removeEventListener("keydown",this.onKeydown,!0)},methods:{criteria(t,e=this.dueFilter){const s=new r(this.page,this.limit);return s.addFilter(r.equalsAny("stateMachineState.technicalName",t)),e==="today"&&s.addFilter(this.dueTodayFilter()),this.activeArea==="production"&&s.addFilter(r.multi("OR",[r.not("AND",[r.equals("stateMachineState.technicalName","released")]),r.equals("target","internal")])),s},async load(){if(!this.activeArea||this.ordoOrderId)return;this.isLoading=!0;const t=this.stateFilter==="all"?this.areaStates:[this.stateFilter],e=this.searchIds?new r(this.page,this.limit):this.criteria(t);this.searchIds&&e.addFilter(r.equalsAny("id",this.searchIds)),e.addAssociation("stateMachineState").addAssociation("orderLineItem"),e.addAssociation("ordoOrder.order.orderCustomer"),e.addSorting(r.sort("ordoOrder.order.orderDateTime","ASC")),e.addSorting(r.sort("orderLineItem.position","ASC")),e.setTotalCountMode(1);try{const s=await this.repository.search(e);this.today=new Date,this.positions=T([...s],this.today),this.total=s.total,this.selectedIds=this.selectedIds.filter(i=>this.positions.some(a=>a.id===i)),this.transitionsById={},this.loadSelectedTransitions()}finally{this.isLoading=!1}this.searchIds||this.loadCounts()},onKeydown(t){var e,s;if(!this.activeArea||this.pending||this.bulk||document.querySelector(".sw-modal, .mt-modal")){(e=this.scanReader)==null||e.reset();return}(s=this.scanReader)!=null&&s.handle(t)&&(t.preventDefault(),t.stopPropagation())},onScan(t){this.term=t,this.search()},async search(){var e,s,i,a;const t=L(this.term);if(this.term=t,!(t.length<2||this.isSearching)){this.isSearching=!0,this.opusHint=null;try{const{orders:l,positions:o}=k(t)?await this.searchId(t):await this.searchNumber(t);if(!l.length&&!o.length){k(t)&&this.hasOpus()?this.opusHint={term:t}:this.createNotificationInfo({message:this.$tc("ld-ordo.search.none",0,{term:t})});return}if(this.term="",l.length===1){this.openTask({ordoOrderId:l[0],positionId:o.length===1?o[0]:null});return}this.ordoOrderId&&await this.$router.push({name:"ld.ordo.workspace",params:{area:this.activeArea}}),this.searchTerm=t,this.searchIds=o.length?o:["00000000000000000000000000000000"],this.page=1,this.load()}catch(l){this.createNotificationError({message:((a=(i=(s=(e=l==null?void 0:l.response)==null?void 0:e.data)==null?void 0:s.errors)==null?void 0:i[0])==null?void 0:a.detail)||this.$tc("ld-ordo.search.error")})}finally{this.isSearching=!1}}},async searchNumber(t){const e={Authorization:`Bearer ${this.loginService.getToken()}`},{data:s}=await this.httpClient.get("/_action/ld-ordo/search",{headers:e,params:{term:t}});return{orders:(s==null?void 0:s.ordoOrderIds)||[],positions:(s==null?void 0:s.positionIds)||[]}},async searchId(t){const e=t.toLowerCase(),s=new r(1,50);s.addFilter(r.multi("OR",[r.equals("id",e),r.equals("ordoOrderId",e),r.equals("orderLineItemId",e),r.equals("ordoOrder.orderId",e)]));const a=[...await this.repository.search(s)],l=[...new Set(a.map(n=>n.ordoOrderId))],o=a.filter(n=>n.id===e||n.orderLineItemId===e);return{orders:l,positions:(o.length?o:a).map(n=>n.id)}},hasOpus(){return Shopware.Module.getModuleRegistry().has("ld-opus")},openOpus(){var e;const t=(e=this.opusHint)==null?void 0:e.term;this.opusHint=null,t&&this.$router.push({path:"/opus",query:{term:t}})},clearSearch(){this.searchIds=null,this.searchTerm="",this.term="",this.page=1,this.load()},openTask({ordoOrderId:t,positionId:e}){t&&this.$router.push({name:"ld.ordo.workspaceOrder",params:{area:this.activeArea,id:t},query:e?{position:e}:{}})},number(t){return _(t)},async loadCounts(){var n,h;const t=this.criteria(this.areaStates);t.setLimit(1),t.addAggregation(r.terms("states","stateMachineState.technicalName",null,null,null));const e=this.dueFilter==="today"?"all":"today",s=this.criteria(this.areaStates,e);s.setPage(1),s.setLimit(1),s.setTotalCountMode(1);const[i,a]=await Promise.all([this.repository.search(t),this.repository.search(s)]),l=((h=(n=i.aggregations)==null?void 0:n.states)==null?void 0:h.buckets)||[];this.counts=Object.fromEntries(l.map(c=>[c.key,c.count]));const o=Object.values(this.counts).reduce((c,b)=>c+b,0);this.dueTotals={[this.dueFilter]:o,[e]:a.total}},dueTodayFilter(){return S(r,A(new Date))},setDueFilter(t){this.dueFilter!==t&&(this.dueFilter=t,this.page=1,this.load())},async loadStateNames(){const t=new r(1,50);t.addFilter(r.equals("stateMachine.technicalName","ld_ordo_position.state"));const e=await this.repositoryFactory.create("state_machine_state").search(t);this.stateNames=Object.fromEntries(e.map(s=>[s.technicalName,I(this,s)]))},setStateFilter(t){this.stateFilter=t,this.page=1,this.load()},onPageChange({page:t}){this.page=t,this.load()},openFile(t){this.$router.push({name:"ld.ordo.workspaceOrder",params:{area:this.activeArea,id:t.ordoOrderId}})},closeOrder(){this.$router.push({name:"ld.ordo.workspace",params:{area:this.activeArea}}).then(()=>{p(),this.taskKey+=1,this.load()})},completeAction(t){var s;const e=u[(s=t.stateMachineState)==null?void 0:s.technicalName]||null;return e==="start_production"&&t.target!=="internal"?null:e},async openTransition(t,e){this.pending={position:t,action:e,transitions:null};try{const s={Authorization:`Bearer ${this.loginService.getToken()}`},{data:i}=await this.httpClient.get(`/_action/ld-ordo/position/${t.id}/transitions`,{headers:s});if(e&&!i.transitions.some(a=>a.action===e)){this.createNotificationError({message:this.$tc("ld-ordo.detail.errorTransition")}),this.pending=null;return}this.pending={...this.pending,transitions:i.transitions}}catch{this.pending=null,this.createNotificationError({message:this.$tc("ld-ordo.detail.errorTransition")})}},onTransitionDone(){this.pending=null,this.load()},title(t){return $(t)},due(t){const e=v(t),{kind:s,days:i}=y(e,this.today);return s==="overdue"?{day:e,state:"err",label:this.$tc("ld-ordo.workspace.due.overdue",-i,{days:-i})}:s==="today"?{day:e,state:"warn",label:this.$tc("ld-ordo.workspace.due.today")}:s==="tomorrow"?{day:e,state:"warn",label:this.$tc("ld-ordo.workspace.due.tomorrow")}:{day:e,state:null,label:e?this.$tc("ld-ordo.workspace.due.later",i,{days:i}):""}},formatDay(t){return Shopware.Utils.format.date(`${t}T12:00:00`,{hour:void 0,minute:void 0})},isSelected(t){return this.selectedIds.includes(t.id)},toggle(t,e){this.selectedIds=e?[...new Set([...this.selectedIds,t.id])]:this.selectedIds.filter(s=>s!==t.id),this.loadSelectedTransitions()},toggleAll(t){this.selectedIds=t?this.positions.map(e=>e.id):[],this.loadSelectedTransitions()},clearSelection(){this.selectedIds=[]},async loadSelectedTransitions(){const t=this.selectedIds.filter(s=>!this.transitionsById[s]);if(!t.length)return;this.bulkLoading=!0;const e={Authorization:`Bearer ${this.loginService.getToken()}`};try{const s=await Promise.all(t.map(i=>this.httpClient.get(`/_action/ld-ordo/position/${i}/transitions`,{headers:e}).then(({data:a})=>[i,(a==null?void 0:a.transitions)||[]]).catch(()=>[i,[]])));this.transitionsById={...this.transitionsById,...Object.fromEntries(s)}}finally{this.bulkLoading=this.selectedIds.some(s=>!this.transitionsById[s])}},bulkVariant(t){return t==="cancel"?"critical":Object.values(u).includes(t)?"primary":"secondary"},startBulk(t){const e=[...this.selectedPositions],s=!t||w(t,e.length);this.bulk={action:t,target:null,reason:"",positions:e,confirm:s},s||this.runBulk()},closeBulk(){this.bulkRunning||(this.bulk=null)},async runBulk(){const t=this.bulkAction;if(!t||this.bulkRunning)return;const{positions:e,reason:s}=this.bulk,i={Authorization:`Bearer ${this.loginService.getToken()}`};this.bulkRunning=!0,this.bulkProgress=0;try{const{done:a,rejected:l}=await f(e,o=>this.httpClient.post(`/_action/ld-ordo/position/${o.id}/transition/${t}`,{reason:s.trim()},{headers:i}),o=>{this.bulkProgress=o});this.bulkResult={done:a.length,rejected:l.map(o=>({id:o.position.id,title:this.title(o.position),reason:this.rejectionText(o)}))},this.selectedIds=l.map(o=>o.position.id)}finally{this.bulkRunning=!1,this.bulk=null}p(),this.load()},rejectionText({status:t,detail:e}){return t===403?this.$tc("ld-ordo.workspace.bulk.denied"):t===404?this.$tc("ld-ordo.workspace.bulk.notFound"):e||this.$tc("ld-ordo.workspace.bulk.failed",0,{status:t||"–"})},order(t){var e;return((e=t.ordoOrder)==null?void 0:e.order)||null},customerName(t){var s;const e=(s=this.order(t))==null?void 0:s.orderCustomer;return e?e.company||`${e.firstName||""} ${e.lastName||""}`.trim():"–"},designState:g,formatDate(t){return t?Shopware.Utils.format.date(t,{hour:void 0,minute:void 0}):"–"}}};export{C as default};
