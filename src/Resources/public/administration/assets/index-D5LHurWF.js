import{v as g,g as y,y as p,N as $,J as f,P as S,Q as b,H as v,R as A,L as F,U as O,u as x,V as _,X as R,G as T,Y as L,Z as w,_ as N,$ as q,w as I,x as u,a0 as C}from"./ld-ordo-Dr5lztpI.js";import{n as D,i as k,c as H}from"./scan-BIlm7BLf.js";import{w as M,f as P}from"./deadline-C0giVW3L.js";import{o as j}from"./move-s6F9edQ4.js";import{l as B,m as E,d as W,p as z}from"./move-flags-BB1cBigN.js";import{b as K,a as G}from"./toolbox-c40IBtle.js";const{Mixin:U}=Shopware,{Criteria:o}=Shopware.Data,ee={template:`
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
                <mt-button
                    variant="secondary"
                    size="small"
                    type="submit"
                    :aria-label="$tc('ld-ordo.workspace.search.button')"
                    :disabled="term.trim().length < 2 || isSearching"
                    :is-loading="isSearching"
                >
                    <mt-icon name="regular-search" size="14px" />
                    <span class="lo-workspace__search-label">{{ $tc('ld-ordo.workspace.search.button') }}</span>
                </mt-button>
                <!-- 1.41 W1: mehrere Treffer als kurze Liste; „In der Liste zeigen“ filtert wie bisher die Warteschlange -->
                <lo-search-hits
                    v-if="searchHits"
                    :hits="searchHits.hits"
                    :term="searchHits.term"
                    :more="searchHits.more"
                    listable
                    @open="openHit"
                    @list="showHitsInList"
                    @close="searchHits = null"
                />
            </form>
        </template>

        <!-- Welle 5 (DESIGN.md 7.30): Stationsleiste unter der Überschrift; Fälligkeit („Heute fällig“) und Status als Filter -->
        <template v-if="activeArea && !ordoOrderId && !searchIds" #station-bar>
            <ldd-station-bar
                name="ordo-bereich"
                :active-filters="activeFilterCount"
                :filter-summary="filterSummary"
                @reset-filters="resetFilters"
            >
                <template #filters>
                    <!-- B4: Standard „Heute fällig“ (überfällig, heute, ohne Termin), „Alle Termine“ auf einen Klick -->
                    <div class="ldd-filters lo-workspace__due-filter" role="group" :aria-label="$tc('ld-ordo.workspace.dueFilter.label')">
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

                    <div class="ldd-filters" role="group" :aria-label="$tc('ld-ordo.workspace.filterLabel')">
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
                </template>
            </ldd-station-bar>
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

        <!-- Welle 5 (DESIGN.md 7.20/7.30): Aktionsleiste der Akte im Slot des Rahmens, direkt unter der Überschrift -->
        <template v-if="ordoOrderId && filePosition" #station-actions>
            <lo-order-file-actions
                :ordo-order-id="ordoOrderId"
                :position="filePosition"
                :order-id="openOrder?.id || null"
                :order-number="openOrder?.orderNumber || null"
                :station-id="$route?.query?.station || null"
                @changed="onFileActionChanged"
            />
        </template>

        <lo-order-file
            v-if="ordoOrderId"
            ref="orderFile"
            :ordo-order-id="ordoOrderId"
            :focus-position-id="focusPositionId"
            actions-outside
            @loaded="openOrder = $event?.order || null"
            @path-position="filePosition = $event"
        />

        <template v-else-if="activeArea">
            <mt-banner v-if="searchIds" variant="info" class="lo-workspace__search-result">
                {{ $tc('ld-ordo.search.result', searchIds.length, { count: searchIds.length, term: searchTerm }) }}
                <a href="#" @click.prevent="clearSearch">{{ $tc('ld-ordo.search.clear') }}</a>
            </mt-banner>

            <lo-task-list v-if="!searchIds" :key="'tasks-' + activeArea + '-' + taskKey" :area="activeArea" @open="openTask" />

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

            <!-- 1.39 (Admin-Design 7.41): Karten statt Tabelle; je Bestellung eine Karte, je Position eine Zeile mit Häkchen,
                 Termin, Status und „Weiter an …“. Ab 4.14 zählt ldd-work-list die Auswahl je Position (selection-keys). -->
            <ldd-work-list
                v-if="positions.length"
                class="lo-workspace__cards"
                :items="groups"
                item-key="ordoOrderId"
                :selectable="canWork"
                :selected="selectedIds"
                :selection-keys="positionKeys"
                :total="total"
                :page="page"
                :limit="limit"
                :loading="isLoading"
                @page="onPageChange({ page: $event })"
                @more="loadMore"
                :next-step-of="(item, key) => bulkNextStepOf(key)"
                :move="bulkMove"
                @next-all="onNextAll"
                @update:selected="setSelection"
            >
                <template #bulk>
                    <span v-if="bulkLoading" class="ldd-muted">{{ $tc('ld-ordo.workspace.bulk.loading') }}</span>
                    <!-- 7.51 / Admin-Design 4.22: „Weiter an …“ und „Verschieben“ setzt ldd-work-list selbst, hier nur die übrigen Aktionen -->
                    <template v-else>
                        <mt-button
                            v-for="item in bulkSorted.rest"
                            :key="item.action"
                            :variant="bulkVariant(item.action)"
                            size="small"
                            :disabled="bulkRunning"
                            @click="startBulk(item.action)"
                        >
                            {{ bulkLabel(item.action) }}
                        </mt-button>
                        <span v-if="!bulkActions.actions.length && !canBulkMove" class="ldd-muted">
                            {{ $tc('ld-ordo.workspace.bulk.none') }}
                        </span>
                    </template>
                </template>
                <template #card="{ item }">
                    <ldd-work-card
                        dense
                        openable
                        :number="item.orderNumber"
                        :customer="item.customer"
                        :selectable="canWork"
                        :selected-ids="selectedIds"
                        :positions="item.rows"
                        :busy="busyOrder === item.ordoOrderId"
                        @update:selected-ids="setGroupSelection(item, $event)"
                        @open="openFile(item.positions[0])"
                        @next="onCardNext(item, $event)"
                        @substep="onCardSubstep(item, $event)"
                    >
                        <template #chips>
                            <lo-deadline-status v-if="deadlineOf(item)" :deadline="deadlineOf(item).deadline" :prefix="deadlineOf(item).prefix" />
                        </template>
                        <template #content>
                            <span class="ldd-muted">{{ $tc('ld-ordo.workspace.orderedAt', 0, { date: formatDate(item.orderDate) }) }}</span>
                        </template>
                    </ldd-work-card>
                </template>
            </ldd-work-list>

            <!-- G16 (Gesamttest 25.12.): Ist heute nichts fällig, aber später etwas, genügt diese eine Zeile. Der leere Zustand darunter
                 sagte dasselbe noch einmal, und bei 900 px Höhe blieb von ihm nur das Häkchen-Symbol unten links sichtbar. -->
            <p v-if="!searchIds && dueFilter === 'today' && hiddenLater > 0" class="lo-workspace__hidden-later">
                <strong v-if="!isLoading && !positions.length">{{ $tc('ld-ordo.workspace.dueFilter.emptyTitle') }}.</strong>
                {{ $tc('ld-ordo.workspace.dueFilter.hidden', hiddenLater, { count: hiddenLater }) }}
                <a href="#" @click.prevent="setDueFilter('all')">{{ $tc('ld-ordo.workspace.dueFilter.showAll') }}</a>
            </p>

            <template v-if="!isLoading && !positions.length && !searchIds && dueFilter === 'today'">
                <mt-empty-state
                    v-if="!hiddenLater"
                    :headline="$tc('ld-ordo.workspace.dueFilter.emptyTitle')"
                    :description="$tc('ld-ordo.workspace.dueFilter.emptyText')"
                    icon="regular-checkmark"
                />
            </template>
            <mt-empty-state
                v-else-if="!isLoading && !positions.length"
                :headline="$tc('ld-ordo.workspace.emptyTitle')"
                :description="$tc('ld-ordo.workspace.emptyText')"
                icon="regular-checkmark"
            />
        </template>

    <!-- 7.41 Regel 6: Dialog über ldd-reason-modal; „Abbrechen“ links, die Handlung rechts (7.40) -->
    <ldd-reason-modal
        v-if="bulk && bulk.confirm"
        class="lo-workspace__bulk-modal"
        :title="actionName(bulk.action)"
        :text="$tc('ld-ordo.workspace.bulk.confirmText', bulk.positions.length, { count: bulk.positions.length, state: stateNames[bulkTo] || bulkTo || '–' })"
        :label="$tc(bulkReasonRequired ? 'ld-ordo.detail.reasonRequired' : 'ld-ordo.detail.reasonLabel')"
        :help-text="$tc('ld-ordo.workspace.bulk.reasonHelp')"
        :placeholder="$tc('ld-ordo.detail.reasonPlaceholder')"
        :required="bulkReasonRequired"
        :confirm-label="bulkLabel(bulk.action)"
        :variant="bulk.action === 'cancel' ? 'critical' : 'primary'"
        :can-confirm="!!bulkAction"
        :busy="bulkRunning"
        @confirm="runBulk($event)"
        @close="closeBulk"
    >
        <ul class="lo-workspace__bulk-list">
            <li v-for="position in bulk.positions.slice(0, 8)" :key="position.id">{{ title(position) }}</li>
            <li v-if="bulk.positions.length > 8" class="ldd-muted">{{ $tc('ld-ordo.workspace.bulk.more', 0, { count: bulk.positions.length - 8 }) }}</li>
        </ul>
        <p v-if="bulkRunning" class="ldd-muted" role="status">{{ $tc('ld-ordo.workspace.bulk.progress', 0, { done: bulkProgress, count: bulk.positions.length }) }}</p>
    </ldd-reason-modal>
</ldd-workspace-frame>`,inject:["repositoryFactory","acl","loginService"],mixins:[U.getByName("notification")],props:{area:{type:String,default:null},ordoOrderId:{type:String,default:null}},data(){return{positions:[],total:0,page:1,limit:25,counts:{},stateFilter:"all",filePosition:null,dueFilter:w(this.area),dueFilterChosen:!1,dueTotals:{today:null,all:null},stateNames:{},isLoading:!1,openOrder:null,term:"",searchTerm:"",searchIds:null,isSearching:!1,opusHint:null,searchHits:null,scanReader:null,taskKey:0,selectedIds:[],deadlines:{},transitionsById:{},bulkLoading:!1,bulk:null,bulkRunning:!1,bulkProgress:0,bulkResult:null,busyOrder:null,today:new Date,moveIns:{},deviations:{}}},computed:{repository(){return this.repositoryFactory.create("ld_ordo_position")},allowedAreas(){const e=C(Object.keys(u).filter(t=>this.acl.can(u[t].privilege)),I());return e.length||!this.acl.can("ld_ordo.viewer")?e:["service"]},activeArea(){return this.allowedAreas.includes(this.area)?this.area:this.area&&u[this.area]&&this.acl.can(u[this.area].privilege)?this.area:this.area&&u[this.area]&&this.acl.can("ld_ordo.viewer")?this.area:this.allowedAreas[0]||null},areaStates(){return this.activeArea?u[this.activeArea].states:[]},filterItems(){const e=Object.values(this.counts).reduce((t,s)=>t+s,0);return[{name:"all",label:this.$tc("ld-ordo.workspace.filterAll"),count:e},...this.areaStates.filter(t=>this.activeArea!=="chef"||this.counts[t]).map(t=>({name:t,label:this.stateNames[t]||t,count:this.counts[t]||0}))]},activeFilterCount(){return(this.dueFilter==="today"?1:0)+(this.stateFilter!=="all"?1:0)},filterSummary(){var t;const e=[];return this.dueFilter==="today"&&e.push(this.$tc("ld-ordo.workspace.dueFilter.today")),this.stateFilter!=="all"&&e.push(((t=this.filterItems.find(s=>s.name===this.stateFilter))==null?void 0:t.label)||this.stateFilter),e.join(" · ")},dueItems(){return[{name:"today",label:this.$tc("ld-ordo.workspace.dueFilter.today"),count:this.dueTotals.today},{name:"all",label:this.$tc("ld-ordo.workspace.dueFilter.all"),count:this.dueTotals.all}]},hiddenLater(){const{today:e,all:t}=this.dueTotals;return e!==null&&t!==null?Math.max(t-e,0):0},focusPositionId(){var e,t;return((t=(e=this.$route)==null?void 0:e.query)==null?void 0:t.position)||null},canWork(){var e,t;return((t=(e=I())==null?void 0:e.canEdit)==null?void 0:t.call(e,"ld.ordo.workspace"))===!1||this.activeArea&&u[this.activeArea]&&!this.acl.can(u[this.activeArea].privilege)?!1:["ld_ordo.editor","ld_ordo.artwork","ld_ordo.production","ld_ordo.shipping"].some(s=>this.acl.can(s))},httpClient(){return Shopware.Application.getContainer("init").httpClient},groups(){const e=new Map;return this.positions.forEach(t=>{const s=t.ordoOrderId;if(!e.has(s)){const r=this.order(t);e.set(s,{ordoOrderId:s,orderNumber:(r==null?void 0:r.orderNumber)||this.number(t)||"–",customer:this.customerName(t),orderDate:(r==null?void 0:r.orderDateTime)||null,positions:[],rows:[]})}const i=e.get(s);i.positions.push(t),i.rows.push(this.row(t))}),[...e.values()]},selectedPositions(){return this.positions.filter(e=>this.selectedIds.includes(e.id))},allSelected(){return this.positions.length>0&&this.selectedPositions.length===this.positions.length},someSelected(){return this.selectedPositions.length>0&&!this.allSelected},bulkActions(){return q(this.selectedPositions,this.transitionsById,{complete:Object.values(b),allow:(e,t)=>t!=="start_production"||e.target==="internal"})},bulkMove(){return this.canBulkMove?{labels:this.selectedLabels,disabled:this.bulkRunning}:null},canBulkMove(){return this.canWork&&this.acl.can("ld_ordo.move")&&G(this.positions,this.canMove)},bulkSorted(){const e=this.bulkActions.actions;return{first:e.filter(t=>this.nextOf(t.action)),rest:e.filter(t=>!this.nextOf(t.action))}},bulkAction(){return this.bulk?this.bulk.action:null},bulkTo(){var e;return((e=this.bulkActions.actions.find(t=>t.action===this.bulkAction))==null?void 0:e.to)||null},bulkReasonRequired(){var e;return!!((e=this.bulk)!=null&&e.action)&&N(this.bulk.action)},canMove(){return this.canWork&&this.acl.can("ld_ordo.move")},selectedLabels(){return Object.fromEntries(this.selectedPositions.map(e=>[e.id,this.title(e)]))},bulkCanSubmit(){return!!this.bulk&&!this.bulkRunning&&!!this.bulkAction&&(!this.bulkReasonRequired||this.bulk.reason.trim()!=="")}},watch:{"$route.query.term"(e){e&&this.searchFromRoute()},ordoOrderId(){this.filePosition=null},activeArea(e){this.searchIds=null,this.limit=25,this.stateFilter="all",this.dueFilterChosen||(this.dueFilter=w(e)),this.dueTotals={today:null,all:null},this.page=1,this.load()}},created(){this.loadStateNames(),this.load(),this.offMoved=j(()=>{this.selectedIds=[],this.load()})},mounted(){this.scanReader=H({onScan:e=>this.onScan(e)}),document.addEventListener("keydown",this.onKeydown,!0),this.searchFromRoute()},beforeUnmount(){var e;document.removeEventListener("keydown",this.onKeydown,!0),(e=this.offMoved)==null||e.call(this)},methods:{criteria(e,t=this.dueFilter){const s=new o(this.page,this.limit);return s.addFilter(o.equalsAny("stateMachineState.technicalName",e)),t==="today"&&s.addFilter(this.dueTodayFilter()),this.activeArea==="production"&&s.addFilter(o.multi("OR",[o.not("AND",[o.equals("stateMachineState.technicalName","released")]),o.equals("target","internal")])),s},async load(){if(!this.activeArea||this.ordoOrderId)return;this.isLoading=!0;const e=this.activeArea,t=this.stateFilter==="all"?this.areaStates:[this.stateFilter],s=this.searchIds?new o(this.page,this.limit):this.criteria(t);this.searchIds&&s.addFilter(o.equalsAny("id",this.searchIds)),s.addAssociation("stateMachineState").addAssociation("orderLineItem"),s.addAssociation("ordoOrder.order.orderCustomer"),s.addSorting(o.sort("ordoOrder.order.orderDateTime","ASC")),s.addSorting(o.sort("orderLineItem.position","ASC")),s.setTotalCountMode(1);try{const i=await this.repository.search(s);if(e!==this.activeArea)return;this.today=new Date,this.positions=L([...i],this.today),this.total=i.total,this.selectedIds=this.selectedIds.filter(r=>this.positions.some(l=>l.id===r)),this.transitionsById={},this.loadSelectedTransitions(),this.loadDeadlines(),this.loadMarks()}finally{this.isLoading=!1}this.searchIds||this.loadCounts()},onKeydown(e){var t,s;if(!this.activeArea||this.bulk||document.querySelector(".sw-modal, .mt-modal")){(t=this.scanReader)==null||t.reset();return}(s=this.scanReader)!=null&&s.handle(e)&&(e.preventDefault(),e.stopPropagation())},searchFromRoute(){var s,i;const e=(i=(s=this.$route)==null?void 0:s.query)==null?void 0:i.term;if(typeof e!="string"||e.trim().length<2)return;const t={...this.$route.query};delete t.term,this.$router.replace({name:this.$route.name,params:this.$route.params,query:t}).catch(()=>{}),this.term=e,this.search()},onScan(e){this.term=e,this.search()},async search(){var t,s,i,r;const e=D(this.term);if(this.term=e,!(e.length<2||this.isSearching)){this.isSearching=!0,this.opusHint=null,this.searchHits=null;try{let l=k(e)?await this.searchId(e):await this.searchNumber(e);!l.orders.length&&k(e)&&(l=await this.searchNumber(e));const{orders:n,positions:a,hits:d}=l;if(!n.length&&!a.length){k(e)&&this.hasOpus()?this.opusHint={term:e}:this.createNotificationInfo({message:this.$tc("ld-ordo.search.none",0,{term:e})});return}if(this.term="",n.length===1){this.openTask({ordoOrderId:n[0],positionId:a.length===1?a[0]:null});return}if((d==null?void 0:d.length)>1){this.searchHits={term:e,hits:d,positions:a,more:n.length>d.length};return}await this.showInList(e,a)}catch(l){this.createNotificationError({message:((r=(i=(s=(t=l==null?void 0:l.response)==null?void 0:t.data)==null?void 0:s.errors)==null?void 0:i[0])==null?void 0:r.detail)||this.$tc("ld-ordo.search.error")})}finally{this.isSearching=!1}}},async searchNumber(e){const t=p(),{data:s}=await this.httpClient.get("/_action/ld-ordo/search",{headers:t,params:{term:e}});return{orders:(s==null?void 0:s.ordoOrderIds)||[],positions:(s==null?void 0:s.positionIds)||[],hits:(s==null?void 0:s.hits)||[]}},async showInList(e,t){this.ordoOrderId&&await this.$router.push({name:"ld.ordo.workspace",params:{area:this.activeArea}}),this.searchTerm=e,this.searchIds=t.length?t:["00000000000000000000000000000000"],this.page=1,this.load()},openHit(e){this.searchHits=null,this.openTask({ordoOrderId:e.ordoOrderId,positionId:e.positionId||null})},showHitsInList(){const{term:e,positions:t}=this.searchHits||{};this.searchHits=null,this.showInList(e||"",t||[])},async searchId(e){const t=e.toLowerCase(),s=new o(1,50);s.addFilter(o.multi("OR",[o.equals("id",t),o.equals("ordoOrderId",t),o.equals("orderLineItemId",t),o.equals("ordoOrder.orderId",t)]));const r=[...await this.repository.search(s)],l=[...new Set(r.map(a=>a.ordoOrderId))],n=r.filter(a=>a.id===t||a.orderLineItemId===t);return{orders:l,positions:(n.length?n:r).map(a=>a.id)}},hasOpus(){return Shopware.Module.getModuleRegistry().has("ld-opus")},openOpus(){var t;const e=(t=this.opusHint)==null?void 0:t.term;this.opusHint=null,e&&this.$router.push({path:"/opus",query:{term:e}})},clearSearch(){this.searchIds=null,this.searchTerm="",this.term="",this.page=1,this.load()},openTask({ordoOrderId:e,positionId:t}){e&&this.$router.push({name:"ld.ordo.workspaceOrder",params:{area:this.activeArea,id:e},query:t?{position:t}:{}})},number(e){return T(e)},async loadCounts(){var d,h;const e=this.activeArea,t=this.criteria(this.areaStates);t.setLimit(1),t.addAggregation(o.terms("states","stateMachineState.technicalName",null,null,null));const s=this.dueFilter==="today"?"all":"today",i=this.criteria(this.areaStates,s);i.setPage(1),i.setLimit(1),i.setTotalCountMode(1);const[r,l]=await Promise.all([this.repository.search(t),this.repository.search(i)]);if(e!==this.activeArea)return;const n=((h=(d=r.aggregations)==null?void 0:d.states)==null?void 0:h.buckets)||[];this.counts=Object.fromEntries(n.map(c=>[c.key,c.count]));const a=Object.values(this.counts).reduce((c,m)=>c+m,0);this.dueTotals={[this.dueFilter]:a,[s]:l.total}},dueTodayFilter(){return _(o,R(new Date))},onFileActionChanged(){var e,t;(t=(e=this.$refs.orderFile)==null?void 0:e.load)==null||t.call(e)},resetFilters(){this.dueFilter="all",this.stateFilter="all",this.page=1,this.load()},setDueFilter(e){this.dueFilter!==e&&(this.dueFilter=e,this.dueFilterChosen=!0,this.page=1,this.load())},async loadStateNames(){const e=new o(1,50);e.addFilter(o.equals("stateMachine.technicalName","ld_ordo_position.state"));const t=await this.repositoryFactory.create("state_machine_state").search(e);this.stateNames=Object.fromEntries(t.map(s=>[s.technicalName,x(this,s)]))},setStateFilter(e){this.stateFilter=e,this.page=1,this.load()},onPageChange({page:e}){this.page=e,this.load()},openFile(e){this.$router.push({name:"ld.ordo.workspaceOrder",params:{area:this.activeArea,id:e.ordoOrderId}})},closeOrder(){this.$router.push({name:"ld.ordo.workspace",params:{area:this.activeArea}}).then(()=>{f(),this.taskKey+=1,this.load()})},completeAction(e){var s;const t=b[(s=e.stateMachineState)==null?void 0:s.technicalName]||null;return t==="start_production"&&e.target!=="internal"?null:t},nextOf(e){const t={release:"production",ready:"shipping"}[e];return t?{label:this.$tc(`ld-ordo.workspace.areas.${t}.title`),final:!1}:e==="ship"?{label:"",final:!0}:null},bulkNextStepOf(e){const t=this.positions.find(i=>i.id===e),s=t?this.nextStep(t):null;return s&&!s.requiresSubsteps?s:null},onNextAll(){const e=this.bulkSorted.first[0];e&&!this.bulkRunning&&this.startBulk(e.action)},nextStep(e){const t=this.canWork?this.completeAction(e):null;if(!t)return null;if(t==="start_production")return{next:this.nextOf("ready"),substeps:[{key:t,label:this.$tc("ld-ordo.nextStep.start"),icon:"regular-play",done:!1}],requiresSubsteps:!0};const s=this.nextOf(t);return s?{next:s,outbound:t==="ship"?this.$tc("ld-ordo.nextStep.customer"):"",consequence:t==="ship"?this.$tc("ld-ordo.nextStep.shipConsequence"):""}:null},row(e){var i,r;const t=(i=e.stateMachineState)==null?void 0:i.technicalName,s=[];return e.holdReason&&s.push({key:"hold",label:e.holdReason,color:"c4"}),e.supplierReference&&s.push({key:"ref",label:this.$tc("ld-ordo.supplierReference.short",0,{reference:e.supplierReference})}),s.push(...z({deviation:this.deviations[e.id]},(l,n)=>this.$tc(l,n,{count:n}))),{id:e.id,label:this.title(e),quantity:(r=e.orderLineItem)!=null&&r.quantity?this.$tc("ld-ordo.workspace.quantity",0,{count:e.orderLineItem.quantity}):"",due:v(e),status:t?{state:g(t),label:this.stateNames[t]||t}:null,flags:s,nextStep:this.nextStep(e),...K(e,{positionId:e.id,label:this.title(e),fallback:this.canWork&&this.canMove}),moveIn:this.moveIns[e.id]||null}},actionName(e){const t=this.nextOf(e);return t?t.final?this.$tc("ld-ordo.nextStep.finish"):this.$tc("ld-ordo.nextStep.to",0,{station:t.label}):e==="start_production"?this.$tc("ld-ordo.nextStep.start"):this.$tc(`ld-ordo.actions.${e}`)},bulkLabel(e){const t=this.selectedIds.length,s=this.nextOf(e);return s?s.final?`${this.$tc("ld-ordo.nextStep.finish")} (${t})`:this.$tc("ld-ordo.nextStep.toCount",0,{station:s.label,count:t}):`${e==="start_production"?this.$tc("ld-ordo.nextStep.start"):this.$tc(`ld-ordo.actions.${e}`)} (${t})`},setGroupSelection(e,t){this.setSelection(t)},setSelection(e){this.selectedIds=[...new Set(e||[])],this.loadSelectedTransitions()},async loadMarks(){var d,h;const e=this.positions.map(c=>c.id);if(!e.length){this.moveIns={},this.deviations={};return}const t=((h=(d=Shopware.Store.get("session"))==null?void 0:d.currentUser)==null?void 0:h.id)||null,s=this.acl.can("ld_ordo.chef"),i=new o(1,100);i.addFilter(o.equalsAny("positionId",e)),i.addFilter(o.equalsAny("state",["open","started"])),i.addSorting(o.sort("createdAt","DESC"));const r=new o(1,200);r.addFilter(o.equalsAny("positionId",e)),r.addFilter(o.not("AND",[o.equals("state","withdrawn")]));const[l,n]=await Promise.all([this.acl.can("ld_ordo_move:read")?this.repositoryFactory.create("ld_ordo_move").search(i).catch(()=>[]):[],this.acl.can("ld_ordo_deviation:read")?this.repositoryFactory.create("ld_ordo_deviation").search(r).catch(()=>[]):[]]),a=B([...l]);this.moveIns=Object.fromEntries(Object.entries(a).map(([c,m])=>[c,E(m,{userId:t,chef:s,canReturn:this.canWork})])),this.deviations=W([...n])},async loadDeadlines(){const e=this.positions.map(t=>t.id);this.deadlines=e.length?await P(this.httpClient,p(),e):{}},deadlineOf(e){var r;const t=(e.positions||[]).map(l=>this.deadlines[l.id]?{...this.deadlines[l.id],position:l}:null),s=M(t);if(!s)return null;const i=e.positions.length>1?this.$tc("ld-ordo.deadline.position",0,{number:s.position.positionIndex??((r=s.position.orderLineItem)==null?void 0:r.position)??""}):"";return{deadline:s,prefix:i}},positionKeys(e){return(e.positions||[]).map(t=>t.id)},positionOf(e,t){return e.positions.find(s=>s.id===(t==null?void 0:t.id))||null},onCardNext(e,{position:t,reason:s}){const i=this.positionOf(e,t),r=i?this.completeAction(i):null;r&&r!=="start_production"&&this.runAction(e,i,r,s)},onCardSubstep(e,{position:t,key:s}){const i=this.positionOf(e,t);i&&s==="start_production"&&this.runAction(e,i,s,"")},async runAction(e,t,s,i){if(!this.busyOrder){this.busyOrder=e.ordoOrderId;try{await this.httpClient.post(`/_action/ld-ordo/position/${t.id}/transition/${s}`,{reason:(i||"").trim()},{headers:p()}),this.createNotificationSuccess({message:this.$tc("ld-ordo.workspace.actionDone",0,{position:this.title(t)})}),f(),await this.load()}catch(r){this.createNotificationError({message:this.rejectionText(O(r))})}finally{this.busyOrder=null}}},loadMore(){this.limit=this.page*this.limit+25,this.page=1,this.load()},title(e){return F(e)},due(e){const t=v(e),{kind:s,days:i}=A(t,this.today);return s==="overdue"?{day:t,state:"err",label:this.$tc("ld-ordo.workspace.due.overdue",-i,{days:-i})}:s==="today"?{day:t,state:"warn",label:this.$tc("ld-ordo.workspace.due.today")}:s==="tomorrow"?{day:t,state:"warn",label:this.$tc("ld-ordo.workspace.due.tomorrow")}:{day:t,state:null,label:t?this.$tc("ld-ordo.workspace.due.later",i,{days:i}):""}},formatDay(e){return y(e)},isSelected(e){return this.selectedIds.includes(e.id)},toggle(e,t){this.selectedIds=t?[...new Set([...this.selectedIds,e.id])]:this.selectedIds.filter(s=>s!==e.id),this.loadSelectedTransitions()},toggleAll(e){this.selectedIds=e?this.positions.map(t=>t.id):[],this.loadSelectedTransitions()},clearSelection(){this.selectedIds=[]},async loadSelectedTransitions(){const e=this.selectedIds.filter(s=>!this.transitionsById[s]);if(!e.length)return;this.bulkLoading=!0;const t=p();try{const s=await Promise.all(e.map(i=>this.httpClient.get(`/_action/ld-ordo/position/${i}/transitions`,{headers:t}).then(({data:r})=>[i,(r==null?void 0:r.transitions)||[]]).catch(()=>[i,[]])));this.transitionsById={...this.transitionsById,...Object.fromEntries(s)}}finally{this.bulkLoading=this.selectedIds.some(s=>!this.transitionsById[s])}},bulkVariant(e){return e==="cancel"?"critical":Object.values(b).includes(e)?"primary":"secondary"},startBulk(e){const t=[...this.selectedPositions],s=!e||S(e,t.length);this.bulk={action:e,target:null,reason:"",positions:t,confirm:s},s||this.runBulk()},closeBulk(){this.bulkRunning||(this.bulk=null)},async runBulk(e=null){const t=this.bulkAction;if(!t||this.bulkRunning)return;const{positions:s}=this.bulk,i=(e==null?void 0:e.reason)??this.bulk.reason??"",r=p();this.bulkRunning=!0,this.bulkProgress=0;try{const{done:l,rejected:n}=await $(s,a=>this.httpClient.post(`/_action/ld-ordo/position/${a.id}/transition/${t}`,{reason:i.trim()},{headers:r}),a=>{this.bulkProgress=a});this.bulkResult={done:l.length,rejected:n.map(a=>({id:a.position.id,title:this.title(a.position),reason:this.rejectionText(a)}))},this.selectedIds=n.map(a=>a.position.id)}finally{this.bulkRunning=!1,this.bulk=null}f(),this.load()},rejectionText({status:e,detail:t}){return e===403?this.$tc("ld-ordo.workspace.bulk.denied"):e===404?this.$tc("ld-ordo.workspace.bulk.notFound"):t||this.$tc("ld-ordo.workspace.bulk.failed",0,{status:e||"–"})},order(e){var t;return((t=e.ordoOrder)==null?void 0:t.order)||null},customerName(e){var s;const t=(s=this.order(e))==null?void 0:s.orderCustomer;return t?t.company||`${t.firstName||""} ${t.lastName||""}`.trim():"–"},designState:g,formatDate(e){return e?y(e):"–"}}};export{ee as default};
