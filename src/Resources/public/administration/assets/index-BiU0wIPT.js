import{r as I,D as w,w as $}from"./ld-ordo-i2NF4oxR.js";const k=["back","move","problem"],S=["specific:stock_ok","specific:stock_missing"];function d(t,o="de-DE"){return t?typeof t=="string"?t:t[o]||t["de-DE"]||t["en-GB"]||Object.values(t)[0]||"":""}function _(t,o="de-DE",s=null){return(t||[]).map(e=>{const i=(e.stationIds||[])[0]||null,r=i&&typeof s=="function"?s(i):null,a=[e.hint,e.by,e.at?String(e.at).slice(0,10):null].filter(Boolean).join(" · ");return{key:e.key,label:d(e.label,o),state:e.state||"planned",hint:a||null,...r?{to:r}:{}}})}function x(t,o="de-DE",s={}){return(t||[]).map(e=>{const i={key:e.key,reason:!k.includes(e.key)&&!!e.reasonRequired};return s[e.key]?Object.assign(i,{variant:"secondary"},s[e.key]):e.kind==="specific"&&(i.label=d(e.label,o)||e.key,i.icon=e.icon||"regular-checkmark",i.variant=e.primary?"primary":"secondary"),i})}function p(t,o){return(t||[]).find(s=>s.key===o)||null}function O(t,o="de-DE"){return((t==null?void 0:t.targets)||[]).map(s=>({value:s.key,label:d(s.label,o)}))}function H(t){return!t||!String(t.reason||"").trim()?!1:!["back","move"].includes(t.key)||!!t.target}function U(t,o=10){return[...t||[]].sort((s,e)=>String(e.at||"").localeCompare(String(s.at||""))).slice(0,o)}function C(t){var o,s;return!t||t.target!=="supplier"||(o=t.goodsIn)!=null&&o.receivedAt?!1:!["shipped","delivered","cancelled"].includes(((s=t.stateMachineState)==null?void 0:s.technicalName)||t.state)}function F(t,o=0){return!t||!String(t.reason||"").trim()||!["production","shipping","none"].includes(t.next)?!1:t.next!=="production"||o===0||(t.processes||[]).length>0}const{Mixin:A}=Shopware,{Criteria:u}=Shopware.Data,l=new Map,T=15e3,q={template:`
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
        <ldd-order-path :steps="steps" @select="onSelect" />

        <ldd-station-actions v-if="buttons.length || canGoodsIn" :actions="buttons" :busy="isSaving" @action="onAction">
            <mt-button v-if="canFollowUp" size="small" variant="secondary" @click="startFollowUp">
                <mt-icon name="regular-calendar" size="12px" />
                {{ $tc('ld-ordo.path.followUp') }}
            </mt-button>
            <mt-button v-if="canGoodsIn" size="small" variant="secondary" @click="startGoodsIn">
                <mt-icon name="regular-inbox" size="12px" />
                {{ $tc('ld-ordo.path.goodsIn.button') }}
            </mt-button>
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

        <form v-if="followUp" class="lo-order-path__form" @submit.prevent="submitFollowUp">
            <p class="lo-order-path__form-title">{{ $tc('ld-ordo.path.followUp') }}</p>
            <mt-datepicker
                v-model="followUp.dueAt"
                date-type="date"
                :format="dateInputFormat"
                :label="$tc('ld-ordo.path.followUpDue')"
                :help-text="$tc('ld-ordo.path.followUpDueHelp')"
                required
            />
            <mt-textarea
                v-model="followUp.text"
                :label="$tc('ld-ordo.path.followUpText')"
                :placeholder="$tc('ld-ordo.path.followUpPlaceholder')"
                required
            />
            <div class="lo-order-path__form-buttons">
                <mt-button size="small" variant="secondary" :disabled="isSaving" @click="followUp = null">{{ $tc('global.default.cancel') }}</mt-button>
                <mt-button
                    size="small"
                    variant="primary"
                    type="submit"
                    :disabled="isSaving || !followUp.dueAt || !followUp.text.trim()"
                    :is-loading="isSaving"
                >
                    {{ $tc('ld-ordo.path.followUpSave') }}
                </mt-button>
            </div>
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
</div>`,inject:["acl","repositoryFactory"],mixins:[A.getByName("notification")],emits:["changed","loaded"],props:{ordoOrderId:{type:String,required:!0},positionId:{type:String,required:!0},position:{type:Object,required:!1,default:null},stationId:{type:String,required:!1,default:null},compact:{type:Boolean,required:!1,default:!1}},data(){return{data:null,loaded:!1,isSaving:!1,form:null,followUp:null,showHistory:!1,history:[],rerouting:null,goodsIn:null,processOptions:[]}},computed:{dateInputFormat(){return w},locale(){var t;return((t=Shopware.Store.get("session"))==null?void 0:t.currentLocale)||"de-DE"},entry(){var o,s,e,i,r;const t=(e=(s=(o=this.data)==null?void 0:o.path)==null?void 0:s.positions)==null?void 0:e[this.positionId];return t?{path:t,actions:((r=(i=this.data.actions)==null?void 0:i.positions)==null?void 0:r[this.positionId])||{canEdit:!1,actions:[]}}:null},steps(){var t;return _((t=this.entry)==null?void 0:t.path.steps,this.locale,o=>({name:"ld.ordo.station.queue",params:{stationId:o}})).map((o,s)=>{const e=this.entry.path.steps[s];return e.stationTypeKey&&e.stationTypeKey.startsWith("ordo.")?o:{...o,to:void 0}})},actions(){var t;return((t=this.entry)==null?void 0:t.actions.actions)||[]},buttons(){return x(this.actions,this.locale,{return:{label:this.$tc("ld-ordo.path.return"),icon:"regular-undo"}})},canFollowUp(){var t;return((t=this.entry)==null?void 0:t.actions.canEdit)&&this.acl.can("ld_ordo_position:update")},canGoodsIn(){return this.acl.can("ld_ordo.editor")&&C(this.position)},goodsInOptions(){return["production","shipping","none"].map(t=>({value:t,label:this.$tc(`ld-ordo.path.goodsIn.options.${t}`)}))},goodsInIsReady(){return F(this.goodsIn,this.processOptions.length)},canReadHistory(){return this.acl.can("ld_ordo_event:read")},offPathTitle(){var o;const t=((o=this.entry)==null?void 0:o.path.offPath)||{};return[t.userName,t.reason].filter(Boolean).join(": ")},workspaceOptions(){var t,o;return(((o=(t=p(this.actions,"problem"))==null?void 0:t.options)==null?void 0:o.workspaces)||[]).map(s=>({value:s.id,label:s.name}))},formTitle(){return this.form?this.$tc(`ldd-design.stationActions.${this.form.key}`):""},ready(){return H(this.form)},httpClient(){return Shopware.Application.getContainer("init").httpClient},headers(){return{Authorization:`Bearer ${Shopware.Service("loginService").getToken()}`}}},watch:{ordoOrderId(){this.load()},positionId(){this.form=null,this.followUp=null,this.goodsIn=null,this.showHistory=!1}},created(){this.load()},methods:{async load(t=!1){const o=this.ordoOrderId,s=l.get(o);if(t||!s||Date.now()-s.at>T){const e=Promise.all([this.httpClient.get(`/_action/ld-ordo/order/${o}/path`,{headers:this.headers}).then(i=>i.data),this.httpClient.get(`/_action/ld-ordo/order/${o}/actions`,{headers:this.headers}).then(i=>i.data).catch(()=>null)]).then(([i,r])=>({path:i,actions:r}));l.set(o,{at:Date.now(),promise:e})}try{this.data=await l.get(o).promise}catch{l.delete(o),this.data=null}this.loaded=!0,this.$emit("loaded",{ok:!!this.entry})},onSelect(t){t.to||this.$emit("changed",{action:"select",positionId:this.positionId,stepKey:t.key})},onAction({key:t,reason:o}){var e,i,r;const s=p(this.actions,t);if(s){if(t==="reroute"){this.startReroute();return}if(["back","move","problem"].includes(t)){if(t==="problem"&&((e=s.options)!=null&&e.handler)){this.runForeign(s,null,s.options.handler);return}const a=O(s,this.locale);this.followUp=null,this.form={key:t,options:a,target:a.length===1?a[0].value:null,reason:"",workspaceId:null,holdJob:!1,holdJobAvailable:!!((i=s.options)!=null&&i.holdJob)};return}if(s.kind==="specific"&&!S.includes(t)){this.runForeign(s,o,(r=s.options)==null?void 0:r.handler);return}this.execute(t,{reason:o})}},submitForm(){if(!this.ready)return;const t=this.form,o={reason:t.reason.trim(),target:t.target||void 0};t.key==="problem"&&Object.assign(o,{text:o.reason,workspaceId:t.workspaceId||void 0,holdJob:t.holdJob}),this.execute(t.key,o).then(s=>{s&&(this.form=null)})},async execute(t,o){var s,e,i,r;if(this.isSaving)return!1;this.isSaving=!0;try{return await this.httpClient.post(`/_action/ld-ordo/position/${this.positionId}/action/${t}`,o,{headers:this.headers}),this.createNotificationSuccess({message:this.$tc("ld-ordo.path.done",0,{action:this.actionName(t)})}),await this.afterChange(t),!0}catch(a){return this.createNotificationError({message:((r=(i=(e=(s=a==null?void 0:a.response)==null?void 0:s.data)==null?void 0:e.errors)==null?void 0:i[0])==null?void 0:r.detail)||this.$tc("ld-ordo.path.error")}),!1}finally{this.isSaving=!1}},async afterChange(t){I(),await this.load(!0),this.showHistory&&await this.loadHistory(),this.$emit("changed",{action:t.startsWith("specific:")?"specific":t,positionId:this.positionId})},async runForeign(t,o,s){var f,m,g,y,v,b;const e=(((f=this.entry)==null?void 0:f.path.steps)||[]).find(n=>n.key===this.entry.path.current);if(t.key==="specific:order_supplier"||s==="ordo.order_supplier"){this.openOrdoFile();return}const i=$(),r=e!=null&&e.stationTypeKey&&(i==null?void 0:i.types)instanceof Map?i.types.get(e.stationTypeKey):null,a={positionId:this.positionId,ordoOrderId:this.ordoOrderId,lineItemId:((m=this.position)==null?void 0:m.orderLineItemId)||null,stepKey:e==null?void 0:e.key,reason:o};try{const c=(r&&typeof r.actions=="function"?await r.actions({typeKey:e.stationTypeKey,config:{},id:(e.stationIds||[])[0]||null},a)||[]:[]).find(h=>h.key===t.key||h.key===s||h.handlerName===s);if(!c||typeof c.handler!="function"){this.createNotificationInfo({message:this.$tc("ld-ordo.path.foreignOnly")});return}this.isSaving=!0,await c.handler(a),await this.afterChange(t.key)}catch(n){this.createNotificationError({message:((b=(v=(y=(g=n==null?void 0:n.response)==null?void 0:g.data)==null?void 0:y.errors)==null?void 0:v[0])==null?void 0:b.detail)||this.$tc("ld-ordo.path.error")})}finally{this.isSaving=!1}},openOrdoFile(){this.$router.push({name:"ld.ordo.workspaceOrder",params:{area:"service",id:this.ordoOrderId},query:{position:this.positionId}})},async startReroute(){var t;if(!this.position){this.openOrdoFile();return}try{const{data:o}=await this.httpClient.get(`/_action/ld-ordo/order/${this.ordoOrderId}/supplier-candidates`,{headers:this.headers});this.rerouting=((t=o==null?void 0:o.positions)==null?void 0:t[this.positionId])||null,this.rerouting||this.openOrdoFile()}catch{this.openOrdoFile()}},async onRerouted(){this.rerouting=null,await this.afterChange("reroute")},async startGoodsIn(){var o;this.form=null,this.followUp=null;const t=((o=this.position)==null?void 0:o.goodsIn)||null;this.goodsIn={next:(t==null?void 0:t.next)||"production",processes:[...(t==null?void 0:t.processes)||[]],reason:""},await this.loadProcesses()},async loadProcesses(){if(!(this.processOptions.length||!Shopware.EntityDefinition.has("ld_opus_process")))try{const t=new u(1,100);t.addFilter(u.equals("active",!0)),t.addSorting(u.sort("position","ASC"));const o=await this.repositoryFactory.create("ld_opus_process").search(t),s=String(this.locale).startsWith("en");this.processOptions=o.map(e=>({value:e.id,label:s&&e.nameEn||e.name}))}catch{this.processOptions=[]}},async submitGoodsIn(){var o,s,e,i;if(!this.goodsInIsReady||this.isSaving)return;const t=this.goodsIn;this.isSaving=!0;try{await this.httpClient.post(`/_action/ld-ordo/position/${this.positionId}/goods-in`,{next:t.next==="none"?null:t.next,processes:t.next==="production"?t.processes:[],reason:t.reason.trim()},{headers:this.headers}),this.goodsIn=null,this.createNotificationSuccess({message:this.$tc("ld-ordo.path.goodsIn.done")}),await this.afterChange("goods_in")}catch(r){this.createNotificationError({message:((i=(e=(s=(o=r==null?void 0:r.response)==null?void 0:o.data)==null?void 0:s.errors)==null?void 0:e[0])==null?void 0:i.detail)||this.$tc("ld-ordo.path.error")})}finally{this.isSaving=!1}},startFollowUp(){this.goodsIn=null,this.form=null,this.followUp={dueAt:null,text:""}},async submitFollowUp(){var o,s,e,i;const t=this.followUp;if(!(!(t!=null&&t.dueAt)||!t.text.trim()||this.isSaving)){this.isSaving=!0;try{await this.httpClient.post("/_action/ld-ordo/follow-up",{positionId:this.positionId,dueAt:t.dueAt,text:t.text.trim()},{headers:this.headers}),this.followUp=null,this.createNotificationSuccess({message:this.$tc("ld-ordo.path.followUpDone")}),await this.afterChange("follow_up")}catch(r){this.createNotificationError({message:((i=(e=(s=(o=r==null?void 0:r.response)==null?void 0:o.data)==null?void 0:s.errors)==null?void 0:e[0])==null?void 0:i.detail)||this.$tc("ld-ordo.path.error")})}finally{this.isSaving=!1}}},async toggleHistory(){this.showHistory=!this.showHistory,this.showHistory&&await this.loadHistory()},async loadHistory(){try{const{data:t}=await this.httpClient.get(`/_action/ld-ordo/order/${this.ordoOrderId}/history`,{headers:this.headers,params:{positionId:this.positionId}});this.history=U(t==null?void 0:t.entries,15)}catch{this.history=[]}},actionName(t){const o=p(this.actions,t);return(o==null?void 0:o.kind)==="specific"?d(o.label,this.locale)||t:this.$te(`ldd-design.stationActions.${t}`)?this.$tc(`ldd-design.stationActions.${t}`):t},sectionName(t){return t?this.$tc(`ld-ordo.path.sections.${t}`):""},historyText(t){const o=`ld-ordo.path.historyTypes.${t.type}`,s=`ld-ordo.events.${t.type}`;let e;return this.$te(o)?e=this.$tc(o):this.$te(s)?e=this.$tc(s,0,{...t.payload||{},position:t.positionLabel||""}):e=this.$tc("ld-ordo.path.historyTypes.other",0,{type:t.type}),t.message&&t.message!==e?`${e}: ${t.message}`:e},formatDate(t){return t?Shopware.Utils.format.date(t,{day:"2-digit",month:"2-digit",year:"numeric",hour:"2-digit",minute:"2-digit"}):""}}};export{q as default};
