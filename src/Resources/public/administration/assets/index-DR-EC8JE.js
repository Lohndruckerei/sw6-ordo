import{p as h,A as k}from"./ld-ordo-CJw-8I5Z.js";const{Mixin:u}=Shopware,{Criteria:a}=Shopware.Data,y={template:`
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
                <span v-tooltip="{ message: $tc('sw-privileges.tooltip.warning'), disabled: canHandle(task) }">
                    <mt-button size="small" variant="primary" :disabled="!canHandle(task)" @click="openAction(task, 'done')">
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
</div>`,inject:["repositoryFactory","acl"],mixins:[u.getByName("notification"),u.getByName("lo-edit")],emits:["open","changed"],props:{area:{type:String,required:!0}},data(){return{tasks:[],pending:null,reason:"",until:null,isBusy:!1}},computed:{hasContactButtons(){return Shopware.Component.getComponentRegistry().has("lo-contact-buttons")&&Shopware.Service("acl").can("order:read")},repository(){return this.repositoryFactory.create("ld_ordo_task")},canSubmit(){return this.isBusy||!this.pending?!1:this.pending.mode==="done"?!0:!!this.until&&new Date(this.until)>new Date&&this.reason.trim()!==""}},watch:{area(){this.load()}},created(){this.load()},methods:{async load(){const t=new a(1,50);t.addFilter(a.equals("status","open")),t.addFilter(a.multi("OR",[a.equals("snoozedUntil",null),a.range("snoozedUntil",{lte:new Date().toISOString()})])),this.area!=="chef"&&t.addFilter(a.equals("area",this.area)),t.addAssociation("ordoOrder.order"),t.addAssociation("position.orderLineItem"),t.addSorting(a.sort("createdAt","ASC"));try{this.tasks=[...await this.repository.search(t)]}catch{this.tasks=[]}},canHandle(t){var s;const e=(s=k[t.area])==null?void 0:s.privilege;return this.loCanEdit&&(this.acl.can("ld_ordo.editor")||!!e&&this.acl.can(e))},typeLabel(t){const e=`ld-ordo.tasks.types.${t.type}`;return this.$te(e)?this.$tc(e):t.type},reference(t){var s,i,n;const e=((i=(s=t.ordoOrder)==null?void 0:s.order)==null?void 0:i.orderNumber)||((n=t.data)==null?void 0:n.orderNumber)||"";return t.position?h(t.position,e):e},detail(t){const e=t.data||{};if(t.type==="number_range_full")return`${this.$tc("ld-ordo.taskList.numberRangeFull",0,{year:e.year??"–",lastValue:e.lastValue??"–"})} · `;const s=e.supplier||e.message||e.errorText||"";return s?`${s} · `:""},openAction(t,e){if(!this.canHandle(t))return;const s=new Date;s.setDate(s.getDate()+1),s.setHours(8,0,0,0),this.reason="",this.until=e==="snooze"?s.toISOString():null,this.pending={task:t,mode:e}},close(){this.isBusy||(this.pending=null)},async submit(){var r,l,d,c,p;const{task:t,mode:e}=this.pending,s=Shopware.Application.getContainer("init").httpClient,i={Authorization:`Bearer ${Shopware.Service("loginService").getToken()}`},n=e==="snooze"?{until:new Date(this.until).toISOString(),reason:this.reason.trim()}:{reason:this.reason.trim()||null};this.isBusy=!0;try{await s.post(`/_action/ld-ordo/task/${t.id}/${e}`,n,{headers:i}),this.createNotificationSuccess({message:this.$tc(`ld-ordo.taskList.${e}Done`)}),this.pending=null,await this.load(),this.$emit("changed")}catch(o){const m=(r=o==null?void 0:o.response)==null?void 0:r.status;this.createNotificationError({message:m===403?this.$tc("ld-ordo.taskList.error403"):((p=(c=(d=(l=o==null?void 0:o.response)==null?void 0:l.data)==null?void 0:d.errors)==null?void 0:c[0])==null?void 0:p.detail)||this.$tc("ld-ordo.taskList.error")})}finally{this.isBusy=!1}},formatDateTime(t){return t?Shopware.Utils.format.date(t):"–"}}};export{y as default};
