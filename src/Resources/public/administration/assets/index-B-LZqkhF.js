const{Mixin:d}=Shopware,o={release:{path:"release",reasonRequired:!0},withdraw:{path:"withdraw",reasonRequired:!0,critical:!0},markPaid:{path:"mark-paid",reasonRequired:!0},remind:{path:"remind",reasonRequired:!1},resendInfo:{path:"resend-info",reasonRequired:!1}},s=["paid","authorized"],l={template:`
<mt-card :title="$tc('ld-ordo.payment.title')" position-identifier="lo-payment-gate" class="lo-payment-gate">
    <lo-info-card name="payment" :title="$tc('ld-ordo.payment.info.title')">{{ $tc('ld-ordo.payment.info.text') }}</lo-info-card>

    <sw-skeleton v-if="!gate && !loadError" />
    <mt-banner v-else-if="loadError" variant="critical">{{ $tc('ld-ordo.payment.loadError') }}</mt-banner>
    <template v-else>
        <div class="lo-payment-gate__state">
            <lo-status :state="statusState" :label="statusLabel" />
            <lo-chip
                v-if="gate.payment?.deferred"
                color="c1"
                icon="regular-clock"
                :label="$tc('ld-ordo.payment.deferredChip')"
                :title="$tc('ld-ordo.payment.deferredChipHelp')"
            />
        </div>
        <p v-if="!gate.payment" class="lo-muted">{{ $tc('ld-ordo.payment.noPayment') }}</p>

        <dl class="lo-order-detail__facts lo-payment-gate__facts">
            <template v-if="gate.payment">
                <dt>{{ $tc('ld-ordo.payment.method') }}</dt>
                <dd>{{ gate.payment.methodName || gate.payment.technicalName || '–' }}</dd>
                <dt>{{ $tc('ld-ordo.payment.paymentState') }}</dt>
                <dd>{{ paymentStateName(gate.payment.state) }}</dd>
            </template>
            <template v-if="gate.release">
                <dt>{{ $tc('ld-ordo.payment.release') }}</dt>
                <dd>{{ byLine(gate.release) }}<div v-if="gate.release.reason" class="lo-muted">{{ gate.release.reason }}</div></dd>
            </template>
            <template v-if="gate.markedPaid">
                <dt>{{ $tc('ld-ordo.payment.markedPaid') }}</dt>
                <dd>{{ byLine(gate.markedPaid) }}<div v-if="gate.markedPaid.reason" class="lo-muted">{{ gate.markedPaid.reason }}</div></dd>
            </template>
            <template v-if="gate.withdrawal && !gate.release">
                <dt>{{ $tc('ld-ordo.payment.withdrawal') }}</dt>
                <dd>{{ byLine(gate.withdrawal) }}<div v-if="gate.withdrawal.reason" class="lo-muted">{{ gate.withdrawal.reason }}</div></dd>
            </template>
            <template v-if="reminder && gate.payment">
                <dt>{{ $tc('ld-ordo.payment.reminderLevel') }}</dt>
                <dd>
                    {{ reminderLevelText }}
                    <div class="lo-muted">{{ $tc(reminder.automatic ? 'ld-ordo.payment.automaticOn' : 'ld-ordo.payment.automaticOff') }}</div>
                </dd>
                <dt>{{ $tc('ld-ordo.payment.reminderNext') }}</dt>
                <dd>{{ reminderNextText }}</dd>
            </template>
        </dl>

        <div v-if="gate.release && !gate.withdrawable && gate.blockingPositions?.length" class="lo-payment-gate__blocking">
            <mt-banner variant="info">
                {{ $tc('ld-ordo.payment.blocking') }}
                <ul>
                    <li v-for="position in gate.blockingPositions" :key="position.positionId">
                        „{{ position.label }}“ – {{ stateNames[position.state] || position.state }}
                    </li>
                </ul>
            </mt-banner>
        </div>

        <mt-banner v-if="!canRelease && visibleActions.length" variant="info" class="lo-payment-gate__noright">
            {{ $tc('ld-ordo.payment.noRight') }}
        </mt-banner>

        <div v-if="visibleActions.length" class="lo-payment-gate__buttons">
            <span v-for="action in visibleActions" :key="action.key" class="lo-payment-gate__button">
                <span v-tooltip="{ message: action.tooltip || '', disabled: !action.tooltip }">
                    <mt-button
                        :variant="action.primary ? 'primary' : 'secondary'"
                        size="small"
                        :disabled="!canRelease || isBusy || action.disabled"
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
</mt-card>`,inject:["acl"],mixins:[d.getByName("notification")],emits:["changed"],props:{ordoOrderId:{type:String,required:!0},orderDate:{type:String,default:null},stateNames:{type:Object,default:()=>({})}},data(){return{gate:null,loadError:!1,pending:null,reason:"",isBusy:!1}},computed:{canRelease(){return this.acl.can("ld_ordo.payment_release")},reminder(){var t;return((t=this.gate)==null?void 0:t.reminder)||null},paymentDone(){var t,e;return s.includes((e=(t=this.gate)==null?void 0:t.payment)==null?void 0:e.state)},waitingSince(){var e,a;const t=(a=(e=this.gate)==null?void 0:e.withdrawal)==null?void 0:a.at;return t&&(!this.orderDate||t>this.orderDate)?t:this.orderDate},statusState(){return this.gate.payment?this.gate.cleared?"ok":"warn":"off"},statusLabel(){if(!this.gate.payment)return this.$tc("ld-ordo.payment.stateUnknown");if(!this.gate.cleared)return this.$tc("ld-ordo.payment.waiting",0,{since:this.formatDate(this.waitingSince)});const t=`ld-ordo.payment.reasons.${this.gate.reason}`;return this.$tc("ld-ordo.payment.cleared",0,{reason:this.$te(t)?this.$tc(t):this.gate.reason||"",at:this.formatDate(this.gate.at)})},reminderLevelText(){var e;const t=((e=this.reminder)==null?void 0:e.level)||0;return t?this.$tc(`ld-ordo.payment.level${t>=2?2:1}`,0,{at:this.formatDateTime(this.reminder.lastAt)}):this.$tc("ld-ordo.payment.levelNone")},reminderNextText(){var e,a;const t=(e=this.reminder)==null?void 0:e.next;return t?this.$tc(t.level>=2?"ld-ordo.payment.nextFinal":"ld-ordo.payment.nextFirst",0,{at:this.formatDateTime(t.dueAt)}):this.gate.cleared?this.$tc("ld-ordo.payment.nextNoneCleared"):(((a=this.reminder)==null?void 0:a.level)||0)>=2?this.$tc("ld-ordo.payment.nextNoneFinal"):this.$tc("ld-ordo.payment.nextNone")},visibleActions(){const t=this.gate;if(!(t!=null&&t.payment))return[];const e=this.canRelease?null:this.$tc("sw-privileges.tooltip.warning"),a=[];if(t.cleared||a.push({key:"release",primary:!0,tooltip:e}),t.release){const i=!t.withdrawable;a.push({key:"withdraw",disabled:i,tooltip:e||(i?this.$tc("ld-ordo.payment.withdrawBlocked",0,{positions:this.blockingText}):null)})}return this.paymentDone||a.push({key:"markPaid",tooltip:e}),t.cleared||a.push({key:"remind",tooltip:e}),this.paymentDone||a.push({key:"resendInfo",tooltip:e}),a},blockingText(){var t;return(((t=this.gate)==null?void 0:t.blockingPositions)||[]).map(e=>`„${e.label}“`).join(", ")},pendingAction(){return o[this.pending]||{}},canSubmit(){return!this.isBusy&&!!this.pending&&(!this.pendingAction.reasonRequired||this.reason.trim()!=="")},httpClient(){return Shopware.Application.getContainer("init").httpClient},headers(){return{Authorization:`Bearer ${Shopware.Service("loginService").getToken()}`}},baseUrl(){return`/_action/ld-ordo/order/${this.ordoOrderId}/payment`}},watch:{ordoOrderId(){this.load()}},created(){this.load()},methods:{async load(){this.loadError=!1;try{const{data:t}=await this.httpClient.get(this.baseUrl,{headers:this.headers});this.gate=t}catch{this.loadError=!0}},open(t){this.canRelease&&(this.reason="",this.pending=t)},close(){this.isBusy||(this.pending=null)},async submit(){var e,a,i,r;const t=this.pending;this.isBusy=!0;try{const{data:n}=await this.httpClient.post(`${this.baseUrl}/${o[t].path}`,{reason:this.reason.trim()||null},{headers:this.headers});this.gate=n,this.pending=null,this.createNotificationSuccess({message:this.$tc(`ld-ordo.payment.actions.${t}.done`)}),this.$emit("changed")}catch(n){this.createNotificationError({message:((r=(i=(a=(e=n==null?void 0:n.response)==null?void 0:e.data)==null?void 0:a.errors)==null?void 0:i[0])==null?void 0:r.detail)||this.$tc("ld-ordo.payment.error")})}finally{this.isBusy=!1}},paymentStateName(t){const e=`ld-ordo.payment.states.${t}`;return this.$te(e)?this.$tc(e):t||"–"},byLine(t){return this.$tc("ld-ordo.payment.byLine",0,{at:this.formatDateTime(t.at),user:t.userName||this.$tc("ld-ordo.detail.automatic")})},formatDate(t){return t?Shopware.Utils.format.date(t,{hour:void 0,minute:void 0}):"–"},formatDateTime(t){return t?Shopware.Utils.format.date(t):"–"}}};export{l as default};
