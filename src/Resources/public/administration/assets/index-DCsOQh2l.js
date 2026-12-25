import{a5 as m,a1 as s,a6 as p,n as a,a7 as u,a8 as d,a3 as l,a9 as f,aa as h,ab as b,ac as v,ad as y,a2 as $,ae as g}from"./ld-ordo-DrACa258.js";const{Mixin:c}=Shopware,_=["submittedAt","supplierNotifiedAt","supplierDecidedAt","reviewStartedAt","decidedAt","executionStartedAt","resolvedAt"],A={template:`
<div class="lo-complaint-file">
    <sw-skeleton v-if="!complaint && isLoading" />
    <sw-empty-state
        v-else-if="!complaint"
        :title="$tc('ld-ordo.complaint.notFound')"
        :subline="$tc('ld-ordo.complaint.notFoundSubline')"
        icon="regular-exclamation-triangle"
        :absolute="false"
    />
    <template v-else>
        <ldd-info-card name="complaint" :title="$tc('ld-ordo.complaint.info.title')">{{ $tc('ld-ordo.complaint.info.text') }}</ldd-info-card>

        <section class="ldd-header lo-complaint-file__header" :aria-label="$tc('ld-ordo.complaint.title', 0, { number: complaint.number })">
            <div class="ldd-header__icon"><mt-icon name="regular-exclamation-triangle" size="24px" /></div>
            <div class="ldd-header__main">
                <h3 class="ldd-header__title">
                    {{ complaint.number }}
                    <ldd-status :state="stateKind" :label="stateLabel(complaint.state)" />
                    <ldd-status v-if="complaint.late" state="err" :label="$tc('ld-ordo.complaint.late')" :title="$tc('ld-ordo.complaint.lateHelp')" />
                    <ldd-chip v-if="!complaint.visibleToCustomer" color="neutral" :label="$tc('ld-ordo.complaint.hidden')" :title="$tc('ld-ordo.complaint.hiddenHelp')" />
                </h3>
                <div class="ldd-header__meta">
                    <span>{{ $tc('ld-ordo.complaint.columns.order') }}:
                        <router-link v-if="showOrderLink" :to="{ name: 'ld.ordo.detail', params: { id: complaint.ordoOrderId } }">{{ complaint.orderNumber || '–' }}</router-link>
                        <b v-else>{{ complaint.orderNumber || '–' }}</b>
                    </span>
                    <span>{{ $tc('ld-ordo.complaint.fields.problemType') }}: <b>{{ problemLabel(complaint.problemType, complaint.problemTypeLabel) }}</b></span>
                    <span>{{ $tc('ld-ordo.complaint.fields.channel') }}: <b>{{ channelLabel }}</b></span>
                    <span v-if="complaint.createdByName">{{ $tc('ld-ordo.complaint.createdBy') }}: <b>{{ complaint.createdByName }}</b></span>
                </div>
            </div>
            <div class="ldd-header__chips lo-complaint-file__actions">
                <mt-button
                    v-for="action in actions"
                    :key="action"
                    size="small"
                    :variant="['decide', 'replacement'].includes(action) ? 'primary' : 'secondary'"
                    :disabled="!can(action)"
                    :title="can(action) ? $tc('ld-ordo.complaint.actions.' + action + '.help') : $tc('sw-privileges.tooltip.warning')"
                    @click="pending = action"
                >
                    {{ $tc('ld-ordo.complaint.actions.' + action + '.button') }}
                </mt-button>
                <mt-button
                    v-if="complaint.allowedActions?.includes('update')"
                    size="small"
                    variant="secondary"
                    :disabled="!canEdit"
                    :title="$tc('ld-ordo.complaint.actions.update.help')"
                    @click="pending = 'update'"
                >
                    {{ $tc('ld-ordo.complaint.actions.update.button') }}
                </mt-button>
                <!-- ab 1.26 (5.17.5): Rücksendung anfordern → Retoure mit Bezug auf die Reklamation -->
                <mt-button
                    v-if="complaint.orderId && returnAvailable && !['resolved', 'rejected'].includes(complaint.state)"
                    size="small"
                    variant="secondary"
                    :disabled="!acl.can('ld_ordo.complaint')"
                    :title="$tc('ld-ordo-service.returns.fromComplaintHelp')"
                    @click="returnOpen = true"
                >
                    {{ $tc('ld-ordo-service.returns.fromComplaint') }}
                </mt-button>
            </div>
            <!-- G-34: sw-modal hängt sich an <body>; v-if an einer eigenen Hülle, sonst „insertBefore“ beim Schließen -->
            <div v-if="returnOpen" class="lo-modal-host">
                <lo-return-create :order-id="complaint.orderId" :complaint-id="complaint.id" @close="returnOpen = false" @created="returnOpen = false" />
            </div>
        </section>

        <mt-banner v-if="complaint.state === 'waiting_for_customer'" variant="info" class="lo-complaint-file__banner">
            {{ $tc('ld-ordo.complaint.waitingBanner') }}
        </mt-banner>
        <mt-banner v-if="complaint.late" variant="attention" class="lo-complaint-file__banner">
            {{ $tc('ld-ordo.complaint.lateBanner', 0, { until: formatDate(complaint.deadlineAt), received: formatDate(complaint.receivedAt) }) }}
        </mt-banner>

        <div class="lo-complaint-file__columns">
            <mt-card :title="$tc('ld-ordo.complaint.cards.facts')" position-identifier="lo-complaint-facts">
                <dl class="lo-order-detail__facts">
                    <dt>{{ $tc('ld-ordo.complaint.fields.receivedAt') }}</dt><dd>{{ formatDate(complaint.receivedAt) }}</dd>
                    <dt>{{ $tc('ld-ordo.complaint.fields.deadline') }}</dt>
                    <dd>
                        {{ complaint.deadlineAt ? formatDate(complaint.deadlineAt) : $tc('ld-ordo.complaint.noDeadline') }}
                        <ldd-status v-if="complaint.deadlineAt" :state="complaint.late ? 'err' : 'ok'" :label="$tc(complaint.late ? 'ld-ordo.complaint.late' : 'ld-ordo.complaint.inTime')" />
                    </dd>
                    <dt>{{ $tc('ld-ordo.complaint.fields.proposal') }}</dt><dd>{{ proposalText }}</dd>
                    <dt>{{ $tc('ld-ordo.complaint.fields.customerStatus') }}</dt><dd>{{ keyLabel('customerStatus', complaint.customerStatus) }}</dd>
                    <dt>{{ $tc('ld-ordo.complaint.fields.origin') }}</dt><dd>{{ keyLabel('origins', complaint.origin) }}</dd>
                </dl>
                <h4 class="lo-complaint-file__sub">{{ $tc('ld-ordo.complaint.fields.description') }}</h4>
                <p class="lo-complaint-file__text">{{ complaint.description || '–' }}</p>
            </mt-card>

            <mt-card :title="$tc('ld-ordo.complaint.cards.decision')" position-identifier="lo-complaint-decision">
                <p v-if="!complaint.resolution" class="ldd-muted">{{ $tc('ld-ordo.complaint.noDecision') }}</p>
                <dl v-else class="lo-order-detail__facts">
                    <dt>{{ $tc('ld-ordo.complaint.fields.resolution') }}</dt><dd><strong>{{ keyLabel('resolutions', complaint.resolution) }}</strong></dd>
                    <dt v-if="complaint.decisionAmount">{{ $tc('ld-ordo.complaint.fields.amount') }}</dt><dd v-if="complaint.decisionAmount">{{ money(complaint.decisionAmount) }}</dd>
                    <dt v-if="complaint.decisionPercent">{{ $tc('ld-ordo.complaint.fields.percent') }}</dt><dd v-if="complaint.decisionPercent">{{ complaint.decisionPercent }} %</dd>
                    <dt>{{ $tc('ld-ordo.complaint.fields.decisionReason') }}</dt><dd>{{ complaint.decisionReason || '–' }}</dd>
                    <dt>{{ $tc('ld-ordo.complaint.fields.decidedAt') }}</dt><dd>{{ formatDateTime(complaint.decidedAt) }}</dd>
                </dl>
                <template v-if="complaint.settlement">
                    <h4 class="lo-complaint-file__sub">{{ $tc('ld-ordo.complaint.settlement.title') }}</h4>
                    <dl class="lo-order-detail__facts">
                        <dt>{{ $tc('ld-ordo.complaint.settlement.document') }}</dt><dd>{{ complaint.settlement.documentNumber || '–' }}</dd>
                        <dt>{{ $tc('ld-ordo.complaint.fields.amount') }}</dt>
                        <dd>{{ money({ net: complaint.settlement.amountNet, gross: complaint.settlement.amountGross, currency: complaint.settlement.currencyIsoCode }) }}</dd>
                        <dt>{{ $tc('ld-ordo.complaint.settlement.refund') }}</dt>
                        <dd>
                            {{ keyLabel('refunds', complaint.settlement.refund) }}
                            <ldd-status v-if="complaint.settlement.refundState" :state="refundKind" :label="keyLabel('refundStates', complaint.settlement.refundState)" />
                        </dd>
                    </dl>
                    <a v-if="pecuniaHref" class="lo-complaint-file__link" :href="pecuniaHref">
                        <mt-icon name="regular-external-link" size="12px" /> {{ $tc('ld-ordo.complaint.settlement.openPecunia') }}
                    </a>
                </template>
                <p v-if="complaint.closeReason" class="lo-complaint-file__text">
                    <span class="ldd-muted">{{ $tc('ld-ordo.complaint.fields.closeReason') }}:</span> {{ complaint.closeReason }}
                </p>
            </mt-card>
        </div>

        <mt-card :title="$tc('ld-ordo.complaint.cards.positions')" position-identifier="lo-complaint-positions">
            <table class="lo-order-detail__positions">
                <thead>
                    <tr>
                        <th>{{ $tc('ld-ordo.complaint.columns.reference') }}</th>
                        <th>{{ $tc('ld-ordo.detail.columnPosition') }}</th>
                        <th class="lo-num">{{ $tc('ld-ordo.detail.columnQuantity') }}</th>
                        <th>{{ $tc('ld-ordo.assignment.column') }}</th>
                        <th>{{ $tc('ld-ordo.complaint.columns.replacement') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="position in complaint.positions" :key="position.id">
                        <td><strong class="lo-posnr">{{ position.reference }}</strong></td>
                        <td>
                            <div class="lo-posnr">{{ position.positionNumber }}</div>
                            {{ position.label }}
                        </td>
                        <td class="lo-num">{{ position.quantity }}</td>
                        <td>{{ position.target === 'supplier' ? supplierName(position) : $tc('ld-ordo.complaint.targets.internal') }}</td>
                        <td>
                            <template v-if="position.replacement">
                                <ldd-status :state="replacementKind(position.replacement)" :label="replacementLabel(position.replacement)" />
                                <div v-if="position.replacement.jobNumber" class="ldd-muted">{{ position.replacement.jobNumber }}</div>
                                <div v-if="position.replacement.trackingCodes?.length" class="ldd-muted">{{ position.replacement.trackingCodes.join(', ') }}</div>
                            </template>
                            <span v-else class="ldd-muted">–</span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </mt-card>

        <mt-card v-if="suppliers.length" :title="$tc('ld-ordo.complaint.cards.suppliers')" position-identifier="lo-complaint-suppliers">
            <ul class="lo-complaint-file__suppliers">
                <li v-for="supplier in suppliers" :key="supplier.id">
                    <strong>{{ supplier.name }}</strong>
                    <template v-if="supplier.notice?.sentAt">
                        <span class="ldd-muted">· {{ $tc('ld-ordo.complaint.modes.' + (supplier.notice.mode || 'send')) }} {{ formatDateTime(supplier.notice.sentAt) }}</span>
                        <template v-if="supplier.notice.result">
                            <ldd-status :state="supplier.notice.result === 'rejected' ? 'err' : 'ok'" :label="keyLabel('supplierResults', supplier.notice.result)" />
                            <span v-if="supplier.notice.supplierReference" class="ldd-muted">{{ supplier.notice.supplierReference }}</span>
                            <div class="lo-complaint-file__text">{{ supplier.notice.text }}</div>
                        </template>
                        <ldd-status v-else state="warn" :label="$tc('ld-ordo.complaint.supplierAnswerOpen')" />
                    </template>
                    <ldd-status v-else state="warn" :label="$tc('ld-ordo.complaint.supplierNotNotified')" />
                </li>
            </ul>
            <ul v-if="complaint.damageReports?.length" class="lo-complaint-file__suppliers">
                <li v-for="(report, index) in complaint.damageReports" :key="'damage-' + index">
                    <strong>{{ $tc('ld-ordo.complaint.damageReport') }}</strong>
                    <span class="ldd-muted">· {{ formatDateTime(report.reportedAt) }} {{ report.carrierReference || '' }}</span>
                </li>
            </ul>
        </mt-card>

        <mt-card :title="$tc('ld-ordo.complaint.photos.title') + ' (' + (complaint.media?.length || 0) + ')'" position-identifier="lo-complaint-photos">
            <p v-if="!complaint.media?.length" class="ldd-muted">{{ $tc('ld-ordo.complaint.photos.empty') }}</p>
            <ul v-else class="lo-complaint-file__photos">
                <li v-for="file in complaint.media" :key="file.id">
                    <button type="button" class="lo-complaint-file__photo" :title="file.fileName" @click="openFile(file)">
                        <img v-if="thumbs[file.id]" :src="thumbs[file.id]" :alt="file.fileName" />
                        <mt-icon v-else :name="isImage(file) ? 'regular-image' : 'regular-file-text'" size="24px" />
                    </button>
                    <div class="lo-complaint-file__photo-name">{{ file.fileName }}</div>
                    <div class="ldd-muted">{{ keyLabel('sources', file.source) }} · {{ formatDateTime(file.uploadedAt) }}</div>
                </li>
            </ul>
            <div v-if="canEdit && complaint.state !== 'resolved'" class="lo-complaint-file__add">
                <lo-complaint-uploader ref="mediaUploader" v-model="mediaUploads" :max-files="10" @busy="mediaBusy = $event" />
                <mt-button size="small" variant="secondary" :disabled="!mediaUploads.length || mediaBusy || isSaving" @click="saveMedia">
                    {{ $tc('ld-ordo.complaint.photos.add') }}
                </mt-button>
            </div>
        </mt-card>

        <mt-card :title="$tc('ld-ordo.complaint.cards.comments')" position-identifier="lo-complaint-comments">
            <p v-if="!complaint.comments?.length" class="ldd-muted">{{ $tc('ld-ordo.complaint.comments.empty') }}</p>
            <ul v-else class="lo-complaint-file__comments">
                <li v-for="comment in complaint.comments" :key="comment.id" :class="'is--' + comment.visibility">
                    <div class="lo-complaint-file__comment-head">
                        <ldd-chip :color="comment.visibility === 'customer' ? 'c1' : 'neutral'" :label="keyLabel('visibility', comment.visibility)" />
                        <strong>{{ commentAuthor(comment) }}</strong>
                        <span class="ldd-muted">{{ formatDateTime(comment.createdAt) }}</span>
                    </div>
                    <div class="lo-complaint-file__text">{{ comment.message }}</div>
                </li>
            </ul>
            <div v-if="canEdit" class="lo-complaint-file__comment-form">
                <mt-select
                    v-model="commentVisibility"
                    :label="$tc('ld-ordo.complaint.comments.visibility')"
                    :help-text="$tc('ld-ordo.complaint.comments.visibilityHelp')"
                    :options="visibilityOptions"
                />
                <mt-textarea
                    v-model="commentText"
                    :label="$tc('ld-ordo.complaint.comments.message')"
                    :help-text="$tc('ld-ordo.complaint.comments.messageHelp')"
                    :placeholder="$tc('ld-ordo.complaint.comments.placeholder')"
                />
                <lo-complaint-uploader ref="commentUploader" v-model="commentUploads" :max-files="10" @busy="commentBusy = $event" />
                <mt-banner v-if="commentVisibility === 'customer'" variant="attention">{{ $tc('ld-ordo.complaint.comments.customerHint') }}</mt-banner>
                <mt-button size="small" variant="primary" :disabled="!commentText.trim() || commentBusy || isSaving" @click="saveComment">
                    {{ $tc('ld-ordo.complaint.comments.save') }}
                </mt-button>
            </div>
        </mt-card>

        <mt-card :title="$tc('ld-ordo.complaint.cards.history')" position-identifier="lo-complaint-history">
            <ul class="lo-complaint-file__milestones">
                <li v-for="milestone in milestones" :key="milestone.key">
                    <span class="ldd-muted">{{ $tc('ld-ordo.complaint.milestones.' + milestone.key) }}</span>
                    <strong>{{ formatDateTime(milestone.at) }}</strong>
                </li>
            </ul>
            <table class="lo-order-detail__positions lo-complaint-file__history">
                <thead>
                    <tr>
                        <th>{{ $tc('ld-ordo.complaint.history.at') }}</th>
                        <th>{{ $tc('ld-ordo.complaint.history.change') }}</th>
                        <th>{{ $tc('ld-ordo.complaint.history.by') }}</th>
                        <th>{{ $tc('ld-ordo.complaint.history.reason') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(entry, index) in history" :key="index">
                        <td>{{ formatDateTime(entry.at) }}</td>
                        <td>
                            <span v-if="entry.fromState">{{ stateLabel(entry.fromState) }} → </span>
                            <strong>{{ stateLabel(entry.toState) }}</strong>
                        </td>
                        <td>{{ entry.userName || keyLabel('actors', entry.actorType) }}</td>
                        <td>{{ entry.reason || '–' }}</td>
                    </tr>
                </tbody>
            </table>
        </mt-card>
    </template>

    <lo-complaint-action-modal
        v-if="pending && complaint"
        :complaint="complaint"
        :action="pending"
        :suppliers="suppliers"
        @close="pending = null"
        @done="onDone"
    />
</div>`,inject:["acl"],mixins:[c.getByName("notification"),c.getByName("lo-edit")],emits:["loaded","changed"],props:{complaintId:{type:String,required:!0},showOrderLink:{type:Boolean,default:!0}},data(){return{complaint:null,returnOpen:!1,isLoading:!0,isSaving:!1,pending:null,candidates:{},thumbs:{},commentText:"",commentVisibility:"internal",commentUploads:[],commentBusy:!1,mediaUploads:[],mediaBusy:!1}},computed:{returnAvailable(){return Shopware.Component.getComponentRegistry().has("lo-return-create")},canEdit(){return this.loCanEdit&&this.acl.can("ld_ordo.complaint")},actions(){var e;const t=((e=this.complaint)==null?void 0:e.allowedActions)||[];return g.filter(i=>t.includes(i))},stateKind(){var t,e;return $((t=this.complaint)==null?void 0:t.state,(e=this.complaint)==null?void 0:e.resolution)},channelLabel(){var t;return l(this,"channels",(t=this.complaint)==null?void 0:t.channel)},proposalText(){const t=this.complaint;if(!(t!=null&&t.proposalType))return this.$tc("ld-ordo.complaint.noProposal");const e=[l(this,"proposals",t.proposalType)];return t.proposalAmount&&e.push(this.money(t.proposalAmount)),t.proposalPercent&&e.push(`${t.proposalPercent} %`),e.join(" · ")},refundKind(){var t,e;return{done:"ok",pending:"warn",failed:"err"}[(e=(t=this.complaint)==null?void 0:t.settlement)==null?void 0:e.refundState]||"off"},pecuniaHref(){return y(this.$router,this.complaint)},suppliers(){const t=this.complaint;if(!t)return[];const e=t.supplierNotices||[],i={};return(t.positions||[]).filter(o=>o.target==="supplier"&&o.supplierId).forEach(o=>{var n;i[n=o.supplierId]??(i[n]={id:o.supplierId,name:this.supplierName(o),notice:e.find(r=>r.supplierId===o.supplierId)||null})}),Object.values(i)},milestones(){return _.filter(t=>{var e;return(e=this.complaint)==null?void 0:e[t]}).map(t=>({key:t,at:this.complaint[t]}))},history(){var t;return[...((t=this.complaint)==null?void 0:t.history)||[]].reverse()},visibilityOptions(){return["internal","customer"].map(t=>({value:t,label:l(this,"visibility",t)}))}},watch:{complaintId(){this.load()}},created(){this.load()},beforeUnmount(){this.revokeThumbs()},methods:{formatDate:s,formatDateTime:m,keyLabel(t,e){return l(this,t,e)},money(t){return v(this,t)},stateLabel(t){return l(this,"states",t)},problemLabel(t,e=null){return l(this,"problemTypes",t,e)},can(t){const e=b[t]||"ld_ordo.complaint";return this.loCanEdit&&this.acl.can(e)},async load(){this.isLoading=!0;try{const t=await f(this.complaintId),e=!this.complaint||this.complaint.ordoOrderId!==t.ordoOrderId;this.complaint=t,this.$emit("loaded",t),e&&(this.candidates=await h(t.ordoOrderId)),this.loadThumbs()}catch(t){this.complaint||(this.complaint=null),this.createNotificationError({message:a(t,this.$tc("ld-ordo.complaint.errorLoad"))})}finally{this.isLoading=!1}},onDone(){this.pending=null,this.$nextTick(()=>{this.load(),this.$emit("changed")})},supplierName(t){var e;return((e=this.candidates[t.positionId])==null?void 0:e.supplierName)||this.$tc("ld-ordo.complaint.targets.supplier")},replacementKind(t){return t.cancelledAt?"off":t.shippedAt?"ok":"warn"},replacementLabel(t){const e=this.$tc(`ld-ordo.complaint.replacementKinds.${t.kind==="supplier"?"supplier":"opus"}`);return t.cancelledAt?`${e}: ${this.$tc("ld-ordo.complaint.replacementStates.cancelled")}`:t.shippedAt?`${e}: ${this.$tc("ld-ordo.complaint.replacementStates.shipped")} ${s(t.shippedAt)}`:`${e}: ${this.$tc("ld-ordo.complaint.replacementStates.requested")}`},commentAuthor(t){return t.authorType==="system"?this.$tc("ld-ordo.complaint.actors.automatic"):t.authorName||l(this,"actors",t.authorType)},isImage(t){return["image/jpeg","image/png"].includes(t.mimeType)},async loadThumbs(){var e;const t=(((e=this.complaint)==null?void 0:e.media)||[]).filter(i=>this.isImage(i)&&!this.thumbs[i.id]);for(const i of t)try{const o=await d(this.complaint.id,i.id);this.thumbs={...this.thumbs,[i.id]:URL.createObjectURL(o)}}catch{}},revokeThumbs(){Object.values(this.thumbs).forEach(t=>URL.revokeObjectURL(t)),this.thumbs={}},async openFile(t){try{const e=this.thumbs[t.id]||URL.createObjectURL(await d(this.complaint.id,t.id)),i=document.createElement("a");i.href=e,i.target="_blank",i.rel="noopener",this.isImage(t)||(i.download=t.fileName),i.click()}catch(e){this.createNotificationError({message:a(e,this.$tc("ld-ordo.complaint.photos.error"))})}},async saveComment(){var t;this.isSaving=!0;try{await u(this.complaint.id,{visibility:this.commentVisibility,message:this.commentText.trim(),uploadIds:this.commentUploads}),this.commentText="",(t=this.$refs.commentUploader)==null||t.reset(),this.createNotificationSuccess({message:this.$tc("ld-ordo.complaint.comments.done")}),await this.load(),this.$emit("changed")}catch(e){this.createNotificationError({message:a(e,this.$tc("ld-ordo.complaint.errorAction"))})}finally{this.isSaving=!1}},async saveMedia(){var t;this.isSaving=!0;try{await p(this.complaint.id,this.mediaUploads),(t=this.$refs.mediaUploader)==null||t.reset(),this.createNotificationSuccess({message:this.$tc("ld-ordo.complaint.photos.done")}),await this.load()}catch(e){this.createNotificationError({message:a(e,this.$tc("ld-ordo.complaint.errorAction"))})}finally{this.isSaving=!1}}}};export{A as default};
