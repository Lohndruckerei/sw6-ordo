import{ah as d,x as r,u as a,aa as n,ai as s,V as p,aj as c,Y as l,ak as m,D as h}from"./ld-ordo-C8atHNan.js";const{Mixin:u}=Shopware,b={template:`
<sw-modal :title="$tc('ld-ordo.complaint.create.title')" variant="large" @modal-close="$emit('close')">
    <sw-skeleton v-if="!options" />
    <template v-else>
        <ldd-info-card name="complaint-create" :title="$tc('ld-ordo.complaint.create.info.title')">{{ $tc('ld-ordo.complaint.create.info.text') }}</ldd-info-card>

        <h4 class="lo-complaint-create__head">{{ $tc('ld-ordo.complaint.create.positions') }}
            <sw-help-text :text="$tc('ld-ordo.complaint.create.positionsHelp')" />
        </h4>
        <table class="lo-complaint-create__positions">
            <thead>
                <tr>
                    <th></th>
                    <th>{{ $tc('ld-ordo.detail.columnPosition') }}</th>
                    <th class="lo-num">{{ $tc('ld-ordo.complaint.create.ordered') }}</th>
                    <th class="lo-num">{{ $tc('ld-ordo.complaint.create.complained') }}</th>
                    <th>{{ $tc('ld-ordo.complaint.create.quantity') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="position in options.positions" :key="position.positionId" :class="{ 'is--off': available(position) < 1 }">
                    <td>
                        <input
                            type="checkbox"
                            :checked="selected[position.positionId] !== undefined"
                            :disabled="available(position) < 1"
                            :aria-label="position.positionNumber"
                            @change="toggle(position, $event.target.checked)"
                        />
                    </td>
                    <td>
                        <div class="lo-posnr">{{ position.positionNumber }}</div>
                        <strong>{{ position.label }}</strong>
                        <div class="ldd-muted">{{ $tc('ld-ordo.complaint.targets.' + (position.target === 'supplier' ? 'supplier' : 'internal')) }}</div>
                    </td>
                    <td class="lo-num">{{ position.quantity }}</td>
                    <td class="lo-num">{{ position.complained || 0 }}</td>
                    <td>
                        <mt-number-field
                            v-if="selected[position.positionId] !== undefined"
                            v-model="selected[position.positionId]"
                            number-type="int"
                            :min="1"
                            :max="available(position)"
                            size="small"
                        />
                    </td>
                </tr>
            </tbody>
        </table>

        <div class="lo-complaint-create__grid">
            <mt-select
                v-model="form.problemType"
                :label="$tc('ld-ordo.complaint.fields.problemType')"
                :help-text="$tc('ld-ordo.complaint.fields.problemTypeHelp')"
                :options="problemOptions"
                required
            />
            <mt-select
                v-model="form.channel"
                :label="$tc('ld-ordo.complaint.fields.channel')"
                :help-text="$tc('ld-ordo.complaint.fields.channelHelp')"
                :options="channelOptions"
                required
            />
            <mt-datepicker
                v-model="form.receivedAt"
                date-type="date"
                :format="dateInputFormat"
                :placeholder="$tc('ld-ordo.complaint.datePlaceholder')"
                :label="$tc('ld-ordo.complaint.fields.receivedAt')"
                :help-text="$tc('ld-ordo.complaint.fields.receivedAtHelp')"
                @update:model-value="loadDeadlines"
            />
            <div class="lo-complaint-create__deadline">
                <span class="ldd-muted">{{ $tc('ld-ordo.complaint.fields.deadline') }}</span>
                <strong>{{ deadlineText }}</strong>
                <ldd-status v-if="deadline?.late" state="err" :label="$tc('ld-ordo.complaint.late')" />
            </div>
        </div>

        <mt-textarea
            v-model="form.description"
            :label="$tc('ld-ordo.complaint.fields.description')"
            :help-text="$tc('ld-ordo.complaint.fields.descriptionHelp')"
            :placeholder="$tc('ld-ordo.complaint.fields.descriptionPlaceholder')"
            required
        />

        <div class="lo-complaint-create__grid">
            <mt-select
                v-model="form.proposalType"
                :label="$tc('ld-ordo.complaint.fields.proposal')"
                :help-text="$tc('ld-ordo.complaint.fields.proposalHelp')"
                :options="proposalOptions"
            />
            <template v-if="form.proposalType === 'price_reduction'">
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
        </div>

        <mt-switch
            v-model="form.visibleToCustomer"
            :label="$tc('ld-ordo.complaint.fields.visibleToCustomer')"
            :help-text="$tc('ld-ordo.complaint.fields.visibleToCustomerHelp')"
        />

        <mt-textarea
            v-model="form.comment"
            :label="$tc('ld-ordo.complaint.fields.internalComment')"
            :help-text="$tc('ld-ordo.complaint.fields.internalCommentHelp')"
            :placeholder="$tc('ld-ordo.complaint.fields.internalCommentPlaceholder')"
        />

        <h4 class="lo-complaint-create__head">{{ $tc('ld-ordo.complaint.photos.title') }}</h4>
        <lo-complaint-uploader v-model="form.uploadIds" :max-files="options.limits?.maxFiles || 10" @busy="uploading = $event" />
    </template>

    <template #modal-footer>
        <mt-button variant="secondary" size="small" @click="$emit('close')">{{ $tc('global.default.cancel') }}</mt-button>
        <mt-button variant="primary" size="small" :disabled="!canSubmit" :is-loading="isSaving" @click="submit">
            {{ $tc('ld-ordo.complaint.create.submit') }}
        </mt-button>
    </template>
</sw-modal>`,mixins:[u.getByName("notification")],emits:["close","created"],props:{ordoOrderId:{type:String,required:!0},positionId:{type:String,default:null}},data(){return{options:null,selected:{},deadline:null,deadlines:[],uploading:!1,isSaving:!1,form:{problemType:null,channel:"phone",receivedAt:null,description:"",proposalType:null,amountKind:"net",amount:null,percent:null,visibleToCustomer:!0,comment:"",uploadIds:[]}}},computed:{dateInputFormat(){return h},problemOptions(){var e;return(((e=this.options)==null?void 0:e.problemTypes)||[]).map(t=>({value:t.key,label:l(this,"problemTypes",t.key,t.label)}))},proposalOptions(){var t,o;const e=(o=(t=this.options)==null?void 0:t.proposalTypes)!=null&&o.length?this.options.proposalTypes:m.map(i=>({key:i}));return[{value:null,label:this.$tc("ld-ordo.complaint.noProposal")},...e.map(i=>({value:i.key,label:l(this,"proposals",i.key,i.label)}))]},channelOptions(){return c.map(e=>({value:e,label:l(this,"channels",e)}))},amountKindOptions(){return["net","gross","percent"].map(e=>({value:e,label:this.$tc(`ld-ordo.complaint.amountKinds.${e}`)}))},positions(){return Object.entries(this.selected).filter(([,e])=>e>0).map(([e,t])=>({positionId:e,quantity:t}))},deadlineText(){return!this.form.receivedAt||!this.form.problemType?this.$tc("ld-ordo.complaint.deadlineUnknown"):this.deadline?this.deadline.until?p(this.deadline.until):this.$tc("ld-ordo.complaint.noDeadline"):"…"},proposalValid(){return this.form.proposalType!=="price_reduction"?!0:this.form.amountKind==="percent"?this.form.percent>0:this.form.amount>0},canSubmit(){return!this.isSaving&&!this.uploading&&this.positions.length>0&&!!this.form.problemType&&!!this.form.channel&&this.form.description.trim().length>=10&&this.proposalValid}},watch:{"form.problemType"(){this.pickDeadline()}},async created(){var e;try{this.options=await s(this.ordoOrderId);const t=(e=this.options.positions)==null?void 0:e.find(o=>o.positionId===this.positionId);t&&this.available(t)>0&&(this.selected={[t.positionId]:this.available(t)})}catch(t){this.createNotificationError({message:a(t,this.$tc("ld-ordo.complaint.errorLoad"))}),this.$emit("close")}},methods:{available(e){return Math.max(0,(e.quantity||0)-(e.complained||0))},toggle(e,t){const o={...this.selected};t?o[e.positionId]=this.available(e):delete o[e.positionId],this.selected=o},async loadDeadlines(e){const t=n(e??this.form.receivedAt);if(this.deadlines=[],this.deadline=null,!!t){try{this.deadlines=(await s(this.ordoOrderId,t)).deadlines||[]}catch{this.deadlines=[]}this.pickDeadline()}},pickDeadline(){this.deadline=(this.deadlines||[]).find(e=>e.problemType===this.form.problemType)||null},payload(){const e=this.form,t={positions:this.positions,problemType:e.problemType,description:e.description.trim(),channel:e.channel,receivedAt:n(e.receivedAt)||void 0,visibleToCustomer:e.visibleToCustomer,uploadIds:e.uploadIds,comment:e.comment.trim()||void 0};return e.proposalType&&(t.proposal={type:e.proposalType},e.proposalType==="price_reduction"&&(e.amountKind==="percent"?t.proposal.percent=e.percent:t.proposal[e.amountKind==="gross"?"amountGross":"amountNet"]=e.amount)),t},async submit(){this.isSaving=!0;try{const e=await d(this.ordoOrderId,this.payload());this.createNotificationSuccess({message:this.$tc("ld-ordo.complaint.create.done",0,{number:e.number})}),r(),this.$emit("created",e)}catch(e){this.createNotificationError({message:a(e,this.$tc("ld-ordo.complaint.create.error"))})}finally{this.isSaving=!1}}}};export{b as default};
