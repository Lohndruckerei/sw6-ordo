import{ap as r,J as p,n as a,ah as n,aq as d,a1 as c,ar as m,a3 as s,as as h}from"./ld-ordo-DrACa258.js";const{Mixin:u}=Shopware,b={template:`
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
            <ldd-date-field
                v-model="form.receivedAt"
                date-type="date"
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
        <!-- W-27 (Volltest 3): sagen, was noch fehlt, statt den Knopf nur grau zu lassen -->
        <span v-if="missing.length && !isSaving" class="ldd-muted lo-complaint-create__missing">
            {{ $tc('ld-ordo.complaint.create.missing', 0, { fields: missing.join(', ') }) }}
        </span>
        <mt-button variant="primary" size="small" :disabled="!canSubmit" :is-loading="isSaving" @click="submit">
            {{ $tc('ld-ordo.complaint.create.submit') }}
        </mt-button>
    </template>
</sw-modal>`,mixins:[u.getByName("notification")],emits:["close","created"],props:{ordoOrderId:{type:String,required:!0},positionId:{type:String,default:null},proposal:{type:String,default:null}},data(){return{options:null,selected:{},deadline:null,deadlines:[],uploading:!1,isSaving:!1,form:{problemType:null,channel:"phone",receivedAt:null,description:"",proposalType:this.proposal,amountKind:"net",amount:null,percent:null,visibleToCustomer:!0,comment:"",uploadIds:[]}}},computed:{problemOptions(){var t;return(((t=this.options)==null?void 0:t.problemTypes)||[]).map(e=>({value:e.key,label:s(this,"problemTypes",e.key,e.label)}))},proposalOptions(){var e,o;const t=(o=(e=this.options)==null?void 0:e.proposalTypes)!=null&&o.length?this.options.proposalTypes:h.map(i=>({key:i}));return[{value:null,label:this.$tc("ld-ordo.complaint.noProposal")},...t.map(i=>({value:i.key,label:s(this,"proposals",i.key,i.label)}))]},channelOptions(){return m.map(t=>({value:t,label:s(this,"channels",t)}))},amountKindOptions(){return["net","gross","percent"].map(t=>({value:t,label:this.$tc(`ld-ordo.complaint.amountKinds.${t}`)}))},positions(){return Object.entries(this.selected).filter(([,t])=>t>0).map(([t,e])=>({positionId:t,quantity:e}))},deadlineText(){return!this.form.receivedAt||!this.form.problemType?this.$tc("ld-ordo.complaint.deadlineUnknown"):this.deadline?this.deadline.until?c(this.deadline.until):this.$tc("ld-ordo.complaint.noDeadline"):"…"},proposalValid(){return this.form.proposalType!=="price_reduction"?!0:this.form.amountKind==="percent"?this.form.percent>0:this.form.amount>0},missing(){const t=[];return this.positions.length||t.push(this.$tc("ld-ordo.complaint.create.positions")),this.form.problemType||t.push(this.$tc("ld-ordo.complaint.fields.problemType")),this.form.channel||t.push(this.$tc("ld-ordo.complaint.fields.channel")),this.form.description.trim().length<10&&t.push(this.$tc("ld-ordo.complaint.create.missingDescription")),this.proposalValid||t.push(this.$tc("ld-ordo.complaint.fields.amount")),t},canSubmit(){return!this.isSaving&&!this.uploading&&this.positions.length>0&&!!this.form.problemType&&!!this.form.channel&&this.form.description.trim().length>=10&&this.proposalValid}},watch:{"form.problemType"(){this.pickDeadline()}},async created(){var t;try{this.options=await d(this.ordoOrderId);const e=(t=this.options.positions)==null?void 0:t.find(l=>l.positionId===this.positionId),o=(this.options.positions||[]).filter(l=>this.available(l)>0),i=e&&this.available(e)>0?e:o.length===1?o[0]:null;i&&(this.selected={[i.positionId]:this.available(i)})}catch(e){this.createNotificationError({message:a(e,this.$tc("ld-ordo.complaint.errorLoad"))}),this.$emit("close")}},methods:{available(t){return Math.max(0,(t.quantity||0)-(t.complained||0))},toggle(t,e){const o={...this.selected};e?o[t.positionId]=this.available(t):delete o[t.positionId],this.selected=o},async loadDeadlines(t){const e=n(t??this.form.receivedAt);if(this.deadlines=[],this.deadline=null,!!e){try{this.deadlines=(await d(this.ordoOrderId,e)).deadlines||[]}catch{this.deadlines=[]}this.pickDeadline()}},pickDeadline(){this.deadline=(this.deadlines||[]).find(t=>t.problemType===this.form.problemType)||null},payload(){const t=this.form,e={positions:this.positions,problemType:t.problemType,description:t.description.trim(),channel:t.channel,receivedAt:n(t.receivedAt)||void 0,visibleToCustomer:t.visibleToCustomer,uploadIds:t.uploadIds,comment:t.comment.trim()||void 0};return t.proposalType&&(e.proposal={type:t.proposalType},t.proposalType==="price_reduction"&&(t.amountKind==="percent"?e.proposal.percent=t.percent:e.proposal[t.amountKind==="gross"?"amountGross":"amountNet"]=t.amount)),e},async submit(){this.isSaving=!0;try{const t=await r(this.ordoOrderId,this.payload());this.createNotificationSuccess({message:this.$tc("ld-ordo.complaint.create.done",0,{number:t.number})}),p(),this.$emit("created",t)}catch(t){this.createNotificationError({message:a(t,this.$tc("ld-ordo.complaint.create.error"))})}finally{this.isSaving=!1}}}};export{b as default};
