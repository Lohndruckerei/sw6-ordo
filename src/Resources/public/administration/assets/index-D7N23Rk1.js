/* empty css                        */import{a as i,b as m}from"./service-api-DdfzE2hw.js";import{n as d,t as p}from"./ld-ordo-CFlk1Tnz.js";const f=["refund_full","refund_partial"];function a(e){return f.includes(e)}function v(e){return Object.fromEntries((e||[]).map(t=>[t.orderLineItemId,Number(t.suggested)||0]))}function l(e,t){const r=Number(t==null?void 0:t[e.orderLineItemId]);return Number.isFinite(r)?Math.min(Math.max(0,Math.round(r)),Number(e.returned)||0):Number(e.returned)||0}function b(e,t,r){return a(e)?(t||[]).filter(o=>l(o,r)>(Number(o.suggested)||0)):[]}function c(e,t){return a(e)&&(t||[]).length>0}function u(e,t,r){return b(e,t,r).length>0}function h(e,t,r,o){if(!c(e,t))return{};const n={refundQuantities:Object.fromEntries(t.map(s=>[s.orderLineItemId,l(s,r)]))};return u(e,t,r)&&o===!0&&(n.confirmDoubleSettlement=!0),n}function $(e,t,r){const o=Object.fromEntries((t||[]).map(n=>[n.orderLineItemId,n]));return(e||[]).length>0&&e.every(n=>o[n.orderLineItemId]&&l(o[n.orderLineItemId],r)===0)}const g={requested:"warn",approved:"ok",label_sent:"ok",received:"warn",decided:"warn",resolved:"ok",rejected:"off",cancelled:"off"},_={template:`
<sw-modal :title="title" variant="large" @modal-close="$emit('close')">
    <sw-skeleton v-if="!item" />
    <template v-else>
        <dl class="lo-service-page__facts">
            <dt>{{ $tc('ld-ordo-service.returns.colState') }}</dt>
            <dd><ldd-status :state="state(item.state)" :label="$tc('ld-ordo-service.returns.states.' + item.state)" /></dd>
            <dt>{{ $tc('ld-ordo-service.returns.colOrder') }}</dt>
            <dd>{{ item.orderNumber || '–' }} · {{ item.customerName || '–' }}</dd>
            <dt>{{ $tc('ld-ordo-service.returns.reason') }}</dt>
            <dd>{{ $tc('ld-ordo-service.returns.reasons.' + item.reason) }}{{ item.note ? ' – ' + item.note : '' }}</dd>
            <template v-if="item.label">
                <dt>{{ $tc('ld-ordo-service.returns.label') }}</dt>
                <dd>{{ [item.label.carrier, item.label.trackingCode].filter(Boolean).join(' ') || '–' }} · {{ $tc(item.label.manual ? 'ld-ordo-service.returns.labelManual' : 'ld-ordo-service.returns.labelAuto') }}</dd>
            </template>
            <template v-if="item.receipt">
                <dt>{{ $tc('ld-ordo-service.returns.receipt') }}</dt>
                <dd>{{ day(item.receipt.receivedAt) }} · {{ $tc('ld-ordo-service.returns.conditions.' + item.receipt.condition) }}{{ item.receipt.note ? ' – ' + item.receipt.note : '' }}</dd>
            </template>
            <template v-if="item.resolution">
                <dt>{{ $tc('ld-ordo-service.returns.resolution') }}</dt>
                <dd>{{ $tc('ld-ordo-service.returns.resolutions.' + item.resolution) }}{{ amountText }}</dd>
            </template>
            <template v-if="item.customerNote">
                <dt>{{ $tc('ld-ordo-service.returns.customerNote') }}</dt>
                <dd>{{ item.customerNote }}</dd>
            </template>
            <template v-if="item.settlement">
                <dt>{{ $tc('ld-ordo-service.returns.settlement') }}</dt>
                <dd>{{ item.settlement.documentNumber || '–' }} · {{ currency(item.settlement.amountGross) }} · {{ item.settlement.refundState }}</dd>
            </template>
        </dl>
        <mt-banner v-if="item.customHint" variant="attention">{{ item.customHint }}</mt-banner>
        <ul class="lo-service-page__history">
            <li v-for="p in item.positions" :key="p.orderLineItemId">{{ p.positionNumber ? p.positionNumber + ' · ' : '' }}{{ p.label }} × {{ p.quantity }}</li>
        </ul>

        <div v-if="action" class="lo-service-page__form lo-return-detail__action">
            <h4>{{ $tc('ld-ordo-service.returns.actions.' + action) }}</h4>
            <template v-if="action === 'approve'">
                <mt-select v-model="form.label" required :label="$tc('ld-ordo-service.returns.labelMode')" :help-text="$tc('ld-ordo-service.returns.labelModeHelp')" :options="labelOptions" />
            </template>
            <template v-if="action === 'upload'">
                <input type="file" accept="application/pdf,image/png" :aria-label="$tc('ld-ordo-service.returns.file')" @change="onFile">
                <mt-text-field v-model="form.carrier" :label="$tc('ld-ordo-service.returns.carrier')" :help-text="$tc('ld-ordo-service.returns.carrierHelp')" />
                <mt-text-field v-model="form.trackingCode" :label="$tc('ld-ordo-service.returns.tracking')" :help-text="$tc('ld-ordo-service.returns.trackingHelp')" />
            </template>
            <template v-if="action === 'received'">
                <mt-select v-model="form.condition" required :label="$tc('ld-ordo-service.returns.condition')" :help-text="$tc('ld-ordo-service.returns.conditionHelp')" :options="conditionOptions" />
            </template>
            <template v-if="action === 'decide'">
                <mt-select v-model="form.resolution" required :label="$tc('ld-ordo-service.returns.resolution')" :help-text="$tc('ld-ordo-service.returns.resolutionHelp')" :options="resolutionOptions" />
                <div v-if="form.resolution === 'refund_partial'" class="lo-service-page__row">
                    <mt-number-field v-model="form.amountNet" :label="$tc('ld-ordo-service.returns.amountNet')" :help-text="$tc('ld-ordo-service.returns.amountNetHelp')" :min="0" :digits="2" number-type="float" />
                    <mt-number-field v-model="form.percent" :label="$tc('ld-ordo-service.returns.percent')" :help-text="$tc('ld-ordo-service.returns.percentHelp')" :min="0" :max="99" number-type="float" />
                </div>
                <mt-textarea
                    v-if="form.resolution === 'none'"
                    v-model="form.customerNote"
                    :label="$tc('ld-ordo-service.returns.customerNote')"
                    :help-text="$tc('ld-ordo-service.returns.customerNoteHelp')"
                    :max-length="1000"
                />
                <template v-if="doubleWarning">
                    <mt-banner variant="attention" :title="$tc('ld-ordo-service.returns.double.title')">
                        {{ $tc('ld-ordo-service.returns.double.text') }}
                        <ul>
                            <li v-for="c in item.replacementConflicts" :key="c.orderLineItemId">
                                {{ c.positionNumber ? c.positionNumber + ' · ' : '' }}{{ c.label }}: {{ $tc('ld-ordo-service.returns.double.line', 0, { replaced: c.replaced, returned: c.returned, sources: c.sources.join(', ') }) }}
                            </li>
                        </ul>
                    </mt-banner>
                    <div class="lo-service-page__row">
                        <mt-number-field
                            v-for="c in item.replacementConflicts"
                            :key="c.orderLineItemId"
                            v-model="form.quantities[c.orderLineItemId]"
                            :label="$tc('ld-ordo-service.returns.double.quantity', 0, { label: c.label })"
                            :help-text="$tc('ld-ordo-service.returns.double.quantityHelp', 0, { suggested: c.suggested })"
                            :min="0"
                            :max="c.returned"
                            number-type="int"
                        />
                    </div>
                    <mt-banner v-if="doubleNothingLeft" variant="info">{{ $tc('ld-ordo-service.returns.double.nothingLeft') }}</mt-banner>
                    <mt-checkbox
                        v-if="doubleConfirm"
                        v-model:checked="form.confirmDouble"
                        :label="$tc('ld-ordo-service.returns.double.confirm')"
                        :help-text="$tc('ld-ordo-service.returns.double.confirmHelp')"
                    />
                </template>
            </template>
            <mt-textarea
                v-model="form.note"
                :required="noteRequired"
                :label="$tc(noteRequired ? 'ld-ordo-service.returns.reasonText' : 'ld-ordo-service.returns.note')"
                :help-text="$tc('ld-ordo-service.returns.noteHelp')"
            />
            <div class="lo-order-panel__actions">
                <mt-button size="small" variant="secondary" :disabled="saving" @click="action = null">{{ $tc('global.default.cancel') }}</mt-button>
                <mt-button size="small" :variant="['rejected', 'cancelled'].includes(action) ? 'critical' : 'primary'" :disabled="!formValid || saving" :is-loading="saving" @click="submit">
                    {{ $tc('ld-ordo-service.returns.actions.' + action) }}
                </mt-button>
            </div>
        </div>

        <h4>{{ $tc('ld-ordo-service.inquiries.history') }}</h4>
        <ul class="lo-service-page__history">
            <li v-for="(entry, index) in item.history" :key="index"><span class="ldd-muted">{{ day(entry.at) }}{{ entry.by ? ' · ' + entry.by : '' }}</span> {{ entry.message }}</li>
        </ul>
    </template>
    <template #modal-footer>
        <template v-if="item && !action">
            <lo-contact-buttons v-if="hasContactButtons" context="return" :context-id="item.id" />
            <mt-button v-for="a in actions" :key="a" size="small" :variant="['rejected', 'cancelled'].includes(a) ? 'secondary' : 'primary'" :disabled="!allowed(a)" @click="start(a)">
                {{ $tc('ld-ordo-service.returns.actions.' + a) }}
            </mt-button>
        </template>
        <mt-button size="small" variant="secondary" @click="$emit('close')">{{ $tc('global.default.close') }}</mt-button>
    </template>
</sw-modal>`,inject:["acl"],mixins:[Shopware.Mixin.getByName("notification")],emits:["close","changed"],props:{returnId:{type:String,required:!0}},data(){return{item:null,action:null,form:{},file:null,saving:!1}},computed:{title(){return this.item?`${this.$tc("ld-ordo-service.returns.one")} ${this.item.number}`:this.$tc("ld-ordo-service.returns.one")},hasContactButtons(){return Shopware.Component.getComponentRegistry().has("lo-contact-buttons")},actions(){var e;return{requested:["approve","rejected","cancelled"],approved:["upload","received","cancelled"],label_sent:["received","cancelled"],received:["decide"],decided:["settle","resolved"]}[(e=this.item)==null?void 0:e.state]||[]},labelOptions(){return["auto","manual","none"].map(e=>({value:e,label:this.$tc(`ld-ordo-service.returns.labelModes.${e}`)}))},conditionOptions(){return["ok","damaged","incomplete"].map(e=>({value:e,label:this.$tc(`ld-ordo-service.returns.conditions.${e}`)}))},resolutionOptions(){return["refund_full","refund_partial","replacement","none"].map(e=>({value:e,label:this.$tc(`ld-ordo-service.returns.resolutions.${e}`)}))},noteRequired(){return["rejected","cancelled","decide","resolved"].includes(this.action)},formValid(){const e=this.form,t=(e.note||"").trim();switch(this.action){case"approve":return!!e.label;case"upload":return!!this.file;case"received":return!!e.condition;case"decide":return!!e.resolution&&!!t&&(e.resolution!=="refund_partial"||Number(e.amountNet)>0!=Number(e.percent)>0)&&!this.doubleNothingLeft&&(!this.doubleConfirm||e.confirmDouble===!0)&&(e.resolution!=="none"||(e.customerNote||"").trim().length<=1e3);default:return!this.noteRequired||!!t}},doubleWarning(){var e;return this.action==="decide"&&c(this.form.resolution,(e=this.item)==null?void 0:e.replacementConflicts)},doubleConfirm(){return this.doubleWarning&&u(this.form.resolution,this.item.replacementConflicts,this.form.quantities)},doubleNothingLeft(){return this.doubleWarning&&$(this.item.positions,this.item.replacementConflicts,this.form.quantities)},amountText(){var t;const e=(t=this.item)==null?void 0:t.amount;return e?e.percent?` (${e.percent} %)`:` (${this.currency(e.net)} ${this.$tc("ld-ordo.charges.net")})`:""}},created(){this.load()},methods:{day(e){return m(e)},currency(e){return e==null?"–":p(Number(e))},state(e){return g[e]||"off"},allowed(e){return e==="settle"?this.item.pecunia&&this.acl.can("ld_ordo.complaint_decide"):e==="decide"?this.acl.can("ld_ordo.complaint_decide"):this.acl.can("ld_ordo.complaint")},async load(){try{this.item=await i.returnDetail(this.returnId)}catch(e){this.createNotificationError({message:d(e,this.$tc("ld-ordo-service.returns.loadError"))}),this.$emit("close")}},start(e){if(e==="settle"){this.run(()=>i.returnAction(this.item.id,"settle"));return}this.action=e,this.file=null,this.form={label:this.item.vectura?"auto":"manual",condition:"ok",resolution:null,amountNet:null,percent:null,note:"",customerNote:"",carrier:"",trackingCode:"",quantities:v(this.item.replacementConflicts),confirmDouble:!1}},onFile(e){var t;this.file=((t=e.target.files)==null?void 0:t[0])||null},submit(){const e=this.form,t=this.item.id,r={approve:()=>i.returnAction(t,"approve",{label:e.label,note:e.note||null}),upload:()=>{const o=new FormData;return o.append("file",this.file),o.append("carrier",e.carrier||""),o.append("trackingCode",e.trackingCode||""),i.returnLabelUpload(t,o)},received:()=>i.returnAction(t,"received",{condition:e.condition,note:e.note||null}),decide:()=>i.returnAction(t,"decide",{resolution:e.resolution,amountNet:e.amountNet||null,percent:e.percent||null,note:e.note,customerNote:e.resolution==="none"&&(e.customerNote||"").trim()||null,...h(e.resolution,this.item.replacementConflicts,e.quantities,e.confirmDouble)}),rejected:()=>i.returnAction(t,"state",{state:"rejected",reason:e.note}),cancelled:()=>i.returnAction(t,"state",{state:"cancelled",reason:e.note}),resolved:()=>i.returnAction(t,"state",{state:"resolved",reason:e.note})};this.run(r[this.action])},async run(e){this.saving=!0;try{this.item=await e(),this.action=null,this.$emit("changed")}catch(t){this.createNotificationError({message:d(t,this.$tc("ld-ordo-service.returns.saveError"))})}finally{this.saving=!1}}}};export{g as RETURN_STATES,_ as default};
