import{m as i,I as e,y as o,M as a,K as s}from"./ld-ordo-BStD9jcX.js";const l={template:`
<ldd-reason-modal
    :title="title"
    :text="isForward ? $tc('ld-ordo.transition.forwardText', { position: label }) : $tc('ld-ordo.detail.confirmText', { position: label, state: stateName(current?.to) })"
    :label="$tc(reasonRequired ? 'ld-ordo.detail.reasonRequired' : 'ld-ordo.detail.reasonLabel')"
    :help-text="$tc('ld-ordo.detail.reasonHelp')"
    :placeholder="$tc(isForward ? 'ld-ordo.transition.reasonPlaceholder' : 'ld-ordo.detail.reasonPlaceholder')"
    :confirm-label="buttonLabel"
    :variant="current?.action === 'cancel' ? 'critical' : 'primary'"
    :required="reasonRequired"
    :can-confirm="!!current"
    :busy="isSaving"
    :error="error"
    @confirm="submit"
    @close="$emit('close')"
>
    <mt-select
        v-if="isForward"
        v-model="target"
        :label="$tc('ld-ordo.transition.target')"
        :help-text="$tc('ld-ordo.transition.targetHelp')"
        :options="targetOptions"
        required
    />
</ldd-reason-modal>`,emits:["close","done"],props:{position:{type:Object,required:!0},transitions:{type:Array,default:()=>[]},action:{type:String,default:null},stateNames:{type:Object,default:()=>({})}},data(){return{target:null,isSaving:!1,error:null}},computed:{isForward(){return!this.action},label(){return s(this.position)},targetOptions(){return this.transitions.filter(t=>t.action.startsWith(a)).map(t=>({value:t.action,label:this.stateName(t.to)}))},current(){const t=this.action||this.target;return this.transitions.find(r=>r.action===t)||null},reasonRequired(){return this.isForward||this.action==="hold"},title(){return this.isForward?this.$tc("ld-ordo.transition.forward"):this.$tc(`ld-ordo.actions.${this.action}`)},buttonLabel(){return this.isForward?this.$tc("ld-ordo.transition.forwardButton"):this.$tc(`ld-ordo.actions.${this.action}`)}},methods:{stateName(t){return this.stateNames[t]||t||"–"},async submit({reason:t}){if(!(!this.current||this.isSaving)){this.isSaving=!0,this.error=null;try{await i("/_action/ld-ordo").post(`/position/${this.position.id}/transition/${this.current.action}`,{reason:t}),e(),this.$emit("done")}catch(r){this.error=o(r,this.$tc("ld-ordo.detail.errorTransition"))}finally{this.isSaving=!1}}}}};export{l as default};
