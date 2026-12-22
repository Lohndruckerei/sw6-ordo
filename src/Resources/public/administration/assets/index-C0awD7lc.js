import{i as l,d as i,a as o,b as a}from"./service-api-DbbZABNK.js";/* empty css                        */import{y as s,r as d}from"./ld-ordo-BStD9jcX.js";import{i as c,g as n}from"./global-search-D6a4zXq5.js";const{Mixin:f}=Shopware,m=25,w={template:`
<ldd-workspace-frame
    class="lo-service-page lo-offers-open"
    route="ld.ordo.workspace"
    :title="$tc('ld-ordo.workspace.title')"
    icon="regular-file-text"
    :heading="$tc('ld-ordo-service.offers.title')"
    :info="$tc('ld-ordo-service.offers.info')"
>
    <template #search>
        <mt-search :model-value="term" :placeholder="$tc('ld-ordo-service.offers.search')" size="small" @update:model-value="onSearch" />
    </template>

    <div class="lo-service-page__body">
        <ldd-help-hint :title="$tc('ld-ordo-service.offers.hintTitle')">{{ $tc('ld-ordo-service.offers.hint') }}</ldd-help-hint>
        <ldd-tabs :items="tabs" :active="filter" :aria-label="$tc('ld-ordo-service.offers.title')" @select="select" />

        <sw-skeleton v-if="loading && !loaded" />
        <mt-banner v-else-if="error" variant="critical">{{ error }}</mt-banner>
        <div v-else-if="loaded && !items.length" class="lo-search-all-empty">
            <mt-empty-state
                :headline="$tc('ld-ordo-service.offers.emptyTitle')"
                :description="$tc('ld-ordo-service.offers.emptyText')"
                icon="regular-file-text"
            />
            <!-- 1.41 W1: Filter ohne Treffer → Begriff an die Suche für alles -->
            <lo-search-all :term="term" />
        </div>
        <template v-else>
            <table class="lo-service-page__table">
                <thead>
                    <tr>
                        <th>{{ $tc('ld-ordo-service.offers.colOffer') }}</th>
                        <th>{{ $tc('ld-ordo-service.offers.colCustomer') }}</th>
                        <th class="is--number">{{ $tc('ld-ordo-service.offers.colTotal') }}</th>
                        <th>{{ $tc('ld-ordo-service.offers.colValid') }}</th>
                        <th>{{ $tc('ld-ordo-service.offers.colState') }}</th>
                        <th>{{ $tc('ld-ordo-service.offers.colFollowUp') }}</th>
                        <th />
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="item in items" :key="item.id">
                        <td><b>{{ item.number }}</b><div class="ldd-muted">{{ day(item.date) }}</div></td>
                        <td>{{ item.customerName || '–' }}<div class="ldd-muted">{{ item.email || '' }}</div></td>
                        <td class="is--number">{{ money(item.totalNet, item.currency) }}</td>
                        <td>
                            <ldd-status v-if="item.expired && item.status !== 'ordered'" state="warn" :label="$tc('ld-ordo-service.offers.expired', 0, { date: day(item.validUntil) })" />
                            <span v-else>{{ day(item.validUntil) }}</span>
                        </td>
                        <td>
                            <ldd-status :state="statusState(item)" :label="statusLabel(item)" />
                            <div v-if="item.status === 'ordered' && item.orderNumber" class="ldd-muted">
                                <router-link :to="orderRoute(item)">{{ $tc('ld-ordo-service.offers.order', 0, { number: item.orderNumber }) }}</router-link>
                            </div>
                            <div v-if="item.status === 'closed' && item.closedReason" class="ldd-muted">{{ $tc('ld-ordo-service.offers.reasons.' + item.closedReason) }}</div>
                        </td>
                        <td>
                            <ldd-status v-if="item.followUpAt" :state="isDue(item.followUpAt) ? 'warn' : 'ok'" :label="day(item.followUpAt)" />
                            <span v-else class="ldd-muted">–</span>
                        </td>
                        <td class="lo-service-page__actions">
                            <lo-contact-buttons v-if="hasContactButtons" compact context="offer" :context-id="item.id" @logged="load" />
                            <sw-context-button :title="$tc('ld-ordo-service.offers.actions')">
                                <sw-context-menu-item :disabled="!canEdit || isClosed(item)" @click="openFollowUp(item)">
                                    {{ $tc('ld-ordo-service.offers.followUp') }}
                                </sw-context-menu-item>
                                <sw-context-menu-item @click="pdf(item)">{{ $tc('ld-ordo-service.offers.pdf') }}</sw-context-menu-item>
                                <sw-context-menu-item :disabled="!canEdit || !item.email" @click="resend(item)">{{ $tc('ld-ordo-service.offers.resend') }}</sw-context-menu-item>
                                <sw-context-menu-item v-if="item.status === 'closed'" :disabled="!canEdit" @click="reopen(item)">
                                    {{ $tc('ld-ordo-service.offers.reopen') }}
                                </sw-context-menu-item>
                                <sw-context-menu-item v-else :disabled="!canEdit || item.status === 'ordered'" variant="danger" @click="openClose(item)">
                                    {{ $tc('ld-ordo-service.offers.close') }}
                                </sw-context-menu-item>
                            </sw-context-button>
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

    <sw-modal v-if="followUpFor" :title="$tc('ld-ordo-service.offers.followUpTitle', 0, { number: followUpFor.number })" variant="small" @modal-close="followUpFor = null">
        <ldd-date-field
            v-model="followUpAt"
            date-type="date"
            required
            :label="$tc('ld-ordo-service.offers.followUpAt')"
            :help-text="$tc('ld-ordo-service.offers.followUpAtHelp')"
        />
        <mt-text-field
            v-model="followUpText"
            :label="$tc('ld-ordo-service.offers.followUpText')"
            :help-text="$tc('ld-ordo-service.offers.followUpTextHelp')"
        />
        <template #modal-footer>
            <mt-button variant="secondary" size="small" @click="followUpFor = null">{{ $tc('global.default.cancel') }}</mt-button>
            <mt-button variant="primary" size="small" :disabled="!followUpAt || saving" :is-loading="saving" @click="saveFollowUp">
                {{ $tc('ld-ordo-service.offers.followUpSave') }}
            </mt-button>
        </template>
    </sw-modal>

    <sw-modal v-if="closeFor" :title="$tc('ld-ordo-service.offers.closeTitle', 0, { number: closeFor.number })" variant="small" @modal-close="closeFor = null">
        <mt-select
            v-model="closeReason"
            required
            :label="$tc('ld-ordo-service.offers.closeReason')"
            :help-text="$tc('ld-ordo-service.offers.closeReasonHelp')"
            :options="reasonOptions"
        />
        <mt-textarea
            v-model="closeNote"
            :required="closeReason === 'other'"
            :label="$tc('ld-ordo-service.offers.closeNote')"
            :help-text="$tc('ld-ordo-service.offers.closeNoteHelp')"
        />
        <template #modal-footer>
            <mt-button variant="secondary" size="small" @click="closeFor = null">{{ $tc('global.default.cancel') }}</mt-button>
            <mt-button variant="primary" size="small" :disabled="!closeReason || (closeReason === 'other' && !closeNote.trim()) || saving" :is-loading="saving" @click="saveClose">
                {{ $tc('ld-ordo-service.offers.closeSave') }}
            </mt-button>
        </template>
    </sw-modal>
</ldd-workspace-frame>`,inject:["acl"],mixins:[f.getByName("notification")],data(){return{items:[],total:0,page:1,limit:m,term:"",filter:"open",loading:!1,loaded:!1,error:null,saving:!1,followUpFor:null,followUpAt:null,followUpText:"",closeFor:null,closeReason:null,closeNote:"",searchTimer:null}},computed:{canEdit(){return this.acl.can("ld_ordo.service")||this.acl.can("ld_ordo.editor")},hasContactButtons(){return Shopware.Component.getComponentRegistry().has("lo-contact-buttons")},pages(){return Math.max(1,Math.ceil(this.total/this.limit))},tabs(){return[{name:"open",icon:"regular-file-text",label:this.$tc("ld-ordo-service.offers.tabOpen")},{name:"due",icon:"regular-clock",label:this.$tc("ld-ordo-service.offers.tabDue")},{name:"closed",icon:"regular-times-circle",label:this.$tc("ld-ordo-service.offers.tabClosed")},{name:"ordered",icon:"regular-shopping-bag",label:this.$tc("ld-ordo-service.offers.tabOrdered")},{name:"all",icon:"regular-list",label:this.$tc("ld-ordo-service.offers.tabAll")}]},reasonOptions(){return["lost","no_response","replaced","other"].map(e=>({value:e,label:this.$tc(`ld-ordo-service.offers.reasons.${e}`)}))}},created(){var t,r;const e=(r=(t=this.$route)==null?void 0:t.query)==null?void 0:r.term;typeof e=="string"&&e&&(this.term=e,this.filter="all"),this.load()},methods:{day(e){return a(e)},isDue:l,isClosed(e){return e.status==="closed"||e.status==="ordered"},money(e,t){return d(Number(e||0),{currency:t||null})},statusState(e){return{ordered:"ok",closed:"off",opened:"ok",sent:"ok",created:"warn",expired:"warn"}[e.status]||"off"},statusLabel(e){return this.$tc(`ld-ordo-service.offers.status.${e.status}`)},orderRoute(e){return{name:"sw.order.detail",params:{id:e.orderId}}},params(){const e={page:this.page,limit:this.limit,term:this.term||void 0};return(this.filter==="open"||this.filter==="due")&&(e.open=1,e.sort="followUpAt"),this.filter==="due"&&(e.followUpDue=1),(this.filter==="closed"||this.filter==="ordered")&&(e.status=this.filter),e},async load(){this.loading=!0,this.error=null;try{const e=await o.offers(this.params());this.items=e.items||[],this.total=e.total||0}catch(e){this.error=s(e,this.$tc("ld-ordo-service.offers.loadError"))}finally{this.loading=!1,this.loaded=!0}},select(e){this.filter=e,this.go(1)},go(e){this.page=e,this.load()},onSearch(e){if(this.term=e||"",window.clearTimeout(this.searchTimer),c(this.term)){this.searchTimer=window.setTimeout(()=>this.$router.push(n(this.term)).catch(()=>{}),300);return}this.searchTimer=window.setTimeout(()=>this.go(1),300)},openFollowUp(e){const t=new Date;t.setDate(t.getDate()+3),this.followUpFor=e,this.followUpAt=t.toISOString().slice(0,10),this.followUpText=this.$tc("ld-ordo-service.offers.followUpDefault",0,{number:e.number})},async saveFollowUp(){this.saving=!0;try{await o.followUp({offerId:this.followUpFor.id,dueAt:this.followUpAt,text:this.followUpText||this.followUpFor.number}),this.createNotificationSuccess({message:this.$tc("ld-ordo-service.offers.followUpDone")}),this.followUpFor=null,this.load()}catch(e){this.createNotificationError({message:s(e,this.$tc("ld-ordo-service.offers.saveError"))})}finally{this.saving=!1}},openClose(e){this.closeFor=e,this.closeReason=null,this.closeNote=""},async saveClose(){this.saving=!0;try{await o.closeOffer(this.closeFor.id,{reason:this.closeReason,note:this.closeNote}),this.closeFor=null,this.load()}catch(e){this.createNotificationError({message:s(e,this.$tc("ld-ordo-service.offers.saveError"))})}finally{this.saving=!1}},async reopen(e){try{await o.reopenOffer(e.id),this.load()}catch(t){this.createNotificationError({message:s(t,this.$tc("ld-ordo-service.offers.saveError"))})}},async resend(e){try{await o.resendOffer(e.id),this.createNotificationSuccess({message:this.$tc("ld-ordo-service.offers.resent",0,{email:e.email})}),this.load()}catch(t){this.createNotificationError({message:s(t,this.$tc("ld-ordo-service.offers.saveError"))})}},async pdf(e){try{i(await o.offerPdf(e.id),`${e.number}.pdf`)}catch(t){this.createNotificationError({message:s(t,this.$tc("ld-ordo-service.offers.loadError"))})}}}};export{w as default};
