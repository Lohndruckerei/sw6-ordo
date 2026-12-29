import{t as d,n as l,G as c,M as u,u as p,y as m,H as h}from"./ld-ordo-Dr5lztpI.js";import{e as g,O as f,r as v,s as y,l as b,w as C}from"./vectura-method-4-gvaqt6.js";import{m as k}from"./path-BgKciKkx.js";import{f as $}from"./deadline-C0giVW3L.js";function S(e){return e&&e.blocked===!0?e:null}function I(e,t,i=null){var s;const o=e==null?void 0:e.ordoOrderId;if(!o||String(o).toLowerCase()===String(t||"").toLowerCase())return null;const n=(s=i==null?void 0:i.params)==null?void 0:s.area;return n&&String((i==null?void 0:i.name)||"").startsWith("ld.ordo.workspace")?{name:"ld.ordo.workspaceOrder",params:{area:n,id:o}}:{name:"ld.ordo.detail",params:{id:o}}}const{Mixin:a}=Shopware,{Criteria:r}=Shopware.Data,N={template:`
<div class="lo-order-file">
    <sw-skeleton v-if="isLoading && !file" />
    <template v-else-if="file">
        <!-- 1.39 (Admin-Design 7.41 Regel 5): Kopf der Akte über ldd-station-head statt handgebautem ldd-header; Termin-Chip = frühester
             Termin der Positionen, rechts der Sprung in andere Arbeitsplätze (7.15), darunter „Rechnungskauf gesperrt“ (Vertrag 1.17).
             G8 (Gesamttest 25.12.): Die Bestellnummer steht schon in Pfad und Überschrift; die Kopfkarte (DESIGN.md 7.5) nennt den Kunden
             als Titel, die Meta-Zeile Betrag und Datum. -->
        <ldd-station-head
            class="lo-order-file__header"
            name="ordo-akte"
            :title="headTitle"
            :info="$tc('ld-ordo.detail.info.text')"
        >
            <template #title-extra>
                <ldd-urgency-chip v-if="earliestDue" :due="earliestDue" />
            </template>
            <template #chips>
                <ldd-shopware-order-button v-if="order?.id" :order-id="order.id" />
                <ldd-workplace-jump
                    :order-id="order?.id || null"
                    :order-number="order?.orderNumber || null"
                    :line-item-id="jumpPosition?.orderLineItemId || null"
                    :position-number="jumpPositionIndex"
                />
            </template>
            <template #meta>
                <span>{{ $tc('ld-ordo.list.columnAmount') }}: <b>{{ currency(order?.amountNet) }}</b></span>
                <span>{{ $tc('ld-ordo.list.columnDate') }}: <b>{{ formatDate(order?.orderDateTime) }}</b></span>
            </template>
            <template v-if="invoiceBlocked" #notice>
                <ldd-status state="warn" :label="$tc('ld-ordo.detail.invoiceBlocked.label')" />
                <span>{{ invoiceBlockedText }}</span>
                <router-link v-if="invoiceBlockedLink" :to="invoiceBlockedLink">
                    {{ $tc('ld-ordo.detail.invoiceBlocked.order', 0, { number: invoiceBlocked.orderNumber || '–' }) }}
                </router-link>
                <sw-help-text :text="$tc('ld-ordo.detail.invoiceBlocked.help')" />
            </template>
        </ldd-station-head>

        <!-- Welle 5 (DESIGN.md 7.20/7.30): Aktionsleiste mit allen gemeinsamen Knöpfen, Hauptschritt zuerst. Im Arbeitsplatz steht sie
             im Slot station-actions des Rahmens (actions-outside), hier nur auf der Admin-Seite der Akte -->
        <mt-card v-if="pathPosition && !actionsOutside" class="lo-order-file__path" position-identifier="lo-order-file-path">
            <lo-order-file-actions
                :key="'actions-' + pathPosition.id + '-' + reloadKey"
                :ordo-order-id="ordoOrderId"
                :position="pathPosition"
                :order-id="order?.id || null"
                :order-number="order?.orderNumber || null"
                :station-id="$route?.query?.station || null"
                @changed="load"
            />
        </mt-card>

        <!-- G-26: Versandangaben des Kunden (Referenz, Kommission, neutraler Absender, Lieferschein beilegen) für Heiner und Lisa -->
        <lo-dispatch-notes :key="'dispatch-' + reloadKey" :ordo-order-id="ordoOrderId" :position-numbers="lineItemNumbers" />

        <lo-payment-gate
            :key="'payment-' + reloadKey"
            :ordo-order-id="ordoOrderId"
            :order-date="order?.orderDateTime || null"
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
                            <!-- 1.53 (5.35.3): Abweichungen von der Bestellung mit Hinweis / Nachberechnen / Stillschweigend -->
                            <lo-position-deviations :ordo-order-id="ordoOrderId" :position-id="position.id" @changed="load" />
                        </td>
                        <td class="lo-num">{{ position.orderLineItem?.quantity }}</td>
                        <td>
                            <lo-position-state :state="position.stateMachineState" />
                            <div v-if="deadlines[position.id]" class="lo-order-file__deadline"><lo-deadline-status :deadline="deadlines[position.id]" /></div>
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
                                    v-if="canReroute && assignments[position.id].changeable"
                                    size="x-small"
                                    variant="secondary"
                                    @click="assigningCancel = false; assigning = position"
                                >
                                    {{ $tc('ld-ordo.assignment.change') }}
                                </mt-button>
                                <mt-button
                                    v-else-if="canReroute && assignments[position.id].cancelable"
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
                            <!-- Welle 5: ohne Recht oder ohne möglichen Wechsel kein Knopf (statt grau) -->
                            <!-- 1.52: „Weiterleiten…“ (Sprung an jede Station) entfällt, dafür „Verschieben“ in der Aktionsleiste (7.51) -->
                            <sw-context-button v-if="canEdit && (menuTransitions(position).length || resumeOf(position))">
                                <template #button>
                                    <mt-button size="small" variant="secondary">
                                        {{ $tc('ld-ordo.detail.changeState') }}
                                        <mt-icon name="regular-chevron-down-xs" size="12px" />
                                    </mt-button>
                                </template>
                                <!-- Testtag B14: bei „Angehalten“ zuerst „Fortsetzen“ (zurück in den Status davor), wie in der Seitenleiste -->
                                <sw-context-menu-item v-if="resumeOf(position)" @click="openTransition(position, resumeOf(position))">
                                    {{ $tc('ld-ordo.panel.resume') }} → {{ stateName(resumeOf(position).to) }}
                                </sw-context-menu-item>
                                <sw-context-menu-item
                                    v-for="transition in menuTransitions(position)"
                                    :key="transition.action"
                                    :variant="transition.action === 'cancel' ? 'danger' : undefined"
                                    @click="openTransition(position, transition)"
                                >
                                    {{ $tc('ld-ordo.actions.' + transition.action) }}
                                </sw-context-menu-item>
                            </sw-context-button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </mt-card>

        <!-- Welle 5 (DESIGN.md 7.31): Zusatzinfos unten, eingeklappt, feste Reihenfolge; leere Abschnitte entfallen -->
        <ldd-sections class="lo-order-file__sections">
            <ldd-section kind="order" name="ordo-akte" :count="positions.length" :summary="customerSummary">
                <ul class="lo-order-file__customer">
                    <li v-for="position in positions" :key="position.id">
                        <span class="lo-posnr">{{ number(position) }}</span>
                        <strong>{{ position.orderLineItem?.label }}</strong>
                        <div>
                            <span class="ldd-muted">{{ $tc('ld-ordo.panel.customerStage') }}:</span>
                            {{ customerStage(position) || $tc('ld-ordo.panel.noStage') }}
                            <span v-if="internalStage(position)" class="ldd-muted">
                                · {{ $tc('ld-ordo.panel.internalStage', 0, { stage: internalStage(position) }) }}
                            </span>
                        </div>
                    </li>
                </ul>
            </ldd-section>

            <ldd-section v-if="canReadEvents" kind="notes" name="ordo-akte" :count="notes.length || null" :summary="notesSummary">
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
                <ldd-timeline v-if="notes.length" :entries="timelineEntries(notes)" :limit="5" />
            </ldd-section>

            <ldd-section
                v-if="hasSupplierPositions"
                name="ordo-akte-lieferant"
                icon="regular-shopping-cart"
                :title="$tc('ld-ordo.supplierOrders.title')"
                :count="supplierPositionCount"
            >
                <lo-supplier-orders :key="reloadKey" :ordo-order-id="ordoOrderId" :state-names="states" @changed="load" />
            </ldd-section>

            <!-- Reklamationen der Akte (Vertrag 5.7): mit Einträgen oder mit dem Recht, eine zu erfassen -->
            <ldd-section
                v-if="complaintCount || canCreateComplaint"
                ref="complaintSection"
                name="ordo-akte-reklamation"
                icon="regular-exclamation-triangle"
                :title="$tc('ld-ordo.complaint.order.title')"
                :count="complaintCount || null"
                :summary="complaintCount ? '' : $tc('ld-ordo.complaint.order.empty')"
            >
                <!-- W-27 (Volltest 3): Knopf im Kopf, auch bei zugeklapptem Abschnitt sichtbar -->
                <template v-if="canCreateComplaint" #actions>
                    <mt-button size="small" variant="secondary" :title="$tc('ld-ordo.complaint.order.createHelp')" @click="requestCreate('complaint')">
                        <mt-icon name="regular-plus-xs" size="12px" /> {{ $tc('ld-ordo.complaint.order.create') }}
                    </mt-button>
                </template>
                <lo-order-complaints
                    :ordo-order-id="ordoOrderId"
                    :position-id="focusPositionId"
                    :create-request="canCreateComplaint ? complaintCreate : null"
                    @create-started="complaintCreate = 0"
                    @changed="onComplaintsChanged"
                />
            </ldd-section>

            <!-- G-34 (Gesamttest 21.12.): Retouren der Akte mit „Retoure anlegen“ (Vertrag 5.17.5), auch im Kundenservice-Arbeitsplatz -->
            <ldd-section
                v-if="order?.id && (returnCount || canCreateReturn)"
                ref="returnSection"
                name="ordo-akte-retouren"
                icon="regular-undo"
                :title="$tc('ld-ordo-service.returns.title')"
                :count="returnCount || null"
                :summary="returnCount ? '' : $tc('ld-ordo-service.returns.orderEmpty')"
            >
                <template v-if="canCreateReturn" #actions>
                    <mt-button size="small" variant="secondary" @click="requestCreate('return')">
                        <mt-icon name="regular-undo" size="14px" /> {{ $tc('ld-ordo-service.returns.create') }}
                    </mt-button>
                </template>
                <lo-order-returns
                    :key="'returns-' + reloadKey"
                    :ordo-order-id="ordoOrderId"
                    :order-id="order.id"
                    embedded
                    :can-create="canCreateReturn"
                    :create-request="canCreateReturn ? returnCreate : null"
                    @create-started="returnCreate = 0"
                    @loaded="returnCount = $event"
                />
            </ldd-section>

            <ldd-section v-if="acl.can('ld_ordo.archive')" name="ordo-akte-archiv" icon="regular-archive" :title="$tc('ld-ordo.archive.title')">
                <lo-archive-files
                    :key="'archive-' + reloadKey"
                    :ordo-order-id="ordoOrderId"
                    :position-numbers="lineItemNumbers"
                />
            </ldd-section>

            <!-- B2 (1.40): Mails an den Kunden, eingeklappt vor „Protokoll“ (7.31); lädt erst beim Öffnen -->
            <ldd-section v-if="canSeeMails && mailCount" name="ordo-akte-mails" icon="regular-envelope" :title="$tc('ld-ordo.mails.title')" :count="mailCount">
                <lo-order-mails :ordo-order-id="ordoOrderId" />
            </ldd-section>

            <ldd-section v-if="log.length" kind="log" name="ordo-akte" :count="log.length">
                <ldd-timeline :entries="timelineEntries(log)" :limit="10" group-by-day />
            </ldd-section>

            <!-- 1.39 (5.11.5): Einschübe anderer Plugins (window.ldOrdoFileSlots), eingeklappt unter Ordos Karten -->
            <ldd-section
                v-for="slot in fileSlots"
                :key="'slot-' + slot.key"
                :name="'ordo-akte-' + slot.key"
                icon="regular-puzzle-piece"
                :title="slot.title"
                :default-open="slot.open"
            >
                <component
                    :is="slot.component"
                    :order-id="order?.id || null"
                    :ordo-order-id="ordoOrderId"
                    :line-item-ids="positions.map((position) => position.orderLineItemId)"
                    :focus-line-item-id="jumpPosition?.orderLineItemId || null"
                    @changed="load"
                />
            </ldd-section>

            <!-- Erklärung zum Zahlungstor (früher offen im Bereich Zahlung) -->
            <ldd-section kind="help" name="ordo-akte">
                <p><strong>{{ $tc('ld-ordo.payment.info.title') }}</strong></p>
                <p>{{ $tc('ld-ordo.payment.info.text') }}</p>
            </ldd-section>
        </ldd-sections>
    </template>
    <!-- Volltest 3 W-25: falsche ID (z. B. Shopware-Bestell-ID statt Akte) – Meldung statt endlosem „Bestellung …“ -->
    <ldd-empty-state
        v-else
        variant="filter"
        icon="regular-search"
        :title="$tc('ld-ordo.detail.notFound.title')"
        :text="$tc('ld-ordo.detail.notFound.text')"
    />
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
</div>`,inject:["repositoryFactory","acl"],mixins:[a.getByName("notification"),a.getByName("lo-edit")],emits:["loaded","path-position"],props:{ordoOrderId:{type:String,required:!0},focusPositionId:{type:String,default:null},actionsOutside:{type:Boolean,default:!1}},data(){return{file:null,transitions:{},states:{},isLoading:!0,isSaving:!1,pending:null,noteText:"",assignments:{},assigning:null,assigningCancel:!1,reloadKey:0,resetting:null,editingReference:null,complaintCount:0,returnCount:0,deadlines:{},complaintCreate:0,returnCreate:0}},computed:{repository(){return this.repositoryFactory.create("ld_ordo_order")},order(){var e;return((e=this.file)==null?void 0:e.order)||null},positions(){var e;return[...((e=this.file)==null?void 0:e.positions)||[]].sort((t,i)=>{var o,n;return(((o=t.orderLineItem)==null?void 0:o.position)??0)-(((n=i.orderLineItem)==null?void 0:n.position)??0)})},events(){var e,t;return C((e=this.file)==null?void 0:e.events,(t=this.file)==null?void 0:t.order)},canEdit(){return this.loCanEdit&&["ld_ordo.editor","ld_ordo.artwork","ld_ordo.production","ld_ordo.shipping"].some(e=>this.acl.can(e))},canAssign(){return this.loCanEdit&&this.acl.can("ld_ordo.editor")},canReroute(){return this.loCanEdit&&k(this.acl)},lineItemNumbers(){var e;return Object.fromEntries((((e=this.file)==null?void 0:e.positions)||[]).map(t=>[t.orderLineItemId,this.number(t)]))},pathPosition(){const e=this.positions,t=["shipped","delivered","cancelled","completed"];return this.jumpPosition||e.find(i=>{var o;return!t.includes((o=i.stateMachineState)==null?void 0:o.technicalName)})||e[0]||null},jumpPosition(){var e;return this.focusPositionId&&(((e=this.file)==null?void 0:e.positions)||[]).find(t=>t.id===this.focusPositionId)||null},jumpPositionIndex(){var t,i;const e=this.jumpPosition;return e?e.positionIndex??((t=e.orderLineItem)!=null&&t.parentId?null:((i=e.orderLineItem)==null?void 0:i.position)??null):null},invoiceBlocked(){var e;return S((e=this.file)==null?void 0:e.invoiceBlocked)},invoiceBlockedText(){const e=this.invoiceBlocked;if(!e)return"";const t=e.reason||this.$tc("ld-ordo.detail.invoiceBlocked.noReason");return e.since?this.$tc("ld-ordo.detail.invoiceBlocked.text",0,{reason:t,date:this.formatDate(e.since)}):t},invoiceBlockedLink(){return I(this.invoiceBlocked,this.ordoOrderId,this.$route)},canReset(){return this.loCanEdit&&this.acl.can("ld_ordo.editor")},canNote(){return this.canEdit},canReadEvents(){return this.acl.can("ld_ordo_event:read")},notes(){return this.events.filter(e=>e.type==="note")},earliestDue(){return this.positions.filter(t=>{var i;return!["shipped","delivered","cancelled"].includes((i=t.stateMachineState)==null?void 0:i.technicalName)}).map(t=>h({...t,ordoOrder:{order:this.order}})).filter(Boolean).sort()[0]||null},fileSlots(){const e=Shopware.Component.getComponentRegistry();return(Array.isArray(window.ldOrdoFileSlots)?window.ldOrdoFileSlots:[]).filter(i=>i&&i.key&&i.component&&e.has(i.component)&&(!i.privilege||this.acl.can(i.privilege))).map(i=>({key:String(i.key),component:i.component,order:Number(i.order??500),open:!!i.open,title:i.label&&this.$te(i.label)?this.$tc(i.label):i.label||i.key})).sort((i,o)=>i.order-o.order)},log(){return this.events.filter(e=>e.type!=="note")},mailCount(){return this.events.filter(e=>{var t;return e.type==="mail_sent"&&((t=e.payload)==null?void 0:t.toCustomer)}).length},canSeeMails(){return this.canReadEvents&&["ld_ordo.service","ld_ordo.chef"].some(e=>this.acl.can(e))},notesSummary(){const e=this.notes[0];return e?String(e.message||"").slice(0,80):""},customerSummary(){const e=this.pathPosition,t=e?this.customerStage(e):"";return t?`${this.$tc("ld-ordo.panel.customerStage")}: ${t}`:""},supplierPositionCount(){return this.positions.filter(e=>e.target==="supplier").length},hasSupplierPositions(){return this.supplierPositionCount>0||Object.values(this.assignments||{}).some(e=>(e==null?void 0:e.target)&&e.target!=="internal")},canCreateReturn(){return this.loCanEdit&&this.acl.can("ld_ordo.complaint")&&Shopware.Component.getComponentRegistry().has("lo-return-create")},canCreateComplaint(){return this.loCanEdit&&this.acl.can("ld_ordo.complaint")},customerName(){var t;const e=(t=this.order)==null?void 0:t.orderCustomer;return e?e.company||`${e.firstName||""} ${e.lastName||""}`.trim():"–"},headTitle(){var t;const e=this.customerName;return e&&e!=="–"?e:this.$tc("ld-ordo.detail.title",{number:((t=this.order)==null?void 0:t.orderNumber)||"…"})},httpClient(){return Shopware.Application.getContainer("init").httpClient},headers(){return m()}},watch:{ordoOrderId(){this.load()},pathPosition:{handler(e){this.$emit("path-position",e||null)}}},created(){this.load(),this.loadStateNames()},methods:{requestCreate(e){const t=this.$refs[e==="return"?"returnSection":"complaintSection"];t&&!t.isOpen&&t.toggle(),e==="return"?this.returnCreate+=1:this.complaintCreate+=1},async load(){this.isLoading=!0;const e=new r(1,1);e.setIds([this.ordoOrderId]),e.addAssociation("order.orderCustomer"),e.getAssociation("positions").addAssociation("stateMachineState").addAssociation("orderLineItem").addAssociation("stage").addAssociation("customerStage"),e.getAssociation("events").setLimit(200);try{if(this.file=(await this.repository.search(e,await b())).first(),this.$emit("loaded",this.file),!this.file)return;this.reloadKey+=1,this.$emit("path-position",this.pathPosition||null),await Promise.all([this.loadTransitions(),this.loadAssignments(),this.loadComplaintCount(),this.loadReturnCount(),this.loadDeadlines()]),this.$nextTick(()=>this.scrollToFocus())}finally{this.isLoading=!1}},async loadDeadlines(){var t;const e=((t=this.file)!=null&&t.positions?[...this.file.positions]:[]).map(i=>i.id);this.deadlines=e.length?await $(this.httpClient,this.headers,e):{}},async loadTransitions(){var t;if(!((t=this.file)!=null&&t.id)){this.transitions={};return}const{data:e}=await this.httpClient.get(`/_action/ld-ordo/order/${this.file.id}/transitions`,{headers:this.headers});this.transitions=(e==null?void 0:e.positions)||{}},async loadStateNames(){const e=new r(1,50);e.addFilter(r.equals("stateMachine.technicalName","ld_ordo_position.state"));const t=await this.repositoryFactory.create("state_machine_state").search(e);this.states=Object.fromEntries(t.map(i=>[i.technicalName,p(this,i)]))},stateName(e){return this.states[e]||e||"–"},async loadComplaintCount(){if(!this.acl.can("ld_ordo_complaint:read")){this.complaintCount=0;return}try{const e=new r(1,1);e.addFilter(r.equals("ordoOrderId",this.ordoOrderId)),e.setTotalCountMode(1);const t=await this.repositoryFactory.create("ld_ordo_complaint").search(e);this.complaintCount=t.total||0}catch{this.complaintCount=0}},async loadReturnCount(){try{const{data:e}=await this.httpClient.get(`/_action/ld-ordo/order/${this.ordoOrderId}/returns`,{headers:this.headers});this.returnCount=((e==null?void 0:e.returns)||[]).length}catch{this.returnCount=0}},onComplaintsChanged(){this.loadComplaintCount(),this.load()},stageName(e){var t;return((t=e==null?void 0:e.translated)==null?void 0:t.name)||(e==null?void 0:e.name)||""},customerStage(e){var i;const t=e.customerStage;return t?((i=t.translated)==null?void 0:i.customerText)||t.customerText||this.stageName(t):""},internalStage(e){return e.stage&&e.stageId!==e.customerStageId?this.stageName(e.stage):""},async loadAssignments(){const{data:e}=await this.httpClient.get(`/_action/ld-ordo/order/${this.ordoOrderId}/supplier-candidates`,{headers:this.headers});this.assignments=e.positions||{}},targetLabel(e){return e.target==="internal"?this.$tc("ld-ordo.assignment.internal"):e.supplierName||this.$tc("ld-ordo.assignment.unknownSupplier")},sourceLabel(e){return e.source?this.$tc(`ld-ordo.assignment.source.${e.source}`):this.$tc("ld-ordo.assignment.noCandidate")},async onAssigned(){this.assigning=null,this.assigningCancel=!1,await this.load()},openCancel(e){this.assigningCancel=!0,this.assigning=e},menuTransitions(e){return(this.transitions[e.id]||[]).filter(t=>!t.action.startsWith(u))},resumeOf(e){var t,i;return((t=e.stateMachineState)==null?void 0:t.technicalName)!==f?null:v(y(((i=this.file)==null?void 0:i.events)||[],e.id),this.transitions[e.id])},openTransition(e,t){this.pending={position:e,action:t.action}},canResetShipping(e){var t,i;return this.canReset&&(((t=e.stateMachineState)==null?void 0:t.technicalName)==="shipped"||((i=e.stage)==null?void 0:i.technicalName)==="shipping_shipped")},number(e){var t;return c(e,(t=this.order)==null?void 0:t.orderNumber)},async onReferenceDone(){this.editingReference=null,await this.load()},scrollToFocus(){var i;const e=this.focusPositionId?this.$refs[`position-${this.focusPositionId}`]:null,t=Array.isArray(e)?e[0]:e;(i=t==null?void 0:t.scrollIntoView)==null||i.call(t,{block:"center",behavior:"smooth"})},async onResetDone(){this.resetting=null,await this.load()},async onTransitionDone(){this.pending=null,await this.load()},async saveNote(){this.isSaving=!0;try{await this.httpClient.post(`/_action/ld-ordo/order/${this.ordoOrderId}/note`,{text:this.noteText},{headers:this.headers}),this.noteText="",await this.load()}catch(e){this.createNotificationError({message:l(e,this.$tc("ld-ordo.detail.errorNote"))})}finally{this.isSaving=!1}},positionLabel(e){var t,i,o,n;return((n=(o=(i=(t=this.file)==null?void 0:t.positions)==null?void 0:i.find(s=>s.id===e))==null?void 0:o.orderLineItem)==null?void 0:n.label)||""},...g,currency(e){return e==null?"–":d(e)}}};export{N as default};
