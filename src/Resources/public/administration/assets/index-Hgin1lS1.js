import{r as m}from"./ld-ordo-BS8QIBsb.js";const{Mixin:l}=Shopware,c={release:{path:"release",reasonRequired:!0},withdraw:{path:"withdraw",reasonRequired:!0,critical:!0},markPaid:{path:"mark-paid",reasonRequired:!0},remind:{path:"remind",reasonRequired:!1},resendInfo:{path:"resend-info",reasonRequired:!1},request:{path:"request",reasonRequired:!1}},p="ld_pecunia_payment_request",u=["paid","authorized","refunded_partially"];function h(){var t,a,n;const e=((n=(a=(t=Shopware.Context)==null?void 0:t.app)==null?void 0:a.config)==null?void 0:n.bundles)||{};return Object.prototype.hasOwnProperty.call(e,"LdPecunia")}const g={template:`
<mt-card :title="$tc('ld-ordo.payment.title')" position-identifier="lo-payment-gate" class="lo-payment-gate">
    <ldd-info-card name="payment" :title="$tc('ld-ordo.payment.info.title')">{{ $tc('ld-ordo.payment.info.text') }}</ldd-info-card>

    <sw-skeleton v-if="!gate && !loadError" />
    <mt-banner v-else-if="loadError" variant="critical">{{ $tc('ld-ordo.payment.loadError') }}</mt-banner>
    <template v-else>
        <div class="lo-payment-gate__state">
            <ldd-status :state="statusState" :label="statusLabel" />
            <ldd-chip
                v-if="gate.payment?.deferred"
                color="c1"
                icon="regular-clock"
                :label="$tc('ld-ordo.payment.deferredChip')"
                :title="$tc('ld-ordo.payment.deferredChipHelp')"
            />
        </div>
        <p v-if="!gate.payment" class="ldd-muted">{{ $tc('ld-ordo.payment.noPayment') }}</p>

        <dl class="lo-order-detail__facts lo-payment-gate__facts">
            <template v-if="gate.payment">
                <dt>{{ $tc('ld-ordo.payment.method') }}</dt>
                <dd>{{ gate.payment.methodName || gate.payment.technicalName || '–' }}</dd>
                <dt>{{ $tc('ld-ordo.payment.paymentState') }}</dt>
                <dd>{{ paymentStateName(gate.payment.state) }}</dd>
            </template>
            <template v-if="gate.release">
                <dt>{{ $tc('ld-ordo.payment.release') }}</dt>
                <dd>{{ byLine(gate.release) }}<div v-if="gate.release.reason" class="ldd-muted">{{ gate.release.reason }}</div></dd>
            </template>
            <template v-if="gate.markedPaid">
                <dt>{{ $tc('ld-ordo.payment.markedPaid') }}</dt>
                <dd>{{ byLine(gate.markedPaid) }}<div v-if="gate.markedPaid.reason" class="ldd-muted">{{ gate.markedPaid.reason }}</div></dd>
            </template>
            <template v-if="gate.withdrawal && !gate.release">
                <dt>{{ $tc('ld-ordo.payment.withdrawal') }}</dt>
                <dd>{{ byLine(gate.withdrawal) }}<div v-if="gate.withdrawal.reason" class="ldd-muted">{{ gate.withdrawal.reason }}</div></dd>
            </template>
            <template v-if="reminder && gate.payment">
                <dt>{{ $tc('ld-ordo.payment.reminderLevel') }}</dt>
                <dd>
                    {{ reminderLevelText }}
                    <div class="ldd-muted">{{ $tc(reminder.automatic ? (canOpenSettings ? 'ld-ordo.payment.automaticOnSetup' : 'ld-ordo.payment.automaticOn') : 'ld-ordo.payment.automaticOff') }}</div>
                </dd>
                <dt>{{ $tc('ld-ordo.payment.reminderNext') }}</dt>
                <dd>{{ reminderNextText }}</dd>
            </template>
        </dl>

        <div v-if="showRequest" class="lo-payment-gate__request">
            <h4 class="lo-payment-gate__subtitle">
                {{ $tc('ld-ordo.payment.request.title') }}
                <sw-help-text :text="$tc('ld-ordo.payment.request.help')" />
            </h4>
            <template v-if="paymentRequest">
                <dl class="lo-order-detail__facts lo-payment-gate__facts">
                    <dt>{{ $tc('ld-ordo.payment.request.number') }}</dt>
                    <dd>{{ paymentRequest.documentNumber || '–' }}</dd>
                    <dt>{{ $tc('ld-ordo.payment.request.amount') }}</dt>
                    <dd class="lo-num lo-payment-gate__amount">{{ requestAmount }}</dd>
                    <dt>{{ $tc('ld-ordo.payment.request.createdAt') }}</dt>
                    <dd>
                        {{ formatDateTime(paymentRequest.createdAt) }}
                        <div class="ldd-muted">{{ $tc('ld-ordo.payment.request.source.' + (paymentRequest.source === 'manual' ? 'manual' : 'automatic')) }}</div>
                    </dd>
                    <dt>{{ $tc('ld-ordo.payment.request.count') }}</dt>
                    <dd>{{ $tc('ld-ordo.payment.request.countValue', paymentRequest.count || 1, { count: paymentRequest.count || 1 }) }}</dd>
                </dl>
                <div v-if="paymentRequest.documentId" class="lo-payment-gate__documents">
                    <span v-tooltip="{ message: $tc('sw-privileges.tooltip.warning'), disabled: canReadDocument }">
                        <mt-button size="small" variant="secondary" :disabled="!canReadDocument || isDocumentBusy" @click="openDocument(false)">
                            <mt-icon name="regular-file-text" size="16px" />
                            {{ $tc('ld-ordo.payment.request.open') }}
                        </mt-button>
                    </span>
                    <span v-tooltip="{ message: $tc('sw-privileges.tooltip.warning'), disabled: canReadDocument }">
                        <mt-button size="small" variant="secondary" :disabled="!canReadDocument || isDocumentBusy" @click="openDocument(true)">
                            <mt-icon name="regular-cloud-download" size="16px" />
                            {{ $tc('ld-ordo.payment.request.download') }}
                        </mt-button>
                    </span>
                </div>
            </template>
            <p v-else class="ldd-muted">{{ $tc('ld-ordo.payment.request.none') }}</p>
        </div>
        <p v-else-if="gate.payment && requestTypeAvailable === false" class="ldd-muted lo-payment-gate__request-missing">
            {{ $tc('ld-ordo.payment.request.unavailable') }}
        </p>

        <div v-if="gate.release && !gate.withdrawable && gate.blockingPositions?.length" class="lo-payment-gate__blocking">
            <mt-banner variant="info">
                {{ $tc('ld-ordo.payment.blocking') }}
                <ul>
                    <li v-for="position in gate.blockingPositions" :key="position.positionId">
                        <template v-if="positionNumbers[position.lineItemId]">{{ positionNumbers[position.lineItemId] }} · </template>„{{ position.label }}“ – {{ stateNames[position.state] || position.state }}
                    </li>
                </ul>
            </mt-banner>
        </div>

        <mt-banner v-if="gate.payment && !paymentDone && !visibleActions.length" variant="info" class="lo-payment-gate__noright">
            {{ $tc('ld-ordo.payment.noRight') }}
        </mt-banner>

        <div v-if="visibleActions.length" class="lo-payment-gate__buttons">
            <span v-for="action in visibleActions" :key="action.key" class="lo-payment-gate__button">
                <span v-tooltip="{ message: action.tooltip || '', disabled: !action.tooltip }">
                    <mt-button
                        :variant="action.primary ? 'primary' : 'secondary'"
                        size="small"
                        :disabled="isBusy || action.disabled"
                        @click="open(action.key)"
                    >
                        {{ $tc('ld-ordo.payment.actions.' + action.key + '.button') }}
                    </mt-button>
                </span>
                <sw-help-text :text="$tc('ld-ordo.payment.actions.' + action.key + '.help')" />
            </span>
        </div>
    </template>

    <sw-modal v-if="pending" :title="$tc('ld-ordo.payment.actions.' + pending + '.button')" variant="small" @modal-close="close">
        <p>{{ $tc('ld-ordo.payment.actions.' + pending + '.confirm') }}</p>
        <mt-banner v-if="pending === 'request' && paymentRequest" variant="attention" class="lo-payment-gate__replace">
            {{ $tc('ld-ordo.payment.request.replace', 0, { number: paymentRequest.documentNumber || '–' }) }}
        </mt-banner>
        <mt-textarea
            v-model="reason"
            :label="$tc(pendingAction.reasonRequired ? 'ld-ordo.payment.reasonRequired' : 'ld-ordo.payment.reasonOptional')"
            :help-text="$tc('ld-ordo.payment.actions.' + pending + '.reasonHelp')"
            :placeholder="$tc('ld-ordo.payment.actions.' + pending + '.reasonPlaceholder')"
            :required="pendingAction.reasonRequired"
        />
        <template #modal-footer>
            <mt-button variant="secondary" size="small" @click="close">{{ $tc('global.default.cancel') }}</mt-button>
            <mt-button
                :variant="pendingAction.critical ? 'critical' : 'primary'"
                size="small"
                :disabled="!canSubmit"
                :is-loading="isBusy"
                @click="submit"
            >
                {{ $tc('ld-ordo.payment.actions.' + pending + '.submit') }}
            </mt-button>
        </template>
    </sw-modal>
</mt-card>`,inject:["acl","repositoryFactory"],mixins:[l.getByName("notification"),l.getByName("lo-edit")],emits:["changed"],props:{ordoOrderId:{type:String,required:!0},orderDate:{type:String,default:null},paymentRequest:{type:Object,default:null},stateNames:{type:Object,default:()=>({})},positionNumbers:{type:Object,default:()=>({})}},data(){return{gate:null,loadError:!1,pending:null,reason:"",isBusy:!1,requestTypeAvailable:null,isDocumentBusy:!1}},computed:{canRelease(){return this.loCanEdit&&this.acl.can("ld_ordo.payment_release")},canBook(){return this.acl.can("ld_ordo.chef")||this.acl.can("ld_pecunia.payment")?!0:!h()&&this.canRelease},canOpenSettings(){return this.acl.can("system.plugin_maintain")||this.acl.can("system_config:update")},canRemind(){return this.canRelease||this.canBook},canReadDocument(){return this.acl.can("document:read")},showRequest(){var e;return!!this.paymentRequest||!!((e=this.gate)!=null&&e.payment)&&this.requestTypeAvailable!==!1},requestAmount(){const e=this.paymentRequest;return!e||e.amount===void 0||e.amount===null?"–":Shopware.Utils.format.currency(Number(e.amount),e.currencyIsoCode||"EUR")},reminder(){var e;return((e=this.gate)==null?void 0:e.reminder)||null},paymentDone(){var e,t;return u.includes((t=(e=this.gate)==null?void 0:e.payment)==null?void 0:t.state)},waitingSince(){return this.orderDate},statusState(){return this.gate.payment?this.gate.cleared?"ok":"warn":"off"},statusLabel(){if(!this.gate.payment)return this.$tc("ld-ordo.payment.stateUnknown");if(!this.gate.cleared)return this.$tc("ld-ordo.payment.waiting",0,{since:this.formatDate(this.waitingSince)});const e=`ld-ordo.payment.reasons.${this.gate.reason}`;return this.$tc("ld-ordo.payment.cleared",0,{reason:this.$te(e)?this.$tc(e):this.gate.reason||"",at:this.formatDate(this.gate.at)})},reminderLevelText(){var t;const e=((t=this.reminder)==null?void 0:t.level)||0;return e?this.$tc(`ld-ordo.payment.level${e>=2?2:1}`,0,{at:this.formatDateTime(this.reminder.lastAt)}):this.$tc("ld-ordo.payment.levelNone")},reminderNextText(){var t,a;const e=(t=this.reminder)==null?void 0:t.next;return!this.gate.cleared&&this.reminder&&!this.reminder.automatic?this.$tc("ld-ordo.payment.nextNoneOff"):e?this.$tc(e.level>=2?"ld-ordo.payment.nextFinal":"ld-ordo.payment.nextFirst",0,{at:this.formatDateTime(e.dueAt)}):this.gate.cleared?this.$tc("ld-ordo.payment.nextNoneCleared"):(((a=this.reminder)==null?void 0:a.level)||0)>=2?this.$tc("ld-ordo.payment.nextNoneFinal"):this.$tc("ld-ordo.payment.nextNone")},visibleActions(){const e=this.gate;if(!(e!=null&&e.payment))return[];const t=null,a=[];if(!e.cleared&&this.canRelease&&a.push({key:"release",primary:!0,tooltip:t}),e.release&&this.canRelease){const n=!e.withdrawable;a.push({key:"withdraw",disabled:n,tooltip:n?this.$tc("ld-ordo.payment.withdrawBlocked",0,{positions:this.blockingText}):null})}return!this.paymentDone&&this.canBook&&a.push({key:"markPaid",primary:!this.canRelease,tooltip:t}),!e.cleared&&this.canRemind&&a.push({key:"remind",tooltip:t}),!this.paymentDone&&this.canRemind&&a.push({key:"resendInfo",tooltip:t}),!this.paymentDone&&this.showRequest&&this.canRemind&&a.push({key:"request",tooltip:t}),a},blockingText(){var e;return(((e=this.gate)==null?void 0:e.blockingPositions)||[]).map(t=>[this.positionNumbers[t.lineItemId],`„${t.label}“`].filter(Boolean).join(" ")).join(", ")},pendingAction(){return c[this.pending]||{}},canSubmit(){return!this.isBusy&&!!this.pending&&(!this.pendingAction.reasonRequired||this.reason.trim()!=="")},httpClient(){return Shopware.Application.getContainer("init").httpClient},headers(){return{Authorization:`Bearer ${Shopware.Service("loginService").getToken()}`}},baseUrl(){return`/_action/ld-ordo/order/${this.ordoOrderId}/payment`}},watch:{ordoOrderId(){this.load()}},created(){this.load(),this.loadRequestType()},methods:{async load(){this.loadError=!1;try{const{data:e}=await this.httpClient.get(this.baseUrl,{headers:this.headers});this.gate=e}catch{this.loadError=!0}},async loadRequestType(){if(this.acl.can("document_type:read"))try{const e=new Shopware.Data.Criteria(1,1);e.addFilter(Shopware.Data.Criteria.equals("technicalName",p));const t=await this.repositoryFactory.create("document_type").searchIds(e);this.requestTypeAvailable=t.total>0}catch{this.requestTypeAvailable=null}},async openDocument(e){var n,o;const t=(n=this.paymentRequest)==null?void 0:n.documentId;if(!t)return;const a=e?null:window.open("","_blank");this.isDocumentBusy=!0;try{const i=await this.repositoryFactory.create("document").get(t);if(!(i!=null&&i.deepLinkCode))throw new Error("missing");const r=await this.httpClient.get(`/_action/document/${t}/${i.deepLinkCode}?fileType=pdf${e?"&download=1":""}`,{headers:this.headers,responseType:"blob"});if(!((o=r==null?void 0:r.data)!=null&&o.size))throw new Error("empty");const s=window.URL.createObjectURL(r.data);if(e){const d=window.document.createElement("a");d.href=s,d.download=`${this.paymentRequest.documentNumber||"zahlungsaufforderung"}.pdf`,d.click(),window.setTimeout(()=>window.URL.revokeObjectURL(s),1e4)}else a?a.location.href=s:window.open(s,"_blank")}catch{a==null||a.close(),this.createNotificationError({message:this.$tc("ld-ordo.payment.request.documentError")})}finally{this.isDocumentBusy=!1}},open(e){this.canRelease&&(this.reason="",this.pending=e)},close(){this.isBusy||(this.pending=null)},async submit(){var t,a,n,o;const e=this.pending;this.isBusy=!0;try{const{data:i}=await this.httpClient.post(`${this.baseUrl}/${c[e].path}`,{reason:this.reason.trim()||null},{headers:this.headers});this.gate=i,this.pending=null,this.createNotificationSuccess({message:this.$tc(`ld-ordo.payment.actions.${e}.done`)}),m(),this.$emit("changed")}catch(i){this.createNotificationError({message:((o=(n=(a=(t=i==null?void 0:i.response)==null?void 0:t.data)==null?void 0:a.errors)==null?void 0:n[0])==null?void 0:o.detail)||this.$tc("ld-ordo.payment.error")})}finally{this.isBusy=!1}},paymentStateName(e){const t=`ld-ordo.payment.states.${e}`;return this.$te(t)?this.$tc(t):e||"–"},byLine(e){return this.$tc("ld-ordo.payment.byLine",0,{at:this.formatDateTime(e.at),user:e.userName||this.$tc("ld-ordo.detail.automatic")})},formatDate(e){return e?Shopware.Utils.format.date(e,{hour:void 0,minute:void 0}):"–"},formatDateTime(e){return e?Shopware.Utils.format.date(e):"–"}}};export{g as default};
