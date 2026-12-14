const{Mixin:s}=Shopware,l={paid:"ok",invoice_open:"ok",proof_unconfirmed:"warn",released_manual:"warn",awaiting:"warn"},r=["refund","credit","payment","dunning","other"],d={template:`
<section class="lo-order-dispatch" :aria-label="$tc('ld-ordo.dispatch.label')">
    <ldd-help-hint :title="$tc('ld-ordo.dispatch.hintTitle')">{{ $tc('ld-ordo.dispatch.hint') }}</ldd-help-hint>

    <div class="lo-order-panel__block">
        <h4>
            {{ $tc('ld-ordo.dispatch.payment.title') }}
            <sw-help-text :text="$tc('ld-ordo.dispatch.payment.help')" />
        </h4>
        <sw-skeleton v-if="!payment && !paymentError" />
        <p v-else-if="paymentError" class="ldd-muted">{{ paymentError }}</p>
        <template v-else>
            <ldd-status :state="paymentState" :label="$tc('ld-ordo.dispatch.payment.status.' + payment.paymentStatus)" />
            <!-- ab 1.25 (5.16.7): Hinweis bei hoher Mahnstufe aus Pecunia; nur Hinweis, keine Sperre -->
            <mt-banner v-if="dunningHint" class="lo-order-dispatch__dunning" variant="attention" :title="$tc('ld-ordo-insight.dunning.title')">
                {{ dunningText }}
            </mt-banner>
            <dl v-if="proof" class="lo-order-panel__facts">
                <dt>{{ $tc('ld-ordo.dispatch.payment.proof') }}</dt>
                <dd>
                    {{ $tc('ld-ordo.dispatch.payment.proofBy', 0, { at: formatDateTime(proof.at), user: proof.userName || '–' }) }}
                    <div v-if="proof.note" class="ldd-muted">{{ proof.note }}</div>
                    <div v-if="proof.status === 'confirmed'" class="ldd-muted">
                        {{ $tc(proof.confirmedHow === 'paid' ? 'ld-ordo.dispatch.payment.confirmedPaid' : 'ld-ordo.dispatch.payment.confirmedBy', 0, { at: formatDateTime(proof.confirmedAt), user: proof.confirmedBy || '–' }) }}
                    </div>
                    <div v-if="proof.status === 'rejected'" class="ldd-muted">
                        {{ $tc('ld-ordo.dispatch.payment.rejectedBy', 0, { at: formatDateTime(proof.rejectedAt), user: proof.rejectedBy || '–', reason: proof.rejectReason }) }}
                    </div>
                    <ul class="lo-order-dispatch__files">
                        <li v-for="file in proof.files || []" :key="file.mediaId">
                            <a href="#" @click.prevent="openProof(file)">
                                <mt-icon name="regular-file-text" size="14px" /> {{ file.fileName || $tc('ld-ordo.dispatch.payment.receipt') }}
                            </a>
                        </li>
                    </ul>
                </dd>
            </dl>
            <div class="lo-order-panel__actions">
                <span v-if="payment.paymentStatus === 'awaiting'" v-tooltip="{ message: $tc('sw-privileges.tooltip.warning'), disabled: canProof }">
                    <mt-button size="small" variant="primary" :disabled="!canProof" @click="openModal('proof')">
                        <mt-icon name="regular-file-signature" size="14px" /> {{ $tc('ld-ordo.dispatch.payment.proofButton') }}
                    </mt-button>
                </span>
                <template v-if="proof && proof.status === 'unconfirmed'">
                    <span v-tooltip="{ message: $tc('ld-ordo.dispatch.payment.confirmRight'), disabled: canConfirm }">
                        <mt-button size="small" variant="secondary" :disabled="!canConfirm" @click="openModal('confirm')">
                            {{ $tc('ld-ordo.dispatch.payment.confirmButton') }}
                        </mt-button>
                    </span>
                    <span v-tooltip="{ message: $tc('ld-ordo.dispatch.payment.confirmRight'), disabled: canConfirm }">
                        <mt-button size="small" variant="secondary" :disabled="!canConfirm" @click="openModal('reject')">
                            {{ $tc('ld-ordo.dispatch.payment.rejectButton') }}
                        </mt-button>
                    </span>
                </template>
                <span v-tooltip="{ message: $tc('sw-privileges.tooltip.warning'), disabled: canHandover }">
                    <mt-button size="small" variant="secondary" :disabled="!canHandover" @click="openModal('handover')">
                        <mt-icon name="regular-inbox" size="14px" /> {{ $tc('ld-ordo.dispatch.handover.button') }}
                    </mt-button>
                </span>
                <sw-help-text :text="$tc('ld-ordo.dispatch.handover.help')" />
            </div>
            <!-- ab 1.26 (5.17.4): Nachberechnungen, bei vorhandener Rechnung Übergabe an die Buchhaltung -->
            <lo-order-charges :ordo-order-id="ordoOrderId" @changed="$emit('changed')" @handover="onChargeHandover" />
        </template>
    </div>

    <div class="lo-order-panel__block">
        <h4>
            {{ $tc('ld-ordo.dispatch.shipping.title') }}
            <sw-help-text :text="$tc('ld-ordo.dispatch.shipping.help')" />
        </h4>
        <sw-skeleton v-if="!shipping && !shippingError" />
        <p v-else-if="shippingError" class="ldd-muted">{{ shippingError }}</p>
        <template v-else>
            <ul v-if="shipping.partialDeliveries.length" class="lo-order-dispatch__partials">
                <li v-for="partial in shipping.partialDeliveries" :key="partial.id">
                    <ldd-status :state="partialState(partial)" :label="$tc('ld-ordo.dispatch.shipping.partial.' + partial.status, 0, { number: partial.number })" />
                    <span class="ldd-muted">{{ partialPositions(partial) }} · {{ partial.reason }}</span>
                    <div v-if="partial.shippingCost?.mode === 'customer'" class="ldd-muted">
                        {{ $tc('ld-ordo.dispatch.shipping.costCustomer', 0, { amount: currency(partial.shippingCost.amountGross) }) }}
                    </div>
                    <button
                        v-if="partial.status === 'released' && canPartial"
                        type="button"
                        class="lo-order-dispatch__link"
                        @click="cancelling = partial"
                    >{{ $tc('ld-ordo.dispatch.shipping.cancel') }}</button>
                </li>
            </ul>
            <p v-else class="ldd-muted">{{ $tc('ld-ordo.dispatch.shipping.noPartials') }}</p>

            <div class="lo-order-panel__actions">
                <span v-tooltip="{ message: partialTooltip, disabled: !partialTooltip }">
                    <mt-button size="small" variant="secondary" :disabled="!!partialTooltip" @click="partialOpen = true">
                        <mt-icon name="regular-truck" size="14px" /> {{ $tc(canPartial ? 'ld-ordo.dispatch.shipping.partialButton' : 'ld-ordo.dispatch.shipping.requestButton') }}
                    </mt-button>
                </span>
            </div>

            <mt-banner v-if="shipping.bundleHint?.length" variant="info" class="lo-order-dispatch__bundle">
                {{ $tc('ld-ordo.dispatch.shipping.bundle', shipping.bundleHint.length, { count: shipping.bundleHint.length }) }}
                <ul>
                    <li v-for="hint in shipping.bundleHint" :key="hint.orderId">
                        <router-link :to="{ name: 'sw.order.detail', params: { id: hint.orderId } }">{{ hint.orderNumber }}</router-link>
                        · {{ $tc('ld-ordo.dispatch.shipping.bundleReady', hint.readyPositions, { ready: hint.readyPositions, open: hint.openPositions }) }}
                        <span v-if="hint.sameAddress"> · {{ $tc('ld-ordo.dispatch.shipping.sameAddress') }}</span>
                    </li>
                </ul>
            </mt-banner>

            <dl class="lo-order-panel__facts">
                <dt>
                    {{ $tc('ld-ordo.dispatch.shipping.invoice') }}
                    <sw-help-text :text="$tc('ld-ordo.dispatch.shipping.invoiceHelp')" />
                </dt>
                <dd>
                    <template v-if="shipping.invoice">
                        {{ $tc('ld-ordo.dispatch.shipping.invoiceCreated', 0, { number: shipping.invoice.number || '–', at: formatDate(shipping.invoice.createdAt) }) }}
                        <div v-if="shipping.invoice.early" class="lo-order-dispatch__warn">
                            <ldd-status state="warn" :label="$tc('ld-ordo.dispatch.shipping.invoiceEarly')" />
                        </div>
                    </template>
                    <span v-else class="ldd-muted">{{ $tc('ld-ordo.dispatch.shipping.invoicePending') }}</span>
                </dd>
            </dl>
        </template>
    </div>

    <lo-partial-delivery-modal v-if="partialOpen" :ordo-order-id="ordoOrderId" @close="partialOpen = false" @done="afterChange('partialOpen')" />

    <sw-modal v-if="cancelling" :title="$tc('ld-ordo.dispatch.shipping.cancelTitle', 0, { number: cancelling.number })" variant="small" @modal-close="cancelling = null">
        <mt-textarea
            v-model="text"
            :label="$tc('ld-ordo.dispatch.reason')"
            :help-text="$tc('ld-ordo.dispatch.shipping.cancelHelp')"
            :placeholder="$tc('ld-ordo.dispatch.shipping.cancelPlaceholder')"
            required
        />
        <template #modal-footer>
            <mt-button size="small" variant="secondary" @click="cancelling = null">{{ $tc('global.default.cancel') }}</mt-button>
            <mt-button size="small" variant="critical" :disabled="!text.trim() || isSaving" :is-loading="isSaving" @click="cancelPartial">
                {{ $tc('ld-ordo.dispatch.shipping.cancel') }}
            </mt-button>
        </template>
    </sw-modal>

    <sw-modal v-if="modal" :title="$tc('ld-ordo.dispatch.modal.' + modal + '.title')" variant="small" @modal-close="closeModal">
        <p>{{ $tc('ld-ordo.dispatch.modal.' + modal + '.text') }}</p>
        <template v-if="modal === 'proof'">
            <label class="lo-order-dispatch__file">
                <span>
                    {{ $tc('ld-ordo.dispatch.modal.proof.file') }} *
                    <sw-help-text :text="$tc('ld-ordo.dispatch.modal.proof.fileHelp')" />
                </span>
                <input type="file" multiple accept=".pdf,.jpg,.jpeg,.png,.heic,.heif,application/pdf,image/*" @change="onFiles">
            </label>
            <mt-number-field
                v-model="amount"
                :label="$tc('ld-ordo.dispatch.modal.proof.amount')"
                :help-text="$tc('ld-ordo.dispatch.modal.proof.amountHelp')"
                :min="0"
                :digits="2"
                number-type="float"
            />
        </template>
        <mt-select
            v-if="modal === 'handover'"
            v-model="topic"
            :label="$tc('ld-ordo.dispatch.handover.topic')"
            :help-text="$tc('ld-ordo.dispatch.handover.topicHelp')"
            :options="topicOptions"
            required
        />
        <mt-number-field
            v-if="modal === 'handover' && ['refund', 'credit'].includes(topic)"
            v-model="amount"
            :label="$tc('ld-ordo.dispatch.handover.amount')"
            :help-text="$tc('ld-ordo.dispatch.handover.amountHelp')"
            :min="0"
            :digits="2"
            number-type="float"
        />
        <mt-textarea
            v-model="text"
            :label="$tc('ld-ordo.dispatch.modal.' + modal + '.field')"
            :help-text="$tc('ld-ordo.dispatch.modal.' + modal + '.fieldHelp')"
            :placeholder="$tc('ld-ordo.dispatch.modal.' + modal + '.placeholder')"
            :required="textRequired"
        />
        <p v-if="modalMissing.length" class="ldd-muted">{{ $tc('ld-ordo.dispatch.partial.missing', 0, { fields: modalMissing.join(', ') }) }}</p>
        <template #modal-footer>
            <mt-button size="small" variant="secondary" :disabled="isSaving" @click="closeModal">{{ $tc('global.default.cancel') }}</mt-button>
            <mt-button
                size="small"
                :variant="modal === 'reject' ? 'critical' : 'primary'"
                :disabled="modalMissing.length > 0 || isSaving"
                :is-loading="isSaving"
                @click="submitModal"
            >
                {{ $tc('ld-ordo.dispatch.modal.' + modal + '.submit') }}
            </mt-button>
        </template>
    </sw-modal>
</section>`,inject:["acl"],mixins:[s.getByName("notification")],emits:["changed"],props:{ordoOrderId:{type:String,required:!0},positionNumbers:{type:Object,default:()=>({})}},data(){return{payment:null,paymentError:null,shipping:null,shippingError:null,modal:null,text:"",files:[],amount:null,topic:"refund",isSaving:!1,partialOpen:!1,cancelling:null}},computed:{proof(){var t;return((t=this.payment)==null?void 0:t.proof)||null},dunningHint(){var e;const t=(e=this.payment)==null?void 0:e.dunning;return!!t&&(t.high===!0||t.invoiceBlocked===!0)},dunningText(){var i;const t=((i=this.payment)==null?void 0:i.dunning)||{},e=[];return t.levelName&&e.push(t.levelName),t.openCount&&e.push(this.$tc("ld-ordo-insight.dunning.open",t.openCount,{count:t.openCount,overdue:t.overdueCount||0})),t.openAmount!==null&&t.openAmount!==void 0&&e.push(Number(t.openAmount).toLocaleString(void 0,{style:"currency",currency:"EUR"})),t.collection&&e.push(this.$tc("ld-ordo-insight.dunning.collection")),t.invoiceBlocked&&e.push(this.$tc("ld-ordo-insight.dunning.invoiceBlocked")),`${e.join(" · ")} – ${this.$tc("ld-ordo-insight.dunning.onlyHint")}`},paymentState(){var t;return l[(t=this.payment)==null?void 0:t.paymentStatus]||"off"},canProof(){return this.acl.can("ld_ordo.payment_release")},canConfirm(){return this.acl.isAdmin()||this.acl.can("ld_ordo.chef")||this.acl.can("ld_pecunia.payment")||!this.pecuniaActive&&this.acl.can("ld_ordo.payment_release")},canHandover(){return this.acl.isAdmin()||this.acl.can("ld_ordo.chef")||this.acl.can("ld_pecunia.handover")||!this.pecuniaActive&&this.acl.can("ld_ordo.editor")},canPartial(){return this.acl.isAdmin()||this.acl.can("ld_ordo.chef")||this.acl.can("ld_ordo.editor")||this.acl.can("ld_ordo.service")},canRequestPartial(){return this.canPartial||this.acl.can("ld_ordo.shipping")||this.acl.can("ld_vectura.ship")},partialTooltip(){return this.canRequestPartial?this.shipping&&!this.shipping.allowed?this.shipping.reasonIfNot:null:this.$tc("sw-privileges.tooltip.warning")},pecuniaActive(){var t,e,i;return!!((i=(e=(t=Shopware.Context.app)==null?void 0:t.config)==null?void 0:e.bundles)!=null&&i.LdPecunia)},topicOptions(){return r.map(t=>({value:t,label:this.$tc(`ld-ordo.dispatch.handover.topics.${t}`)}))},textRequired(){return["reject","handover"].includes(this.modal)},modalMissing(){const t=[];return this.modal==="proof"&&!this.files.length&&t.push(this.$tc("ld-ordo.dispatch.modal.proof.file")),this.textRequired&&!this.text.trim()&&t.push(this.$tc(`ld-ordo.dispatch.modal.${this.modal}.field`)),t},http(){return Shopware.Application.getContainer("init").httpClient},headers(){return{Authorization:`Bearer ${Shopware.Service("loginService").getToken()}`}},base(){return`/_action/ld-ordo/order/${this.ordoOrderId}`}},watch:{ordoOrderId(){this.load()}},created(){this.load()},methods:{load(){this.http.get(`${this.base}/payment`,{headers:this.headers}).then(({data:t})=>{this.payment=t,this.paymentError=null}).catch(t=>{this.paymentError=this.errorText(t)}),this.http.get(`${this.base}/partial-delivery`,{headers:this.headers}).then(({data:t})=>{this.shipping=t,this.shippingError=null}).catch(t=>{this.shippingError=this.errorText(t)})},openModal(t){this.modal=t,this.text="",this.files=[],this.amount=null,this.topic="refund"},onChargeHandover(t,e="other"){this.openModal("handover"),this.topic=e,this.text=t},closeModal(){this.isSaving||(this.modal=null)},onFiles(t){this.files=Array.from(t.target.files||[]).slice(0,5)},async submitModal(){if(this.modalMissing.length)return;this.isSaving=!0;const t=this.modal;try{if(t==="proof"){const e=new FormData;this.files.forEach(a=>e.append("files[]",a)),e.append("note",this.text.trim()),this.amount!==null&&this.amount!==""&&e.append("amount",String(this.amount));const{data:i}=await this.http.post(`${this.base}/payment/proof`,e,{headers:this.headers});this.payment=i}else if(t==="confirm"||t==="reject"){const{data:e}=await this.http.post(`${this.base}/payment/proof/${t}`,t==="confirm"?{note:this.text.trim()||null}:{reason:this.text.trim()},{headers:this.headers});this.payment=e}else t==="handover"&&await this.http.post(`${this.base}/handover`,{topic:this.topic,text:this.text.trim(),amountGross:this.amount},{headers:this.headers});this.createNotificationSuccess({message:this.$tc(`ld-ordo.dispatch.modal.${t}.done`)}),this.afterChange("modal")}catch(e){this.createNotificationError({message:this.errorText(e)})}finally{this.isSaving=!1}},async cancelPartial(){this.isSaving=!0;try{const{data:t}=await this.http.post(`${this.base}/partial-delivery/${this.cancelling.id}/cancel`,{reason:this.text.trim()},{headers:this.headers});this.shipping=t,this.text="",this.afterChange("cancelling")}catch(t){this.createNotificationError({message:this.errorText(t)})}finally{this.isSaving=!1}},afterChange(t){var e,i;this[t]=t==="partialOpen"?!1:null,this.load(),(i=(e=window.ldAdminWorkspaces)==null?void 0:e.refresh)==null||i.call(e),this.$emit("changed")},async openProof(t){const e=window.open("","_blank");try{const i=await this.http.get(`${this.base}/payment/proof/file/${t.mediaId}`,{headers:this.headers,responseType:"blob"}),a=window.URL.createObjectURL(i.data);e?e.location.href=a:window.open(a,"_blank")}catch(i){e==null||e.close(),this.createNotificationError({message:this.errorText(i)})}},partialState(t){return{shipped:"ok",released:"warn",cancelled:"off"}[t.status]||"off"},partialPositions(t){return(t.lineItems||[]).map(e=>{var i,a;return this.positionNumbers[e.orderLineItemId]||((a=(((i=this.shipping)==null?void 0:i.positions)||[]).find(o=>o.positionId===e.positionId))==null?void 0:a.positionNumber)||"–"}).join(", ")},currency(t){return Shopware.Utils.format.currency(Number(t||0),"EUR")},errorText(t){var e,i,a,o,n;return((e=t==null?void 0:t.response)==null?void 0:e.status)===403?this.$tc("sw-privileges.tooltip.warning"):((n=(o=(a=(i=t==null?void 0:t.response)==null?void 0:i.data)==null?void 0:a.errors)==null?void 0:o[0])==null?void 0:n.detail)||this.$tc("ld-ordo.dispatch.error")},formatDate(t){return t?Shopware.Utils.format.date(t,{hour:void 0,minute:void 0}):"–"},formatDateTime(t){return t?Shopware.Utils.format.date(t):"–"}}};export{d as default};
