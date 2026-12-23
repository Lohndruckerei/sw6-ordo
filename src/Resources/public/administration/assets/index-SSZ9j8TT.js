import{ae as u,af as f,I as h,y as $,ag as n,ah as r,ai as b,aj as v,ak as g,al as y,a0 as T,a3 as R,a2 as a,am as x,an as _}from"./ld-ordo-D0lmn29b.js";const{Criteria:I}=Shopware.Data,D=["resume","resolve","reopen","decide"],O={template:`
<ldd-reason-modal
    class="lo-complaint-action"
    size="default"
    :title="$tc('ld-ordo.complaint.actions.' + action + '.title')"
    :text="$tc('ld-ordo.complaint.actions.' + action + '.text', 0, { number: complaint.number })"
    :label="field.label"
    :help-text="field.help"
    :placeholder="field.placeholder"
    :required="field.required"
    :confirm-label="confirmLabel"
    :variant="critical ? 'critical' : 'primary'"
    :can-confirm="!missing.length"
    :busy="isSaving"
    :error="error"
    @confirm="submit"
    @close="$emit('close')"
>
    <!-- 7.42 A3 (ab 1.39): was Kunde oder Lieferant erreicht, nennt der Dialog vorher; nichts steht auf „senden“ vorbelegt -->
    <mt-banner v-if="outboundTo" variant="attention" class="lo-complaint-action__outbound">
        {{ $tc('ldd-design.nextStep.outbound', 0, { recipient: $tc('ld-ordo.nextStep.' + outboundTo) }) }}
    </mt-banner>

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
    </template>

    <template v-if="action === 'supplier_decision'">
        <mt-select
            v-model="form.result"
            :label="$tc('ld-ordo.complaint.fields.supplierResult')"
            :help-text="$tc('ld-ordo.complaint.fields.supplierResultHelp')"
            :options="resultOptions"
            required
        />
        <mt-text-field
            v-model="form.supplierReference"
            :label="$tc('ld-ordo.complaint.fields.supplierReference')"
            :help-text="$tc('ld-ordo.complaint.fields.supplierReferenceHelp')"
            :placeholder="$tc('ld-ordo.complaint.fields.supplierReferencePlaceholder')"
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
            <ldd-date-field
                v-if="form.startReplacement"
                v-model="form.dueDate"
                date-type="date"
                :placeholder="$tc('ld-ordo.complaint.datePlaceholder')"
                :label="$tc('ld-ordo.complaint.fields.dueDate')"
                :help-text="$tc('ld-ordo.complaint.fields.dueDateHelp')"
                :required="dueRequired"
            />
            <p v-if="form.startReplacement && dueHint" class="lo-complaint-action__hint">{{ dueHint }}</p>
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
        <ldd-date-field
            v-model="form.receivedAt"
            date-type="date"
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

    <p v-if="missingText" class="lo-complaint-action__missing" role="status">{{ missingText }}</p>
</ldd-reason-modal>`,inject:["repositoryFactory"],emits:["close","done"],props:{complaint:{type:Object,required:!0},action:{type:String,required:!0},suppliers:{type:Array,default:()=>[]}},data(){const e=this.complaint;return{isSaving:!1,error:null,dueInfo:null,form:{supplierId:null,mode:null,result:null,supplierReference:"",resolution:null,amountKind:"net",amount:null,percent:null,startReplacement:!0,dueDate:null,messageToCustomer:"",problemType:e.problemType,receivedAt:r(e.receivedAt),description:e.description||"",visibleToCustomer:!!e.visibleToCustomer}}},computed:{reasonRequired(){return this.action==="review"?this.complaint.state==="submitted"&&this.suppliers.length>0:D.includes(this.action)},critical(){return this.action==="resolve"||this.action==="decide"&&this.form.resolution==="rejected"},supplierOptions(){return(this.action==="notify_supplier"?this.suppliers.filter(t=>{var i;return!((i=t.notice)!=null&&i.sentAt)}):this.suppliers.filter(t=>{var i,o;return((i=t.notice)==null?void 0:i.sentAt)&&!((o=t.notice)!=null&&o.decidedAt)})).map(t=>({value:t.id,label:t.name}))},outboundTo(){return this.action==="notify_supplier"?this.form.mode==="send"?"supplier":null:this.action==="replacement"?(this.complaint.positions||[]).some(e=>e.target==="supplier"&&e.supplierId)?"supplier":null:["request_info","decide"].includes(this.action)?"customer":null},confirmLabel(){return this.action==="notify_supplier"&&this.form.mode==="send"?this.$tc("ld-ordo.complaint.actions.notify_supplier.button"):this.$tc(`ld-ordo.complaint.actions.${this.action}.submit`)},modeOptions(){return["send","manual"].map(e=>({value:e,label:this.$tc(`ld-ordo.complaint.modeChoices.${e}`)}))},resultOptions(){return _.map(e=>({value:e,label:a(this,"supplierResults",e)}))},resolutionOptions(){return x.map(e=>({value:e,label:a(this,"resolutions",e)}))},problemOptions(){return R.map(e=>({value:e,label:a(this,"problemTypes",e)}))},amountKindOptions(){return["net","gross","percent"].map(e=>({value:e,label:this.$tc(`ld-ordo.complaint.amountKinds.${e}`)}))},missing(){const e=this.form,t=[];switch(this.action){case"notify_supplier":e.supplierId||t.push("supplier"),e.mode||t.push("mode");break;case"supplier_decision":e.supplierId||t.push("supplier"),e.result||t.push("result");break;case"decide":e.resolution?e.resolution==="price_reduction"&&(e.amountKind==="percent"?!(e.percent>0):!(e.amount>0))&&t.push(e.amountKind==="percent"?"percent":"amount"):t.push("resolution");break}return this.dueRequired&&!n(e.dueDate)&&t.push("dueDate"),t},dueRequired(){var e;return this.action==="decide"&&this.form.resolution==="reproduction"&&this.form.startReplacement&&!!((e=this.dueInfo)!=null&&e.past)},dueHint(){const e=this.dueInfo;if(!e)return null;const t={original:T(e.originalDue),days:e.runtime},i=this.$tc("ld-ordo.complaint.fields.dueDateSuggested",0,t);return e.past?`${this.$tc("ld-ordo.complaint.fields.dueDatePast",0,t)} ${i}`:i},missingText(){if(!this.missing.length)return"";const e=this.missing.map(t=>this.$tc(`ld-ordo.complaint.missing.${t}`)).join(", ");return this.$tc("ld-ordo.complaint.missing.text",0,{items:e})},field(){const e="ld-ordo.complaint.fields.";switch(this.action){case"notify_supplier":return{label:this.$tc(`${e}note`),help:this.$tc(`${e}noteHelp`),placeholder:this.$tc(`${e}notePlaceholder`),required:!1};case"supplier_decision":return{label:this.$tc(`${e}supplierText`),help:this.$tc(`${e}supplierTextHelp`),placeholder:this.$tc(`${e}supplierTextPlaceholder`),required:!0};case"request_info":return{label:this.$tc(`${e}messageToCustomer`),help:this.$tc(`${e}requestInfoHelp`),placeholder:this.$tc(`${e}requestInfoPlaceholder`),required:!0};default:return{label:this.$tc(this.reasonRequired?`${e}reasonRequired`:`${e}reason`),help:this.$tc(`ld-ordo.complaint.actions.${this.action}.reasonHelp`),placeholder:this.$tc(`ld-ordo.complaint.actions.${this.action}.reasonPlaceholder`),required:this.reasonRequired}}}},created(){this.action==="decide"&&(Object.assign(this.form,y(this.complaint)),this.loadDueInfo()),this.supplierOptions.length===1&&(this.form.supplierId=this.supplierOptions[0].value)},methods:{async loadDueInfo(){const e=(this.complaint.positions||[]).map(i=>i.positionId).filter(Boolean);if(!e.length)return;const t=new I(1,e.length);t.setIds(e),t.addAssociation("orderLineItem"),t.addAssociation("ordoOrder.order");try{const i=await this.repositoryFactory.create("ld_ordo_position").search(t),o=Array.from(i).map(s=>{var d,p,c,m;const l=(d=s.ordoOrder)==null?void 0:d.order;return{due:r((c=(p=s.orderLineItem)==null?void 0:p.payload)==null?void 0:c.ldDeliveryDate)||r((m=l==null?void 0:l.customFields)==null?void 0:m.ld_delivery_date),ordered:r((l==null?void 0:l.orderDateTime)||(l==null?void 0:l.orderDate))}});this.dueInfo=b(o,new Date,await v("production"))}catch{this.dueInfo=null}this.dueInfo&&!this.form.dueDate&&(this.form.dueDate=r(g(this.dueInfo.date)))},payload(e=""){const t=this.form,i=e.trim()||void 0;switch(this.action){case"notify_supplier":return{supplierId:t.supplierId,mode:t.mode,note:i};case"supplier_decision":return{supplierId:t.supplierId,result:t.result,text:e.trim(),supplierReference:t.supplierReference.trim()||void 0};case"request_info":return{message:e.trim()};case"decide":{const o={resolution:t.resolution,reason:i,messageToCustomer:t.messageToCustomer.trim()||void 0};return t.resolution==="price_reduction"&&(t.amountKind==="percent"?o.percent=t.percent:o[t.amountKind==="gross"?"amountGross":"amountNet"]=t.amount),t.resolution==="reproduction"&&(o.startReplacement=t.startReplacement,o.dueDate=t.startReplacement&&n(t.dueDate)||void 0),o}case"update":return this.changes(i);default:return{reason:i}}},changes(e){const t=this.form,i=this.complaint,o={reason:e};t.problemType!==i.problemType&&(o.problemType=t.problemType);const s=n(t.receivedAt);return s!==n(i.receivedAt)&&(o.receivedAt=s),t.description.trim()!==(i.description||"")&&(o.description=t.description.trim()),t.visibleToCustomer!==!!i.visibleToCustomer&&(o.visibleToCustomer=t.visibleToCustomer),o},async submit({reason:e}){if(!(this.isSaving||this.missing.length)){this.isSaving=!0,this.error=null;try{const t=await u(this.complaint.id,this.action,this.payload(e)),i=this.$tc(`ld-ordo.complaint.actions.${this.action}.done`);this.$emit("done",t),window.setTimeout(()=>{f(i),h()},0)}catch(t){this.error=$(t,this.$tc("ld-ordo.complaint.errorAction"))}finally{this.isSaving=!1}}}}};export{O as default};
