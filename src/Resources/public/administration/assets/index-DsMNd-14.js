import{Z as u,r as f,K as h,_ as r,$ as n,a0 as b,a1 as $,a2 as v,E as g,P as y,H as a,a3 as x,a4 as T,D as R}from"./ld-ordo-B97_rYlF.js";const{Mixin:I}=Shopware,{Criteria:_}=Shopware.Data,D=["resume","resolve","reopen","decide"],O={template:`
<sw-modal :title="$tc('ld-ordo.complaint.actions.' + action + '.title')" variant="default" @modal-close="$emit('close')">
    <p class="lo-complaint-action__intro">{{ $tc('ld-ordo.complaint.actions.' + action + '.text', 0, { number: complaint.number }) }}</p>

    <template v-if="action === 'notify_supplier' || action === 'supplier_decision'">
        <mt-select
            v-model="form.supplierId"
            :label="$tc('ld-ordo.complaint.fields.supplier')"
            :help-text="$tc('ld-ordo.complaint.fields.supplierHelp')"
            :options="supplierOptions"
            required
        />
    </template>

    <template v-if="action === 'notify_supplier'">
        <mt-select
            v-model="form.mode"
            :label="$tc('ld-ordo.complaint.fields.mode')"
            :help-text="$tc('ld-ordo.complaint.fields.modeHelp')"
            :options="modeOptions"
            required
        />
        <mt-textarea
            v-model="form.note"
            :label="$tc('ld-ordo.complaint.fields.note')"
            :help-text="$tc('ld-ordo.complaint.fields.noteHelp')"
            :placeholder="$tc('ld-ordo.complaint.fields.notePlaceholder')"
        />
    </template>

    <template v-if="action === 'supplier_decision'">
        <mt-select
            v-model="form.result"
            :label="$tc('ld-ordo.complaint.fields.supplierResult')"
            :help-text="$tc('ld-ordo.complaint.fields.supplierResultHelp')"
            :options="resultOptions"
            required
        />
        <mt-textarea
            v-model="form.text"
            :label="$tc('ld-ordo.complaint.fields.supplierText')"
            :help-text="$tc('ld-ordo.complaint.fields.supplierTextHelp')"
            :placeholder="$tc('ld-ordo.complaint.fields.supplierTextPlaceholder')"
            required
        />
        <mt-text-field
            v-model="form.supplierReference"
            :label="$tc('ld-ordo.complaint.fields.supplierReference')"
            :help-text="$tc('ld-ordo.complaint.fields.supplierReferenceHelp')"
            :placeholder="$tc('ld-ordo.complaint.fields.supplierReferencePlaceholder')"
        />
    </template>

    <template v-if="action === 'request_info'">
        <mt-textarea
            v-model="form.message"
            :label="$tc('ld-ordo.complaint.fields.messageToCustomer')"
            :help-text="$tc('ld-ordo.complaint.fields.requestInfoHelp')"
            :placeholder="$tc('ld-ordo.complaint.fields.requestInfoPlaceholder')"
            required
        />
    </template>

    <template v-if="action === 'decide'">
        <mt-select
            v-model="form.resolution"
            :label="$tc('ld-ordo.complaint.fields.resolution')"
            :help-text="$tc('ld-ordo.complaint.fields.resolutionHelp')"
            :options="resolutionOptions"
            required
        />
        <template v-if="form.resolution === 'price_reduction'">
            <mt-select
                v-model="form.amountKind"
                :label="$tc('ld-ordo.complaint.fields.amountKind')"
                :help-text="$tc('ld-ordo.complaint.fields.amountKindHelp')"
                :options="amountKindOptions"
            />
            <mt-number-field
                v-if="form.amountKind !== 'percent'"
                v-model="form.amount"
                :label="$tc('ld-ordo.complaint.fields.amount')"
                :help-text="$tc('ld-ordo.complaint.fields.amountHelp')"
                :min="0"
                :digits="2"
                number-type="float"
            />
            <mt-number-field
                v-else
                v-model="form.percent"
                :label="$tc('ld-ordo.complaint.fields.percent')"
                :help-text="$tc('ld-ordo.complaint.fields.percentHelp')"
                :min="0"
                :max="100"
                :digits="2"
                number-type="float"
            />
        </template>
        <template v-if="form.resolution === 'reproduction'">
            <mt-switch
                v-model="form.startReplacement"
                :label="$tc('ld-ordo.complaint.fields.startReplacement')"
                :help-text="$tc('ld-ordo.complaint.fields.startReplacementHelp')"
            />
            <mt-datepicker
                v-if="form.startReplacement"
                v-model="form.dueDate"
                date-type="date"
                :format="dateInputFormat"
                :placeholder="$tc('ld-ordo.complaint.datePlaceholder')"
                :label="$tc('ld-ordo.complaint.fields.dueDate')"
                :help-text="$tc('ld-ordo.complaint.fields.dueDateHelp')"
                :required="dueRequired"
                :hint="dueHint"
            />
        </template>
        <mt-textarea
            v-model="form.messageToCustomer"
            :label="$tc('ld-ordo.complaint.fields.decisionMessage')"
            :help-text="$tc('ld-ordo.complaint.fields.decisionMessageHelp')"
            :placeholder="$tc('ld-ordo.complaint.fields.decisionMessagePlaceholder')"
        />
    </template>

    <template v-if="action === 'update'">
        <mt-select
            v-model="form.problemType"
            :label="$tc('ld-ordo.complaint.fields.problemType')"
            :help-text="$tc('ld-ordo.complaint.fields.problemTypeHelp')"
            :options="problemOptions"
        />
        <mt-datepicker
            v-model="form.receivedAt"
            date-type="date"
            :format="dateInputFormat"
            :placeholder="$tc('ld-ordo.complaint.datePlaceholder')"
            :label="$tc('ld-ordo.complaint.fields.receivedAt')"
            :help-text="$tc('ld-ordo.complaint.fields.receivedAtHelp')"
        />
        <mt-textarea
            v-model="form.description"
            :label="$tc('ld-ordo.complaint.fields.description')"
            :help-text="$tc('ld-ordo.complaint.fields.descriptionHelp')"
        />
        <mt-switch
            v-model="form.visibleToCustomer"
            :label="$tc('ld-ordo.complaint.fields.visibleToCustomer')"
            :help-text="$tc('ld-ordo.complaint.fields.visibleToCustomerHelp')"
        />
    </template>

    <mt-textarea
        v-if="action !== 'request_info' && action !== 'supplier_decision' && action !== 'notify_supplier'"
        v-model="form.reason"
        :label="$tc(reasonRequired ? 'ld-ordo.complaint.fields.reasonRequired' : 'ld-ordo.complaint.fields.reason')"
        :help-text="$tc('ld-ordo.complaint.actions.' + action + '.reasonHelp')"
        :placeholder="$tc('ld-ordo.complaint.actions.' + action + '.reasonPlaceholder')"
        :required="reasonRequired"
        :hint="reasonRequired ? $tc('ld-ordo.complaint.missing.reasonHint') : null"
    />

    <template #modal-footer>
        <span v-if="missingText" class="lo-complaint-action__missing" role="status">{{ missingText }}</span>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button
            :variant="critical ? 'critical' : 'primary'"
            size="small"
            :disabled="!canSubmit"
            :title="missingText || undefined"
            :is-loading="isSaving"
            @click="submit"
        >
            {{ $tc('ld-ordo.complaint.actions.' + action + '.submit') }}
        </mt-button>
    </template>
</sw-modal>`,inject:["repositoryFactory"],mixins:[I.getByName("notification")],emits:["close","done"],props:{complaint:{type:Object,required:!0},action:{type:String,required:!0},suppliers:{type:Array,default:()=>[]}},data(){const e=this.complaint;return{isSaving:!1,dueInfo:null,form:{supplierId:null,mode:"send",note:"",result:null,text:"",supplierReference:"",message:"",resolution:null,amountKind:"net",amount:null,percent:null,startReplacement:!0,dueDate:null,messageToCustomer:"",problemType:e.problemType,receivedAt:e.receivedAt,description:e.description||"",visibleToCustomer:!!e.visibleToCustomer,reason:""}}},computed:{dateInputFormat(){return R},reasonRequired(){return this.action==="review"?this.complaint.state==="submitted"&&this.suppliers.length>0:D.includes(this.action)},critical(){return this.action==="resolve"||this.action==="decide"&&this.form.resolution==="rejected"},supplierOptions(){return(this.action==="notify_supplier"?this.suppliers.filter(t=>{var o;return!((o=t.notice)!=null&&o.sentAt)}):this.suppliers.filter(t=>{var o,i;return((o=t.notice)==null?void 0:o.sentAt)&&!((i=t.notice)!=null&&i.decidedAt)})).map(t=>({value:t.id,label:t.name}))},modeOptions(){return["send","manual"].map(e=>({value:e,label:this.$tc(`ld-ordo.complaint.modes.${e}`)}))},resultOptions(){return T.map(e=>({value:e,label:a(this,"supplierResults",e)}))},resolutionOptions(){return x.map(e=>({value:e,label:a(this,"resolutions",e)}))},problemOptions(){return y.map(e=>({value:e,label:a(this,"problemTypes",e)}))},amountKindOptions(){return["net","gross","percent"].map(e=>({value:e,label:this.$tc(`ld-ordo.complaint.amountKinds.${e}`)}))},missing(){const e=this.form,t=[];switch(this.action){case"notify_supplier":e.supplierId||t.push("supplier"),e.mode||t.push("mode");break;case"supplier_decision":e.supplierId||t.push("supplier"),e.result||t.push("result"),e.text.trim()||t.push("answer");break;case"request_info":e.message.trim()||t.push("message");break;case"decide":e.resolution?e.resolution==="price_reduction"&&(e.amountKind==="percent"?!(e.percent>0):!(e.amount>0))&&t.push(e.amountKind==="percent"?"percent":"amount"):t.push("resolution");break}return this.dueRequired&&!r(e.dueDate)&&t.push("dueDate"),this.reasonRequired&&!e.reason.trim()&&t.push("reason"),t},dueRequired(){var e;return this.action==="decide"&&this.form.resolution==="reproduction"&&this.form.startReplacement&&!!((e=this.dueInfo)!=null&&e.past)},dueHint(){const e=this.dueInfo;if(!e)return null;const t={original:g(e.originalDue),days:e.runtime},o=this.$tc("ld-ordo.complaint.fields.dueDateSuggested",0,t);return e.past?`${this.$tc("ld-ordo.complaint.fields.dueDatePast",0,t)} ${o}`:o},missingText(){if(!this.missing.length)return"";const e=this.missing.map(t=>this.$tc(`ld-ordo.complaint.missing.${t}`)).join(", ");return this.$tc("ld-ordo.complaint.missing.text",0,{items:e})},canSubmit(){return!this.isSaving&&!this.missing.length}},created(){this.action==="decide"&&this.loadDueInfo(),this.supplierOptions.length===1&&(this.form.supplierId=this.supplierOptions[0].value)},methods:{async loadDueInfo(){const e=(this.complaint.positions||[]).map(o=>o.positionId).filter(Boolean);if(!e.length)return;const t=new _(1,e.length);t.setIds(e),t.addAssociation("orderLineItem"),t.addAssociation("ordoOrder.order");try{const o=await this.repositoryFactory.create("ld_ordo_position").search(t),i=Array.from(o).map(s=>{var d,p,c,m;const l=(d=s.ordoOrder)==null?void 0:d.order;return{due:n((c=(p=s.orderLineItem)==null?void 0:p.payload)==null?void 0:c.ldDeliveryDate)||n((m=l==null?void 0:l.customFields)==null?void 0:m.ld_delivery_date),ordered:n((l==null?void 0:l.orderDateTime)||(l==null?void 0:l.orderDate))}});this.dueInfo=b(i,new Date,await $("production"))}catch{this.dueInfo=null}this.dueInfo&&!this.form.dueDate&&(this.form.dueDate=v(this.dueInfo.date))},payload(){const e=this.form,t=e.reason.trim()||void 0;switch(this.action){case"notify_supplier":return{supplierId:e.supplierId,mode:e.mode,note:e.note.trim()||void 0};case"supplier_decision":return{supplierId:e.supplierId,result:e.result,text:e.text.trim(),supplierReference:e.supplierReference.trim()||void 0};case"request_info":return{message:e.message.trim()};case"decide":{const o={resolution:e.resolution,reason:t,messageToCustomer:e.messageToCustomer.trim()||void 0};return e.resolution==="price_reduction"&&(e.amountKind==="percent"?o.percent=e.percent:o[e.amountKind==="gross"?"amountGross":"amountNet"]=e.amount),e.resolution==="reproduction"&&(o.startReplacement=e.startReplacement,o.dueDate=e.startReplacement&&r(e.dueDate)||void 0),o}case"update":return this.changes(t);default:return{reason:t}}},changes(e){const t=this.form,o=this.complaint,i={reason:e};t.problemType!==o.problemType&&(i.problemType=t.problemType);const s=r(t.receivedAt);return s!==r(o.receivedAt)&&(i.receivedAt=s),t.description.trim()!==(o.description||"")&&(i.description=t.description.trim()),t.visibleToCustomer!==!!o.visibleToCustomer&&(i.visibleToCustomer=t.visibleToCustomer),i},async submit(){this.isSaving=!0;try{const e=await u(this.complaint.id,this.action,this.payload());this.createNotificationSuccess({message:this.$tc(`ld-ordo.complaint.actions.${this.action}.done`)}),f(),this.$emit("done",e)}catch(e){this.createNotificationError({message:h(e,this.$tc("ld-ordo.complaint.errorAction"))})}finally{this.isSaving=!1}}}};export{O as default};
