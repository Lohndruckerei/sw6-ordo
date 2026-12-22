import{f as a,g as p,I as o,v as c}from"./ld-ordo-BPqMzZDr.js";const u="SANDBOX",m="TEST-";function h(e){var t;return((t=e==null?void 0:e.payload)==null?void 0:t.supplierNumber)===u}function y(e){return[...new Set(String(e||"").split(/[\s,;]+/).map(t=>t.trim()).filter(Boolean))]}function f(e,t){return h(e)?y(t).filter(i=>!i.startsWith(m)):[]}function v(e){if(e!=null&&e.supplierReference)return String(e.supplierReference);const t=((e==null?void 0:e.replies)||[]).find(i=>(i==null?void 0:i.reference)||(i==null?void 0:i.supplierReference));return t?String(t.reference||t.supplierReference):""}function b(e){return e?e.kind==="problem"?String(e.errorText||"").trim()!=="":e.kind==="delivery_date"?!!e.deliveryDate:e.kind==="shipment"?String(e.carrier||"").trim()!=="":!0:!1}const{Mixin:n}=Shopware,$={template:`
<mt-card :title="$tc('ld-ordo.supplierOrders.title')" position-identifier="lo-supplier-orders" class="lo-supplier-orders">
    <sw-skeleton v-if="!plan" />
    <template v-else>
        <mt-banner v-if="!plan.available" variant="attention">{{ $tc('ld-ordo.supplierOrders.unavailable') }}</mt-banner>
        <mt-banner v-else-if="plan.autoSend" variant="info">{{ $tc('ld-ordo.supplierOrders.autoSendOn') }}</mt-banner>

        <div v-for="group in plan.groups" :key="group.supplierId" class="lo-supplier-orders__group">
            <div class="lo-supplier-orders__head">
                <div>
                    <strong>{{ group.supplierName || group.supplierId }}</strong>
                    <span class="ldd-muted"> · {{ $tc('ld-ordo.supplierOrders.released', { released: group.released, total: group.positions.length }) }}</span>
                </div>
                <div v-if="canSend && plan.available" class="lo-supplier-orders__buttons">
                    <mt-button variant="secondary" :disabled="isBusy" @click="preview(group)">{{ $tc('ld-ordo.supplierOrders.preview') }}</mt-button>
                    <mt-button
                        v-if="!group.complete && group.released > 0"
                        variant="secondary"
                        :disabled="isBusy"
                        @click="confirm(group, true)"
                    >
                        {{ $tc('ld-ordo.supplierOrders.sendPartial') }}
                    </mt-button>
                    <mt-button
                        variant="primary"
                        :disabled="isBusy || !group.complete"
                        :title="group.complete ? '' : $tc('ld-ordo.supplierOrders.notComplete')"
                        @click="confirm(group, false)"
                    >
                        {{ $tc('ld-ordo.supplierOrders.send') }}
                    </mt-button>
                </div>
            </div>
            <ul class="lo-supplier-orders__positions">
                <li v-for="position in group.positions" :key="position.positionId">
                    <ldd-status :state="position.released ? 'ok' : 'warn'" :label="stateName(position.state)" />
                    {{ position.quantity }} × {{ position.label }}
                </li>
            </ul>
        </div>
        <div v-if="plan.internal && plan.internal.length" class="lo-supplier-orders__group lo-supplier-orders__internal">
            <div class="lo-supplier-orders__head">
                <div>
                    <strong>{{ $tc('ld-ordo.supplierOrders.internalTitle') }}</strong>
                    <span class="ldd-muted"> · {{ $tc('ld-ordo.supplierOrders.internalHint') }}</span>
                </div>
            </div>
            <ul class="lo-supplier-orders__positions">
                <li v-for="position in plan.internal" :key="position.positionId">
                    <ldd-status :state="position.released ? 'ok' : 'warn'" :label="stateName(position.state)" />
                    {{ position.quantity }} × {{ position.label }}
                </li>
            </ul>
        </div>
        <p v-if="!plan.groups.length && !(plan.internal && plan.internal.length)" class="ldd-muted">{{ $tc('ld-ordo.supplierOrders.nothingOpen') }}</p>

        <table v-if="plan.orders.length" class="lo-order-detail__positions lo-supplier-orders__sent">
            <thead>
                <tr>
                    <th>{{ $tc('ld-ordo.supplierOrders.columnNumber') }}</th>
                    <th>{{ $tc('ld-ordo.supplierOrders.columnStatus') }}</th>
                    <th>{{ $tc('ld-ordo.supplierOrders.columnInterface') }}</th>
                    <th>{{ $tc('ld-ordo.supplierOrders.columnDelivery') }}</th>
                    <th>{{ $tc('ld-ordo.supplierOrders.columnWhen') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="order in plan.orders" :key="order.id">
                    <td>
                        <strong>{{ order.number }}</strong>
                        <div class="ldd-muted">{{ order.supplierName }} · {{ $tc('ld-ordo.supplierOrders.positions', order.positions, { count: order.positions }) }}<template v-if="order.partial"> · {{ $tc('ld-ordo.supplierOrders.partial') }}</template><template v-if="order.cancelledPositions && order.status !== 'cancelled'"> · {{ $tc('ld-ordo.supplierOrders.cancelledPositions', order.cancelledPositions, { count: order.cancelledPositions }) }}</template></div>
                    </td>
                    <td>
                        <ldd-status :state="['sent', 'confirmed'].includes(order.status) ? 'ok' : 'err'" :label="$tc('ld-ordo.supplierOrders.status.' + order.status)" />
                        <div class="ldd-muted">{{ order.resultMessage }}</div>
                        <div v-if="order.supplierReference" class="ldd-muted">{{ $tc('ld-ordo.supplierOrders.reference', 0, { reference: order.supplierReference }) }}</div>
                        <div v-for="(reply, index) in (order.replies || []).filter((r) => r.type !== 'confirmation')" :key="index" class="ldd-muted">
                            {{ reply.type === 'shipment'
                                ? $tc('ld-ordo.supplierOrders.tracking', 0, { text: [reply.carrier, (reply.trackingCodes || []).join(', ')].filter(Boolean).join(': ') || '–' })
                                : $tc('ld-ordo.supplierOrders.rejected', 0, { text: reply.errorText || reply.errorCode || '–' }) }}
                        </div>
                    </td>
                    <td>
                        {{ order.interfaceName || '–' }}
                        <div v-if="canReply(order)">
                            <mt-button size="small" variant="secondary" @click="openReply(order)">{{ $tc('ld-ordo.supplierOrders.reply.open') }}</mt-button>
                        </div>
                    </td>
                    <td>
                        {{ formatDate(order.deliveryDate) }}
                        <div v-if="order.confirmedDeliveryDate" class="ldd-muted">{{ $tc('ld-ordo.supplierOrders.confirmedDelivery', 0, { date: formatDate(order.confirmedDeliveryDate) }) }}</div>
                    </td>
                    <td>{{ formatDateTime(order.sentAt || order.createdAt) }}<div class="ldd-muted">{{ order.userName || $tc('ld-ordo.detail.automatic') }}</div></td>
                </tr>
            </tbody>
        </table>
    </template>

    <sw-modal v-if="pending" :title="pending.mode === 'preview' ? $tc('ld-ordo.supplierOrders.preview') : $tc('ld-ordo.supplierOrders.send')" @modal-close="pending = null">
        <sw-skeleton v-if="!pending.preview" />
        <template v-else>
            <p v-if="pending.mode === 'send'">{{ $tc(pending.partial ? 'ld-ordo.supplierOrders.confirmPartial' : 'ld-ordo.supplierOrders.confirm', { supplier: pending.group.supplierName }) }}</p>
            <dl class="lo-order-detail__facts">
                <dt>{{ $tc('ld-ordo.supplierOrders.columnNumber') }}</dt><dd>{{ pending.preview.number }}</dd>
                <dt>{{ $tc('ld-ordo.supplierOrders.columnInterface') }}</dt><dd>{{ pending.preview.interfaceName || $tc('ld-ordo.supplierOrders.noInterface') }}</dd>
                <dt>{{ $tc('ld-ordo.supplierOrders.columnDelivery') }}</dt><dd>{{ formatDate(pending.preview.data?.deliveryDate) }}</dd>
                <dt>{{ $tc('ld-ordo.supplierOrders.address') }}</dt><dd>{{ address(pending.preview.data?.shippingAddress) }}</dd>
            </dl>
            <table class="lo-order-detail__positions">
                <thead><tr>
                    <th>{{ $tc('ld-ordo.detail.columnPosition') }}</th>
                    <th>{{ $tc('ld-ordo.supplierOrders.supplierNumber') }}</th>
                    <th class="lo-num">{{ $tc('ld-ordo.detail.columnQuantity') }}</th>
                </tr></thead>
                <tbody>
                    <tr v-for="item in pending.preview.data?.items || []" :key="item.orderLineItemId">
                        <td>{{ item.label }}<div v-for="option in item.options || []" :key="option" class="ldd-muted">{{ option }}</div></td>
                        <td>{{ item.supplierProductNumber || '–' }}</td>
                        <td class="lo-num">{{ item.quantity }}</td>
                    </tr>
                </tbody>
            </table>
        </template>
        <template #modal-footer>
            <mt-button variant="secondary" size="small" @click="pending = null">{{ $tc(pending.mode === 'send' ? 'global.default.cancel' : 'global.default.close') }}</mt-button>
            <mt-button v-if="pending.mode === 'send'" variant="primary" size="small" :disabled="isBusy || !pending.preview" @click="send">
                {{ $tc('ld-ordo.supplierOrders.sendNow') }}
            </mt-button>
        </template>
    </sw-modal>
    <!-- Testtag B18 (Vertrag 1.38, 5.22): Antwort eines Lieferanten von Hand erfassen -->
    <sw-modal v-if="reply" :title="$tc('ld-ordo.supplierOrders.reply.title', 0, { number: reply.order.number })" @modal-close="reply = null">
        <ldd-help-hint :title="$tc('ld-ordo.supplierOrders.reply.hintTitle')">{{ $tc('ld-ordo.supplierOrders.reply.hint') }}</ldd-help-hint>
        <mt-select
            v-model="reply.kind"
            :label="$tc('ld-ordo.supplierOrders.reply.kind')"
            :options="kindOptions"
            :help-text="$tc('ld-ordo.supplierOrders.reply.kindHelp')"
        />
        <template v-if="reply.kind === 'shipment'">
            <mt-text-field v-model="reply.carrier" required :label="$tc('ld-ordo.supplierOrders.reply.carrier')" :placeholder="$tc('ld-ordo.supplierOrders.reply.carrierPlaceholder')" :help-text="$tc('ld-ordo.supplierOrders.reply.carrierHelp')" />
            <mt-textarea v-model="reply.trackingCodes" :label="$tc('ld-ordo.supplierOrders.reply.trackingCodes')" :help-text="$tc('ld-ordo.supplierOrders.reply.trackingCodesHelp')" />
            <!-- G-10/V-6: Testlieferant (Sandbox) nur mit TEST-Nummern; echte Nummern sind gesperrt (Server prüft auch) -->
            <mt-banner v-if="sandboxCodes.length" variant="critical">{{ $tc('ld-ordo.supplierOrders.reply.sandboxCodes', 0, { codes: sandboxCodes.join(', ') }) }}</mt-banner>
            <table v-if="reply.items.length" class="lo-order-detail__positions">
                <thead><tr>
                    <th>{{ $tc('ld-ordo.detail.columnPosition') }}</th>
                    <th class="lo-num">{{ $tc('ld-ordo.supplierOrders.reply.ordered') }}</th>
                    <th class="lo-num">{{ $tc('ld-ordo.supplierOrders.reply.shipped') }}</th>
                </tr></thead>
                <tbody>
                    <tr v-for="item in reply.items" :key="item.lineItemId">
                        <td>{{ item.label }}</td>
                        <td class="lo-num">{{ item.ordered }}</td>
                        <td class="lo-num"><mt-number-field v-model="item.quantity" :min="0" number-type="int" size="small" /></td>
                    </tr>
                </tbody>
            </table>
            <p class="ldd-muted">{{ $tc('ld-ordo.supplierOrders.reply.partialHelp') }}</p>
        </template>
        <ldd-date-field
            v-if="reply.kind === 'delivery_date' || reply.kind === 'confirmation'"
            v-model="reply.deliveryDate"
            date-type="date"
            :label="$tc('ld-ordo.supplierOrders.reply.deliveryDate')"
            :required="reply.kind === 'delivery_date'"
        />
        <mt-text-field v-if="reply.kind !== 'problem'" v-model="reply.reference" :label="$tc('ld-ordo.supplierOrders.reply.reference')" :help-text="$tc('ld-ordo.supplierOrders.reply.referenceHelp')" />
        <mt-textarea v-if="reply.kind === 'problem'" v-model="reply.errorText" :label="$tc('ld-ordo.supplierOrders.reply.errorText')" required />
        <mt-textarea v-model="reply.note" :label="$tc('ld-ordo.supplierOrders.reply.note')" />
        <mt-banner v-if="reply.error" variant="critical">{{ reply.error }}</mt-banner>
        <template #modal-footer>
            <mt-button variant="secondary" size="small" @click="reply = null">{{ $tc('global.default.cancel') }}</mt-button>
            <mt-button variant="primary" size="small" :disabled="isBusy || !replyValid" :is-loading="isBusy" @click="saveReply">
                {{ $tc('ld-ordo.supplierOrders.reply.save') }}
            </mt-button>
        </template>
    </sw-modal>
</mt-card>`,inject:["acl"],mixins:[n.getByName("notification"),n.getByName("lo-edit")],emits:["changed"],props:{ordoOrderId:{type:String,required:!0},stateNames:{type:Object,default:()=>({})}},data(){return{plan:null,pending:null,isBusy:!1,reply:null,replyAccess:{available:!1,allowed:!1}}},computed:{canSend(){return this.loCanEdit&&this.acl.can("ld_ordo.editor")},httpClient(){return Shopware.Application.getContainer("init").httpClient},headers(){return c()},kindOptions(){return["shipment","confirmation","delivery_date","problem"].map(e=>({value:e,label:this.$tc(`ld-ordo.supplierOrders.reply.kinds.${e}`)}))},replyValid(){return b(this.reply)&&this.sandboxCodes.length===0},sandboxCodes(){var e;return((e=this.reply)==null?void 0:e.kind)==="shipment"?f(this.reply.order,this.reply.trackingCodes):[]}},watch:{ordoOrderId(){this.load()}},created(){this.load()},methods:{async load(){const{data:e}=await this.httpClient.get(`/_action/ld-ordo/order/${this.ordoOrderId}/supplier-orders`,{headers:this.headers});if(this.plan=e,!this.replyAccess.loaded)try{const t=await this.httpClient.get("/_action/ld-ordo/supplier-reply/available",{headers:this.headers});this.replyAccess={...t.data,loaded:!0}}catch{this.replyAccess={available:!1,allowed:!1,loaded:!0}}},canReply(e){return this.loCanEdit&&this.replyAccess.available&&this.replyAccess.allowed&&["sent","confirmed"].includes(e.status)},openReply(e){var i;const t=(((i=e.payload)==null?void 0:i.items)||[]).filter(d=>d.orderLineItemId).map(d=>({lineItemId:d.orderLineItemId,label:d.label,ordered:d.quantity,quantity:d.quantity}));this.reply={order:e,kind:"shipment",carrier:"",trackingCodes:"",reference:v(e),deliveryDate:null,errorText:"",note:"",items:t,error:null}},async saveReply(){var i,d,l,s;const e=this.reply,t={kind:e.kind,reference:e.reference,note:e.note,carrier:e.carrier,trackingCodes:e.trackingCodes,errorText:e.errorText,deliveryDate:e.deliveryDate?String(e.deliveryDate).slice(0,10):null};e.kind==="shipment"&&e.items.some(r=>Number(r.quantity)!==Number(r.ordered))&&(t.positions=e.items.filter(r=>Number(r.quantity)>0).map(r=>({lineItemId:r.lineItemId,quantity:Number(r.quantity)}))),this.isBusy=!0,e.error=null;try{const{data:r}=await this.httpClient.post(`/_action/ld-ordo/supplier-order/${e.order.id}/reply`,t,{headers:this.headers});if(r.status==="unmatched"||r.status==="error"){e.error=r.error||this.$tc("ld-ordo.supplierOrders.reply.notMatched");return}this.createNotificationSuccess({message:this.$tc(r.status==="duplicate"?"ld-ordo.supplierOrders.reply.duplicate":"ld-ordo.supplierOrders.reply.saved")}),this.reply=null,await this.load(),o(),this.$emit("changed")}catch(r){e.error=((s=(l=(d=(i=r==null?void 0:r.response)==null?void 0:i.data)==null?void 0:d.errors)==null?void 0:l[0])==null?void 0:s.detail)||this.$tc("ld-ordo.supplierOrders.error")}finally{this.isBusy=!1}},releasedIds(e){return e.positions.filter(t=>t.released).map(t=>t.positionId)},url(e,t){return`/_action/ld-ordo/order/${this.ordoOrderId}/supplier/${e.supplierId}/${t}`},async loadPreview(e,t){var i,d,l,s;try{const{data:r}=await this.httpClient.post(this.url(e,"preview"),{positionIds:t},{headers:this.headers});this.pending={...this.pending,preview:r}}catch(r){this.pending=null,this.createNotificationError({message:((s=(l=(d=(i=r==null?void 0:r.response)==null?void 0:i.data)==null?void 0:d.errors)==null?void 0:l[0])==null?void 0:s.detail)||this.$tc("ld-ordo.supplierOrders.error")})}},preview(e){this.pending={mode:"preview",group:e,preview:null},this.loadPreview(e,null)},confirm(e,t){const i=t?this.releasedIds(e):null;this.pending={mode:"send",group:e,partial:t,positionIds:i,preview:null},this.loadPreview(e,i)},async send(){var i,d,l,s;const{group:e,positionIds:t}=this.pending;this.isBusy=!0;try{const{data:r}=await this.httpClient.post(this.url(e,"send"),{positionIds:t},{headers:this.headers});r.success?this.createNotificationSuccess({message:this.$tc("ld-ordo.supplierOrders.sent",{number:r.number,message:r.message})}):this.createNotificationError({message:this.$tc("ld-ordo.supplierOrders.failed",{number:r.number,message:r.message})}),this.pending=null,await this.load(),o(),this.$emit("changed")}catch(r){this.createNotificationError({message:((s=(l=(d=(i=r==null?void 0:r.response)==null?void 0:i.data)==null?void 0:d.errors)==null?void 0:l[0])==null?void 0:s.detail)||this.$tc("ld-ordo.supplierOrders.error")})}finally{this.isBusy=!1}},stateName(e){return this.stateNames[e]||e},address(e){return e?[e.company,e.name,e.street,`${e.zipcode||""} ${e.city||""}`.trim(),e.country].filter(Boolean).join(", "):"–"},formatDate(e){return e?p(e):"–"},formatDateTime(e){return e?a(e):"–"}}};export{$ as default};
