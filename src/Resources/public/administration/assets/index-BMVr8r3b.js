import{a as i,b as o}from"./service-api-C4dEzHOY.js";/* empty css                        */import{n as r}from"./ld-ordo-DrACa258.js";import{i as l,g as a}from"./global-search-CzQvulN9.js";import{l as n}from"./toolbox-c40IBtle.js";import{o as d}from"./move-h1UE-2cA.js";const{Mixin:c}=Shopware,m=25,u=["status","artwork","approval","shipment","pickup","split","change","cancel","feasibility","offer","return","other"],h=["phone","mail","self_service","none"],$={template:`
<ldd-workspace-frame
    class="lo-service-page lo-inquiries"
    route="ld.ordo.workspace"
    :title="$tc('ld-ordo.workspace.title')"
    icon="regular-comments"
    :heading="$tc('ld-ordo-service.inquiries.title')"
    :info="$tc('ld-ordo-service.inquiries.info')"
>
    <template #search>
        <mt-search :model-value="term" :placeholder="$tc('ld-ordo-service.inquiries.search')" size="small" @update:model-value="onSearch" />
    </template>
    <template #heading-actions>
        <mt-button v-if="canEdit" variant="primary" size="small" @click="openCreate">{{ $tc('ld-ordo-service.inquiries.create') }}</mt-button>
    </template>

    <div class="lo-service-page__body">
        <ldd-help-hint :title="$tc('ld-ordo-service.inquiries.hintTitle')">{{ $tc('ld-ordo-service.inquiries.hint') }}</ldd-help-hint>
        <div class="lo-service-page__filters">
            <ldd-tabs :items="tabs" :active="filter" :aria-label="$tc('ld-ordo-service.inquiries.title')" @select="select" />
            <mt-select
                :model-value="topic"
                size="small"
                :placeholder="$tc('ld-ordo-service.inquiries.allTopics')"
                :options="topicOptions"
                @update:model-value="onTopic"
            />
        </div>

        <sw-skeleton v-if="loading && !loaded" />
        <mt-banner v-else-if="error" variant="critical">{{ error }}</mt-banner>
        <div v-else-if="loaded && !items.length" class="lo-search-all-empty">
            <mt-empty-state
                :headline="$tc('ld-ordo-service.inquiries.emptyTitle')"
                :description="$tc('ld-ordo-service.inquiries.emptyText')"
                icon="regular-comments"
            />
            <!-- 1.41 W1: Filter ohne Treffer → Begriff an die Suche für alles -->
            <lo-search-all :term="term" />
        </div>
        <template v-else>
            <table class="lo-service-page__table">
                <thead>
                    <tr>
                        <th>{{ $tc('ld-ordo-service.inquiries.colNumber') }}</th>
                        <th>{{ $tc('ld-ordo-service.inquiries.colCustomer') }}</th>
                        <th>{{ $tc('ld-ordo-service.inquiries.colTopic') }}</th>
                        <th>{{ $tc('ld-ordo-service.inquiries.colMessage') }}</th>
                        <th>{{ $tc('ld-ordo-service.inquiries.colState') }}</th>
                        <th>{{ $tc('ld-ordo-service.inquiries.colDue') }}</th>
                        <th />
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="item in items" :key="item.id">
                        <td>
                            <a href="#" @click.prevent="openDetail(item)"><b>{{ item.number }}</b></a>
                            <div class="ldd-muted">{{ day(item.createdAt) }} · {{ $tc('ld-ordo-service.inquiries.channels.' + item.channel) }}</div>
                        </td>
                        <td>
                            {{ item.name || '–' }}
                            <div class="ldd-muted">{{ item.email || '' }}</div>
                            <div v-if="item.phone" class="ldd-muted">{{ item.phone }}</div>
                        </td>
                        <td>
                            {{ $tc('ld-ordo-service.inquiries.topics.' + item.topic) }}
                            <div v-if="item.orderNumber" class="ldd-muted">
                                <router-link :to="{ name: 'sw.order.detail', params: { id: item.orderId } }">{{ $tc('ld-ordo-service.inquiries.order', 0, { number: item.orderNumber }) }}</router-link>
                            </div>
                        </td>
                        <td class="lo-service-page__message">
                            <ldd-chip
                                v-if="item.callbackRequested"
                                color="neutral"
                                icon="regular-phone"
                                :label="$tc('ld-ordo-service.inquiries.callback') + (item.callbackTime ? ': ' + item.callbackTime : '')"
                            />
                            <div>{{ short(item.message) }}</div>
                        </td>
                        <td>
                            <ldd-status :state="statusState(item.status)" :label="$tc('ld-ordo-service.inquiries.status.' + item.status)" />
                            <div v-if="item.answerChannel" class="ldd-muted">{{ $tc('ld-ordo-service.inquiries.answers.' + item.answerChannel) }}</div>
                        </td>
                        <td>
                            <ldd-status v-if="item.dueAt" :state="item.overdue ? 'err' : 'ok'" :label="day(item.dueAt)" />
                            <span v-else class="ldd-muted">–</span>
                        </td>
                        <td class="lo-service-page__actions">
                            <lo-contact-buttons v-if="hasContactButtons" compact context="inquiry" :context-id="item.id" @logged="load" />
                            <ldd-position-tools
                                v-if="item.lineItemId && boxes[item.lineItemId]"
                                compact
                                :move="{ positionIds: [boxes[item.lineItemId].positionId], labels: { [boxes[item.lineItemId].positionId]: item.orderNumber || '' } }"
                                :move-button="boxes[item.lineItemId].moveButton"
                                :return-button="boxes[item.lineItemId].returnButton"
                            />
                            <sw-context-button :title="$tc('ld-ordo-service.inquiries.actions')">
                                <sw-context-menu-item @click="openDetail(item)">{{ $tc('ld-ordo-service.inquiries.details') }}</sw-context-menu-item>
                                <sw-context-menu-item :disabled="!canEdit || item.status !== 'open'" @click="setState(item, 'in_progress')">
                                    {{ $tc('ld-ordo-service.inquiries.toProgress') }}
                                </sw-context-menu-item>
                                <sw-context-menu-item :disabled="!canEdit || isDone(item)" @click="openAnswer(item, 'answered')">
                                    {{ $tc('ld-ordo-service.inquiries.toAnswered') }}
                                </sw-context-menu-item>
                                <sw-context-menu-item v-if="isDone(item)" :disabled="!canEdit" @click="setState(item, 'open')">
                                    {{ $tc('ld-ordo-service.inquiries.reopen') }}
                                </sw-context-menu-item>
                                <sw-context-menu-item v-else :disabled="!canEdit" variant="danger" @click="openAnswer(item, 'closed')">
                                    {{ $tc('ld-ordo-service.inquiries.toClosed') }}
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

    <sw-modal v-if="detail" :title="detail.number + ' – ' + $tc('ld-ordo-service.inquiries.topics.' + detail.topic)" @modal-close="detail = null">
        <dl class="lo-service-page__facts">
            <dt>{{ $tc('ld-ordo-service.inquiries.colCustomer') }}</dt>
            <dd>{{ detail.name || '–' }} · {{ detail.email || '–' }}{{ detail.phone ? ' · ' + detail.phone : '' }}</dd>
            <template v-if="detail.orderNumber">
                <dt>{{ $tc('ld-ordo-service.inquiries.colOrder') }}</dt>
                <dd>{{ detail.orderNumber }}{{ detail.positionLabel ? ' · ' + detail.positionLabel : '' }}</dd>
            </template>
            <template v-if="detail.callbackRequested">
                <dt>{{ $tc('ld-ordo-service.inquiries.callback') }}</dt>
                <dd>{{ detail.callbackTime || '–' }}</dd>
            </template>
            <dt>{{ $tc('ld-ordo-service.inquiries.colState') }}</dt>
            <dd>{{ $tc('ld-ordo-service.inquiries.status.' + detail.status) }}{{ detail.answerChannel ? ' (' + $tc('ld-ordo-service.inquiries.answers.' + detail.answerChannel) + ')' : '' }}</dd>
        </dl>
        <h4>{{ $tc('ld-ordo-service.inquiries.colMessage') }}</h4>
        <div class="lo-service-page__text">{{ detail.message }}</div>
        <mt-banner v-if="detail.selfService" variant="info" :title="$tc('ld-ordo-service.inquiries.selfServiceTitle')">
            {{ detail.selfService.text }}
            <span v-if="detail.selfServiceShown" class="ldd-muted"> {{ $tc('ld-ordo-service.inquiries.selfServiceShown') }}</span>
        </mt-banner>
        <template v-if="detail.note">
            <h4>{{ $tc('ld-ordo-service.inquiries.note') }}</h4>
            <div class="lo-service-page__text">{{ detail.note }}</div>
        </template>
        <h4>{{ $tc('ld-ordo-service.inquiries.history') }}</h4>
        <ul class="lo-service-page__history">
            <li v-for="(entry, index) in detail.history" :key="index">
                <span class="ldd-muted">{{ day(entry.at) }}{{ entry.by ? ' · ' + entry.by : '' }}</span> {{ entry.message }}
            </li>
        </ul>
        <template #modal-footer>
            <lo-contact-buttons v-if="hasContactButtons" context="inquiry" :context-id="detail.id" @logged="openDetail(detail)" />
            <mt-button v-if="detail.orderId && canReturn && !detail.returnId" size="small" variant="secondary" @click="returnFor = detail">
                {{ $tc('ld-ordo-service.returns.create') }}
            </mt-button>
            <router-link v-if="detail.returnId" :to="{ name: 'ld.ordo.returns' }">{{ $tc('ld-ordo-service.inquiries.returnLinked') }}</router-link>
            <mt-button variant="secondary" size="small" @click="detail = null">{{ $tc('global.default.close') }}</mt-button>
        </template>
    </sw-modal>

    <lo-return-create v-if="returnFor" :order-id="returnFor.orderId" :inquiry-id="returnFor.id" @close="returnFor = null" @created="onReturnCreated" />

    <sw-modal v-if="answerFor" :title="$tc('ld-ordo-service.inquiries.answerTitle', 0, { number: answerFor.item.number })" variant="small" @modal-close="answerFor = null">
        <mt-select
            v-model="answerChannel"
            required
            :label="$tc('ld-ordo-service.inquiries.answerChannel')"
            :help-text="$tc('ld-ordo-service.inquiries.answerChannelHelp')"
            :options="answerOptions"
        />
        <mt-textarea
            v-model="answerNote"
            :label="$tc('ld-ordo-service.inquiries.note')"
            :help-text="$tc('ld-ordo-service.inquiries.noteHelp')"
        />
        <template #modal-footer>
            <mt-button variant="secondary" size="small" @click="answerFor = null">{{ $tc('global.default.cancel') }}</mt-button>
            <mt-button variant="primary" size="small" :disabled="!answerChannel || saving" :is-loading="saving" @click="saveAnswer">
                {{ $tc(answerFor.status === 'closed' ? 'ld-ordo-service.inquiries.toClosed' : 'ld-ordo-service.inquiries.toAnswered') }}
            </mt-button>
        </template>
    </sw-modal>

    <sw-modal v-if="createForm" :title="$tc('ld-ordo-service.inquiries.create')" @modal-close="createForm = null">
        <mt-select
            v-model="createForm.channel"
            required
            :label="$tc('ld-ordo-service.inquiries.channel')"
            :help-text="$tc('ld-ordo-service.inquiries.channelHelp')"
            :options="channelOptions"
        />
        <sw-entity-single-select
            v-model:value="createForm.orderId"
            entity="order"
            label-property="orderNumber"
            :label="$tc('ld-ordo-service.inquiries.colOrder')"
            :help-text="$tc('ld-ordo-service.inquiries.orderHelp')"
        />
        <mt-select
            v-model="createForm.topic"
            required
            :label="$tc('ld-ordo-service.inquiries.colTopic')"
            :help-text="$tc('ld-ordo-service.inquiries.topicHelp')"
            :options="topicOptions"
        />
        <mt-textarea
            v-model="createForm.message"
            required
            :label="$tc('ld-ordo-service.inquiries.colMessage')"
            :help-text="$tc('ld-ordo-service.inquiries.messageHelp')"
        />
        <template v-if="!createForm.orderId">
            <mt-text-field v-model="createForm.name" :label="$tc('ld-ordo-service.inquiries.name')" :help-text="$tc('ld-ordo-service.inquiries.nameHelp')" />
            <mt-email-field v-model="createForm.email" :label="$tc('ld-ordo-service.inquiries.email')" :help-text="$tc('ld-ordo-service.inquiries.emailHelp')" />
        </template>
        <mt-text-field v-model="createForm.phone" :label="$tc('ld-ordo-service.inquiries.phone')" :help-text="$tc('ld-ordo-service.inquiries.phoneHelp')" />
        <mt-checkbox v-model:checked="createForm.callbackRequested" :label="$tc('ld-ordo-service.inquiries.callbackRequested')" :help-text="$tc('ld-ordo-service.inquiries.callbackHelp')" />
        <template #modal-footer>
            <mt-button variant="secondary" size="small" @click="createForm = null">{{ $tc('global.default.cancel') }}</mt-button>
            <mt-button variant="primary" size="small" :disabled="!canCreate || saving" :is-loading="saving" @click="saveCreate">{{ $tc('ld-ordo-service.inquiries.createSave') }}</mt-button>
        </template>
    </sw-modal>
</ldd-workspace-frame>`,inject:["acl"],mixins:[c.getByName("notification")],data(){return{items:[],total:0,page:1,limit:m,term:"",filter:"open",topic:null,loading:!1,loaded:!1,error:null,saving:!1,detail:null,answerFor:null,returnFor:null,answerChannel:null,answerNote:"",createForm:null,searchTimer:null,boxes:{}}},computed:{canEdit(){return this.acl.can("ld_ordo.service")||this.acl.can("ld_ordo.editor")},canReturn(){return this.acl.can("ld_ordo.complaint")},hasContactButtons(){return Shopware.Component.getComponentRegistry().has("lo-contact-buttons")},pages(){return Math.max(1,Math.ceil(this.total/this.limit))},tabs(){const e={open:"regular-inbox",answered:"regular-comments",closed:"regular-archive",all:"regular-list"};return Object.keys(e).map(t=>({name:t,icon:e[t],label:this.$tc(`ld-ordo-service.inquiries.tabs.${t}`)}))},topicOptions(){return u.map(e=>({value:e,label:this.$tc(`ld-ordo-service.inquiries.topics.${e}`)}))},answerOptions(){return h.map(e=>({value:e,label:this.$tc(`ld-ordo-service.inquiries.answers.${e}`)}))},channelOptions(){return["phone","mail","manual"].map(e=>({value:e,label:this.$tc(`ld-ordo-service.inquiries.channels.${e}`)}))},canCreate(){const e=this.createForm;return!!e&&!!e.topic&&(e.message||"").trim().length>=10&&(!!e.orderId||!!(e.email||"").trim()||!!(e.phone||"").trim())&&(!e.callbackRequested||!!(e.phone||"").trim())}},created(){var t,s;const e=(s=(t=this.$route)==null?void 0:t.query)==null?void 0:s.term;typeof e=="string"&&e&&(this.term=e,this.filter="all"),this.load(),this.offMoved=d(()=>this.loadBoxes())},beforeUnmount(){var e;(e=this.offMoved)==null||e.call(this)},methods:{day(e){return o(e)},short(e){const t=String(e||"");return t.length>120?`${t.slice(0,117)}…`:t},isDone(e){return e.status==="answered"||e.status==="closed"},statusState(e){return{open:"warn",in_progress:"ok",answered:"ok",closed:"off"}[e]||"off"},async loadBoxes(){const e=this.items.map(t=>t.lineItemId).filter(Boolean);if(!e.length||!this.canEdit||!this.acl.can("ld_ordo_position:read")){this.boxes={};return}this.boxes=(await n(Shopware.Service("repositoryFactory"),Shopware.Data.Criteria,{lineItemIds:e})).byLineItem},async load(){this.loading=!0,this.error=null;try{const e=await i.inquiries({page:this.page,limit:this.limit,term:this.term||void 0,topic:this.topic||void 0,status:this.filter==="all"?void 0:this.filter});this.items=e.items||[],this.total=e.total||0,this.loadBoxes()}catch(e){this.error=r(e,this.$tc("ld-ordo-service.inquiries.loadError"))}finally{this.loading=!1,this.loaded=!0}},select(e){this.filter=e,this.go(1)},onTopic(e){this.topic=e||null,this.go(1)},go(e){this.page=e,this.load()},onSearch(e){if(this.term=e||"",window.clearTimeout(this.searchTimer),l(this.term)){this.searchTimer=window.setTimeout(()=>this.$router.push(a(this.term)).catch(()=>{}),300);return}this.searchTimer=window.setTimeout(()=>this.go(1),300)},async openDetail(e){try{this.detail=await i.inquiry(e.id)}catch(t){this.createNotificationError({message:r(t,this.$tc("ld-ordo-service.inquiries.loadError"))})}},openAnswer(e,t){this.answerFor={item:e,status:t},this.answerChannel=t==="closed"?"none":e.callbackRequested?"phone":"mail",this.answerNote=""},async saveAnswer(){this.saving=!0;try{await i.inquiryState(this.answerFor.item.id,{status:this.answerFor.status,answerChannel:this.answerChannel,note:this.answerNote}),this.answerFor=null,this.load()}catch(e){this.createNotificationError({message:r(e,this.$tc("ld-ordo-service.inquiries.saveError"))})}finally{this.saving=!1}},async setState(e,t){try{await i.inquiryState(e.id,{status:t}),this.load()}catch(s){this.createNotificationError({message:r(s,this.$tc("ld-ordo-service.inquiries.saveError"))})}},onReturnCreated(){const e=this.returnFor.id;this.returnFor=null,this.openDetail({id:e})},openCreate(){this.createForm={channel:"phone",orderId:null,topic:null,message:"",name:"",email:"",phone:"",callbackRequested:!1}},async saveCreate(){this.saving=!0;try{const e=await i.createInquiry({...this.createForm});this.createNotificationSuccess({message:this.$tc("ld-ordo-service.inquiries.created",0,{number:e.number})}),this.createForm=null,this.go(1)}catch(e){this.createNotificationError({message:r(e,this.$tc("ld-ordo-service.inquiries.saveError"))})}finally{this.saving=!1}}}};export{$ as default};
