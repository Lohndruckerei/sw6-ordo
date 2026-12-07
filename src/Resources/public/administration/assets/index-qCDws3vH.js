import{p as d,M as r,s as l}from"./constants-Bcu8buSt.js";const{Mixin:c}=Shopware,{Criteria:n}=Shopware.Data,u={template:`
<div class="lo-order-file">
    <sw-skeleton v-if="isLoading && !file" />
    <template v-else-if="file">
        <lo-info-card name="detail" :title="$tc('ld-ordo.detail.info.title')">{{ $tc('ld-ordo.detail.info.text') }}</lo-info-card>

        <mt-card :title="$tc('ld-ordo.detail.summary')" position-identifier="lo-order-summary">
            <dl class="lo-order-detail__facts">
                <dt>{{ $tc('ld-ordo.list.columnCustomer') }}</dt><dd>{{ customerName }}</dd>
                <dt>{{ $tc('ld-ordo.list.columnDate') }}</dt><dd>{{ formatDate(order?.orderDateTime) }}</dd>
                <dt>{{ $tc('ld-ordo.list.columnAmount') }}</dt><dd>{{ currency(order?.amountNet) }}</dd>
            </dl>
        </mt-card>

        <lo-payment-gate
            :key="'payment-' + reloadKey"
            :ordo-order-id="ordoOrderId"
            :order-date="order?.orderDateTime || null"
            :payment-request="file.paymentRequest || null"
            :position-numbers="lineItemNumbers"
            :state-names="states"
            @changed="load"
        />

        <mt-card :title="$tc('ld-ordo.detail.positions')" position-identifier="lo-order-positions">
            <table class="lo-order-detail__positions">
                <thead>
                    <tr>
                        <th>{{ $tc('ld-ordo.detail.columnPosition') }}</th>
                        <th class="lo-num">{{ $tc('ld-ordo.detail.columnQuantity') }}</th>
                        <th>{{ $tc('ld-ordo.detail.columnState') }}</th>
                        <th>{{ $tc('ld-ordo.assignment.column') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="position in positions"
                        :key="position.id"
                        :ref="'position-' + position.id"
                        :class="{ 'is--focus': position.id === focusPositionId }"
                    >
                        <td>
                            <div class="lo-posnr">{{ number(position) }}</div>
                            <strong>{{ position.orderLineItem?.label }}</strong>
                            <div v-if="position.orderLineItem?.payload?.productNumber" class="lo-muted">{{ position.orderLineItem.payload.productNumber }}</div>
                        </td>
                        <td class="lo-num">{{ position.orderLineItem?.quantity }}</td>
                        <td>
                            <lo-position-state :state="position.stateMachineState" />
                            <div v-if="position.holdReason" class="lo-muted">{{ position.holdReason }}</div>
                            <div v-if="canResetShipping(position)" class="lo-order-detail__reset">
                                <mt-button size="x-small" variant="secondary" @click="resetting = position">
                                    {{ $tc('ld-ordo.shippingReset.button') }}
                                </mt-button>
                                <sw-help-text :text="$tc('ld-ordo.shippingReset.help')" />
                            </div>
                        </td>
                        <td>
                            <template v-if="assignments[position.id]">
                                <lo-status v-if="!assignments[position.id].target" state="warn" :label="$tc('ld-ordo.assignment.open')" />
                                <strong v-else>{{ targetLabel(assignments[position.id]) }}</strong>
                                <lo-chip
                                    v-if="assignments[position.id].redirected"
                                    color="c3"
                                    :label="$tc('ld-ordo.assignment.redirected')"
                                    :title="$tc('ld-ordo.assignment.redirectedHelp', { supplier: assignments[position.id].standardSupplierName || $tc('ld-ordo.assignment.noStandard') })"
                                />
                                <div class="lo-muted">
                                    {{ sourceLabel(assignments[position.id]) }}
                                    <template v-if="assignments[position.id].purchaseTotal !== null && assignments[position.id].purchaseTotal !== undefined">
                                        · {{ $tc('ld-ordo.assignment.purchase', { value: currency(assignments[position.id].purchaseTotal) }) }}
                                    </template>
                                </div>
                                <mt-button
                                    v-if="canAssign && assignments[position.id].changeable"
                                    size="x-small"
                                    variant="secondary"
                                    @click="assigningCancel = false; assigning = position"
                                >
                                    {{ $tc('ld-ordo.assignment.change') }}
                                </mt-button>
                                <mt-button
                                    v-else-if="canAssign && assignments[position.id].cancelable"
                                    size="x-small"
                                    variant="secondary"
                                    :title="$tc('ld-ordo.cancel.buttonHelp', { number: assignments[position.id].supplierOrderNumber || '' })"
                                    @click="openCancel(position)"
                                >
                                    {{ $tc('ld-ordo.cancel.button') }}
                                </mt-button>
                                <div v-else-if="assignments[position.id].locked && assignments[position.id].target" class="lo-muted">
                                    {{ $tc('ld-ordo.assignment.locked') }}
                                </div>
                            </template>
                            <div v-if="position.supplierReference || (canAssign && position.target !== 'internal')" class="lo-order-detail__reference">
                                <span class="lo-muted">{{ $tc('ld-ordo.supplierReference.label') }}:</span>
                                <strong v-if="position.supplierReference">{{ position.supplierReference }}</strong>
                                <span v-else class="lo-muted">–</span>
                                <lo-chip
                                    v-if="position.supplierReference && position.supplierReferenceSource"
                                    :color="position.supplierReferenceSource === 'manual' ? 'c3' : 'c1'"
                                    :label="$tc('ld-ordo.supplierReference.source.' + (position.supplierReferenceSource === 'manual' ? 'manual' : 'automatic'))"
                                    :title="$tc('ld-ordo.supplierReference.sourceHelp.' + (position.supplierReferenceSource === 'manual' ? 'manual' : 'automatic'))"
                                />
                                <mt-button
                                    v-if="canAssign"
                                    size="x-small"
                                    variant="secondary"
                                    :title="$tc('ld-ordo.supplierReference.editHelp')"
                                    @click="editingReference = position"
                                >
                                    {{ $tc(position.supplierReference ? 'ld-ordo.supplierReference.edit' : 'ld-ordo.supplierReference.add') }}
                                </mt-button>
                            </div>
                        </td>
                        <td class="lo-order-detail__action">
                            <sw-context-button
                                :disabled="!canEdit || !(transitions[position.id] || []).length"
                                v-tooltip="{ message: canEdit ? $tc('ld-ordo.detail.noTransitions') : $tc('sw-privileges.tooltip.warning'), disabled: canEdit && (transitions[position.id] || []).length > 0 }"
                            >
                                <template #button>
                                    <mt-button size="small" variant="secondary" :disabled="!canEdit || !(transitions[position.id] || []).length">
                                        {{ $tc('ld-ordo.detail.changeState') }}
                                        <mt-icon name="regular-chevron-down-xs" size="12px" />
                                    </mt-button>
                                </template>
                                <sw-context-menu-item
                                    v-for="transition in menuTransitions(position)"
                                    :key="transition.action"
                                    :variant="transition.action === 'cancel' ? 'danger' : undefined"
                                    @click="openTransition(position, transition)"
                                >
                                    {{ $tc('ld-ordo.actions.' + transition.action) }}
                                </sw-context-menu-item>
                                <sw-context-menu-item v-if="canForward(position)" @click="openForward(position)">
                                    {{ $tc('ld-ordo.transition.forward') }}…
                                </sw-context-menu-item>
                            </sw-context-button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </mt-card>

        <lo-supplier-orders :key="reloadKey" :ordo-order-id="ordoOrderId" :state-names="states" @changed="load" />

        <lo-archive-files
            v-if="acl.can('ld_ordo.archive')"
            :key="'archive-' + reloadKey"
            :ordo-order-id="ordoOrderId"
            :position-numbers="lineItemNumbers"
        />

        <mt-card :title="$tc('ld-ordo.detail.protocol')" position-identifier="lo-order-protocol">
            <div v-if="canNote" class="lo-order-detail__note">
                <mt-textarea
                    v-model="noteText"
                    :label="$tc('ld-ordo.detail.noteLabel')"
                    :help-text="$tc('ld-ordo.detail.noteHelp')"
                    :placeholder="$tc('ld-ordo.detail.notePlaceholder')"
                />
                <mt-button variant="secondary" :disabled="!noteText.trim() || isSaving" @click="saveNote">
                    {{ $tc('ld-ordo.detail.noteSave') }}
                </mt-button>
            </div>
            <ol class="lo-order-detail__events">
                <li v-for="event in events" :key="event.id">
                    <span class="lo-muted">{{ formatDateTime(event.createdAt) }} · {{ event.userName || $tc('ld-ordo.detail.automatic') }}</span>
                    <div>{{ eventText(event) }}</div>
                    <div v-if="event.message" class="lo-order-detail__message">{{ event.message }}</div>
                </li>
            </ol>
        </mt-card>
    </template>
        <lo-assignment-modal
            v-if="assigning"
            :position="assigning"
            :assignment="assignments[assigning.id]"
            :cancel="assigningCancel"
            @close="assigning = null; assigningCancel = false"
            @done="onAssigned"
        />
        <lo-supplier-reference-modal
            v-if="editingReference"
            :position="editingReference"
            @close="editingReference = null"
            @done="onReferenceDone"
        />
        <lo-shipping-reset-modal
            v-if="resetting"
            :position="resetting"
            @close="resetting = null"
            @done="onResetDone"
        />
        <lo-transition-modal
            v-if="pending"
            :position="pending.position"
            :transitions="transitions[pending.position.id] || []"
            :action="pending.action"
            :state-names="states"
            @close="pending = null"
            @done="onTransitionDone"
        />
</div>`,inject:["repositoryFactory","acl"],mixins:[c.getByName("notification")],emits:["loaded"],props:{ordoOrderId:{type:String,required:!0},focusPositionId:{type:String,default:null}},data(){return{file:null,transitions:{},states:{},isLoading:!0,isSaving:!1,pending:null,noteText:"",assignments:{},assigning:null,assigningCancel:!1,reloadKey:0,resetting:null,editingReference:null}},computed:{repository(){return this.repositoryFactory.create("ld_ordo_order")},order(){var t;return((t=this.file)==null?void 0:t.order)||null},positions(){var t;return[...((t=this.file)==null?void 0:t.positions)||[]].sort((e,i)=>{var s,o;return(((s=e.orderLineItem)==null?void 0:s.position)??0)-(((o=i.orderLineItem)==null?void 0:o.position)??0)})},events(){var t;return[...((t=this.file)==null?void 0:t.events)||[]].sort((e,i)=>e.createdAt<i.createdAt?1:-1)},canEdit(){return["ld_ordo.editor","ld_ordo.artwork","ld_ordo.production","ld_ordo.shipping"].some(t=>this.acl.can(t))},canAssign(){return this.acl.can("ld_ordo.editor")},lineItemNumbers(){var t;return Object.fromEntries((((t=this.file)==null?void 0:t.positions)||[]).map(e=>[e.orderLineItemId,this.number(e)]))},canReset(){return this.acl.can("ld_ordo.editor")},canNote(){return this.canEdit},customerName(){var e;const t=(e=this.order)==null?void 0:e.orderCustomer;return t?t.company||`${t.firstName||""} ${t.lastName||""}`.trim():"–"},httpClient(){return Shopware.Application.getContainer("init").httpClient},headers(){return{Authorization:`Bearer ${Shopware.Service("loginService").getToken()}`}}},watch:{ordoOrderId(){this.load()}},created(){this.load(),this.loadStateNames()},methods:{async load(){this.isLoading=!0;const t=new n(1,1);t.setIds([this.ordoOrderId]),t.addAssociation("order.orderCustomer"),t.getAssociation("positions").addAssociation("stateMachineState").addAssociation("orderLineItem").addAssociation("stage"),t.getAssociation("events").setLimit(200);try{this.file=(await this.repository.search(t)).first(),this.$emit("loaded",this.file),this.reloadKey+=1,await Promise.all([this.loadTransitions(),this.loadAssignments()]),this.$nextTick(()=>this.scrollToFocus())}finally{this.isLoading=!1}},async loadTransitions(){var e;const t={};await Promise.all((((e=this.file)==null?void 0:e.positions)||[]).map(async i=>{const{data:s}=await this.httpClient.get(`/_action/ld-ordo/position/${i.id}/transitions`,{headers:this.headers});t[i.id]=s.transitions})),this.transitions=t},async loadStateNames(){const t=new n(1,50);t.addFilter(n.equals("stateMachine.technicalName","ld_ordo_position.state"));const e=await this.repositoryFactory.create("state_machine_state").search(t);this.states=Object.fromEntries(e.map(i=>[i.technicalName,l(this,i)]))},stateName(t){return this.states[t]||t||"–"},async loadAssignments(){const{data:t}=await this.httpClient.get(`/_action/ld-ordo/order/${this.ordoOrderId}/supplier-candidates`,{headers:this.headers});this.assignments=t.positions||{}},targetLabel(t){return t.target==="internal"?this.$tc("ld-ordo.assignment.internal"):t.supplierName||this.$tc("ld-ordo.assignment.unknownSupplier")},sourceLabel(t){return t.source?this.$tc(`ld-ordo.assignment.source.${t.source}`):this.$tc("ld-ordo.assignment.noCandidate")},async onAssigned(){this.assigning=null,this.assigningCancel=!1,await this.load()},openCancel(t){this.assigningCancel=!0,this.assigning=t},menuTransitions(t){return(this.transitions[t.id]||[]).filter(e=>!e.action.startsWith(r))},canForward(t){return(this.transitions[t.id]||[]).some(e=>e.action.startsWith(r))},openTransition(t,e){this.pending={position:t,action:e.action}},openForward(t){this.pending={position:t,action:null}},canResetShipping(t){var e,i;return this.canReset&&(((e=t.stateMachineState)==null?void 0:e.technicalName)==="shipped"||((i=t.stage)==null?void 0:i.technicalName)==="shipping_shipped")},number(t){var e;return d(t,(e=this.order)==null?void 0:e.orderNumber)},async onReferenceDone(){this.editingReference=null,await this.load()},scrollToFocus(){var i;const t=this.focusPositionId?this.$refs[`position-${this.focusPositionId}`]:null,e=Array.isArray(t)?t[0]:t;(i=e==null?void 0:e.scrollIntoView)==null||i.call(e,{block:"center",behavior:"smooth"})},async onResetDone(){this.resetting=null,await this.load()},async onTransitionDone(){this.pending=null,await this.load()},async saveNote(){var t,e,i,s;this.isSaving=!0;try{await this.httpClient.post(`/_action/ld-ordo/order/${this.ordoOrderId}/note`,{text:this.noteText},{headers:this.headers}),this.noteText="",await this.load()}catch(o){this.createNotificationError({message:((s=(i=(e=(t=o==null?void 0:o.response)==null?void 0:t.data)==null?void 0:e.errors)==null?void 0:i[0])==null?void 0:s.detail)||this.$tc("ld-ordo.detail.errorNote")})}finally{this.isSaving=!1}},positionLabel(t){var e,i,s,o;return((o=(s=(i=(e=this.file)==null?void 0:e.positions)==null?void 0:i.find(a=>a.id===t))==null?void 0:s.orderLineItem)==null?void 0:o.label)||""},archiveKind(t){const e=`ld-ordo.archive.kinds.${t}`;return this.$te(e)?this.$tc(e):t},eventText(t){const e=t.payload||{};if(t.type==="state_changed")return this.$tc("ld-ordo.events.state_changed",{position:this.positionLabel(t.positionId),from:this.stateName(e.from),to:this.stateName(e.to)});if(["supplier_order_confirmed","supplier_order_shipped","supplier_order_rejected"].includes(t.type))return this.$tc(`ld-ordo.events.${t.type}`,{number:e.number||"",supplier:e.supplier||"",details:this.replyDetails(t.type,e)});if(["supplier_order_sent","supplier_order_failed","supplier_order_cancelled","supplier_order_cancel_failed"].includes(t.type))return this.$tc(`ld-ordo.events.${t.type}`,{number:e.number||"",supplier:e.supplier||""});if(["archive_stored","archive_read","archive_deleted"].includes(t.type))return this.$tc(`ld-ordo.events.${t.type}`,{position:this.positionLabel(t.positionId),kind:e.kind?this.archiveKind(e.kind):"",version:e.version??"",count:e.count??0});if(["task_created","task_done","task_snoozed"].includes(t.type)){const i=`ld-ordo.tasks.types.${e.type}`,s=t.positionId?this.positionLabel(t.positionId):"";return this.$tc(`ld-ordo.events.${t.type}`,{type:this.$te(i)?this.$tc(i):e.type||"",position:s?` – „${s}“`:e.supplier?` – ${e.supplier}`:"",until:this.formatDateTime(e.until)})}if(t.type==="shipping_reset"){const i=this.positionLabel(t.positionId);return`${this.$tc("ld-ordo.events.shipping_reset")}${i?` – „${i}“`:""}`}if(t.type==="stage_changed"){const i=e.reason?` – ${e.reason}`:"";return this.$tc(`ld-ordo.events.stage_changed_${e.source==="manual"?"manual":"automatic"}`,{position:this.positionLabel(t.positionId),stage:t.message||e.technicalName||"",reason:i})}if(t.type==="assigned"){const i=e.target==="internal"?this.$tc("ld-ordo.assignment.internal"):e.supplier||this.$tc("ld-ordo.assignment.unknownSupplier");return this.$tc("ld-ordo.events.assigned",{position:this.positionLabel(t.positionId),target:e.target?i:this.$tc("ld-ordo.assignment.open"),source:e.source?this.$tc(`ld-ordo.assignment.source.${e.source}`):""})}return this.$tc(`ld-ordo.events.${t.type}`,{count:e.positions??0})},replyDetails(t,e){var s;const i=[];if(t==="supplier_order_confirmed")e.deliveryDate&&i.push(this.$tc("ld-ordo.eventDetails.deliveryDate",0,{date:this.formatDate(e.deliveryDate)})),e.reference&&i.push(this.$tc("ld-ordo.eventDetails.reference",0,{reference:e.reference}));else if(t==="supplier_order_shipped"){const o=[e.carrier,(e.trackingCodes||[]).join(", ")].filter(Boolean).join(": ");o&&i.push(o),i.push(this.$tc("ld-ordo.eventDetails.shipped",e.positions??0,{count:e.positions??0})),e.partial&&i.push(this.$tc("ld-ordo.eventDetails.partial",e.partial,{count:e.partial})),e.alreadyShipped&&i.push(this.$tc("ld-ordo.eventDetails.alreadyShipped",e.alreadyShipped,{count:e.alreadyShipped})),(s=e.skipped)!=null&&s.length&&i.push(this.$tc("ld-ordo.eventDetails.skipped",e.skipped.length,{count:e.skipped.length}))}else e.errorCode&&i.push(e.errorCode);return e.matchedBy==="fallback"&&i.push(this.$tc("ld-ordo.eventDetails.fallback")),i.length?` – ${i.join(" · ")}`:""},formatDate(t){return t?Shopware.Utils.format.date(t,{hour:void 0,minute:void 0}):"–"},formatDateTime(t){return t?Shopware.Utils.format.date(t):""},currency(t){return t==null?"–":Shopware.Utils.format.currency(t,"EUR")}}};export{u as default};
