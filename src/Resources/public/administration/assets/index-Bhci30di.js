import{p as l,M as a,s as c}from"./ld-ordo-i2NF4oxR.js";import{e as p,l as u}from"./events-CkditXrw.js";function m(e){return e&&e.blocked===!0?e:null}function h(e,t,i=null){var s;const o=e==null?void 0:e.ordoOrderId;if(!o||String(o).toLowerCase()===String(t||"").toLowerCase())return null;const n=(s=i==null?void 0:i.params)==null?void 0:s.area;return n&&String((i==null?void 0:i.name)||"").startsWith("ld.ordo.workspace")?{name:"ld.ordo.workspaceOrder",params:{area:n,id:o}}:{name:"ld.ordo.detail",params:{id:o}}}const{Mixin:d}=Shopware,{Criteria:r}=Shopware.Data,v={template:`
<div class="lo-order-file">
    <sw-skeleton v-if="isLoading && !file" />
    <template v-else-if="file">
        <ldd-info-card name="detail" :title="$tc('ld-ordo.detail.info.title')">{{ $tc('ld-ordo.detail.info.text') }}</ldd-info-card>

        <!-- Kopfkarte (DESIGN.md 7.5), rechts der Sprung in andere Arbeitsplätze (7.15, Ü1) -->
        <section class="ldd-header lo-order-file__header" :aria-label="$tc('ld-ordo.detail.summary')">
            <div class="ldd-header__icon"><mt-icon name="regular-clipboard" size="24px" /></div>
            <div class="ldd-header__main">
                <h3 class="ldd-header__title">{{ $tc('ld-ordo.detail.title', { number: order?.orderNumber || '…' }) }}</h3>
                <div class="ldd-header__meta">
                    <span>{{ $tc('ld-ordo.list.columnCustomer') }}: <b>{{ customerName }}</b></span>
                    <span>{{ $tc('ld-ordo.list.columnDate') }}: <b>{{ formatDate(order?.orderDateTime) }}</b></span>
                    <span>{{ $tc('ld-ordo.list.columnAmount') }}: <b>{{ currency(order?.amountNet) }}</b></span>
                </div>
                <!-- Rechnungskauf gesperrt (Vertrag 1.17, 5.10.2): nur Anzeige, Sperre und Freigabe liegen bei Pecunia -->
                <div v-if="invoiceBlocked" class="lo-order-file__invoice-blocked" role="status">
                    <ldd-status state="warn" :label="$tc('ld-ordo.detail.invoiceBlocked.label')" />
                    <span>{{ invoiceBlockedText }}</span>
                    <router-link v-if="invoiceBlockedLink" :to="invoiceBlockedLink">
                        {{ $tc('ld-ordo.detail.invoiceBlocked.order', 0, { number: invoiceBlocked.orderNumber || '–' }) }}
                    </router-link>
                    <sw-help-text :text="$tc('ld-ordo.detail.invoiceBlocked.help')" />
                </div>
            </div>
            <div class="ldd-header__chips">
                <ldd-workplace-jump
                    :order-id="order?.id || null"
                    :order-number="order?.orderNumber || null"
                    :line-item-id="jumpPosition?.orderLineItemId || null"
                    :position-number="jumpPositionIndex"
                />
            </div>
        </section>

        <!-- Welle 1 O12: dieselben Knöpfe wie in den Stationen an fester Stelle unter dem Kopf: Hauptschritt, Zurück, Problem melden,
             Wiedervorlage (lo-order-path) und Mail/Anrufen; je Position, ohne Auswahl die erste offene -->
        <mt-card v-if="pathPosition" class="lo-order-file__path" position-identifier="lo-order-file-path" :title="$tc('ld-ordo.detail.pathTitle', 0, { number: number(pathPosition) })">
            <template #headerRight>
                <lo-contact-buttons v-if="hasContactButtons" compact :order-id="order?.id" :line-item-id="pathPosition.orderLineItemId || null" />
            </template>
            <lo-order-path
                :key="'path-' + pathPosition.id + '-' + reloadKey"
                :ordo-order-id="ordoOrderId"
                :position-id="pathPosition.id"
                :position="pathPosition"
                :station-id="$route?.query?.station || null"
                compact
                @changed="load"
            />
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
                            <div v-if="position.orderLineItem?.payload?.productNumber" class="ldd-muted">{{ position.orderLineItem.payload.productNumber }}</div>
                        </td>
                        <td class="lo-num">{{ position.orderLineItem?.quantity }}</td>
                        <td>
                            <lo-position-state :state="position.stateMachineState" />
                            <div v-if="position.holdReason" class="ldd-muted">{{ position.holdReason }}</div>
                            <div v-if="canResetShipping(position)" class="lo-order-detail__reset">
                                <mt-button size="x-small" variant="secondary" @click="resetting = position">
                                    {{ $tc('ld-ordo.shippingReset.button') }}
                                </mt-button>
                                <sw-help-text :text="$tc('ld-ordo.shippingReset.help')" />
                            </div>
                        </td>
                        <td>
                            <template v-if="assignments[position.id]">
                                <ldd-status v-if="!assignments[position.id].target" state="warn" :label="$tc('ld-ordo.assignment.open')" />
                                <strong v-else>{{ targetLabel(assignments[position.id]) }}</strong>
                                <ldd-chip
                                    v-if="assignments[position.id].redirected"
                                    color="c3"
                                    :label="$tc('ld-ordo.assignment.redirected')"
                                    :title="$tc('ld-ordo.assignment.redirectedHelp', { supplier: assignments[position.id].standardSupplierName || $tc('ld-ordo.assignment.noStandard') })"
                                />
                                <div class="ldd-muted">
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
                                <div v-else-if="assignments[position.id].locked && assignments[position.id].target" class="ldd-muted">
                                    {{ $tc('ld-ordo.assignment.locked') }}
                                </div>
                            </template>
                            <div v-if="position.supplierReference || (canAssign && position.target !== 'internal')" class="lo-order-detail__reference">
                                <span class="ldd-muted">{{ $tc('ld-ordo.supplierReference.label') }}:</span>
                                <strong v-if="position.supplierReference">{{ position.supplierReference }}</strong>
                                <span v-else class="ldd-muted">–</span>
                                <ldd-chip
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
                                v-if="loCanEdit"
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

        <!-- Reklamationen der Akte (Vertrag 5.7): Liste, Erfassen von Hand, Sprung in die Reklamation -->
        <lo-order-complaints :ordo-order-id="ordoOrderId" :position-id="focusPositionId" @changed="load" />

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
                    <span class="ldd-muted">{{ formatDateTime(event.createdAt) }} · {{ event.userName || $tc('ld-ordo.detail.automatic') }}</span>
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
</div>`,inject:["repositoryFactory","acl"],mixins:[d.getByName("notification"),d.getByName("lo-edit")],emits:["loaded"],props:{ordoOrderId:{type:String,required:!0},focusPositionId:{type:String,default:null}},data(){return{file:null,transitions:{},states:{},isLoading:!0,isSaving:!1,pending:null,noteText:"",assignments:{},assigning:null,assigningCancel:!1,reloadKey:0,resetting:null,editingReference:null}},computed:{repository(){return this.repositoryFactory.create("ld_ordo_order")},order(){var e;return((e=this.file)==null?void 0:e.order)||null},positions(){var e;return[...((e=this.file)==null?void 0:e.positions)||[]].sort((t,i)=>{var o,n;return(((o=t.orderLineItem)==null?void 0:o.position)??0)-(((n=i.orderLineItem)==null?void 0:n.position)??0)})},events(){var e;return[...((e=this.file)==null?void 0:e.events)||[]].sort((t,i)=>t.createdAt<i.createdAt?1:-1)},canEdit(){return this.loCanEdit&&["ld_ordo.editor","ld_ordo.artwork","ld_ordo.production","ld_ordo.shipping"].some(e=>this.acl.can(e))},canAssign(){return this.loCanEdit&&this.acl.can("ld_ordo.editor")},lineItemNumbers(){var e;return Object.fromEntries((((e=this.file)==null?void 0:e.positions)||[]).map(t=>[t.orderLineItemId,this.number(t)]))},pathPosition(){const e=this.positions,t=["shipped","delivered","cancelled","completed"];return this.jumpPosition||e.find(i=>{var o;return!t.includes((o=i.stateMachineState)==null?void 0:o.technicalName)})||e[0]||null},hasContactButtons(){return Shopware.Component.getComponentRegistry().has("lo-contact-buttons")&&Shopware.Service("acl").can("order:read")},jumpPosition(){var e;return this.focusPositionId&&(((e=this.file)==null?void 0:e.positions)||[]).find(t=>t.id===this.focusPositionId)||null},jumpPositionIndex(){var t,i;const e=this.jumpPosition;return e?e.positionIndex??((t=e.orderLineItem)!=null&&t.parentId?null:((i=e.orderLineItem)==null?void 0:i.position)??null):null},invoiceBlocked(){var e;return m((e=this.file)==null?void 0:e.invoiceBlocked)},invoiceBlockedText(){const e=this.invoiceBlocked;if(!e)return"";const t=e.reason||this.$tc("ld-ordo.detail.invoiceBlocked.noReason");return e.since?this.$tc("ld-ordo.detail.invoiceBlocked.text",0,{reason:t,date:this.formatDate(e.since)}):t},invoiceBlockedLink(){return h(this.invoiceBlocked,this.ordoOrderId,this.$route)},canReset(){return this.loCanEdit&&this.acl.can("ld_ordo.editor")},canNote(){return this.canEdit},customerName(){var t;const e=(t=this.order)==null?void 0:t.orderCustomer;return e?e.company||`${e.firstName||""} ${e.lastName||""}`.trim():"–"},httpClient(){return Shopware.Application.getContainer("init").httpClient},headers(){return{Authorization:`Bearer ${Shopware.Service("loginService").getToken()}`}}},watch:{ordoOrderId(){this.load()}},created(){this.load(),this.loadStateNames()},methods:{async load(){this.isLoading=!0;const e=new r(1,1);e.setIds([this.ordoOrderId]),e.addAssociation("order.orderCustomer"),e.getAssociation("positions").addAssociation("stateMachineState").addAssociation("orderLineItem").addAssociation("stage"),e.getAssociation("events").setLimit(200);try{this.file=(await this.repository.search(e,await u())).first(),this.$emit("loaded",this.file),this.reloadKey+=1,await Promise.all([this.loadTransitions(),this.loadAssignments()]),this.$nextTick(()=>this.scrollToFocus())}finally{this.isLoading=!1}},async loadTransitions(){var t;if(!((t=this.file)!=null&&t.id)){this.transitions={};return}const{data:e}=await this.httpClient.get(`/_action/ld-ordo/order/${this.file.id}/transitions`,{headers:this.headers});this.transitions=(e==null?void 0:e.positions)||{}},async loadStateNames(){const e=new r(1,50);e.addFilter(r.equals("stateMachine.technicalName","ld_ordo_position.state"));const t=await this.repositoryFactory.create("state_machine_state").search(e);this.states=Object.fromEntries(t.map(i=>[i.technicalName,c(this,i)]))},stateName(e){return this.states[e]||e||"–"},async loadAssignments(){const{data:e}=await this.httpClient.get(`/_action/ld-ordo/order/${this.ordoOrderId}/supplier-candidates`,{headers:this.headers});this.assignments=e.positions||{}},targetLabel(e){return e.target==="internal"?this.$tc("ld-ordo.assignment.internal"):e.supplierName||this.$tc("ld-ordo.assignment.unknownSupplier")},sourceLabel(e){return e.source?this.$tc(`ld-ordo.assignment.source.${e.source}`):this.$tc("ld-ordo.assignment.noCandidate")},async onAssigned(){this.assigning=null,this.assigningCancel=!1,await this.load()},openCancel(e){this.assigningCancel=!0,this.assigning=e},menuTransitions(e){return(this.transitions[e.id]||[]).filter(t=>!t.action.startsWith(a))},canForward(e){return(this.transitions[e.id]||[]).some(t=>t.action.startsWith(a))},openTransition(e,t){this.pending={position:e,action:t.action}},openForward(e){this.pending={position:e,action:null}},canResetShipping(e){var t,i;return this.canReset&&(((t=e.stateMachineState)==null?void 0:t.technicalName)==="shipped"||((i=e.stage)==null?void 0:i.technicalName)==="shipping_shipped")},number(e){var t;return l(e,(t=this.order)==null?void 0:t.orderNumber)},async onReferenceDone(){this.editingReference=null,await this.load()},scrollToFocus(){var i;const e=this.focusPositionId?this.$refs[`position-${this.focusPositionId}`]:null,t=Array.isArray(e)?e[0]:e;(i=t==null?void 0:t.scrollIntoView)==null||i.call(t,{block:"center",behavior:"smooth"})},async onResetDone(){this.resetting=null,await this.load()},async onTransitionDone(){this.pending=null,await this.load()},async saveNote(){var e,t,i,o;this.isSaving=!0;try{await this.httpClient.post(`/_action/ld-ordo/order/${this.ordoOrderId}/note`,{text:this.noteText},{headers:this.headers}),this.noteText="",await this.load()}catch(n){this.createNotificationError({message:((o=(i=(t=(e=n==null?void 0:n.response)==null?void 0:e.data)==null?void 0:t.errors)==null?void 0:i[0])==null?void 0:o.detail)||this.$tc("ld-ordo.detail.errorNote")})}finally{this.isSaving=!1}},positionLabel(e){var t,i,o,n;return((n=(o=(i=(t=this.file)==null?void 0:t.positions)==null?void 0:i.find(s=>s.id===e))==null?void 0:o.orderLineItem)==null?void 0:n.label)||""},...p,currency(e){return e==null?"–":Shopware.Utils.format.currency(e,"EUR")}}};export{v as default};
