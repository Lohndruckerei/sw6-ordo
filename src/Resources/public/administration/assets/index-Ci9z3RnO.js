import{f as c,y as l,n as h}from"./ld-ordo-DrACa258.js";function u(t,e="de-DE"){return t?typeof t=="string"?t:t[e]||t["de-DE"]||t["en-GB"]||Object.values(t)[0]||"":""}function p(t,e){return!t||t.state==="withdrawn"?"withdrawn":t.decision==="surcharge"?"surcharge":t.state==="decided"&&e?"invoice":null}function m(t){return!t||t.state==="withdrawn"?{state:"off",key:"withdrawn"}:t.state==="open"||!t.decision?{state:"warn",key:"open"}:{state:"ok",key:t.decision}}function v(t,{positionId:e=null,deviationId:i=null}={}){return(t||[]).filter(d=>d.state!=="withdrawn"&&(!i||d.id===i)&&(!e||d.positionId===e))}function f(t,e,i,d){const o={decision:e},a=String(i??"").trim();a&&a!==t.customerText&&(o.customerText=a.slice(0,500));const r=String(d??"").trim();return r&&(o.reason=r.slice(0,1e3)),o}const{Mixin:g}=Shopware,s=new Map,x=1e4,n="lo-deviations-changed",w={template:`
<div v-if="shown.length" class="lo-position-deviations" :class="{ 'is--compact': compact }">
    <div v-for="deviation in shown" :key="deviation.id" class="lo-position-deviations__item">
        <div class="lo-position-deviations__head">
            <ldd-chip color="c3" icon="regular-exclamation-triangle" :label="$tc('ld-ordo.deviation.chip')" :title="$tc('ld-ordo.deviation.flagHelp')" />
            <span class="lo-position-deviations__what">
                <strong>{{ text(deviation.label) }}:</strong>
                {{ text(deviation.ordered) }} → <strong>{{ text(deviation.changed) }}</strong>
            </span>
            <ldd-status :state="stateOf(deviation).state" :label="$tc('ld-ordo.deviation.state.' + stateOf(deviation).key)" />
        </div>
        <p class="ldd-muted lo-position-deviations__meta">
            {{ $tc('ld-ordo.deviation.reported', 0, { who: deviation.reportedBy?.name || $tc('ld-ordo.detail.automatic'), at: dateTime(deviation.reportedAt) }) }}
            <template v-if="deviation.decidedAt"> · {{ $tc('ld-ordo.deviation.decided', 0, { who: deviation.decidedBy?.name || '–', at: dateTime(deviation.decidedAt) }) }}</template>
            <template v-if="deviation.reason"> · {{ deviation.reason }}</template>
        </p>

        <mt-text-field
            v-model="drafts[deviation.id].text"
            class="lo-position-deviations__text"
            :label="$tc('ld-ordo.deviation.text')"
            :help-text="$tc('ld-ordo.deviation.textHelp')"
            :maxlength="500"
            :disabled="!canAct(deviation)"
        />
        <mt-text-field
            v-if="canAct(deviation)"
            v-model="drafts[deviation.id].reason"
            class="lo-position-deviations__reason"
            :label="$tc('ld-ordo.deviation.reason')"
            :help-text="$tc('ld-ordo.deviation.reasonHelp')"
            :maxlength="1000"
        />

        <div class="lo-position-deviations__buttons" role="group" :aria-label="$tc('ld-ordo.deviation.choose')">
            <span v-tooltip="{ message: blockedTooltip(deviation), disabled: !blockedTooltip(deviation), showOnDisabledElements: true }">
                <mt-button
                    size="small"
                    :variant="isCurrent(deviation, 'notice') ? 'primary' : 'secondary'"
                    :disabled="!canAct(deviation) || busy === deviation.id"
                    :aria-pressed="isCurrent(deviation, 'notice') ? 'true' : 'false'"
                    @click="decide(deviation, 'notice')"
                >
                    <mt-icon name="regular-file-text" size="12px" />
                    {{ $tc('ld-ordo.deviation.decisions.notice') }}
                </mt-button>
            </span>
            <span v-tooltip="{ message: chargeTooltip(deviation), disabled: !chargeTooltip(deviation), showOnDisabledElements: true }">
                <mt-button
                    size="small"
                    :variant="isCurrent(deviation, 'surcharge') ? 'primary' : 'secondary'"
                    :disabled="!!chargeTooltip(deviation) || busy === deviation.id"
                    :aria-pressed="isCurrent(deviation, 'surcharge') ? 'true' : 'false'"
                    @click="openCharge(deviation)"
                >
                    <mt-icon name="regular-receipt" size="12px" />
                    {{ $tc('ld-ordo.deviation.decisions.surcharge') }}
                </mt-button>
            </span>
            <span v-tooltip="{ message: blockedTooltip(deviation), disabled: !blockedTooltip(deviation), showOnDisabledElements: true }">
                <mt-button
                    size="small"
                    :variant="isCurrent(deviation, 'silent') ? 'primary' : 'secondary'"
                    :disabled="!canAct(deviation) || busy === deviation.id"
                    :aria-pressed="isCurrent(deviation, 'silent') ? 'true' : 'false'"
                    @click="decide(deviation, 'silent')"
                >
                    <mt-icon name="regular-eye-slash" size="12px" />
                    {{ $tc('ld-ordo.deviation.decisions.silent') }}
                </mt-button>
            </span>
            <sw-help-text :text="$tc('ld-ordo.deviation.choiceHelp')" />
        </div>
        <p v-if="lockText(deviation)" class="ldd-muted lo-position-deviations__lock">
            <mt-icon name="regular-lock" size="12px" /> {{ lockText(deviation) }}
        </p>
        <p v-else-if="invoiceExists" class="ldd-muted lo-position-deviations__lock">{{ $tc('ld-ordo.deviation.invoiceHint') }}</p>
    </div>

    <lo-order-charges
        v-if="charging"
        dialog-only
        :ordo-order-id="ordoOrderId"
        :preset="charging"
        @changed="onCharged"
        @close="charging = null"
    />
</div>`,inject:{acl:"acl",lddWorkspace:{default:null}},mixins:[g.getByName("notification")],emits:["changed","loaded"],props:{ordoOrderId:{type:String,required:!0},positionId:{type:String,required:!1,default:null},deviationId:{type:String,required:!1,default:null},compact:{type:Boolean,required:!1,default:!1}},data(){return{list:[],invoiceExists:!1,drafts:{},busy:null,charging:null}},computed:{locale(){var t;return((t=Shopware.Store.get("session"))==null?void 0:t.currentLocale)||"de-DE"},shown(){return v(this.list,{positionId:this.positionId,deviationId:this.deviationId})},readOnly(){return!!this.lddWorkspace&&this.lddWorkspace.canEdit===!1},mayDecide(){return!this.readOnly&&["ld_ordo.service","ld_ordo.editor","ld_ordo.chef"].some(t=>this.acl.can(t))},mayCharge(){return!this.readOnly&&(this.acl.isAdmin()||this.acl.can("ld_ordo.charge"))},http(){return Shopware.Application.getContainer("init").httpClient}},watch:{ordoOrderId(){this.load()}},created(){this.load(),window.addEventListener(n,this.onOtherChanged)},beforeUnmount(){window.removeEventListener(n,this.onOtherChanged)},methods:{async load(t=!1){const e=this.ordoOrderId,i=s.get(e);(t||!i||Date.now()-i.at>x)&&s.set(e,{at:Date.now(),promise:this.http.get(`/_action/ld-ordo/order/${e}/deviations`,{headers:l()}).then(o=>o.data||{})});try{const o=await s.get(e).promise;this.list=o.deviations||[],this.invoiceExists=!!o.invoiceExists}catch{s.delete(e),this.list=[]}const d={};this.list.forEach(o=>{const a=this.drafts[o.id];d[o.id]=a&&a.base===o.customerText?a:{text:o.customerText||"",reason:"",base:o.customerText}}),this.drafts=d,this.$emit("loaded",{count:this.shown.length})},onOtherChanged(t){var e,i;((e=t.detail)==null?void 0:e.ordoOrderId)===this.ordoOrderId&&((i=t.detail)==null?void 0:i.source)!==this&&this.load()},async afterChange(){s.delete(this.ordoOrderId),await this.load(!0),window.dispatchEvent(new CustomEvent(n,{detail:{ordoOrderId:this.ordoOrderId,source:this}})),this.$emit("changed")},text(t){return u(t,this.locale)},stateOf(t){return m(t)},isCurrent(t,e){return t.state==="decided"&&t.decision===e},lock(t){return p(t,this.invoiceExists)},lockText(t){const e=this.lock(t);return e?this.$tc(`ld-ordo.deviation.locked.${e}`):""},canAct(t){return this.mayDecide&&!this.lock(t)},blockedTooltip(t){return this.mayDecide?this.lockText(t):this.$tc("ld-ordo.deviation.noRight")},chargeTooltip(t){return this.mayCharge?this.lock(t)?this.lockText(t):this.invoiceExists?this.$tc("ld-ordo.charges.invoiceExists"):"":this.$tc("ld-ordo.charges.right")},async decide(t,e){if(!this.canAct(t)||this.busy)return;const i=this.drafts[t.id]||{};this.busy=t.id;try{await this.http.post(`/_action/ld-ordo/deviation/${t.id}/decide`,f(t,e,i.text,i.reason),{headers:l()}),this.createNotificationSuccess({message:this.$tc(`ld-ordo.deviation.done.${e}`)}),await this.afterChange()}catch(d){this.createNotificationError({message:h(d,this.$tc("ld-ordo.deviation.error"))})}finally{this.busy=null}},openCharge(t){var i;if(this.chargeTooltip(t))return;const e=String(((i=this.drafts[t.id])==null?void 0:i.text)||t.customerText||"").trim();this.charging={kind:"deviation",label:e.slice(0,255),lineItemId:t.lineItemId||null,deviationId:t.id}},async onCharged(){await this.afterChange()},dateTime(t){return t?c(t):"–"}}};export{w as default};
