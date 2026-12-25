import{n as r,J as n,u as d,G as h,y as l,L as u,a0 as p,x as c,w as m}from"./ld-ordo-DrACa258.js";import{e as f,h as g,r as v,s as b,O as _,l as y,a as w,w as I}from"./vectura-method-D6fJD9vR.js";const{Mixin:$}=Shopware,{Criteria:s}=Shopware.Data,x={template:`
<section class="lo-order-panel" :aria-label="$tc('ld-ordo.panel.label')">
    <ldd-help-hint v-if="canRead" :title="$tc('ld-ordo.panel.hintTitle')">{{ $tc('ld-ordo.panel.hint') }}</ldd-help-hint>

    <p v-if="!canRead" class="ldd-muted">{{ $tc('ld-ordo.panel.noAccess') }}</p>

    <sw-skeleton v-else-if="isLoading && !loaded" />

    <div v-else-if="loadError" class="lo-order-panel__error" role="alert">
        <ldd-status state="err" :label="$tc('ld-ordo.panel.errorLoad')" />
        <mt-button variant="secondary" size="small" @click="load">{{ $tc('ld-ordo.panel.reload') }}</mt-button>
    </div>

    <mt-empty-state
        v-else-if="loaded && !file"
        class="lo-order-panel__empty"
        :headline="$tc('ld-ordo.panel.emptyTitle')"
        :description="$tc('ld-ordo.panel.emptyText')"
        icon="regular-clipboard"
    />

    <template v-else-if="file">
        <header class="lo-order-panel__head">
            <div>
                <strong class="lo-order-panel__number">{{ $tc('ld-ordo.detail.title', { number: order?.orderNumber || '…' }) }}</strong>
                <div class="ldd-muted">{{ customerName }}</div>
                <!-- ab 1.26 (5.17.2, E6): Angebot → Auftrag -->
                <div v-if="offers.length" class="lo-order-panel__offers">
                    <router-link v-for="offer in offers" :key="offer.id" :to="{ name: 'ld.ordo.offers-open', query: { term: offer.number } }" :title="$tc('ld-ordo-service.offers.fromOfferHelp')">
                        <ldd-chip color="c2" icon="regular-file-text" :label="$tc('ld-ordo-service.offers.fromOffer', 0, { number: offer.number })" />
                    </router-link>
                </div>
                <!-- ab 1.25 (5.16.3, E17): persönliche Kommunikation über Outlook und Starface -->
                <lo-contact-buttons v-if="hasContactButtons" class="lo-order-panel__contact" :order-id="orderId" :line-item-id="lineItemId" />
            </div>
            <a v-if="ordoLink" class="lo-order-panel__open" :href="ordoLink">
                <mt-icon name="regular-external-link" size="14px" />
                {{ $tc('ld-ordo.panel.open') }}
            </a>
        </header>

        <ul class="lo-order-panel__positions">
            <li
                v-for="position in shownPositions"
                :key="position.id"
                class="lo-order-panel__position"
                :class="{ 'is--focus': position.id === focusId }"
            >
                <div class="lo-order-panel__position-title">
                    <span class="lo-posnr">{{ number(position) }}</span>
                    <strong>{{ position.orderLineItem?.label }}</strong>
                </div>
                <!-- Welle 5: Stand in einer Zeile, „Kunde sieht“ darunter (Sprache des Benutzers) -->
                <div v-if="!compact" class="lo-order-panel__facts-line">
                    <lo-position-state :state="position.stateMachineState" />
                    <span v-if="internalStage(position)" class="ldd-muted">{{ internalStage(position) }}</span>
                    <div v-if="position.holdReason" class="ldd-muted">{{ position.holdReason }}</div>
                    <div class="lo-order-panel__customer">
                        <span class="ldd-muted">{{ $tc('ld-ordo.panel.customerStage') }}:</span>
                        {{ customerStage(position) || $tc('ld-ordo.panel.noStage') }}
                        <sw-help-text :text="$tc('ld-ordo.panel.customerStageHelp')" />
                    </div>
                </div>

                <lo-order-path
                    v-if="pathAvailable"
                    :ordo-order-id="file.id"
                    :position-id="position.id"
                    :position="position"
                    :station-id="stationId"
                    :position-label="number(position)"
                    :hide-move="hideMove"
                    :compact="compact"
                    @loaded="onPathLoaded"
                    @changed="onPathChanged"
                />
                <!-- 1.53 (5.35.3): Abweichungen von der Bestellung mit den drei Knöpfen -->
                <lo-position-deviations v-if="!compact" :ordo-order-id="file.id" :position-id="position.id" compact />

                <div v-if="!pathReady && mayAct(position) && acting?.position.id !== position.id" class="lo-order-panel__actions">
                    <mt-button v-if="holdOf(position)" variant="secondary" size="small" @click="startAct(position, 'hold')">
                        <mt-icon name="regular-pause" size="14px" />
                        {{ $tc('ld-ordo.panel.hold') }}
                    </mt-button>
                    <mt-button v-if="canResume(position)" variant="primary" size="small" @click="startAct(position, 'resume')">
                        <mt-icon name="regular-play" size="14px" />
                        {{ $tc('ld-ordo.panel.resume') }}
                    </mt-button>
                </div>

                <form v-if="acting?.position.id === position.id" class="lo-order-panel__act" @submit.prevent="submitAct">
                    <p>{{ actText }}</p>
                    <mt-textarea
                        v-model="acting.reason"
                        :label="$tc('ld-ordo.detail.reasonRequired')"
                        :help-text="$tc(acting.mode === 'hold' ? 'ld-ordo.panel.holdHelp' : 'ld-ordo.panel.resumeHelp')"
                        :placeholder="$tc(acting.mode === 'hold' ? 'ld-ordo.detail.reasonPlaceholder' : 'ld-ordo.panel.resumePlaceholder')"
                        required
                    />
                    <div class="lo-order-panel__act-buttons">
                        <mt-button variant="secondary" size="small" :disabled="isSaving" @click="acting = null">
                            {{ $tc('global.default.cancel') }}
                        </mt-button>
                        <mt-button
                            variant="primary"
                            size="small"
                            type="submit"
                            :disabled="isSaving || !acting.reason.trim()"
                            :is-loading="isSaving"
                        >
                            {{ $tc(acting.mode === 'hold' ? 'ld-ordo.panel.hold' : 'ld-ordo.panel.resume') }}
                        </mt-button>
                    </div>
                </form>
            </li>
        </ul>
        <button
            v-if="otherPositions.length"
            type="button"
            class="lo-order-panel__more"
            :aria-expanded="showOthers ? 'true' : 'false'"
            @click="showOthers = !showOthers"
        >
            <mt-icon :name="showOthers ? 'regular-chevron-up-s' : 'regular-chevron-down-s'" size="12px" />
            {{ $tc(showOthers ? 'ld-ordo.panel.lessPositions' : 'ld-ordo.panel.morePositions', otherPositions.length, { count: otherPositions.length }) }}
        </button>

        <!-- Welle 5 (DESIGN.md 7.31): Kopf, Position und Aktionsleiste offen; Zahlung (mit Nachberechnungen), Versand, Rechnung,
             Notizen und letzte Einträge eingeklappt, feste Reihenfolge. Inhalte laden erst beim Öffnen. -->
        <ldd-sections v-if="!compact && file" class="lo-order-panel__sections">
            <ldd-section kind="payment" name="ordo-panel">
                <!-- ab 1.24 (5.15): Zahlstatus, Nachweis, Nachberechnungen (1.26), Übergabe an die Buchhaltung -->
                <lo-order-dispatch :ordo-order-id="file.id" part="payment" @changed="onDispatchChanged" />
            </ldd-section>
            <ldd-section kind="shipping" name="ordo-panel">
                <lo-order-dispatch :ordo-order-id="file.id" part="shipping" @changed="onDispatchChanged" />
                <!-- ab 1.26 (5.17.5): Retouren der Bestellung -->
                <lo-order-returns :ordo-order-id="file.id" :order-id="orderId" />
            </ldd-section>
            <ldd-section kind="invoice" name="ordo-panel">
                <lo-order-dispatch :ordo-order-id="file.id" part="invoice" @changed="onDispatchChanged" />
            </ldd-section>
            <ldd-section v-if="canReadEvents" kind="notes" name="ordo-panel" :count="events.notes.length || null">
                <form v-if="canNote" class="lo-order-panel__note" @submit.prevent="saveNote">
                    <mt-textarea
                        v-model="noteText"
                        :label="$tc('ld-ordo.detail.noteLabel')"
                        :help-text="$tc('ld-ordo.detail.noteHelp')"
                        :placeholder="$tc('ld-ordo.detail.notePlaceholder')"
                    />
                    <mt-button variant="secondary" size="small" type="submit" :disabled="!noteText.trim() || isSaving" :is-loading="isSavingNote">
                        {{ $tc('ld-ordo.detail.noteSave') }}
                    </mt-button>
                </form>
                <ldd-timeline :entries="timelineEntries(events.notes)" :limit="5" :empty-text="$tc('ld-ordo.panel.noNotes')" />
            </ldd-section>
            <!-- B2 (1.40): Mails an den Kunden – eigener Abschnitt vor „Protokoll“ (7.31), lädt erst beim Öffnen -->
            <ldd-section
                v-if="canSeeMails && mailCount"
                name="ordo-panel"
                icon="regular-envelope"
                :title="$tc('ld-ordo.mails.title')"
                :count="mailCount"
            >
                <lo-order-mails :ordo-order-id="file.id" />
            </ldd-section>
            <ldd-section v-if="canReadEvents && events.log.length" kind="log" name="ordo-panel" :title="$tc('ld-ordo.panel.log')" :count="events.log.length">
                <ldd-timeline :entries="timelineEntries(events.log)" :limit="5" />
            </ldd-section>
        </ldd-sections>
    </template>

    <lo-transition-modal
        v-if="forwarding"
        :position="forwarding"
        :transitions="transitions[forwarding.id] || []"
        :state-names="states"
        @close="forwarding = null"
        @done="onForwarded"
    />
</section>`,inject:["repositoryFactory","acl"],mixins:[$.getByName("notification")],emits:["changed"],props:{orderId:{type:String,required:!0},lineItemId:{type:String,default:null},stationId:{type:String,default:null},compact:{type:Boolean,default:!1},hideMove:{type:Boolean,default:!1}},data(){return{file:null,loaded:!1,loadError:!1,isLoading:!1,transitions:{},states:{},acting:null,forwarding:null,isSaving:!1,isSavingNote:!1,noteText:"",showOthers:!1,requestId:0,pathReady:!1,pathAvailable:!0,offers:[]}},computed:{canRead(){return this.acl.can("ld_ordo_order:read")&&this.acl.can("ld_ordo_position:read")},mailCount(){var t;return(((t=this.file)==null?void 0:t.events)||[]).filter(e=>{var i;return e.type==="mail_sent"&&((i=e.payload)==null?void 0:i.toCustomer)}).length},canSeeMails(){return this.canReadEvents&&["ld_ordo.service","ld_ordo.chef"].some(t=>this.acl.can(t))},canReadEvents(){return this.acl.can("ld_ordo_event:read")},canNote(){return this.acl.can("ld_ordo_event:create")},canUpdate(){return this.acl.can("ld_ordo_position:update")},order(){var t;return((t=this.file)==null?void 0:t.order)||null},hasContactButtons(){return Shopware.Component.getComponentRegistry().has("lo-contact-buttons")&&this.acl.can("order:read")},customerName(){var e;const t=(e=this.order)==null?void 0:e.orderCustomer;return t?t.company||`${t.firstName||""} ${t.lastName||""}`.trim():"–"},positions(){var t;return[...((t=this.file)==null?void 0:t.positions)||[]].sort((e,i)=>{var o,a;return(((o=e.orderLineItem)==null?void 0:o.position)??0)-(((a=i.orderLineItem)==null?void 0:a.position)??0)})},focusId(){var e,i;const t=(e=this.lineItemId)==null?void 0:e.toLowerCase();return t&&((i=this.positions.find(o=>o.orderLineItemId===t))==null?void 0:i.id)||null},focusPositions(){return this.focusId?this.positions.filter(t=>t.id===this.focusId):this.positions},otherPositions(){return this.focusId?this.positions.filter(t=>t.id!==this.focusId):[]},shownPositions(){return this.showOthers?[...this.focusPositions,...this.otherPositions]:this.focusPositions},allEvents(){var t,e;return I((t=this.file)==null?void 0:t.events,(e=this.file)==null?void 0:e.order)},events(){return w(this.allEvents,this.focusId)},ordoLink(){if(!this.file||!this.acl.can("ld_ordo.viewer")||!this.$router)return null;const t=p(Object.keys(c).filter(i=>this.acl.can(c[i].privilege)),m()),e=this.focusId?{position:this.focusId}:{};try{return this.$router.resolve({name:"ld.ordo.workspaceOrder",params:{area:t[0]||"service",id:this.file.id},query:e}).href}catch{return null}},actText(){var e,i;if(!this.acting)return"";const t=u(this.acting.position,(e=this.order)==null?void 0:e.orderNumber);return this.acting.mode==="hold"?this.$tc("ld-ordo.panel.holdText",0,{position:t}):this.$tc("ld-ordo.panel.resumeText",0,{position:t,state:this.stateName((i=this.acting.transition)==null?void 0:i.to)})},httpClient(){return Shopware.Application.getContainer("init").httpClient},headers(){return l()}},watch:{orderId(){this.reset(),this.load()},lineItemId(){this.acting=null,this.showOthers=!1}},created(){this.load(),this.loadStateNames()},methods:{async onDispatchChanged(){await this.load(),this.$emit("changed")},reset(){this.file=null,this.loaded=!1,this.acting=null,this.forwarding=null,this.transitions={},this.showOthers=!1},async load(){if(!this.canRead||!this.orderId)return;const t=++this.requestId;this.isLoading=!0,this.loadError=!1;const e=new s(1,1);e.addFilter(s.equals("orderId",this.orderId.toLowerCase())),e.addAssociation("order.orderCustomer"),e.getAssociation("positions").addAssociation("stateMachineState").addAssociation("orderLineItem").addAssociation("stage").addAssociation("customerStage"),this.canReadEvents&&e.getAssociation("events").addSorting(s.sort("createdAt","DESC")).setLimit(200);try{const i=await this.repositoryFactory.create("ld_ordo_order").search(e,await y());if(t!==this.requestId)return;this.file=i.first()||null,this.loaded=!0,this.loadOffers(),await this.loadTransitions(t)}catch{t===this.requestId&&(this.loadError=!0)}finally{t===this.requestId&&(this.isLoading=!1)}},loadOffers(){var t;if(!((t=this.file)!=null&&t.id)){this.offers=[];return}this.httpClient.get(`/_action/ld-ordo/order/${this.file.id}/offers`,{headers:l()}).then(e=>{var i;this.offers=((i=e.data)==null?void 0:i.offers)||[]}).catch(()=>{this.offers=[]})},async loadTransitions(t){if(!this.file||!this.canUpdate){this.transitions={};return}try{const{data:e}=await this.httpClient.get(`/_action/ld-ordo/order/${this.file.id}/transitions`,{headers:this.headers});t===this.requestId&&(this.transitions=(e==null?void 0:e.positions)||{})}catch{this.transitions={}}},async loadStateNames(){if(!this.acl.can("state_machine_state:read"))return;const t=new s(1,50);t.addFilter(s.equals("stateMachine.technicalName","ld_ordo_position.state"));try{const e=await this.repositoryFactory.create("state_machine_state").search(t);this.states=Object.fromEntries(e.map(i=>[i.technicalName,d(this,i)]))}catch{this.states={}}},number(t){var e;return h(t,(e=this.order)==null?void 0:e.orderNumber)},stageName(t){var e;return((e=t==null?void 0:t.translated)==null?void 0:e.name)||(t==null?void 0:t.name)||""},customerStage(t){var i;const e=t.customerStage;return e?((i=e.translated)==null?void 0:i.customerText)||e.customerText||this.stageName(e):""},internalStage(t){return t.stage&&t.stageId!==t.customerStageId?this.stageName(t.stage):""},stateName(t){return this.states[t]||d(this,t)||"–"},positionLabel(t){var e,i;return((i=(e=this.positions.find(o=>o.id===t))==null?void 0:e.orderLineItem)==null?void 0:i.label)||""},mayAct(t){return this.canUpdate&&(!this.focusId||t.id===this.focusId)},holdOf(t){return(this.transitions[t.id]||[]).find(e=>e.action==="hold")||null},isOnHold(t){var e;return((e=t.stateMachineState)==null?void 0:e.technicalName)===_},resumeOf(t){return v(b(this.allEvents,t.id),this.transitions[t.id])},canResume(t){return this.isOnHold(t)&&(!!this.resumeOf(t)||g(this.transitions[t.id]))},startAct(t,e){if(e==="resume"&&!this.resumeOf(t)){this.forwarding=t;return}this.acting={position:t,mode:e,transition:e==="hold"?this.holdOf(t):this.resumeOf(t),reason:""}},async submitAct(){const t=this.acting;if(!(!(t!=null&&t.transition)||!t.reason.trim()||this.isSaving)){this.isSaving=!0;try{await this.httpClient.post(`/_action/ld-ordo/position/${t.position.id}/transition/${t.transition.action}`,{reason:t.reason.trim()},{headers:this.headers}),this.acting=null,this.createNotificationSuccess({message:this.$tc(t.mode==="hold"?"ld-ordo.panel.holdDone":"ld-ordo.panel.resumeDone")}),n(),this.$emit("changed",{action:t.mode,positionId:t.position.id}),await this.load()}catch(e){this.createNotificationError({message:r(e,this.$tc("ld-ordo.detail.errorTransition"))})}finally{this.isSaving=!1}}},async onForwarded(){const t=this.forwarding;this.forwarding=null,n(),this.$emit("changed",{action:"resume",positionId:(t==null?void 0:t.id)||null}),await this.load()},async saveNote(){const t=this.noteText.trim();if(!(!t||!this.file||this.isSavingNote)){this.isSavingNote=!0;try{await this.httpClient.post(`/_action/ld-ordo/order/${this.file.id}/note`,{text:t},{headers:this.headers}),this.noteText="",this.$emit("changed",{action:"note",positionId:null}),await this.load()}catch(e){this.createNotificationError({message:r(e,this.$tc("ld-ordo.detail.errorNote"))})}finally{this.isSavingNote=!1}}},onPathLoaded({ok:t}){t&&(this.pathReady=!0)},async onPathChanged(t){(t==null?void 0:t.action)!=="select"&&(this.$emit("changed",{action:(t==null?void 0:t.action)||"changed",positionId:(t==null?void 0:t.positionId)||null}),await this.load())},...f}};export{x as default};
