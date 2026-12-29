import{f as d,g as l,J as c,y as m}from"./ld-ordo-Dr5lztpI.js";const{Mixin:o}=Shopware,r={release:{path:"release"},withdraw:{path:"withdraw",critical:!0}},p=["paid","authorized","refunded_partially"],g={template:`
<mt-card :title="$tc('ld-ordo.payment.title')" position-identifier="lo-payment-gate" class="lo-payment-gate">
    <!-- Welle 5: Erklärung zum Zahlungstor steht eingeklappt im Abschnitt „Hilfe“ der Akte (DESIGN.md 7.31).
         G9 (Gesamttest 25.12.): Titel „Zahlung vor Produktion“ (Umgebung 27.12.), damit der Hinweis auf Pecunias Karte „Zahlung“ nicht auf diese Karte selbst zeigt -->

    <p class="ldd-muted lo-payment-gate__hint">{{ $tc('ld-ordo.payment.moreOnCard') }}</p>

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
        </dl>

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

        <mt-banner v-if="gate.payment && !paymentDone && !canRelease && (!gate.cleared || gate.release)" variant="info" class="lo-payment-gate__noright">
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
        <mt-textarea
            v-model="reason"
            :label="$tc('ld-ordo.payment.reasonRequired')"
            :help-text="$tc('ld-ordo.payment.actions.' + pending + '.reasonHelp')"
            :placeholder="$tc('ld-ordo.payment.actions.' + pending + '.reasonPlaceholder')"
            required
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
</mt-card>`,inject:["acl"],mixins:[o.getByName("notification"),o.getByName("lo-edit")],emits:["changed"],props:{ordoOrderId:{type:String,required:!0},orderDate:{type:String,default:null},stateNames:{type:Object,default:()=>({})},positionNumbers:{type:Object,default:()=>({})}},data(){return{gate:null,loadError:!1,pending:null,reason:"",isBusy:!1}},computed:{canRelease(){return this.loCanEdit&&this.acl.can("ld_ordo.payment_release")},paymentDone(){var t,e;return p.includes((e=(t=this.gate)==null?void 0:t.payment)==null?void 0:e.state)},waitingSince(){return this.orderDate},statusState(){return this.gate.payment?this.gate.cleared?"ok":"warn":"off"},statusLabel(){if(!this.gate.payment)return this.$tc("ld-ordo.payment.stateUnknown");if(!this.gate.cleared)return this.$tc("ld-ordo.payment.waiting",0,{since:this.formatDate(this.waitingSince)});const t=`ld-ordo.payment.reasons.${this.gate.reason}`;return this.$tc("ld-ordo.payment.cleared",0,{reason:this.$te(t)?this.$tc(t):this.gate.reason||"",at:this.formatDate(this.gate.at)})},visibleActions(){const t=this.gate;if(!(t!=null&&t.payment))return[];if(!this.canRelease)return[];const e=[];if(t.cleared||e.push({key:"release",primary:!0}),t.release){const a=!t.withdrawable;e.push({key:"withdraw",disabled:a,tooltip:a?this.$tc("ld-ordo.payment.withdrawBlocked",0,{positions:this.blockingText}):null})}return e},blockingText(){var t;return(((t=this.gate)==null?void 0:t.blockingPositions)||[]).map(e=>[this.positionNumbers[e.lineItemId],`„${e.label}“`].filter(Boolean).join(" ")).join(", ")},pendingAction(){return r[this.pending]||{}},canSubmit(){return!this.isBusy&&!!this.pending&&this.reason.trim()!==""},httpClient(){return Shopware.Application.getContainer("init").httpClient},headers(){return m()},baseUrl(){return`/_action/ld-ordo/order/${this.ordoOrderId}/payment`}},watch:{ordoOrderId(){this.load()}},created(){this.load()},methods:{async load(){this.loadError=!1;try{const{data:t}=await this.httpClient.get(this.baseUrl,{headers:this.headers});this.gate=t}catch{this.loadError=!0}},open(t){this.visibleActions.some(e=>e.key===t&&!e.disabled)&&(this.reason="",this.pending=t)},close(){this.isBusy||(this.pending=null)},async submit(){var e,a,n,s;const t=this.pending;this.isBusy=!0;try{const{data:i}=await this.httpClient.post(`${this.baseUrl}/${r[t].path}`,{reason:this.reason.trim()},{headers:this.headers});this.gate=i,this.pending=null,this.createNotificationSuccess({message:this.$tc(`ld-ordo.payment.actions.${t}.done`)}),c(),this.$emit("changed")}catch(i){this.createNotificationError({message:((s=(n=(a=(e=i==null?void 0:i.response)==null?void 0:e.data)==null?void 0:a.errors)==null?void 0:n[0])==null?void 0:s.detail)||this.$tc("ld-ordo.payment.error")})}finally{this.isBusy=!1}},paymentStateName(t){const e=`ld-ordo.payment.states.${t}`;return this.$te(e)?this.$tc(e):t||"–"},byLine(t){return this.$tc("ld-ordo.payment.byLine",0,{at:this.formatDateTime(t.at),user:t.userName||this.$tc("ld-ordo.detail.automatic")})},formatDate(t){return t?l(t):"–"},formatDateTime(t){return t?d(t):"–"}}};export{g as default};
