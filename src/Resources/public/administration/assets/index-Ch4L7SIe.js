import{f as k,J as p,y as S,c as _,w as x}from"./ld-ordo-DrACa258.js";import{o as $}from"./move-h1UE-2cA.js";import{f as u,l as O,a as C,t as H,O as R,s as I,b as F,g as P,c as N,p as q,d as T,e as z,m as E,h as M,i as B}from"./path-BgKciKkx.js";import{b as W}from"./toolbox-c40IBtle.js";const{Mixin:w}=Shopware,{Criteria:m}=Shopware.Data,d=new Map,D=15e3;$(()=>d.clear());const G={template:`
<div class="lo-order-path" :class="{ 'is--compact': compact }">
    <sw-skeleton v-if="!loaded" />
    <template v-else-if="entry">
        <div v-if="entry.path.offPath?.active" class="lo-order-path__off">
            <ldd-chip
                color="neutral"
                icon="regular-exclamation-triangle"
                :label="$tc('ld-ordo.path.offPath')"
                :title="offPathTitle"
            />
            <span class="ldd-muted">{{ offPathTitle }}</span>
        </div>
        <!-- 1.52/1.53: Kennzeichen der Position – Abweichung von der Bestellung, eingefrorener Kundenstand -->
        <div v-if="entry.path.deviation || entry.path.customerFreeze" class="lo-order-path__flags">
            <ldd-chip
                v-if="entry.path.deviation"
                color="c3"
                icon="regular-exclamation-triangle"
                :label="deviationLabel"
                :title="$tc('ld-ordo.deviation.flagHelp')"
            />
            <span v-if="entry.path.customerFreeze" class="lo-order-path__customer">
                <mt-icon name="regular-eye" size="12px" />
                {{ $tc('ld-ordo.move.customerSees', 0, { stage: entry.path.customerFreeze.label || '–' }) }}
                <sw-help-text :text="$tc('ld-ordo.move.customerSeesHelp')" />
            </span>
        </div>
        <!-- 1.52 (5.34.4, DESIGN.md 7.51/7.53): „von Produktion, Sepp: Material fehlt“ mit „Rückgängig“; „Zurückgeben“ steht im Werkzeugkasten -->
        <ldd-move-note v-if="entry.path.moveIn" :move-in="entry.path.moveIn" @changed="onMoved" />

        <ldd-order-path :steps="steps" @select="onSelect" />

        <!-- Fertig produziert (Vertrag 1.53.6, Sperre production_done): Ersatz nur über eine Reklamation, direkt von hier mit der Position vorausgewählt -->
        <p v-if="canReplace" class="lo-order-path__replacement ldd-muted">
            <mt-icon name="regular-info-circle" size="12px" />
            {{ $tc('ld-ordo.path.replacement.hint') }}
            <a href="#" @click.prevent="startReplacement">{{ $tc('ld-ordo.path.replacement.button') }}</a>
        </p>

        <!-- 1.53.7 (5.34.15, DESIGN.md 7.53): Werkzeugkasten mit moveButton/returnButton vom Server; ohne sie wie bisher „Verschieben“ nach Recht -->
        <ldd-station-actions
            v-if="buttons.length || showContact || move || box.moveButton"
            :actions="buttons"
            :move="move"
            :move-button="box.moveButton"
            :return-button="box.returnButton"
            :move-in="hideMove ? null : (entry.path.moveIn || null)"
            :busy="isSaving"
            @action="onAction"
            @moved="onMoved"
        >
            <!-- Kontakt (Mail/Anrufen über Outlook/Starface mit Textbausteinen, 5.16.3): ab Admin-Design 4.22 fest vor „⋯“ -->
            <template v-if="showContact" #contact>
                <lo-contact-buttons compact :order-id="orderId" :line-item-id="position?.orderLineItemId || null" />
            </template>
        </ldd-station-actions>

        <form v-if="goodsIn" class="lo-order-path__form" @submit.prevent="submitGoodsIn">
            <p class="lo-order-path__form-title">{{ $tc('ld-ordo.path.goodsIn.title') }}</p>
            <mt-select
                v-model="goodsIn.next"
                :label="$tc('ld-ordo.path.goodsIn.next')"
                :options="goodsInOptions"
                :help-text="$tc('ld-ordo.path.goodsIn.nextHelp')"
                required
            />
            <mt-select
                v-if="goodsIn.next === 'production' && processOptions.length"
                v-model="goodsIn.processes"
                :label="$tc('ld-ordo.path.goodsIn.processes')"
                :options="processOptions"
                :help-text="$tc('ld-ordo.path.goodsIn.processesHelp')"
                enable-multi-selection
                required
            />
            <mt-textarea
                v-model="goodsIn.reason"
                :label="$tc('ld-ordo.detail.reasonRequired')"
                :placeholder="$tc('ld-ordo.path.goodsIn.reasonPlaceholder')"
                :help-text="$tc('ld-ordo.path.reasonHelp')"
                required
            />
            <div class="lo-order-path__form-buttons">
                <mt-button size="small" variant="secondary" :disabled="isSaving" @click="goodsIn = null">{{ $tc('global.default.cancel') }}</mt-button>
                <mt-button size="small" variant="primary" type="submit" :disabled="isSaving || !goodsInIsReady" :is-loading="isSaving">
                    {{ $tc('ld-ordo.path.goodsIn.save') }}
                </mt-button>
            </div>
            <p v-if="!goodsInIsReady" class="ldd-muted">{{ $tc(goodsIn.next === 'production' && processOptions.length ? 'ld-ordo.path.goodsIn.missingProcesses' : 'ld-ordo.path.missing') }}</p>
        </form>

        <form v-if="form" class="lo-order-path__form" @submit.prevent="submitForm">
            <p class="lo-order-path__form-title">{{ formTitle }}</p>
            <mt-select
                v-if="form.options.length"
                v-model="form.target"
                :label="$tc('ld-ordo.path.target')"
                :options="form.options"
                :help-text="$tc(form.key === 'move' ? 'ld-ordo.path.moveHelp' : 'ld-ordo.path.backHelp')"
                required
            />
            <template v-if="form.key === 'problem'">
                <mt-select
                    v-if="workspaceOptions.length"
                    v-model="form.workspaceId"
                    :label="$tc('ld-ordo.path.problemWorkspace')"
                    :options="workspaceOptions"
                    :help-text="$tc('ld-ordo.path.problemWorkspaceHelp')"
                />
                <mt-checkbox
                    v-if="form.holdJobAvailable"
                    :checked="form.holdJob"
                    :label="$tc('ld-ordo.path.holdJob')"
                    :help-text="$tc('ld-ordo.path.holdJobHelp')"
                    @update:checked="form.holdJob = $event"
                />
            </template>
            <mt-textarea
                v-model="form.reason"
                :label="$tc(form.key === 'problem' ? 'ld-ordo.path.problemText' : 'ld-ordo.detail.reasonRequired')"
                :placeholder="$tc(form.key === 'problem' ? 'ld-ordo.path.problemPlaceholder' : 'ld-ordo.path.reasonPlaceholder')"
                :help-text="$tc(form.key === 'problem' ? 'ld-ordo.path.problemHelp' : 'ld-ordo.path.reasonHelp')"
                required
            />
            <p v-if="form.key === 'move'" class="ldd-muted">{{ $tc('ld-ordo.path.offPathWarning') }}</p>
            <div class="lo-order-path__form-buttons">
                <mt-button size="small" variant="secondary" :disabled="isSaving" @click="form = null">{{ $tc('global.default.cancel') }}</mt-button>
                <mt-button size="small" variant="primary" type="submit" :disabled="isSaving || !ready" :is-loading="isSaving">
                    {{ formTitle }}
                </mt-button>
            </div>
            <p v-if="!ready" class="ldd-muted">{{ $tc('ld-ordo.path.missing') }}</p>
        </form>

        <div v-if="!compact && canReadHistory" class="lo-order-path__history">
            <button type="button" class="lo-order-path__history-toggle" :aria-expanded="showHistory ? 'true' : 'false'" @click="toggleHistory">
                <mt-icon :name="showHistory ? 'regular-chevron-up-s' : 'regular-chevron-down-s'" size="12px" />
                {{ $tc('ld-ordo.path.history') }}
            </button>
            <ol v-if="showHistory && history.length" class="lo-order-path__history-list">
                <li v-for="item in history" :key="item.id" :class="{ 'is--off-path': item.offPath }">
                    <span class="ldd-muted">
                        {{ formatDate(item.at) }} · {{ item.actor }}
                        <template v-if="item.stationName || item.section"> · {{ item.stationName || sectionName(item.section) }}</template>
                    </span>
                    <div>{{ historyText(item) }}</div>
                    <div v-if="item.reason && item.reason !== item.message" class="ldd-muted">{{ item.reason }}</div>
                </li>
            </ol>
            <p v-else-if="showHistory" class="ldd-muted">{{ $tc('ld-ordo.panel.noLog') }}</p>
        </div>
    </template>

    <lo-assignment-modal
        v-if="rerouting"
        :position="position"
        :assignment="rerouting"
        @close="rerouting = null"
        @done="onRerouted"
    />

    <!-- „Ersatz über Reklamation“: Position und Wunsch „Neuproduktion“ vorausgewählt; danach öffnet die Reklamation („Neuproduktion anstoßen“) -->
    <lo-complaint-create-modal
        v-if="replacing"
        :ordo-order-id="ordoOrderId"
        :position-id="positionId"
        proposal="reproduction"
        @close="replacing = false"
        @created="onComplaintCreated"
    />
    <sw-modal v-if="complaintId" :title="$tc('ld-ordo.complaint.order.window')" variant="full" @modal-close="closeComplaint">
        <lo-complaint-file :complaint-id="complaintId" :show-order-link="false" />
        <template #modal-footer>
            <mt-button variant="secondary" size="small" @click="closeComplaint">{{ $tc('global.default.close') }}</mt-button>
        </template>
    </sw-modal>
</div>`,inject:["acl","repositoryFactory"],mixins:[w.getByName("notification"),w.getByName("lo-edit")],emits:["changed","loaded"],props:{ordoOrderId:{type:String,required:!0},positionId:{type:String,required:!0},position:{type:Object,required:!1,default:null},stationId:{type:String,required:!1,default:null},compact:{type:Boolean,required:!1,default:!1},positionLabel:{type:String,required:!1,default:null},orderId:{type:String,required:!1,default:null},hideMove:{type:Boolean,required:!1,default:!1}},data(){return{data:null,loaded:!1,isSaving:!1,form:null,showHistory:!1,history:[],rerouting:null,goodsIn:null,processOptions:[],replacing:!1,complaintId:null}},computed:{locale(){var t;return((t=Shopware.Store.get("session"))==null?void 0:t.currentLocale)||"de-DE"},entry(){var o,i,e,s,r;const t=(e=(i=(o=this.data)==null?void 0:o.path)==null?void 0:i.positions)==null?void 0:e[this.positionId];return t?{path:t,actions:((r=(s=this.data.actions)==null?void 0:s.positions)==null?void 0:r[this.positionId])||{canEdit:!1,actions:[]}}:null},steps(){var t;return B((t=this.entry)==null?void 0:t.path.steps,this.locale,o=>({name:"ld.ordo.station.queue",params:{stationId:o}})).map((o,i)=>{const e=this.entry.path.steps[i];return e.stationTypeKey&&e.stationTypeKey.startsWith("ordo.")?o:{...o,to:void 0}})},actions(){var t;return((t=this.entry)==null?void 0:t.actions.actions)||[]},buttons(){const t=z(M(this.actions,this.locale,{return:{label:this.$tc("ld-ordo.path.return"),icon:"regular-undo"}}),{reroute:E(this.acl)?{label:this.$tc("ld-ordo.move.switchSupplier"),icon:"regular-exchange-s"}:null});return this.canGoodsIn&&t.push({key:"goods_in",label:this.$tc("ld-ordo.path.goodsIn.button"),icon:"regular-inbox"}),this.canReplace&&t.push({key:"complaint_replacement",label:this.$tc("ld-ordo.path.replacement.button"),icon:"regular-exclamation-triangle"}),this.canFollowUp?[...t,{key:"followup",label:this.$tc("ld-ordo.path.followUp")}]:t},box(){var t,o,i,e;return this.hideMove||!this.entry?{move:null,moveButton:null,returnButton:null}:W(this.entry.actions,{positionId:this.positionId,label:this.positionLabel||((o=(t=this.position)==null?void 0:t.orderLineItem)==null?void 0:o.label)||"",workspaceId:((e=(i=this.$route)==null?void 0:i.query)==null?void 0:e.ws)||null,fallback:T(this.entry.actions,this.acl)})},move(){return this.box.move},canReplace(){return!!this.entry&&this.loCanEdit&&this.acl.can("ld_ordo.complaint")&&Shopware.Component.getComponentRegistry().has("lo-complaint-create-modal")&&q(this.position||this.entry.path,this.entry.path)},inWorkspace(){var t;return _()||String(((t=this.$route)==null?void 0:t.name)||"").startsWith("ld.ordo.workspace")},deviationLabel(){var o;const t=((o=this.entry)==null?void 0:o.path.deviation)||{};return t.open?this.$tc("ld-ordo.deviation.flagOpen",t.count||1,{count:t.count||1}):this.$tc("ld-ordo.deviation.flag",t.count||1,{count:t.count||1})},showContact(){return!!this.orderId&&Shopware.Component.getComponentRegistry().has("lo-contact-buttons")&&this.acl.can("order:read")},canFollowUp(){var t;return((t=this.entry)==null?void 0:t.actions.canEdit)&&this.acl.can("ld_ordo_position:update")},canGoodsIn(){return this.acl.can("ld_ordo.editor")&&N(this.position)},goodsInOptions(){return["production","shipping","none"].map(t=>({value:t,label:this.$tc(`ld-ordo.path.goodsIn.options.${t}`)}))},goodsInIsReady(){return P(this.goodsIn,this.processOptions.length)},canReadHistory(){return this.acl.can("ld_ordo_event:read")},offPathTitle(){var o;const t=((o=this.entry)==null?void 0:o.path.offPath)||{};return[t.userName,t.reason].filter(Boolean).join(": ")},workspaceOptions(){var t,o;return(((o=(t=u(this.actions,"problem"))==null?void 0:t.options)==null?void 0:o.workspaces)||[]).map(i=>({value:i.id,label:i.name}))},formTitle(){return this.form?this.$tc(`ldd-design.stationActions.${this.form.key}`):""},ready(){return F(this.form)},httpClient(){return Shopware.Application.getContainer("init").httpClient},headers(){return S()}},watch:{ordoOrderId(){this.load()},positionId(){this.form=null,this.goodsIn=null,this.showHistory=!1}},created(){this.load(),this.offMoved=$(()=>this.load())},beforeUnmount(){var t;(t=this.offMoved)==null||t.call(this)},methods:{async load(t=!1){const o=this.ordoOrderId,i=d.get(o);if(t||!i||Date.now()-i.at>D){const e=Promise.all([this.httpClient.get(`/_action/ld-ordo/order/${o}/path`,{headers:this.headers}).then(s=>s.data),this.httpClient.get(`/_action/ld-ordo/order/${o}/actions`,{headers:this.headers}).then(s=>s.data).catch(()=>null)]).then(([s,r])=>({path:s,actions:r}));d.set(o,{at:Date.now(),promise:e})}try{this.data=await d.get(o).promise}catch{d.delete(o),this.data=null}this.loaded=!0,this.$emit("loaded",{ok:!!this.entry})},onSelect(t){t.to||this.$emit("changed",{action:"select",positionId:this.positionId,stepKey:t.key})},onAction({key:t,reason:o,date:i}){var s,r,a;if(t==="followup"){this.submitFollowUp(i,o);return}if(t==="goods_in"){this.startGoodsIn();return}if(t==="switch_supplier"){this.startReroute();return}if(t==="complaint_replacement"){this.startReplacement();return}const e=u(this.actions,I(t));if(e){if(t==="problem"){if((s=e.options)!=null&&s.handler){this.runForeign(e,null,e.options.handler);return}const n=H(e,this.locale);this.form={key:t,options:n,target:n.length===1?n[0].value:null,reason:"",workspaceId:null,holdJob:!1,holdJobAvailable:!!((r=e.options)!=null&&r.holdJob)};return}if(e.kind==="specific"&&!R.includes(t)){this.runForeign(e,o,(a=e.options)==null?void 0:a.handler);return}this.execute(I(t),{reason:o})}},submitForm(){if(!this.ready)return;const t=this.form,o={reason:t.reason.trim(),target:t.target||void 0};t.key==="problem"&&Object.assign(o,{text:o.reason,workspaceId:t.workspaceId||void 0,holdJob:t.holdJob}),this.execute(t.key,o).then(i=>{i&&(this.form=null)})},async execute(t,o){var i,e,s,r;if(this.isSaving)return!1;this.isSaving=!0;try{return await this.httpClient.post(`/_action/ld-ordo/position/${this.positionId}/action/${t}`,o,{headers:this.headers}),this.createNotificationSuccess({message:this.$tc("ld-ordo.path.done",0,{action:this.actionName(t)})}),await this.afterChange(t),!0}catch(a){return this.createNotificationError({message:((r=(s=(e=(i=a==null?void 0:a.response)==null?void 0:i.data)==null?void 0:e.errors)==null?void 0:s[0])==null?void 0:r.detail)||this.$tc("ld-ordo.path.error")}),!1}finally{this.isSaving=!1}},onMoved(){p(),this.showHistory&&this.loadHistory(),this.$emit("changed",{action:"move",positionId:this.positionId})},async afterChange(t){p(),await this.load(!0),this.showHistory&&await this.loadHistory(),this.$emit("changed",{action:t.startsWith("specific:")?"specific":t,positionId:this.positionId})},async runForeign(t,o,i){var n,f,g,y,v,b;const e=(((n=this.entry)==null?void 0:n.path.steps)||[]).find(l=>l.key===this.entry.path.current);if(t.key==="specific:order_supplier"||i==="ordo.order_supplier"){this.openOrdoFile();return}const s=x(),r=e!=null&&e.stationTypeKey&&(s==null?void 0:s.types)instanceof Map?s.types.get(e.stationTypeKey):null,a={positionId:this.positionId,ordoOrderId:this.ordoOrderId,lineItemId:((f=this.position)==null?void 0:f.orderLineItemId)||null,stepKey:e==null?void 0:e.key,reason:o};try{const c=(r&&typeof r.actions=="function"?await r.actions({typeKey:e.stationTypeKey,config:{},id:(e.stationIds||[])[0]||null},a)||[]:[]).find(h=>h.key===t.key||h.key===i||h.handlerName===i);if(!c||typeof c.handler!="function"){this.createNotificationInfo({message:this.$tc("ld-ordo.path.foreignOnly")});return}this.isSaving=!0,await c.handler(a),await this.afterChange(t.key)}catch(l){this.createNotificationError({message:((b=(v=(y=(g=l==null?void 0:l.response)==null?void 0:g.data)==null?void 0:y.errors)==null?void 0:v[0])==null?void 0:b.detail)||this.$tc("ld-ordo.path.error")})}finally{this.isSaving=!1}},openOrdoFile(){this.$router.push({name:"ld.ordo.workspaceOrder",params:{area:"service",id:this.ordoOrderId},query:{position:this.positionId}})},async startReroute(){var t;if(!this.position){this.openOrdoFile();return}try{const{data:o}=await this.httpClient.get(`/_action/ld-ordo/order/${this.ordoOrderId}/supplier-candidates`,{headers:this.headers});this.rerouting=((t=o==null?void 0:o.positions)==null?void 0:t[this.positionId])||null,this.rerouting||this.openOrdoFile()}catch{this.openOrdoFile()}},startReplacement(){this.form=null,this.goodsIn=null,this.replacing=!0},onComplaintCreated(t){if(this.replacing=!1,p(),t!=null&&t.id&&this.inWorkspace){this.complaintId=t.id;return}this.$emit("changed",{action:"complaint",positionId:this.positionId}),t!=null&&t.id&&this.$router.push({name:"ld.ordo.complaint",params:{id:t.id}})},closeComplaint(){this.complaintId=null,this.$emit("changed",{action:"complaint",positionId:this.positionId})},async onRerouted(){this.rerouting=null,await this.afterChange("reroute")},async startGoodsIn(){var o;this.form=null;const t=((o=this.position)==null?void 0:o.goodsIn)||null;this.goodsIn={next:(t==null?void 0:t.next)||"production",processes:[...(t==null?void 0:t.processes)||[]],reason:""},await this.loadProcesses()},async loadProcesses(){if(!(this.processOptions.length||!Shopware.EntityDefinition.has("ld_opus_process")))try{const t=new m(1,100);t.addFilter(m.equals("active",!0)),t.addSorting(m.sort("position","ASC"));const o=await this.repositoryFactory.create("ld_opus_process").search(t),i=String(this.locale).startsWith("en");this.processOptions=o.map(e=>({value:e.id,label:i&&e.nameEn||e.name}))}catch{this.processOptions=[]}},async submitGoodsIn(){var o,i,e,s;if(!this.goodsInIsReady||this.isSaving)return;const t=this.goodsIn;this.isSaving=!0;try{await this.httpClient.post(`/_action/ld-ordo/position/${this.positionId}/goods-in`,{next:t.next==="none"?null:t.next,processes:t.next==="production"?t.processes:[],reason:t.reason.trim()},{headers:this.headers}),this.goodsIn=null,this.createNotificationSuccess({message:this.$tc("ld-ordo.path.goodsIn.done")}),await this.afterChange("goods_in")}catch(r){this.createNotificationError({message:((s=(e=(i=(o=r==null?void 0:r.response)==null?void 0:o.data)==null?void 0:i.errors)==null?void 0:e[0])==null?void 0:s.detail)||this.$tc("ld-ordo.path.error")})}finally{this.isSaving=!1}},async submitFollowUp(t,o){var i,e,s,r;if(!(!t||!String(o||"").trim()||this.isSaving)){this.isSaving=!0;try{await this.httpClient.post("/_action/ld-ordo/follow-up",{positionId:this.positionId,dueAt:t,text:String(o).trim()},{headers:this.headers}),this.createNotificationSuccess({message:this.$tc("ld-ordo.path.followUpDone")}),await this.afterChange("follow_up")}catch(a){this.createNotificationError({message:((r=(s=(e=(i=a==null?void 0:a.response)==null?void 0:i.data)==null?void 0:e.errors)==null?void 0:s[0])==null?void 0:r.detail)||this.$tc("ld-ordo.path.error")})}finally{this.isSaving=!1}}},async toggleHistory(){this.showHistory=!this.showHistory,this.showHistory&&await this.loadHistory()},async loadHistory(){try{const{data:t}=await this.httpClient.get(`/_action/ld-ordo/order/${this.ordoOrderId}/history`,{headers:this.headers,params:{positionId:this.positionId}});this.history=C(t==null?void 0:t.entries,15)}catch{this.history=[]}},actionName(t){const o=u(this.actions,t);return(o==null?void 0:o.kind)==="specific"?O(o.label,this.locale)||t:this.$te(`ldd-design.stationActions.${t}`)?this.$tc(`ldd-design.stationActions.${t}`):t},sectionName(t){return t?this.$tc(`ld-ordo.path.sections.${t}`):""},historyText(t){const o=`ld-ordo.path.historyTypes.${t.type}`,i=`ld-ordo.events.${t.type}`;let e;return this.$te(o)?e=this.$tc(o):this.$te(i)?e=this.$tc(i,0,{...t.payload||{},position:t.positionLabel||""}):e=this.$tc("ld-ordo.path.historyTypes.other",0,{type:t.type}),t.message&&t.message!==e?`${e}: ${t.message}`:e},formatDate(t){return t?k(t):""}}};export{G as default};
