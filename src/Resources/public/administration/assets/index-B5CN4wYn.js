import{a as i,b as s}from"./service-api-C4dEzHOY.js";import{RETURN_STATES as a}from"./index-CyleJ4_f.js";/* empty css                        */import{n as l}from"./ld-ordo-DrACa258.js";import{i as d,g as n}from"./global-search-CzQvulN9.js";import{l as c}from"./toolbox-c40IBtle.js";import{o as m}from"./move-h1UE-2cA.js";const{Criteria:u}=Shopware.Data,h=25,$={template:`
<ldd-workspace-frame
    class="lo-service-page lo-returns"
    route="ld.ordo.workspace"
    :title="$tc('ld-ordo.workspace.title')"
    icon="regular-undo"
    :heading="$tc('ld-ordo-service.returns.title')"
    :info="$tc('ld-ordo-service.returns.info')"
>
    <template #search>
        <mt-search :model-value="term" :placeholder="$tc('ld-ordo-service.returns.search')" size="small" @update:model-value="onSearch" />
    </template>

    <div class="lo-service-page__body">
        <ldd-help-hint :title="$tc('ld-ordo-service.returns.hintTitle')">{{ $tc('ld-ordo-service.returns.hint') }}</ldd-help-hint>
        <ldd-tabs :items="tabs" :active="filter" :aria-label="$tc('ld-ordo-service.returns.title')" @select="select" />

        <sw-skeleton v-if="loading && !loaded" />
        <mt-banner v-else-if="error" variant="critical">{{ error }}</mt-banner>
        <div v-else-if="loaded && !items.length" class="lo-search-all-empty">
            <mt-empty-state
                :headline="$tc('ld-ordo-service.returns.emptyTitle')"
                :description="$tc('ld-ordo-service.returns.emptyText')"
                icon="regular-undo"
            />
            <!-- 1.41 W1: Filter ohne Treffer → Begriff an die Suche für alles -->
            <lo-search-all :term="term" />
        </div>
        <template v-else>
            <table class="lo-service-page__table">
                <thead>
                    <tr>
                        <th>{{ $tc('ld-ordo-service.returns.one') }}</th>
                        <th>{{ $tc('ld-ordo-service.returns.colOrder') }}</th>
                        <th>{{ $tc('ld-ordo-service.returns.colPositions') }}</th>
                        <th>{{ $tc('ld-ordo-service.returns.reason') }}</th>
                        <th>{{ $tc('ld-ordo-service.returns.colState') }}</th>
                        <th />
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="item in items" :key="item.id">
                        <td><a href="#" @click.prevent="openId = item.id"><b>{{ item.number }}</b></a><div class="ldd-muted">{{ day(item.createdAt) }}</div></td>
                        <td>
                            <router-link :to="{ name: 'sw.order.detail', params: { id: item.orderId } }">{{ item.orderNumber }}</router-link>
                            <div class="ldd-muted">{{ item.customerName }}</div>
                        </td>
                        <td>
                            <div v-for="p in item.positions" :key="p.orderLineItemId" class="lo-returns__position">
                                {{ p.label }} × {{ p.quantity }}
                                <ldd-position-tools
                                    v-if="boxes[p.orderLineItemId]"
                                    compact
                                    :move="{ positionIds: [boxes[p.orderLineItemId].positionId], labels: { [boxes[p.orderLineItemId].positionId]: p.label || '' } }"
                                    :move-button="boxes[p.orderLineItemId].moveButton"
                                    :return-button="boxes[p.orderLineItemId].returnButton"
                                />
                            </div>
                        </td>
                        <td>
                            {{ $tc('ld-ordo-service.returns.reasons.' + item.reason) }}
                            <ldd-chip v-if="item.customHint" color="neutral" icon="regular-exclamation-triangle" :label="$tc('ld-ordo-service.returns.custom')" :title="item.customHint" />
                        </td>
                        <td><ldd-status :state="state(item.state)" :label="$tc('ld-ordo-service.returns.states.' + item.state)" /></td>
                        <td class="lo-service-page__actions">
                            <lo-contact-buttons v-if="hasContactButtons" compact context="return" :context-id="item.id" />
                            <mt-button size="small" variant="secondary" @click="openId = item.id">{{ $tc('ld-ordo-service.returns.open') }}</mt-button>
                        </td>
                    </tr>
                </tbody>
            </table>
            <div v-if="total > limit" class="lo-service-page__pages">
                <mt-button size="small" variant="secondary" :disabled="page <= 1 || loading" @click="go(page - 1)">{{ $tc('ld-ordo-station.queue.prev') }}</mt-button>
                <span class="ldd-muted">{{ $tc('ld-ordo-station.queue.page', 0, { page, pages }) }}</span>
                <mt-button size="small" variant="secondary" :disabled="page >= pages || loading" @click="go(page + 1)">{{ $tc('ld-ordo-station.queue.next') }}</mt-button>
            </div>
        </template>
    </div>

    <lo-return-detail v-if="openId" :return-id="openId" @close="openId = null" @changed="load" />
</ldd-workspace-frame>`,data(){return{items:[],total:0,page:1,limit:h,term:"",filter:"open",loading:!1,loaded:!1,error:null,openId:null,searchTimer:null,boxes:{}}},computed:{hasContactButtons(){return Shopware.Component.getComponentRegistry().has("lo-contact-buttons")},pages(){return Math.max(1,Math.ceil(this.total/this.limit))},tabs(){const e={open:"regular-inbox",received:"regular-box",decided:"regular-flag",resolved:"regular-archive",all:"regular-list"};return Object.keys(e).map(t=>({name:t,icon:e[t],label:this.$tc(`ld-ordo-service.returns.tabs.${t}`)}))}},created(){var t,r;const e=(r=(t=this.$route)==null?void 0:t.query)==null?void 0:r.term;typeof e=="string"&&e&&(this.term=e,this.filter="all"),this.load(),this.offMoved=m(()=>this.loadBoxes())},beforeUnmount(){var e;(e=this.offMoved)==null||e.call(this)},methods:{day(e){return s(e)},state(e){return a[e]||"off"},async load(){this.loading=!0,this.error=null;try{const e=await i.returns({page:this.page,limit:this.limit,term:this.term||void 0,state:this.filter==="all"?void 0:this.filter});this.items=e.items||[],this.total=e.total||0,this.loadBoxes()}catch(e){this.error=l(e,this.$tc("ld-ordo-service.returns.loadError"))}finally{this.loading=!1,this.loaded=!0}},async loadBoxes(){var t;const e=this.items.flatMap(r=>(r.positions||[]).map(o=>o.orderLineItemId));if(!e.length||!((t=Shopware.Service("acl"))!=null&&t.can("ld_ordo_position:read"))){this.boxes={};return}this.boxes=(await c(Shopware.Service("repositoryFactory"),u,{lineItemIds:e})).byLineItem},select(e){this.filter=e,this.go(1)},go(e){this.page=e,this.load()},onSearch(e){if(this.term=e||"",window.clearTimeout(this.searchTimer),d(this.term)){this.searchTimer=window.setTimeout(()=>this.$router.push(n(this.term)).catch(()=>{}),300);return}this.searchTimer=window.setTimeout(()=>this.go(1),300)}}};export{$ as default};
