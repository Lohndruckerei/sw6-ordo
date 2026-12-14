import{p as h,A as g,D as k}from"./ld-ordo-BS8QIBsb.js";const{Mixin:u}=Shopware,{Criteria:r}=Shopware.Data,f={template:`
<div v-if="tasks.length" class="lo-task-list">
    <h3 class="lo-task-list__title">
        <mt-icon name="regular-exclamation-triangle" size="16px" />
        {{ $tc('ld-ordo.taskList.title', tasks.length, { count: tasks.length }) }}
        <sw-help-text :text="$tc('ld-ordo.taskList.help')" />
    </h3>
    <ul class="lo-task-list__items">
        <li v-for="task in tasks" :key="task.id" class="lo-task-list__item">
            <div class="lo-task-list__text">
                <strong>{{ typeLabel(task) }}</strong>
                <div class="ldd-muted">
                    <template v-if="reference(task)">
                        <a v-if="task.ordoOrderId" href="#" @click.prevent="$emit('open', { ordoOrderId: task.ordoOrderId, positionId: task.positionId })">{{ reference(task) }}</a>
                        <span v-else>{{ reference(task) }}</span> ·
                    </template>
                    <template v-else>{{ $tc('ld-ordo.taskList.noOrder') }} · </template>
                    {{ detail(task) }}{{ $tc('ld-ordo.taskList.since', 0, { date: formatDateTime(task.createdAt) }) }}
                </div>
            </div>
            <div class="lo-task-list__buttons">
                <!-- ab 1.25 (5.16.3, E17): Kunde zur Aufgabe per Mail/Telefon -->
                <lo-contact-buttons v-if="hasContactButtons && task.ordoOrder?.orderId" compact :order-id="task.ordoOrder.orderId" :line-item-id="task.position?.orderLineItemId || null" />
                <!-- Welle 1 O9: Rechnung erneut erstellen; die Aufgabe schließt dann von selbst -->
                <mt-button
                    v-if="task.type === 'invoice_failed' && canHandle(task) && task.ordoOrderId"
                    size="small"
                    variant="primary"
                    :is-loading="retrying === task.id"
                    @click="retryInvoice(task)"
                >
                    {{ $tc('ld-ordo.taskList.retryInvoice') }}
                </mt-button>
                <span v-tooltip="{ message: $tc('sw-privileges.tooltip.warning'), disabled: canHandle(task) }">
                    <mt-button size="small" :variant="task.type === 'invoice_failed' ? 'secondary' : 'primary'" :disabled="!canHandle(task)" @click="openAction(task, 'done')">
                        {{ $tc('ld-ordo.taskList.done') }}
                    </mt-button>
                </span>
                <span v-tooltip="{ message: $tc('sw-privileges.tooltip.warning'), disabled: canHandle(task) }">
                    <mt-button size="small" variant="secondary" :disabled="!canHandle(task)" @click="openAction(task, 'snooze')">
                        {{ $tc('ld-ordo.taskList.snooze') }}
                    </mt-button>
                </span>
            </div>
        </li>
    </ul>

    <sw-modal
        v-if="pending"
        :title="$tc('ld-ordo.taskList.' + pending.mode + 'Title')"
        variant="small"
        @modal-close="close"
    >
        <p><strong>{{ typeLabel(pending.task) }}</strong></p>
        <p>{{ $tc('ld-ordo.taskList.' + pending.mode + 'Text') }}</p>
        <mt-datepicker
            v-if="pending.mode === 'snooze'"
            v-model="until"
            date-type="datetime"
            :format="dateInputFormat + ' HH:mm'"
            :label="$tc('ld-ordo.taskList.until')"
            :help-text="$tc('ld-ordo.taskList.untilHelp')"
            required
        />
        <mt-textarea
            v-model="reason"
            :label="$tc(pending.mode === 'snooze' ? 'ld-ordo.taskList.reasonRequired' : 'ld-ordo.taskList.reasonOptional')"
            :help-text="$tc('ld-ordo.taskList.' + pending.mode + 'ReasonHelp')"
            :placeholder="$tc('ld-ordo.taskList.' + pending.mode + 'ReasonPlaceholder')"
            :required="pending.mode === 'snooze'"
        />
        <template #modal-footer>
            <mt-button variant="secondary" size="small" @click="close">{{ $tc('global.default.cancel') }}</mt-button>
            <mt-button variant="primary" size="small" :disabled="!canSubmit" :is-loading="isBusy" @click="submit">
                {{ $tc('ld-ordo.taskList.' + pending.mode) }}
            </mt-button>
        </template>
    </sw-modal>
</div>`,inject:["repositoryFactory","acl"],mixins:[u.getByName("notification"),u.getByName("lo-edit")],emits:["open","changed"],props:{area:{type:String,required:!0}},data(){return{tasks:[],pending:null,reason:"",until:null,isBusy:!1,retrying:null}},computed:{dateInputFormat(){return k},hasContactButtons(){return Shopware.Component.getComponentRegistry().has("lo-contact-buttons")&&Shopware.Service("acl").can("order:read")},repository(){return this.repositoryFactory.create("ld_ordo_task")},canSubmit(){return this.isBusy||!this.pending?!1:this.pending.mode==="done"?!0:!!this.until&&new Date(this.until)>new Date&&this.reason.trim()!==""}},watch:{area(){this.load()}},created(){this.load()},methods:{async load(){const t=new r(1,50);t.addFilter(r.equals("status","open")),t.addFilter(r.multi("OR",[r.equals("snoozedUntil",null),r.range("snoozedUntil",{lte:new Date().toISOString()})])),this.area!=="chef"&&t.addFilter(r.equals("area",this.area)),t.addAssociation("ordoOrder.order"),t.addAssociation("position.orderLineItem"),t.addSorting(r.sort("createdAt","ASC"));try{this.tasks=[...await this.repository.search(t)]}catch{this.tasks=[]}},canHandle(t){var s;const e=(s=g[t.area])==null?void 0:s.privilege;return this.loCanEdit&&(this.acl.can("ld_ordo.editor")||!!e&&this.acl.can(e))},typeLabel(t){const e=`ld-ordo.tasks.types.${t.type}`;return this.$te(e)?this.$tc(e):t.type},reference(t){var s,a,o;const e=((a=(s=t.ordoOrder)==null?void 0:s.order)==null?void 0:a.orderNumber)||((o=t.data)==null?void 0:o.orderNumber)||"";return t.position?h(t.position,e):e},detail(t){const e=t.data||{};if(t.type==="number_range_full")return`${this.$tc("ld-ordo.taskList.numberRangeFull",0,{year:e.year??"–",lastValue:e.lastValue??"–"})} · `;const s=e.supplier||e.message||e.errorText||"";return s?`${s} · `:""},openAction(t,e){if(!this.canHandle(t))return;const s=new Date;s.setDate(s.getDate()+1),s.setHours(8,0,0,0),this.reason="",this.until=e==="snooze"?s.toISOString():null,this.pending={task:t,mode:e}},close(){this.isBusy||(this.pending=null)},async submit(){var d,l,c,i,p;const{task:t,mode:e}=this.pending,s=Shopware.Application.getContainer("init").httpClient,a={Authorization:`Bearer ${Shopware.Service("loginService").getToken()}`},o=e==="snooze"?{until:new Date(this.until).toISOString(),reason:this.reason.trim()}:{reason:this.reason.trim()||null};this.isBusy=!0;try{await s.post(`/_action/ld-ordo/task/${t.id}/${e}`,o,{headers:a}),this.createNotificationSuccess({message:this.$tc(`ld-ordo.taskList.${e}Done`)}),this.pending=null,await this.load(),this.$emit("changed")}catch(n){const m=(d=n==null?void 0:n.response)==null?void 0:d.status;this.createNotificationError({message:m===403?this.$tc("ld-ordo.taskList.error403"):((p=(i=(c=(l=n==null?void 0:n.response)==null?void 0:l.data)==null?void 0:c.errors)==null?void 0:i[0])==null?void 0:p.detail)||this.$tc("ld-ordo.taskList.error")})}finally{this.isBusy=!1}},async retryInvoice(t){var a,o,d,l,c;const e=Shopware.Application.getContainer("init").httpClient,s={Authorization:`Bearer ${Shopware.Service("loginService").getToken()}`};this.retrying=t.id;try{const{data:i}=await e.post(`/_action/ld-ordo/order/${t.ordoOrderId}/invoice/retry`,{},{headers:s});i!=null&&i.invoiceDocumentId?this.createNotificationSuccess({message:i.message||this.$tc("ld-ordo.taskList.retryInvoiceDone")}):this.createNotificationError({message:this.$tc("ld-ordo.taskList.retryInvoiceFailed")}),await this.load(),this.$emit("changed")}catch(i){this.createNotificationError({message:((a=i==null?void 0:i.response)==null?void 0:a.status)===403?this.$tc("ld-ordo.taskList.error403"):((c=(l=(d=(o=i==null?void 0:i.response)==null?void 0:o.data)==null?void 0:d.errors)==null?void 0:l[0])==null?void 0:c.detail)||this.$tc("ld-ordo.taskList.error")})}finally{this.retrying=null}},formatDateTime(t){return t?Shopware.Utils.format.date(t):"–"}}};export{f as default};
