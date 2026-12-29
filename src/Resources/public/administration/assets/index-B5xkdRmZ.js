import{f as k,y as m,G as g,I as f,x as v}from"./ld-ordo-Dr5lztpI.js";import{o as b}from"./move-s6F9edQ4.js";import{h as I,b as y}from"./toolbox-c40IBtle.js";const{Mixin:u}=Shopware,{Criteria:i}=Shopware.Data,L={template:`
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
                <ldd-move-note v-if="task.moveIn" :move-in="task.moveIn" />
                <lo-position-deviations
                    v-if="task.type === 'deviation' && task.ordoOrderId && task.data?.deviationId"
                    :ordo-order-id="task.ordoOrderId"
                    :deviation-id="task.data.deviationId"
                    compact
                    @changed="onDeviationChanged"
                />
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
                <!-- A1 „ein Schritt, ein Knopf“ (Testtag 20.12.): Neuproduktion anstoßen führt in die Akte an die Reklamation;
                     die Aufgabe schließt der Server, sobald der Ersatz angefordert ist -->
                <mt-button
                    v-if="isReplacementStart(task) && task.ordoOrderId && canHandle(task)"
                    size="small"
                    variant="primary"
                    @click="$emit('open', { ordoOrderId: task.ordoOrderId, positionId: task.positionId, complaintId: task.data?.complaintId || null })"
                >
                    <mt-icon name="regular-long-arrow-right" size="12px" />
                    {{ $tc('ld-ordo.taskList.startReplacement') }}
                </mt-button>
                <span v-tooltip="{ message: $tc('sw-privileges.tooltip.warning'), disabled: canHandle(task) }">
                    <mt-button size="small" :variant="task.type === 'invoice_failed' || isReplacementStart(task) ? 'secondary' : 'primary'" :disabled="!canHandle(task)" @click="openAction(task, 'done')">
                        {{ $tc('ld-ordo.taskList.done') }}
                    </mt-button>
                </span>
                <span v-tooltip="{ message: $tc('sw-privileges.tooltip.warning'), disabled: canHandle(task) }">
                    <mt-button size="small" variant="secondary" :disabled="!canHandle(task)" @click="openAction(task, 'snooze')">
                        {{ $tc('ld-ordo.taskList.snooze') }}
                    </mt-button>
                </span>
                <!-- 1.53.7 (7.53): Werkzeugkasten der Position an fester Stelle (Weiter · Verschieben bzw. Zu mir holen · Zurückgeben).
                     G16 (Gesamttest 25.12.): „Verschieben“ der ganzen Bestellung (level: order, bzw. älterer Server ohne Werkzeugkasten) steht an
                     derselben Stelle, nach „Erledigen“ und „Zurückstellen“ -->
                <ldd-move
                    v-if="!boxOf(task) && moveOf(task)"
                    :level="moveOf(task).level"
                    :position-ids="moveOf(task).positionIds"
                    :order-ids="moveOf(task).orderIds"
                    :labels="moveOf(task).labels"
                    :workspace-id="moveOf(task).workspaceId"
                />
                <ldd-position-tools
                    v-if="boxOf(task)"
                    compact
                    :move="boxOf(task).move"
                    :move-button="boxOf(task).moveButton"
                    :return-button="boxOf(task).returnButton"
                    :move-in="task.moveIn || null"
                />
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
        <ldd-date-field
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
</div>`,inject:["repositoryFactory","acl"],mixins:[u.getByName("notification"),u.getByName("lo-edit")],emits:["open","changed"],props:{area:{type:String,required:!0},workspaceId:{type:String,required:!1,default:null}},data(){return{tasks:[],pending:null,reason:"",until:null,isBusy:!1,retrying:null}},computed:{hasContactButtons(){return Shopware.Component.getComponentRegistry().has("lo-contact-buttons")&&Shopware.Service("acl").can("order:read")},repository(){return this.repositoryFactory.create("ld_ordo_task")},canSubmit(){return this.isBusy||!this.pending?!1:this.pending.mode==="done"?!0:!!this.until&&new Date(this.until)>new Date&&this.reason.trim()!==""}},watch:{area(){this.load()}},created(){this.load(),this.offMoved=b(()=>{this.load(),this.$emit("changed")})},beforeUnmount(){var t;(t=this.offMoved)==null||t.call(this)},methods:{isReplacementStart(t){var e;return t.type==="complaint_execute"&&((e=t.data)==null?void 0:e.step)==="replacement_start"},async load(){const t=new i(1,50);t.addFilter(i.equals("status","open")),t.addFilter(i.multi("OR",[i.equals("snoozedUntil",null),i.range("snoozedUntil",{lte:new Date().toISOString()})])),this.area!=="chef"&&t.addFilter(i.equals("area",this.area)),this.workspaceId&&t.addFilter(i.equals("workspaceId",this.workspaceId)),t.addAssociation("ordoOrder.order"),t.addAssociation("position.orderLineItem"),t.addSorting(i.sort("createdAt","ASC"));try{this.tasks=[...await this.repository.search(t)]}catch{this.tasks=[]}},boxOf(t){return!t.positionId||!I(t)||!this.loCanEdit?null:y(t,{positionId:t.positionId,label:this.reference(t),workspaceId:this.workspaceId||t.workspaceId||null})},moveOf(t){if(!t.moveIn||!this.canHandle(t)||!this.acl.can("ld_ordo.move"))return null;const e=this.reference(t);return t.positionId?{level:"position",positionIds:[t.positionId],orderIds:[],labels:{[t.positionId]:e},workspaceId:this.workspaceId||t.workspaceId||null}:t.ordoOrderId?{level:"order",positionIds:[],orderIds:[t.ordoOrderId],labels:{[t.ordoOrderId]:e},workspaceId:null}:null},async onDeviationChanged(){await this.load(),this.$emit("changed")},canHandle(t){var o;const e=(o=v[t.area])==null?void 0:o.privilege;return this.loCanEdit&&(this.acl.can("ld_ordo.editor")||!!e&&this.acl.can(e))},typeLabel(t){const e=`ld-ordo.tasks.types.${f(t.type,t.data)}`;return this.$te(e)?this.$tc(e):t.type},reference(t){var o,a,r;const e=((a=(o=t.ordoOrder)==null?void 0:o.order)==null?void 0:a.orderNumber)||((r=t.data)==null?void 0:r.orderNumber)||"";return t.position?g(t.position,e):e},detail(t){const e=t.data||{};if(t.type==="number_range_full")return`${this.$tc("ld-ordo.taskList.numberRangeFull",0,{year:e.year??"–",lastValue:e.lastValue??"–"})} · `;const o=e.supplier||e.message||e.text||e.errorText||"";return o?`${o} · `:""},openAction(t,e){if(!this.canHandle(t))return;const o=new Date;o.setDate(o.getDate()+1),o.setHours(8,0,0,0),this.reason="",this.until=e==="snooze"?o.toISOString():null,this.pending={task:t,mode:e}},close(){this.isBusy||(this.pending=null)},async submit(){var d,l,c,s,p;const{task:t,mode:e}=this.pending,o=Shopware.Application.getContainer("init").httpClient,a=m(),r=e==="snooze"?{until:new Date(this.until).toISOString(),reason:this.reason.trim()}:{reason:this.reason.trim()||null};this.isBusy=!0;try{await o.post(`/_action/ld-ordo/task/${t.id}/${e}`,r,{headers:a}),this.createNotificationSuccess({message:this.$tc(`ld-ordo.taskList.${e}Done`)}),this.pending=null,await this.load(),this.$emit("changed")}catch(n){const h=(d=n==null?void 0:n.response)==null?void 0:d.status;this.createNotificationError({message:h===403?this.$tc("ld-ordo.taskList.error403"):((p=(s=(c=(l=n==null?void 0:n.response)==null?void 0:l.data)==null?void 0:c.errors)==null?void 0:s[0])==null?void 0:p.detail)||this.$tc("ld-ordo.taskList.error")})}finally{this.isBusy=!1}},async retryInvoice(t){var a,r,d,l,c;const e=Shopware.Application.getContainer("init").httpClient,o=m();this.retrying=t.id;try{const{data:s}=await e.post(`/_action/ld-ordo/order/${t.ordoOrderId}/invoice/retry`,{},{headers:o});s!=null&&s.invoiceDocumentId?this.createNotificationSuccess({message:s.message||this.$tc("ld-ordo.taskList.retryInvoiceDone")}):this.createNotificationError({message:this.$tc("ld-ordo.taskList.retryInvoiceFailed")}),await this.load(),this.$emit("changed")}catch(s){this.createNotificationError({message:((a=s==null?void 0:s.response)==null?void 0:a.status)===403?this.$tc("ld-ordo.taskList.error403"):((c=(l=(d=(r=s==null?void 0:s.response)==null?void 0:r.data)==null?void 0:d.errors)==null?void 0:l[0])==null?void 0:c.detail)||this.$tc("ld-ordo.taskList.error")})}finally{this.retrying=null}},formatDateTime(t){return t?k(t):"–"}}};export{L as default};
